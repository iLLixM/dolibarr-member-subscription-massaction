<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

// Standalone synthetic contract tests: no Dolibarr bootstrap or database.
error_reporting(E_ALL & ~E_DEPRECATED);
set_error_handler(static function ($severity, $message, $file, $line) {
	if (!(error_reporting() & $severity)) { return false; }
	throw new ErrorException($message, 0, $severity, $file, $line);
});
define('DOL_DOCUMENT_ROOT', __DIR__.'/../fixtures');
define('DOL_URL_ROOT', '/erp');
define('DOL_VERSION', '99.0.0');
require_once __DIR__.'/../../lib/membersubscriptionmassaction.lib.php';
require_once __DIR__.'/../../class/actions_membersubscriptionmassaction.class.php';
require_once __DIR__.'/../../core/modules/modMemberSubscriptionMassaction.class.php';

// Minimal standalone DoliDB shape. The dedicated wrapper suite uses Core's actual class.
class DoliDB
{
	public $type = 'mysqli';
	public $db;
}

class TestUser
{
	public $id = 11;
	public $socid = 0;
	public $read = true;
	public $create = true;
	public function hasRight($module, $first, $second = '') { return $first === 'lire' ? $this->read : $this->create; }
}
class TestLanguages
{
	public function load($file) {}
	public function trans($key) { return $key === 'MSMAction' ? 'Beitr&auml;ge' : $key; }
	public function transnoentities($key) { return $key; }
}
function isModEnabled($name) { return !in_array($name, $GLOBALS['disabled'], true); }
function dol_escape_htmltag($text) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function img_picto($title, $key, $attributes)
{
	if (array($title, $key, $attributes) !== array('', 'payment', 'class="pictofixedwidth"')) {
		throw new LogicException('Expected the native Core payment pictogram');
	}
	return '<span class="pictofixedwidth"></span>';
}
function getEntity($name) { return $GLOBALS['entities']; }
function restrictedArea($user, $feature, $id, $table, $feature2, $key, $select, $draft, $mode)
{
	if ($mode !== 1) { throw new RuntimeException('Access check must not terminate the page'); }
	return $id === $GLOBALS['denied'] ? 0 : 1;
}
function GETPOST($key, $type, $method = 0) { return $method === 2 ? ($_POST[$key] ?? '') : ($_GET[$key] ?? $_POST[$key] ?? ''); }
function getDolGlobalInt($key, $default = 0) { return $GLOBALS['limit']; }
function accessforbidden($message = '') { throw new RuntimeException($message ?: 'Forbidden'); }
function dol_now() { return 1000; }
function dol_buildpath($path, $url = 0)
{
	$GLOBALS['redirectPath'] = array($path, $url);
	return '/erp/custom'.$path;
}
$disabled = array(); $entities = '1'; $denied = 0; $limit = 1000;
$user = new TestUser(); $langs = new TestLanguages(); $conf = (object) array('entity' => 1);
$object = null; $action = '';

class SelectionDatabaseTripwire
{
	public $accesses = 0;
	public function __isset($name)
	{
		$this->accesses++;
		throw new LogicException('Rejected selection entered database context');
	}
}

function selectionSession()
{
	return array('token' => 'trusted-csrf', 'unrelated' => array('preserve' => true),
		'membersubscriptionmassaction' => array(str_repeat('a', 32) => array('owner' => 11, 'entity' => 1, 'expires' => 1900, 'ids' => array(2))),
		'msm_previews' => array('existing' => array('phase' => 'confirm')));
}

$db = null;
$hook = new ActionsMemberSubscriptionMassaction($db);

// Exit and redirect are part of the production entry path. Capture CLI status
// and the resolved path, not HTTP Location bytes (PHP CLI does not expose them).
if (($argv[1] ?? '') === 'selection-entry') {
	$scenario = json_decode($argv[2], true, 512, JSON_THROW_ON_ERROR);
	$conf->global = (object) $scenario['settings'];
	$raw = $scenario['raw'];
	if (getenv('MSM_WIRE_SOCKET')) {
		require_once DOL_DOCUMENT_ROOT.'/adherents/class/adherent.class.php';
		Adherent::$entities = array_fill_keys($raw, 1);
		$db = new DoliDB();
		$db->db = new mysqli('localhost', 'fixture', '', '', 0, getenv('MSM_WIRE_SOCKET'));
	} else {
		$db = new SelectionDatabaseTripwire();
	}
	$hook = new ActionsMemberSubscriptionMassaction($db);
	$_SESSION = selectionSession();
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST = array('token' => 'trusted-csrf', 'confirmmassaction' => 'Confirm', 'toselect' => $raw);
	$parameters = array('currentcontext' => 'memberlist', 'massaction' => ActionsMemberSubscriptionMassaction::ACTION);
	if (array_key_exists('hook', $scenario)) { $parameters['toselect'] = $scenario['hook']; }

	http_response_code(200);
	register_shutdown_function(static function () {
		echo json_encode(array('status' => http_response_code(), 'path' => $GLOBALS['redirectPath'] ?? null,
			'session' => $_SESSION, 'db_accesses' => $GLOBALS['db']->accesses ?? 0,
			'fetches' => class_exists('Adherent', false) ? Adherent::$fetched : array()));
	});
	$hook->doMassActions($parameters, $object, $action);
	exit(2);
}
$passed = 0;
function check($condition, $label)
{
	global $passed;
	if (!$condition) { throw new RuntimeException('FAIL: '.$label); }
	$passed++;
}
function rejects(callable $operation, $label)
{
	try { $operation(); } catch (InvalidArgumentException $e) { check(true, $label); return; }
	catch (RuntimeException $e) { check(true, $label); return; }
	check(false, $label);
}
check(msmSelectionIds(array('2', '1'), 2) === array(2, 1), 'selection order');
foreach (array(null, '', '1', array(), array(0), array(-1), array('x'), array('1x'), array('01'), array('1.0'), array('1e2'), array('+1'), array(' 1'), array('1 '), array(true), array(1.0), array(array(1)), array((string) PHP_INT_MAX.'0'), array(1, '1')) as $invalid) {
	rejects(static function () use ($invalid) { msmSelectionIds($invalid, 5); }, 'invalid ID shape');
}
rejects(static function () { msmSelectionIds(array(1, 2), 1); }, 'limit');
rejects(static function () { msmSelectionIds(array(1), 0); }, 'disabled limit');
msmCheckMembers(null, $user, array(1, 2)); check(true, 'accessible objects');
rejects(static function () use ($user) { msmCheckMembers(null, $user, array(999)); }, 'missing member');
rejects(static function () use ($user) { msmCheckMembers(null, $user, array(3)); }, 'foreign entity');
$denied = 2;
rejects(static function () use ($user) { msmCheckMembers(null, $user, array(2)); }, 'restricted object');
$denied = 0; $entities = '1,2';
msmCheckMembers(null, $user, array(3)); check(true, 'shared entity through getEntity'); $entities = '1';
check(msmCanUse($user), 'core permissions');
$user->read = false; check(!msmCanUse($user), 'read denied'); $user->read = true;
$user->create = false; check(!msmCanUse($user), 'creation denied'); $user->create = true;
$user->socid = 3; check(!msmCanUse($user), 'external denied'); $user->socid = 0;
foreach (array('member', 'membersubscriptionmassaction') as $module) { $disabled = array($module); check(!msmCanUse($user), 'disabled module'); }
$disabled = array();

