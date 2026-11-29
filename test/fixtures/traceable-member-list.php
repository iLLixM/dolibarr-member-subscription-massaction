<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('DOL_DOCUMENT_ROOT') || ($argv[1] ?? '') !== '--hook') { exit(77); }
require_once DOL_DOCUMENT_ROOT.'/core/class/hookmanager.class.php';
define('DOL_VERSION', getenv('DOLIBARR_TEST_VERSION') ?: '24.0.3');

class Adherent
{
	public $entity = 1;
	private $db;
	public function __construct($db) { $this->db = $db; }
	public function fetch($id, $ref, $socid, $ref_ext, $optional, $extra)
	{
		if ($this->db !== $GLOBALS['driver']) { throw new LogicException('Selection did not use original Core driver'); }
		$GLOBALS['checkedMembers'][] = $id;
		return 1;
	}
}
function GETPOST($key, $type, $method = 0) { return $_POST[$key] ?? ''; }
function dol_now() { return 1000; }
function dol_buildpath($path, $url = 0)
{
	$GLOBALS['redirectPath'] = '/erp/custom'.$path;
	return $GLOBALS['redirectPath'];
}
function isModEnabled($name) { return in_array($name, array('member', 'membersubscriptionmassaction'), true); }
function getEntity($element) { return '1'; }
function restrictedArea(...$args)
{
	if ($args[2] === 1 && $GLOBALS['topology'] === 'replace-wrapper') {
		$GLOBALS['expectedGlobal'] = $GLOBALS['db'] = new TraceableDB($GLOBALS['driver']);
	}
	if ($args[2] === 1 && $GLOBALS['topology'] === 'replace-driver') {
		$GLOBALS['expectedUnderlying'] = $GLOBALS['db']->db = driverFixture($GLOBALS['driver']->db);
	}
	return 1;
}

$topology = $argv[2];
$checkedMembers = array();
$conf = (object) array('entity' => 1, 'modules_parts' => array('hooks' => array('membersubscriptionmassaction' => array('memberlist'))));
$user = new class {
	public $id = 17;
	public function hasRight($module, $first, $second = '') { return true; }
};
$langs = new class {
	public function load($file) {}
	public function trans($key) { return $key; }
};

$driver = $db = driverFixture();
$queryLog = getenv('MSM_WIRE_LOG');
$logOffset = is_file($queryLog) ? filesize($queryLog) : 0;
$expectedHookDb = $driver;
if ($topology === 'same-handle') { $expectedHookDb = driverFixture($driver->db); }
if ($topology === 'other-connection') { $expectedHookDb = driverFixture(); }
$manager = new HookManager($expectedHookDb); // master.inc.php retains the original driver.
$collector = $wrapper = null;
$expectedUnderlying = $driver;
if ($topology !== 'direct') {
	$collector = new DolQueryCollector(); // main.inc.php installs TraceableDB afterwards.
	$wrapper = $db;
	if ($topology === 'wrapped') { $expectedHookDb = $wrapper; $manager = new HookManager($wrapper); }
	if ($topology === 'nested') { $db = new TraceableDB($wrapper); }
	if ($topology === 'unsupported') { $db = new class($driver) extends TraceableDB {}; }
}
$expectedGlobal = $db;
$manager->initHooks(array('memberlist')); // adherents/list.php instantiates the production hook.
$hook = $manager->hooks['memberlist']['membersubscriptionmassaction'];
if ($hook->db !== $expectedHookDb) { throw new LogicException('HookManager binding mismatch'); }
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = array('token' => 'fixture-csrf');
$_POST = array('token' => 'fixture-csrf', 'confirmmassaction' => '1', 'toselect' => array('2', '1'));
$refused = false;
http_response_code(200);
register_shutdown_function(static function () use ($hook, $expectedHookDb, $collector, $wrapper, $queryLog, $logOffset, &$refused) {
	$runs = $_SESSION['membersubscriptionmassaction'] ?? array();
	$key = key($runs);
	$run = reset($runs);
	$collectorDb = $collector === null ? null : (new ReflectionProperty(DolQueryCollector::class, 'db'));
	if ($collectorDb !== null) { $collectorDb->setAccessible(true); }
	echo json_encode(array(
		'code' => http_response_code(),
		'correct_run' => count($runs) === 1 && preg_match('/^[a-f0-9]{32}$/D', $key) === 1
			&& msmReadRun($_SESSION, $key, 17, 1, 1000) === $run && $run['ids'] === array(2, 1)
			&& ($GLOBALS['redirectPath'] ?? null) === '/erp/custom/membersubscriptionmassaction/subscription.php',
		'refused' => $refused && !$runs,
		'binding_retained' => $hook->db === $expectedHookDb && $GLOBALS['db'] === $GLOBALS['expectedGlobal']
			&& ($collectorDb === null || ($collectorDb->getValue($collector) === $wrapper && $wrapper->db === $GLOBALS['expectedUnderlying'])),
		'checked_members' => $GLOBALS['checkedMembers'],
		'sql' => is_file($queryLog) ? file_get_contents($queryLog, false, null, $logOffset) : '',
	))."\n";
});
$object = null; $action = '';
$refused = $hook->doMassActions(array('currentcontext' => 'memberlist', 'massaction' => $hook::ACTION, 'toselect' => array(2, 1)), $object, $action, $manager) === -1;
exit(0);
