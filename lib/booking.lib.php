<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require_once __DIR__.'/batch.lib.php';
require_once __DIR__.'/profile.lib.php';
require_once __DIR__.'/../class/filebookingcheckpoint.class.php';
/** Readiness gates new operations, never the display of consumed session results. */
function msmRequireBookingDatabase(array $state, $observer, $service, $profiles, $user)
{
	if (in_array($state['phase'] ?? '', array('done', 'processing'), true)) { return; }
	if (($state['phase'] ?? '') !== 'confirm') { throw new InvalidArgumentException('MSMInvalidForm'); }
	msmRequireBatchSize($state['ids']);
	$profile = $profiles->admit($state['profile'] ?? null, $user, $state['options'], $state['revision']);
	try {
		if ($profile['profile'] === 'CoreGuarded') {
			$service->coreGuardedReadiness();
			$observed = array('state' => MsmDatabaseState::IDLE, 'fresh' => true);
		} elseif ($profile['profile'] === 'PostgreSQLGuarded') {
			$service->postgreSQLReadiness();
			$observed = array('state' => MsmDatabaseState::IDLE, 'fresh' => true);
		} else {
			$observed = $observer->beforeBegin();
		}
		if ($observed['state'] !== MsmDatabaseState::IDLE || !$observed['fresh']) {
			throw new RuntimeException($observed['reason']);
		}
		$service->checkTables(!empty($state['options']['invoice']), !empty($state['options']['autocreate']));
	} catch (Throwable $e) {
		$reason = in_array($e->getMessage(), array('MSMDatabaseUnsupported', 'MSMDatabaseBootstrapUnavailable', 'MSMDatabaseObservationUnavailable', 'MSMTransactionUnsupported', 'MSMProductUnavailable', 'MSMPostgreSQLCapabilities', 'MSMPostgreSQLDurability'), true) ? $e->getMessage() : 'MSMDatabaseObservationUnavailable';
		throw new RuntimeException($reason === 'MSMDatabaseObservationUnavailable' && $profile['profile'] === 'EnhancedMySQL' ? 'MSMEnhancedUnavailable' : $reason);
	}
}
/** Strict confirmation request: all business values remain on the server. */
function msmBookingPost(array $state, array $post, $action)
{
	if (array_diff(array_keys($post), array('token', 'preview', 'revision', 'action', 'overlap'))
		|| ($post['action'] ?? null) !== $action || ($post['revision'] ?? null) !== (string) $state['revision']) { throw new InvalidArgumentException('MSMInvalidForm'); }
	$overlap = $post['overlap'] ?? array();
	if (!is_array($overlap) || array_diff(array_keys($overlap), $state['ids'])) { throw new InvalidArgumentException('MSMInvalidForm'); }
	foreach ($overlap as $value) { if ($value !== '1') { throw new InvalidArgumentException('MSMInvalidForm'); } }
	return $overlap;
}
/** Editing valid consent advances its revision without changing the selected profile. */
function msmEditConfirmation(array $state, array $post)
{
	msmBookingPost($state, $post, 'edit');
	if (($state['phase'] ?? '') !== 'confirm') { throw new InvalidArgumentException('MSMInvalidForm'); }
	$state['phase'] = 'preview'; $state['revision']++;
	if (isset($state['profile'])) { $state['profile']['confirmation_revision'] = $state['revision']; }
	return $state;
}
/** Result slot without member business or effect evidence. Callers decide the outcome. */
function msmBookingPlaceholderResult(string $status, string $message, string $mail): array
{
	return array('status' => $status, 'message' => $message, 'id' => 0, 'amount' => 0, 'mail' => $mail, 'stop' => false);
}