// Issue #117: the server-rendered Core selector is filtered only when replacement applies.
$nativeOption = '<option value="createsubscription" data-html="Create subscription">Create subscription</option>';
$otherOption = '<option value="external" data-html="Other">Other extension</option>';
$unrelated = '<select id="another" name="another">'.$nativeOption.'</select>';
foreach (array('absent', '0', '1', '01', 'true', 'array', 'ineligible', 'disabled', 'other-context') as $case) {
	$conf->global = new stdClass();
	if ($case !== 'absent') {
		$conf->global->{MSM_REPLACE_CORE_MASSACTION_SETTING} = $case === 'array' ? array('1')
			: (in_array($case, array('ineligible', 'disabled', 'other-context'), true) ? '1' : $case);
	}
	$user->create = $case !== 'ineligible';
	$disabled = $case === 'disabled' ? array('membersubscriptionmassaction') : array();
	$parameters = array('currentcontext'=>$case === 'other-context' ? 'membercard' : 'memberlist');
	$hook = new ActionsMemberSubscriptionMassaction(null);
	ob_start();
	check($hook->addMoreMassActions($parameters, $object, $action) === 0, 'Issue117 compose hooks '.$case);
	echo $unrelated.'<select class="flat hideobject massactionselect" id="massaction" name="massaction">'
		.$nativeOption.$otherOption.$hook->resprints.'</select>';
	check($hook->printFieldPreListTitle($parameters, $object, $action) === 0, 'Issue117 pre-list boundary '.$case);
	$html = ob_get_clean();
	check(strpos($html, $unrelated) === 0 && strpos($html, $otherOption) !== false
		&& strpos($html, 'flat hideobject massactionselect') !== false
		&& substr_count($html, $nativeOption) === ($case === '1' ? 1 : 2), 'Issue117 exact selector removal '.$case);
	check((strpos($html, 'value="'.ActionsMemberSubscriptionMassaction::ACTION.'"') !== false)
		=== !in_array($case, array('ineligible', 'disabled', 'other-context'), true), 'Issue117 module option '.$case);
	if ($case === '1') {
		check(strpos($html, 'data-html="&lt;span class=&quot;pictofixedwidth&quot;&gt;&lt;/span&gt;MSMAction'
			.'">MSMAction</option>') !== false, 'Issue119 option markup and replacement marker');
	}
	foreach (array(array('massaction'=>'createsubscription', 'confirmmassaction'=>'1'), array('action'=>'createsubscription_confirm', 'confirm'=>'yes'),
		array('massaction'=>'predelete'), array('action'=>'addsubscription'), array('massaction'=>ActionsMemberSubscriptionMassaction::ACTION)) as $request) {
		foreach (array('GET', 'POST') as $method) {
			$_GET = $method === 'GET' ? $request : array();
			$_POST = $method === 'POST' ? $request : array();
			$action = $request['action'] ?? '';
			$massaction = $request['massaction'] ?? '';
			$refusal = '';
			try { check($hook->doActions($parameters, $object, $action) === 0, 'Issue117 return to Core'); }
			catch (RuntimeException $error) { $refusal = $error->getMessage(); }
			$blocks = ($request['massaction'] ?? '') === 'createsubscription' || $action === 'createsubscription_confirm';
			check($refusal === ($case === '1' && $blocks ? 'MSMReplaceCoreRefused' : ''), 'Issue117 '.$method.' guard '.$case);
		}
	}
}
// Stock list.php normalizes cancellation and unsubmitted selections before doActions.
$conf->global->{MSM_REPLACE_CORE_MASSACTION_SETTING} = '1';
$params = array('currentcontext'=>'memberlist');
$hook = new ActionsMemberSubscriptionMassaction(null);
foreach (array(
	'cancel native selection'=>array(array(), array('cancel'=>'1', 'massaction'=>'createsubscription', 'confirmmassaction'=>'1'), false),
	'cancel native booking'=>array(array('action'=>'createsubscription_confirm'), array('cancel'=>'1','confirm'=>'yes'), false),
	'unsubmitted selection'=>array(array('massaction'=>'createsubscription'), array(), false),
	'negative confirmation'=>array(array('action'=>'createsubscription_confirm','confirm'=>'no'), array('confirm'=>'yes'), false),
	'effective selected action'=>array(array('massaction'=>'createsubscription'), array('massaction'=>'predelete','confirmmassaction'=>'1'), true),
	'effective unrelated action'=>array(array('massaction'=>'predelete'), array('massaction'=>'createsubscription','confirmmassaction'=>'1'), false),
	'effective confirmation'=>array(array('action'=>'createsubscription_confirm'), array('action'=>'list','confirm'=>'yes'), true),
	'effective list action'=>array(array('action'=>'list'), array('action'=>'createsubscription_confirm','confirm'=>'yes'), false),
	'empty GET cancel wins'=>array(array('cancel'=>''), array('action'=>'createsubscription_confirm','cancel'=>'1','confirm'=>'yes'), true),
) as $case => list($_GET, $_POST, $blocks)) {
	$action = GETPOST('action', 'aZ09');
	$massaction = GETPOST('massaction', 'alpha');
	if (GETPOST('cancel', 'alpha')) { $action = 'list'; $massaction = ''; }
	if (!GETPOST('confirmmassaction', 'alpha')) { $massaction = ''; }
	$refusal = '';
	try { $hook->doActions($params, $object, $action); }
	catch (RuntimeException $error) { $refusal = $error->getMessage(); }
	check($refusal === ($blocks ? 'MSMReplaceCoreRefused' : ''), 'Issue117 Core-normalized '.$case);
}

$selectStart = '<select id="massaction" name="massaction">';
$formStart = '<form id="searchFormList" method="POST"><input type="hidden" name="token" value="fixture">';
$largeConfirmation = '<select name="categorie_list[]">'
	.str_repeat('<option value="123">Synthetic category</option>', 7280).'</select>';
