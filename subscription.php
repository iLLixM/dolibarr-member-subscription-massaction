<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

// Use the standard authenticated bootstrap. Server paths, never request paths.
define('CSRFCHECK_WITH_TOKEN', '1');
$loaded = false;
$candidates = array();
if (!empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) {
	$candidates[] = rtrim($_SERVER['CONTEXT_DOCUMENT_ROOT'], '/').'/main.inc.php';
}
if (!empty($_SERVER['SCRIPT_FILENAME'])) {
	$candidates[] = dirname($_SERVER['SCRIPT_FILENAME'], 3).'/main.inc.php';
}
$candidates[] = dirname(__DIR__, 2).'/main.inc.php';
foreach (array_unique($candidates) as $bootstrap) {
	if (is_file($bootstrap)) {
		require_once $bootstrap;
		$loaded = true;
		break;
	}
}
if (!$loaded) {
	http_response_code(500);
	exit('Dolibarr bootstrap unavailable.');
}
header('Cache-Control: no-store');
require_once __DIR__.'/lib/membersubscriptionmassaction.lib.php';
$langs->load('membersubscriptionmassaction@membersubscriptionmassaction');
if (!msmCanUse($user)) {
	accessforbidden();
}
require_once __DIR__.'/class/booking.class.php';
require_once __DIR__.'/lib/profile.lib.php';
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method !== 'GET' && $method !== 'POST') {
	http_response_code(405);
	header('Allow: GET, POST');
	exit;
}

