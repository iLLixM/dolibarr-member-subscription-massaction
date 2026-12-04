<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Connection evidence for a direct, stock Core PostgreSQL driver. */
final class MsmPostgreSQLContext
{
	private $db;
	private $handle;
	private $pid;
	private $identity;
	private $relations = array();
	private $invalid = false;

	public function __construct($db)
	{
		$this->db = $db;
		$this->handle = $db->db;
		try {
			$this->pid = pg_get_pid($this->handle);
			if ($this->pid <= 0 || $this->status() !== 'idle' || !$this->depth(0)) {
				throw new RuntimeException();
			}
			$this->identity = $this->readIdentity();
			$i = $this->identity;
			if ($i['database'] !== $db->database_name || $i['role'] !== $db->database_user
				|| $i['role'] !== $i['login'] || $i['pid'] !== (string) $this->pid
				|| ($GLOBALS['dolibarr_main_db_name'] ?? $i['database']) !== $i['database']
				|| $db->prefix() !== MAIN_DB_PREFIX || !preg_match('/^[a-z][a-z0-9_]*$/D', $db->prefix())
				|| (!is_string($i['schema']) || $i['schema'] === '') || !ctype_digit($i['version_num'] ?? '') || (int) $i['version_num'] < 150000) {
				throw new RuntimeException();
			}
		} catch (Throwable $e) {
			throw new RuntimeException('MSMDatabaseUnsupported');
		}
	}

	public static function supports($handle)
	{
		return extension_loaded('pgsql')
			&& ($handle instanceof PgSql\Connection || (is_resource($handle) && get_resource_type($handle) === 'pgsql link'));
	}

	/** One request binding stays invalid after a detected contradiction. */
	public function invalidate()
	{
		$this->invalid = true;
		throw new MsmDatabaseContextChanged('MSMTransactionUnknown');
	}

	public function requireNative()
	{
		try {
			if (!$this->invalid && ($GLOBALS['db'] ?? null) === $this->db && $this->db->type === 'pgsql'
				&& $this->db->db === $this->handle && $this->db->connected && $this->db->database_selected
				&& pg_connection_status($this->handle) === PGSQL_CONNECTION_OK && pg_get_pid($this->handle) === $this->pid
				&& ($this->identity === null || ($this->identity['database'] === $this->db->database_name
					&& $this->identity['role'] === $this->db->database_user && $this->db->prefix() === MAIN_DB_PREFIX
					&& ($GLOBALS['dolibarr_main_db_name'] ?? $this->db->database_name) === $this->db->database_name))) {
				return;
			}
		} catch (Throwable $e) {
			// Closed handles can throw on newer PHP.
		}
		$this->invalidate();
	}

	public function status()
	{
		$this->requireNative();
		return array(
			PGSQL_TRANSACTION_IDLE => 'idle', PGSQL_TRANSACTION_INTRANS => 'intrans',
			PGSQL_TRANSACTION_INERROR => 'inerror', PGSQL_TRANSACTION_ACTIVE => 'busy',
		)[pg_transaction_status($this->handle)] ?? 'unknown';
	}

	public function depth($depth)
	{
		return in_array($this->db->transaction_opened ?? null, array($depth, (string) $depth), true);
	}

	public function query($sql, array $parameters = array())
	{
		if (!in_array($this->status(), array('idle', 'intrans'), true)) {
			$this->invalidate();
		}
		$result = @pg_query_params($this->handle, $sql, $parameters);
		$this->requireNative();
		return $result;
	}

	public function row($sql, array $parameters = array())
	{
		$result = $this->query($sql, $parameters);
		if (!$result) { throw new RuntimeException('MSMDatabaseObservationUnavailable'); }
		try {
			if (pg_num_rows($result) !== 1) { throw new RuntimeException('MSMDatabaseObservationUnavailable'); }
			return pg_fetch_assoc($result);
		} finally { pg_free_result($result); }
	}