$listEnd = '<table><tr><td>Remaining rows</td></tr></table></form>';
foreach (array('on', 'off', 'split', 'foreign', 'preaffecttag', 'predelete', 'presend', 'nomassaction', 'permission') as $case) {
	$hasNative = in_array($case, array('on', 'off', 'split', 'foreign'), true);
	$filter = $hasNative && $case !== 'off';
	$conf->global->{MSM_REPLACE_CORE_MASSACTION_SETTING} = $case === 'off' ? '0' : '1';
	$arrayofmassactions = $hasNative ? array('createsubscription' => 'Native')
		: ($case === 'permission' ? array('close' => 'Close') : array());
	$hook = new ActionsMemberSubscriptionMassaction(null);
	ob_start();
	$outer = ob_get_level();
	$hook->addMoreMassActions($params, $object, $action);
	$level = ob_get_level();
	$options = $otherOption.$hook->resprints.'</select>';
	if ($case === 'foreign') { ob_start(static function ($chunk) { return $chunk; }); }
	$native = $hasNative ? $nativeOption : '';
	if ($case === 'split') {
		echo $formStart.$selectStart.$native;
		ob_flush();
		echo $options.$largeConfirmation;
	} else {
		echo $formStart.$selectStart.$native.$options.$largeConfirmation;
	}
	$hook->printFieldPreListTitle($params, $object, $action);
	echo $listEnd;
	if ($case === 'foreign') {
		ob_end_flush();
		$hook->printFieldPreListTitle($params, $object, $action);
	}
	check(ob_get_level() === $outer, 'FU02 leaves caller buffer intact '.$case);
	$result = ob_get_clean();
	check($result === $formStart.$selectStart.($filter ? '' : $native).$options.$largeConfirmation.$listEnd,
		'FU02 preserves complete oversized confirmation and output order '.$case);
	check($level === $outer + (int) $filter, 'FU02 buffers only when Core offers the native action '.$case);
}
unset($arrayofmassactions);
$conf->global->{MSM_REPLACE_CORE_MASSACTION_SETTING} = '1';

foreach (array('split flush','clean active','caller end clean','restart after discarded','repeat','repeat after flush',
	'foreign','incomplete','malformed option','oversized') as $case) {
	ob_start();
	$outer = ob_get_level();
	$hook = new ActionsMemberSubscriptionMassaction(null);
	$hook->addMoreMassActions($params, $object, $action);
	$selectEnd = $otherOption.$hook->resprints.'</select>';
	if ($case === 'split flush' || $case === 'clean active') {
		echo $selectStart.$nativeOption;
		ob_flush();
		if ($case === 'clean active') {
			ob_clean();
			echo $selectStart.$nativeOption;
		}
		echo $selectEnd;
	} elseif ($case === 'caller end clean' || $case === 'restart after discarded') {
		echo $selectStart;
		ob_end_clean();
		if ($case === 'restart after discarded') {
			$hook->addMoreMassActions($params, $object, $action);
			echo $selectStart.$nativeOption.$selectEnd;
		}
	} elseif ($case === 'repeat' || $case === 'repeat after flush') {
		echo $selectStart.$nativeOption.$selectEnd;
		if ($case === 'repeat after flush') { ob_flush(); }
		$hook->addMoreMassActions($params, $object, $action);
		check(ob_get_level() === $outer + 1, 'Issue117 repeated invocation owns one buffer');
		echo $selectStart.$nativeOption.$selectEnd;
	} elseif ($case === 'foreign') {
		ob_start(static function ($chunk) { return $chunk; });
		echo $selectStart.$nativeOption.$selectEnd;
		$hook->printFieldPreListTitle($params, $object, $action);
		check(ob_get_level() === $outer + 2, 'Issue117 foreign frame left open');
		echo 'foreign suffix';
		ob_end_flush();
		$hook->printFieldPreListTitle($params, $object, $action);
	} elseif ($case === 'oversized') {
		echo str_repeat('x', 262145).$selectStart.$nativeOption.$selectEnd;
	} elseif ($case === 'malformed option') {
		echo $selectStart.'<option value="createsubscription">Invalid'.$selectEnd;
	} else {
		echo $selectStart.$nativeOption;
	}
	$hook->printFieldPreListTitle($params, $object, $action);
	check(ob_get_level() === $outer, 'Issue117 completion releases own frame '.$case);
	echo 'remaining rows';
	$result = ob_get_clean();
	$failed = in_array($case, array('caller end clean','incomplete','malformed option','oversized'), true);
	check(strpos($result, $nativeOption) === false
		&& (strpos($result, 'MSMReplaceCoreRenderFailed') !== false) === $failed
		&& substr_count($result, $otherOption) === ($failed ? 0 : (strpos($case, 'repeat') === 0 ? 2 : 1))
		&& substr($result, -14) === 'remaining rows'
		&& (strpos($result, 'foreign suffix') !== false) === ($case === 'foreign')
		&& strpos($result, 'msm-massaction-end-') === false, 'Issue117 lifecycle '.$case);
}
$_GET = $_POST = array(); $action = $massaction = ''; $disabled = array(); $user->create = true; unset($conf->global);