/** Consume before any business write. The controller must durably save the session first. */
function msmConsumeConfirmation(array $state, array $post)
{
	$overlap = msmBookingPost($state, $post, 'book');
	if (($state['phase'] ?? '') !== 'confirm' || !empty($state['amount_editing'])) { throw new InvalidArgumentException('MSMInvalidForm'); }
	msmRequireBatchSize($state['ids']);
	$state['phase'] = 'processing'; $state['revision']++; $state['overlap'] = $overlap;
	$state['results'] = array();
	foreach ($state['ids'] as $id) { $state['results'][$id] = msmBookingPlaceholderResult('unknown', 'MSMInterrupted', 'unknown'); }
	return $state;
}
/** Pure batch orchestration with a persistence checkpoint before/after each side effect. */
function msmProcessBooking(array $state, $service, $mailer, $user, callable $save, $pdf = null, MsmDatabaseContext $context = null)
{
	msmRequireBatchSize($state['ids']);
	$checkpointRequired = MsmTransactionProfile::requiresCheckpoint($state['profile']['profile'] ?? null);
	if ($checkpointRequired) {
		MsmFileBookingCheckpoint::requireRuntime();
		if (!($save instanceof MsmFileBookingCheckpoint)) { throw new RuntimeException('MSMCoreGuardedSessionUnsupported'); }
		$save->requireBinding();
	}
	foreach ($state['ids'] as $id) {
		$row = $state['rows'][$id];
		if ($row['errors'] || ($row['overlaps'] && empty($state['overlap'][$id]))) {
			$state['results'][$id] = msmBookingPlaceholderResult('skipped', 'MSMNotConfirmed', 'not_selected');
			$save($state); continue;
		}
		$row['_profile'] = $state['profile'] ?? null;
		$result = $checkpointRequired
			? $service->book($id, $row, $state['options'], $user, !empty($state['overlap'][$id]), $save)
			: $service->book($id, $row, $state['options'], $user, !empty($state['overlap'][$id]));
		$stop = !empty($result['stop']) || ($checkpointRequired && (($result['completion'] ?? '') !== 'nonterminal_acknowledged'
			|| !in_array($result['status'], array('success', 'failed', 'skipped'), true)
			|| ($result['status'] !== 'success' && ($result['rollback'] ?? '') !== 'confirmed'))); // Decide before checkpoints or any post-completion effect.
		if ($checkpointRequired) {
			$result['stop'] = $stop;
			// Completion, file, attachment and transport are distinct evidence.
			// A committed contribution must not become a failed DB operation
			// because a later external effect was unverified.
			$result['attachment_status'] = !empty($state['options']['invoice']) && !empty($state['options']['sendmail'])
				? 'not_processed' : 'not_required';
		}
		$member = $result['_member'] ?? null; unset($result['_member']);
		if ($stop) {
			$state['results'][$id] = $result;
			if ($checkpointRequired && $result['status'] === 'success') {
				$state['results'][$id]['mail'] = 'not_processed';
				$state['results'][$id]['attachment_status'] = 'not_processed';
				if (!empty($result['invoice'])) { $state['results'][$id]['invoice']['pdf'] = array('status' => 'not_processed', 'message' => 'MSMPdfNotProcessed'); }
			}
			msmStopUnprocessed($state, $id); $state['phase'] = 'done';
			msmSaveBookingCheckpoint($state, $save, $checkpointRequired);
			return $state; // Only the fixed DB-independent checkpoint may follow terminal completion.
		}
		if ($result['status'] === 'success' && $state['options']['sendmail']) { $result['mail'] = 'unknown'; }
		$state['results'][$id] = $result;
		if (!msmSaveBookingCheckpoint($state, $save, $checkpointRequired)) { msmStopUnprocessed($state, $id); return $state; } // No automatic rebook/resend.
		if ($result['status'] === 'success') {
			try {
				if ($context !== null) { $context->requireEffectContext(); }
			} catch (MsmDatabaseContextChanged $e) {
				return msmStopForDatabaseContext($state, $id, $save, $checkpointRequired);
			}
			if (!empty($state['options']['invoice'])) {
				$state['results'][$id]['invoice']['pdf'] = array('status' => 'unknown', 'message' => 'MSMPdfInterrupted');
				if (!msmSaveBookingCheckpoint($state, $save, $checkpointRequired)) { msmStopUnprocessed($state, $id); return $state; }
				if ($checkpointRequired) {
					try { $save->requirePostCommitEffect((int) $id, 'pdf'); }
					catch (Throwable $e) { $state['checkpoint_failed'] = true; msmStopUnprocessed($state, $id); return $state; }
				}
				try {
					if ($context !== null) { $context->requireEffectContext(); }
					$document = array('status'=>'failed', 'message'=>'MSMPdfGenerationFailed');
					if ($pdf !== null) {
						$invoice = $state['results'][$id]['invoice'];
						$document = ($state['profile']['profile'] ?? null) === 'PostgreSQLGuarded'
							? $pdf->generateWithEvidence($invoice, $user, $save, (int) $id)
							: $pdf->generate($invoice, $user);
					}
					// The adapter returned, but its outcome has yet to be verified and saved.
					if ($context !== null) { $context->requireCurrentAfterEffect($pdf !== null && (!is_array($document) || ($document['status'] ?? null) !== 'failed')); }
					$state['results'][$id]['invoice']['pdf'] = $document;
					if (!is_array($state['results'][$id]['invoice']['pdf'])
						|| !in_array($state['results'][$id]['invoice']['pdf']['status'] ?? '', array('verified', 'failed', 'unknown'), true)) {
						throw new RuntimeException('MSMPdfUnknown');
					}
				} catch (MsmDatabaseContextChanged $e) {
					if (!$e->effectStarted()) {
						$state['results'][$id]['invoice']['pdf'] = array('status' => 'not_processed', 'message' => 'MSMPdfNotProcessed');
					}
					return msmStopForDatabaseContext($state, $id, $save, $checkpointRequired);
				} catch (Throwable $e) {
					if (!$checkpointRequired) { throw $e; }
					$state['results'][$id]['invoice']['pdf'] = array('status' => 'unknown', 'message' => 'MSMPdfUnknown');
				}
				if (($state['results'][$id]['invoice']['pdf']['status'] ?? null) === 'unknown' && $checkpointRequired) {
					// A partially written document may have escaped an exception.
					// STOP other members, never regenerate or dispatch SMTP.
					$state['results'][$id]['mail'] = 'not_processed';
					$state['results'][$id]['attachment_status'] = 'not_processed';
					msmStopUnprocessed($state, $id); $state['phase'] = 'done';
					msmSaveBookingCheckpoint($state, $save, true);
					return $state;
				}
				if (!msmSaveBookingCheckpoint($state, $save, $checkpointRequired)) {
					if ($checkpointRequired) {
						// PDF may exist, but its verified descriptor could not be
						// durably checkpointed. Never imply verified persistence.
						$state['results'][$id]['invoice']['pdf'] = array('status'=>'unknown','message'=>'MSMPdfUnknown');
						$state['results'][$id]['mail'] = 'not_processed';
						$state['results'][$id]['attachment_status'] = 'not_processed';
					}
					msmStopUnprocessed($state, $id); return $state;
				}
			}
			$invoice = $state['results'][$id]['invoice'] ?? null;
			$isolatedSmtpFailure = false; $mailAdmissionBlocked = false;
			if ($checkpointRequired) {
				if (empty($state['options']['sendmail'])) {
					$state['results'][$id]['mail'] = 'not_selected';
				} elseif ($invoice !== null && ($invoice['pdf']['status'] ?? null) !== 'verified') {
					// A failed PDF is not a transport failure or a successful attachment.
					$state['results'][$id]['mail'] = 'attachment_missing';
					$state['results'][$id]['attachment_status'] = 'missing';
				} else {
					// 'unknown' was durably persisted before hooks/SMTP.
					if (!msmSaveBookingCheckpoint($state, $save, true)) { msmStopUnprocessed($state, $id); return $state; }
					try { $save->requirePostCommitEffect((int) $id, 'mail'); }
					catch (Throwable $e) { $state['checkpoint_failed'] = true; msmStopUnprocessed($state, $id); return $state; }
					try {
						// Only the production adapter exposes separately derived
						// evidence. Fail closed instead of pretending a legacy spy
						// is an authoritative real-file/transport verifier.
						if ($context !== null) { $context->requireEffectContext(); }
						$delivery = $mailer->sendWithEvidence($member, $row, $user, true, $invoice, $save, (int) $id);
						$qualified = is_array($delivery)
							&& msmValidMailAttachmentEvidence($delivery, $invoice !== null)
							&& msmValidMailContinuationEvidence($delivery);
						if ($context !== null) {
							$context->requireCurrentAfterEffect(!$qualified || in_array($delivery['mail'], array('transport', 'hook', 'unknown'), true));
						}
						if (!$qualified) { throw new RuntimeException('MSMMailUnknown'); }
					} catch (MsmDatabaseContextChanged $e) {
						return msmStopForDatabaseContext($state, $id, $save, $checkpointRequired, $e->effectStarted());
					} catch (Throwable $e) {
						// F38-06: contribution-only mails have no invoice attachment.
						$delivery = array('mail' => 'unknown',
							'attachment' => $invoice !== null ? 'unknown' : 'not_required');
					}
					$isolatedSmtpFailure = ($state['profile']['profile'] ?? null) === 'CoreGuarded'
						&& ($delivery['continuation'] ?? null) === 'isolated_smtp_failure';
					$mailAdmissionBlocked = ($delivery['continuation'] ?? null) === 'blocked';
					$state['results'][$id]['mail'] = $delivery['mail'];
					$state['results'][$id]['attachment_status'] = $delivery['attachment'];
				}
			} else {
				try {
					if ($context !== null) { $context->requireEffectContext(); }
					$mail = $mailer->send($member, $row, $user, $state['options']['sendmail'], $invoice);
					if ($context !== null) { $context->requireCurrentAfterEffect(!empty($state['options']['sendmail'])); }
					$state['results'][$id]['mail'] = $mail;
				} catch (MsmDatabaseContextChanged $e) {
					return msmStopForDatabaseContext($state, $id, $save, $checkpointRequired, $e->effectStarted());
				}
			}
			if ($checkpointRequired && ($mailAdmissionBlocked || ($state['results'][$id]['mail'] === 'unknown' && !$isolatedSmtpFailure))) {
				// Stop on unqualified effects or failed admission; preserve evidence.
				msmStopUnprocessed($state, $id); $state['phase'] = 'done';
				msmSaveBookingCheckpoint($state, $save, true);
				return $state;
			}
			if (!msmSaveBookingCheckpoint($state, $save, $checkpointRequired, $isolatedSmtpFailure ? (int) $id : null)) {
				if ($checkpointRequired) {
					// Transport may have occurred but its result could not be
					// durably checkpointed; preserve DB and PDF status only.
					$state['results'][$id]['mail'] = 'unknown';
					$state['results'][$id]['attachment_status'] = $invoice !== null ? 'unknown' : 'not_required';
				}
				msmStopUnprocessed($state, $id); return $state;
			}
			if ($isolatedSmtpFailure) {
				try { $service->requireIsolatedMailContinuation(); }
				catch (Throwable $e) {
					msmStopUnprocessed($state, $id); $state['phase'] = 'done';
					msmSaveBookingCheckpoint($state, $save, true);
					return $state;
				}
			}
		}
	}
	$state['phase'] = 'done'; msmSaveBookingCheckpoint($state, $save, $checkpointRequired);
	return $state;
}

