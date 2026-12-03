<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Real pinned Core calendar helpers, synthetic data only; never bootstrap main/master/conf.
$core = getenv('DOLIBARR_TEST_ROOT');
if (!$core || !is_file($core.'/htdocs/core/lib/functions.lib.php')) { fwrite(STDERR, "Set DOLIBARR_TEST_ROOT to a pinned Dolibarr source checkout.\n"); exit(1); }
define('DOL_DOCUMENT_ROOT', $core.'/htdocs');
define('DOL_URL_ROOT', '');
if (defined('DOL_VERSION')) {
	// A subprocess can test a future version label on real Core methods.
} elseif (is_file(DOL_DOCUMENT_ROOT.'/version.inc.php')) {
	require DOL_DOCUMENT_ROOT.'/version.inc.php';
} else {
	preg_match("/define\('DOL_VERSION', '([^']+)'\)/", file_get_contents(DOL_DOCUMENT_ROOT.'/filefunc.inc.php'), $coreVersion);
	if (empty($coreVersion[1])) { throw new RuntimeException('Cannot read Core version'); }
	define('DOL_VERSION', $coreVersion[1]);
}
define('MAIN_DB_PREFIX', 'test_');
require DOL_DOCUMENT_ROOT.'/core/lib/functions.lib.php';
require DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require DOL_DOCUMENT_ROOT.'/core/class/translate.class.php';
require DOL_DOCUMENT_ROOT.'/adherents/class/adherent.class.php';
require __DIR__.'/../../lib/membersubscriptionmassaction.lib.php';
require __DIR__.'/../../class/preview.class.php';
require __DIR__.'/../../lib/preview.lib.php';
require __DIR__.'/../../lib/preview_renderer.lib.php';
error_reporting(E_ALL & ~E_DEPRECATED);
set_error_handler(static function ($severity, $message, $file, $line) {
	if (!(error_reporting() & $severity)) { return false; }
	throw new ErrorException($message, 0, $severity, $file, $line);
});
$conf = (object) array('entity' => 1, 'global' => new stdClass(), 'modules' => array('member' => 1, 'invoice' => 1, 'societe' => 1), 'cache' => array(), 'currency' => 'EUR', 'tzuserinputkey' => 'gmt', 'tzuserdisplaykey' => 'gmt', 'format_date_short' => '%m/%d/%Y');
$langs = new Translate(DOL_DOCUMENT_ROOT, $conf); $langs->setDefaultLang('en_US');
$_SESSION = array();
$passed = 0;
function verify($condition, $label) { global $passed; if (!$condition) { throw new RuntimeException('FAIL '.$label); } $passed++; }
function fails(callable $call, $key) { try { $call(); } catch (RuntimeException $e) { verify($e->getMessage() === $key, $key); return; } catch (InvalidArgumentException $e) { verify($e->getMessage() === $key, $key); return; } throw new RuntimeException('Expected '.$key); }
function stamp($s) { return msmReadDate($s); }
function iso($t) { return dol_print_date($t, '%Y-%m-%d'); }

