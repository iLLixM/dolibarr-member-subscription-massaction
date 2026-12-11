<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
define('CSRFCHECK_WITH_TOKEN', '1');
$loaded = false;
$candidates = array();
if (!empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) { $candidates[] = rtrim($_SERVER['CONTEXT_DOCUMENT_ROOT'], '/').'/main.inc.php'; }
if (!empty($_SERVER['SCRIPT_FILENAME'])) { $candidates[] = dirname($_SERVER['SCRIPT_FILENAME'], 4).'/main.inc.php'; }
$candidates[] = dirname(__DIR__, 3).'/main.inc.php';
foreach (array_unique($candidates) as $bootstrap) {
	if (is_file($bootstrap)) { require_once $bootstrap; $loaded = true; break; }
}
if (!$loaded) { http_response_code(500); exit('Dolibarr bootstrap unavailable.'); }
require_once __DIR__.'/../lib/membersubscriptionmassaction.lib.php';
require_once __DIR__.'/../lib/profile.lib.php';
require_once __DIR__.'/../lib/preview_renderer.lib.php';
$langs->load('membersubscriptionmassaction@membersubscriptionmassaction');
if (empty($user->admin) || !empty($user->socid) || !isModEnabled('membersubscriptionmassaction')) { accessforbidden(); }
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, array('GET', 'POST'), true)) { http_response_code(405); header('Allow: GET, POST'); exit; }
$error = ''; $saved = false; $current = null;
$check = $method === 'POST' && ($_POST['action'] ?? null) === 'check';
$checkError = '';
$diagnostic = null;
$saveBatch = $method === 'POST' && ($_POST['action'] ?? null) === 'save_batch';
$batchMessage = $saveBatch ? 'MSMBatchSetupUnavailable' : '';
$batchSaved = false;
$saveReplacement = $method === 'POST' && ($_POST['action'] ?? null) === 'save_replace_core';
$replacementMessage = $saveReplacement ? 'MSMReplaceCoreUnavailable' : '';
$replacementSaved = false;
try {
	if ($check) { msmValidateProfileCheck($_POST, $_SESSION, $user, $method, $conf->entity ?? null); }
	$databaseContext = new MsmDatabaseContext($db);
	$moduleDb = $databaseContext->driver();
	if ($check) {
		$diagnostic = msmAssessTransactionProfiles($databaseContext, (int) $conf->entity);
		$current = $diagnostic['current'];
	} elseif ($saveBatch) {
		try {
			msmConfigureBatchLimit($_POST, $_SESSION, $user, $method, $databaseContext);
			$batchMessage = 'MSMBatchSetupSaved';
			$batchSaved = true;
		} catch (Throwable $e) {
			if (in_array($e->getMessage(), array('NotEnoughPermissions', 'MSMInvalidForm',
				'MSMBatchSetupInvalidInput', 'MSMBatchSetupUnconfirmed'), true)) { $batchMessage = $e->getMessage(); }
		}
	} elseif ($saveReplacement) {
		try {
			msmConfigureCoreMassAction($_POST, $_SESSION, $user, $method, $databaseContext);
			$replacementMessage = 'MSMReplaceCoreSaved';
			$replacementSaved = true;
		} catch (Throwable $e) {
			if (in_array($e->getMessage(), array('NotEnoughPermissions', 'MSMInvalidForm', 'MSMReplaceCoreInvalid',
				'MSMReplaceCoreOverride', 'MSMReplaceCoreUnconfirmed'), true)) { $replacementMessage = $e->getMessage(); }
		}
	}
	if (!$check) {
		$profiles = new MsmTransactionProfile($moduleDb, new MsmDatabaseState($moduleDb, $databaseContext), (int) $conf->entity);
		if ($method === 'POST' && !$saveBatch && !$saveReplacement) { $profiles->configure($_POST, $_SESSION, $user, $method); $saved = true; }
		$current = $profiles->current();
	}
} catch (Throwable $e) {
	if ($check) {
		$checkError = in_array($e->getMessage(), array('MSMInvalidForm', 'NotEnoughPermissions', 'MSMDebugBarDatabaseUnsupported', 'MSMDatabaseUnsupported'), true)
			? $e->getMessage() : 'MSMProfileCheckCommonUnavailable';
	} else {
		$error = msmProfileError($e->getMessage()) || in_array($e->getMessage(), array('MSMInvalidForm', 'NotEnoughPermissions', 'MSMDatabaseUnsupported'), true) ? $e->getMessage() : 'MSMProfileUnavailable';
	}
}
header('Cache-Control: no-store');
llxHeader('', $langs->trans('MSMProfileSetup'));
print load_fiche_titre($langs->trans('MSMProfileSetup'));
print '<p>'.msmText('MSMProfileSetupHelp').'</p>';
if ($error) { print '<div class="error">'.msmText($error).'</div>'; }
if ($saved) { print '<div class="ok">'.msmText('MSMProfileSaved').'</div>'; }
if ($current !== null) {
	if ($current['reason']) { print '<div class="warning">'.msmText($current['reason']).'</div>'; }
	print '<form method="post"><input type="hidden" name="token" value="'.dol_escape_htmltag(newToken()).'">';
	print '<input type="hidden" name="revision" value="'.dol_escape_htmltag($current['revision']).'">';
	print '<label>'.msmText('MSMProfileSelect').' <select name="profile" required><option value="">'.msmText('MSMProfileSelect').'</option>';
	foreach (MsmTransactionProfile::choices($current['family']) as $choice) {
		print '<option value="'.dol_escape_htmltag($choice).'"'.($choice === $current['profile'] ? ' selected' : '').'>'.msmText('MSMProfile'.$choice).'</option>';
	}
	print '</select></label> <button class="button" name="action" value="save">'.msmText('Save').'</button></form>';
}
print load_fiche_titre($langs->trans('MSMProfileCheckTitle'));
print '<form method="post"><input type="hidden" name="token" value="'.dol_escape_htmltag(newToken()).'">';
print '<button type="submit" class="button" name="action" value="check">'.msmText('MSMProfileCheckAction').'</button></form>';
if ($checkError) { print '<p class="error">'.msmText($checkError).'</p>'; }
if ($diagnostic !== null) {
	$families = array('mysql' => 'Oracle MySQL', 'mariadb' => 'MariaDB', 'postgresql' => 'PostgreSQL');
	$driverLabel = $moduleDb->type === 'pgsql' ? 'pgsql' : 'mysqli';
	$database = trim(($families[$diagnostic['family']] ?? '').' '.($diagnostic['version'] ?? ''));
	print '<table class="noborder centpercent"><tr class="liste_titre"><th>'.msmText('Parameter').'</th><th>'.msmText('Value').'</th></tr>';
	print '<tr class="oddeven"><td>'.msmText('MSMProfileCheckDatabase').'</td><td>'
		.($database === '' ? msmText('MSMProfileCheckUnverified') : dol_escape_htmltag($database)).' ('.$driverLabel.')</td></tr>';
	print '<tr class="oddeven"><td>'.msmText('MSMProfileCheckCommon').'</td><td>'.msmText('MSMProfileCheck'.$diagnostic['common'])
		.'<br>'.msmText($diagnostic['hint']).'</td></tr>';
	foreach ($diagnostic['profiles'] as $profile => $assessment) {
		print '<tr class="oddeven"><td>'.msmText('MSMProfile'.$profile).'</td><td>'.msmText('MSMProfileCheck'.array_shift($assessment));
		foreach ($assessment as $hint) { print '<br>'.msmText($hint); }
		print '</td></tr>';
	}
	$configured = 'MSMProfileCheckUnverified';
	if ($current !== null) {
		$configured = !$current['configured'] ? 'MSMProfileCheckNotConfigured'
			: ($current['profile'] ? 'MSMProfile'.$current['profile'] : 'MSMProfileInvalid');
	}
	$recommended = $diagnostic['recommended'];
	print '<tr class="oddeven"><td>'.msmText('MSMProfileCheckConfigured').'</td><td>'.msmText($configured).'</td></tr>';
	print '<tr class="oddeven"><td>'.msmText('MSMProfileCheckRecommendation').'</td><td>'
		.msmText($recommended ? 'MSMProfile'.$recommended : 'MSMProfileCheckNoRecommendation').'</td></tr></table>';
	if ($recommended && $current !== null && $current['configured'] && $current['profile'] && $current['profile'] !== $recommended) {
		print '<p>'.msmText('MSMProfileCheckMismatch').'</p>';
	}
	if ($diagnostic['family'] === 'mysql') { print '<p>'.msmText('MSMProfileCheckOracleBoundary').'</p>'; }
	print '<p>'.msmText('MSMProfileCheckLimits').'</p>';
}

