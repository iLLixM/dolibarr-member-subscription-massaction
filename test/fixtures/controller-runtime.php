<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--fixture' || empty($argv[2])) { exit(77); }
// Synthetic bootstrap/admission/services; execute the actual controller body, not
// a rewritten flow. Native PHP sessions persist between isolated CLI requests.
ob_start();
$spec = json_decode(file_get_contents($argv[2]), true);
$repo = $spec['source'] ?? dirname(__DIR__, 2);
if ($spec['case'] === 'retention') {
	define('DOL_DOCUMENT_ROOT', getenv('DOLIBARR_TEST_ROOT').'/htdocs');
	define('DOL_URL_ROOT', '');
	define('MAIN_DB_PREFIX', 'test_');
	if (is_file(DOL_DOCUMENT_ROOT.'/version.inc.php')) {
		require DOL_DOCUMENT_ROOT.'/version.inc.php';
	} else {
		preg_match("/define\('DOL_VERSION', '([^']+)'\)/", file_get_contents(DOL_DOCUMENT_ROOT.'/filefunc.inc.php'), $coreVersion);
		define('DOL_VERSION', $coreVersion[1]);
	}
	require DOL_DOCUMENT_ROOT.'/core/lib/functions.lib.php';
	require DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
	require DOL_DOCUMENT_ROOT.'/core/class/translate.class.php';
	require DOL_DOCUMENT_ROOT.'/core/db/mysqli.class.php';
	// Supply the numeric precision strings normally loaded from Core configuration.
	$precision = (object) array('MAIN_MAX_DECIMALS_UNIT'=>'2','MAIN_MAX_DECIMALS_TOT'=>'2','MAIN_MAX_DECIMALS_SHOWN'=>'2');
	$conf = (object) array('entity'=>1,'global'=>$precision,'modules'=>array('member'=>1),'cache'=>array(),
		'currency'=>'EUR','format_date_short'=>'%m/%d/%Y');
	class PreviewUser
	{
		public $id = 1;
		public $socid = 0;
		public $denied = array();
		public function hasRight(...$parts) { return !in_array(implode('.', $parts), $this->denied, true); }
	}
	class BookingDatabase extends DoliDBMysqli
	{
		public function __construct() {}
		public function begin($textinlog = '') { throw new RuntimeException('Unexpected fixture BEGIN'); }
		public function query($sql, $usesavepoint = 0, $type = 'auto', $result_mode = 0) { throw new RuntimeException('Unexpected fixture SQL'); }
	}
} else {
	require __DIR__.'/booking.php';
}
ob_clean();
$key = str_repeat('a', 32); $events = array(); $bookCalls = 0; $bookMembers = array(); $checkpointWrites = array();
function f28Now() { return $GLOBALS['spec']['now'] ?? dol_now(); }
ini_set('session.use_cookies', '0'); session_cache_limiter(''); session_save_path($spec['directory']);
session_id('f28'.substr(hash('sha256',$spec['directory']),0,32));
if (!empty($spec['foreign_session'])) { session_id('f28foreign'.substr(hash('sha256',$spec['directory']),0,24)); }
$originalId = session_id();
if ($spec['case'] === 'session') { session_set_save_handler(new SessionHandler(), false); }
if (!empty($spec['write_failure'])) {
	session_set_save_handler(new class extends SessionHandler {
		public function write($id, $data): bool
		{
			$phase = $_SESSION['msm_previews'][$GLOBALS['key']]['phase'] ?? null;
			return $GLOBALS['spec']['write_failure'] === 'final' && $phase !== 'done' && parent::write($id, $data);
		}
	}, false);
}
session_start();
class F28Profiles
{
	public $name;
	public function current() { return array('family' => array('MariaDBSnapshot'=>'mariadb','PostgreSQLGuarded'=>'postgresql')[$this->name] ?? 'mysql', 'profile' => $this->name, 'revision' => str_repeat('b',64), 'features' => array('booking'=>true,'invoice'=>true,'autocreate'=>true,'sendmail'=>true), 'reason'=>''); }
	public function binding($c,$user,$rev) { return array('family'=>$c['family'],'profile'=>$c['profile'],'revision'=>$c['revision'],'features'=>$c['features'],'owner'=>1,'entity'=>1,'confirmation_revision'=>$rev); }
	public function admit(...$args) { $GLOBALS['events'][] = 'admission_spy'; return $this->current(); }
}
class F28Database extends BookingDatabase
{
	public function begin($textinlog = '') { $GLOBALS['events'][] = 'db_begin_spy'; return parent::begin(); }
	public function close() { $GLOBALS['events'][] = 'db_close_spy'; }
}
class F28Observer { public function beforeBegin() { return array('state'=>'IDLE','fresh'=>true); } }
class F28Service
{
	public function coreGuardedReadiness() { $GLOBALS['events'][] = 'core_guarded_readiness_spy'; }
	public function postgreSQLReadiness()
	{
		$GLOBALS['events'][] = 'postgresql_readiness_spy';
		if ($GLOBALS['spec']['case'] === 'retention') { return; }
		throw new RuntimeException('MSMPostgreSQLDurability');
	}
	public function checkTables(...$args)
	{
		$GLOBALS['events'][] = 'tables_spy';
		if (isset($GLOBALS['spec']['readiness_time'])) {
			$GLOBALS['spec']['now'] = $GLOBALS['spec']['readiness_time'];
		}
	}
	public function requireIsolatedMailContinuation() { $GLOBALS['events'][] = 'adr08a_context'; }
	public function book(...$args) {
		$GLOBALS['bookCalls']++; $GLOBALS['events'][] = 'book_possible_DML_spy';
		if ($GLOBALS['spec']['case'] === 'after_dml') { throw new RuntimeException('Synthetic error after possible business DML'); }
		if ($GLOBALS['spec']['case'] === 'retention') { return f28RetentionBook(...$args); }
		return array('status'=>'success','message'=>'MSMBooked','id'=>7,'amount'=>12,'mail'=>'not_selected','stop'=>false,'_member'=>new stdClass());
	}
}
class F28Languages extends Translate
{
	public $labels;
	public function __construct($root) {
		parent::__construct(DOL_DOCUMENT_ROOT, $GLOBALS['conf']); $this->setDefaultLang('en_US');
		$this->labels = array(); foreach (file($root.'/langs/en_US/membersubscriptionmassaction.lang',FILE_IGNORE_NEW_LINES) as $line) {
			if ($line !== '' && $line[0] !== '#' && strpos($line,'=') !== false) { list($k,$v)=explode('=',$line,2); $this->labels[$k]=$v; }
		}
	}
	public function trans($key, $param1 = '', $param2 = '', $param3 = '', $param4 = '', $maxsize = 0)
	{
		return $this->labels[$key] ?? parent::trans($key, $param1, $param2, $param3, $param4, $maxsize);
	}

