<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once __DIR__.'/batch.lib.php';

/** A manually entered fee has its own bounded contract. Automatic fees bypass it. */
function msmAmountContext($invoice)
{
	global $conf;
	$settings = array();
	foreach (array('UNIT', 'TOT', 'SHOWN') as $field) {
		$value = getDolGlobalString('MAIN_MAX_DECIMALS_'.$field);
		$pattern = $field === 'SHOWN' ? '/\A[0-9]{1,2}(?:\.\.\.)?\z/' : '/\A[0-9]{1,2}\z/';
		if (!preg_match($pattern, $value)) { throw new InvalidArgumentException('MSMAmountPrecision'); }
		$settings[$field] = $value;
	}
	$settings['currency'] = (string) $conf->currency;
	if ($invoice) {
		$increment = getDolGlobalString('MAIN_ROUNDING_RULE_TOT');
		if ($increment !== '' && $increment !== '0'
			&& (!preg_match('/\A[0-9]+(?:\.[0-9]+)?\z/', $increment) || !is_finite((float) $increment) || (float) $increment <= 0)) {
			throw new InvalidArgumentException('MSMAmountRounding');
		}
		$settings['rounding'] = $increment;
	}
	return $settings;
}

/** Locale notation is only accepted at the input boundary. */
function msmAmountSeparator()
{
	global $langs;
	$separator = $langs->transnoentitiesnoconv('SeparatorDecimal');
	if (!in_array($separator, array('.', ','), true)) { throw new InvalidArgumentException('MSMAmountPrecision'); }
	return $separator;
}

function msmCanonicalAmount($amount)
{
	$parts = explode('.', $amount, 2);
	$whole = ltrim($parts[0], '0');
	$fraction = rtrim($parts[1] ?? '', '0');
	return ($whole === '' ? '0' : $whole).($fraction === '' ? '' : '.'.$fraction);
}

/** Check a canonical value before Core normalization can round or sanitize it. */
function msmValidateAmount($amount, array $settings)
{
	if (!is_string($amount) || strlen($amount) > 13 || !preg_match('/\A[0-9]{1,6}(?:\.[0-9]{1,6})?\z/', $amount)
		|| msmCanonicalAmount($amount) !== $amount) {
		throw new InvalidArgumentException('MSMAmountInvalid');
	}
	$precision = min(6, (int) $settings['UNIT'], (int) $settings['TOT'], (int) $settings['SHOWN']);
	$fraction = strstr($amount, '.');
	if ($fraction !== false && strlen($fraction) - 1 > $precision) { throw new InvalidArgumentException('MSMAmountPrecision'); }
	// Avoid float stringification of small values (scientific notation) when
	// comparing the result of conversion and the Core display round trip.
	$normalized = price2num($amount, '', 1);
	$display = price2num(price($amount), '', 2);
	if (!is_numeric($normalized) || !is_finite((float) $normalized) || !is_numeric($display)
		|| msmCanonicalAmount(sprintf('%.6F', (float) $normalized)) !== $amount
		|| msmCanonicalAmount(sprintf('%.6F', (float) $display)) !== $amount) {
		throw new InvalidArgumentException('MSMAmountPrecision');
	}
	if (!empty($settings['rounding'])) {
		$increment = (float) $settings['rounding'];
		$number = (float) $amount;
		$rounded = round($number / $increment) * $increment;
		if (!is_finite($rounded)) { throw new InvalidArgumentException('MSMAmountRounding'); }
		$gross = price2num($rounded, 'MT');
		if (!is_numeric($gross) || (float) $gross !== $number) { throw new InvalidArgumentException('MSMAmountRounding'); }
	}
	return $amount;
}

