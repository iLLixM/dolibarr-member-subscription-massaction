<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require_once __DIR__.'/preview.class.php';
require_once __DIR__.'/corecompatibility.class.php';
require_once __DIR__.'/databasestate.class.php';
require_once __DIR__.'/transactionprofile.class.php';
require_once __DIR__.'/coreguardedtransaction.class.php';
require_once __DIR__.'/postgresqlguardedtransaction.class.php';
require_once __DIR__.'/coreguardedrightsdb.class.php';
require_once __DIR__.'/filebookingcheckpoint.class.php';
/** One owned transaction per member. Invoice operations share the owned transaction. */
class MsmBookingService
{
	private $db;
	protected $databaseState;
	private $activeTransaction;
	private $coreTransaction;
	private $coreTerminal = false;
	/** Only the controller-created, consumed file-session capability may enter guarded finance. */
	private $coreCheckpoint;
	private $financeOperation;
	public function __construct($db, MsmDatabaseState $databaseState = null)
	{
		$this->db = $db; $this->databaseState = $databaseState ?? new MsmDatabaseState($db);
		if (!$this->databaseState->isFor($db)) { throw new InvalidArgumentException('MSMDatabaseUnsupported'); }
		$this->activeTransaction = $this->databaseState;
	}
	protected function profiles()
	{
		global $conf;
		return new MsmTransactionProfile($this->db, $this->databaseState, (int) $conf->entity);
	}
	/** A fresh bounded coordinator may be reused for several acknowledged NO_CHAIN members. */
	protected function coreTransaction()
	{
		if ($this->coreTransaction === null) { $this->coreTransaction = new MsmCoreGuardedTransaction($this->db, $this->databaseState->context()); }
		return $this->coreTransaction;
	}
	/** Controller readiness must never probe Performance Schema for Core-Guarded. */
	public function coreGuardedReadiness()
	{
		$state = $this->coreTransaction()->beforeBegin();
		if ($state['state'] !== MsmDatabaseState::IDLE || !$state['fresh']) {
			throw new RuntimeException($state['reason'] ?: 'MSMTransactionUnknown');
		}
	}
	public function postgreSQLReadiness()
	{
		$guard = new MsmPostgreSQLGuardedTransaction($this->databaseState->context());
		$guard->beforeBegin();
	}
	/** ADR-08A: recheck the same connection and a fresh nonterminal context. */
	public function requireIsolatedMailContinuation()
	{
		MsmFileBookingCheckpoint::requireRuntime();
		$guard = $this->coreTransaction();
		if ($this->coreTerminal || !$guard->nonterminalAcknowledged()) {
			throw new RuntimeException('MSMTransactionUnknown');
		}
		$this->coreGuardedReadiness();
		if (!$guard->nonterminalAcknowledged()) { throw new RuntimeException('MSMTransactionUnknown'); }
	}
	/** Every invoice factory receives the SAME already-selected active guard; metadata remains separate. */
	protected function invoicing() { require_once __DIR__.'/invoice.class.php'; return new MsmInvoiceService($this->db, $this->databaseState, $this->activeTransaction, $this->coreCheckpoint, $this); }
	/** Verify the operation currently inside Booking's guarded finance call. */
	final public function requireFinanceAdmission(MsmDatabaseState $observer, MsmActiveTransactionGuard $guard,
		MsmFileBookingCheckpoint $checkpoint, $member, $subscription, array $row, $actor)
	{
		$operation = $this->financeOperation;
		if ($observer !== $this->databaseState || $guard !== $this->activeTransaction
			|| $checkpoint !== $this->coreCheckpoint || $operation === null
			|| $operation !== array($guard->financeLifecycle(), $member, (int) $member->id, (int) $member->entity, $subscription, $row, $actor, (int) $actor->id)) {
			throw new RuntimeException('MSMCoreGuardedSessionUnsupported');
		}
		$checkpoint->requireFinanceContinuation((int) $member->id, $row, $actor);
	}

