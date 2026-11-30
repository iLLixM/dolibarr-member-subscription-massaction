<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (PHP_SAPI !== 'cli' || !getenv('MSM_WIRE_SOCKET')) { exit(77); }
define('DOL_DOCUMENT_ROOT', getenv('DOLIBARR_TEST_ROOT').'/htdocs');
define('MAIN_DB_PREFIX', 'llx_');
require_once DOL_DOCUMENT_ROOT.'/core/db/mysqli.class.php';
require_once DOL_DOCUMENT_ROOT.'/debugbar/class/TraceableDB.php';
spl_autoload_register(static function ($class) {
	if (strpos($class, 'DebugBar\\') !== 0) { return; }
	require_once DOL_DOCUMENT_ROOT.'/includes/maximebf/debugbar/src/'.str_replace('\\', '/', $class).'.php';
});
require_once DOL_DOCUMENT_ROOT.'/debugbar/class/DataCollector/DolQueryCollector.php';
require_once __DIR__.'/../../class/coreguardedtransaction.class.php';
require_once __DIR__.'/../../lib/booking.lib.php';
require_once __DIR__.'/../../lib/membersubscriptionmassaction.lib.php';

function dol_syslog(...$unused) {}
function dol_include_once($file)
{
	$prefix = '/membersubscriptionmassaction/';
	require_once strpos($file, $prefix) === 0
		? dirname(__DIR__, 2).'/'.substr($file, strlen($prefix))
		: DOL_DOCUMENT_ROOT.$file;
	return 1;
}
function getDolGlobalInt(...$unused) { return LOG_DEBUG; }
mysqli_report(MYSQLI_REPORT_OFF);
$checks = 0;
function check($ok, $name)
{
	global $checks;
	if (!$ok) { throw new RuntimeException('FAIL '.$name); }
	$checks++;
}
function refusal(callable $action, $key)
{
	try { $action(); } catch (RuntimeException $e) { check($e->getMessage() === $key, $key); return; }
	check(false, $key);
}
function nativeFixture($reconnect = null)
{
	$native = $reconnect ?? mysqli_init();
	check($native->real_connect('localhost', 'fixture', '', '', 0, getenv('MSM_WIRE_SOCKET')), 'private peer connection');
	return $native;
}
function driverFixture($native = null)
{
	// Actual Core driver methods with scripted server responses. No Core bootstrap.
	$driver = (new ReflectionClass('DoliDBMysqli'))->newInstanceWithoutConstructor();
	$driver->db = $native ?? nativeFixture();
	$driver->connected = $driver->database_selected = true;
	$driver->database_name = 'fixture';
	$driver->transaction_opened = 0;
	return $driver;
}
function wrappedFixture()
{
	$driver = driverFixture();
	$GLOBALS['db'] = $driver;
	$collector = new DolQueryCollector();
	return array($driver, $GLOBALS['db'], new MsmDatabaseContext($GLOBALS['db']), $collector);
}
function wireQueries($thread)
{
	return array_map(static function ($line) { return explode(' ', $line, 2)[1]; },
		preg_grep('/^'.$thread.' /D', file(getenv('MSM_WIRE_LOG'), FILE_IGNORE_NEW_LINES) ?: array()));
}

if (($argv[1] ?? '') === '--hook') {
	require __DIR__.'/../fixtures/traceable-member-list.php';
	exit(2); // Only the production hook may redirect by exiting.
}

if (!function_exists('isModEnabled')) {
	function isModEnabled($name) { return $name === 'membersubscriptionmassaction' && ($GLOBALS['batchModuleEnabled'] ?? true); }
}