function msmReadAmountOverride($value, $invoice)
{
	if (!is_string($value) || strlen($value) > 13) { throw new InvalidArgumentException('MSMAmountInvalid'); }
	$separator = msmAmountSeparator();
	if (!preg_match('/\A[0-9]{1,6}(?:'.preg_quote($separator, '/').'[0-9]{1,6})?\z/', $value)) {
		throw new InvalidArgumentException('MSMAmountInvalid');
	}
	$settings = msmAmountContext($invoice);
	if (strlen(explode($separator, $value, 2)[1] ?? '') > min(6, (int) $settings['UNIT'], (int) $settings['TOT'], (int) $settings['SHOWN'])) {
		throw new InvalidArgumentException('MSMAmountPrecision');
	}
	return msmValidateAmount(msmCanonicalAmount(str_replace($separator, '.', $value)), $settings);
}

function msmAmountError($key)
{
	return in_array($key, array('MSMAmountInvalid', 'MSMAmountPrecision', 'MSMAmountRounding'), true);
}

/** Rows with an existing override remain in the editor so they can be reset. */
function msmAmountEditorIds(array $state)
{
	$ids = array();
	foreach ($state['ids'] ?? array() as $id) {
		$row = $state['rows'][$id] ?? array();
		if (isset($state['amount_overrides'][$id]) || (isset($row['default_amount']) && empty($row['errors']))) {
			$ids[] = $id;
		}
	}
	return $ids;
}

function msmRequireValidOverrides(array $state)
{
	foreach ($state['amount_overrides'] ?? array() as $id => $override) {
		$row = $state['rows'][$id] ?? array();
		if (!isset($row['default_amount']) || !empty($row['errors']) || ($row['amount'] ?? null) !== $override) {
			throw new InvalidArgumentException('MSMAmountReview');
		}
	}
}

/** Update only the override map, after a fresh validation of the whole proposal. */
function msmUpdateAmounts(array $state, array $post, callable $evaluate, array &$draft = array())
{
	$draft = array();
	$action = $post['action'] ?? null;
	$apply = $action === 'amount_apply';
	$allowed = array('token', 'preview', 'revision', 'action');
	if ($apply) { $allowed = array_merge($allowed, array('amount_mode', 'amount_value')); }
	if (($state['phase'] ?? '') !== 'preview' || empty($state['amount_editing'])
		|| (!$apply && $action !== 'amount_cancel') || array_diff(array_keys($post), $allowed)
		|| ($post['revision'] ?? null) !== (string) $state['revision']) {
		throw new InvalidArgumentException('MSMInvalidForm');
	}
	if ($apply) {
		msmRequireBatchSize($state['ids']);
		$ids = msmAmountEditorIds($state);
		foreach (array('amount_mode', 'amount_value') as $field) {
			if (!is_array($post[$field] ?? null) || count($post[$field]) !== count($ids)
				|| array_diff(array_keys($post[$field]), $ids)) { throw new InvalidArgumentException('MSMInvalidForm'); }
		}
		$proposal = array();
		foreach ($ids as $id) {
			$mode = $post['amount_mode'][$id];
			$value = $post['amount_value'][$id];
			if (!in_array($mode, array('default', 'custom'), true) || !is_string($value) || strlen($value) > 13) {
				throw new InvalidArgumentException('MSMInvalidForm');
			}
			$proposal[$id] = array('mode' => $mode, 'value' => $value);
		}
		$draft = $proposal;
		foreach ($proposal as $id => $input) {
			if ($input['mode'] === 'default') { unset($state['amount_overrides'][$id]); }
			else { $state['amount_overrides'][$id] = msmReadAmountOverride($input['value'], !empty($state['options']['invoice'])); }
		}
		$state = $evaluate($state);
		msmRequireValidOverrides($state);
	}
	$state['amount_editing'] = false;
	$state['revision']++;
	if (isset($state['profile'])) { $state['profile']['confirmation_revision'] = $state['revision']; }
	return $state;
}

