<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require_once __DIR__.'/../class/transactionprofile.class.php';
require_once __DIR__.'/../class/filebookingcheckpoint.class.php';
/** Sync only unconsumed previews. No observer readiness, BEGIN, SET or row locks. */
function msmSyncPreviewProfile(array $state, $profiles, $user)
{
	if (in_array($state['phase'] ?? '', array('processing', 'done'), true)) { return $state; }
	$c = $profiles->current(); $binding = $profiles->binding($c, $user, $state['revision']);
	if (($state['profile'] ?? null) !== $binding) {
		$stale = isset($state['profile']) || $state['phase'] === 'confirm' || !empty($state['rows']);
		$state['phase'] = 'preview'; $state['rows'] = array(); $state['revision']++;
		$state['profile'] = $profiles->binding($c, $user, $state['revision']);
		if ($stale) { $state['flash'] = 'MSMProfileChanged'; }
	}
	$state['profile_notice'] = $c['reason'];
	foreach (array('invoice', 'autocreate', 'sendmail') as $feature) {
		if (!$c['features'][$feature]) { $state['options'][$feature] = false; }
	}
	return $state;
}
function msmProfileError($message)
{
	return in_array($message, array('MSMDebugBarDatabaseUnsupported', 'MSMProfileUnavailable', 'MSMProfileChanged', 'MSMProfileInvalid', 'MSMProfileSelectionRequired', 'MSMProfileFeatureUnavailable', 'MSMCoreGuardedPending', 'MSMEnhancedUnavailable', 'MSMCoreGuardedSessionUnsupported', 'MSMCoreGuardedLoggerUnsupported', 'MSMPostgreSQLCapabilities', 'MSMPostgreSQLDurability', 'MSMProfileSaveConflict'), true);
}

/** Authorization for the independent advisory POST. */
function msmValidateProfileCheck(array $post, array $session, $user, $method, $entity)
{
	if (empty($user->admin) || !msmPositiveBatchLimit($user->id ?? null, 0) || !empty($user->socid)
		|| !isModEnabled('membersubscriptionmassaction')) { throw new RuntimeException('NotEnoughPermissions'); }
	if ($method !== 'POST' || !msmPositiveBatchLimit($entity, 0) || ($post['action'] ?? null) !== 'check'
		|| array_diff(array_keys($post), array('token', 'action'))
		|| !msmValidCsrf($post['token'] ?? null, $session)) { throw new RuntimeException('MSMInvalidForm'); }
}

function msmRequireProfileCheckContext(MsmDatabaseContext $context)
{
	$context->requireCurrent();
	$db = $context->driver();
	$schema = $db->database_name ?? null;
	$depth = $db->transaction_opened ?? null;
	if ($db->prefix() !== MAIN_DB_PREFIX || (is_string($schema) && $schema !== ($GLOBALS['dolibarr_main_db_name'] ?? $schema))
		|| (msmPositiveBatchLimit($depth, 0) > 0)) {
		throw new MsmDatabaseContextChanged('MSMTransactionUnknown');
	}
	if (!is_string($schema) || $schema === '' || !in_array($depth, array(0, '0'), true)) {
		throw new RuntimeException('MSMDatabaseObservationUnavailable');
	}
}

/** Advisory only. Examine enhanced evidence before suggesting either MySQL profile. */
function msmMysqlProfileGuidance(MsmDatabaseState $observer, array $session)
{
	$ps = (string) $session['performance_schema'];
	$event = $ps === '1' ? $observer->advisoryMysqlEvent() : 'unavailable';
	if ($event === 'active') { throw new MsmDatabaseContextChanged('MSMTransactionUnknown'); }
	if ($ps === '0') {
		$enhanced = array('Unsuitable', 'MSMProfileCheckPSDisabled');
	} else {
		$isolation = $session['session_isolation'];
		$rr = $isolation === 'REPEATABLE-READ';
		$ended = $event === 'ended';
		$eventHints = array('ended' => 'MSMProfileCheckEnded', 'missing' => 'MSMProfileCheckEventMissing');
		$enhanced = array($rr && $ended ? 'Met' : 'Unverified', $eventHints[$event] ?? 'MSMProfileCheckPSUnverified');
		if (!$rr) {
			$enhanced[] = in_array($isolation, array('READ-UNCOMMITTED', 'READ-COMMITTED', 'SERIALIZABLE'), true)
				? 'MSMProfileCheckIsolation' : 'MSMProfileCheckIsolationUnavailable';
		} elseif ($ended) {
			$enhanced[] = 'MSMProfileCheckIsolationMet';
		}
	}
	try {
		MsmFileBookingCheckpoint::requireRuntime();
		$guarded = array('Met', 'MSMProfileCheckGuardedMet');
	} catch (Throwable $e) {
		$hints = array('MSMCoreGuardedSessionUnsupported' => 'MSMProfileCheckSession', 'MSMCoreGuardedLoggerUnsupported' => 'MSMProfileCheckLogger');
		$hint = $hints[$e->getMessage()] ?? '';
		$guarded = $hint ? array('Unsuitable', $hint) : array('Unverified', 'MSMProfileCheckGuardedUnverified');
	}
	return array('EnhancedMySQL' => $enhanced, 'CoreGuarded' => $guarded);
}

