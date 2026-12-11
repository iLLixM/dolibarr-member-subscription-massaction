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
class SetupNoteDriver extends DoliDBMysqli
{
	public function encrypt($fieldorvalue, $withQuotes = 1)
	{
		if (in_array($fieldorvalue, array('Maximum members per batch', 'Replace standard subscription mass action'), true)) {
			throw new LogicException('Descriptive notes must bypass the encrypted key/value path');
		}
		return parent::encrypt($fieldorvalue, $withQuotes);
	}
}
function driverFixture($native = null)
{
	// Actual Core driver methods with scripted server responses. No Core bootstrap.
	$driver = (new ReflectionClass(($GLOBALS['case'] ?? '') === 'replace-on' || ($GLOBALS['case'] ?? '') === 'batch-save'
		? SetupNoteDriver::class : DoliDBMysqli::class))->newInstanceWithoutConstructor();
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
	function isModEnabled($name)
	{
		return in_array($name, array('membersubscriptionmassaction', 'syslog'), true) && ($GLOBALS['batchModuleEnabled'] ?? true);
	}
}

if (($argv[1] ?? '') === '--setup') {
	function accessforbidden() { throw new RuntimeException('setup-denied'); }
	function getDolGlobalString($key)
	{
		if ($key === 'SYSLOG_FILE' && in_array($GLOBALS['case'], array('unexpected', 'unexpected-de'), true)) {
			throw new RuntimeException('unexpected logger observation at /private/fixture.log');
		}
		return $GLOBALS['conf']->global->{$key} ?? '';
	}
	function llxHeader(...$unused) {}
	function llxFooter() {}
	function load_fiche_titre($title) { return '<h1>'.dol_escape_htmltag($title).'</h1>'; }
	function dol_escape_htmltag($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
	function newToken() { return 'test-csrf'; }
	$case = $argv[2];
	$isCheck = ($argv[3] ?? '') === 'check';
	$locale = ($argv[4] ?? '') ?: (in_array($case, array('capped', 'maria', 'unexpected-de'), true) ? 'de_DE' : 'en_US');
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
		$conf->global->MEMBERSUBSCRIPTIONMASSACTION_MAX_MEMBERS_PER_BATCH = $case === 'capped' ? '2200' : '<invalid-raw>';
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
	if (strpos($case, 'replace-') === 0) {
		$setting = 'MEMBERSUBSCRIPTIONMASSACTION_REPLACE_CORE_MASSACTION';
		$conf->entity = 2;
		$conf->global->MEMBERSUBSCRIPTIONMASSACTION_MAX_MEMBERS_PER_BATCH = '73';
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST = array('token'=>newToken(), 'action'=>'save_replace_core', 'replace_core_massaction'=>'1');
		if ($case === 'replace-off') { $conf->global->{$setting} = '1'; unset($_POST['replace_core_massaction']); }
		if ($case === 'replace-invalid') { $_POST['replace_core_massaction'] = array('1'); }
		if ($case === 'replace-csrf') { $_POST['token'] = 'forged'; }
		if ($case === 'replace-admin') { $user->admin = 0; }
		if ($case === 'replace-external') { $user->socid = 4; }
		if ($case === 'replace-entity') { $_POST['entity'] = '1'; }
		if ($case === 'replace-unconfirmed') { $db->query('TEST BATCH VALUE'); }
		if ($case === 'replace-override') { $_ENV['DOLIBARR_'.$setting] = '1'; $_SERVER['DOLIBARR_'.$setting] = '0'; }
		if ($case === 'replace-get') { $_SERVER['REQUEST_METHOD'] = 'GET'; }
	}
	$sessionFile = null;
	if ($isCheck) {
		define('DOL_VERSION', $case === 'core-old' ? '20.0.5' : (getenv('DOLIBARR_TEST_VERSION') ?: '24.0.3'));
		define('DOL_DATA_ROOT', dirname(getenv('MSM_WIRE_SOCKET')));
		require_once DOL_DOCUMENT_ROOT.'/core/modules/syslog/mod_syslog_file.php';
		$driver = $db;
		$db->query('TEST CHECK '.$case);
		if ($case === 'both' || $case === 'unsupported-wrapper') {
			$collector = new DolQueryCollector();
			if ($case === 'unsupported-wrapper') { $db->prefix_db = 'other_'; }
		}
		if ($case === 'prefix') { $driver->prefix_db = 'other_'; }
		if ($case === 'schema') { $driver->query('TEST SCHEMA MISMATCH'); }
		if ($case === 'depth') { $driver->transaction_opened = 1; }
		if (!in_array($case, array('session', 'neither'), true)) {
			session_save_path(DOL_DATA_ROOT);
			session_id('profilecheck'.$thread);
			$sessionFile = DOL_DATA_ROOT.'/sess_'.session_id();
			if (!session_start()) { throw new RuntimeException('Unable to start setup fixture session'); }
		}
		$conf->loghandlers = $case === 'logger' ? array() : array(new mod_syslog_file());
		$conf->global->MEMBERSUBSCRIPTIONMASSACTION_MAX_MEMBERS_PER_BATCH = '73';
		$_SESSION = array('token' => 'test-csrf', 'msm_previews' => array('fixture' => array('phase' => 'confirm', 'revision' => 4)));
		if ($sessionFile !== null) { session_write_close(); session_start(); }
		$_SERVER['REQUEST_METHOD'] = $case === 'get' ? 'GET' : 'POST';
		$_POST = array('action' => $case === 'wrong-action' ? 'CHECK' : 'check', 'token' => newToken());
		if ($case === 'bad-csrf') { $_POST['token'] = 'forged'; }
		if ($case === 'extra') { $_POST['entity'] = '1'; }
		if ($case === 'bad-entity') { $conf->entity = 0; }
		if ($case === 'bad-actor') { $user->id = -1; }
		if ($case === 'external') { $user->socid = 11; }
		if ($case === 'disabled-module') { $batchModuleEnabled = false; }
	}
	$sessionBefore = $_SESSION;
	$sessionStatus = session_status();
	$sessionBytes = $sessionFile !== null ? file_get_contents($sessionFile) : null;
	$configuration = serialize($conf->global);
	$denied = false;
	// The setup controller must load its own module dependencies.
	if (class_exists('MsmFileBookingCheckpoint', false) || function_exists('msmProcessBooking')) {
		throw new LogicException('Booking dependencies preloaded in setup fixture');
	}
	ob_start();
	try { require __DIR__.'/../../admin/setup.php'; }
	catch (RuntimeException $e) {
		if ($e->getMessage() !== 'setup-denied') { throw $e; }
		$denied = true;
	}
	$html = ob_get_clean();
	$sql = array_values(preg_grep('/^TEST /', wireQueries($thread), PREG_GREP_INVERT));
	echo json_encode(array('html' => $html, 'profile_error' => $error ?? '', 'profile_notice' => $current['reason'] ?? '',
		'batch_message' => $batchMessage ?? '', 'inserts' => array_values(preg_grep('/^INSERT INTO /', $sql)),
		'replacement_message' => $replacementMessage ?? '',
		'replacement' => $conf->global->MEMBERSUBSCRIPTIONMASSACTION_REPLACE_CORE_MASSACTION ?? null,
		'check_error' => $checkError ?? '', 'diagnostic' => $diagnostic ?? null, 'denied' => $denied, 'sql' => $sql,
		'unchanged' => $_SESSION === $sessionBefore && session_status() === $sessionStatus && serialize($conf->global) === $configuration
			&& ($sessionFile === null || file_get_contents($sessionFile) === $sessionBytes) && (!$isCheck || !file_exists(DOL_DATA_ROOT.'/dolibarr.log'))));
	exit;
}

require_once __DIR__.'/../../class/coreguardedtransaction.class.php';
require_once __DIR__.'/../../lib/booking.lib.php';
require_once __DIR__.'/../../lib/membersubscriptionmassaction.lib.php';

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

function setupFixture($case, $check = false, $locale = '')
{
	$cmd = escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' --setup '.escapeshellarg($case)
		.' '.escapeshellarg($check ? 'check' : '').' '.escapeshellarg($locale);
	$output = array();
	exec($cmd, $output, $status);
	$view = json_decode(implode("\n", $output), true);
	check($status === 0 && is_array($view), 'production setup request '.$case);
	return $view;
}

foreach (array('default', 'capped', 'invalid', 'batch-save', 'batch-unconfirmed', 'profile-save', 'profile-extra') as $case) {
	$view = setupFixture($case);
	check(!$view['check_error'] && !$view['diagnostic'] && !preg_grep('/@@session.transaction_isolation/', $view['sql']),
		'Issue66 SAVE and GET do not run diagnostics');
	$html = $view['html'];
	check(substr_count($html, '<form method="post">') === ($case === 'profile-extra' ? 3 : 4)
		&& strpos($html, 'type="number" name="batch_limit" id="batch_limit" min="1" max="1000" step="1"') !== false
		&& strpos($html, 'name="action" value="save_batch"') !== false
		&& strpos($html, 'name="action" value="save_replace_core"') !== false, 'Issue67 native independent form '.$case);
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

foreach (array('on'=>'Saved', 'off'=>'Saved', 'invalid'=>'Invalid', 'csrf'=>'MSMInvalidForm', 'entity'=>'MSMInvalidForm',
	'override'=>'Override', 'unconfirmed'=>'Unconfirmed', 'admin'=>'', 'external'=>'', 'get'=>'') as $case => $message) {
	$view = setupFixture('replace-'.$case);
	$allowed = in_array($case, array('on', 'off'), true);
	$attempted = $allowed || $case === 'unconfirmed';
	$expected = $message === '' || $message === 'MSMInvalidForm' ? $message : 'MSMReplaceCore'.$message;
	check(count($view['inserts']) === (int) $attempted && $view['replacement_message'] === $expected
		&& !$view['profile_error'] && !$view['batch_message'] && !$view['diagnostic']
		&& $view['replacement'] === ($allowed ? ($case === 'on' ? '1' : '0') : null), 'Issue117 admin route '.$case);
	if ($attempted) {
		check(strpos($view['inserts'][0], MSM_REPLACE_CORE_MASSACTION_SETTING) !== false
			&& strpos($view['inserts'][0], "'Replace standard subscription mass action', 2)") !== false,
			'Issue117 exact entity setting write '.$case);
	}
	check($view['denied'] === in_array($case, array('admin','external'), true), 'Issue117 admin access '.$case);
	if (!$view['denied']) {
		check(strpos($view['html'], 'Effective batch limit</td><td>73') !== false
			&& (strpos($view['html'], 'name="replace_core_massaction" value="1" checked') !== false) === ($case === 'on'),
			'Issue117 effective view and preserved batch setting '.$case);
	}
}

$frenchGet = setupFixture('capped', false, 'fr_FR');
check(!$frenchGet['diagnostic'] && !$frenchGet['inserts']
	&& strpos($frenchGet['html'], 'Nombre maximal d’adhérents par lot') !== false
	&& strpos($frenchGet['html'], 'La valeur enregistrée est 2200. Le module la limite à 1000.') !== false
	&& strpos($frenchGet['html'], 'Limite effective du lot</td><td>25') !== false, 'Issue73 French GET and batch limits');
$frenchCheck = setupFixture('both', true, 'fr_FR');
check($frenchCheck['unchanged'] && !preg_grep('/^(?!SELECT )/', $frenchCheck['sql'])
	&& $frenchCheck['diagnostic']['recommended'] === 'EnhancedMySQL'
	&& strpos($frenchCheck['html'], 'Vérifier les prérequis des profils') !== false
	&& strpos($frenchCheck['html'], 'Prérequis observés satisfaits') !== false
	&& strpos($frenchCheck['html'], 'Un événement de transaction terminée a été observé ponctuellement.') !== false,
	'Issue73 French advisory CHECK and localized evidence');

$checkCases = array(
	'both' => array('Met', 'EnhancedMySQL', 'Met', 'Met'),
	'mismatch' => array('Met', 'EnhancedMySQL', 'Met', 'Met'),
	'off' => array('Met', 'CoreGuarded', 'Unsuitable', 'Met'),
	'denied' => array('Met', 'CoreGuarded', 'Unverified', 'Met'),
	'missing' => array('Met', 'CoreGuarded', 'Unverified', 'Met'),
	'bad-event' => array('Met', 'CoreGuarded', 'Unverified', 'Met'),
	'non-rr' => array('Met', 'CoreGuarded', 'Unverified', 'Met'),
	'non-rr-denied' => array('Met', 'CoreGuarded', 'Unverified', 'Met'),
	'logger' => array('Met', 'EnhancedMySQL', 'Met', 'Unsuitable'),
	'session' => array('Met', 'EnhancedMySQL', 'Met', 'Unsuitable'),
	'neither' => array('Met', '', 'Unsuitable', 'Unsuitable'),
	'unexpected' => array('Met', '', 'Unverified', 'Unverified'),
	'unexpected-de' => array('Met', '', 'Unverified', 'Unverified'),
	'invalid-profile' => array('Met', 'CoreGuarded', 'Unverified', 'Met'),
	'unreadable-profile' => array('Met', 'CoreGuarded', 'Unverified', 'Met'),
	'maria' => array('Met', 'MariaDBSnapshot', null, null),
	'maria-active' => array('Unsuitable', '', null, null),
	'maria-unavailable' => array('Unverified', '', null, null),
	'maria-old' => array('Unsuitable', '', null, null),
	'mysql-old' => array('Unsuitable', '', null, null),
	'core-old' => array('Unsuitable', '', null, null),
	'unknown-family' => array('Unsuitable', '', null, null),
	'engine-unavailable' => array('Unverified', '', null, null),
	'engine-invalid' => array('Unsuitable', '', null, null),
	'active' => array('Unsuitable', '', null, null),
	'sample-cid' => array('Unsuitable', '', null, null),
	'sample-ac' => array('Unsuitable', '', null, null),
	'sample-schema' => array('Unsuitable', '', null, null),
	'wrong-event' => array('Unsuitable', '', null, null),
	'schema' => array('Unsuitable', '', null, null),
	'prefix' => array('Unsuitable', '', null, null),
	'depth' => array('Unsuitable', '', null, null),
	'autocommit' => array('Unsuitable', '', null, null),
);
foreach ($checkCases as $case => $expected) {
	$view = setupFixture($case, true);
	$check = $view['diagnostic'];
	check($check !== null && !$view['profile_error'] && !$view['batch_message'] && !$view['check_error'], 'Issue66 independently routed '.$case);
	check(array($check['common'], $check['recommended'], $check['profiles']['EnhancedMySQL'][0] ?? null,
		$check['profiles']['CoreGuarded'][0] ?? null) === $expected, 'Issue66 observed guidance '.$case);
	check($view['unchanged'] && !preg_grep('/^(?!SELECT )/', $view['sql']), 'Issue66 no writes, transaction controls or confirmation changes '.$case);
	$reads = array_values(preg_grep('/ FROM /', $view['sql']));
	$allowed = "/^SELECT (ENGINE AS engine FROM information_schema\.TABLES.*TABLE_NAME = 'llx_(adherent|adherent_type|subscription)'|THREAD_ID, .*FROM performance_schema\.events_transactions_current WHERE THREAD_ID = PS_CURRENT_THREAD_ID\(\)|value AS value FROM llx_const WHERE name = 'MEMBERSUBSCRIPTIONMASSACTION_TRANSACTION_PROFILE' AND entity = 1)$/D";
	check(!preg_grep($allowed, $reads, PREG_GREP_INVERT), 'Issue66 only baseline engine, current event and fixed profile reads '.$case);
	check((bool) preg_grep('/ FROM llx_const /', $reads) === ($expected[0] === 'Met'), 'Issue66 profile reads only after common admission '.$case);
	if (in_array($case, array('maria-active', 'maria-unavailable', 'schema', 'prefix', 'depth', 'autocommit', 'mysql-old', 'maria-old', 'core-old', 'unknown-family'), true)) {
		check(!$reads, 'Issue66 stops before further probes '.$case);
	}
	if (in_array($case, array('off', 'neither', 'maria', 'sample-cid', 'sample-ac', 'sample-schema'), true)) {
		check(!preg_grep('/FROM performance_schema/', $reads), 'Issue66 no event query without an admissible sample path '.$case);
	}
	check(strpos($view['html'], 'private synthetic fork') === false && strpos($view['html'], 'unsafe-profile-data') === false
		&& strpos($view['html'], dirname(getenv('MSM_WIRE_SOCKET'))) === false, 'Issue66 sanitized output '.$case);
	if ($case === 'both') {
		check($check['family'] === 'mysql' && $check['version'] === '8.4.13' && $check['current']['configured'] === false
			&& substr_count($view['html'], '<form method="post">') === 4
			&& strpos($view['html'], 'Oracle MySQL 8.4.13 (mysqli)') !== false
			&& strpos($view['html'], 'Observed prerequisites met') !== false && strpos($view['html'], 'No profile saved') !== false,
			'Issue66 EN wrapped setup and independent actions with no selected profile');
	} elseif ($case === 'maria') {
		check($check['family'] === 'mariadb' && $check['version'] === '10.11.19' && $check['profiles']['MariaDBSnapshot'][0] === 'Met'
			&& $check['current']['configured'] === false && strpos($view['html'], 'Profilvoraussetzungen prüfen') !== false
			&& strpos($view['html'], 'Kein Profil gespeichert') !== false, 'Issue66 DE MariaDB normalizes compatibility prefix, labels unsaved default');
	} elseif ($case === 'mismatch') {
		$raw = '{"version": 1, "family": "mysql", "profile": "CoreGuarded", "nonce": "'.str_repeat('a', 32).'"}';
		check($check['current']['configured'] && $check['current']['profile'] === 'CoreGuarded'
			&& $check['current']['revision'] === hash('sha256', 'configured:'.$raw)
			&& strpos($view['html'], 'The suggested profile differs from the saved profile.') !== false, 'Issue66 mismatch leaves saved profile and revision intact');
	} elseif (in_array($case, array('unexpected', 'unexpected-de'), true)) {
		$text = $case === 'unexpected' ? 'The CoreGuarded prerequisites could not be fully verified.'
			: 'Die CoreGuarded-Voraussetzungen konnten nicht vollständig überprüft werden.';
		check($check['profiles']['CoreGuarded'] === array('Unverified', 'MSMProfileCheckGuardedUnverified')
			&& strpos($view['html'], $text) !== false && strpos($view['html'], '/private/fixture.log') === false
			&& strpos($view['html'], 'unexpected logger observation') === false,
			'CHECK66 unexpected CoreGuarded observations use the localized sanitized hint '.$case);
	} elseif ($case === 'non-rr-denied') {
		check($check['profiles']['EnhancedMySQL'] === array('Unverified', 'MSMProfileCheckPSUnverified', 'MSMProfileCheckIsolation'),
			'Issue66 denied observation and non-RR default are both reported');
	} elseif ($case === 'invalid-profile') {
		check($check['current']['configured'] && $check['current']['reason'] === 'MSMProfileInvalid', 'Issue66 invalid saved profile remains separate');
	} elseif ($case === 'unreadable-profile') {
		check($check['current'] === null, 'Issue66 unreadable saved profile leaves bounded recommendation unchanged');
	} elseif (in_array($case, array('missing', 'denied', 'bad-event', 'non-rr', 'session', 'logger'), true)) {
		$hints = array('missing' => 'MSMProfileCheckEventMissing', 'non-rr' => 'MSMProfileCheckIsolation',
			'denied' => 'MSMProfileCheckPSUnverified', 'bad-event' => 'MSMProfileCheckPSUnverified',
			'session' => 'MSMProfileCheckSession', 'logger' => 'MSMProfileCheckLogger');
		$profile = in_array($case, array('session', 'logger'), true) ? 'CoreGuarded' : 'EnhancedMySQL';
		check(in_array($hints[$case], array_slice($check['profiles'][$profile], 1), true), 'Issue66 specific remediation '.$case);
	}
}

foreach (array('get', 'wrong-action', 'bad-csrf', 'extra', 'bad-entity', 'bad-actor', 'external', 'disabled-module', 'unsupported-wrapper') as $case) {
	$view = setupFixture($case, true);
	check($view['unchanged'] && !$view['diagnostic'] && !$view['inserts']
		&& !preg_grep('/@@autocommit|information_schema|performance_schema/', $view['sql']), 'Issue66 no CHECK diagnostics for '.$case);
	if ($case === 'get') {
		check(!$view['check_error'] && strpos($view['html'], 'name="action" value="check"') !== false, 'Issue66 GET only renders CHECK control');
	} elseif ($case === 'wrong-action') {
		check(!$view['check_error'] && $view['profile_error'] === 'MSMInvalidForm', 'Issue66 an unknown action cannot route CHECK');
	} elseif (in_array($case, array('external', 'disabled-module'), true)) {
		check($view['denied'] && !$view['sql'], 'Issue66 ordinary setup access denial '.$case);
	} else {
		$error = array('bad-actor' => 'NotEnoughPermissions', 'unsupported-wrapper' => 'MSMDebugBarDatabaseUnsupported');
		check($view['check_error'] === ($error[$case] ?? 'MSMInvalidForm') && !$view['sql'], 'Issue66 rejected CHECK performs no SQL '.$case);
	}
}
$adminCheck = (object) array('id' => 1, 'admin' => 1);
refusal(static function () use ($adminCheck) {
	msmValidateProfileCheck(array('action' => 'check', 'token' => 't'), array('token' => 't'), $adminCheck, 'PUT', 1);
}, 'MSMInvalidForm');

list($driver, $wrapper, $context) = wrappedFixture();
$thread = $driver->db->thread_id;
$db = new TraceableDB($driver);
$check = msmAssessTransactionProfiles($context, 1);
check($check['common'] === 'Unsuitable' && !$check['recommended'] && !$check['current']
	&& !wireQueries($thread), 'Issue66 refuses replacement before any probe');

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
foreach (array('before-pdf', 'after-pdf', 'after-pdf-return', 'before-mail', 'after-mail', 'after-mail-return') as $fault) {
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
	$document = new class($context,$fault) {
		private $context;
		private $fault;
		public function __construct($context,$fault) { $this->context = $context; $this->fault = $fault; }
		public $calls = 0;
		public function generate(...$unused)
		{
			$this->calls++;
			if (in_array($this->fault,array('after-pdf','after-pdf-return'),true)) {
				$GLOBALS['db'] = new TraceableDB($GLOBALS['db']->db);
				if ($this->fault === 'after-pdf') { $this->context->requireCurrentAfterEffect(true); }
			}
			return array('status' => 'verified');
		}
	};
	$mailer = new class($context,$fault) {
		public $calls = 0;
		private $context;
		private $fault;
		public function __construct($context,$fault) { $this->context = $context; $this->fault = $fault; }
		public function send(...$unused)
		{
			$this->calls++;
			if (!in_array($this->fault,array('after-mail','after-mail-return'),true)) { throw new LogicException('Context loss must prevent mail'); }
			$GLOBALS['db'] = new TraceableDB($GLOBALS['db']->db);
			if ($this->fault === 'after-mail') { $this->context->requireCurrentAfterEffect(true); }
			return 'transport';
		}
	};
	$durable = array();
	$save = static function (array $updated) use ($fault, &$durable) {
		$durable = $updated;
		if (empty($updated['batch_stop']) && ($fault === 'before-pdf'
			|| ($fault === 'before-mail' && ($updated['results'][1]['invoice']['pdf']['status'] ?? '') === 'verified'))) {
			$GLOBALS['db']->prefix_db = 'other_';
		}
	};
	$state = array('ids' => array(1, 2), 'profile' => array('profile' => 'MariaDBSnapshot'),
		'rows' => array(1 => array('errors' => array(), 'overlaps' => array()), 2 => array('errors' => array(), 'overlaps' => array())),
		'options' => array('invoice' => true, 'sendmail' => true));
	if ($fault === 'after-mail-return') {
		$state['ids'] = array(1); // The last selected member must persist STOP as well.
		$state['profile']['profile'] = 'EnhancedMySQL';
	}
	$batch = msmProcessBooking($state, $booking, $mailer, null, $save, $document, $context);
	check($booking->calls === array(1) && $document->calls === ($fault === 'before-pdf' ? 0 : 1), 'effect admission '.$fault);
	$mailEntered = in_array($fault,array('after-mail','after-mail-return'),true);
	$expectedPdf = $fault === 'before-pdf' ? 'not_processed' : (strpos($fault,'pdf') !== false ? 'unknown' : 'verified');
	check($mailer->calls === (int) $mailEntered && $batch === $durable && $batch['batch_stop']
		&& $batch['results'][1]['status'] === 'success'
		&& (count($state['ids']) === 1 || $batch['results'][2]['status'] === 'not_processed')
		&& $batch['results'][1]['mail'] === ($mailEntered ? 'unknown' : 'not_processed')
		&& $batch['results'][1]['invoice']['pdf']['status'] === $expectedPdf,
		'F107-02 truthful persisted effects and untouched follower '.$fault);
}

$output = array();
exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../fixtures/traceable-display.php'), $output, $exit);
check($exit === 0 && strpos(implode("\n", $output), 'F91-01 auxiliary reads and Preview PASS') !== false,
	'F91-01 actual wire and Preview integration '.implode("\n", $output));

echo $checks." TraceableDB assertions passed with actual Core/mysqli and scripted Unix-socket peer.\n";