/** Expand PHP's decimal string for a resolved automatic amount, including exponents. */
function msmTotalDecimalParts($amount)
{
	$parts = explode('E', strtoupper(str_replace(',', '.', (string) $amount)), 2);
	list($whole, $fraction) = array_pad(explode('.', $parts[0], 2), 2, '');
	$digits = $whole.$fraction;
	$scale = strlen($fraction) - (int) ($parts[1] ?? 0);
	if ($scale < 0) { $digits .= str_repeat('0', -$scale); }
	return array($digits, max(0, $scale));
}

/** Add unsigned integer strings without depending on machine integer size. */
function msmAddAmountDigits($left, $right)
{
	$sum = '';
	$carry = 0;
	for ($i = strlen($left)-1, $j = strlen($right)-1; $i >= 0 || $j >= 0 || $carry; $i--, $j--) {
		$column = $carry + ($i >= 0 ? (int) $left[$i] : 0) + ($j >= 0 ? (int) $right[$j] : 0);
		$sum .= $column % 10;
		$carry = intdiv($column, 10);
	}
	return ltrim(strrev($sum), '0') ?: '0';
}

/** Sum mixed decimal values exactly, then round once to the Core display precision. */
function msmAmountTotal(array $amounts)
{
	global $langs;
	// Only manual overrides are strings in the resolved row contract.
	if (!array_filter($amounts, 'is_string')) { return price(array_sum($amounts)); }
	$sum = '0';
	$scale = 0;
	foreach ($amounts as $amount) {
		list($digits, $fractionLength) = msmTotalDecimalParts($amount);
		$aligned = max($scale, $fractionLength);
		$sum = msmAddAmountDigits($sum.str_repeat('0', $aligned - $scale), $digits.str_repeat('0', $aligned - $fractionLength));
		$scale = $aligned;
	}
	$sum = str_pad($sum, $scale + 1, '0', STR_PAD_LEFT);
	$wholeLength = strlen($sum) - $scale;
	$fraction = rtrim(substr($sum, $wholeLength), '0');
	$shown = getDolGlobalString('MAIN_MAX_DECIMALS_SHOWN');
	$wanted = max(strlen($fraction), min(getDolGlobalInt('MAIN_MAX_DECIMALS_UNIT'), getDolGlobalInt('MAIN_MAX_DECIMALS_TOT')));
	$precision = min($wanted, max(0, (int) $shown));
	$kept = str_pad(substr($sum, 0, $wholeLength + $precision), $wholeLength + $precision, '0');
	if ((int) ($fraction[$precision] ?? '0') >= 5) { $kept = msmAddAmountDigits($kept, '1'); }
	$kept = str_pad($kept, $precision + 1, '0', STR_PAD_LEFT);
	$whole = substr($kept, 0, strlen($kept) - $precision);
	$decimal = $langs->transnoentitiesnoconv('SeparatorDecimal');
	$group = $langs->transnoentitiesnoconv('SeparatorThousand');
	$group = array('SeparatorThousand' => ' ', 'Space' => ' ', 'None' => '')[$group] ?? $group;
	$groups = array_reverse(array_map('strrev', str_split(strrev($whole), 3)));
	$suffix = $wanted > $precision && strpos($shown, '...') !== false ? '...' : '';
	return implode($group, $groups).($precision ? ($decimal === 'SeparatorDecimal' ? ',' : $decimal).substr($kept, -$precision) : '').$suffix;
}

/**
 * Resolve only the three supported tokens, without evaluating template code.
 * @param string $template Plain text template (at most 1024 characters)
 * @param string $type Verified membership type label
 * @param int|null $start Verified start date
 * @param int|null $end Verified end date
 * @return string Plain text description, empty when required dates are unavailable
 * @throws InvalidArgumentException
 */