/** Finite combinations; never infer successful transport from a stray adapter
 * status. The invoice-less mail path must not invent invoice attachments.
 */
function msmValidMailAttachmentEvidence(array $delivery, $withInvoice)
{
	$mail = $delivery['mail'] ?? null;
	$attachment = $delivery['attachment'] ?? null;
	if (!is_string($mail) || !is_string($attachment)) { return false; }
	if (!$withInvoice) {
		return $attachment === 'not_required'
			&& in_array($mail,array('transport','hook','failed','denied','missing','disabled','unknown'),true);
	}
	$allowed = array(
		'transport' => 'verified_for_transport',
		'hook' => 'verified_before_hook',
		'attachment_missing' => 'missing',
		'unknown' => 'unknown',
		'failed' => 'not_sent',
		'disabled' => 'not_sent',
		'denied' => 'not_sent',
		'missing' => 'not_sent',
	);
	return isset($allowed[$mail]) && $attachment === $allowed[$mail];
}
/** Only a qualified unknown SMTP outcome can authorize continuation. */
function msmValidMailContinuationEvidence(array $delivery)
{
	if (!array_key_exists('continuation', $delivery)) { return true; }
	return ($delivery['continuation'] === 'isolated_smtp_failure' && $delivery['mail'] === 'unknown')
		|| ($delivery['continuation'] === 'blocked' && $delivery['mail'] === 'denied');
}
/** Preserve acknowledged business results and any already verified document. */
function msmStopForDatabaseContext(array $state, $id, callable $save, $coreGuarded, $mailUncertain = false)
{
	$result = &$state['results'][$id];
	$result['stop'] = true;
	$mailSelected = !empty($state['options']['sendmail']);
	$result['mail'] = $mailSelected ? ($mailUncertain ? 'unknown' : 'not_processed') : 'not_selected';
	$result['attachment_status'] = 'not_required';
	if (!empty($result['invoice'])) {
		if (!is_array($result['invoice']['pdf'] ?? null)) {
			$result['invoice']['pdf'] = array('status' => 'not_processed', 'message' => 'MSMPdfNotProcessed');
		}
		if ($mailSelected) { $result['attachment_status'] = $mailUncertain ? 'unknown' : 'not_processed'; }
	}
	msmStopUnprocessed($state, $id);
	$state['phase'] = 'done';
	msmSaveBookingCheckpoint($state, $save, $coreGuarded);
	return $state;
}