	public function transnoentities($key, $param1 = '', $param2 = '', $param3 = '', $param4 = '', $param5 = '')
	{
		return $this->labels[$key] ?? parent::transnoentities($key, $param1, $param2, $param3, $param4, $param5);
	}
}
if (!function_exists('restrictedArea')) { function restrictedArea(...$args) { return 1; } }
if (!function_exists('getEntity')) { function getEntity(...$args) { return '1'; } }
function f28Header($value,$replace=true,$code=0) {
	$GLOBALS['events'][] = strpos($value,'Location:')===0 ? 'redirect:'.$code : 'header';
	if (strpos($value, 'Location:') === 0) { $GLOBALS['location'] = substr($value, 9); }
}
function f28Accessforbidden(...$args) { $GLOBALS['events'][] = 'forbidden'; $GLOBALS['denial'] = $args[0] ?? ''; exit; }
function f28LlxHeader(...$args) {}
function f28LlxFooter(...$args) {}
function f28Title(...$args) { return ''; }
function f28Close() {
	$progress = $_SESSION['msm_previews'][$GLOBALS['key']]['results'][1]['status'] ?? null;
	$r = function_exists('msmWriteBookingSession') ? msmWriteBookingSession() : session_write_close();
	$GLOBALS['events'][] = 'session_closed';
	if (isset($GLOBALS['spec']['after_consumption'])) {
		$GLOBALS['spec']['now'] = $GLOBALS['spec']['after_consumption'];
		unset($GLOBALS['spec']['after_consumption']);
	}
	if ($progress === 'success' && isset($GLOBALS['spec']['after_progress'])) {
		$GLOBALS['spec']['now'] = $GLOBALS['spec']['after_progress'];
		unset($GLOBALS['spec']['after_progress']);
	}
	if ($GLOBALS['spec']['case']==='binding' && empty($GLOBALS['bindingInjected'])) { session_id('f28changedbinding'); $GLOBALS['bindingInjected']=true; }
	return $r;
}
function f28RetentionBook($id, $row, $options, $actor, $overlap, $checkpoint = null)
{
	global $spec;
	$GLOBALS['bookMembers'][] = $id;
	if ($checkpoint !== null) {
		$checkpoint->requireProcessing($id, $row['_profile'], $actor, $row, $options);
		if (!empty($spec['adr08a'])) {
			$checkpoint->bindMailRecipient($id, f28SyntheticMember($id), $row);
		}
	}
	foreach ($spec['reads'][$id] ?? array() as $time) {
		$request = array('method' => 'GET', 'now' => $time) + array_intersect_key($spec, array_flip(array('case','directory','profile','source')));
		$file = $spec['directory'].'/concurrent-read.json';
		file_put_contents($file, json_encode($request));
		exec(escapeshellarg(PHP_BINARY).' -d xdebug.mode=off '.escapeshellarg(__FILE__).' --fixture '.escapeshellarg($file), $lines, $code);
		if ($code !== 0 || !is_array($observed = json_decode(implode("\n", $lines), true))) { throw new RuntimeException('Result observation failed'); }
		$GLOBALS['retentionReads'][] = $observed;
		$lines = array();
	}
	if (isset($spec['book_times'][$id])) { $spec['now'] = $spec['book_times'][$id]; }
	if (!empty($spec['failed_progress'])) { session_save_path($spec['directory'].'/absent'); }
	$result = array('status'=>'success','message'=>'MSMBooked','id'=>7 + $id,'amount'=>12,'mail'=>'not_selected',
		'stop'=>false,'completion'=>'nonterminal_acknowledged','_member'=>(object) array('id'=>$id));
	if (!empty($spec['adr08a'])) {
		$result['_member'] = f28SyntheticMember($id);
		$result['invoice'] = array('id'=>30+$id,'entity'=>1,'member_id'=>$id,'pdf'=>'pending');
	}
	if (($spec['outcome'] ?? '') === 'terminal') { $result['completion'] = 'terminal_acknowledged'; }
	if (($spec['outcome'] ?? '') === 'failed') {
		$result = array_replace($result, array('status'=>'failed','message'=>'MSMBookingFailed','id'=>0,'rollback'=>'confirmed'));
	}
	if (($spec['outcome'] ?? '') === 'unknown') {
		$result = array_replace($result, array('status'=>'unknown','message'=>'MSMTransactionUnknown','id'=>0,'stop'=>true,'completion'=>'unknown'));
	}
	return $result;
}
function f28SyntheticMember($id)
{
	return (object) array('id'=>$id,'entity'=>1,'typeid'=>1,'email'=>'synthetic@example.invalid');
}