$session = array('unrelated' => array('keep' => true));
$token = msmCreateRun($session, array(2, 1), 11, 1, 1000);
check((bool) preg_match('/^[a-f0-9]{32}$/D', $token), 'opaque token');
check(msmReadRun($session, $token, 11, 1, 1001)['ids'] === array(2, 1), 'run selection');
rejects(static function () use ($token) { msmReadRun(array('membersubscriptionmassaction' => 'invalid'), $token, 11, 1, 1001); }, 'malformed session namespace');
$before = $session; msmReadRun($session, $token, 11, 1, 1001); check($session === $before, 'GET read is non-consuming');
foreach (array(null, '', array($token), 'x'.$token, strtoupper($token), str_repeat('f', 32)) as $bad) {
	rejects(static function () use ($session, $bad) { msmReadRun($session, $bad, 11, 1, 1001); }, 'invalid run ID');
}
rejects(static function () use ($session, $token) { msmReadRun($session, $token, 12, 1, 1001); }, 'wrong owner');
rejects(static function () use ($session, $token) { msmReadRun($session, $token, 11, 2, 1001); }, 'wrong entity');
rejects(static function () use ($session, $token) { msmReadRun($session, $token, 11, 1, 1900); }, 'expiry boundary');
for ($i = 0; $i < 7; $i++) { msmCreateRun($session, array(1), 11, 1, 1001); }
check(count($session['membersubscriptionmassaction']) === 5, 'bounded runs');
check($session['unrelated'] === array('keep' => true), 'other namespaces preserved');
$token = msmCreateRun($session, array(1), 11, 1, 1001);
$before = $session;
rejects(static function () use (&$session, $token) { msmCancelRun($session, $token, 12, 1, 1002); }, 'foreign cancel');
check($session === $before, 'foreign cancel non-mutating');
msmCancelRun($session, $token, 11, 1, 1002);
rejects(static function () use ($session, $token) { msmReadRun($session, $token, 11, 1, 1002); }, 'cancel removes only own run');
check(msmValidCsrf('secret', array('token' => 'secret')), 'CSRF valid');
foreach (array(null, '', array('secret'), 'wrong') as $bad) { check(!msmValidCsrf($bad, array('token' => 'secret')), 'CSRF denied'); }
$_GET['backtopage'] = 'https://example.org/'; $_POST['url'] = '//example.org/';
check(msmListUrl() === '/erp/adherents/list.php', 'redirect independent of user input');
check($hook->addMoreMassActions(array('currentcontext' => 'memberlist'), $object, $action) === 0, 'append hook return');
check(strpos($hook->resprints, ActionsMemberSubscriptionMassaction::ACTION) !== false, 'own option');
$hook->addMoreMassActions(array('currentcontext' => 'invoicecard'), $object, $action);
check($hook->resprints === '', 'no other context');
$disabled = array('membersubscriptionmassaction');
$hook->addMoreMassActions(array('currentcontext' => 'memberlist'), $object, $action);
check($hook->resprints === '', 'disabled hides option'); $disabled = array();
check($hook->doMassActions(array('currentcontext' => 'memberlist', 'massaction' => 'createsubscription'), $object, $action) === 0, 'core action untouched');
$_SESSION = array('token' => 'secret'); $_SERVER['REQUEST_METHOD'] = 'POST';
$params = array('currentcontext' => 'memberlist', 'massaction' => ActionsMemberSubscriptionMassaction::ACTION, 'toselect' => array(1));
foreach (array(array(), array('confirmmassaction' => 'Confirm', 'token' => 'wrong')) as $post) {
	$_POST = $post;
	rejects(static function () use ($hook, $params, &$object, &$action) { $hook->doMassActions($params, $object, $action); }, 'entry rejects missing confirm/CSRF');
}
$_POST = array('confirmmassaction' => 'Confirm', 'token' => 'secret', 'toselect' => array('1x'));
check($hook->doMassActions($params, $object, $action) === -1, 'raw coercion attack rejected');
check(!isset($_SESSION['membersubscriptionmassaction']), 'invalid selection stores no run');
$_POST['toselect'] = array('2');
check($hook->doMassActions($params, $object, $action) === -1, 'hook/request selection mismatch');
$db = new SelectionDatabaseTripwire();
$hook = new ActionsMemberSubscriptionMassaction($db);
$_SESSION = selectionSession();
$conf->global = (object) array(MSM_BATCH_LIMIT_SETTING => '2');
$post = array('confirmmassaction' => 'Confirm', 'token' => 'trusted-csrf');
foreach (array(
	array(null, array(1)), array(array(), array()), array('1', array(1)), array(array(array(1), '2'), array(1, 2)),
	array(array('1', '1'), array(1, 2)), array(array((string) PHP_INT_MAX.'0'), array(1)),
	array(array('1','2'), array(2, 1)), array(array('1','2'), array(1, 3)),
	array(array('1','2'), null), array(array('1','2'), array(1, 2, 'invalid')),
) as [$raw, $hookIds]) {
	$_POST = $post;
	if ($raw !== null) { $_POST['toselect'] = $raw; }
	$params['toselect'] = $hookIds;
	check($hook->doMassActions($params, $object, $action) === -1 && $hook->error === 'MSMSelectionUnavailable'
		&& $_SESSION === selectionSession() && $db->accesses === 0, 'F16-03 in-limit malformed or mismatched selection denied generically');
}
$params['toselect'] = array(1, 2, 3);
foreach (array('GET', 'unconfirmed', 'CSRF', 'denied', 'external', 'disabled', 'other action', 'other context') as $gate) {
	$input = $params;
	$_SERVER['REQUEST_METHOD'] = $gate === 'GET' ? 'GET' : 'POST';
	$_POST = $post + array('toselect' => array('1','2','3'));
	if ($gate === 'unconfirmed') { unset($_POST['confirmmassaction']); }
	if ($gate === 'CSRF') { $_POST['token'] = 'bad'; }
	$user->create = $gate !== 'denied';
	$user->socid = $gate === 'external' ? 8 : 0;
	$disabled = $gate === 'disabled' ? array('membersubscriptionmassaction') : array();
	if ($gate === 'other action') { $input['massaction'] = 'createsubscription'; }
	if ($gate === 'other context') { $input['currentcontext'] = 'invoicecard'; }
	try { $ret = $hook->doMassActions($input, $object, $action); }
	catch (RuntimeException $error) { $ret = $error->getMessage(); }
	check($ret === (strpos($gate, 'other ') === 0 ? 0 : 'Forbidden')
		&& $_SESSION === selectionSession() && $db->accesses === 0, 'F16-03 existing gate precedes count notice '.$gate);
}
$user->create = true; $user->socid = 0; $disabled = array();
$conf->global = new stdClass();
$descriptor = new modMemberSubscriptionMassaction(null);
check($descriptor->name === 'MemberSubscriptionMassaction', 'descriptor name');
check($descriptor->numero === 230900, 'reserved module ID');
check($descriptor->const_name === 'MAIN_MODULE_MEMBERSUBSCRIPTIONMASSACTION'
	&& $descriptor->rights === array() && $descriptor->dirs === array(), 'stable activation constant and no module grants or directories');
check($descriptor->module_parts['hooks'] === array('memberlist'), 'narrow hook registration');
check($descriptor->need_dolibarr_version === array(21, 0, 0), 'primary version');
check($descriptor->depends === array('modAdherent'), 'member dependency');
check($descriptor->rights_class === 'membersubscriptionmassaction', 'rights namespace');
check($descriptor->init() === 1 && $descriptor->remove() === 1, 'no custom lifecycle SQL');
foreach (array('core/modules/modMemberSubscriptionMassaction.class.php', 'class/actions_membersubscriptionmassaction.class.php', 'lib/membersubscriptionmassaction.lib.php', 'subscription.php', 'COPYING', 'README.md', 'CONTRIBUTING.md', 'CHANGELOG.md', 'composer.json', '.github/workflows/ci.yml') as $file) {
	check(is_file(__DIR__.'/../../'.$file), 'structure '.$file);
}
/** Read the native key=value catalog and retain its ordered format signatures. */
function parseModuleCatalog($content)
{
	if (strncmp($content, "\xEF\xBB\xBF", 3) === 0 || preg_match('//u', $content) !== 1) {
		throw new InvalidArgumentException('encoding');
	}
	$entries = array();
	$signatures = array();
	foreach (preg_split('/\r\n|\n|\r/', $content) as $line) {
		if (trim($line) === '' || $line[0] === '#') { continue; }
		if (!preg_match('/^([A-Za-z][A-Za-z0-9_]*)=(.*)$/D', $line, $parts) || trim($parts[2]) === '') {
			throw new InvalidArgumentException('definition');
		}
		list(, $key, $value) = $parts;
		if (isset($entries[$key])) { throw new InvalidArgumentException('duplicate: '.$key); }
		preg_match_all('/%.?/', $value, $formats);
		if (array_diff($formats[0], array('%s', '%%'))) { throw new InvalidArgumentException('format: '.$key); }
		$signatures[$key] = $formats[0];
		$entries[$key] = $value;
	}
	ksort($signatures);
	return array($entries, $signatures);
}

