<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once __DIR__.'/../class/corecompatibility.class.php';
require_once __DIR__.'/batch.lib.php';

const MSM_REPLACE_CORE_MASSACTION_SETTING = 'MEMBERSUBSCRIPTIONMASSACTION_REPLACE_CORE_MASSACTION';

/** Only the explicit effective value 1 enables replacement. */
function msmReplaceCoreMassAction()
{
	global $conf;
	return in_array($conf->global->{MSM_REPLACE_CORE_MASSACTION_SETTING} ?? null, array('1', 1), true);
}

function msmConfigureCoreMassAction(array $post, array $session, $user, $method, MsmDatabaseContext $context)
{
	if (empty($user->admin) || !msmPositiveBatchLimit($user->id ?? null, 0) || !empty($user->socid)
		|| !isModEnabled('membersubscriptionmassaction')) {
		throw new RuntimeException('NotEnoughPermissions');
	}
	if ($method !== 'POST' || ($post['action'] ?? null) !== 'save_replace_core'
		|| array_diff(array_keys($post), array('action', 'token', 'replace_core_massaction'))
		|| !msmValidCsrf($post['token'] ?? null, $session)) {
		throw new RuntimeException('MSMInvalidForm');
	}
	$value = array_key_exists('replace_core_massaction', $post) ? $post['replace_core_massaction'] : '0';
	if (!in_array($value, array('0', '1'), true)) { throw new InvalidArgumentException('MSMReplaceCoreInvalid'); }
	// Match Core's precedence when this row is read on a subsequent request.
	$key = 'DOLIBARR_'.MSM_REPLACE_CORE_MASSACTION_SETTING;
	$override = $_SERVER[$key] ?? $_ENV[$key] ?? null;
	if ($override !== null && $override !== $value) { throw new RuntimeException('MSMReplaceCoreOverride'); }
	msmStoreModuleSetupSetting(MSM_REPLACE_CORE_MASSACTION_SETTING, $value, 'Replace standard subscription mass action',
		'MSMReplaceCoreUnavailable', 'MSMReplaceCoreUnconfirmed', $context);
}

/**
 * Check the module and existing core permissions; external users are excluded.
 * @param User $user Current user
 * @return bool
 */
function msmCanUse($user)
{
	try { MsmCoreCompatibility::current(); MsmCoreCompatibility::methods($user, array('hasRight' => 3)); } catch (RuntimeException $e) { return false; }
	if (!function_exists('isModEnabled') || !function_exists('getEntity') || !function_exists('restrictedArea')) { return false; }
	return is_callable(array($user, 'hasRight')) && !empty($user->id) && empty($user->socid)
		&& isModEnabled('membersubscriptionmassaction') && isModEnabled('member')
		&& $user->hasRight('adherent', 'lire') && $user->hasRight('adherent', 'cotisation', 'creer');
}

/**
 * Validate the uncoerced selection before any object access. Duplicates are rejected.
 * @param mixed $input Raw selection
 * @param int $limit Configured maximum
 * @return int[] Positive, unique IDs in selection order
 * @throws InvalidArgumentException
 */
function msmSelectionIds($input, $limit)
{
	if (!is_array($input) || !$input || $limit < 1 || count($input) > $limit) {
		throw new InvalidArgumentException('MSMInvalidSelection');
	}
	$ids = array();
	foreach ($input as $value) {
		if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]*$/D', (string) $value)
			|| strlen((string) $value) > strlen((string) PHP_INT_MAX)
			|| (strlen((string) $value) === strlen((string) PHP_INT_MAX) && strcmp((string) $value, (string) PHP_INT_MAX) > 0)) {
			throw new InvalidArgumentException('MSMInvalidSelection');
		}
		$id = (int) $value;
		if (isset($ids[$id])) {
			throw new InvalidArgumentException('MSMInvalidSelection');
		}
		$ids[$id] = $id;
	}
	return array_values($ids);
}

/**
 * Check every selected object without disclosing which object was inaccessible.
 * @param int[] $ids Validated IDs
 * @param callable $canAccess Object access check
 * @return void
 * @throws RuntimeException
 */
function msmCheckAccess(array $ids, callable $canAccess)
{
	foreach ($ids as $id) {
		if (!$canAccess($id)) {
			throw new RuntimeException('MSMSelectionUnavailable');
		}
	}
}

/**
 * Reuse core object loading and access checks, including shared entity rules.
 * @param DoliDB $db Database handler
 * @param User $user Current user
 * @param int[] $ids Validated IDs
 * @return void
 */
function msmCheckMembers($db, $user, array $ids)
{
	MsmCoreCompatibility::load('adherents/class/adherent.class.php', 'Adherent', array('fetch' => 6));
	$entities = array_map('intval', explode(',', getEntity('adherent')));
	msmCheckAccess($ids, static function ($id) use ($db, $user, $entities) {
		$member = new Adherent($db);
		return $member->fetch($id, '', 0, '', false, false) > 0
			&& in_array((int) $member->entity, $entities, true)
			&& restrictedArea($user, 'adherent', $id, '', '', 'socid', 'rowid', 0, 1) > 0;
	});
}