/** Called only at the two write sites copied from the original checkpoint.
 * Native files, locks, successful writes and readback use the real PHP handler.
 */
function f28CheckpointWrite($stage)
{
	global $spec, $key, $originalId, $checkpointWrites;
	$pending = $_SESSION['msm_previews'][$key];
	$wanted = $spec['probe_checkpoint'] ?? null;
	if ($stage !== $wanted || ($stage === 'progress' && ($pending['results'][2]['status'] ?? '') !== 'success')) {
		return session_write_close();
	}
	$path = $spec['directory'].'/sess_'.$originalId;
	$old = file_get_contents($path);
	$checkpointWrites[] = array(
		'stage'=>$stage, 'original_files_session'=>session_status() === PHP_SESSION_ACTIVE
			&& session_module_name() === 'files' && session_id() === $originalId && session_save_path() === $spec['directory'],
		'phase'=>$pending['phase'], 'revision'=>$pending['revision'], 'deadline'=>$pending['result_expires'],
		'previous_bytes_sha256'=>hash('sha256', $old), 'pending_bytes_sha256'=>hash('sha256', session_encode()),
		'fault'=>$spec['checkpoint_fault'] ?? 'none',
	);
	if (($spec['checkpoint_fault'] ?? null) === 'warning') {
		// A native PHP warning reaches the checkpoint's real error handler
		// after reopen and binding. No data are written by this injection.
		fopen($spec['directory'].'/absent/checkpoint-fault', 'rb');
		throw new LogicException('Checkpoint warning was not intercepted');
	}
	if (($spec['checkpoint_fault'] ?? null) === 'false') { return false; }
	return session_write_close();
}

