<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once __DIR__.'/postgresqlcontext.class.php';

class MsmDatabaseContextChanged extends RuntimeException
{
	private $effectStarted = false;
	public function markEffectStarted() { $this->effectStarted = true; }
	public function effectStarted() { return $this->effectStarted; }
}

/** Request-local binding. PostgreSQL also samples server identity on the original connection. */
final class MsmDatabaseContext
{
	private $handler;
	private $driver;
	private $wrapped;
	private $handle;
	private $thread;
	private $database;
	private $prefix;
	private $invalid = false;
	private $postgresql;

	public function __construct($handler)
	{
		$this->handler = $handler;
		$this->wrapped = $handler instanceof TraceableDB;
		$this->driver = $this->wrapped ? ($handler->db ?? null) : $handler;
		$handle = $this->driver->db ?? null;
		if ($this->wrapped) {
			try {
				if (!self::coreClass($handler, 'TraceableDB', '/debugbar/class/TraceableDB.php')
					|| !self::coreClass($this->driver, 'DoliDBMysqli', '/core/db/mysqli.class.php')
					|| !($this->driver instanceof DoliDB) || !($handle instanceof mysqli)) {
					throw new RuntimeException();
				}
				$this->prefix = $this->driver->prefix();
				$this->database = $this->driver->database_name;
				if ($this->prefix !== MAIN_DB_PREFIX || !is_string($this->database) || $this->database === ''
					|| ($GLOBALS['dolibarr_main_db_name'] ?? $this->database) !== $this->database) {
					throw new RuntimeException();
				}
				$this->handle = $handle;
				$this->thread = (string) $handle->thread_id;
				$this->requireCurrent();
			} catch (Throwable $e) {
				throw new RuntimeException('MSMDebugBarDatabaseUnsupported');
			}
		} elseif (($handler->type ?? null) === 'pgsql') {
			if (!self::coreClass($handler, 'DoliDBPgsql', '/core/db/pgsql.class.php')
				|| !($handler instanceof DoliDB) || !MsmPostgreSQLContext::supports($handle)) {
				throw new RuntimeException('MSMDatabaseUnsupported');
			}
			$this->postgresql = new MsmPostgreSQLContext($handler);
		} else {
			if (!($handler instanceof DoliDB) || ($handler->type ?? null) !== 'mysqli' || !($handle instanceof mysqli)) {
				throw new RuntimeException('MSMDatabaseUnsupported');
			}
			// Family and driver admission remain with the original observers.
			$this->handle = $handle;
			try { $this->thread = (string) $handle->thread_id; }
			catch (Throwable $e) { throw new RuntimeException('MSMDatabaseUnsupported'); }
			if ($this->thread === '' || $this->thread === '0') { throw new RuntimeException('MSMDatabaseUnsupported'); }
		}
	}

	private static function coreClass($object, $class, $relative)
	{
		if (!is_object($object) || get_class($object) !== $class || !defined('DOL_DOCUMENT_ROOT')) { return false; }
		$source = realpath(DOL_DOCUMENT_ROOT.$relative);
		return $source !== false && realpath((new ReflectionClass($object))->getFileName()) === $source;
	}

	public function driver() { return $this->driver; }
	public function isFor($db) { return $this->driver === $db; }

	/** Local topology check, also usable for a qualified INERROR rollback. */
	public function postgresql()
	{
		if ($this->postgresql === null || $this->invalid || ($GLOBALS['db'] ?? null) !== $this->handler
			|| ($this->driver->type ?? null) !== 'pgsql') {
			$this->invalid = true;
			throw new MsmDatabaseContextChanged('MSMTransactionUnknown');
		}
		return $this->postgresql;
	}

	/** Include schema evidence in an existing SELECT, without an extra probe. */
	public function databaseColumn() { return $this->wrapped ? ', DATABASE() AS msm_schema' : ''; }

	public function requireDatabase($row)
	{
		if ($this->wrapped && ($row->msm_schema ?? null) !== $this->database) {
			$this->invalid = true;
		}
		$this->requireCurrent();
	}

	public function requireEffectContext()
	{
		$this->requireCurrent();
		if ($this->postgresql !== null) { $this->postgresql()->requireIdle(); }
	}

	/** Recheck at adapter exit while its actual effect-entry evidence is still available. */
	public function requireCurrentAfterEffect($effectStarted)
	{
		try { $this->requireEffectContext(); }
		catch (MsmDatabaseContextChanged $e) {
			if ($effectStarted) { $e->markEffectStarted(); }
			throw $e;
		}
	}

	/** RELEASE can close the retained mysqli handle after the driver's positive acknowledgement. */
	public function requireCurrent($released = false)
	{
		if ($this->postgresql !== null) {
			try {
				if ($released) { throw new RuntimeException(); }
				$this->postgresql()->requireIdentity();
				return;
			} catch (Throwable $e) {
				$this->invalid = true;
				throw new MsmDatabaseContextChanged('MSMTransactionUnknown');
			}
		}
		try {
			if ($this->invalid || ($GLOBALS['db'] ?? null) !== $this->handler || $this->driver->type !== 'mysqli'
				|| ($this->handle !== null && ($this->driver->db ?? null) !== $this->handle)) {
				throw new RuntimeException();
			}
			if ($this->wrapped && (($this->handler->db ?? null) !== $this->driver
				|| $this->handler->type !== 'mysqli'
				|| $this->driver->prefix() !== $this->prefix || $this->handler->prefix() !== $this->prefix
				|| $this->driver->database_name !== $this->database
				|| ($GLOBALS['dolibarr_main_db_name'] ?? $this->database) !== $this->database
				|| ($this->handler->database_name ?? $this->database) !== $this->database
				|| (!$released && (!$this->driver->connected || !$this->driver->database_selected))
				|| ($this->handler->connected !== null && $this->handler->connected !== $this->driver->connected)
				|| ($this->handler->database_selected !== null && $this->handler->database_selected !== $this->driver->database_selected)
				|| !isset($this->driver->transaction_opened)
				|| !preg_match('/^[0-9]+$/D', (string) $this->driver->transaction_opened))) {
				throw new RuntimeException();
			}
			if (!$released && $this->handle !== null
				&& ($this->thread === '' || $this->thread === '0' || (string) $this->handle->thread_id !== $this->thread)) {
				throw new RuntimeException();
			}
		} catch (Throwable $e) {
			$this->invalid = true;
			throw new MsmDatabaseContextChanged('MSMTransactionUnknown');
		}
	}
}
