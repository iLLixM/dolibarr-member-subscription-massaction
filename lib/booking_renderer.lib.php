<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require_once __DIR__.'/../class/transactionprofile.class.php';
/** Match DoliDB::jdate's server-time interpretation of a valid SQL date. */
function msmExistingOverlapDay($value)
{
	if (!is_string($value) || !preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})(?: ([01][0-9]|2[0-3]):([0-5][0-9]):([0-5][0-9]))?\z/', $value, $date)
		|| !checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
		return '';
	}
	$timestamp = dol_mktime((int) ($date[4] ?? 0), (int) ($date[5] ?? 0), (int) ($date[6] ?? 0),
		(int) $date[2], (int) $date[3], (int) $date[1], 'tzserver');
	return dol_print_date($timestamp, 'day');
}

/** Only positive, representable identifiers can become object links. */
function msmResultId($value)
{
	if (!is_int($value) && !is_string($value)) { return 0; }
	return filter_var($value, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1))) ?: 0;
}

/** Stored reasons are translation keys. Never show an unknown key or raw diagnostic message. */
function msmBookingResultReason($message)
{
	$reasons = array('MSMBookingFailed', 'MSMNotConfirmed', 'MSMBatchStopped', 'MSMInterrupted', 'MSMSessionFailure',
		'MSMChangedConfirmation', 'MSMConsistencyError', 'MSMTransactionUnknown', 'MSMTransactionUnsupported',
		'MSMUnsupportedAction', 'NotEnoughPermissions', 'MSMInvoiceFailed', 'MSMProductUnavailable', 'MSMInvoicePreflightDatabaseError',
		'MSMCoreVersionUnsupported', 'MSMCoreContractUnsupported', 'MSMDatabaseObservationUnavailable',
		'MSMDatabaseUnsupported', 'MSMPostgreSQLCapabilities', 'MSMPostgreSQLDurability', 'MSMPostgreSQLFenceFailed', 'MSMDatabaseBootstrapUnavailable', 'MSMCoreGuardedSessionUnsupported',
		'MSMCoreGuardedLoggerUnsupported', 'MSMCoreGuardedPending', 'MSMProfileChanged', 'MSMProfileInvalid',
		'MSMProfileUnavailable', 'MSMProfileSelectionRequired', 'MSMProfileFeatureUnavailable', 'MSMEnhancedUnavailable',
		'MSMProfileSaveConflict', 'MSMDebugBarDatabaseUnsupported');
	return in_array($message, $reasons, true) ? msmText($message) : '';
}