if (!empty($spec['adr08a'])) {
	require_once $repo.'/class/mail.class.php';
	class F28IsolatedMail extends MsmSubscriptionMail
	{
		protected function evidenceProfile() { return $GLOBALS['f28profiles']; }
		protected function sendInternal($member, array $row, $user, $selected, $invoice, &$afterEffect, &$isolatedSmtpFailure = null)
		{
			$GLOBALS['events'][] = 'smtp_spy:'.$member->id;
			$afterEffect = true;
			if ($member->id === 1) {
				$GLOBALS['spec']['now'] = $GLOBALS['spec']['after_smtp'];
				$isolatedSmtpFailure = true;
				return 'failed';
			}
			return 'transport';
		}
	}
	class F28VerifiedPdf
	{
		public function generate(array $identity, $user)
		{
			$GLOBALS['events'][] = 'pdf_spy:'.$identity['member_id'];
			return array('status'=>'verified','message'=>'MSMPdfVerified','name'=>'SYNTHETIC.pdf',
				'size'=>32,'mtime'=>1791590400,'sha256'=>str_repeat('a',64));
		}
	}
}
$GLOBALS['f28profiles'] = new F28Profiles(); $GLOBALS['f28profiles']->name = $spec['profile'];
$GLOBALS['f28observer'] = new F28Observer(); $GLOBALS['f28service'] = new F28Service();
$user = new PreviewUser(); $db = new F28Database();
if (in_array($spec['case'], array('debugbar','debugbar-result'), true)) {
	require_once DOL_DOCUMENT_ROOT.'/debugbar/class/TraceableDB.php';
	$db = new TraceableDB($db); // Recognized Core wrapper with a nonnative driver.
} $conf->file = (object) array('dol_document_root'=>array('main'=>DOL_DOCUMENT_ROOT)); $langs = new F28Languages($repo);
$conf->modules['membersubscriptionmassaction'] = 1; $conf->modules['syslog'] = 1;
$conf->global->SYSLOG_FILE = $spec['directory'].'/synthetic.log';
require_once DOL_DOCUMENT_ROOT.'/core/modules/syslog/mod_syslog_file.php';
$conf->loghandlers = array($spec['case']==='logger' ? new stdClass() : new mod_syslog_file());
// The amount flow uses the real row resolver with an isolated business-data fixture.
function f28AmountRows($db, $user, array $state, $context)
{
	global $spec;
	foreach ($state['ids'] as $id) {
		$fixture = new PreviewFixtureService(new PreviewDatabase(), new PreviewMember());
		$fixture->type = (object) array('duration'=>'1y','label'=>'Annual','amount'=>$spec['default'] ?? '120','status'=>1,
			'subscription'=>$id !== 5 && $id !== ($spec['ineligible'] ?? 0));
		$input = $state['input'][$id] ?? array('start'=>stamp('2090-01-01'),'end'=>null,'manualend'=>false);
		$options = $state['options']; $display = null;
		$row = $fixture->previewSubscriptionWithOptions($user, $input['start'], $options['invoice'], $options['sendmail'],
			$input['manualend'] ? $input['end'] : null, false, $options['description'], $display, null, $state['amount_overrides'][$id] ?? null);
		$row['manualend'] = $input['manualend'];
		$state['rows'][$id] = $row;
	}
	return $state;
}
if ($spec['case'] === 'amount') {
	foreach (array('UNIT','TOT','SHOWN') as $precision) { $conf->global->{'MAIN_MAX_DECIMALS_'.$precision} = $spec['precision'] ?? '6'; }
	$langs->load('main');
	$user->id = $spec['actor'] ?? 1;
	$conf->entity = $spec['entity'] ?? 1;
}
if (!isset($_SESSION['msm_previews'])) {
	$initial = array('format'=>5,'owner'=>1,'entity'=>1,'expires'=>dol_now()+300,'phase'=>'confirm','revision'=>5,'ids'=>array(1),
		'options'=>array('invoice'=>false,'sendmail'=>false,'autocreate'=>false,'description'=>'Synthetic'),
		'rows'=>array(1=>array('member'=>'Synthetic','type'=>'Synthetic','amount'=>12,'description'=>'Synthetic','start'=>1,'end'=>2,'errors'=>array(),'notices'=>array(),'overlaps'=>array(),'quantity'=>1,'unit'=>'y')));
	if ($spec['case'] === 'amount') {
		$initial['ids'] = range(1,5);
		$initial['phase'] = 'preview'; $initial['common'] = '';
		$initial['amount_editing'] = false; $initial['amount_overrides'] = array();
		$initial = f28AmountRows($db, $user, $initial, null);
	}
	$initial['profile']=$GLOBALS['f28profiles']->binding($GLOBALS['f28profiles']->current(),$user,5);
	$_SESSION=array('token'=>'synthetic-token','msm_previews'=>array($key=>$initial));
}
if ($spec['case'] === 'retention') {
	$langs->load('main');
	$user->id = $spec['actor'] ?? 1;
	$conf->entity = $spec['entity'] ?? 1;
	if (!empty($spec['deny_right'])) { $user->denied[] = 'adherent.lire'; }
	if (isset($spec['seed'])) {
		$initial = $_SESSION['msm_previews'][$key];
		$_SESSION['msm_previews'][$key] = $spec['seed'] + $initial;
	}
	if (isset($spec['extra_runs'])) { $_SESSION['msm_previews'] += $spec['extra_runs']; }
	if (isset($spec['selection'])) {
		$_SESSION['membersubscriptionmassaction'] = array(str_repeat('b', 32) => $spec['selection']);
	}
	if (!empty($spec['foreign_session'])) { $_SESSION['msm_previews'] = array(); }
	if (isset($spec['seed']) || isset($spec['selection']) || isset($spec['extra_runs'])) {
		// Persist deliberately seeded input so a failed booking write has a real prior state.
		session_write_close();
		session_start();
	}
}
if ($spec['case'] === 'debugbar-result') {
	$_SESSION['msm_previews'][$key]['phase'] = 'done';
	$_SESSION['msm_previews'][$key]['results'] = array(1 => array('status'=>'success','message'=>'MSMBooked','id'=>7,'amount'=>12,'mail'=>'not_selected'));
}
$initialPhase=$_SESSION['msm_previews'][$key]['phase'] ?? null;
$_SERVER['REQUEST_METHOD']=$spec['method']; $_SERVER['CONTEXT_DOCUMENT_ROOT']=$spec['directory'];
$_POST=$spec['method']==='POST'?array('preview'=>$key,'token'=>'synthetic-token','revision'=>(string)($spec['revision']??'5'),'action'=>'book'):array();
if ($spec['case'] === 'amount' && $spec['method'] === 'POST') { $_POST = $spec['post'] + $_POST; }
if ($spec['case']==='csrf') { $_POST['token']='wrong'; }
if ($spec['case']==='entity') { $_SESSION['msm_previews'][$key]['entity']=2; }
$_GET=$spec['method']==='GET'?array('preview'=>$key):array();
if ($spec['case'] === 'retention') {
	if (isset($spec['selection'])) { $_GET = array('run'=>str_repeat('b', 32)); }
	elseif (array_key_exists('run_key', $spec)) { $_GET = array('preview'=>$spec['run_key']); }
	if (isset($spec['post'])) { $_POST = $spec['post'] + $_POST; }
}
// Only bootstrap, object construction and effect boundaries are instrumented.
// Preserve all conditionals, pure-consume call, session assignment, catch and exit.
file_put_contents($spec['directory'].'/main.inc.php','<?php /* synthetic authenticated bootstrap, no protected config */');
$source=getenv('F28_CONTROLLER_REF')?shell_exec('git -C '.escapeshellarg($repo).' show '.escapeshellarg(getenv('F28_CONTROLLER_REF').':subscription.php')):file_get_contents($repo.'/subscription.php');
$sourceSha=hash('sha256',$source);
$replacements=array(
 'new MsmDatabaseState($moduleDb, $databaseContext)'=>"\$GLOBALS['f28observer']",
 'new MsmBookingService($moduleDb, $databaseState)'=>"\$GLOBALS['f28service']",
 'new MsmTransactionProfile($moduleDb, $databaseState, (int) $conf->entity)'=>"\$GLOBALS['f28profiles']");