/** Fail closed on any query other than the three read contracts. */
class PreviewDatabase
{
	public $history = array(); public $periods = array(); public $queries = array(); public $fail = false;
	public function prefix() { return 'test_'; }
	public function plimit($n) { return ' LIMIT '.(int) $n; }
	public function idate($t) { return dol_print_date($t, '%Y-%m-%d %H:%M:%S'); }
	public function free($r) {}
	public function fetch_object($r) { return array_shift($r->rows); }
	public function query($sql)
	{
		$this->queries[] = $sql;
		if ($this->fail) { return false; }
		if ($sql === 'SELECT subscription FROM test_subscription WHERE fk_adherent = 1 ORDER BY datec DESC, rowid DESC LIMIT 1') {
			$rows = $this->history;
			usort($rows, static function ($a, $b) { return strcmp($b['datec'], $a['datec']) ?: $b['rowid'] <=> $a['rowid']; });
			return (object) array('rows' => $rows ? array((object) $rows[0]) : array());
		}
		if (preg_match("/^SELECT rowid FROM test_subscription WHERE fk_adherent = 1 AND dateadh >= '([^']+)' AND dateadh < '([^']+)' LIMIT 1$/D", $sql, $m)) {
			$rows = array_filter($this->periods, static function ($r) use ($m) { return $r['dateadh'] !== null && $r['dateadh'] >= $m[1] && $r['dateadh'] < $m[2]; });
		} elseif (preg_match("/^SELECT rowid, dateadh, datef FROM test_subscription WHERE fk_adherent = 1 AND \\(dateadh IS NULL OR dateadh < '([^']+)'\\) AND \\(datef IS NULL OR datef >= '([^']+)'\\) ORDER BY rowid$/D", $sql, $m)) {
			$rows = array_filter($this->periods, static function ($r) use ($m) { return ($r['dateadh'] === null || $r['dateadh'] < $m[1]) && ($r['datef'] === null || $r['datef'] >= $m[2]); });
		} else { throw new LogicException('Unexpected query: '.$sql); }
		return (object) array('rows' => array_map(static function ($r) { return (object) $r; }, array_values($rows)));
	}
}
class PreviewUser
{
	public $socid = 0; public $id = 1; public $denied = array();
	public function hasRight(...$parts) { return !in_array(implode('.', $parts), $this->denied, true); }
}
$db = new PreviewDatabase(); $member = (object) array('id' => 1, 'datefin' => null, 'datevalid' => null);
$service = new MsmPreviewService($db, $member); $user = new PreviewUser();
foreach (array(24, '12.5', 0, '0', '0.0') as $v) { verify($service->getSubscriptionAmountForBatch($v) === (float) $v, 'configured amount'); }
foreach (array(-1, '-2', 'nan', INF, NAN, array(), false, '  ') as $v) { fails(static function () use ($service, $v) { $service->getSubscriptionAmountForBatch($v); }, 'SubscriptionBulkAmountMissing'); }
fails(static function () use ($service) { $service->getSubscriptionAmountForBatch(null); }, 'SubscriptionBulkAmountMissing');
$db->history = array(array('datec' => '2026-01-01', 'rowid' => 9, 'subscription' => 99), array('datec' => '2026-02-01', 'rowid' => 2, 'subscription' => 12), array('datec' => '2026-02-01', 'rowid' => 3, 'subscription' => 0));
foreach (array(null, '') as $v) { verify($service->getSubscriptionAmountForBatch($v) === 0.0, 'latest creation then rowid, zero retained'); }
$db->fail = true; fails(static function () use ($service) { $service->getSubscriptionAmountForBatch(null); }, 'SubscriptionBulkDatabaseError'); $db->fail = false;
foreach (array('adherent.lire', 'adherent.cotisation.creer', 'facture.lire', 'facture.creer', 'facture.invoice_advance.validate', 'facture.invoice_advance.send') as $right) {
	$conf->global->MAIN_USE_ADVANCED_PERMS = 1; $user->denied = array($right);
	verify(!MsmPreviewService::canCreateSubscriptionWithOptions($user, true, true), 'required right '.$right);
}
$user->denied = array('facture.creer'); verify(MsmPreviewService::canCreateSubscriptionWithOptions($user, false, true), 'invoice rights irrelevant without invoice'); $user->denied = array();
$user->denied = array('facture.invoice_advance.send');
verify(MsmPreviewService::canCreateSubscriptionWithOptions($user, true, false), 'invoice without mail does not require advanced send right');
verify(!MsmPreviewService::canCreateSubscriptionWithOptions($user, true, true), 'invoice mail requires advanced send right');
$user->denied = array();
foreach (array('member', 'invoice', 'societe') as $module) { unset($conf->modules[$module]); verify(!MsmPreviewService::canCreateSubscriptionWithOptions($user, true), 'disabled module'); $conf->modules[$module] = 1; }
$user->socid = 2; verify(!MsmPreviewService::canCreateSubscriptionWithOptions($user), 'external user'); $user->socid = 0;
foreach (array('2026-02-31', '2027-02-29', '1969-12-31', '9999-01-01', '', '2026-1-01', '2026-01', array('2026-01-01'), null, 123) as $v) { verify(msmReadDate($v) === 0, 'strict invalid calendar input'); }
verify(iso(stamp('2028-02-29')) === '2028-02-29', 'leap date');
foreach (array('UTC', 'Europe/Berlin') as $zone) {
	date_default_timezone_set($zone);
	foreach (array('gmt', 'tzserver', 'tzuserrel') as $inputzone) {
		$conf->tzuserinputkey = $inputzone; $_SESSION['dol_tz_string'] = 'America/New_York';
		foreach (array('2026-03-29' => '2026-03-30', '2026-10-25' => '2026-10-26', '2028-02-28' => '2028-02-29', '2026-12-31' => '2027-01-01') as $start => $end) {
			verify(iso(MsmPeriodService::subscriptionEndDateForBatch(stamp($start), (object) array('duration' => '1d'))) === $end, 'one day exception '.$zone.$inputzone.$start);
		}
		foreach (array(array(0, 0), array(1, 0), array(0, 1), array(1, 1)) as $flags) {
			$conf->global->MEMBER_SUBSCRIPTION_SUGGEST_END_OF_MONTH = $flags[0]; $conf->global->MEMBER_SUBSCRIPTION_SUGGEST_END_OF_YEAR = $flags[1];
			foreach (array('2d' => '2026-10-11', '3w' => '2026-10-30', '1m' => '2026-11-09', '4m' => '2027-02-09', 'y' => '2027-10-09', '5y' => '2031-10-09', '' => '2027-10-09') as $duration => $end) {
				verify(iso(MsmPeriodService::subscriptionEndDateForBatch(stamp('2026-10-10'), (object) array('duration' => $duration))) === $end, 'duration ignores calendar flags');
			}
			$end = MsmPeriodService::subscriptionCalendarEndForBatch(stamp('2026-10-10'));
			verify($flags[0] ? iso($end) === '2026-10-31' : ($flags[1] ? iso($end) === '2026-12-31' : $end === null), 'calendar precedence');
		}
	}
}
date_default_timezone_set('UTC'); $conf->tzuserinputkey = 'gmt'; $conf->global = new stdClass();
foreach (array('-1y', '-0y', '00y', '0.0y', '0h', '0', ' y', '2h', 'mn', '3s', '1.5m', 'xyz', '1Y', '9999999999999999y') as $duration) { fails(static function () use ($duration) { MsmPeriodService::subscriptionEndDateForBatch(stamp('2026-01-01'), (object) array('duration' => $duration)); }, 'SubscriptionBulkInvalidDate'); }
// V22 AdherentType::fetch plus the single-subscription form default zero to one.
foreach (array('d', 'w', 'm', 'y') as $unit) {
	verify(MsmPeriodService::duration((object) array('duration' => '0'.$unit)) === array(1, $unit), 'zero quantity defaults to one '.$unit);
	verify(MsmPeriodService::duration((object) array('duration' => '1'.$unit)) === array(1, $unit), 'positive quantity retained '.$unit);
	verify(MsmPeriodService::subscriptionEndDateForBatch(stamp('2026-10-10'), (object) array('duration' => '0'.$unit)) === MsmPeriodService::subscriptionEndDateForBatch(stamp('2026-10-10'), (object) array('duration' => '1'.$unit)), 'zero and one share end date '.$unit);
}
verify(MsmPeriodService::duration((object) array('duration' => '2y')) === array(2, 'y'), 'multiple years retained');
verify(MsmPeriodService::duration((object) array()) === array(1, 'y'), 'missing duration defaults to year');
verify(iso(MsmPeriodService::subscriptionEndDateForBatch(stamp('2026-10-10'), (object) array('duration' => '0d'))) === '2026-10-11', 'zero day retains following-day exception');
$now = stamp('2026-10-10');
$member->datefin = stamp('2026-09-30'); $member->datevalid = stamp('2025-02-20');
verify(iso(MsmPeriodService::subscriptionStartDateForBatch($member, $now)) === '2026-10-01', 'history priority');
$member->datefin = null; verify(iso(MsmPeriodService::subscriptionStartDateForBatch($member, $now)) === '2025-02-20', 'validation fallback');
$member->datevalid = null; verify(MsmPeriodService::subscriptionStartDateForBatch($member, $now) === $now, 'today fallback');
$conf->global->MEMBER_SUBSCRIPTION_START_AFTER = '2w'; verify(iso(MsmPeriodService::subscriptionStartDateForBatch($member, $now)) === '2026-10-24', 'offset from today');
$conf->global->MEMBER_SUBSCRIPTION_START_AFTER = 'y'; fails(static function () use ($member, $now) { MsmPeriodService::subscriptionStartDateForBatch($member, $now); }, 'SubscriptionBulkInvalidDate');
$conf->global = new stdClass();
foreach (array('m' => '2026-10-01', 'Y' => '2026-01-01', '3m' => '2026-07-01') as $correction => $expected) { $conf->global->MEMBER_SUBSCRIPTION_START_FIRST_DAY_OF = $correction; verify(iso(MsmPeriodService::subscriptionStartDateForBatch($member, $now)) === $expected, 'start correction'); }
$conf->global = new stdClass();
foreach (array(array('2026-01-10 15:00:00', '2026-02-10', 'duplicate'), array('2026-01-01', '2026-01-10', 'overlap'), array('2026-01-15', '2026-01-20', 'overlap'), array('2026-01-01', '2026-03-01', 'overlap'), array('2026-01-20', null, 'overlap'), array(null, null, 'overlap'), array('2026-02-11', null, 'clear'), array('2026-01-01', '2026-01-09', 'clear')) as $case) {
	$db->periods = array(array('rowid' => 1, 'dateadh' => $case[0] === null ? null : str_pad($case[0], 19, ' 00:00:00'), 'datef' => $case[1] === null ? null : str_pad($case[1], 19, ' 00:00:00')));
	if ($case[2] === 'duplicate') { fails(static function () use ($service) { $service->checkSubscriptionPeriodForBatch(stamp('2026-01-10'), stamp('2026-02-10')); }, 'SubscriptionBulkDuplicateStart'); }
	else { verify((bool) $service->checkSubscriptionPeriodForBatch(stamp('2026-01-10'), stamp('2026-02-10')) === ($case[2] === 'overlap'), 'inclusive overlap '.$case[2]); }
}
$db->periods = array(); verify(!$service->checkSubscriptionPeriodForBatch(stamp('2026-01-10'), stamp('2026-02-10')), 'fresh periods after change');
fails(static function () use ($service) { $service->checkSubscriptionPeriodForBatch(stamp('2026-01-10'), stamp('2026-01-10')); }, 'SubscriptionBulkEndNotAfterStart');
foreach (array(str_repeat('a', 1025), "a\nb", "a\0b", "\xff", array()) as $template) { fails(static function () use ($template) { msmDescription($template, 'type', 1, 1); }, 'SubscriptionBulkDescriptionInvalid'); }
verify(msmDescription(str_repeat('ü', 1024), 'type', 1, 1) === str_repeat('ü', 1024), 'unicode character count');
verify(strpos(msmDescription('{Member type} {Start date} {End date} {Unknown}', '<script>', stamp('2026-01-01'), stamp('2026-02-01')), '<script>') === 0, 'plain text substitution, escaped only when rendered');
verify(substr(msmDescription('{Unknown}', '', 1, 1), 0) === '{Unknown}', 'unknown placeholder');
$previous = array('start' => stamp('2026-01-10'), 'end' => stamp('2026-02-09'), 'manualend' => false);
verify(msmPeriodInput($previous, stamp('2026-01-11'), $previous['end'])['end'] === null, 'automatic end follows start');
$manual = stamp('2026-05-01'); verify(msmPeriodInput($previous, stamp('2026-01-11'), $manual)['end'] === $manual, 'manual end preserved');
verify(msmPeriodInput($previous, $previous['start'], $manual, true)['end'] === null, 'explicit reset');
$conf->global->MEMBER_SUBSCRIPTION_SUGGEST_END_OF_MONTH = 1;
verify(iso(msmPeriodInput($previous, $previous['start'], $manual, false, null, true)['end']) === '2026-01-31', 'explicit calendar replaces manual');
$conf->global = new stdClass();
$session = array(); $selection = array('owner' => 1, 'entity' => 1, 'ids' => array(1, 2));
$key = msmCreatePreview($session, $selection, 1000);
verify(msmReadPreview($session, $key, 1, 1, 4599)['ids'] === array(1, 2), 'one hour preview');
foreach (array(array($key, 1, 1, 4600), array($key, 2, 1, 1001), array($key, 1, 2, 1001), array(array($key), 1, 1, 1001), array(str_repeat('a', 32), 1, 1, 1001)) as $args) { fails(static function () use ($session, $args) { msmReadPreview($session, ...$args); }, 'MSMInvalidRun'); }
for ($i = 0; $i < 6; $i++) { msmCreatePreview($session, $selection, 1000); }
verify(count($session['msm_previews']) === 5, 'preview limit');
$state = msmReadPreview($session, array_key_last($session['msm_previews']), 1, 1, 1001);
$state['rows'] = array(1 => $previous, 2 => $previous);
$post = array('revision' => '0', 'action' => 'refresh', 'common' => '2027-01-01', 'description' => '{Member type}', 'start' => array(1 => '2026-01-10', 2 => '2026-01-10'), 'end' => array(1 => '2026-02-09', 2 => '2026-02-09'));
$updated = msmUpdatePreview($state, $post); verify($updated['input'][1]['start'] === $previous['start'], 'common input alone inert');
$post['action'] = 'common'; verify(iso(msmUpdatePreview($state, $post)['input'][2]['start']) === '2027-01-01', 'explicit common'); $post['action'] = 'refresh';
foreach (array('amount', 'type', 'ids', 'owner', 'entity', 'other_linked_objects') as $field) { $bad = $post; $bad[$field] = '1'; fails(static function () use ($state, $bad) { msmUpdatePreview($state, $bad); }, 'MSMInvalidForm'); }
foreach (array('invoice' => array(), 'sendmail' => 'yes', 'revision' => '99', 'action' => 'book', 'description' => array(), 'start' => array(1 => array(), 2 => '2026-01-10')) as $field => $value) { $bad = $post; $bad[$field] = $value; fails(static function () use ($state, $bad) { msmUpdatePreview($state, $bad); }, $field === 'description' ? 'SubscriptionBulkDescriptionInvalid' : 'MSMInvalidForm'); }
$bad = $post; $bad['start'][3] = '2026-01-01'; fails(static function () use ($state, $bad) { msmUpdatePreview($state, $bad); }, 'MSMInvalidForm');
$bad = $post; $bad['action'] = 'reset:3'; fails(static function () use ($state, $bad) { msmUpdatePreview($state, $bad); }, 'MSMInvalidForm');
$bad = $post; $bad['start'][1] = '2026-02-31'; verify(msmUpdatePreview($state, $bad)['input'][1]['start'] === 0, 'invalid row date retained for validation');
$bad = $post; $bad['action'] = 'reset:1'; $bad['end'][2] = '2026-06-01'; $r = msmUpdatePreview($state, $bad); verify($r['input'][1]['end'] === null && iso($r['input'][2]['end']) === '2026-06-01', 'reset isolates other row');
$rows = array(array('status' => 'ready', 'errors' => array(), 'start' => 1, 'end' => 2, 'quantity' => 1, 'unit' => 'y', 'amount' => 0), array('status' => 'warning', 'errors' => array(), 'start' => 1, 'end' => 3, 'quantity' => 2, 'unit' => 'm', 'amount' => 12), array('status' => 'error', 'errors' => array('bad'), 'start' => 1, 'end' => 3, 'quantity' => 1, 'unit' => 'y', 'amount' => null));
verify(msmPreviewCounts($rows) === array('selected' => 3, 'ready' => 2, 'skipped' => 1), 'preview counts');
verify(count(msmPreviewWarnings($rows)) === 2, 'different amounts and periods');
verify(strpos(msmDateField('end[1]', '2026-01-01', '<script>'), '<script>') === false, 'HTML escaping');
// Preview-only services must not contain a business write path or locking query.
foreach (array(__DIR__.'/../../class/preview.class.php', __DIR__.'/../../class/period.class.php', __DIR__.'/../../class/actions_membersubscriptionmassaction.class.php') as $file) {
	$source = file_get_contents($file);
	verify(!preg_match('/->(?:subscription|subscriptionComplementaryActions|create|validate|generateDocument|sendEmail)\s*\(|FOR UPDATE|\b(?:INSERT INTO|UPDATE llx_|DELETE FROM)\b/', $source), 'read-only service structure');
}