/** Mark only following selected slots, preserving the acknowledged current result. */
function msmStopUnprocessed(array &$state, $current)
{
	$after = false;
	foreach ($state['ids'] as $id) {
		if ($after) { $state['results'][$id] = msmBookingPlaceholderResult('not_processed', 'MSMBatchStopped', 'not_selected'); }
		if ($id === $current) { $after = true; }
	}
	$state['batch_stop'] = true;
}
/** E15: failed persistence never changes an acknowledged DB result or permits retry. */
function msmSaveBookingCheckpoint(array &$state, callable $save, $coreGuarded, $isolatedMailId = null)
{
	try {
		$saved = $isolatedMailId === null ? $save($state) : $save($state, $isolatedMailId);
		if ($saved === false) { throw new RuntimeException('MSMSessionFailure'); }
		return true;
	} catch (Throwable $e) {
		if (!$coreGuarded) { throw $e; }
		$state['phase'] = 'processing'; $state['batch_stop'] = true;
		$state['checkpoint_failed'] = true; $state['flash'] = 'MSMSessionFailure';
		return false;
	}
}

/** Recheck object access for result links without changing the completed operation. */
function msmResultAccess($db, $user, array $state, MsmDatabaseContext $context = null)
{
	$access = array();
	foreach ($state['results'] ?? array() as $id => $result) {
		$access[$id] = array('invoice' => false, 'customer' => false);
		if (empty($result['invoice']['id'])) { continue; }
		try {
			if (!empty($user->socid) || !isModEnabled('invoice') || !isModEnabled('societe')
				|| !$user->hasRight('facture', 'lire') || !$user->hasRight('societe', 'lire')) { continue; }
			if ($context !== null) { $context->requireCurrent(); }
			require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
			$invoice = new Facture($db);
			if ($invoice->fetch((int) $result['invoice']['id']) > 0
				&& (int) $invoice->entity === (int) $result['invoice']['entity']
				&& (int) $invoice->socid === (int) $result['invoice']['customer_id']
				&& in_array((int) $invoice->entity, array_map('intval', explode(',', getEntity('invoice'))), true)
				&& checkUserAccessToObject($user, array('facture'), $invoice, '', '', 'fk_soc')) { $access[$id]['invoice'] = true; }
			if (!empty($result['invoice']['customer_created']) && $user->hasRight('societe', 'lire')) {
				if ($context !== null) { $context->requireCurrent(); }
				require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
				$customer = new Societe($db);
				if ($customer->fetch((int) $result['invoice']['customer_id']) > 0
					&& in_array((int) $customer->entity, array_map('intval', explode(',', getEntity('societe'))), true)
					&& checkUserAccessToObject($user, array('societe'), $customer)) { $access[$id]['customer'] = true; }
			}
			if ($context !== null) { $context->requireCurrent(); }
		} catch (Throwable $ignored) { $access[$id] = array('invoice' => false, 'customer' => false); }
	}
	return $access;
}