/** Account for production literals and the renderer's finite computed keys. */
function requiredModuleTranslations($root)
{
	$tokens = array();
	$paths = array($root.'/subscription.php');
	foreach (array('admin', 'class', 'core', 'lib') as $directory) {
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS)) as $file) {
			if ($file->isFile() && $file->getExtension() === 'php') { $paths[] = $file->getPathname(); }
		}
	}
	foreach ($paths as $path) {
		foreach (token_get_all(file_get_contents($path)) as $token) {
			if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING
				&& preg_match('/^(?:MSM|SubscriptionBulk)[A-Za-z0-9_]+$/D', $key = substr($token[1], 1, -1))) {
				$tokens[$key] = true; // Includes propagated notices and preserved reason-code contracts.
			}
		}
	}
	$families = array(
		'MSMProfile' => array('CoreGuarded', 'EnhancedMySQL', 'MariaDBSnapshot', 'PostgreSQLGuarded'),
		'MSMProfileCheck' => array('Met', 'Unsuitable', 'Unverified'),
		'MSMStatus_' => array('success', 'skipped', 'failed', 'unknown', 'not_processed'),
		'MSMMail_' => array('not_selected', 'transport', 'hook', 'failed', 'missing', 'disabled', 'denied', 'unknown', 'attachment_missing', 'not_processed'),
		'MSMAttachment_' => array('verified_for_transport', 'verified_before_hook', 'missing', 'not_sent', 'not_selected', 'not_required', 'not_processed', 'unknown'),
		'MSMCompletion_' => array('nonterminal_acknowledged', 'terminal_acknowledged', 'unknown'),
	);
	foreach ($families as $prefix => $suffixes) {
		check(isset($tokens[$prefix]), 'production translation family '.$prefix);
		unset($tokens[$prefix]);
		foreach ($suffixes as $suffix) { $tokens[$prefix.$suffix] = true; }
	}
	unset($tokens['MSMMailUnknown']); // Internal exception mapped to MSMMail_unknown.
	$tokens['ModuleMemberSubscriptionMassactionName'] = true; // DolibarrModules::getName().
	return array_keys($tokens);
}

function validateModuleCatalogs(array $catalogs, array $required)
{
	$reference = null;
	foreach ($catalogs as $catalog) {
		[$entries, $signatures] = parseModuleCatalog($catalog);
		$missing = array_diff($required, array_keys($entries));
		$orphaned = array_diff(array_keys($entries), $required);
		if ($missing) { throw new InvalidArgumentException('missing: '.implode(', ', $missing)); }
		if ($orphaned) { throw new InvalidArgumentException('orphaned: '.implode(', ', $orphaned)); }
		if ($reference !== null && $signatures !== $reference) { throw new InvalidArgumentException('placeholder parity'); }
		if (preg_match_all('/\{[^{}]+\}/', $entries['SubscriptionBulkDescriptionHelp'], $tokens) !== 3
			|| $tokens[0] !== array('{Member type}', '{Start date}', '{End date}')) {
			throw new InvalidArgumentException('template tokens');
		}
		$reference = $signatures;
	}
	return count($reference);
}

$catalogs = array();
foreach (array('en_US', 'de_DE', 'fr_FR') as $locale) {
	$catalogs[$locale] = file_get_contents(__DIR__.'/../../langs/'.$locale.'/membersubscriptionmassaction.lang');
}
$required = requiredModuleTranslations(dirname(__DIR__, 2));
foreach (array('de_DE'=>'Beiträge gesammelt verarbeiten', 'en_US'=>'Bulk process subscriptions',
	'fr_FR'=>'Traitement groupé des cotisations') as $locale => $label) {
	check(preg_match('/^MSMAction=(.+)$/mu', $catalogs[$locale], $entry) === 1 && $entry[1] === $label,
		'Issue119 exact UTF-8 action label '.$locale);
}
$catalogCount = validateModuleCatalogs($catalogs, $required);
check($catalogCount > 0, 'DE/EN/FR catalog parity and production references');
$negativeCatalogs = array(
	'missing: MSMSessionFailure' => array_map(static function ($source) { return preg_replace('/^MSMSessionFailure=.*\n/m', '', $source); }, $catalogs),
	'orphaned: MSMOrphanFixture' => array_map(static function ($source) { return $source."\nMSMOrphanFixture=Orphan\n"; }, $catalogs),
	'duplicate: MSMTitle' => array_replace($catalogs, array('fr_FR' => $catalogs['fr_FR']."\nMSMTitle=Duplicate\n")),
	'definition' => array_replace($catalogs, array('fr_FR' => $catalogs['fr_FR']."\nBroken definition\n")),
	'placeholder parity' => array_replace($catalogs, array('fr_FR' => preg_replace('/(%s)/', '', $catalogs['fr_FR'], 1))),
	'encoding' => array_replace($catalogs, array('fr_FR' => "\xEF\xBB\xBF".$catalogs['fr_FR'])),
	'template tokens' => array_replace($catalogs, array('fr_FR' => str_replace('{Member type}', '{Type d’adhérent}', $catalogs['fr_FR']))),
);
foreach ($negativeCatalogs as $expected => $fixture) {
	$failure = '';
	try { validateModuleCatalogs($fixture, $required); } catch (InvalidArgumentException $error) { $failure = $error->getMessage(); }
	check($failure === $expected, 'catalog regression '.$expected);
}
echo "DE/EN/FR catalog validation passed ($catalogCount keys each, ".count($negativeCatalogs)." negative fixtures).\n";
require_once __DIR__.'/../../class/corecompatibility.class.php';
foreach (array('21.0.0', '22.0.0', '22.0.5', '23.0.4', '24.0.0', '24.0.1', '24.0.2', '24.0.3', '24.0.99', '25.0.0-alpha', '99.0.0') as $version) {
	check(is_array(MsmCoreCompatibility::profile($version)), 'open admission '.$version);
}
foreach (array(22 => 5, 23 => 4, 24 => 3) as $major => $lastPatch) {
	for ($patch = 0; $patch <= $lastPatch; $patch++) {
		$version = $major.'.0.'.$patch;
		check(MsmCoreCompatibility::profile($version)['latest_end'] === ($major === 24 && $patch >= 2), 'P1 historical R16 contract '.$version);
	}
}
foreach (array('21.0.0', '22.0.6', '23.0.5', '23.1.0', '24.0.4', '25.0.0', '99.0.0', '24.0.2-rc1') as $version) {
	check(MsmCoreCompatibility::profile($version)['latest_end'] === null, 'unverified R16 uses observer '.$version);
}
check(MsmCoreCompatibility::profile('24.0.1')['latest_end'] === false, 'pre-boundary Core expectation');
check(MsmCoreCompatibility::profile('24.0.2')['latest_end'] === true, 'R16 boundary');
check(MsmCoreCompatibility::profile('99.0.0')['latest_end'] === null, 'future uses observer, not guessed semantics');
foreach (array('', '20.9.9', 'garbage') as $version) {
	rejects(static function () use ($version) { MsmCoreCompatibility::profile($version); }, 'invalid/below-minimum version '.$version);
}
$modelsRoot = sys_get_temp_dir().'/msm-model-capability-'.bin2hex(random_bytes(8));
mkdir($modelsRoot.'/core/modules/facture/doc', 0700, true);
try {
	rejects(static function () use ($modelsRoot) { MsmCoreCompatibility::defaultPdf($modelsRoot); }, 'missing Core PDF models rejected');
	file_put_contents($modelsRoot.'/core/modules/facture/doc/pdf_sponge.modules.php', '<?php');
	check(MsmCoreCompatibility::defaultPdf($modelsRoot) === 'sponge', 'available sponge fallback without version restriction');
	file_put_contents($modelsRoot.'/core/modules/facture/doc/pdf_crabe.modules.php', '<?php');
	check(MsmCoreCompatibility::defaultPdf($modelsRoot) === 'crabe', 'available historical fallback preserved');
} finally {
	foreach (array('crabe', 'sponge') as $model) { $path = $modelsRoot.'/core/modules/facture/doc/pdf_'.$model.'.modules.php'; if (is_file($path)) { unlink($path); } }
	foreach (array('/core/modules/facture/doc', '/core/modules/facture', '/core/modules', '/core', '') as $dir) { rmdir($modelsRoot.$dir); }
}
class UnsupportedCoreContract { private function hidden() {} public function required($a, $b) {} }
foreach (array(array('missing' => 0), array('hidden' => 0), array('required' => 1)) as $calls) {
	rejects(static function () use ($calls) { MsmCoreCompatibility::methods(new UnsupportedCoreContract(), $calls); }, 'objective callable mismatch');
}
class FinalEndContract { final public function update_end_date($user) {} }
class TypedEndContract { public function update_end_date($user): int { return 1; } }
foreach (array('FinalEndContract', 'TypedEndContract') as $class) {
	rejects(static function () use ($class) { MsmCoreCompatibility::extension($class, 'update_end_date', 1, 1); }, 'incompatible observer rejected before declaration');
}
/** Run each signature probe in a fresh PHP process. */
function inheritanceProbe($declarations, $entry, $checks, $marker, $label)
{
	$probe = 'define("DOL_DOCUMENT_ROOT", '.var_export(DOL_DOCUMENT_ROOT, true).');'
		.'define("DOL_VERSION", "99.0.0");'.$declarations
		.'$entry = '.var_export(realpath(__DIR__.'/../../class/'.$entry), true).';'.$checks;
	$command = escapeshellarg(PHP_BINARY).' -d display_errors=stderr -d error_reporting=-1 -r '.escapeshellarg($probe).' 2>&1';
	exec($command, $output, $exit);
	check($exit === 0 && $output === array($marker), $label.' exit='.$exit.' '.implode(' ', $output));
}