/** Render the saved evidence only. Access was resolved by the controller. */
function msmRenderBookingResult($memberId, array $result, array $options, $profile, array $access, array &$counts, array &$amounts)
{
	$status = $result['status'] ?? '';
	$subscription = msmResultId($result['id'] ?? null);
	if (!in_array($status, array('success', 'failed', 'unknown', 'skipped', 'not_processed'), true)
		|| ($status === 'success' && !$subscription)) {
		$status = 'unknown';
	}
	$counts[$status]++;
	$summary = '';
	$notices = '';
	$details = '';
	$message = $result['message'] ?? '';
	if ($status === 'success') {
		if (is_numeric($result['amount'] ?? null) && is_finite((float) $result['amount'])) { $amounts[] = $result['amount']; }
		$label = msmText('Subscription').' #'.$subscription;
		$memberId = msmResultId($memberId);
		if ($memberId) {
			$label = '<a href="'.dol_escape_htmltag(dol_buildpath('/adherents/subscription.php', 1).'?rowid='.$memberId).'">'.$label.'</a>';
		}
		$success = msmText('MSMStatus_success');
		$summary = '<span role="img" aria-label="'.$success.'">'.img_picto('', 'tick', 'aria-hidden="true"').'</span> '.$label;
		$details = '<div>'.msmText('MSMBooked').'</div>';
	} else {
		$reason = msmBookingResultReason($message);
		$summary = '<div>'.msmText('MSMStatus_'.$status).($reason !== '' ? ': '.$reason : '').'</div>';
	}

	$completion = $result['completion'] ?? null;
	if ($completion !== null) {
		$known = in_array($completion, array('nonterminal_acknowledged', 'terminal_acknowledged', 'unknown'), true);
		$text = msmText('MSMCompletionStatus').': '.msmText($known ? 'MSMCompletion_'.$completion : 'Unknown');
		if ($completion === 'nonterminal_acknowledged') { $details .= '<div>'.$text.'</div>'; }
		else { $notices .= '<div class="warning">'.$text.'</div>'; }
	}
	if (!empty($result['stop']) && !in_array($completion, array('terminal_acknowledged', 'unknown'), true)
		&& !($status !== 'success' && in_array($message, array('MSMTransactionUnknown', 'MSMBatchStopped', 'MSMSessionFailure'), true))) {
		$notices .= '<div class="warning">'.msmText('MSMTerminalBatchStop').'</div>';
	}

	if ($status === 'success') {
		$invoice = is_array($result['invoice'] ?? null) ? $result['invoice'] : array();
		$invoiceId = msmResultId($invoice['id'] ?? null);
		$invoiceSelected = !empty($options['invoice']);
		$mailSelection = $options['sendmail'] ?? null;
		$mailSelected = (bool) $mailSelection;
		if ($invoiceId) {
			$counts['invoice']++;
			$ref = is_string($invoice['ref'] ?? null) ? $invoice['ref'] : '';
			$invoiceLabel = msmText('Invoice').($ref !== '' ? ' '.dol_escape_htmltag($ref).' (#'.$invoiceId.')' : ' #'.$invoiceId);
			if (!empty($access['invoice'])) { $invoiceLabel = '<a href="'.dol_escape_htmltag(dol_buildpath('/compta/facture/card.php', 1).'?facid='.$invoiceId).'">'.$invoiceLabel.'</a>'; }
			$summary .= ' · <span>'.$invoiceLabel.'</span>';
			$customerId = msmResultId($invoice['customer_id'] ?? null);
			if (!empty($invoice['customer_created']) && $customerId) {
				$counts['customer']++;
				$customerLabel = msmText('MSMCreatedThirdParty').' #'.$customerId;
				if (!empty($access['customer'])) { $customerLabel = '<a href="'.dol_escape_htmltag(dol_buildpath('/societe/card.php', 1).'?socid='.$customerId).'">'.$customerLabel.'</a>'; }
				$details .= '<div>'.$customerLabel.'</div>';
			}
		}
		$summary .= $notices;
		if ($invoiceId || $invoiceSelected) {
			$pdfMessages = array(
				'verified' => array('MSMPdfVerified'),
				'failed' => array('MSMPdfGenerationFailed', 'NotEnoughPermissions', 'MSMPdfStale', 'MSMPdfUnsafePath', 'MSMPdfInvalid', 'MSMPdfMetadataMismatch', 'MSMPdfIdentityMismatch', 'MSMPdfChanged'),
				'unknown' => array('MSMPdfInterrupted', 'MSMPdfUnknown'),
				'not_processed' => array('MSMPdfNotProcessed'),
			);
			$pdf = $invoiceId && is_array($invoice['pdf'] ?? null) ? $invoice['pdf'] : array();
			$pdfStatus = $pdf['status'] ?? '';
			$keys = is_string($pdfStatus) ? ($pdfMessages[$pdfStatus] ?? $pdfMessages['unknown']) : $pdfMessages['unknown'];
			$pdfMessage = $pdf['message'] ?? '';
			$text = msmText('MSMPdfStatus').': '.msmText(in_array($pdfMessage, $keys, true) ? $pdfMessage : $keys[0]);
			if ($pdfStatus === 'verified') { $counts['pdf']++; $details .= '<div>'.$text.'</div>'; }
			else {
				if ($invoiceId) { $counts['pdfwarning']++; }
				$summary .= '<div class="warning">'.$text.'</div>';
			}
		}

		$recordedMail = $result['mail'] ?? null;
		$recordedAttachment = $result['attachment_status'] ?? null;
		$mailStates = array('transport', 'hook', 'failed', 'missing', 'disabled', 'denied', 'attachment_missing', 'unknown', 'not_selected', 'not_processed');
		$attachmentStates = array('verified_for_transport', 'verified_before_hook', 'missing', 'not_sent', 'not_selected', 'not_required', 'not_processed', 'unknown');
		$withInvoice = $invoiceId > 0 || $invoiceSelected;
		$attachmentSelected = $withInvoice && $mailSelected;
		$mailKnown = in_array($recordedMail, $mailStates, true);
		$attachmentKnown = in_array($recordedAttachment, $attachmentStates, true);
		$mail = $mailKnown ? $recordedMail : ($mailSelected || $recordedMail !== null ? 'unknown' : null);

		$inconsistent = ($mailSelected && $recordedMail === 'not_selected')
			|| ($mailSelection !== null && !$mailSelected && in_array($recordedMail, array('transport', 'hook'), true));
		if ($recordedAttachment !== null) {
			// A processing checkpoint can hold an unknown mail outcome before any attachment attempt.
			if (in_array($mail, array(null, 'not_selected', 'not_processed'), true)) {
				$inconsistent = $inconsistent || ($recordedAttachment !== 'not_processed'
					&& ($attachmentSelected || !in_array($recordedAttachment, array('not_required', 'not_selected'), true)));
			} elseif ($mail !== 'unknown' || $recordedAttachment !== 'not_processed') {
				$inconsistent = $inconsistent || !msmValidMailAttachmentEvidence(array('mail' => $mail, 'attachment' => $recordedAttachment), $withInvoice);
			}
		}

		// Older results and the other profiles may legitimately omit the separate attachment field.
		$missingRequired = MsmTransactionProfile::requiresCheckpoint($profile) && $attachmentSelected && $recordedAttachment === null;
		if ($inconsistent || $missingRequired) {
			$counts['mailwarning']++;
			$text = $inconsistent ? msmText('MSMMailEvidenceInconsistent') : msmText('MSMAttachmentStatus').': '.msmText('MSMAttachment_unknown');
			$summary .= '<div class="warning">'.$text.'</div>';
			if ($mailKnown) {
				$recordedText = '<q>'.msmText('MSMMail_'.$recordedMail).'</q>';
				if (!$inconsistent && $recordedMail !== 'transport') {
					$summary .= '<div class="warning">'.msmText('MSMRecordedMailOutcome').': '.$recordedText.'</div>';
				}
				$details .= '<div>'.msmText('Email').': '.$recordedText.'</div>';
			}
			// Quote the saved attachment statement without endorsing a contradiction.
			if ($attachmentKnown) { $details .= '<div>'.msmText('MSMAttachmentStatus').': <q>'.msmText('MSMAttachment_'.$recordedAttachment).'</q></div>'; }
		} else {
			if ($mail !== null) {
				$text = msmText('MSMMail_'.$mail);
				if ($mail === 'transport' || $mail === 'hook') { $counts[$mail]++; }
				elseif (!in_array($mail, array('not_selected', 'not_processed'), true)) { $counts['mailwarning']++; }
				if ($mail === 'failed') {
					$summary .= '<div class="warning">'.msmText('Email').': '.msmText('MailingStatusError').'</div>';
					$details .= '<div>'.$text.'</div>';
				} elseif (in_array($mail, array('transport', 'not_selected'), true) || ($mail === 'not_processed' && !$mailSelected)) {
					$details .= '<div>'.$text.'</div>';
				} else {
					$summary .= '<div class="warning">'.$text.'</div>';
				}
			}

			$attachment = $recordedAttachment;
			if ($attachment === null && $withInvoice && $mail === 'hook') {
				// Historical hook results have no separate attachment evidence.
				$attachment = 'unknown';
			}
			if ($attachment !== null) {
				$text = msmText('MSMAttachmentStatus').': '.msmText('MSMAttachment_'.$attachment);
				if (in_array($attachment, array('verified_for_transport', 'not_selected', 'not_required'), true)
					|| ($attachment === 'not_processed' && !$attachmentSelected)) {
					$details .= '<div>'.$text.'</div>';
				} else {
					$summary .= '<div class="warning">'.$text.'</div>';
				}
			}
		}
	} else {
		$summary .= $notices;
		$diagnostic = is_array($result['diagnostic'] ?? null) ? $result['diagnostic'] : array();
		$rollback = $result['rollback'] ?? null;
		if ($rollback !== null || $diagnostic) {
			$text = msmText($rollback === 'confirmed' ? 'MSMRollbackConfirmed' : 'MSMRollbackUnconfirmed');
			$summary .= '<div>'.msmText('MSMRollbackStatus').': '.$text.'</div>';
		}
		if (is_string($diagnostic['stage'] ?? null) && $diagnostic['stage'] !== '') {
			$details .= '<div>'.msmText('MSMDiagnosticStage').': '.dol_escape_htmltag($diagnostic['stage']).'</div>';
		}
		foreach (array('subscription_id', 'invoice_id', 'customer_id') as $field) {
			$id = msmResultId($diagnostic[$field] ?? null);
			if ($id) { $details .= '<div>'.$field.': #'.$id.' ('.msmText('MSMUnconfirmedIdentifier').')</div>'; }
		}
	}

	return '<div class="msm-result-summary">'.$summary.'</div>'
		.($details !== '' ? '<div data-msm-result-detail>'.$details.'</div>' : '');
}