	private function readIdentity()
	{
		return $this->row('SELECT current_database() AS database, current_user AS role, session_user AS login,
			pg_catalog.pg_backend_pid()::text AS pid, current_schema() AS schema, pg_catalog.current_schemas(true)::text AS search_path,
			current_setting(\'server_version_num\') AS version_num, current_setting(\'server_version\') AS version');
	}

	public function requireIdentity()
	{
		try { $current = $this->readIdentity(); }
		catch (Throwable $e) { $this->invalidate(); }
		if ($current !== $this->identity) { $this->invalidate(); }
	}

	public function version()
	{
		$this->requireIdentity();
		return preg_match('/^[0-9]+\.[0-9]+(?:\.[0-9]+)?/', $this->identity['version'], $m) ? $m[0] : null;
	}

	public function requireIdle()
	{
		if ($this->status() !== 'idle' || !$this->depth(0)) { $this->invalidate(); }
		$this->requireIdentity();
	}

	public function requireCapabilities()
	{
		$this->requireIdle();
		$row = $this->row("SELECT has_function_privilege('pg_catalog.pg_current_xact_id()', 'EXECUTE') AS assign,
			has_function_privilege('pg_catalog.pg_current_xact_id_if_assigned()', 'EXECUTE') AS observe,
			has_function_privilege('pg_catalog.pg_xact_status(xid8)', 'EXECUTE') AS completion,
			current_setting('transaction_read_only') AS readonly");
		if ($row !== array('assign' => 't', 'observe' => 't', 'completion' => 't', 'readonly' => 'off')) {
			throw new RuntimeException('MSMPostgreSQLCapabilities');
		}
		$this->requireDurableCommit();
	}

	public function requireDurableCommit()
	{
		$row = $this->row("SELECT current_setting('fsync', true) AS fsync, current_setting('synchronous_commit', true) AS sync");
		if ($row['fsync'] !== 'on' || !in_array($row['sync'], array('local', 'on', 'remote_write', 'remote_apply'), true)) {
			throw new RuntimeException('MSMPostgreSQLDurability');
		}
	}

	/** Pin the actual unqualified Core resolution to a qualified regular table and its OID. */
	public function relation($suffix)
	{
		$this->requireIdentity();
		$name = $this->db->prefix().$suffix;
		$row = $this->row(<<<'SQL'
SELECT c.oid::text AS oid, quote_ident(n.nspname)||'.'||quote_ident(c.relname) AS qualified,
	c.relkind='r' AND c.relpersistence='p' AND NOT c.relispartition AND NOT c.relrowsecurity
		AND NOT EXISTS(SELECT FROM pg_catalog.pg_inherits i WHERE i.inhrelid=c.oid OR i.inhparent=c.oid)
		AS suitable,
	pg_catalog.to_regclass(pg_catalog.quote_ident($2))=c.oid AS resolved,
	has_table_privilege(c.oid,'SELECT') AS read, has_table_privilege(c.oid,'UPDATE') AS update,
	has_table_privilege(c.oid,'INSERT') AS insert
FROM (VALUES (1)) AS lookup(dummy)
LEFT JOIN pg_catalog.pg_namespace n ON n.nspname=$1
LEFT JOIN pg_catalog.pg_class c ON c.relnamespace=n.oid AND c.relname=$2
SQL
		, array($this->identity['schema'], $name));
		if (isset($this->relations[$suffix])
			&& ($this->relations[$suffix] !== $row['oid'] || $row['resolved'] !== 't' || $row['suitable'] !== 't')) {
			$this->invalidate();
		}
		if ($row['resolved'] !== 't' || $row['suitable'] !== 't' || $row['read'] !== 't' || $row['update'] !== 't'
			|| (!in_array($suffix, array('adherent', 'adherent_type', 'product'), true) && $row['insert'] !== 't')) {
			throw new RuntimeException('MSMPostgreSQLCapabilities');
		}
		$this->relations[$suffix] = $row['oid'];
		return $row['qualified'];
	}

	public static function rollbackAcknowledged($result)
	{
		return ($result instanceof PgSql\Result || (is_resource($result) && get_resource_type($result) === 'pgsql result'))
			&& pg_result_status($result, PGSQL_STATUS_LONG) === PGSQL_COMMAND_OK
			&& pg_result_status($result, PGSQL_STATUS_STRING) === 'ROLLBACK';
	}
}