$limits = msmBatchLimits();
print load_fiche_titre($langs->trans('MSMBatchSetup'));
if ($batchMessage) { print '<div class="'.($batchSaved ? 'ok' : 'error').'">'.msmText($batchMessage).'</div>'; }
print '<form method="post"><input type="hidden" name="token" value="'.dol_escape_htmltag(newToken()).'">';
print '<table class="noborder centpercent"><tr class="liste_titre"><th>'.msmText('Parameter').'</th><th>'.msmText('Value').'</th></tr>';
print '<tr class="oddeven"><td><label for="batch_limit">'.msmText('MSMBatchSetupMaximum').'</label></td><td>';
print '<input type="number" name="batch_limit" id="batch_limit" min="1" max="'.MSM_BATCH_LIMIT_MAX.'" step="1" value="'.$limits['module'].'">';
print '<br><span class="opacitymedium">'.msmText('MSMBatchSetupRange', MSM_BATCH_LIMIT_MAX, MSM_BATCH_LIMIT_DEFAULT).'</span></td></tr>';
print '<tr class="oddeven"><td>'.msmText('MSMBatchSetupCurrent').'</td><td>';
if ($limits['defaulted']) {
	print msmText('MSMBatchSetupDefault', $limits['module']);
} elseif ($limits['configured'] === null) {
	print msmText('MSMBatchSetupInvalid', $limits['module']);
} elseif ($limits['configured'] > $limits['module']) {
	print msmText('MSMBatchSetupCapped', $limits['configured'], $limits['module']);
} else {
	print $limits['configured'];
}
print '</td></tr><tr class="oddeven"><td>'.msmText('MSMBatchSetupCore').'</td><td>';
if (!$limits['core_configured']) {
	print msmText('MSMBatchSetupCoreDefault', $limits['core']);
} elseif (!$limits['core']) {
	print msmText('MSMBatchSetupCoreInvalid');
} else {
	print $limits['core'];
	if ($limits['core'] < $limits['module']) { print ' '.msmText('MSMBatchSetupCoreRestricts'); }
}
print '</td></tr><tr class="oddeven"><td>'.msmText('MSMBatchSetupEffective').'</td><td>'.$limits['effective'].'</td></tr></table>';
print '<p>'.msmText('MSMBatchSetupCapacity').'</p>';
print '<button type="submit" class="button" name="action" value="save_batch">'.msmText('Save').'</button></form>';

print load_fiche_titre($langs->trans('MSMMassActionSetup'));
if ($replacementMessage) { print '<div class="'.($replacementSaved ? 'ok' : 'error').'">'.msmText($replacementMessage).'</div>'; }
print '<form method="post"><input type="hidden" name="token" value="'.dol_escape_htmltag(newToken()).'">';
print '<p><label><input type="checkbox" name="replace_core_massaction" value="1"'
	.(msmReplaceCoreMassAction() ? ' checked' : '').'> '.msmText('MSMReplaceCoreLabel').'</label></p>';
print '<p>'.msmText('MSMReplaceCoreHelp').'</p>';
print '<button type="submit" class="button" name="action" value="save_replace_core">'.msmText('Save').'</button></form>';

llxFooter(); if (!$check && isset($databaseContext)) {
	try { $databaseContext->requireCurrent(); $db->close(); }
	catch (MsmDatabaseContextChanged $ignored) {} // Never close a replacement handler.
}
