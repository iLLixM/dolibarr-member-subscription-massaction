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
$nativeOnly = in_array('--native-handles-only', $argv, true);
if (is_file(DOL_DOCUMENT_ROOT.'/version.inc.php')) {
	require DOL_DOCUMENT_ROOT.'/version.inc.php';
} else {
	$versionSource = file_get_contents(DOL_DOCUMENT_ROOT.'/filefunc.inc.php');
	pgCheck(preg_match("/define\('DOL_VERSION', '([^']+)'\)/", $versionSource, $versionMatch) === 1, 'pinned Core version');
	define('DOL_VERSION', $versionMatch[1]);
}
if ($nativeOnly) { pgCheck(PHP_MAJOR_VERSION === 7 && PHP_MINOR_VERSION === 4 && DOL_VERSION === '22.0.5', 'expected PHP 7.4 and Core 22.0.5'); }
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
function connectFixture($port, $major, $host = '127.0.0.1')
{
	$db = new DoliDBPgsql('pgsql', $host, 'msm_ci_app', 'local-ci-application', 'msm_ci', (int) $port);
	pgCheck($db->connected && $db->type === 'pgsql' && in_array(DOL_VERSION,array('24.0.3','22.0.5'),true), 'Native fixture runtime');
	$result = $db->query("SELECT name,current_setting('server_version_num') AS version,
		NOT has_schema_privilege(current_schema(),'CREATE') AS restricted FROM fixture_identity");
	$row = $result ? $db->fetch_object($result) : null;
	pgCheck($row && $row->name === 'ap02002-disposable' && (int) $row->version >= (int) $major*10000
		&& (int) $row->version < ((int) $major+1)*10000 && $row->restricted === 't', 'Non-owner disposable fixture binding');
	if (PHP_MAJOR_VERSION === 7) { pgCheck(is_resource($db->db) && get_resource_type($db->db) === 'pgsql link', 'native resource handle'); }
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
	$ack = $context->driver()->rollback();
	if (PHP_MAJOR_VERSION === 7) { pgCheck(is_resource($ack) && get_resource_type($ack) === 'pgsql result', 'native rollback result resource'); }
	pgCheck($guard->completed('ROLLBACK',$ack)['state'] === MsmDatabaseState::IDLE,'Native ROLLBACK and XID outcome');
}
function persisted($db, $id)
{
	$r = $db->query('SELECT count(*) AS n FROM llx_subscription WHERE rowid='.(int) $id);
	return (int) $db->fetch_object($r)->n;
}

function pgContextContradictions($db,$peer)
{
	foreach (array('handle', 'backend', 'search_path', 'relation') as $change) {
		$context = new MsmDatabaseContext($db);
		$native = $context->postgresql();
		$guard = new MsmPostgreSQLGuardedTransaction($context);
		if ($change === 'handle') {
			$before = $db->db;
			$db->db = $peer->db;
			pgReject(function () use ($native) { $native->requireIdentity(); }, 'native handle is different');
			$db->db = $before;
		} elseif ($change === 'search_path') {
			pgCheck((bool) $db->query("SET search_path = msm_ci_scope, public"), 'fixture search_path change');
			pgReject(function () use ($native) { $native->requireIdentity(); }, 'search_path is different');
			pgCheck((bool) $db->query("SET search_path = msm_ci_scope"), 'fixture search_path restored');
		} else {
			// Supply a contradictory prior sample without resetting a live connection or altering schema ownership.
			$field = new ReflectionProperty(MsmPostgreSQLContext::class, $change === 'backend' ? 'pid' : 'relations');
			$field->setAccessible(true);
			$before = $field->getValue($native);
			$field->setValue($native, $change === 'backend' ? pg_get_pid($peer->db) : array('subscription'=>'0'));
			pgReject(function () use ($native,$change) {
				if ($change === 'backend') { $native->requireIdentity(); }
				else { $native->relation('subscription'); }
			}, 'prior '.$change.' sample contradicts current connection');
			$field->setValue($native,$before);
		}
		pgReject(function () use ($guard) { $guard->beforeBegin(); }, 'original guard refuses after restored '.$change);
		pgReject(function () use ($context) { (new MsmPostgreSQLGuardedTransaction($context))->beforeBegin(); }, 'new guard on invalidated '.$change);
		pgReject(function () use ($context) { $context->requireEffectContext(); }, 'effect refuses restored '.$change);
		pgCheck($db->transaction_opened === 0, 'no transaction started after '.$change);
	}
}

$db = connectFixture($port, $major);
// Older Core/PHP may share a connection when both connection strings are identical.
$peer = connectFixture($port, $major, 'localhost');
pgCheck($db->db !== $peer->db && pg_get_pid($db->db) !== pg_get_pid($peer->db), 'independent fixture backends');
$context = new MsmDatabaseContext($db);
if (in_array('--f107-context', $argv, true)) {
	pgContextContradictions($db,$peer);
	print "F107-01 restored observations remain refused.\n";
	exit(0);
}
if (in_array('--f107-advisory', $argv, true)) {
	$advice = msmAssessTransactionProfiles($context,1);
	pgCheck($advice['hint'] === 'MSMProfileCheckPostgreSQLCommonMet', 'F107-04 advisory returned '.$advice['hint']);
	print "F107-04 native PostgreSQL advisory keys observed.\n";
	exit(0);
}
if (in_array('--expect-unverified-durability', $argv, true)) {
	$advice = msmAssessTransactionProfiles($context,1);
	pgCheck($advice['common'] === 'Unverified' && $advice['hint'] === 'MSMProfileCheckPostgreSQLUnverified',
		'missing PostgreSQL setting evidence diagnosis');
	pgReject(function () use ($context) { (new MsmPostgreSQLGuardedTransaction($context))->beforeBegin(); }, 'unavailable durability admission');
	pgCheck($db->transaction_opened === 0, 'unverified durability blocked before BEGIN');
	print "PASS: unavailable PostgreSQL durability evidence refuses admission.\n";
	exit(0);
}
if (in_array('--expect-fsync-off', $argv, true)) {
	$advice = msmAssessTransactionProfiles($context,1);
	pgCheck($advice['common'] === 'Unsuitable' && $advice['hint'] === 'MSMPostgreSQLDurability', 'fsync disabled diagnosis');
	pgReject(function () use ($context) { (new MsmPostgreSQLGuardedTransaction($context))->beforeBegin(); }, 'fsync disabled admission');
	pgCheck($db->transaction_opened === 0, 'fsync refused before BEGIN');
	print "PASS: fsync off rejects native admission before BEGIN.\n";
	exit(0);
}

$observer = new MsmDatabaseState($db, $context);
$libpqVersion = pg_version($db->db)['client'];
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
	$advice = msmAssessTransactionProfiles($context,1);
	pgCheck($advice['common'] === 'Unsuitable' && $advice['hint'] === 'MSMProfileCheckPostgreSQLRelations', 'missing relation right diagnosis');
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

// Exercise the real configuration function and verify the committed rows from the other backend.
$snapshotSql = "SELECT name,entity,value,note FROM llx_const WHERE name IN ('".MSM_BATCH_LIMIT_SETTING
	."','".MsmTransactionProfile::SETTING."') ORDER BY name,entity";
$snapshot = pg_fetch_all(pg_query($peer->db, $snapshotSql));
pgCheck(count($snapshot) === 2, 'PostgreSQL batch and profile fixtures present');
$conf->entity = 2;
pgCheck(!msmReplaceCoreMassAction(), 'PostgreSQL replacement defaults off');
foreach (array('1','0') as $value) {
	$input = array('token'=>$_SESSION['token'], 'action'=>'save_replace_core');
	if ($value === '1') { $input['replace_core_massaction'] = '1'; }
	msmConfigureCoreMassAction($input, $_SESSION, $actor, 'POST', $context);
	$rows = pg_fetch_all(pg_query($peer->db, "SELECT entity,value,note FROM llx_const WHERE name = '".MSM_REPLACE_CORE_MASSACTION_SETTING."'"));
	pgCheck($rows === array(array('entity'=>'2','value'=>$value,'note'=>'Replace standard subscription mass action'))
		&& msmReplaceCoreMassAction() === ($value === '1'), 'PostgreSQL exact replacement entity and effective value '.$value);
	pgCheck(pg_fetch_all(pg_query($peer->db, $snapshotSql)) === $snapshot
		&& $db->transaction_opened === 0 && pg_transaction_status($db->db) === PGSQL_TRANSACTION_IDLE,
		'PostgreSQL preserved batch/profile rows and idle connection');
}
$conf->entity = 1;
echo "Issue117 PostgreSQL replacement ON/OFF, exact entity readback and preserved batch/profile settings PASS.\n";

if (in_array('--f107-finance', $argv, true)) {
	require __DIR__.'/postgresql-business.php';
	pgBusinessFixtures($context,$peer);
	exit(0);
}

foreach (array('local','on','remote_write','remote_apply') as $mode) {
	pgCheck((bool) $db->query("SET synchronous_commit = '".$mode."'"), 'fixture durability '.$mode);
	$context->postgresql()->requireCapabilities();
}
pgCheck((bool) $db->query("SET synchronous_commit = 'off'"), 'fixture durability disabled');
pgReject(function () use ($context) { (new MsmPostgreSQLGuardedTransaction($context))->beforeBegin(); }, 'durability prerequisite at admission');
$advice = msmAssessTransactionProfiles($context,1);
pgCheck($advice['common'] === 'Unsuitable' && $advice['hint'] === 'MSMPostgreSQLDurability', 'durability diagnosis');
pgCheck((bool) $db->query("SET synchronous_commit = 'on'"), 'fixture durability restored');
$advice = msmAssessTransactionProfiles($context,1);
pgCheck($advice['common'] === 'Met' && $advice['hint'] === 'MSMProfileCheckPostgreSQLCommonMet', 'native PostgreSQL advisory keys');
$guard = beginFixture($context);
pgCheck((bool) $db->query("SET LOCAL synchronous_commit = 'off'"), 'owned scratch pre-COMMIT change');
pgReject(function () use ($guard) { $guard->beforeCompletion(); }, 'durability prerequisite before COMMIT');
rollbackFixture($context,$guard);


$db->begin();
pgReject(function () use ($context) { (new MsmPostgreSQLGuardedTransaction($context))->beforeBegin(); }, 'foreign transaction');
$db->rollback(); // Fixture owns the foreign transaction.
$context = new MsmDatabaseContext($db);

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
pgContextContradictions($db,$peer);
$context = new MsmDatabaseContext($db);

$guard = beginFixture($context);
pgCheck((bool) $db->query('SET LOCAL search_path = msm_ci_scope, public'), 'scratch active search path contradiction');
pgReject(function () use ($guard) { $guard->active(); }, 'active ownership observes search path change');
pgCheck((bool) $db->query('SET LOCAL search_path = msm_ci_scope'), 'scratch restores search path within the same transaction');
pgReject(function () use ($guard) { $guard->active(); }, 'restoration does not revive active ownership');
pgReject(function () use ($guard) { $guard->rollbackContext(); }, 'restoration does not authorize module rollback');
pgReject(function () use ($guard) { $guard->beforeCompletion(); }, 'restoration does not authorize COMMIT');
pgCheck($db->transaction_opened === 1 && pg_transaction_status($db->db) === PGSQL_TRANSACTION_INTRANS, 'scratch state still owned by fixture');
$db->rollback(); // The disposable fixture performed the search-path change and owns cleanup.
$context = new MsmDatabaseContext($db);

$guard = beginFixture($context);
$guard->lockSubscription();
$db->query('INSERT INTO llx_subscription VALUES (13)');
$guard->beforeCompletion();
pgCheck($db->query('SELECT 1 / 0') === false, 'controlled statement error inside scratch transaction');
$ack = $db->commit();
pgCheck($ack === 1 && persisted($peer,13) === 0, 'reproduced false-positive Core acknowledgement');
pgReject(function () use ($guard,$ack) { $guard->completed('COMMIT',$ack); }, 'aborted full XID cannot authorize success');
pgReject(function () use ($guard) { $guard->rollbackContext(); }, 'no rollback after ended transaction');

$context = new MsmDatabaseContext($db);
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
pgReject(function () use ($guard) { $guard->beforeCompletion(); }, 'no COMMIT admission after XID contradiction');
pgReject(function () use ($context) { (new MsmPostgreSQLGuardedTransaction($context))->beforeBegin(); }, 'no new guard after XID contradiction');
pgReject(function () use ($context) { $context->requireEffectContext(); }, 'no effect after XID contradiction');
$db->close();
$db = connectFixture($port,$major);
$context = new MsmDatabaseContext($db);
if (!$nativeOnly) {
	require __DIR__.'/postgresql-business.php';
	pgBusinessFixtures($context,$peer);
}
$db->close();
$peer->close();
print "PASS: native PostgreSQL ".$major." / Core ".DOL_VERSION." / PHP ".PHP_VERSION
	." / libpq ".$libpqVersion." / server ".(int) $peerFixtureVersion." context, setup, locks, XID completion and rollback (disposable scratch only).\n";

ob_end_flush();
