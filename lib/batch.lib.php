<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
const MSM_BATCH_LIMIT_SETTING = 'MEMBERSUBSCRIPTIONMASSACTION_MAX_MEMBERS_PER_BATCH';
const MSM_BATCH_LIMIT_DEFAULT = 100;
const MSM_BATCH_LIMIT_MAX = 1000;

/** Parse positive integer configuration without truncation or overflow. */
function msmPositiveBatchLimit($value, $fallback)
{
	if (!is_int($value) && !is_string($value)) { return $fallback; }
	$value = (string) $value;
	if (!preg_match('/^[0-9]+$/D', $value)) { return $fallback; }
	$value = ltrim($value, '0');
	if ($value === '' || strlen($value) > strlen((string) PHP_INT_MAX)
		|| (strlen($value) === strlen((string) PHP_INT_MAX) && strcmp($value, (string) PHP_INT_MAX) > 0)) { return $fallback; }
	return (int) $value;
}
/** Resolve the request-local values for both setup and enforcement. */
function msmBatchLimits()
{
	global $conf;
	$raw = $conf->global->{MSM_BATCH_LIMIT_SETTING} ?? '';
	$configured = msmPositiveBatchLimit($raw, null);
	$module = min($configured ?? MSM_BATCH_LIMIT_DEFAULT, MSM_BATCH_LIMIT_MAX);
	$coreConfigured = isset($conf->global->MAIN_LIMIT_FOR_MASS_ACTIONS);
	$core = $coreConfigured ? msmPositiveBatchLimit($conf->global->MAIN_LIMIT_FOR_MASS_ACTIONS, 0) : MSM_BATCH_LIMIT_MAX;
	return array('module' => $module, 'configured' => $configured, 'defaulted' => $raw === '',
		'core' => $core, 'core_configured' => $coreConfigured, 'effective' => min($module, $core));
}

function msmBatchLimit()
{
	return msmBatchLimits()['effective'];
}

/** The empty field explicitly stores the default for the active entity. */
function msmSubmittedBatchLimit($raw)
{
	if (is_string($raw)) {
		$value = $raw === '' ? MSM_BATCH_LIMIT_DEFAULT : msmPositiveBatchLimit($raw, 0);
		if ($value >= 1 && $value <= MSM_BATCH_LIMIT_MAX) { return (string) $value; }
	}
	throw new InvalidArgumentException('MSMBatchSetupInvalidInput');
}

function msmBatchSettingRow($db, $sql)
{
	$result = $db->query($sql);
	if (!$result) { return null; }
	try {
		$row = $db->fetch_object($result);
		return $db->fetch_object($result) ? null : $row;
	} finally { $db->free($result); }
}

/** Ordinary admin save through the bound original driver. No booking admission or transaction control. */
function msmConfigureBatchLimit(array $post, array $session, $user, $method, MsmDatabaseContext $context)
{
	if (empty($user->admin) || !msmPositiveBatchLimit($user->id ?? null, 0) || !empty($user->socid)
		|| !isModEnabled('membersubscriptionmassaction')) {
		throw new RuntimeException('NotEnoughPermissions');
	}
	if ($method !== 'POST' || ($post['action'] ?? null) !== 'save_batch'
		|| array_diff(array_keys($post), array('action', 'token', 'batch_limit'))
		|| !msmValidCsrf($post['token'] ?? null, $session)) {
		throw new RuntimeException('MSMInvalidForm');
	}
	$value = msmSubmittedBatchLimit($post['batch_limit'] ?? null);
	msmStoreModuleSetupSetting(MSM_BATCH_LIMIT_SETTING, $value, 'Maximum members per batch',
		'MSMBatchSetupUnavailable', 'MSMBatchSetupUnconfirmed', $context);
}