$hookChecks = <<<'PHP'
require $entry;
$hook = new ActionsMemberSubscriptionMassaction(null);
$object = null;
$action = '';
if (get_class($hook) !== 'ActionsMemberSubscriptionMassaction') { exit(3); }
if (is_subclass_of($hook, 'CommonHookActions')) {
	foreach (array('addMoreMassActions' => array(4, 3), 'doMassActions' => array(4, 3), 'doActions' => array(4, 3),
		'printFieldPreListTitle' => array(4, 3), '__construct' => array(1, 1)) as $method => list($total, $required)) {
		$r = new ReflectionMethod($hook, $method);
		if ($r->getNumberOfParameters() !== $total || $r->getNumberOfRequiredParameters() !== $required
			|| ($total === 4 && (!$r->getParameters()[1]->isPassedByReference() || !$r->getParameters()[2]->isPassedByReference()))) { exit(4); }
	}
	echo "hook: inherited\n";
} else {
	$code = 'MSMCoreContractUnsupported';
	if ($hook->error !== $code || $hook->errors !== array($code)
		|| $hook->addMoreMassActions(array('currentcontext' => 'memberlist'), $object, $action) !== 0 || $hook->resprints !== ''
		|| $hook->doMassActions(array('massaction' => 'memberSubscriptionMassactionStart'), $object, $action) !== -1
		|| $hook->doMassActions(array('massaction' => 'createsubscription'), $object, $action) !== 0) { exit(5); }
	echo "hook: controlled fallback\n";
}
PHP;
$optionalAction = '($p, &$o, &$a = null, $h = null)';
$optionalManager = '($p, &$o, &$a, $h = null)';
$requiredManager = '($p, &$o, &$a, $h)';
$hookCases = array(
	'no parent overrides' => array('abstract class CommonHookActions {}', true),
	'concrete compatible hooks' => array('class CommonHookActions {public function addMoreMassActions'.$optionalManager.' {} public function doMassActions'.$requiredManager.' {}}', true),
	'abstract compatible hooks' => array('abstract class CommonHookActions {abstract public function addMoreMassActions'.$requiredManager.'; abstract public function doMassActions'.$optionalManager.';}', true),
	'PR11-F02 abstract extra hook' => array('abstract class CommonHookActions {abstract public function addMoreMassActions'.$optionalManager.'; abstract public function doMassActions'.$optionalManager.'; abstract public function futureRequired();}', false),
	'final hook' => array('class CommonHookActions {final public function doMassActions'.$optionalManager.' {}}', false),
	'static hook' => array('class CommonHookActions {public static function doMassActions'.$optionalManager.' {}}', false),
	'reference mismatch' => array('class CommonHookActions {public function doMassActions($p, $o, &$a, $h = null) {}}', false),
	'reference return' => array('class CommonHookActions {public function &doMassActions'.$optionalManager.' {}}', false),
	'abstract required constructor' => array('abstract class CommonHookActions {abstract public function __construct($db);}', true),
	'abstract optional constructor' => array('abstract class CommonHookActions {abstract public function __construct($db = null);}', false),
	'ordinary optional constructor' => array('class CommonHookActions {public function __construct($db = null) {}}', true),
	'final constructor' => array('class CommonHookActions {final public function __construct($db = null) {}}', false),
	'optional interface prototype' => array('interface Ctor {public function __construct($db = null);} class CommonHookActions implements Ctor {public function __construct($db = null) {}}', false),
	'required interface prototype' => array('interface Ctor {public function __construct($db);} class CommonHookActions implements Ctor {public function __construct($db) {}}', true),
	'inherited optional abstract constructor prototype' => array('abstract class Ctor {abstract public function __construct($db = null);} class CommonHookActions extends Ctor {public function __construct($db = null) {}}', false),
	'relaxed concrete constructor of required abstract prototype' => array('abstract class Ctor {abstract public function __construct($db);} class ParentCtor extends Ctor {public function __construct($db = null) {}} class CommonHookActions extends ParentCtor {}', true),
	'F93-01 relaxed abstract constructor of required prototype' => array('abstract class Ctor {abstract public function __construct($db);} abstract class CommonHookActions extends Ctor {abstract public function __construct($db = null);}', true),
	'F93-01 relaxed abstract constructor with optional prototype' => array('abstract class Ctor {abstract public function __construct($db = null);} abstract class CommonHookActions extends Ctor {abstract public function __construct($db = null);}', false),
	'private optional parent method' => array('class CommonHookActions {private function doMassActions'.$optionalAction.' {}}', true),
);
foreach (array('addMoreMassActions', 'doMassActions', 'doActions', 'printFieldPreListTitle') as $method) {
	$hookCases['concrete optional action '.$method] = array('class CommonHookActions {public function '.$method.$optionalAction.' {}}', false);
	$hookCases['abstract optional action '.$method] = array('abstract class CommonHookActions {abstract public function '.$method.$optionalAction.';}', false);
}
foreach (array('doActions', 'printFieldPreListTitle') as $method) {
	$hookCases['required manager '.$method] = array('class CommonHookActions {public function '.$method.$requiredManager.' {}}', true);
	$hookCases['final lifecycle hook '.$method] = array('class CommonHookActions {final public function '.$method.$optionalManager.' {}}', false);
}
foreach ($hookCases as $label => list($declaration, $accepted)) {
	inheritanceProbe($declaration, 'actions_membersubscriptionmassaction.class.php', $hookChecks,
		$accepted ? 'hook: inherited' : 'hook: controlled fallback', $label);
}

