<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require_once __DIR__.'/databasestate.class.php';

/** Observes the same outer Core transaction throughout. Booking issues BEGIN, COMMIT and ROLLBACK. */
final class MsmPostgreSQLGuardedTransaction implements MsmActiveTransactionGuard
{
	private $context;
	private $xid;
	private $admitted = false;
	private $failedFence = false;
	private $beforeCompletion;

	public function __construct(MsmDatabaseContext $context)
	{
		$context->postgresql();
		$this->context = $context;
	}

	public function isFor($db) { return $this->context->isFor($db); }
	public function isBoundTo(MsmDatabaseContext $context) { return $this->context === $context; }
	private function pg() { return $this->context->postgresql(); }
	public function financeLifecycle() { return $this->xid; }

	private function fail()
	{
		$this->pg()->invalidate();
	}

	private function observation($state, $owned = false)
	{
		return array('state' => $state, 'fresh' => true, 'owned' => $owned, 'reason' => '');
	}

	public function beforeBegin()
	{
		if ($this->xid !== null) { $this->fail(); }
		$this->pg()->requireCapabilities();
		$this->admitted = true;
		return $this->observation(MsmDatabaseState::IDLE);
	}

	public function afterBegin()
	{
		$pg = $this->pg();
		if (!$this->admitted || $this->xid !== null || !$pg->depth(1) || $pg->status() !== 'intrans') { $this->fail(); }
		$this->admitted = false;
		try {
			if (!$pg->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')) { $this->fail(); }
			$pg->requireIdentity();
			if ($pg->row('SELECT pg_catalog.pg_current_xact_id_if_assigned()::text AS xid')['xid'] !== null) { $this->fail(); }
			$this->xid = $pg->row('SELECT pg_catalog.pg_current_xact_id()::text AS xid')['xid'];
		} catch (Throwable $e) { $this->fail(); }
		if (!is_string($this->xid) || !preg_match('/^[1-9][0-9]*$/D', $this->xid)) { $this->fail(); }
		return $this->active();
	}

	public function active()
	{
		$pg = $this->pg();
		if ($this->failedFence || $this->xid === null || !$pg->depth(1) || $pg->status() !== 'intrans') { $this->fail(); }
		$pg->requireIdentity();
		try {
			$row = $pg->row("SELECT pg_catalog.pg_current_xact_id_if_assigned()::text AS xid,
				current_setting('transaction_isolation') AS isolation, current_setting('transaction_read_only') AS readonly");
		} catch (Throwable $e) { $this->fail(); }
		if ($row['xid'] !== $this->xid || $row['isolation'] !== 'read committed' || $row['readonly'] !== 'off'
			|| !$pg->depth(1) || $pg->status() !== 'intrans') { $this->fail(); }
		return $this->observation(MsmDatabaseState::ACTIVE, true);
	}

	public function requireSupportedIsolation(array $state)
	{
		if ($state !== $this->observation(MsmDatabaseState::ACTIVE, true)) { $this->fail(); }
	}

	public function lockSubscription()
	{
		$pg = $this->pg();
		$relation = $pg->relation('subscription');
		$this->active();
		// Native synchronous single statement. Only this known failure path can leave a
		// qualified INERROR state without a subsequent SQL ownership observation.
		if (!$pg->query('LOCK TABLE ONLY '.$relation.' IN SHARE ROW EXCLUSIVE MODE')) {
			$this->failedFence = $pg->depth(1) && $pg->status() === 'inerror';
			throw new RuntimeException('MSMPostgreSQLFenceFailed');
		}
		$pg->relation('subscription');
		$this->active();
	}

	public function rollbackContext()
	{
		$pg = $this->pg();
		if ($this->failedFence && $this->xid !== null && $pg->depth(1) && $pg->status() === 'inerror') {
			$this->beforeCompletion = 'ROLLBACK';
			return $this->observation(MsmDatabaseState::FAILED, true);
		}
		$state = $this->active();
		$this->beforeCompletion = 'ROLLBACK';
		return $state;
	}

	public function beforeCompletion()
	{
		$this->active();
		$this->pg()->requireDurableCommit();
		$this->beforeCompletion = 'COMMIT';
	}

	public function completed($operation, $acknowledged)
	{
		$pg = $this->pg();
		if ($this->xid === null || $this->beforeCompletion !== $operation
			|| !($operation === 'COMMIT' ? $acknowledged === 1 : MsmPostgreSQLContext::rollbackAcknowledged($acknowledged))
			|| !$pg->depth(0) || $pg->status() !== 'idle') { $this->fail(); }
		try { $row = $pg->row('SELECT pg_catalog.pg_xact_status($1::xid8) AS outcome', array($this->xid)); }
		catch (Throwable $e) { $this->fail(); }
		$pg->requireIdle();
		if ($row['outcome'] !== ($operation === 'COMMIT' ? 'committed' : 'aborted')) { $this->fail(); }
		$this->xid = $this->beforeCompletion = null;
		$this->failedFence = false;
		return $this->observation(MsmDatabaseState::IDLE);
	}
}