if (($argv[1] ?? '') === '--batch-setup') {
	function accessforbidden() { throw new RuntimeException('Unexpected setup access denial'); }
	function llxHeader(...$unused) {}
	function llxFooter() {}
	function load_fiche_titre($title) { return '<h1>'.dol_escape_htmltag($title).'</h1>'; }
	function dol_escape_htmltag($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
	function newToken() { return 'test-csrf'; }
	$case = $argv[2];
	$locale = $case === 'capped' ? 'de_DE' : 'en_US';
	$langs = new class($locale) {
		private $strings = array();
		public function __construct($locale)
		{
			foreach (file(dirname(__DIR__, 2).'/langs/'.$locale.'/membersubscriptionmassaction.lang', FILE_IGNORE_NEW_LINES) as $line) {
				if (strpos($line, '=') !== false) { list($key, $value) = explode('=', $line, 2); $this->strings[$key] = $value; }
			}
		}
		public function load($domain) {}
		public function trans($key, ...$args) { return $this->transnoentities($key, ...$args); }
		public function transnoentities($key, ...$args) { return vsprintf($this->strings[$key] ?? $key, $args); }
	};
	$db = driverFixture();
	$thread = $db->db->thread_id;
	$conf = (object) array('entity' => 1, 'global' => new stdClass());
	$user = (object) array('admin' => 1, 'id' => 1);
	$_SESSION = array('token' => 'test-csrf');
	$_POST = array();
	$_SERVER['CONTEXT_DOCUMENT_ROOT'] = dirname(getenv('MSM_WIRE_SOCKET'));
	$_SERVER['REQUEST_METHOD'] = 'GET';
	if ($case === 'capped' || $case === 'invalid') {
		$conf->global->{MSM_BATCH_LIMIT_SETTING} = $case === 'capped' ? '2200' : '<invalid-raw>';
		$conf->global->MAIN_LIMIT_FOR_MASS_ACTIONS = $case === 'capped' ? '25' : 'bad';
	}
	if (in_array($case, array('batch-save', 'batch-unconfirmed', 'profile-save', 'profile-extra'), true)) {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST = array('token' => newToken(), 'action' => 'save_batch', 'batch_limit' => '0001');
		if ($case === 'batch-unconfirmed') { $db->query('TEST BATCH VALUE'); }
		if (strpos($case, 'profile-') === 0) {
			$_POST = array('token' => newToken(), 'action' => 'save', 'profile' => 'CoreGuarded', 'revision' => hash('sha256', 'missing'));
			if ($case === 'profile-extra') { $_POST['batch_limit'] = '1'; }
		}
	}
	ob_start();
	require __DIR__.'/../../admin/setup.php';
	$html = ob_get_clean();
	echo json_encode(array('html' => $html, 'profile_error' => $error, 'profile_notice' => $current['reason'] ?? '',
		'batch_message' => $batchMessage, 'inserts' => array_values(preg_grep('/^INSERT INTO /', wireQueries($thread)))));
	exit;
}

$conf = (object) array('entity' => 1, 'global' => (object) array('MAIN_LIMIT_FOR_MASS_ACTIONS' => '25'));
$admin = (object) array('id' => 1, 'admin' => 1);
$session = array('token' => 'test-csrf');
$input = array('token' => $session['token'], 'action' => 'save_batch', 'batch_limit' => '77');
list($driver, $wrapper, $context) = wrappedFixture();
$thread = $driver->db->thread_id;
$profiles = new MsmTransactionProfile($driver, new MsmDatabaseState($driver, $context), 1);
$profile = $profiles->current();
$profiles->configure(array('token' => $session['token'], 'action' => 'save', 'profile' => 'CoreGuarded', 'revision' => $profile['revision']), $session, $admin, 'POST');
$profile = $profiles->current();
$conf->entity = 2;
$previousRequest = clone $conf->global;
foreach (array('0001' => '1', '01000' => '1000', '001000' => '1000', '' => '100') as $raw => $canonical) {
	$save = array_replace($input, array('batch_limit' => $raw));
	msmConfigureBatchLimit($save, $session, $admin, 'POST', $context);
	check($conf->global->{MSM_BATCH_LIMIT_SETTING} === $canonical && $conf->global->MAIN_LIMIT_FOR_MASS_ACTIONS === '25',
		'Issue67 insert/update/same-value/reset on active entity');
}
check($profiles->current() === $profile && !isset($previousRequest->{MSM_BATCH_LIMIT_SETTING}), 'Issue67 profile revision and separate request preserved');
$sql = wireQueries($thread);
$batchWrites = preg_grep('/^INSERT INTO llx_const.*MAX_MEMBERS_PER_BATCH.* 2\) ON DUPLICATE KEY UPDATE /', $sql);
check(count($batchWrites) === 4 && count(preg_grep('/^(INSERT|UPDATE|DELETE|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|SET) /', $sql)) === 5,
	'Issue67 only fixed target entity row written alongside separate profile SAVE');
$entity0 = msmBatchSettingRow($driver, "SELECT entity, value AS value, DATABASE() AS msm_schema FROM llx_const WHERE name = '".MSM_BATCH_LIMIT_SETTING."' AND entity = 0");
check($entity0->value === '47' && !$wrapper->queries, 'Issue67 inherited value unchanged and writes use original driver');

$db = driverFixture();
$db->query('TEST MARIA');
msmConfigureBatchLimit($input, $session, $admin, 'POST', new MsmDatabaseContext($db));
check($conf->global->{MSM_BATCH_LIMIT_SETTING} === '77', 'Issue67 idle direct MariaDB can independently save');

foreach (array('missing', 'array', 'entity', 'constant', 'wrong-action', 'csrf', 'admin', 'actor', 'external', 'disabled', 'GET',
	'bad-entity', 'depth', 'ENGINE', 'AUTOCOMMIT', 'schema', 'prefix', 'foreign', 'context', 'WRITE', 'ENTITY', 'VALUE', 'NONCANONICAL', 'READBACK') as $case) {
	list($driver, $wrapper, $context) = wrappedFixture();
	$thread = $driver->db->thread_id;
	$conf->entity = $case === 'bad-entity' ? 0 : 1;
	$conf->global->{MSM_BATCH_LIMIT_SETTING} = '47';
	$save = $input;
	$actor = clone $admin;
	if ($case === 'missing') { unset($save['batch_limit']); }
	if ($case === 'array') { $save['batch_limit'] = array('1'); }
	if ($case === 'entity') { $save['entity'] = '0'; }
	if ($case === 'constant') { $save['name'] = 'MAIN_LIMIT_FOR_MASS_ACTIONS'; }
	if ($case === 'wrong-action') { $save['action'] = 'save'; }
	if ($case === 'csrf') { $save['token'] = 'invalid'; }
	if ($case === 'admin') { $actor->admin = 0; }
	if ($case === 'actor') { $actor->id = -1; }
	if ($case === 'external') { $actor->socid = 2; }
	$batchModuleEnabled = $case !== 'disabled';
	if ($case === 'depth') { $driver->transaction_opened = 1; }
	if ($case === 'schema') { $driver->query('TEST SCHEMA MISMATCH'); }
	if ($case === 'prefix') {
		$db = $driver;
		$driver->prefix_db = 'other_';
		$context = new MsmDatabaseContext($driver);
	}
	if ($case === 'foreign') { $driver->query('TEST MARIA'); $driver->query('TEST FOREIGN'); }
	if ($case === 'context') { $GLOBALS['db'] = new TraceableDB($driver); }
	if (in_array($case, array('ENGINE', 'AUTOCOMMIT', 'WRITE', 'ENTITY', 'VALUE', 'NONCANONICAL', 'READBACK'), true)) {
		$driver->query('TEST BATCH '.$case);
	}
	$error = '';
	try { msmConfigureBatchLimit($save, $session, $actor, $case === 'GET' ? 'GET' : 'POST', $context); }
	catch (RuntimeException | InvalidArgumentException $e) { $error = $e->getMessage(); }
	$attempted = in_array($case, array('WRITE', 'ENTITY', 'VALUE', 'NONCANONICAL', 'READBACK'), true);
	$writes = preg_grep('/^INSERT INTO /', wireQueries($thread));
	check($error !== '' && ($error === 'MSMBatchSetupUnconfirmed') === $attempted && count($writes) === (int) $attempted
		&& $conf->global->{MSM_BATCH_LIMIT_SETTING} === '47', 'Issue67 truthful refusal and unchanged cache '.$case);
	if ($attempted) {
		$driver->query('TEST BATCH CLEAR');
		$row = msmBatchSettingRow($driver, "SELECT entity, value AS value, DATABASE() AS msm_schema FROM llx_const WHERE name = '".MSM_BATCH_LIMIT_SETTING."' AND entity = 1");
		check(($row->value ?? null) === ($case === 'WRITE' ? null : '77'), 'Issue67 a failed readback can follow a persisted write '.$case);
	}
}

foreach (array('default', 'capped', 'invalid', 'batch-save', 'batch-unconfirmed', 'profile-save', 'profile-extra') as $case) {
	$cmd = escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' --batch-setup '.escapeshellarg($case);
	$output = array();
	exec($cmd, $output, $status);
	$view = json_decode(implode("\n", $output), true);
	check($status === 0 && is_array($view), 'Issue67 production setup request '.$case);
	$html = $view['html'];
	check(substr_count($html, '<form method="post">') === ($case === 'profile-extra' ? 1 : 2)
		&& strpos($html, 'type="number" name="batch_limit" id="batch_limit" min="1" max="1000" step="1"') !== false
		&& strpos($html, 'name="action" value="save_batch"') !== false, 'Issue67 native independent form '.$case);
	if ($case === 'default') {
		check(!$view['inserts'] && strpos($html, 'Using the default of 100') !== false
			&& strpos($html, 'No Core limit is set. Using 1000.') !== false
			&& strpos($html, 'Effective batch limit</td><td>100') !== false, 'Issue67 EN default display');
	} elseif ($case === 'capped') {
		check(!$view['inserts'] && strpos($html, 'Stapelverarbeitung') !== false
			&& strpos($html, 'Der gespeicherte Wert ist 2200. Das Modul begrenzt ihn auf 1000.') !== false
			&& strpos($html, 'Dieses niedrigere Core-Limit hat Vorrang.') !== false
			&& strpos($html, 'Wirksames Stapellimit</td><td>25') !== false, 'Issue67 DE capped/limited display');
	} elseif ($case === 'invalid') {
		check(!$view['inserts'] && strpos($html, 'The stored setting is invalid.') !== false
			&& strpos($html, 'Effective batch limit</td><td>0') !== false
			&& strpos($html, 'value="100"') !== false && strpos($html, 'invalid-raw') === false, 'Issue67 safe fallback display');
	} elseif ($case === 'profile-extra') {
		check(!$view['inserts'] && $view['profile_error'] === 'MSMInvalidForm' && !$view['batch_message'], 'Issue67 profile field allowlist unchanged');
	} else {
		$isBatch = $case !== 'profile-save';
		$message = $isBatch ? ($case === 'batch-save' ? 'MSMBatchSetupSaved' : 'MSMBatchSetupUnconfirmed') : '';
		check(count($view['inserts']) === 1 && strpos($view['inserts'][0], $isBatch ? MSM_BATCH_LIMIT_SETTING : MsmTransactionProfile::SETTING) !== false
			&& !$view['profile_error'] && $view['batch_message'] === $message, 'Issue67 separate actual SAVE routing '.$case);
		check($isBatch ? $view['profile_notice'] === 'MSMProfileSelectionRequired' : strpos($html, 'value="save"') !== false,
			'Issue67 missing profile never blocks batch SAVE '.$case);
	}
}

foreach (array('direct', 'prebound', 'wrapped', 'same-handle', 'other-connection',
	'nested', 'unsupported', 'replace-wrapper', 'replace-driver') as $topology) {
	$cmd = escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' --hook '.escapeshellarg($topology);
	$output = array();
	exec($cmd, $output, $exit);
	$observed = json_decode(implode("\n", $output), true);
	$positive = in_array($topology, array('direct', 'prebound', 'wrapped'), true);
	check($exit === 0 && is_array($observed), $topology.' production hook process');
	check($observed['code'] === ($positive ? 303 : 200) && $observed['correct_run'] === $positive
		&& $observed['refused'] === !$positive, $topology.' selection/redirect/refusal '.json_encode($observed));
	check($observed['binding_retained'] && !$observed['sql'], $topology.' original Core objects retained and no business/transaction SQL');
	$reads = $positive || in_array($topology, array('replace-wrapper', 'replace-driver'), true);
	check($observed['checked_members'] === ($reads ? array(2, 1) : array()), $topology.' reads only through original driver');
}

list($driver, $wrapper, $context, $collector) = wrappedFixture();
$thread = $driver->db->thread_id;
check($context->driver() === $driver && $GLOBALS['db'] === $wrapper && $wrapper->db === $driver, 'original objects retained');
refusal(static function () use ($wrapper) { (new MsmDatabaseState($wrapper))->family(); }, 'MSMDatabaseUnsupported');
check($wrapper->query('SELECT test_delegate') && count($wrapper->queries) === 1
	&& in_array('SELECT test_delegate', wireQueries($thread), true), 'actual collector wrapper delegates to bound peer');
check((int) $collector->collect()['nb_statements'] === 1, 'collector retains its own captured wrapper');
check($wrapper->begin() === 1 && $wrapper->transaction_opened === null && $driver->transaction_opened === 1, 'wrapper property does not reflect actual depth');
$observer = new MsmDatabaseState($driver, $context);
check($observer->beforeBegin()['state'] === 'UNKNOWN', 'foreign depth refused by observer');
check((new MsmCoreGuardedTransaction($driver, $context))->beforeBegin()['state'] === 'UNKNOWN', 'foreign depth refused by CoreGuarded');
$wrapper->rollback();
check(count($wrapper->queries) === 1, 'delegated transaction controls bypass collector');

$GLOBALS['db'] = $driver;
$direct = new MsmDatabaseContext($driver);
check($direct->driver() === $driver && (new MsmDatabaseState($driver, $direct))->family() === 'mysql', 'direct-handler discovery retained');

foreach (array('nested', 'foreign-class', 'native-proxy', 'subclass', 'malformed', 'non-native', 'prefix', 'core-prefix', 'connected', 'database') as $fault) {
	list($driver, $wrapper) = wrappedFixture();
	$key = 'MSMDebugBarDatabaseUnsupported';
	switch ($fault) {
		case 'nested': $wrapper->db = new TraceableDB($driver); break;
		case 'foreign-class': $GLOBALS['db'] = (object) array('db' => $driver, 'type' => 'mysqli'); $key = 'MSMDatabaseUnsupported'; break;
		case 'native-proxy': $GLOBALS['db'] = (object) array('db' => $driver->db, 'type' => 'mysqli'); $key = 'MSMDatabaseUnsupported'; break;
		case 'subclass': $GLOBALS['db'] = new class($driver) extends TraceableDB {}; break;
		case 'malformed': $wrapper->db = null; break;
		case 'non-native': $driver->db = new stdClass(); break;
		case 'prefix': $wrapper->prefix_db = 'other_'; break;
		case 'core-prefix': $wrapper->prefix_db = $driver->prefix_db = 'other_'; break;
		case 'connected': $wrapper->connected = false; break;
		case 'database': $wrapper->database_name = 'other'; break;
	}
	refusal(static function () { new MsmDatabaseContext($GLOBALS['db']); }, $key);
}
foreach (array('wrapper', 'driver', 'handle', 'thread', 'schema-declaration', 'prefix') as $fault) {
	list($driver, $wrapper, $context) = wrappedFixture();
	$guard = new MsmCoreGuardedTransaction($driver, $context);
	check($guard->beforeBegin()['state'] === 'IDLE', 'fresh initial readiness');
	$thread = $driver->db->thread_id;
	$native = $driver->db;
	$copy = driverFixture($native);
	check(!$guard->isFor($copy) && !(new MsmDatabaseState($driver, $context))->isFor($copy), 'same handle is not same owner');
	switch ($fault) {
		case 'wrapper': $GLOBALS['db'] = new TraceableDB($driver); break;
		case 'driver': $wrapper->db = $copy; break;
		case 'handle': $driver->db = nativeFixture(); break;
		case 'thread': $native->close(); $native->__construct(); nativeFixture($native); check($native->thread_id !== $thread, 'same handle changed thread'); break;
		case 'schema-declaration': $driver->database_name = 'other'; break;
		case 'prefix': $wrapper->prefix_db = 'other_'; break;
	}
	refusal(static function () use ($guard) { $guard->begin(); }, 'MSMTransactionUnknown');
	check(!$guard->beginAttempted() && !in_array('BEGIN', wireQueries($thread), true), 'no BEGIN on replacement '.$fault);
	$GLOBALS['db'] = $wrapper; $wrapper->db = $driver; $driver->db = $native;
	$driver->database_name = 'fixture'; $wrapper->prefix_db = null;
	refusal(static function () use ($context) { $context->requireCurrent(); }, 'MSMTransactionUnknown');
}
foreach (array('mysql', 'mariadb') as $family) {
	list($driver, $wrapper, $context) = wrappedFixture();
	$thread = $driver->db->thread_id;
	if ($family === 'mariadb') { $driver->query('TEST MARIA'); }
	$observer = new MsmDatabaseState($driver, $context);
	check($observer->family() === $family && $observer->beforeBegin()['state'] === 'IDLE', $family.' readiness');
	check($driver->begin() === 1, 'original Core BEGIN');
	$active = $observer->afterBegin();
	check($active['state'] === 'ACTIVE' && $active['owned'], $family.' owned observation');
	$observer->requireSupportedIsolation($active);
	check($observer->completed('COMMIT', $driver->commit())['state'] === 'IDLE', $family.' end observation');
	$sql = wireQueries($thread);
	check(in_array('SAVEPOINT', $sql, true) === ($family === 'mysql') && in_array('RELEASE SAVEPOINT', $sql, true) === ($family === 'mysql')
		&& in_array('SELECT @@in_transaction AS active, DATABASE() AS msm_schema', $sql, true) === ($family === 'mariadb'), $family.' distinct profile probes');
}
foreach (array('CoreGuarded', 'EnhancedMySQL', 'MariaDBSnapshot') as $choice) {
	list($driver, $wrapper, $context) = wrappedFixture();
	$thread = $driver->db->thread_id;
	if ($choice === 'MariaDBSnapshot') { $driver->query('TEST MARIA'); }
	$profiles = new MsmTransactionProfile($driver, new MsmDatabaseState($driver, $context), 1);
	$actor = (object) array('id' => 1, 'admin' => true);
	$before = $profiles->current();
	$post = array('token' => 'test', 'action' => 'save', 'profile' => $choice, 'revision' => $before['revision']);
	$wrapper->begin();
	$wrapper->transaction_opened = 0; // A stale idle wrapper must not allow admin writes.
	refusal(static function () use ($profiles, $post, $actor) { $profiles->configure($post, array('token' => 'test'), $actor, 'POST'); },
		'MSMProfileUnavailable');
	check(!preg_grep('/^INSERT|^UPDATE/', wireQueries($thread)), 'foreign depth prevents profile persistence');
	$wrapper->rollback();
	$profiles->configure($post, array('token' => 'test'), $actor, 'POST');
	$current = $profiles->current();
	$binding = $profiles->binding($current, $actor, 5);
	check($current['profile'] === $choice && $profiles->admit($binding, $actor, array('invoice' => true, 'autocreate' => true, 'sendmail' => true), 5) === $current,
		'bound config, readback and feature admission '.$choice);
	check(!$wrapper->queries && $GLOBALS['db'] === $wrapper, 'setup uses original driver and preserves collector');
}

foreach (array('normal', 'chain', 'release', 'foreign', 'lose ack', 'replace at completion') as $mode) {
	list($driver, $wrapper, $context) = wrappedFixture();
	$thread = $driver->db->thread_id;
	if (in_array($mode, array('chain', 'release', 'foreign', 'lose ack'), true)) { $driver->query('TEST '.strtoupper($mode)); }
	$guard = new MsmCoreGuardedTransaction($driver, $context);
	check($guard->beforeBegin()['state'] === 'IDLE', 'CoreGuarded candidate readiness '.$mode);
	if ($mode === 'foreign') {
		// Core exposes unmapped native errors as DB_ERROR_1568. The
		// unchanged guard conservatively treats that form as uncertainty.
		refusal(static function () use ($guard) { $guard->begin(); }, 'MSMTransactionUnknown');
		check(!$guard->beginAttempted() && !in_array('BEGIN', wireQueries($thread), true), 'SET rejects hidden foreign transaction');
		continue;
	}
	check($guard->begin() && $guard->afterBegin()['owned'], 'CoreGuarded owns original transaction '.$mode);
	$guard->beforeCompletion();
	$ack = $driver->commit();
	if ($mode === 'release') { $driver->db->close(); }
	if ($mode === 'replace at completion') { $wrapper->db = driverFixture($driver->db); }
	$end = $guard->completed('COMMIT', $ack);
	check($end['state'] === (in_array($mode, array('lose ack', 'replace at completion'), true) ? 'UNKNOWN' : 'IDLE'), 'strict qualified completion '.$mode);
	check($guard->nonterminalAcknowledged() === ($mode === 'normal'), 'only normal completion continues');
	$sql = array_values(wireQueries($thread));
	$setIndex = array_search('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ', $sql, true);
	check($setIndex !== false && $sql[$setIndex + 1] === 'BEGIN', 'wire-observed D-01 SET immediately followed by BEGIN');
	check(end($sql) === 'COMMIT' && !$wrapper->queries, 'terminal no SQL, independent of DebugBar tracing');
}
list($driver, $wrapper, $context) = wrappedFixture();
$driver->query('TEST SCHEMA MISMATCH');
refusal(static function () use ($driver, $context) { (new MsmDatabaseState($driver, $context))->family(); }, 'MSMTransactionUnknown');
check((new MsmCoreGuardedTransaction($driver, $context))->beforeBegin()['state'] === 'UNKNOWN', 'schema mismatch latches across guards');

// At the effect boundary, use the actual bound context with fail-on-call
// synthetic business adapters. Broader finance/checkpoint tests remain in CF05.
foreach (array('before-pdf', 'after-pdf') as $fault) {
	list($driver, $wrapper, $context) = wrappedFixture();
	$booking = new class {
		public $calls = array();
		public function book($id, ...$unused)
		{
			$this->calls[] = $id;
			if ($id !== 1) { throw new LogicException('Follower must not book'); }
			return array('status' => 'success', 'stop' => false, 'invoice' => array('id' => 42));
		}
	};
	$document = new class($context) {
		private $context;
		public function __construct($context) { $this->context = $context; }
		public $calls = 0;
		public function generate(...$unused)
		{
			$this->calls++;
			$GLOBALS['db'] = new TraceableDB($GLOBALS['db']->db);
			$this->context->requireCurrentAfterEffect(true);
			return array('status' => 'verified');
		}
	};
	$mailer = new class {
		public function send(...$unused) { throw new LogicException('Context loss must prevent mail'); }
	};
	$durable = array();
	$save = static function (array $updated) use ($fault, &$durable) {
		$durable = $updated;
		if ($fault === 'before-pdf' && empty($updated['batch_stop'])) { $GLOBALS['db']->prefix_db = 'other_'; }
	};
	$state = array('ids' => array(1, 2), 'profile' => array('profile' => 'MariaDBSnapshot'),
		'rows' => array(1 => array('errors' => array(), 'overlaps' => array()), 2 => array('errors' => array(), 'overlaps' => array())),
		'options' => array('invoice' => true, 'sendmail' => true));
	$batch = msmProcessBooking($state, $booking, $mailer, null, $save, $document, $context);
	check($booking->calls === array(1) && $document->calls === ($fault === 'before-pdf' ? 0 : 1), 'effect admission '.$fault);
	check($batch === $durable && $batch['batch_stop'] && $batch['results'][1]['status'] === 'success'
		&& $batch['results'][2]['status'] === 'not_processed' && $batch['results'][1]['mail'] === 'not_processed'
		&& $batch['results'][1]['invoice']['pdf']['status'] === ($fault === 'before-pdf' ? 'not_processed' : 'unknown'),
		'truthful persisted document outcomes and untouched follower '.$fault);
}

echo $checks." TraceableDB assertions passed with actual Core/mysqli and scripted Unix-socket peer.\n";