echo "F93-01 relaxed abstract constructor prototype cases passed.\n";

$memberChecks = <<<'PHP'
try {
	require $entry;
} catch (RuntimeException $error) {
	if ($error->getMessage() !== 'MSMCoreContractUnsupported' || class_exists('MsmBookingMember', false)) { exit(3); }
	echo "member: controlled rejection\n";
	exit;
}
if (!is_subclass_of('MsmBookingMember', 'Adherent')) { exit(4); }
$method = new ReflectionMethod('MsmBookingMember', 'update_end_date');
if ($method->getNumberOfParameters() !== 1 || $method->getNumberOfRequiredParameters() !== 1) { exit(5); }
echo "member: inherited\n";
PHP;
$memberCases = array(
	'concrete member adapter' => array('class Adherent { public function update_end_date($u) {} }', true),
	'optional member update_end_date' => array('class Adherent { public function update_end_date($u = null) {} }', false),
	'PR11-F02 abstract member obligation' => array('abstract class Adherent { public function update_end_date($u) {} abstract public function futureRequired(); }', false),
	'abstract update_end_date is not callable' => array('abstract class Adherent { abstract public function update_end_date($u); }', false),
);
foreach ($memberCases as $label => list($declaration, $accepted)) {
	inheritanceProbe($declaration, 'bookingmember.class.php', $memberChecks,
		$accepted ? 'member: inherited' : 'member: controlled rejection', $label);
}

$bookingProbe = <<<'PHP'
function isModEnabled($name) { return $name === 'member'; }
function forbiddenEffect() { $GLOBALS['effects']++; throw new LogicException('Unexpected profile, transaction or business call'); }
class Adherent
{
	public function subscription($a, $b, $c, $d, $e, $f, $g, $h, $i, $j) { forbiddenEffect(); }
	public function fetch($a, $b, $c, $d, $e, $f) { forbiddenEffect(); }
	public function update_end_date($user = null) { forbiddenEffect(); }
}
PHP;
$bookingChecks = <<<'PHP'
require $entry;
$effects = 0;
$db = new class {
	public $transaction_opened = 0;
	public function begin() { forbiddenEffect(); }
	public function commit() { forbiddenEffect(); }
	public function rollback() { forbiddenEffect(); }
	public function query($sql) { forbiddenEffect(); }
	public function prefix() { forbiddenEffect(); }
	public function escape($value) { forbiddenEffect(); }
	public function idate($date) { forbiddenEffect(); }
	public function plimit($limit) { forbiddenEffect(); }
	public function fetch_object($result) { forbiddenEffect(); }
	public function free($result) { forbiddenEffect(); }
};
$service = new class($db) extends MsmBookingService {
	protected function profiles() { forbiddenEffect(); }
};
$user = new class {
	public function hasRight($module, $right, $sub = '') { return true; }
};
$result = $service->book(1, array(), array('invoice' => false), $user, false);
if ($result['status'] !== 'failed' || $result['message'] !== 'MSMCoreContractUnsupported'
	|| $result['diagnostic']['stage'] !== 'preflight' || $effects !== 0 || class_exists('MsmBookingMember', false)) { exit(3); }
echo "booking: controlled preflight rejection\n";
PHP;
inheritanceProbe($bookingProbe, 'booking.class.php', $bookingChecks, 'booking: controlled preflight rejection',
	'optional member end-date method rejected before profile or transaction admission');
echo "PR11-F03 required-parameter inheritance and booking preflight passed.\n";
require_once __DIR__.'/../../class/booking.class.php';
$untouched = new class {
	public $transaction_opened = 0; public $calls = 0;
	public function query($sql) { $this->calls++; throw new LogicException('Unexpected database access'); }
};
$result = (new MsmBookingService($untouched))->book(1, array(), array('invoice' => false), $user, false);
check($result['status'] === 'failed' && $result['message'] === 'MSMCoreContractUnsupported', 'future Core missing DB contract rejected');
check($untouched->calls === 0, 'capability check performs no database access');
echo $passed." assertions passed (synthetic contracts; no Dolibarr runtime).\n";