	protected function member($id)
	{
		require_once __DIR__.'/bookingmember.class.php';
		$member = new MsmBookingMember($this->db); $member->id = $id;
		return $member;
	}
	/** Fresh Core user; overridable solely by isolated synthetic test fixtures. */
	protected function newCurrentUser() { return new User($this->db); }
	protected function currentUser($user, $coreGuarded = false)
	{
		$current = $this->newCurrentUser();
		if ($coreGuarded) {
			// Core User::fetch() returns 0 for a missing user and <0 for a
			// SQL/load error. A technical error must never be rollback-qualified
			// as an ordinary permission refusal after Core BEGIN.
			try { $fetched = $current->fetch($user->id); }
			catch (Throwable $e) { throw new RuntimeException('MSMTransactionUnknown', 0, $e); }
			// Core User::fetch() ignores the return from fetch_optionals().
			// A failed optional-field SQL query is recorded in this fresh
			// User object's errors array even when fetch() returns success.
			if ($fetched < 0 || ($fetched > 0 && !empty($current->errors))) {
				throw new RuntimeException('MSMTransactionUnknown');
			}
		} else {
			$fetched = $current->fetch($user->id);
		}
		if ($fetched <= 0 || empty($current->status)) { throw new RuntimeException('NotEnoughPermissions'); }
		if (!$coreGuarded) {
			// Preserve the previous EnhancedMySQL/MariaDBSnapshot behavior.
			$current->loadRights('', 1);
			return $current;
		}
		// Core loadRights() is void and can silently ignore a failed SQL
		// query. Observe the exact calls on this user's original DoliDB and
		// throw before any partial rights can authorize business operations.
		$originalDb = $current->db;
		$current->db = new MsmCoreGuardedRightsDb($originalDb);
		try { $current->loadRights('', 1); }
		catch (Throwable $e) { throw new RuntimeException('MSMTransactionUnknown', 0, $e); }
		finally { $current->db = $originalDb; }
		return $current;
	}
	protected function preview($member) { return new MsmPreviewService($this->db, $member); }
	protected function one($sql)
	{
		$res = $this->db->query($sql);
		if (!$res) { throw new RuntimeException('SubscriptionBulkDatabaseError'); }
		$row = $this->db->fetch_object($res); $this->db->free($res);
		return $row;
	}
	protected function requireOwned()
	{
		$state = $this->activeTransaction->active();
		if ($state['state'] !== MsmDatabaseState::ACTIVE || !$state['fresh'] || !$state['owned']) { throw new RuntimeException('MSMTransactionUnknown'); }
		$this->activeTransaction->requireSupportedIsolation($state);
	}
	/** Read-only readiness; repeat after all locks, before any business writes. */
	public function checkTables($invoice = false, $autocreate = false)
	{
		$productid = $invoice ? MsmInvoiceProfile::configuredProductId() : 0;
		$this->databaseState->requireTransactionalTables(array('adherent', 'adherent_type', 'subscription'));
		$events = array('MEMBER_SUBSCRIPTION_CREATE');
		if ($invoice) {
			$this->invoicing()->checkTables();
			$events = array_merge($events, array('BILL_CREATE', 'LINEBILL_INSERT', 'BILL_VALIDATE'));
			if ($autocreate) {
				$events[] = 'COMPANY_CREATE';
				if (getDolGlobalString('THIRDPARTY_DEFAULT_CREATE_CONTACT')) { $events[] = 'CONTACT_CREATE'; }
			}
			if ($productid > 0) { $this->databaseState->requireTransactionalTables(array('product')); }
		}
		// Pinned Core ActionsAuto writes these only for enabled automatic events.
		// No generic promise about unknown third-party triggers or extra-field hooks.
		if (isModEnabled('agenda')) {
			foreach ($events as $event) {
				if (getDolGlobalString('MAIN_AGENDA_ACTIONAUTO_'.$event)) {
					$this->databaseState->requireTransactionalTables(array('actioncomm', 'actioncomm_resources'));
					break;
				}
			}
		}
	}
	protected function lock($id)
	{
		$row = $this->one('SELECT rowid, fk_adherent_type FROM '.$this->db->prefix().'adherent WHERE rowid = '.((int) $id).' FOR UPDATE');
		if (!$row) { throw new RuntimeException('NotEnoughPermissions'); }
		$this->one('SELECT rowid FROM '.$this->db->prefix().'adherent_type WHERE rowid = '.((int) $row->fk_adherent_type).' FOR UPDATE');
	}
	protected function verifyStored($id, $subscription, $member, array $row)
	{
		$saved = $this->one('SELECT fk_adherent, fk_type, subscription, dateadh, datef, note FROM '.$this->db->prefix().'subscription WHERE rowid = '.((int) $subscription));
		// E2: retain independent checks for analyzed contracts; Core remains the only writer.
		$policy = MsmCoreCompatibility::current();
		$latest = $policy['latest_end'] === null ? null : $this->one('SELECT '.($policy['latest_end'] ? 'MAX(datef) AS datef' : 'datef').' FROM '.$this->db->prefix().'subscription WHERE fk_adherent = '.((int) $id).($policy['latest_end'] ? '' : ' ORDER BY dateadh DESC'.$this->db->plimit(1)));
		$stored = $this->one('SELECT datefin FROM '.$this->db->prefix().'adherent WHERE rowid = '.((int) $id));
		// SQL NULL and Core's empty timestamp represent the same absent end.
		$objectEnd = ($member->datefin === null || $member->datefin === '') ? null : $this->db->idate($member->datefin);
		$storedEnd = $stored && $stored->datefin !== '' ? $stored->datefin : null;
		$latestEnd = $latest && $latest->datef !== '' ? $latest->datef : null;
		if ($member->msmEndUpdate <= 0 || !$saved || !$stored
			|| (int) $saved->fk_adherent !== (int) $id || (int) $saved->fk_type !== (int) $member->typeid
			|| abs((float) $saved->subscription - $row['amount']) > 0.00000001
			|| $saved->dateadh !== $this->db->idate($row['start']) || $saved->datef !== $this->db->idate($row['end'])
			|| (string) $saved->note !== $row['description']
			|| $storedEnd !== $member->msmCoreEnd
			|| $objectEnd !== $member->msmCoreEnd
			|| ($policy['latest_end'] !== null && (!$latest || $storedEnd !== $latestEnd))) {
			throw new RuntimeException('MSMConsistencyError');
		}
	}
	/** Roll back only our own context; ambiguous depth/connection failures stop the batch. */
	/** Only these observed, non-SQL business failures allow an owned Core rollback. */
	protected function coreGuardedBusinessRollbackAllowed(Throwable $e, $stage = 'preflight')
	{
		// A *typed*, explicitly raised business refusal before the first finance
		// Core API is the only new CF05-04 qualification. Arbitrary messages from
		// Societe/Facture/SQL are NOT sufficient, even if their text is identical.
		if ($stage === 'finance_precheck') {
			return $e instanceof MsmQualifiedCoreFinanceBusinessError
				&& in_array($e->getMessage(), array('MSMChangedConfirmation', 'NotEnoughPermissions'), true);
		}
		// Previously qualified preflight/contribution reasons remain unchanged.
		// All later customer/invoice/commit/unknown stages fail closed.
		if (!in_array($stage, array('preflight', 'subscription'), true)) { return false; }
		return in_array($e->getMessage(), array('MSMChangedConfirmation', 'NotEnoughPermissions', 'MSMTransactionUnsupported', 'MSMConsistencyError'), true);
	}
	private function rollbackOwned($coreGuarded = false)
	{
		$state = $this->activeTransaction->rollbackContext();
		// FAILED is reserved for future failed-but-open backends, never an alias for UNKNOWN.
		if (!in_array($state['state'], array(MsmDatabaseState::ACTIVE, MsmDatabaseState::FAILED), true) || !$state['owned'] || !$state['fresh']) { return false; }
		if ($coreGuarded) { $this->activeTransaction->beforeCompletion(); }
		$acknowledged = $this->db->rollback();
		$ended = $this->activeTransaction->completed('ROLLBACK', $acknowledged);
		return $ended['state'] === MsmDatabaseState::IDLE && $ended['fresh'];
	}
	public function book($id, array $expected, array $options, $user, $overlapConfirmed, $checkpoint = null)
	{
		$result = array('status' => 'failed', 'message' => 'MSMBookingFailed', 'id' => 0, 'amount' => 0, 'mail' => 'not_selected', 'stop' => false);
		if ($this->coreTerminal) { $result['status'] = 'not_processed'; $result['stop'] = true; $result['message'] = 'MSMBatchStopped'; return $result; }
		if ((!empty($options['invoice']) && empty($expected['invoice'])) || (!empty($options['autocreate']) && empty($options['invoice']))) { $result['message'] = 'MSMUnsupportedAction'; return $result; }
		if (!MsmPreviewService::canCreateSubscriptionWithOptions($user, !empty($options['invoice']), !empty($options['sendmail']))) { $result['message'] = 'NotEnoughPermissions'; return $result; }
		// Never touch a transaction owned by another caller.
		if ((int) $this->db->transaction_opened !== 0) { $result['status'] = 'unknown'; $result['stop'] = true; return $result; }
		$owned = false; $beginAttempted = false; $committing = false; $invoice = null;
		$this->coreCheckpoint = null;
		$coreGuarded = $postgresql = false;
		$this->activeTransaction = $this->databaseState;
		$diagnostic = array('stage' => 'preflight', 'subscription_id' => 0, 'invoice_id' => 0, 'customer_id' => 0);
		try {
			$this->databaseState->requireContext();
			MsmCoreCompatibility::booking($this->db); // Capability failures precede transactions/writes.
			$profile = $this->profiles()->admit($expected['_profile'] ?? null, $user, $options);
			$coreGuarded = ($profile['profile'] === 'CoreGuarded');
			$postgresql = ($profile['profile'] === 'PostgreSQLGuarded');
			$checkpointRequired = MsmTransactionProfile::requiresCheckpoint($profile['profile']);
			if ($coreGuarded) { $this->activeTransaction = $this->coreTransaction(); }
			if ($postgresql) {
				$this->activeTransaction = new MsmPostgreSQLGuardedTransaction($this->databaseState->context());
			}
			if ($checkpointRequired) {
				// Direct service calls cannot bypass the HTTP file-session checkpoint.
				if (!($checkpoint instanceof MsmFileBookingCheckpoint)) { throw new RuntimeException('MSMCoreGuardedSessionUnsupported'); }
				MsmFileBookingCheckpoint::requireRuntime();
				$checkpoint->requireProcessing((int) $id, $expected['_profile'], $user, $expected, $options, $this->databaseState->context());
				// The same consumed one-shot capability is required by every
				// subsequently invoked CoreGuarded Invoice service instance.
				$this->coreCheckpoint = $checkpoint;
			}
			$initial = $this->activeTransaction->beforeBegin();
			if ($initial['state'] !== MsmDatabaseState::IDLE || !$initial['fresh']) {
				$result['status'] = 'unknown'; $result['stop'] = true; $result['message'] = $initial['reason'];
				if ($coreGuarded) { $this->coreTerminal = true; }
				return $result;
			}
			$this->checkTables(!empty($options['invoice']), !empty($options['autocreate']));
			if ($coreGuarded) {
				$this->activeTransaction->begin(); // Performs final SET RR immediately before Core BEGIN.
				$beginAttempted = true; $owned = true;
			} else {
				if ($postgresql) { $this->databaseState->context()->postgresql()->requireIdle(); }
				else { $this->databaseState->requireContext(); }
				$beginAttempted = true;
				if (!$this->db->begin()) { throw new RuntimeException('SubscriptionBulkDatabaseError'); }
				$owned = true;
			}
			$begun = $this->activeTransaction->afterBegin();
			if ($begun['state'] !== MsmDatabaseState::ACTIVE || !$begun['fresh'] || !$begun['owned']) { throw new RuntimeException('MSMTransactionUnknown'); }
			$this->activeTransaction->requireSupportedIsolation($begun);
			if ($postgresql) {
				$diagnostic['stage'] = 'subscription_fence';
				$this->activeTransaction->lockSubscription();
				$diagnostic['stage'] = 'preflight';
			}
			$this->lock($id);
			if (!empty($options['invoice'])) { $this->invoicing()->lock($id); }
			// MySQL ENGINE metadata reads establish a consistent view. Defer them
			// until all locks are held so preview and Core SELECTs see prior winners.
			$this->checkTables(!empty($options['invoice']), !empty($options['autocreate']));
			$user = $this->currentUser($user, $checkpointRequired);
			if (!MsmPreviewService::canCreateSubscriptionWithOptions($user, !empty($options['invoice']), !empty($options['sendmail']))) { throw new RuntimeException('NotEnoughPermissions'); }
			$member = $this->member($id);
			$invoiceDisplay = null;
			$row = $this->preview($member)->previewSubscriptionWithOptions($user, $expected['start'], !empty($options['invoice']), $options['sendmail'], $expected['end'], !empty($options['autocreate']), $options['description'], $invoiceDisplay, null, $expected['amount_override'] ?? null);
			$amountFields = array_flip(array('default_amount', 'amount_override', 'amount', 'amount_context'));
			if ($row['errors'] || array_intersect_key($expected, $amountFields) !== array_intersect_key($row, $amountFields)
				|| !hash_equals($expected['fingerprint'], $row['fingerprint']) || ($row['overlaps'] && !$overlapConfirmed)) {
				$result['status'] = 'skipped';
				throw new RuntimeException('MSMChangedConfirmation');
			}
			// F38-03: seal the recipient of the freshly reloaded member and
			// the revalidated preview before any Core business action.
			// This original in-process capability later rejects altered
			// recipient/entity/mail parameters before Hook/SMTP.
			if ($checkpointRequired && !empty($options['sendmail'])) {
				$checkpoint->bindMailRecipient((int) $id, $member, $row);
			}
			$this->requireOwned();
			$diagnostic['stage'] = 'subscription';
			$subscription = $member->subscription($row['start'], $row['amount'], 0, '', $row['description'], '', '', '', $row['end'], $member->typeid);
			$diagnostic['subscription_id'] = max(0, (int) $subscription);
			$this->requireOwned();
			if ($subscription <= 0) { throw new RuntimeException('MSMBookingFailed'); }
			if (!empty($options['invoice'])) {
				// The controller adds this UI flag after fingerprinting. Carry it
				// from the verified confirmation for the exact finance row check.
				if ($checkpointRequired && array_key_exists('manualend', $expected)) {
					$row += array('manualend' => $expected['manualend']);
				}
				if ($checkpointRequired) {
					$lifecycle = $this->activeTransaction->financeLifecycle();
					if ($lifecycle === null) { throw new RuntimeException('MSMTransactionUnknown'); }
					$this->financeOperation = array($lifecycle, $member, (int) $member->id, (int) $member->entity, $subscription, $row, $user, (int) $user->id);
				}
				try { $invoice = $this->invoicing()->create($member, $subscription, $row, $user, $diagnostic); }
				finally { $this->financeOperation = null; }
			}
			$this->databaseState->requireContext();
			$this->verifyStored($id, $subscription, $member, $row);
			$this->requireOwned();
			$diagnostic['stage'] = 'commit';
			if ($coreGuarded || $postgresql) { $this->activeTransaction->beforeCompletion(); }
			$committing = true;
			$acknowledged = $this->db->commit();
			$ended = $this->activeTransaction->completed('COMMIT', $acknowledged);
			if ($ended['state'] !== MsmDatabaseState::IDLE || !$ended['fresh']) { throw new RuntimeException('MSMTransactionUnknown'); }
			$owned = false;
			$result = array('status' => 'success', 'message' => 'MSMBooked', 'id' => (int) $subscription, 'amount' => $row['amount'], 'mail' => 'not_selected', 'stop' => false);
			if ($coreGuarded) {
				$continue = $this->activeTransaction->nonterminalAcknowledged();
				$result['completion'] = $continue ? 'nonterminal_acknowledged' : 'terminal_acknowledged';
				$result['stop'] = !$continue;
				if (!$continue) { $this->coreTerminal = true; }
			}
			if ($postgresql) { $result['completion'] = 'nonterminal_acknowledged'; }
			// Internal only; never put live DB objects in the session/result renderer.
			$result['_member'] = $member;
			if ($invoice !== null) { $result['invoice'] = $invoice; }
		} catch (Throwable $e) {
			$safe = false;
			if ($e instanceof MsmDatabaseContextChanged && !$beginAttempted
				&& (!$coreGuarded || !$this->activeTransaction->beginAttempted())) {
				// A bound context rejected before our BEGIN cannot have started this member.
				$result['status'] = 'not_processed';
				$result['stop'] = true;
				$result['message'] = 'MSMTransactionUnknown';
			} elseif ($coreGuarded) {
				$beginAttempted = $beginAttempted || $this->activeTransaction->beginAttempted();
				$qualifiedBusinessError = $this->coreGuardedBusinessRollbackAllowed($e, $diagnostic['stage']);
				// No S error mappings have been qualified yet. Unknown SQL, 1213/1205,
				// nested failures or connection faults NEVER authorize a foreign rollback.
				if ($owned && !$committing && $qualifiedBusinessError) {
					try { $safe = $this->rollbackOwned(true); } catch (Throwable $ignored) {}
				}
				if ($safe) {
					$result['completion'] = $this->activeTransaction->nonterminalAcknowledged() ? 'nonterminal_acknowledged' : 'terminal_acknowledged';
					$result['stop'] = $result['completion'] !== 'nonterminal_acknowledged';
					if ($result['status'] !== 'skipped') { $result['status'] = 'failed'; }
					$result['message'] = $e->getMessage();
				} elseif ($e instanceof MsmCoreGuardedEntryRejected && !$beginAttempted) {
					$result['status'] = 'not_processed'; $result['message'] = 'MSMTransactionUnsupported'; $result['stop'] = true;
				} elseif (!$beginAttempted && !$owned && !in_array($e->getMessage(), array('MSMTransactionUnknown', 'MSMDatabaseObservationUnavailable'), true)) {
					$result['status'] = 'not_processed'; $result['message'] = $e->getMessage(); $result['stop'] = true;
				} else {
					$result['status'] = 'unknown'; $result['stop'] = true; $result['message'] = 'MSMTransactionUnknown';
				}
				if ($result['stop']) { $this->coreTerminal = true; }
			} elseif ($postgresql) {
				if ($owned && !$committing) {
					try { $safe = $this->rollbackOwned(); } catch (Throwable $ignored) {}
				}
				if ($safe) {
					$result['completion'] = 'nonterminal_acknowledged';
					$result['status'] = $result['status'] === 'skipped' ? 'skipped' : 'failed';
					$qualified = $this->coreGuardedBusinessRollbackAllowed($e, $diagnostic['stage']);
					$result['stop'] = !$qualified;
					$result['message'] = $qualified || in_array($e->getMessage(), array('MSMPostgreSQLFenceFailed', 'MSMPostgreSQLDurability', 'MSMInvoicePreflightDatabaseError'), true)
						? $e->getMessage() : 'MSMBookingFailed';
				} else {
					$result['status'] = $beginAttempted ? 'unknown' : 'not_processed';
					$result['stop'] = true;
					$reason = $e->getMessage();
					$result['message'] = !$beginAttempted && in_array($reason, array('MSMPostgreSQLCapabilities', 'MSMPostgreSQLDurability'), true)
						? $reason : 'MSMTransactionUnknown';
				}
				if ($result['stop']) { $this->coreTerminal = true; }
			} else {
				if (!$owned) { $result['stop'] = true; }
				if ($owned && !$committing) { try { $safe = $this->rollbackOwned(); } catch (Throwable $ignored) {} }
				if ($committing || ($beginAttempted && !$owned) || ($owned && !$safe)
					|| $e instanceof MsmDatabaseContextChanged) { $result['status'] = 'unknown'; $result['stop'] = true; $result['message'] = 'MSMTransactionUnknown'; }
				else { $result['message'] = in_array($e->getMessage(), array('MSMCoreVersionUnsupported', 'MSMCoreContractUnsupported', 'MSMChangedConfirmation', 'MSMConsistencyError', 'MSMTransactionUnsupported', 'MSMProfileChanged', 'MSMProfileInvalid', 'MSMProfileUnavailable', 'MSMProfileSelectionRequired', 'MSMProfileFeatureUnavailable', 'MSMCoreGuardedPending', 'NotEnoughPermissions', 'MSMInvoiceFailed', 'MSMProductUnavailable', 'MSMInvoicePreflightDatabaseError'), true) ? $e->getMessage() : 'MSMBookingFailed'; }
			}
		}
		if ($result['status'] !== 'success') { $result['diagnostic'] = $diagnostic; $result['rollback'] = $owned && !$committing && !empty($safe) ? 'confirmed' : 'unconfirmed'; }
		return $result;
	}
}