/** Results carry fixed reason keys and normalized values, never raw diagnostics. */
function msmAssessTransactionProfiles(MsmDatabaseContext $context, $entity)
{
	$result = array('family' => '', 'version' => null, 'common' => 'Unverified',
		'hint' => 'MSMProfileCheckCommonUnavailable', 'profiles' => array(), 'recommended' => '', 'current' => null);
	$db = $context->driver();
	$pg = ($db->type ?? null) === 'pgsql';
	if ($pg) { $result['hint'] = 'MSMProfileCheckPostgreSQLUnverified'; }
	$observer = new MsmDatabaseState($db, $context);
	try {
		msmRequireProfileCheckContext($context);
		$result['family'] = $observer->family();
		$result['version'] = $observer->observedVersion();
		MsmCoreCompatibility::current();
		if ($result['version'] === null) { return $result; }
		$pg = $result['family'] === 'postgresql';
		$maria = $result['family'] === 'mariadb';
		if (!$pg && version_compare($result['version'], $maria ? '10.11.0' : '8.4.0', '<')) {
			$result['common'] = 'Unsuitable'; $result['hint'] = 'MSMProfileCheckVersion';
			return $result;
		}
		if ($pg) {
			$context->postgresql()->requireCapabilities();
		} else {
			$session = $observer->advisorySession();
			$autocommit = (string) $session['autocommit'];
			$active = (string) $session['maria_active'];
			if ($autocommit === '0' || ($maria && $active === '1')) {
				throw new MsmDatabaseContextChanged('MSMTransactionUnknown');
			}
			if ($autocommit !== '1' || ($maria && $active !== '0')) { return $result; }
		}
		$result['hint'] = $pg ? 'MSMProfileCheckPostgreSQLRelations' : 'MSMProfileCheckEngines';
		foreach (array('adherent', 'adherent_type', 'subscription') as $table) {
			msmRequireProfileCheckContext($context);
			$observer->requireTransactionalTables(array($table), true);
		}
		msmRequireProfileCheckContext($context);
		if ($pg) {
			try {
				MsmFileBookingCheckpoint::requireRuntime();
				$assessments = array('PostgreSQLGuarded' => array('Met', 'MSMProfileCheckPostgreSQLMet'));
			} catch (RuntimeException $e) {
				$hint = $e->getMessage() === 'MSMCoreGuardedLoggerUnsupported' ? 'MSMProfileCheckLogger' : 'MSMProfileCheckSession';
				$assessments = array('PostgreSQLGuarded' => array('Unsuitable', $hint));
			}
		} else {
			$assessments = $maria ? array('MariaDBSnapshot' => array('Met', 'MSMProfileCheckMariaMet'))
				: msmMysqlProfileGuidance($observer, $session);
		}
		msmRequireProfileCheckContext($context);
		$result['common'] = 'Met'; $result['hint'] = $pg ? 'MSMProfileCheckPostgreSQLCommonMet' : 'MSMProfileCheckCommonMet'; $result['profiles'] = $assessments;
		foreach ($assessments as $profile => $assessment) {
			if ($assessment[0] === 'Met') { $result['recommended'] = $profile; break; }
		}
		try {
			$result['current'] = (new MsmTransactionProfile($db, $observer, $entity))->current();
			msmRequireProfileCheckContext($context);
		} catch (MsmDatabaseContextChanged $e) {
			throw $e;
		} catch (Throwable $e) {
			msmRequireProfileCheckContext($context);
			// Profile configuration may be unreadable under otherwise suitable observations.
		}
	} catch (MsmDatabaseContextChanged $e) {
		$result['common'] = 'Unsuitable'; $result['hint'] = $pg ? 'MSMProfileCheckPostgreSQLUnsafe' : 'MSMProfileCheckUnsafe';
		$result['profiles'] = array(); $result['recommended'] = ''; $result['current'] = null;
	} catch (Throwable $e) {
		$known = array('MSMCoreVersionUnsupported' => 'MSMProfileCheckCoreVersion', 'MSMDatabaseUnsupported' => 'MSMProfileCheckDatabaseUnsupported',
			'MSMTransactionUnsupported' => 'MSMProfileCheckEngines',
			'MSMPostgreSQLCapabilities' => $result['hint'] === 'MSMProfileCheckPostgreSQLRelations'
				? $result['hint'] : 'MSMPostgreSQLCapabilities',
			'MSMPostgreSQLDurability' => 'MSMPostgreSQLDurability');
		if (isset($known[$e->getMessage()])) {
			$result['common'] = 'Unsuitable'; $result['hint'] = $known[$e->getMessage()];
		}
	}
	return $result;
}