require_once __DIR__.'/lib/preview.lib.php';
require_once __DIR__.'/class/period.class.php';
require_once __DIR__.'/lib/preview_renderer.lib.php';
require_once __DIR__.'/lib/booking.lib.php';
require_once __DIR__.'/lib/booking_renderer.lib.php';
$langs->loadLangs(array('members', 'bills'));
/** Render an early rejection without evaluating any selected member. */
function msmPrintBatchLimit($count)
{
	global $langs, $db;
	llxHeader('', $langs->trans('MSMTitle'));
	print load_fiche_titre($langs->trans('MSMTitle'));
	print '<div class="warning">'.dol_escape_htmltag($langs->trans('MSMBatchLimitDetail', $count, msmBatchLimit())).'</div>';
	print '<p><a href="'.dol_escape_htmltag(msmListUrl()).'">'.msmText('MSMBack').'</a></p>';
	llxFooter(); $db->close(); exit;
}
if ($method === 'GET' && isset($_GET['batchlimit'])) {
	$notice = $_SESSION['msm_batch_limit'] ?? array();
	if (!is_string($_GET['batchlimit']) || !isset($notice['token'], $notice['count'], $notice['owner'], $notice['entity'], $notice['expires'])
		|| !hash_equals($notice['token'], $_GET['batchlimit']) || $notice['owner'] !== (int) $user->id
		|| $notice['entity'] !== (int) $conf->entity || $notice['expires'] <= dol_now()) { accessforbidden(); }
	msmPrintBatchLimit($notice['count']);
}
// Reject invalid POST tokens before any module preview/session mutation.
if ($method === 'POST' && !msmValidCsrf($_POST['token'] ?? null, $_SESSION)) { accessforbidden(); }
$error = '';
$databaseContext = null;
$createPreview = $method === 'GET' && isset($_GET['run']);
try {
	// Existing results use their original session/actor authorization even when
	// a fresh database context cannot be admitted for object-link checks.
	if (!$createPreview) {
		$key = $method === 'POST' ? ($_POST['preview'] ?? null) : ($_GET['preview'] ?? null);
		$state = msmUpgradePreview(msmReadPreview($_SESSION, $key, (int) $user->id, (int) $conf->entity, dol_now()));
	}
	try {
		$databaseContext = new MsmDatabaseContext($db);
		$moduleDb = $databaseContext->driver();
		MsmCoreCompatibility::booking($moduleDb);
	} catch (Throwable $e) {
		$databaseContext = null;
		if (!in_array($state['phase'] ?? '', array('done', 'processing'), true)) { throw $e; }
	}
	if ($createPreview) {
		$selection = msmReadRun($_SESSION, $_GET['run'], (int) $user->id, (int) $conf->entity, dol_now());
		if (count($selection['ids']) > msmBatchLimit()) { msmPrintBatchLimit(count($selection['ids'])); }
		$databaseContext->requireCurrent();
		msmCheckMembers($moduleDb, $user, $selection['ids']);
		$databaseContext->requireCurrent();
		$key = msmCreatePreview($_SESSION, $selection, dol_now());
		header('Location: '.dol_buildpath('/membersubscriptionmassaction/subscription.php', 1).'?preview='.$key, true, 303);
		exit;
	}
	$consumed = in_array($state['phase'], array('done', 'processing'), true);
	if (!$consumed) {
		$databaseState = new MsmDatabaseState($moduleDb, $databaseContext);
		$bookingService = new MsmBookingService($moduleDb, $databaseState);
		$profiles = new MsmTransactionProfile($moduleDb, $databaseState, (int) $conf->entity);
		$state = msmSyncPreviewProfile($state, $profiles, $user);
		$_SESSION['msm_previews'][$key] = $state;
	}
} catch (Throwable $e) {
	$reason = $e->getMessage();
	$unavailable = $createPreview ? 'MSMInvalidRun' : 'MSMBookingRunUnavailable';
	accessforbidden($langs->trans(msmProfileError($reason) || in_array($reason, array('MSMPreviewCapacity', 'MSMDatabaseUnsupported', 'MSMTransactionUnknown', 'MSMCoreContractUnsupported', 'MSMCoreVersionUnsupported'), true) ? $reason : $unavailable));
}
if (in_array($state['phase'], array('preview', 'confirm'), true) && count($state['ids']) > msmBatchLimit()) { msmPrintBatchLimit(count($state['ids'])); }
if ($method === 'POST') {
	if ($consumed) {
		header('Location: '.dol_buildpath('/membersubscriptionmassaction/subscription.php', 1).'?preview='.$key, true, 303);
		exit; // A consumed run can only be opened read-only.
	}
	unset($state['amount_draft'], $_SESSION['msm_previews'][$key]['amount_draft']);
	$amountDraft = array();
	if (($_POST['action'] ?? null) === 'cancel' && $state['phase'] === 'preview' && empty($state['amount_editing'])) {
		unset($_SESSION['msm_previews'][$key]);
		header('Location: '.msmListUrl(), true, 303);
		exit;
	}
	try {
		$action = $_POST['action'] ?? null;
		if ($action === 'book') {
			if (($state['flash'] ?? '') === 'MSMProfileChanged') { throw new RuntimeException('MSMProfileChanged'); }
			$ready = msmConsumeConfirmation($state, $_POST); // Pure validation first; original session is still confirm.
			$runtimeCheckpoint = null;
			if (MsmTransactionProfile::requiresCheckpoint($state['profile']['profile'] ?? null)) {
				MsmFileBookingCheckpoint::requireRuntime(); // Known refusal precedes durable consumption.
				$runtimeCheckpoint = new MsmFileBookingCheckpoint($key);
			}
			msmRequireBookingDatabase($state, $databaseState, $bookingService, $profiles, $user);
			if ($databaseContext !== null) { $databaseContext->requireCurrent(); }
			if ($state['expires'] <= dol_now()) { throw new RuntimeException('MSMInvalidRun'); }
			$sessionId = session_id();
			$_SESSION['msm_previews'][$key] = msmRetainBookingResult($state, $ready);
			$state = $ready;
			// Persist consumed state before releasing PHP's session lock and before any write.
			msmWriteBookingSession();
			require_once __DIR__.'/class/booking.class.php';
			require_once __DIR__.'/class/mail.class.php';
			require_once __DIR__.'/class/invoicepdf.class.php';
			$save = static function ($updated) use ($key, $sessionId) {
				if (session_id() !== $sessionId || !@session_start()) { throw new RuntimeException('MSMSessionFailure'); }
				$current = $_SESSION['msm_previews'][$key] ?? null;
				if (session_id() !== $sessionId || !$current || $current['phase'] !== 'processing' || $current['revision'] !== $updated['revision']) {
					session_abort(); throw new RuntimeException('MSMSessionFailure');
				}
				$_SESSION['msm_previews'][$key] = msmRetainBookingResult($current, $updated);
				msmWriteBookingSession();
			};
			if ($runtimeCheckpoint !== null) {
				$runtimeCheckpoint->requireBinding(); // Recheck actual ID/path after session close; never unconsume.
				$save = $runtimeCheckpoint;
			}
			$save($state); // Read back consumed state before the first database side effect.
			$state = msmProcessBooking($state, $bookingService, new MsmSubscriptionMail($moduleDb, $databaseContext), $user, $save, new MsmInvoicePdfService($moduleDb, $databaseContext), $databaseContext);
		} elseif ($action === 'edit') {
			$state = msmEditConfirmation($state, $_POST);
			$_SESSION['msm_previews'][$key] = $state;
		} elseif (in_array($action, array('amount_apply', 'amount_cancel'), true)) {
			$state = msmUpdateAmounts($state, $_POST, static function ($proposed) use ($moduleDb, $user, $databaseContext) {
				return msmEvaluatePreview($moduleDb, $user, $proposed, $databaseContext);
			}, $amountDraft);
			$_SESSION['msm_previews'][$key] = $state;
		} else {
			$state = msmUpdatePreview($state, $_POST);
			$state = msmEvaluatePreview($moduleDb, $user, $state, $databaseContext);
			if ($action === 'confirm') {
				msmRequireBatchSize($state['ids']);
				msmRequireValidOverrides($state);
				$state['phase'] = 'confirm';
			} elseif ($action === 'amount_edit') {
				if (!msmAmountEditorIds($state)) { throw new InvalidArgumentException('MSMAmountReview'); }
				$state['amount_editing'] = true;
			}
			$_SESSION['msm_previews'][$key] = $state;
		}
	} catch (Throwable $e) {
		// Once consumed, keep results/pending uncertainty intact; never reopen booking.
		if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['msm_previews'][$key])) {
			if ($amountDraft && (msmAmountError($e->getMessage()) || $e->getMessage() === 'MSMAmountReview')) {
				$_SESSION['msm_previews'][$key]['amount_draft'] = array('revision' => $state['revision'], 'fields' => $amountDraft);
			}
			$_SESSION['msm_previews'][$key]['flash'] = msmProfileError($e->getMessage()) || msmAmountError($e->getMessage()) || in_array($e->getMessage(), array('MSMAmountReview', 'SubscriptionBulkInvalidDate', 'SubscriptionBulkDescriptionInvalid', 'MSMBatchLimit', 'MSMTransactionUnknown', 'MSMTransactionUnsupported', 'MSMDatabaseObservationUnavailable', 'MSMDatabaseUnsupported', 'MSMDatabaseBootstrapUnavailable', 'MSMProductUnavailable', 'MSMInvoicePreflightDatabaseError'), true) ? $e->getMessage() : 'MSMInvalidForm';
		}
	}
	header('Location: '.dol_buildpath('/membersubscriptionmassaction/subscription.php', 1).'?preview='.$key, true, 303);
	exit;
}
$amountDraft = array();
try {
	if ($state['phase'] === 'preview') { $state = msmEvaluatePreview($moduleDb, $user, $state, $databaseContext); }
	$error = $state['flash'] ?? '';
	if (!empty($state['amount_editing']) && ($state['amount_draft']['revision'] ?? null) === $state['revision']) {
		$amountDraft = $state['amount_draft']['fields'];
	}
	if (!$consumed) {
		unset($state['flash'], $state['amount_draft']);
		$_SESSION['msm_previews'][$key] = $state;
	}
} catch (Throwable $e) {
	$error = in_array($e->getMessage(), array('MSMTransactionUnknown', 'MSMTransactionUnsupported', 'MSMDatabaseObservationUnavailable', 'MSMDatabaseUnsupported', 'MSMDatabaseBootstrapUnavailable', 'MSMInvoicePreflightDatabaseError'), true) ? $e->getMessage() : 'SubscriptionBulkDatabaseError';
	$state['rows'] = array();
}
$titlekey = msmPageTitleKey($state['phase']);
$showResults = in_array($state['phase'], array('done', 'processing'), true) && !empty($state['rows']);
if ($showResults) { $langs->load('mails'); }
$morejs = $state['phase'] === 'confirm' || $showResults ? array(dol_buildpath('/membersubscriptionmassaction/js/subscription.js', 1)) : array();
llxHeader('', $langs->trans($titlekey), '', '', 0, 0, $morejs);
print load_fiche_titre($langs->trans($titlekey));
if ($error) { print '<div class="error">'.msmText($error).'</div>'; }
if (in_array($state['phase'], array('preview', 'confirm'), true)) {
	print '<div class="info">'.msmText('MSMProfilePreviewOnly').'</div>';
	if (!empty($state['profile_notice'])) { print '<div class="warning">'.msmText($state['profile_notice']).'</div>'; }
}
if ($state['rows']) {
	$access = $state['phase'] === 'done' && $databaseContext !== null ? msmResultAccess($moduleDb, $user, $state, $databaseContext) : array();
	print $state['phase'] === 'preview' ? msmRenderPreview($state, $key, $amountDraft) : msmRenderBooking($state, $key, $access);
}
else { print '<p><a href="'.dol_escape_htmltag(msmListUrl()).'">'.msmText('MSMBack').'</a></p>'; }
llxFooter();
if (isset($databaseContext)) {
	try { $databaseContext->requireCurrent(); $db->close(); }
	catch (MsmDatabaseContextChanged $ignored) {} // Never close a replacement handler.
}
