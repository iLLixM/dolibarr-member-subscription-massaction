<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Escaped module translations, including interpolation. */
function msmText($key, ...$values)
{
	global $langs;
	return dol_escape_htmltag($langs->transnoentities($key, ...$values));
}

/** Give semantic footer buttons the same Eldy colors as native button links. */
function msmFooterActionStyle()
{
	return '<style>#mainbody button.button.msm-footer-action{background:var(--butactionbg);color:var(--textbutaction);border-radius:4px;border:none}</style>';
}

/** ISO native date control, usable without JavaScript; no Today link. */
function msmDateField($name, $value, $label)
{
	return '<input type="date" min="1970-01-01" max="9998-12-31" style="min-width:10rem" name="'.dol_escape_htmltag($name).'" aria-label="'.dol_escape_htmltag($label).'" value="'.dol_escape_htmltag($value).'">';
}

/** Keep preview, confirmation, in-progress and completed result headings distinct. */
function msmPageTitleKey($phase)
{
	$keys = array('preview' => 'MSMTitle', 'confirm' => 'MSMConfirmTitle', 'processing' => 'MSMProcessingTitle', 'done' => 'MSMResultsTitle');
	return $keys[$phase] ?? 'MSMProcessingTitle';
}

/** Render only the server-confirmed invoice profile stored with the preview row. */
function msmInvoicePlanDetails(array $row, array $display = array())
{
	global $conf, $langs;
	$plan = $row['invoice'];
	$product = $langs->transnoentities('MSMInvoiceProductNone');
	if (!empty($plan['product'])) {
		$snapshot = $plan['product_snapshot'] ?? array();
		$ref = (string) ($snapshot['ref'] ?? '');
		$label = (string) ($snapshot['label'] ?? '');
		if (isset($display['product'])) {
			$localized = $display['product'];
			$label = ($localized['id'] ?? null) === (int) $plan['product'] && ($localized['ref'] ?? null) === $ref
				&& ($localized['locale'] ?? null) === $langs->getDefaultLang() ? (string) ($localized['label'] ?? '') : '';
		}
		$product = trim($ref.($label !== '' ? ' - '.$label : ''));
		$product = ($product !== '' ? $product.' ' : '').'(#'.((int) $plan['product']).')';
	}
	$term = (string) ($plan['term_label'] ?? '');
	$localized = $display['term'] ?? array();
	$code = (string) ($localized['code'] ?? '');
	$rawLabel = (string) ($localized['label'] ?? '');
	if (($localized['id'] ?? null) === (int) $plan['term'] && trim($code.($rawLabel !== '' ? ' - '.$rawLabel : '')) === $term) {
		$label = MsmInvoiceProfile::paymentTermDisplayLabel($code, $rawLabel);
		if (strpos($label, '__DEPOSIT_PERCENT__') !== false) {
			$label = isset($localized['deposit']) ? str_replace('__DEPOSIT_PERCENT__', $localized['deposit'], $label) : '';
		}
		$term = trim($code.($label !== '' ? ' - '.$label : ''));
	}
	// Legacy snapshots can still be displayed without any auxiliary read.
	if (strpos($term, '__DEPOSIT_PERCENT__') !== false) { $term = ''; }
	$term = ($term !== '' ? $term.' ' : '').'(#'.((int) $plan['term']).')';
	return msmText('MSMInvoicePlanDetails', price($row['amount']).' '.$conf->currency,
		dol_print_date(msmReadDate($plan['date']), 'day'), price($plan['vat']).'%', $product, $term);
}

/** Mirror V22 setAsCustomer without modifying the confirmed customer. */
function msmCustomerClassificationMayChange(array $row)
{
	$plan = $row['invoice'] ?? array();
	if (empty($plan['customer_id']) || !empty($plan['create_customer'])) { return false; }
	$client = (int) ($plan['customer_snapshot']['client'] ?? 0);
	$disableProspects = (int) ($plan['settings']['SOCIETE_DISABLE_PROSPECTSCUSTOMERS'] ?? 0);
	$target = (($client === 2 || $client === 3) && !$disableProspects) ? 3 : 1;
	return $client !== $target;
}

