<?php
ob_start();
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Actual stock driver, isolated PostgreSQL fixtures, no Core business API writes. */
$root = getenv('DOLIBARR_TEST_ROOT');
$port = getenv('MSM_PG_PORT');
$major = getenv('MSM_PG_MAJOR');
if (!$root || !ctype_digit($port ?: '') || !in_array($major, array('15', '17'), true)) { throw new RuntimeException('Disposable test configuration is required'); }
define('DOL_DOCUMENT_ROOT', $root.'/htdocs');
define('MAIN_DB_PREFIX', 'llx_');
define('DOL_URL_ROOT', '');
require DOL_DOCUMENT_ROOT.'/version.inc.php';
require DOL_DOCUMENT_ROOT.'/core/lib/functions.lib.php';
require DOL_DOCUMENT_ROOT.'/core/db/pgsql.class.php';
require_once __DIR__.'/../../class/postgresqlguardedtransaction.class.php';
require_once __DIR__.'/../../lib/profile.lib.php';
require_once __DIR__.'/../../lib/membersubscriptionmassaction.lib.php';

$conf = (object) array('global'=>(object) array('MAIN_MODULE_MEMBERSUBSCRIPTIONMASSACTION'=>1), 'modules'=>array('membersubscriptionmassaction'=>1), 'entity'=>1, 'tzuserinputkey'=>'gmt');
$dolibarr_main_db_name = 'msm_ci';