function msmDescription($template, $type, $start, $end)
{
	if (!is_string($template) || dol_strlen($template) > 1024 || preg_match('/[\p{Cc}\p{Cf}]/u', $template) !== 0) {
		throw new InvalidArgumentException('SubscriptionBulkDescriptionInvalid');
	}
	if ((strpos($template, '{Start date}') !== false && $start <= 0) || (strpos($template, '{End date}') !== false && $end <= 0)) {
		return '';
	}
	return strtr($template, array(
		'{Member type}' => $type,
		'{Start date}' => $start > 0 ? dol_print_date($start, 'day') : '',
		'{End date}' => $end > 0 ? dol_print_date($end, 'day') : '',
	));
}

/**
 * Count processable rows from the current validation result, without SQL.
 * @param array<int,array<string,mixed>> $rows Preview rows
 * @return array{selected:int,ready:int,skipped:int}
 */
function msmPreviewCounts($rows)
{
	$counts = array('selected' => count($rows), 'ready' => 0, 'skipped' => 0);
	foreach ($rows as $row) {
		$counts[empty($row['errors']) && in_array($row['status'], array('ready', 'warning'), true) ? 'ready' : 'skipped']++;
	}
	return $counts;
}

/**
 * Preserve manual ends; only recalculate an automatic end when its start changes.
 * @param array<string,mixed> $previous Previous server-side preview row
 * @param int $start Submitted start
 * @param int $end Submitted end
 * @param bool $recalculate Explicitly reset the end to its suggestion
 * @param int|null $common Explicitly applied common start, null otherwise
 * @param bool $calendar Explicitly replace even manual ends with the configured calendar rule
 * @return array{start:int,end:int|null,manualend:bool}
 */
function msmPeriodInput($previous, $start, $end, $recalculate = false, $common = null, $calendar = false)
{
	$manual = !empty($previous['manualend']) || $end !== $previous['end'];
	if ($common !== null) {
		$start = $common;
	}
	if ($recalculate || (!$manual && $start !== $previous['start'])) {
		$end = null;
		$manual = false;
	}
	if ($calendar) {
		$calendarend = MsmPeriodService::subscriptionCalendarEndForBatch($start);
		if ($calendarend !== null) {
			$end = $calendarend;
			$manual = true;
		}
	}
	return array('start' => $start, 'end' => $end, 'manualend' => $manual);
}

/**
 * Summarize differences in actual displayed periods, durations and amounts.
 * @param array<int,array<string,mixed>> $rows Preview rows
 * @return string[] Translation keys
 */
function msmPreviewWarnings($rows)
{
	$periods = $durations = $amounts = array();
	foreach ($rows as $row) {
		if ($row['start'] && $row['end']) {
			$periods[$row['start'].':'.$row['end']] = true;
		}
		if ($row['quantity']) {
			$durations[$row['quantity'].$row['unit']] = true;
		}
		if ($row['amount'] !== null) {
			$amounts[(string) $row['amount']] = true;
		}
	}
	$warnings = array();
	if (count($periods) > 1 || count($durations) > 1) {
		$warnings[] = 'SubscriptionBulkDifferentPeriods';
	}
	if (count($amounts) > 1) {
		$warnings[] = 'SubscriptionBulkDifferentAmounts';
	}
	return $warnings;
}


/** Strict ISO calendar input. Zero denotes invalid input and is never normalized. */
function msmReadDate($value)
{
	if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m)
		|| (int) $m[1] < 1970 || (int) $m[1] > 9998 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
		return 0;
	}
	return dol_mktime(0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
}