if (!empty($spec['adr08a'])) {
	$replacements['new MsmSubscriptionMail($moduleDb, $databaseContext)'] = 'new F28IsolatedMail($moduleDb)';
	$replacements['new MsmInvoicePdfService($moduleDb, $databaseContext)'] = 'new F28VerifiedPdf()';
}
// Existing runtime cases use a synthetic, non-mysqli driver. Wrapper refusal
// separately exercises context resolution without substituting the constructor.
if (!in_array($spec['case'], array('debugbar','debugbar-result'), true)) {
	$replacements['new MsmDatabaseContext($db)'] = isset($spec['selection'])
		? 'new class { public function requireCurrent() {} }'
		: (!empty($spec['unavailable_context']) ? "(function () { throw new RuntimeException('MSMDatabaseUnsupported'); })()" : 'null');
	$replacements['$databaseContext->driver()'] = '$db';
}
foreach ($replacements as $from=>$to) { $source=str_replace($from,$to,$source,$n); if($n!==1)throw new LogicException('Controller construction instrumentation drift'); }
$source=str_replace('__DIR__',var_export($repo,true),$source);
if ($spec['case'] === 'amount') { $source = str_replace('msmEvaluatePreview(', 'f28AmountRows(', $source); }
if ($spec['case'] === 'retention') {
	$source = str_replace('dol_now()', 'f28Now()', $source);
	if (isset($spec['selection'])) { $source = str_replace('msmCheckMembers(', 'f28CheckMembers(', $source); }
}
foreach (array('header'=>'f28Header','accessforbidden'=>'f28Accessforbidden','llxHeader'=>'f28LlxHeader','llxFooter'=>'f28LlxFooter','load_fiche_titre'=>'f28Title','session_write_close'=>'f28Close','msmWriteBookingSession'=>'f28Close') as $from=>$to) {
 $source=preg_replace('/(?<![A-Za-z0-9_])'.preg_quote($from,'/').'\(/',$to.'(',$source);
}
register_shutdown_function(static function () use ($spec,$key,$originalId,$sourceSha,$initialPhase) {
	$html=ob_get_contents(); ob_end_clean();
	if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
	if ($spec['case'] === 'retention') { session_save_path($spec['directory']); }
	session_id($originalId);session_start();$stored=$_SESSION['msm_previews'][$key]??array();
	if ($spec['case'] === 'retention') {
		$runs = $_SESSION['msm_previews'] ?? array();
		session_abort();
	} else { session_write_close(); }
	if ($spec['case'] === 'retention') {
		echo json_encode(array('source_sha256'=>$sourceSha,'book_calls'=>$GLOBALS['bookCalls'],'events'=>$GLOBALS['events'],
			'stored'=>$stored,'html'=>$html,'denial'=>$GLOBALS['denial'] ?? null,'location'=>$GLOBALS['location'] ?? null,
			'book_members'=>$GLOBALS['bookMembers'],'checkpoint_writes'=>$GLOBALS['checkpointWrites'],
			'returned'=>$GLOBALS['state'] ?? null,
			'stored_bytes_sha256'=>hash_file('sha256',$spec['directory'].'/sess_'.$originalId),
			'runs'=>$runs,'reads'=>$GLOBALS['retentionReads'] ?? array()));
		return;
	}
	if ($spec['case'] === 'amount') {
		echo json_encode(array('source_sha256'=>$sourceSha,'book_calls'=>$GLOBALS['bookCalls'],'events'=>$GLOBALS['events'],
			'phase'=>$stored['phase'],'revision'=>$stored['revision'],'editing'=>$stored['amount_editing'],
			'overrides'=>$stored['amount_overrides'],'amounts'=>array_column($stored['rows'],'amount'),
			'options'=>$stored['options'],'input'=>$stored['input'],'flash'=>$stored['flash'] ?? null,
			'has_draft'=>isset($stored['amount_draft']), 'html'=>$html));
		return;
	}
	$error = array('session'=>'MSMCoreGuardedSessionUnsupported', 'durability'=>'MSMPostgreSQLDurability')[$spec['case']]
		?? 'MSMCoreGuardedLoggerUnsupported';
	$label=$GLOBALS['langs']->labels[$error];
	echo json_encode(array('case'=>$spec['case'],'method'=>$spec['method'],'profile'=>$spec['profile'],'source_sha256'=>$sourceSha,
		'phase'=>$stored['phase']??null,'revision'=>$stored['revision']??null,'initial_phase'=>$initialPhase,'flash'=>$stored['flash']??null,
		'result_status'=>$stored['results'][1]['status']??null,'book_calls'=>$GLOBALS['bookCalls'],'events'=>$GLOBALS['events'],
		'debugbar_denied'=>($GLOBALS['denial'] ?? '') === $GLOBALS['langs']->labels['MSMDebugBarDatabaseUnsupported'],
		'result_rendered'=>strpos($html, dol_escape_htmltag($GLOBALS['langs']->labels['MSMBooked']))!==false,
		'visible_specific_error'=>strpos($html,dol_escape_htmltag($label))!==false,'has_confirmation_form'=>strpos($html,'msm-confirm-form')!==false));
});
function f28CheckMembers($db, $user, array $ids) {}
file_put_contents($spec['directory'].'/controller.php',$source);
require $spec['directory'].'/controller.php';