/** Warn when the confirmed Core setting may create a contact with a new third party. */
function msmInvoiceMayCreateContact(array $state)
{
	if (empty($state['options']['autocreate'])) { return false; }
	foreach ($state['rows'] as $row) {
		if (!empty($row['invoice']['create_customer']) && !empty($row['invoice']['settings']['THIRDPARTY_DEFAULT_CREATE_CONTACT'])) { return true; }
	}
	return false;
}

/** Display the stored intent even when a changed setting invalidates it. */
function msmAmountDisplay(array $row)
{
	global $conf;
	$amount = $row['amount'];
	$override = $row['amount_override'] ?? null;
	$html = $amount === null ? '' : dol_escape_htmltag(price($amount).' '.$conf->currency);
	if ($override !== null) {
		$label = msmText('MSMCustomAmount');
		if ($amount === null) { $label .= ' '.dol_escape_htmltag($override.' '.$conf->currency); }
		$html .= '<div class="opacitymedium">'.$label.'</div>';
		if (isset($row['default_amount'])) {
			$html .= '<div class="opacitymedium">'.msmText('MSMDefaultAmount', price($row['default_amount']).' '.$conf->currency).'</div>';
		}
	}
	return $html;
}

function msmRenderAmountEditor(array $state, $key)
{
	global $conf;
	$fields = '<input type="hidden" name="token" value="'.dol_escape_htmltag(newToken()).'">'
		.'<input type="hidden" name="preview" value="'.dol_escape_htmltag($key).'">'
		.'<input type="hidden" name="revision" value="'.$state['revision'].'">';
	$separator = '.';
	$html = '<h2>'.msmText('MSMEditAmounts').'</h2>';
	try {
		$separator = msmAmountSeparator();
		$settings = msmAmountContext(!empty($state['options']['invoice']));
		$html .= '<p id="msm-amount-help">'.msmText('MSMAmountHelp', min(6, (int) $settings['UNIT'], (int) $settings['TOT'], (int) $settings['SHOWN']), $separator).'</p>';
	} catch (InvalidArgumentException $e) { $html .= '<p id="msm-amount-help" class="warning">'.msmText($e->getMessage()).'</p>'; }
	$ids = msmAmountEditorIds($state);
	if ($ids) {
		$html .= '<form method="post" id="msm-amount-form">'.$fields;
		$html .= '<div class="div-table-responsive" style="width:0;min-width:100%"><table class="noborder centpercent">'
			.'<tr class="liste_titre"><th>'.msmText('Member').'</th><th>'.msmText('Amount').'</th><th>'.msmText('MSMCustomAmount').'</th></tr>';
		foreach ($ids as $id) {
			$row = $state['rows'][$id];
			$name = $row['member'].' #'.$id;
			$override = $row['amount_override'] ?? null;
			$html .= '<tr class="oddeven"><th scope="row">'.dol_escape_htmltag($name).'</th><td>'
				.msmAmountDisplay($row);
			foreach ($row['errors'] as $error) { $html .= '<div class="warning">'.msmText($error).'</div>'; }
			$html .= '</td><td><select class="flat" name="amount_mode['.$id.']" aria-label="'.msmText('Amount').' '.dol_escape_htmltag($name).'">'
				.'<option value="default"'.($override === null ? ' selected' : '').'>'.msmText('Default').'</option>'
				.'<option value="custom"'.($override !== null ? ' selected' : '').'>'.msmText('MSMCustomAmount').'</option></select> '
				.'<input class="flat" type="text" size="13" maxlength="13" inputmode="decimal" aria-describedby="msm-amount-help" name="amount_value['.$id.']"'
				.' aria-label="'.msmText('MSMCustomAmount').' '.dol_escape_htmltag($name).'" value="'
				.dol_escape_htmltag(str_replace('.', $separator, $override ?? '')).'"></td></tr>';
		}
		$html .= '</table></div><p><button class="button" type="submit" name="action" value="amount_apply">'.msmText('Apply').'</button></p></form>';
	}
	// The separate cancel form remains usable even with a truncated apply form.
	return $html.'<form method="post">'.$fields.'<button class="button" type="submit" name="action" value="amount_cancel">'.msmText('Cancel').'</button></form>';
}