// Direct business eligibility contract, after object authorization.
$type = (object) array('status' => 1, 'subscription' => 1);
$eligible = (object) array('status' => 1, 'morphy' => 'phy');
foreach (array(-1, 0) as $status) { $eligible->status = $status; fails(static function () use ($eligible, $type) { MsmPreviewService::validateEligibility($eligible, $type); }, 'SubscriptionBulkIneligible'); }
$eligible->status = 1;
foreach (array('0', '-1,0', '2') as $allowed) { $conf->global->MEMBER_SUBSCRIPTION_ALLOWED_FOR_STATUS = $allowed; fails(static function () use ($eligible, $type) { MsmPreviewService::validateEligibility($eligible, $type); }, 'SubscriptionBulkIneligible'); }
foreach (array('', '-1,0,1', '1') as $allowed) { $conf->global->MEMBER_SUBSCRIPTION_ALLOWED_FOR_STATUS = $allowed; MsmPreviewService::validateEligibility($eligible, $type); verify(true, 'validated allowed'); }
$type->status = 0; fails(static function () use ($eligible, $type) { MsmPreviewService::validateEligibility($eligible, $type); }, 'SubscriptionBulkIneligible');
$type->status = 1; $type->subscription = 0; fails(static function () use ($eligible, $type) { MsmPreviewService::validateEligibility($eligible, $type); }, 'SubscriptionBulkIneligible'); $type->subscription = 1;
$conf->global->MEMBER_NEWFORM_DOLIBARRTURNOVER = 1; $eligible->morphy = 'mor'; fails(static function () use ($eligible, $type) { MsmPreviewService::validateEligibility($eligible, $type); }, 'SubscriptionBulkSpecialAmount');
$eligible->morphy = 'phy'; MsmPreviewService::validateEligibility($eligible, $type); verify(true, 'physical member unaffected'); $conf->global = new stdClass();