function pgCheck($ok, $label)
{
	if (!$ok) { throw new RuntimeException($label); }
}
function pgReject(callable $fn, $label)
{
	try { $fn(); } catch (RuntimeException $error) { return; }
	throw new RuntimeException('Expected refusal: '.$label);
}
function connectFixture($port, $major)
{
	$db = new DoliDBPgsql('pgsql', '127.0.0.1', 'msm_ci_app', 'local-ci-application', 'msm_ci', (int) $port);
	pgCheck($db->connected && $db->type === 'pgsql' && DOL_VERSION === '24.0.3', 'Native fixture runtime');
	$result = $db->query("SELECT name,current_setting('server_version_num') AS version,
		NOT has_schema_privilege(current_schema(),'CREATE') AS restricted FROM fixture_identity");
	$row = $result ? $db->fetch_object($result) : null;
	pgCheck($row && $row->name === 'ap02002-disposable' && (int) $row->version >= (int) $major*10000
		&& (int) $row->version < ((int) $major+1)*10000 && $row->restricted === 't', 'Non-owner disposable fixture binding');
	return $db;
}
function beginFixture(MsmDatabaseContext $context)
{
	$guard = new MsmPostgreSQLGuardedTransaction($context);
	pgCheck($guard->beforeBegin()['state'] === MsmDatabaseState::IDLE, 'Guard admission');
	pgCheck($context->driver()->begin() === 1 && $guard->afterBegin()['owned'], 'Core BEGIN and full XID ownership');
	return $guard;
}
function rollbackFixture(MsmDatabaseContext $context, MsmPostgreSQLGuardedTransaction $guard)
{
	pgCheck($guard->rollbackContext()['owned'], 'Qualified rollback ownership');
	pgCheck($guard->completed('ROLLBACK', $context->driver()->rollback())['state'] === MsmDatabaseState::IDLE,
		'Native ROLLBACK and XID outcome');
}
function persisted($db, $id)
{
	$r = $db->query('SELECT count(*) AS n FROM llx_subscription WHERE rowid='.(int) $id);
	return (int) $db->fetch_object($r)->n;
}

$db = connectFixture($port, $major);
$peer = connectFixture($port, $major);
$context = new MsmDatabaseContext($db);
$observer = new MsmDatabaseState($db, $context);
$peerFixtureVersion = $context->postgresql()->row("SELECT current_setting('server_version_num') AS version")['version'];
pgCheck($observer->family() === 'postgresql' && explode('.', $observer->observedVersion())[0] === $major, 'Database version and family');
if (array_slice($argv,1) === array('--expect-missing-xid-rights')) {
	pgReject(function () use ($context) { (new MsmPostgreSQLGuardedTransaction($context))->beforeBegin(); }, 'missing XID EXECUTE');
	pgCheck($db->transaction_opened === 0 && pg_transaction_status($db->db) === PGSQL_TRANSACTION_IDLE, 'Refusal before BEGIN');
	print "PASS: missing XID procedure privilege refuses admission before BEGIN.\n";
	exit(0);
}
if (array_slice($argv,1) === array('--expect-missing-table-rights')) {
	$context->postgresql()->requireCapabilities();
	pgReject(function () use ($observer) { $observer->requireTransactionalTables(array('adherent_type')); }, 'missing row-lock UPDATE right');
	pgCheck($db->transaction_opened === 0 && pg_transaction_status($db->db) === PGSQL_TRANSACTION_IDLE, 'Refusal before BEGIN');
	print "PASS: insufficient effective relation access refuses admission before BEGIN.\n";
	exit(0);
}
$observer->requireTransactionalTables(array('adherent','adherent_type','subscription','const'));
pgReject(function () use ($observer) { $observer->requireTransactionalTables(array('unlogged')); }, 'unlogged table');

$profiles = new MsmTransactionProfile($db, $observer, 1);
pgCheck($profiles->current()['reason'] === 'MSMProfileSelectionRequired', 'Explicit profile required');
$actor = (object) array('id'=>1, 'admin'=>true);
$_SESSION = array('token'=>'test-postgresql-csrf');
$settings = array('token'=>'test-postgresql-csrf', 'action'=>'save', 'profile'=>'PostgreSQLGuarded', 'revision'=>$profiles->current()['revision']);
pgReject(function () use ($profiles, $settings, $actor) { $profiles->configure($settings, array(), $actor, 'POST'); }, 'CSRF');
$profiles->configure($settings, $_SESSION, $actor, 'POST');
pgReject(function () use ($profiles, $settings, $actor) { $profiles->configure($settings, $_SESSION, $actor, 'POST'); }, 'stale CAS');
$settings['revision'] = $profiles->current()['revision'];
$binding = $profiles->binding($profiles->current(), $actor, 9);
$profiles->configure($settings, $_SESSION, $actor, 'POST');
pgReject(function () use ($profiles, $binding, $actor) { $profiles->admit($binding, $actor, array()); }, 'stale confirmation profile');
pgCheck($profiles->current()['features'] === array('booking'=>true,'invoice'=>true,'autocreate'=>true,'sendmail'=>true), 'PostgreSQL feature admission');
foreach (array('18', '23') as $limit) {
	msmConfigureBatchLimit(array('token'=>'test-postgresql-csrf','action'=>'save_batch','batch_limit'=>$limit),
		$_SESSION, $actor, 'POST', $context);
	pgCheck($conf->global->{MSM_BATCH_LIMIT_SETTING} === $limit, 'Native batch upsert and readback');
}

$db->begin();
pgReject(function () use ($context) { (new MsmPostgreSQLGuardedTransaction($context))->beforeBegin(); }, 'foreign transaction');
$db->rollback(); // Fixture owns the foreign transaction.

$guard = beginFixture($context);
$guard->lockSubscription();
pgCheck((bool) $db->query('INSERT INTO llx_subscription VALUES (10)'), 'scratch commit row');
pgCheck(persisted($peer,10) === 0, 'uncommitted row invisible');
$guard->beforeCompletion();
pgCheck($guard->completed('COMMIT',$db->commit())['state'] === MsmDatabaseState::IDLE
	&& persisted($peer,10) === 1, 'Core plus XID confirmed commit');

$guard = beginFixture($context);
$guard->lockSubscription();
pgCheck((bool) $db->query('INSERT INTO llx_subscription VALUES (11)'), 'scratch rollback row');
rollbackFixture($context,$guard);
pgCheck(persisted($peer,11) === 0, 'independent rollback readback');

$peer->begin();
pgCheck((bool) $peer->query('INSERT INTO llx_subscription VALUES (12)'), 'competing writer');
$guard = beginFixture($context);
$db->query("SET LOCAL lock_timeout = '150ms'");
pgReject(function () use ($guard) { $guard->lockSubscription(); }, 'bounded fence conflict');
pgCheck($guard->rollbackContext()['state'] === MsmDatabaseState::FAILED, 'Guard-owned failed fence is the qualified INERROR boundary');
rollbackFixture($context,$guard);
$peer->rollback();
pgCheck(persisted($peer,12) === 0, 'independent conflict reconciliation');
$guard = beginFixture($context);
pgCheck((bool) $peer->query('INSERT INTO llx_subscription VALUES (14)'), 'scratch writer commits after guard BEGIN');
$guard->lockSubscription();
pgCheck(persisted($db,14) === 1, 'READ COMMITTED sees the external winner after the fence');
rollbackFixture($context,$guard);
$originalHandle = $db->db;
$db->db = $peer->db;
pgReject(function () use ($context) { $context->postgresql()->requireIdentity(); }, 'replacement native handle/backend');
$db->db = $originalHandle; // Explicit fixture-only restoration, no transaction was open.


$guard = beginFixture($context);
$guard->lockSubscription();
$db->query('INSERT INTO llx_subscription VALUES (13)');
$guard->beforeCompletion();
pgCheck($db->query('SELECT 1 / 0') === false, 'controlled statement error inside scratch transaction');
$ack = $db->commit();
pgCheck($ack === 1 && persisted($peer,13) === 0, 'reproduced false-positive Core acknowledgement');
pgReject(function () use ($guard,$ack) { $guard->completed('COMMIT',$ack); }, 'aborted full XID cannot authorize success');
pgReject(function () use ($guard) { $guard->rollbackContext(); }, 'no rollback after ended transaction');

$guard = beginFixture($context);
$guard->lockSubscription();
$db->query('INSERT INTO llx_deferred VALUES (1,900)');
$guard->beforeCompletion();
$ack = $db->commit();
pgCheck($ack === 0 && $db->transaction_opened === 1 && pg_transaction_status($db->db) === PGSQL_TRANSACTION_IDLE,
	'deferred constraint leaves stale Core depth');
pgReject(function () use ($guard,$ack) { $guard->completed('COMMIT',$ack); }, 'missing Core acknowledgement');
pgReject(function () use ($guard) { $guard->rollbackContext(); }, 'stale depth cannot authorize rollback');
$db->close(); // No further transaction command on this ended scratch connection.

$db = connectFixture($port, $major);
$context = new MsmDatabaseContext($db);
$guard = beginFixture($context);
$guard->lockSubscription();
pgCheck((bool) $db->query('ROLLBACK') && (bool) $db->query('BEGIN'), 'scratch-only transaction replacement');
pgReject(function () use ($guard) { $guard->active(); }, 'no assigned XID after same-backend transaction replacement');
pgReject(function () use ($guard) { $guard->rollbackContext(); }, 'replacement not owned by the guard');
$db->rollback(); // Explicitly owned by this disposable negative fixture.
$db->close();
$db = connectFixture($port,$major);
$context = new MsmDatabaseContext($db);
require __DIR__.'/postgresql-business.php';
pgBusinessFixtures($context,$peer);
$db->close();
$peer->close();
print "PASS: native PostgreSQL ".$major." / Core ".DOL_VERSION." / PHP ".PHP_VERSION
	." / server ".(int) $peerFixtureVersion." context, setup, locks, XID completion and rollback (disposable scratch only).\n";

ob_end_flush();
