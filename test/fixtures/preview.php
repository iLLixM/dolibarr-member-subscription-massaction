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
date_default_timezone_set('UTC'); // Core calendar doubles store UTC timestamps.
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
// Standalone consumers must not depend on settings left behind by a suite.
$precision = (object) array('MAIN_MAX_DECIMALS_UNIT'=>'2','MAIN_MAX_DECIMALS_TOT'=>'2','MAIN_MAX_DECIMALS_SHOWN'=>'2');
$conf = (object) array('entity' => 1, 'global' => $precision, 'modules' => array('member' => 1, 'invoice' => 1, 'societe' => 1), 'cache' => array(), 'currency' => 'EUR', 'tzuserinputkey' => 'gmt', 'tzuserdisplaykey' => 'gmt', 'format_date_short' => '%m/%d/%Y');
$conf->file = (object) array('dol_document_root' => array('main' => DOL_DOCUMENT_ROOT));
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