/** Synthetic member values, no business API capable of creating anything. */
class PreviewMember
{
	public $id = 1; public $typeid = 1; public $entity = 1; public $socid = 0;
	public $email = 'member@example.invalid'; public $default_lang = 'en_US'; public $morphy = 'phy';
	public $company = ''; public $address = ''; public $zip = ''; public $town = ''; public $country_id = 1; public $phone = '';
	public $datefin = null; public $datevalid = null; public $status = 1; public $thirdparty;
	public function getFullName($langs) { return '<Synthetic member>'; }
	public function fetch_thirdparty() { return 0; }
}
class PreviewFixtureService extends MsmPreviewService
{
	public $type; public $deny = false;
	protected function invoiceProfile() { return new class { public function resolve(...$args) { return array('synthetic' => true); } }; }
	protected function subscriptionTypeForBatch($user)
	{
		if ($this->deny) { throw new RuntimeException('NotEnoughPermissions'); }
		self::validateEligibility($this->member, $this->type);
		return $this->type;
	}
}
$db = new PreviewDatabase(); $member = new PreviewMember(); $service = new PreviewFixtureService($db, $member);
$service->type = (object) array('duration' => 'y', 'label' => '<Synthetic type>', 'amount' => '0', 'status' => 1, 'subscription' => 1);
$user = new PreviewUser(); $start = stamp('2027-01-01');
$row = $service->previewSubscriptionWithOptions($user, $start, false, false, null, false, '{Member type} {Start date} {End date}');
verify($row['status'] === 'ready' && $row['amount'] === 0.0 && iso($row['end']) === '2027-12-31', 'composed preview zero amount');
$service->type->amount = '-1'; $bad = $service->previewSubscriptionWithOptions($user, $start, false, false);
verify($bad['status'] === 'error' && $bad['end'] === $row['end'] && $bad['member'] !== '', 'amount failure retains other details'); $service->type->amount = '24';
$service->deny = true; $bad = $service->previewSubscriptionWithOptions($user, $start, false, false);
verify($bad['member'] === '' && $bad['amount'] === null && $bad['thirdparty'] === '', 'denied member details hidden'); $service->deny = false;
$row = $service->previewSubscriptionWithOptions($user, $start, true, false);
verify(in_array('SubscriptionBulkThirdPartyMissing', $row['errors'], true), 'invoice needs third party');
$row = $service->previewSubscriptionWithOptions($user, $start, true, false, null, true);
verify($row['autocreate'] && $row['status'] === 'warning', 'planned third party without writes');
$user->denied = array('societe.creer'); $row = $service->previewSubscriptionWithOptions($user, $start, true, false, null, true);
verify(in_array('NotEnoughPermissions', $row['errors'], true), 'third party creation permission'); $user->denied = array();
$member->entity = 2; $row = $service->previewSubscriptionWithOptions($user, $start, true, false, null, true);
verify(in_array('NotEnoughPermissions', $row['errors'], true), 'no planned third party outside current entity'); $member->entity = 1;
$member->socid = 8; $row = $service->previewSubscriptionWithOptions($user, $start, true, false);
verify(in_array('MSMThirdPartyInaccessible', $row['errors'], true), 'inaccessible existing third party differs from missing link'); $member->socid = 0;
$member->email = ''; $conf->global->MAIN_DISABLE_ALL_MAILS = 1;
$row = $service->previewSubscriptionWithOptions($user, $start, false, true);
verify(in_array('SubscriptionBulkEmailMissing', $row['warnings'], true) && in_array('SubscriptionBulkEmailDisabled', $row['warnings'], true) && !$row['errors'], 'mail preflight warnings only'); $conf->global = new stdClass();
$db->periods = array(array('rowid' => 1, 'dateadh' => '2026-12-01 00:00:00', 'datef' => '2027-02-01 00:00:00'));
$row = $service->previewSubscriptionWithOptions($user, $start, false, false);
verify($row['status'] === 'warning' && count($row['overlaps']) === 1, 'overlap warning processable');
$db->periods[0]['dateadh'] = '2027-01-01 15:30:00'; $bad = $service->previewSubscriptionWithOptions($user, $start, false, false);
verify($bad['status'] === 'error' && in_array('SubscriptionBulkDuplicateStart', $bad['errors'], true), 'duplicate day hard error');
$db->fail = true; fails(static function () use ($service, $user, $start) { $service->previewSubscriptionWithOptions($user, $start, false, false); }, 'SubscriptionBulkDatabaseError'); $db->fail = false; $db->periods = array();
$rows = array(); foreach (array('24', '-1', '0', '12') as $amount) { $service->type->amount = $amount; $rows[] = $service->previewSubscriptionWithOptions($user, $start, false, false); }
verify(msmPreviewCounts($rows) === array('selected' => 4, 'ready' => 3, 'skipped' => 1), 'mixed row failure isolated');
$service->type->amount = '12'; $a = $service->previewSubscriptionWithOptions($user, $start, false, false); $service->type->amount = '13'; $b = $service->previewSubscriptionWithOptions($user, $start, false, false);
verify($a['amount'] !== $b['amount'] && $a['fingerprint'] !== $b['fingerprint'], 'fresh business values and future snapshot');
foreach (array('2027-01-31' => '2027-03-02', '2028-01-31' => '2028-03-01') as $s => $e) { verify(iso(MsmPeriodService::subscriptionEndDateForBatch(stamp($s), (object) array('duration' => '1m'))) === $e, 'reference month overflow semantics'); }
$conf->global->MEMBER_SUBSCRIPTION_START_FIRST_DAY_OF = '3m'; $member->datefin = stamp('2027-06-15');
verify(iso(MsmPeriodService::subscriptionStartDateForBatch($member, $start)) === '2027-03-01', 'quarter correction based on previous end'); $conf->global = new stdClass();
// OPT group: invoice/third-party dependency, including native forms without JavaScript.
$conf->global = new stdClass(); $conf->modules['societe'] = 1; $user = new PreviewUser();
$state = array('revision' => 0, 'ids' => array(1), 'rows' => array(1 => $previous), 'options' => array('invoice' => true, 'autocreate' => false, 'sendmail' => false, 'description' => ''), 'common' => '');
$post = array('revision' => '0', 'action' => 'refresh', 'common' => '', 'description' => '', 'invoice' => '1', 'autocreate' => '1', 'start' => array(1 => '2026-01-10'), 'end' => array(1 => '2026-02-09'));
$planned = msmUpdatePreview($state, $post);
verify($planned['options']['invoice'] && $planned['options']['autocreate'], 'OPT-02 explicit invoice and customer creation');
unset($post['invoice'], $post['autocreate']); $post['sendmail'] = '1';
$enabled = msmUpdatePreview($state, $post);
verify($enabled['options']['sendmail'] && !$enabled['options']['invoice'] && !$enabled['options']['autocreate'], 'OPT-01 independent mail without invoices');
foreach (array('invoice', 'autocreate') as $option) {
	foreach (array(array('1'), 'yes') as $value) {
		$bad = $post; $bad[$option] = $value;
		fails(static function () use ($state, $bad) { msmUpdatePreview($state, $bad); }, 'MSMInvalidForm');
	}
}
// Exercise the actual renderer, not a duplicate of its condition.
// The real price() helper expects the standard application decimal configuration.
$conf->global->MAIN_MAX_DECIMALS_UNIT = 2;
$conf->global->MAIN_MAX_DECIMALS_TOT = 2;
$conf->global->MAIN_MAX_DECIMALS_SHOWN = 2;
$state['rows'] = array();
foreach (array(array(true, true, true, false), array(false, true, true, true), array(true, false, true, true), array(true, true, false, true)) as $case) {
	$state['options']['invoice'] = $case[0]; $state['options']['autocreate'] = true;
	if ($case[1]) { $conf->modules['societe'] = 1; } else { unset($conf->modules['societe']); }
	$user->denied = $case[2] ? array() : array('societe.creer');
	$html = msmRenderPreview($state, str_repeat('a', 32));
	preg_match('/<input[^>]*name="autocreate"[^>]*>/', $html, $m);
	$enabledOption = $case[0] && $case[1] && $case[2];
	verify(isset($m[0]) && (strpos($m[0], ' disabled') === false) === $enabledOption
		&& (strpos($m[0], ' checked') !== false) === $enabledOption, 'OPT-09 renderer dependency matrix');
}
$previousGlobals = clone $conf->global; $previousDenied = $user->denied;
$conf->global->MAIN_USE_ADVANCED_PERMS = 1;
$state['options']['invoice'] = true; $state['options']['sendmail'] = true; $user->denied = array('facture.invoice_advance.send');
$html = msmRenderPreview($state, str_repeat('a', 32));
preg_match('/<input[^>]*name="invoice"[^>]*>/', $html, $m);
verify(isset($m[0]) && strpos($m[0], ' disabled') === false, 'invoice renderer availability independent from selected mail');
verify(!MsmPreviewService::canCreateSubscriptionWithOptions($user, true, true), 'advanced permission denies combined invoice mail while invoice control remains available');
$conf->global = $previousGlobals; $user->denied = $previousDenied;
$conf->modules['societe'] = 1;
$originalLangs = $langs;
$originalGlobals = $conf->global;
$conf->global = (object) array('MAIN_MAX_DECIMALS_UNIT' => '6', 'MAIN_MAX_DECIMALS_TOT' => '6', 'MAIN_MAX_DECIMALS_SHOWN' => '6...');
foreach (array('en_US' => '.', 'de_DE' => ',', 'fr_FR' => ',') as $locale => $separator) {
	$langs = new Translate(DOL_DOCUMENT_ROOT, $conf); $langs->setDefaultLang($locale); $langs->load('main');
	verify(msmAmountSeparator() === $separator && isset($langs->tab_translate['Apply'], $langs->tab_translate['Default'], $langs->tab_translate['Cancel']), 'AMT-15 Core labels and separator '.$locale);
	foreach (array('0' => '0', '120' => '120', '099999' => '99999', '999999.999999' => '999999.999999', '0.000001' => '0.000001', '45.500000' => '45.5') as $input => $canonical) {
		verify(msmReadAmountOverride(str_replace('.', $separator, (string) $input), false) === $canonical, 'AMT Core round trip '.$locale.' '.$input);
	}
	foreach (array('', ' 1', '1 ', '+1', '-1', '1e2', '1€', '1 234', 'NaN', 'INF', '1000000', '0.0000001', '1.', '.1', '1.2.3', '1,234.50', array('1'), null, 2, str_repeat('1', 50)) as $badValue) {
		fails(static function () use ($badValue) { msmReadAmountOverride($badValue, false); }, 'MSMAmountInvalid');
	}
	$wrongLocale = $separator === ',' ? '1.5' : '1,5';
	fails(static function () use ($wrongLocale) { msmReadAmountOverride($wrongLocale, false); }, 'MSMAmountInvalid');
}
$langs = new Translate(DOL_DOCUMENT_ROOT, $conf); $langs->setDefaultLang('en_US'); $langs->load('main');
foreach (array('UNIT', 'TOT', 'SHOWN') as $field) {
	$property = 'MAIN_MAX_DECIMALS_'.$field;
	$previous = $conf->global->$property;
	$conf->global->$property = '0';
	verify(msmReadAmountOverride('5', false) === '5', 'AMT-05 zero precision '.$field);
	fails(static function () { msmReadAmountOverride('5.0', false); }, 'MSMAmountPrecision');
	$conf->global->$property = 'bad';
	fails(static function () { msmReadAmountOverride('5', false); }, 'MSMAmountPrecision');
	$conf->global->$property = $previous;
}
$conf->global->MAIN_ROUNDING_RULE_TOT = '0.05';
verify(msmReadAmountOverride('89.95', true) === '89.95' && msmReadAmountOverride('0', true) === '0', 'AMT-11 compatible rounding and zero');
fails(static function () { msmReadAmountOverride('89.94', true); }, 'MSMAmountRounding');
verify(msmReadAmountOverride('89.94', false) === '89.94', 'AMT-10 invoice rounding excludes subscription-only amounts');
unset($conf->global->MAIN_ROUNDING_RULE_TOT);
verify(msmAmountTotal(array(120.0, '30', '200.015', '0')) === price('350.015', 0, '', 0)
	&& msmAmountTotal(array_fill(0, 1000, '999999.999999')) === price('999999999.999', 0, '', 0), 'AMT-16 mixed and maximum-size exact totals');