/** Write and read back one validated entity setting on the original idle connection. */
function msmStoreModuleSetupSetting($setting, $value, $note, $unavailable, $unconfirmed, MsmDatabaseContext $context)
{
	global $conf;
	$entity = msmPositiveBatchLimit($conf->entity ?? null, 0);
	$db = $context->driver();
	$context->requireCurrent();
	$schema = $db->database_name ?? '';
	$prefix = $db->prefix();
	if (!$entity || !is_string($schema) || $schema === '' || $schema !== ($GLOBALS['dolibarr_main_db_name'] ?? $schema)
		|| $prefix !== MAIN_DB_PREFIX || !in_array($db->transaction_opened ?? null, array(0, '0'), true)) {
		throw new RuntimeException($unavailable);
	}
	$idle = static function ($row) use ($db, $context, $schema, $prefix) {
		$context->requireDatabase($row);
		return ($row->msm_schema ?? null) === $schema && $db->database_name === $schema && $db->prefix() === $prefix
			&& in_array($db->transaction_opened ?? null, array(0, '0'), true);
	};
	$observer = new MsmDatabaseState($db, $context);
	$family = $observer->family();
	$maria = $family === 'mariadb';
	$pg = $family === 'postgresql' ? $context->postgresql() : null;
	$observer->requireTransactionalTables(array('const'));
	$name = $db->encrypt($setting);
	$stored = $db->encrypt($value);
	$column = $db->decrypt('value');
	$table = $prefix.'const';
	$context->requireCurrent();
	// Oracle MySQL logical depth and autocommit do not exclude a hidden foreign transaction.
	if ($pg !== null) {
		$pg->requireCapabilities();
	} else {
		$mode = msmBatchSettingRow($db, 'SELECT DATABASE() AS msm_schema, @@autocommit AS enabled'.($maria ? ', @@in_transaction AS active' : ''));
		if (!$idle($mode) || (string) ($mode->enabled ?? '') !== '1' || ($maria && (string) ($mode->active ?? '') !== '0')) {
			throw new RuntimeException($unavailable);
		}
	}
	try {
		$update = $pg !== null ? ' ON CONFLICT (name, entity) DO UPDATE SET value = EXCLUDED.value'
			: ' ON DUPLICATE KEY UPDATE value = '.$stored.', tms = tms';
		$result = $db->query('INSERT INTO '.$table.'(name,value,type,visible,note,entity) VALUES ('
			.$name.','.$stored.", 'chaine', 0, '".$db->escape($note)."', ".$entity
			.')'.$update);
		$context->requireCurrent();
		if (!$result || ($pg !== null && $db->affected_rows($result) !== 1) || !in_array($db->transaction_opened ?? null, array(0, '0'), true)
			|| $db->database_name !== $schema || $db->prefix() !== $prefix) {
			throw new RuntimeException();
		}
		if ($pg !== null) { $pg->requireIdle(); }
		$databaseColumn = $pg !== null ? 'current_database()' : 'DATABASE()';
		$row = msmBatchSettingRow($db, 'SELECT entity, '.$column.' AS value, '.$databaseColumn.' AS msm_schema FROM '.$table
			.' WHERE name = '.$name.' AND entity = '.$entity);
		if (!$idle($row) || (string) ($row->entity ?? '') !== (string) $entity || ($row->value ?? null) !== $value) {
			throw new RuntimeException();
		}
	} catch (Throwable $e) {
		throw new RuntimeException($unconfirmed);
	}
	$conf->global->{$setting} = $value;
}
/** Recheck current configuration before expensive processing or business writes. */
function msmRequireBatchSize(array $ids)
{
	if (count($ids) > msmBatchLimit()) { throw new InvalidArgumentException('MSMBatchLimit'); }
}
/** Bounded, session-bound notice; no selected IDs or preview rows are retained. */
function msmBatchNotice(array &$session, $count, $owner, $entity, $now)
{
	$token = bin2hex(random_bytes(16));
	$session['msm_batch_limit'] = array('token' => $token, 'count' => $count, 'owner' => $owner, 'entity' => $entity, 'expires' => $now + 900);
	return $token;
}