/** Pure rendering; dates/amounts/statuses come from the server-side services. */
function msmRenderPreview(array $state, $key)
{
	global $conf, $langs, $user;
	if (!empty($state['amount_editing'])) { return msmRenderAmountEditor($state, $key); }
	$html = '<div class="info" role="status">'.msmText('MSMPreviewNotice').'</div>';
	foreach (msmPreviewWarnings($state['rows']) as $warning) { $html .= '<div class="warning">'.msmText($warning).'</div>'; }
	$html .= '<form method="post"><input type="hidden" name="token" value="'.dol_escape_htmltag(newToken()).'">';
	$html .= '<input type="hidden" name="preview" value="'.dol_escape_htmltag($key).'"><input type="hidden" name="revision" value="'.$state['revision'].'">';
	$html .= '<fieldset><legend>'.msmText('MSMOptions').'</legend>';
	$html .= msmDateField('common', $state['common'], $langs->transnoentities('SubscriptionBulkCommonStart'));
	$html .= '<button class="button" name="action" value="common">'.msmText('SubscriptionBulkApplyCommon').'</button><br>';
	$invoiceAvailable = MsmPreviewService::canCreateSubscriptionWithOptions($user, true, false);
	foreach (array('sendmail' => 'MSMPlanMail', 'invoice' => 'MSMPlanInvoice', 'autocreate' => 'MSMPlanThirdParty') as $option => $label) {
		$disabled = (isset($state['profile']) && empty($state['profile']['features'][$option])) || ($option === 'invoice' && !$invoiceAvailable)
			|| ($option === 'autocreate' && (!$state['options']['invoice'] || !msmCanPlanThirdParty(true, $user)));
		$html .= '<label><input type="checkbox" name="'.$option.'" value="1"'.($state['options'][$option] && !$disabled ? ' checked' : '').($disabled ? ' disabled' : '').'> '.msmText($label).'</label><br>';
	}
	if (!$invoiceAvailable) { $html .= '<div class="info">'.msmText('MSMInvoiceUnavailable').'</div>'; }
	if ($state['options']['invoice'] && $state['options']['sendmail']) { $html .= '<div class="info">'.msmText('MSMInvoiceMailPdfRequired').'</div>'; }
	if (msmInvoiceMayCreateContact($state)) { $html .= '<div class="warning">'.msmText('MSMThirdPartyContactMayBeCreated').'</div>'; }
	$html .= '<label style="display:block">'.msmText('Label').' <input class="flat" style="display:block;width:100%;max-width:60rem;box-sizing:border-box" type="text" name="description" maxlength="1024" value="'.dol_escape_htmltag($state['options']['description']).'"></label>';
	$html .= '<p>'.msmText('SubscriptionBulkDescriptionHelp').'</p></fieldset>';
	$month = getDolGlobalInt('MEMBER_SUBSCRIPTION_SUGGEST_END_OF_MONTH');
	$year = getDolGlobalInt('MEMBER_SUBSCRIPTION_SUGGEST_END_OF_YEAR');
	if ($month || $year) {
		$html .= '<div class="info">'.msmText($month ? ($year ? 'SubscriptionBulkCalendarEndBothInfo' : 'SubscriptionBulkCalendarEndMonthInfo') : 'SubscriptionBulkCalendarEndYearInfo');
		$html .= '<br><button class="button" name="action" value="calendar">'.msmText('SubscriptionBulkApplyCalendar').'</button></div>';
	}
	$html .= '<p>'.msmText('SubscriptionBulkDateHelp').'</p><button class="button" name="action" value="refresh">'.msmText('SubscriptionBulkRefresh').'</button>';
	$html .= '<div class="div-table-responsive" style="width:0;min-width:100%"><table class="noborder centpercent"><thead><tr class="liste_titre">';
	foreach (array('Member', 'Type', 'Amount', 'DateSubscription', 'DateEndSubscription', 'ThirdParty', 'Status', 'MSMDetails') as $label) { $html .= '<th>'.msmText($label).'</th>'; }
	$html .= '</tr></thead><tbody>';
	$warnings = 0; $amounts = array();
	foreach ($state['rows'] as $id => $row) {
		$units = $row['quantity'] == 1 ? array('d' => 'Day', 'w' => 'Week', 'm' => 'Month', 'y' => 'Year') : array('d' => 'Days', 'w' => 'Weeks', 'm' => 'Months', 'y' => 'Years');
		$name = ($row['member'] ?: $langs->transnoentities('Member')).' #'.$id;
		$html .= '<tr class="oddeven" data-member="'.$id.'"><td>'.dol_escape_htmltag($name).'</td><td>'.dol_escape_htmltag($row['type']);
		if ($row['quantity']) { $html .= ' ('.dol_escape_htmltag($row['quantity']).' '.msmText($units[$row['unit']] ?? $row['unit']).')'; }
		$html .= '</td><td class="nowrap">'.msmAmountDisplay($row).'</td>';
		foreach (array('start', 'end') as $field) {
			$html .= '<td class="nowrap">'.msmDateField($field.'['.$id.']', $row[$field] > 0 ? dol_print_date($row[$field], '%Y-%m-%d') : '', $name.' '.$langs->transnoentities($field === 'start' ? 'DateSubscription' : 'DateEndSubscription'));
			if ($field === 'end') { $html .= ' <button class="button small" style="min-width:0;width:1.8rem;padding:.2rem;margin:0" name="action" value="reset:'.$id.'" aria-label="'.dol_escape_htmltag($langs->transnoentities('SubscriptionBulkRecalculateEnd').' '.$name).'">&#8635;</button>'; }
			$html .= '</td>';
		}
		$html .= '<td>'.dol_escape_htmltag($row['thirdparty']).'</td><td>'.msmText($row['status'] === 'error' ? 'SubscriptionBulkError' : ($row['status'] === 'warning' ? 'SubscriptionBulkWarning' : 'SubscriptionBulkReady')).'</td><td>';
		foreach ($row['notices'] as $notice) { $html .= '<div>'.msmText($notice).'</div>'; }
		if (!empty($row['invoice'])) {
			if (!empty($state['options']['invoice']) && msmCustomerClassificationMayChange($row)) { $html .= '<div class="warning">'.msmText('MSMCustomerClassificationMayChange').'</div>'; }
			$html .= '<div>'.msmInvoicePlanDetails($row, $state['invoice_display'][$id] ?? array()).'</div>';
		}
		if ($row['quantity'] == 1 && $row['unit'] === 'd' && $row['end'] > 0) { $html .= '<div>'.msmText('MSMOneDay', dol_print_date($row['end'], 'day')).'</div>'; }
		$html .= '<div>'.dol_escape_htmltag($row['description']).'</div></td></tr>';
		if ($row['warnings']) { $warnings++; }
		if (!$row['errors'] && $row['amount'] !== null) { $amounts[] = $row['amount']; }
	}
	$counts = msmPreviewCounts($state['rows']);
	$html .= '</tbody></table></div><p role="status">'.msmText('MSMCounts', (string) $counts['selected'], (string) $counts['ready'], (string) $counts['skipped'], (string) $warnings, msmAmountTotal($amounts).' '.$conf->currency).'</p>';
	$html .= msmFooterActionStyle();
	$html .= '<button type="submit" class="button msm-footer-action" name="action" value="refresh">'.msmText('SubscriptionBulkRefresh').'</button> ';
	if (msmAmountEditorIds($state)) {
		$html .= '<button type="submit" class="button" name="action" value="amount_edit">'.msmText('MSMEditAmounts').'</button> ';
	}
	$invalidOverride = false;
	try {
		msmRequireValidOverrides($state);
	} catch (InvalidArgumentException $e) {
		$invalidOverride = true;
		$html .= '<p class="warning">'.msmText('MSMAmountReview').'</p>';
	}
	$html .= '<button type="submit" class="button msm-footer-action" name="action" value="confirm"'.($invalidOverride ? ' disabled' : '').'>'.msmText('MSMReviewBooking').'</button> ';
	$html .= '</form>';
	return $html.'<p><a href="'.dol_escape_htmltag(msmListUrl()).'">'.msmText('MSMBack').'</a></p>';
}