// F103-01 literals exercise the production total, including the final formatting.
$nearLimit = array_fill(0, 999, '999999.999999'); $nearLimit[] = '999999.999998';
foreach (array(
	array(array(120.0, '30', '200.015', '0'), '350.015000'),
	array(array(120.0, '0', '120'), '240.000000'),
	array(array('0.000001'), '0.000001'),
	array(array_fill(0, 1000, '999999.999999'), '999,999,999.999000'),
	array($nearLimit, '999,999,999.998999'),
	array(array(1e6, '0.000001'), '1,000,000.000001'),
	array(array(1e7, '0.000001'), '10,000,000.000001'),
	array(array(1e8, '0.000001'), '100,000,000.000001'),
	array(array(1e9, '0.000001'), '1,000,000,000.000001'),
	array(array(1e12, '0.000001'), '1,000,000,000,000.000001'),
	array(array(1.0000004, 1.0000004, '0.000001'), '2.000002...'),
	array(array(1.9999995, '0'), '2.000000...'),
	array(array(5e-7, '0.000001'), '0.000002...'),
	array(array(1e300, '0.000001'), '1'.str_repeat(',000', 100).'.000001'),
) as list($amounts, $expected)) {
	verify(msmAmountTotal($amounts) === $expected, 'F103-01 exact display '.$expected);
}
foreach (array('de_DE'=>'1.000.000.000.000,000001','en_US'=>'1,000,000,000,000.000001','fr_FR'=>'1 000 000 000 000,000001') as $locale => $expected) {
	$langs = new Translate(DOL_DOCUMENT_ROOT, $conf); $langs->setDefaultLang($locale); $langs->load('main');
	verify(msmAmountTotal(array(1e12, '0.000001')) === $expected, 'F103-01 Core separators '.$locale);
	verify(msmAmountTotal(array(1e12, 0.000001)) === price(1e12 + 0.000001), 'F103-01 unchanged automatic-only display '.$locale);
}
$langs = new Translate(DOL_DOCUMENT_ROOT, $conf); $langs->setDefaultLang('en_US'); $langs->load('main');
$conf->global->MAIN_MAX_DECIMALS_SHOWN = '8';
verify(msmAmountTotal(array(1.00000044, '0.000001')) === '1.00000144', 'F103-01 retains automatic precision when shown');
$conf->global->MAIN_MAX_DECIMALS_SHOWN = '0';
verify(msmAmountTotal(array(1.5, '1')) === '3' && msmAmountTotal(array(0.4, '0')) === '0', 'F103-01 exact display rounding at zero precision');
$conf->global->MAIN_MAX_DECIMALS_SHOWN = '6...';
echo "F103-01 mixed totals retain decimal precision through locale formatting.\n";