/** Independent one-hour preview store; the original 15-minute selection is unchanged. */
function msmCreatePreview(array &$session, array $selection, $now)
{
	global $langs, $user;
	require_once __DIR__.'/../class/preview.class.php';
	$runs = $session['msm_previews'] ?? array();
	foreach ($runs as $key => $run) {
		if (($run['phase'] ?? null) !== 'processing' && msmPreviewDeadline($run) <= $now) { unset($runs[$key]); }
	}
	while (count($runs) >= 5) {
		$removed = false;
		foreach ($runs as $oldkey => $oldrun) {
			if (in_array($oldrun['phase'] ?? null, array('preview', 'confirm'), true)) { unset($runs[$oldkey]); $removed = true; break; }
		}
		if (!$removed) { throw new RuntimeException('MSMPreviewCapacity'); }
	}
	$key = bin2hex(random_bytes(16));
	$runs[$key] = array('owner' => $selection['owner'], 'entity' => $selection['entity'], 'expires' => $now + 3600,
		'format' => 5, 'amount_overrides' => array(), 'amount_editing' => false, 'phase' => 'preview', 'ids' => $selection['ids'], 'revision' => 0, 'rows' => array(), 'input' => array(), 'common' => '',
		'options' => array('invoice' => msmInvoiceDefault($user), 'sendmail' => (bool) getDolGlobalInt('ADHERENT_DEFAULT_SENDINFOBYMAIL'), 'autocreate' => false,
			'description' => $langs->transnoentities('Subscription').', {Member type}, {Start date} - {End date}'));
	$session['msm_previews'] = $runs;
	return $key;
}

/** Legacy consumed runs keep their original deadline, without inferring a checkpoint time. */
function msmPreviewDeadline($run)
{
	if (!is_array($run)) { return 0; }
	$consumed = in_array($run['phase'] ?? null, array('processing', 'done'), true);
	if (array_key_exists('result_expires', $run)) {
		return $consumed && is_int($run['result_expires']) ? $run['result_expires'] : 0;
	}
	return is_int($run['expires'] ?? null) ? $run['expires'] : 0;
}

/** Validate identity and expiry before trusting any server-side state. */
function msmReadPreview(array $session, $key, $owner, $entity, $now)
{
	$run = msmReadOwnedRun($session['msm_previews'] ?? null, $key, $owner, $entity);
	if (msmPreviewDeadline($run) <= $now) { throw new RuntimeException('MSMInvalidRun'); }
	return $run;
}

/** The planned third-party action requires invoice mode and its own permission. */
function msmCanPlanThirdParty($invoice, $user)
{
	return $invoice && isModEnabled('societe') && $user->hasRight('societe', 'creer');
}

/** Validate the complete form, preserving only authorized date/option overrides. */
function msmUpdatePreview(array $state, array $post)
{
	global $user;
	if (!empty($state['amount_editing']) || (isset($state['phase']) && $state['phase'] !== 'preview')) { throw new InvalidArgumentException('MSMInvalidForm'); }
	$allowed = array('token', 'preview', 'revision', 'action', 'common', 'description', 'invoice', 'sendmail', 'autocreate', 'start', 'end');
	if (array_diff(array_keys($post), $allowed) || !is_string($post['revision'] ?? null)
		|| $post['revision'] !== (string) $state['revision'] || !is_string($post['action'] ?? null)) {
		throw new InvalidArgumentException('MSMInvalidForm');
	}
	$action = $post['action'];
	$reset = null;
	if (preg_match('/^reset:([1-9][0-9]*)$/D', $action, $m)) { $reset = (int) $m[1]; }
	if (!in_array($action, array('refresh', 'common', 'calendar', 'confirm', 'amount_edit'), true) && !in_array($reset, $state['ids'], true)) {
		throw new InvalidArgumentException('MSMInvalidForm');
	}
	if ($action === 'calendar' && !getDolGlobalInt('MEMBER_SUBSCRIPTION_SUGGEST_END_OF_MONTH') && !getDolGlobalInt('MEMBER_SUBSCRIPTION_SUGGEST_END_OF_YEAR')) {
		throw new InvalidArgumentException('MSMInvalidForm');
	}
	foreach (array('start', 'end') as $field) {
		if (!isset($post[$field]) || !is_array($post[$field]) || count($post[$field]) !== count($state['ids'])
			|| array_diff(array_keys($post[$field]), $state['ids'])) { throw new InvalidArgumentException('MSMInvalidForm'); }
		foreach ($post[$field] as $value) {
			if (!is_string($value) || strlen($value) > 10) { throw new InvalidArgumentException('MSMInvalidForm'); }
		}
	}
	foreach (array('invoice', 'sendmail', 'autocreate') as $field) {
		if (isset($post[$field]) && $post[$field] !== '1') { throw new InvalidArgumentException('MSMInvalidForm'); }
		$state['options'][$field] = isset($post[$field]);
		if ($state['options'][$field] && isset($state['profile']) && empty($state['profile']['features'][$field])) { throw new RuntimeException('MSMProfileFeatureUnavailable'); }
	}
	// A no-JavaScript form can still submit the previously checked dependent box.
	// Disabling invoices only removes an option; it never grants an action.
	if (!$state['options']['invoice']) { $state['options']['autocreate'] = false; }
	if ($state['options']['autocreate'] && !msmCanPlanThirdParty(true, $user)) {
		throw new InvalidArgumentException('MSMInvalidForm');
	}
	msmDescription($post['description'] ?? null, '', 1, 1);
	$state['options']['description'] = $post['description'];
	if (!is_string($post['common'] ?? null) || strlen($post['common']) > 10) { throw new InvalidArgumentException('MSMInvalidForm'); }
	$state['common'] = $post['common'];
	$common = $action === 'common' ? msmReadDate($post['common']) : null;
	if ($common === 0) { throw new InvalidArgumentException('SubscriptionBulkInvalidDate'); }
	foreach ($state['ids'] as $id) {
		$state['input'][$id] = msmPeriodInput($state['rows'][$id], msmReadDate($post['start'][$id]), msmReadDate($post['end'][$id]), $reset === $id, $common, $action === 'calendar');
	}
	$state['revision']++;
	if (isset($state['profile'])) { $state['profile']['confirmation_revision'] = $state['revision']; }
	return $state;
}