/**
 * Require the existing session CSRF token, even when global token checks are disabled.
 * @param mixed $token Supplied POST token
 * @param array $session Current session
 * @return bool
 */
function msmValidCsrf($token, array $session)
{
	return is_string($token) && $token !== '' && isset($session['token'])
		&& is_string($session['token']) && hash_equals($session['token'], $token);
}

/**
 * Create a short-lived selection. No business values are accepted or stored.
 * @param array $session Session storage
 * @param int[] $ids Validated IDs
 * @param int $owner User ID
 * @param int $entity Current entity
 * @param int $now Current timestamp
 * @return string Opaque identifier
 */
function msmCreateRun(array &$session, array $ids, $owner, $entity, $now)
{
	if ($owner < 1 || $entity < 1) {
		throw new InvalidArgumentException('MSMInvalidRun');
	}
	$ids = msmSelectionIds($ids, count($ids));
	$runs = isset($session['membersubscriptionmassaction']) && is_array($session['membersubscriptionmassaction'])
		? $session['membersubscriptionmassaction'] : array();
	foreach ($runs as $key => $run) {
		if (!is_array($run) || !isset($run['expires']) || $run['expires'] <= $now) {
			unset($runs[$key]);
		}
	}
	while (count($runs) >= 5) {
		array_shift($runs);
	}
	$token = bin2hex(random_bytes(16));
	$runs[$token] = array('owner' => (int) $owner, 'entity' => (int) $entity, 'expires' => $now + 900, 'ids' => $ids);
	$session['membersubscriptionmassaction'] = $runs;
	return $token;
}

/**
 * Read a run without mutating session state. Permissions are rechecked by the caller.
 * @param array $session Session storage
 * @param mixed $token Opaque identifier
 * @param int $owner User ID
 * @param int $entity Current entity
 * @param int $now Current timestamp
 * @return array Valid run
 * @throws RuntimeException
 */
function msmReadRun(array $session, $token, $owner, $entity, $now)
{
	$run = msmReadOwnedRun($session['membersubscriptionmassaction'] ?? null, $token, $owner, $entity);
	if ($run['expires'] <= $now) { throw new RuntimeException('MSMInvalidRun'); }
	return $run;
}

/** Match the original session bucket, opaque key, actor and entity before applying a deadline. */
function msmReadOwnedRun($runs, $token, $owner, $entity)
{
	if (!is_string($token) || !preg_match('/^[a-f0-9]{32}$/D', $token)) {
		throw new RuntimeException('MSMInvalidRun');
	}
	$run = is_array($runs) ? ($runs[$token] ?? null) : null;
	if (!is_array($run) || !isset($run['owner'], $run['entity'], $run['expires'], $run['ids'])
		|| $run['owner'] !== (int) $owner || $run['entity'] !== (int) $entity || !is_int($run['expires'])) {
		throw new RuntimeException('MSMInvalidRun');
	}
	return $run;
}

/** Prepare the state written under the existing session lock. Only this write can advance retention. */
function msmRetainBookingResult(array $current, array $updated, $advance = true)
{
	unset($updated['result_expires']);
	if (is_int($current['result_expires'] ?? null)) { $updated['result_expires'] = $current['result_expires']; }
	if ($advance && is_int($current['expires'] ?? null) && ($current['phase'] !== $updated['phase']
		|| ($current['results'] ?? null) !== ($updated['results'] ?? null))) {
		$updated['result_expires'] = time() + 3600;
	}
	return $updated;
}

/** PHP may report a failed session write as a warning even with a true return value. */
function msmWriteBookingSession()
{
	set_error_handler(static function () { throw new RuntimeException('MSMSessionFailure'); });
	try {
		if (!session_write_close()) { throw new RuntimeException('MSMSessionFailure'); }
	} finally {
		if (session_status() === PHP_SESSION_ACTIVE) { session_abort(); }
		restore_error_handler();
	}
	return true;
}

/**
 * Cancel only a valid run belonging to this user and entity.
 * @param array $session Session storage
 * @param mixed $token Opaque identifier
 * @param int $owner User ID
 * @param int $entity Entity
 * @param int $now Current timestamp
 * @return void
 */
function msmCancelRun(array &$session, $token, $owner, $entity, $now)
{
	msmReadRun($session, $token, $owner, $entity, $now);
	unset($session['membersubscriptionmassaction'][$token]);
}

/**
 * Fixed internal destination; request parameters never influence redirects.
 * @return string
 */
function msmListUrl()
{
	return DOL_URL_ROOT.'/adherents/list.php';
}