// REV-98-B: actual Core TTC calculation, with an inert hook and explicit seller/tax inputs.
require_once DOL_DOCUMENT_ROOT.'/core/lib/price.lib.php';
$originalPriceHooks = $hookmanager ?? null;
$hookmanager = new class { public function executeHooks(...$args) { return 0; } };
$seller = (object) array('country_id'=>5);
foreach (array(
	array('0', 19, '', 0.0, 0.0, true),
	array('119', 19, '', 119.0, 19.0, true),
	array('73.125', 0, '', 73.125, 0.0, true),
	array('119.05', 0, '0.05', 119.05, 0.0, true),
	array('119.02', 19, '0.05', 119.0, 19.0, false),
) as list($amount, $vat, $increment, $gross, $tax, $admit)) {
	$conf->global->MAIN_ROUNDING_RULE_TOT = $increment;
	$calculated = calcul_price_total(1, $amount, 0, $vat, 0, 0, 0, 'TTC', 0, 1, $seller, array(0,0,0,0,0,0));
	verify((float) $calculated[2] === $gross && (float) $calculated[1] === $tax, 'REV-98-B actual Core gross and VAT '.$amount);
	if ($admit) { verify(msmReadAmountOverride($amount, true) === $amount, 'REV-98-B compatible gross '.$amount); }
	else { fails(static function () use ($amount) { msmReadAmountOverride($amount, true); }, 'MSMAmountRounding'); }
}
unset($conf->global->MAIN_ROUNDING_RULE_TOT);
$hookmanager = $originalPriceHooks;
echo "REV-98-B actual Core TTC, VAT, zero and rounding assertions passed.\n";