foreach (array(null, '', 'bad', '1.5', '1e2', '-2', '0', 0, -1, true, array(), (string) PHP_INT_MAX.'0') as $bad) {
	$conf->global = (object) array('MEMBERSUBSCRIPTIONMASSACTION_MAX_MEMBERS_PER_BATCH' => $bad);
	check(msmBatchLimit() === 100, 'Issue8 invalid module value defaults to100');
}
foreach (array(1,25,100,150,1000) as $max) {
	$conf->global = (object) array('MEMBERSUBSCRIPTIONMASSACTION_MAX_MEMBERS_PER_BATCH' => (string)$max);
	check(msmBatchLimit() === $max, 'Issue8 configured boundary');
	foreach (array($max-1,$max) as $n) { msmRequireBatchSize(array_slice(range(1,$max), 0, $n)); check(true,'Issue8 within boundary'); }
	rejects(static function () use ($max) { msmRequireBatchSize(range(1,$max+1)); }, 'Issue8 boundary exceeded');
}
$conf->global = (object) array('MEMBERSUBSCRIPTIONMASSACTION_MAX_MEMBERS_PER_BATCH'=>'150','MAIN_LIMIT_FOR_MASS_ACTIONS'=>'25');
check(msmBatchLimit()===25,'Issue8 global minimum');
function probeSelectionEntry(array $scenario, $successful)
{
	$command = escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' selection-entry '.escapeshellarg(json_encode($scenario));
	if ($successful) {
		$command = 'python3 '.escapeshellarg(__DIR__.'/../fixtures/mysql-wire.py').' '.$command;
	}
	exec($command, $output, $exit);
	$result = json_decode(implode("\n", $output), true);
	check($exit === 0 && is_array($result), 'F16-03 production hook exits after redirect');
	check($result['status'] === 303 && $result['path'] === array('/membersubscriptionmassaction/subscription.php', 1),
		'F16-03 CLI 303 and fixed route');
	return $result;
}
$coreSetting = 'MAIN_LIMIT_FOR_MASS_ACTIONS';
foreach (array(
	array(2, array()), array(99, array()), array(100, array()),
	array(25, array(MSM_BATCH_LIMIT_SETTING => '25')),
	array(150, array(MSM_BATCH_LIMIT_SETTING => '150')),
	array(12, array(MSM_BATCH_LIMIT_SETTING => '150', $coreSetting => '12')),
) as [$size, $settings]) {
	$ids = range(5000 + $size - 1, 5000);
	$observed = probeSelectionEntry(array('settings' => $settings, 'raw' => array_map('strval', $ids), 'hook' => $ids), true);
	$session = $observed['session'];
	$runs = array_diff_key($session['membersubscriptionmassaction'], selectionSession()['membersubscriptionmassaction']);
	$token = key($runs);
	check(count($runs) === 1 && preg_match('/^[a-f0-9]{32}$/D', $token) === 1
		&& msmReadRun($session, $token, 11, 1, 1000) === array('owner' => 11, 'entity' => 1, 'expires' => 1900, 'ids' => $ids)
		&& $observed['fetches'] === $ids, 'F16-03 permitted boundary preserves order through member checks and run creation');
	unset($session['membersubscriptionmassaction'][$token]);
	check($session === selectionSession(), 'F16-03 successful selection preserves previous runs and unrelated state');
}
foreach (array(
	array(101, array()), array(26, array(MSM_BATCH_LIMIT_SETTING => '25')),
	array(151, array(MSM_BATCH_LIMIT_SETTING => '150')),
	array(13, array(MSM_BATCH_LIMIT_SETTING => '150', $coreSetting => '12')),
	array(101, array(MSM_BATCH_LIMIT_SETTING => 'invalid', $coreSetting => null)),
	array(1001, array(MSM_BATCH_LIMIT_SETTING => '2000', $coreSetting => '2000')),
	array(1, array($coreSetting => '0')), array(1, array($coreSetting => 'invalid')),
) as [$size, $settings]) {
	$raw = range(5000, 5000 + $size - 1);
	$scenario = array('settings' => $settings, 'raw' => $raw, 'hook' => $raw);
	$observed = probeSelectionEntry($scenario, false);
	$session = $observed['session'];
	$notice = $session['msm_batch_limit'];
	unset($session['msm_batch_limit']);
	check($session === selectionSession() && $observed['db_accesses'] === 0 && $observed['fetches'] === array()
		&& preg_match('/^[a-f0-9]{32}$/D', $notice['token']) === 1
		&& $notice === array('token' => $notice['token'], 'count' => $size, 'owner' => 11, 'entity' => 1, 'expires' => 1900),
		'F16-03 oversized entry writes only count-bound notice before database or member access');
}
// Regression oracle: the old hook refused this POST before producing a batch-limit notice.
$oversized = array('settings' => array(MSM_BATCH_LIMIT_SETTING => '2'), 'raw' => array(array('nested', 'extra'), '7', '7'));
foreach (array(array(), array('hook' => array(999)), array('hook' => 'bad')) as $hookInput) {
	$observed = probeSelectionEntry($oversized + $hookInput, false);
	$notice = $observed['session']['msm_batch_limit'];
	check($notice['count'] === 3 && $observed['db_accesses'] === 0 && !$observed['fetches'],
		'F16-03 malformed oversized selection takes precedence over normalization and hook mismatch');
	unset($observed['session']['msm_batch_limit']);
	check($observed['session'] === selectionSession(), 'F16-03 malformed oversized selection preserves prior session state');
}
$hookSource = file_get_contents(__DIR__.'/../../class/actions_membersubscriptionmassaction.class.php');
check(strpos($hookSource, "'?batchlimit='.\$notice, true, 303") !== false, 'F16-03 fixed Location suffix and opaque notice token');
foreach (array('1001', (string) PHP_INT_MAX) as $legacy) {
	$conf->global = (object) array(MSM_BATCH_LIMIT_SETTING => $legacy, 'MAIN_LIMIT_FOR_MASS_ACTIONS' => '2500');
	check(msmBatchLimit() === 1000 && msmBatchLimits()['configured'] === (int) $legacy, 'Issue67 cap without rewriting legacy configuration');
	check($conf->global->{MSM_BATCH_LIMIT_SETTING} === $legacy, 'Issue67 resolution leaves stored representation alone');
}
$conf->global = (object) array(MSM_BATCH_LIMIT_SETTING => '000025');
check(msmBatchLimit() === 25 && msmBatchLimits()['core'] === 1000, 'Issue67 positive decimals and missing Core fallback');
foreach (array('', 'bad', '-1', '0', (string) PHP_INT_MAX.'0') as $coreLimit) {
	$conf->global->MAIN_LIMIT_FOR_MASS_ACTIONS = $coreLimit;
	check(msmBatchLimit() === 0, 'Issue67 explicit invalid Core limit fails closed');
}
foreach (array('' => '100', '0001' => '1', '0100' => '100', '01000' => '1000') as $input => $expected) {
	check(msmSubmittedBatchLimit($input) === $expected, 'Issue67 canonical submitted value');
}
foreach (array(null, 100, array(), '1001', '0', '-1', '1.5', '1e2', ' 1', "1\n", (string) PHP_INT_MAX.'0') as $bad) {
	rejects(static function () use ($bad) { msmSubmittedBatchLimit($bad); }, 'Issue67 invalid submitted value');
}
echo "Issue8/67 limit and early-hook contracts passed.\n";

$conf->global=(object)array('MAIN_LIMIT_FOR_MASS_ACTIONS'=>'0');
check(msmBatchLimit()===0,'Issue8 configured global zero fails closed');