function msmRenderBooking(array $state, $key, array $access = array())
{
	global $conf;
	$confirm = $state['phase'] === 'confirm';
	$html = '<div class="info">'.msmText($confirm ? 'MSMConfirmNotice' : 'MSMResultNotice').'</div>';
	if (!empty($state['profile']['profile'])) { $html .= '<p>'.msmText('MSMProfileUsed', $state['profile']['profile']).'</p>'; }
	if (!$confirm && $state['phase'] !== 'done') { $html .= '<div class="warning">'.msmText('MSMInterrupted').'</div>'; }
	if ($confirm) {
		$html .= '<form method="post" id="msm-confirm-form"><input type="hidden" name="token" value="'.dol_escape_htmltag(newToken()).'"><input type="hidden" name="preview" value="'.dol_escape_htmltag($key).'"><input type="hidden" name="revision" value="'.$state['revision'].'">';
		$html .= '<style>table[data-msm-options="1"]{border-collapse:collapse;border:0;box-shadow:none}table[data-msm-options="1"] tr > th,table[data-msm-options="1"] tr > td{text-align:left;font-weight:normal;padding:.2em .75em .2em 0;border:0}</style>';
		$html .= '<table data-msm-options="1" style="width:auto;max-width:100%;margin:0 0 1rem">';
		foreach (array('sendmail' => 'MSMPlanMail', 'invoice' => 'MSMPlanInvoice', 'autocreate' => 'MSMPlanThirdParty') as $option => $label) {
			$html .= '<tr><th scope="row">'.msmText($label).'</th><td>'.msmText($state['options'][$option] ? 'Yes' : 'No').'</td></tr>';
		}
		$html .= '</table>';
		if ($state['options']['invoice'] && $state['options']['sendmail']) { $html .= '<p class="info">'.msmText('MSMInvoiceMailPdfRequired').'</p>'; }
		if (msmInvoiceMayCreateContact($state)) { $html .= '<p class="warning">'.msmText('MSMThirdPartyContactMayBeCreated').'</p>'; }
	}
	if (!$confirm) {
		$html .= '<style>#msm-result-toggle[hidden],#msm-booking-results [data-msm-result-detail][hidden]{display:none}'
			.'#msm-booking-results .msm-result-summary,#msm-booking-results [data-msm-result-detail]{overflow-wrap:anywhere}</style>';
		$html .= '<div><button type="button" class="button" id="msm-result-toggle" aria-controls="msm-booking-results" aria-expanded="true" hidden'
			.' data-show="'.msmText('ShowDetails').'" data-hide="'.msmText('MSMHideDetails').'">'.msmText('MSMHideDetails').'</button></div>';
	}
	$html .= '<div'.($confirm ? '' : ' id="msm-booking-results"').' class="div-table-responsive" style="width:0;min-width:100%"><table class="noborder centpercent"><tr class="liste_titre">';
	foreach (array('Member', 'Type', 'Amount', 'DateSubscription', 'DateEndSubscription', 'Label', 'Status') as $label) { $html .= '<th>'.msmText($label).'</th>'; }
	$html .= '</tr>';
	$counts = array('success' => 0, 'not_processed' => 0, 'skipped' => 0, 'failed' => 0, 'unknown' => 0, 'transport' => 0, 'hook' => 0, 'mailwarning' => 0, 'invoice' => 0, 'pdf' => 0, 'pdfwarning' => 0, 'customer' => 0); $amounts = array();
	foreach ($state['rows'] as $id => $row) {
		$html .= '<tr><td>'.dol_escape_htmltag($row['member']).'</td><td>'.dol_escape_htmltag($row['type']).'</td><td>'
			.($confirm ? msmAmountDisplay($row) : dol_escape_htmltag(price($row['amount'], 0, '', is_string($row['amount']) ? 0 : 1).' '.$conf->currency)).'</td>';
		foreach (array('start', 'end') as $field) { $html .= '<td>'.dol_escape_htmltag($row[$field] > 0 ? dol_print_date($row[$field], 'day') : '').'</td>'; }
		$html .= '<td>'.dol_escape_htmltag($row['description']).'</td><td>';
		if ($confirm) {
			foreach ($row['notices'] as $notice) { $html .= '<div>'.msmText($notice).'</div>'; }
			if (!empty($row['invoice'])) {
				if (!empty($state['options']['invoice']) && msmCustomerClassificationMayChange($row)) { $html .= '<div class="warning">'.msmText('MSMCustomerClassificationMayChange').'</div>'; }
				$html .= '<div>'.msmInvoicePlanDetails($row, $state['invoice_display'][$id] ?? array()).'</div>';
			}
			if ($row['quantity'] == 1 && $row['unit'] === 'd') { $html .= '<div>'.msmText('MSMOneDay', dol_print_date($row['end'], 'day')).'</div>'; }
			foreach ($row['overlaps'] as $overlap) {
				$start = msmExistingOverlapDay($overlap['start']);
				$end = msmExistingOverlapDay($overlap['end']);
				$raw = ($start !== '' ? $overlap['start'] : '').' – '.($end !== '' ? $overlap['end'] : '');
				$html .= '<div title="'.dol_escape_htmltag($raw).'">#'.((int) $overlap['id']).' '.dol_escape_htmltag($start.' – '.$end).'</div>';
			}
			if (!$row['errors']) { $counts['success']++; $amounts[] = $row['amount']; }
			else { $counts['skipped']++; }
			if ($row['overlaps'] && !$row['errors']) { $html .= '<label><input type="checkbox" name="overlap['.$id.']" value="1"> '.msmText('MSMConfirmOverlap').'</label>'; }
		} else {
			$result = $state['results'][$id] ?? null;
			$html .= msmRenderBookingResult($id, is_array($result) ? $result : array(), is_array($state['options'] ?? null) ? $state['options'] : array(),
				$state['profile']['profile'] ?? null, $access[$id] ?? array(), $counts, $amounts);
		}
		$html .= '</td></tr>';
	}
	$html .= '</table></div><p>'.msmText($confirm ? 'MSMConfirmTotals' : 'MSMResultTotals', $counts['success'], $counts['skipped'], $counts['failed'], $counts['unknown'], msmAmountTotal($amounts).' '.$conf->currency).'</p>';
	if (!$confirm) {
		$html .= '<p>'.msmText('MSMNotProcessedTotal', $counts['not_processed']).'</p>';
		if (!empty($state['batch_stop'])) { $html .= '<div class="warning">'.msmText('MSMTerminalBatchStop').'</div>'; }
		if (!empty($state['checkpoint_failed'])) { $html .= '<div class="error">'.msmText('MSMSessionFailure').'</div>'; }
		$html .= '<p>'.msmText('MSMInvoiceTotals', $counts['invoice'], $counts['customer'], $counts['pdf'], $counts['pdfwarning']).'</p>';
		$html .= '<p>'.msmText('MSMMailTotals', $counts['transport'], $counts['hook'], $counts['mailwarning']).'</p>';
	}
	if ($confirm) {
		$html .= msmFooterActionStyle();
		$html .= '<div id="msm-submit-status" class="info" role="status" aria-live="polite" hidden>'.msmText('MSMProcessingNotice').'</div>';
		$html .= '<button type="submit" class="button msm-footer-action" name="action" value="edit">'.msmText('MSMEdit').'</button> ';
		$html .= '<button type="submit" class="button msm-footer-action" id="msm-final-submit" name="action" value="book"'.(!empty($state['profile_notice']) ? ' disabled' : '').'>'.msmText('MSMBook').'</button></form>';
	}
	return $html.'<p><a'.($state['phase'] === 'done' ? ' class="button"' : '').' href="'.dol_escape_htmltag(msmListUrl()).'">'.msmText('MSMBack').'</a></p>';
}