$amountDb = new PreviewDatabase();
$amountMember = new PreviewMember();
$amountService = new PreviewFixtureService($amountDb, $amountMember);
$amountService->type = (object) array('duration'=>'1y','label'=>'Annual','amount'=>'120','status'=>1,'subscription'=>1);
$amountUser = new PreviewUser();
$derive = static function ($amountService, $amountUser, $amount) {
	$display = null;
	return $amountService->previewSubscriptionWithOptions($amountUser, stamp('2027-01-01'), false, false, null, false, 'Fee', $display, null, $amount);
};
foreach (array(null, '30', '180.123456', '0', '120') as $override) {
	$amountRow = $derive($amountService, $amountUser, $override);
	verify($amountRow['default_amount'] === 120.0 && $amountRow['amount_override'] === $override
		&& $amountRow['amount'] === ($override ?? 120.0) && !$amountRow['errors'], 'AMT-01–04 effective amount and explicit intent');
}
$amountService->type->amount = '';
$amountDb->history = array(array('datec'=>'2026-10-04','rowid'=>1,'subscription'=>'30'));
verify($derive($amountService, $amountUser, null)['amount'] === 30.0, 'AMT previous booked amount remains the existing fallback');
$amountService->type->amount = '-1';
$invalidDefault = $derive($amountService, $amountUser, '30');
verify($invalidDefault['amount'] === null && $invalidDefault['amount_override'] === '30'
	&& in_array('SubscriptionBulkAmountMissing', $invalidDefault['errors'], true), 'AMT-05 override cannot rescue an invalid default');
$amountService->type->amount = '120';
$amountMember->morphy = 'mor'; $conf->global->MEMBER_NEWFORM_DOLIBARRTURNOVER = 1;
verify(in_array('SubscriptionBulkSpecialAmount', $derive($amountService, $amountUser, '30')['errors'], true), 'AMT-05 override cannot rescue a turnover exclusion');
unset($conf->global->MEMBER_NEWFORM_DOLIBARRTURNOVER);
$amountMember->morphy = 'phy';

$state = array('phase'=>'preview','format'=>5,'revision'=>8,'owner'=>1,'entity'=>1,'expires'=>dol_now()+600,'ids'=>array(1,2),
	'amount_editing'=>true,'amount_overrides'=>array(1=>'20'),'rows'=>array(1=>$derive($amountService,$amountUser,'20'),2=>$derive($amountService,$amountUser,null)),
	'options'=>array('invoice'=>false,'sendmail'=>false,'autocreate'=>false,'description'=>'Fee'),'common'=>'','input'=>array());
$evaluate = static function (array $candidate) use ($derive, $amountService, $amountUser) {
	foreach ($candidate['ids'] as $id) {
		$candidate['rows'][$id] = $derive($amountService, $amountUser, $candidate['amount_overrides'][$id] ?? null);
	}
	return $candidate;
};
$key = str_repeat('a',32);
$apply = array('action'=>'amount_apply','revision'=>'8','token'=>'synthetic','preview'=>$key,
	'amount_mode'=>array(1=>'custom',2=>'custom'),'amount_value'=>array(1=>'0',2=>'120'));
$updated = msmUpdateAmounts($state,$apply,$evaluate);
verify(!$updated['amount_editing'] && $updated['revision'] === 9 && $updated['amount_overrides'] === array(1=>'0',2=>'120')
	&& $updated['rows'][1]['amount'] === '0' && $updated['rows'][2]['amount'] === '120', 'AMT-04 explicit zero and AMT-16 equal default remain overrides');
foreach (array(array('revision'=>'7'), array('amount'=>9), array('amount_mode'=>array(1=>'custom')),
	array('amount_value'=>array(1=>'30',7=>'0')), array('amount_value'=>array(1=>'30',2=>array('4'))),
	array('amount_mode'=>array(1=>'custom',2=>'reset')), array('action'=>'confirm')) as $badPost) {
	fails(static function () use ($state,$apply,$evaluate,$badPost) { msmUpdateAmounts($state,$badPost+$apply,$evaluate); }, 'MSMInvalidForm');
}
$ordinaryPost = array('description'=>'{Member type}','common'=>'2027-01-01','sendmail'=>'1',
	'start'=>array(1=>'2026-01-10',2=>'2026-01-10'),'end'=>array(1=>'2026-02-09',2=>'2026-02-09'));