/** Read current business data on every refresh; no user-supplied amounts/types. */
function msmEvaluatePreview($db, $user, array $state, MsmDatabaseContext $context = null)
{
	msmRequireBatchSize($state['ids']);
	require_once DOL_DOCUMENT_ROOT.'/adherents/class/adherent.class.php';
	require_once __DIR__.'/../class/preview.class.php';
	$state['invoice_display'] = array();
	foreach ($state['ids'] as $id) {
		if ($context !== null) { $context->requireCurrent(); }
		$member = new Adherent($db);
		$member->id = $id;
		$service = new MsmPreviewService($db, $member);
		$input = $state['input'][$id] ?? array('start' => null, 'end' => null, 'manualend' => false);
		$options = $state['options'];
		if (!$input['manualend']) { $input['end'] = null; }
		$display = array();
		$row = $service->previewSubscriptionWithOptions($user, $input['start'], $options['invoice'], $options['sendmail'], $input['end'], $options['autocreate'], $options['description'], $display, $context, $state['amount_overrides'][$id] ?? null);
		if ($context !== null) { $context->requireCurrent(); }
		$row['manualend'] = $input['manualend'];
		$state['rows'][$id] = $row;
		if ($display) { $state['invoice_display'][$id] = $display; }
	}
	return $state;
}

/** New runs only: never reapply a default to an explicit user choice. */
function msmInvoiceDefault($user)
{
	return getDolGlobalString('ADHERENT_BANK_USE') === 'invoiceonly'
		&& MsmPreviewService::canCreateSubscriptionWithOptions($user, true, false);
}

/** Old confirmed previews need fresh consent; consumed runs must never reopen. */
function msmUpgradePreview(array $state)
{
	if (($state['format'] ?? 0) === 5 || in_array($state['phase'] ?? '', array('processing', 'done'), true)) { return $state; }
	if (($state['format'] ?? 0) !== 4) {
		$state['options']['invoice'] = false; $state['options']['autocreate'] = false;
	}
	$state['format'] = 5; $state['phase'] = 'preview'; $state['revision']++;
	$state['amount_overrides'] = array(); $state['amount_editing'] = false;
	$state['rows'] = array();
	return $state;
}