$conf->global->MEMBER_SUBSCRIPTION_SUGGEST_END_OF_MONTH = 1;
foreach (array('refresh','common','calendar','reset:1') as $action) {
	$refreshed = $evaluate(msmUpdatePreview($updated, array('action'=>$action,'revision'=>'9') + $ordinaryPost));
	verify($refreshed['amount_overrides'] === $updated['amount_overrides'] && $refreshed['rows'][1]['amount'] === '0'
		&& $refreshed['options']['sendmail'], 'AMT ordinary edits preserve overrides '.$action);
}
unset($conf->global->MEMBER_SUBSCRIPTION_SUGGEST_END_OF_MONTH);
$invalid = $apply; $invalid['amount_value'][2] = '';
fails(static function () use ($state,$invalid,$evaluate) { msmUpdateAmounts($state,$invalid,$evaluate); }, 'MSMAmountInvalid');
verify($state['amount_editing'] && $state['amount_overrides'] === array(1=>'20'), 'AMT invalid apply is atomic and keeps the editor unresolved');
$cancelled = msmUpdateAmounts($state,array('action'=>'amount_cancel','revision'=>'8'),$evaluate);
verify(!$cancelled['amount_editing'] && $cancelled['amount_overrides'] === $state['amount_overrides'], 'AMT cancels only editing');
$reset = $apply; $reset['amount_mode'][1] = 'default'; $reset['amount_value'][1] = '';
$amountService->type->amount = '140';
$restored = msmUpdateAmounts($state,$reset,$evaluate);
verify($restored['amount_overrides'] === array(2=>'120') && $restored['rows'][1]['amount'] === 140.0, 'AMT-07 restore freshly resolved default');
$amountService->deny = true;
fails(static function () use ($state,$apply,$evaluate) { msmUpdateAmounts($state,$apply,$evaluate); }, 'MSMAmountReview');
$amountService->deny = false;
$conf->global->MAIN_MAX_DECIMALS_UNIT = '0';
$state['amount_overrides'][1] = '9.25';
$staleAmount = $evaluate($state);
verify($staleAmount['rows'][1]['amount'] === null && $staleAmount['amount_overrides'][1] === '9.25', 'AMT changed precision retains invalid intent without fallback');
fails(static function () use ($staleAmount) { msmRequireValidOverrides($staleAmount); }, 'MSMAmountReview');
verify(msmUpdateAmounts($staleAmount,$reset,$evaluate)['rows'][1]['amount'] === 140.0, 'AMT reset recovers invalid applied intent');
foreach (array('confirm','processing','done') as $phase) {
	$wrongPhase = array('phase'=>$phase) + $state;
	fails(static function () use ($wrongPhase,$apply,$evaluate) { msmUpdateAmounts($wrongPhase,$apply,$evaluate); }, 'MSMInvalidForm');
}
foreach (array(array(2,1),array(1,2)) as list($actor,$entity)) {
	fails(static function () use ($key,$state,$actor,$entity) { msmReadPreview(array('msm_previews'=>array($key=>$state)),$key,$actor,$entity,dol_now()); }, 'MSMInvalidRun');
}
$editor = msmRenderPreview($state,$key);
verify(strpos($editor,'id="msm-amount-form"') !== false && strpos($editor,'amount_mode[2]') !== false
	&& strpos($editor,'amount_cancel') !== false && strpos($editor,'value="confirm"') === false, 'AMT unresolved editor has only apply and cancel');

$context = $state;
$context['ids'][] = 3;
$context['rows'][3] = array_replace($state['rows'][1], array('member'=>'Ineligible witness', 'amount'=>null, 'default_amount'=>null, 'errors'=>array('Ineligible'), 'status'=>'error'));
$context['rows'][1]['thirdparty'] = 'Linked customer witness';
$context['rows'][1]['invoice'] = array('customer_id'=>4,'create_customer'=>false,'date'=>'2090-01-01','term'=>7,
	'term_label'=>'INVOICE PLAN WITNESS','product'=>0,'vat'=>19);
$context['options']['description'] = 'Description witness';
$langs->tab_translate['MSMInvoicePlanDetails'] = '%s / %s / %s / %s / %s';
$normal = msmRenderPreview(array_replace($context, array('amount_editing'=>false)),$key);
$editor = msmRenderPreview($context,$key,array(1=>array('mode'=>'custom','value'=>'<bad>')));
verify(substr_count($normal,'value="amount_edit"') === 1 && strpos($normal,'value="amount_edit"') < strpos($normal,'<table')
	&& substr_count($normal,'value="refresh"') === 2, 'UX-98-01 edit sits above one table; two refresh actions remain');
foreach (array($normal,$editor) as $view) {
	verify(substr_count($view,'<table') === 1 && substr_count($view,'data-member=') === 3 && strpos($view,'Ineligible witness') !== false
		&& strpos($view,'Linked customer witness') !== false && strpos($view,'Description witness') !== false
		&& strpos($view,'INVOICE PLAN WITNESS') !== false, 'UX-98-02 complete preview context');
}
verify(substr_count($editor,'form="msm-amount-form"') === 4 && strpos($editor,'name="amount_mode[3]"') === false
	&& strpos($editor,'&lt;bad&gt;') !== false && strpos($editor,'value="refresh"') === false
	&& strpos($editor,'name="start[2]"') !== false && strpos($editor,' readonly') !== false
	&& strpos($editor,'value="amount_apply"') < strpos($editor,'<table'), 'UX-98-02 inline eligible inputs and read-only ordinary controls');
unset($langs->tab_translate['MSMInvoicePlanDetails']);
$legacy = array_replace($state,array('format'=>4,'phase'=>'confirm','options'=>array('invoice'=>true,'sendmail'=>true,'autocreate'=>true)));
$migrated = msmUpgradePreview($legacy);
verify($migrated['format'] === 5 && $migrated['phase'] === 'preview' && $migrated['revision'] === 9
	&& $migrated['options'] === $legacy['options'] && !$migrated['amount_overrides'], 'AMT-08 migration requires fresh consent and retains format-4 options');
foreach (array('processing','done') as $phase) {
	$consumed = array_replace($legacy,array('phase'=>$phase));
	verify(msmUpgradePreview($consumed) === $consumed, 'AMT existing consumed session remains untouched '.$phase);
}
$conf->global = $originalGlobals; $langs = $originalLangs;
echo "AMT strict locale, preview state and editor assertions passed.\n";
echo $passed." assertions passed (Core ".DOL_VERSION." calendar APIs, synthetic business data; no database connection).\n";
