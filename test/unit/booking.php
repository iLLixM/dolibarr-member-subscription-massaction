<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
// Version labels below exercise unknown contracts on pinned source, not real releases.
if (($argv[1] ?? '') === '--r16-version') { define('DOL_VERSION', $argv[2]); }
// Reuse the real V22 API bootstrap and synthetic preview fixtures, never main/conf/DB.
require_once __DIR__.'/preview.php';
require_once __DIR__.'/../../class/booking.class.php';
require_once __DIR__.'/../../class/bookingmember.class.php';
require_once __DIR__.'/../../class/mail.class.php';
require_once __DIR__.'/../../lib/booking.lib.php';
require_once __DIR__.'/../../lib/booking_renderer.lib.php';
require_once __DIR__.'/../fixtures/database_state.php';
require_once __DIR__.'/../fixtures/profile.php';
$baseline = $passed;
class BookingDatabase extends PreviewDatabase
{
	use DatabaseStateModel;
	public function __construct() { $this->observationInit(); }
	public $type = 'mysqli'; public $transaction_opened = 0; public $active = false;
	public $saved = null; public $datefin = null; public $commitFail = false; public $rollbackFail = false;
	public $events = array(); public $lockFail = false; public $engine = 'InnoDB';
	public function escape($s) { return $s; }
	public function begin() { $this->events[] = 'begin'; if ($this->transaction_opened === 0) { $this->modelBegin(); } $this->transaction_opened++; $this->active = true; return 1; }
	public function commit() { $this->events[] = 'commit'; if ($this->commitFail && $this->transaction_opened === 1) { return 0; } $this->transaction_opened--; if (!$this->transaction_opened) { $this->modelEnd('COMMITTED'); $this->active = false; } return 1; }
	public function rollback() { $this->events[] = 'rollback'; $this->modelEnd('ROLLED BACK'); $this->transaction_opened = 0; $this->active = false; $this->saved = null; return !$this->rollbackFail; }
	public function query($sql)
	{
		$this->queries[] = $sql;
		$observed = $this->observationQuery($sql);
		if ($observed !== null) { return $observed; }
		if ($sql === 'SELECT @@in_transaction AS active') { $row = (object) array('active' => (int) $this->active); }
		elseif (strpos($sql, 'SELECT ENGINE AS engine') === 0) { $row = (object) array('engine' => $this->engine); }
		elseif (strpos($sql, 'FOR UPDATE') !== false) { if ($this->lockFail) { return false; } $this->events[] = 'lock'; $row = (object) array('rowid' => 1, 'fk_adherent_type' => 1); }
		elseif (strpos($sql, 'SELECT fk_adherent, fk_type') === 0) { $row = $this->saved; }
		elseif (strpos($sql, 'SELECT datef FROM') === 0 || strpos($sql, 'SELECT MAX(datef) AS datef FROM') === 0) { $row = (object) array('datef' => $this->datefin); }
		elseif (strpos($sql, 'SELECT datefin FROM') === 0) { $row = (object) array('datefin' => $this->datefin); }
		else { throw new LogicException('Unexpected booking query '.$sql); }
		return (object) array('rows' => $row ? array($row) : array());
	}
}
class BookingMemberDouble extends Adherent
{
	public $msmEndUpdate = 1; public $msmCoreEnd; public $mode = ''; public $arguments;
	public $subscriptionId = 9;
	public function subscription($date, $amount, $accountid = 0, $operation = '', $label = '', $num_chq = '', $emetteur_nom = '', $emetteur_banque = '', $datesubend = 0, $fk_type = null, $ref_ext = '')
	{
		$this->arguments = func_get_args(); $this->db->events[] = 'subscription';
		$this->db->begin(); $this->db->begin(); $this->db->commit(); $this->db->begin(); $this->db->commit(); $this->db->commit();
		$this->db->saved = (object) array('fk_adherent' => $this->id, 'fk_type' => $fk_type, 'subscription' => $amount, 'dateadh' => $this->db->idate($date), 'datef' => $this->db->idate($datesubend), 'note' => $label);
		$this->db->datefin = $this->db->saved->datef;
		if ($this->mode === 'r16') { $this->msmEndUpdate = -1; }
		if ($this->mode === 'wrong_amount') { $this->db->saved->subscription++; }
		if ($this->mode === 'historical') { $this->db->datefin = '2030-12-31 00:00:00'; }
		$this->msmCoreEnd = $this->db->datefin; $this->datefin = strtotime($this->msmCoreEnd);
		if ($this->mode === 'wrong_observed') { $this->msmCoreEnd = '2041-01-01 00:00:00'; }
		if ($this->mode === 'depth') { $this->db->transaction_opened = 0; $this->db->active = false; }
		if ($this->mode === 'fail') { return -1; }
		return $this->subscriptionId;
	}
}
class BookingPreviewDouble
{
	public $row;
	public function previewSubscriptionWithOptions(...$args) { return $this->row; }
}
class BookingServiceDouble extends MsmBookingService
{
	use ProfileBookingFixture;
	public $object; public $reader;
	public function __construct($db, $state = null) { $this->profileDb = $db; parent::__construct($db, $state ?? new SyntheticDatabaseState($db)); }
	public function observer() { return $this->databaseState; }
	protected function currentUser($user, $coreGuarded = false) { return $user; }
	protected function member($id) { $this->object->id = $id; return $this->object; }
	protected function preview($member) { return $this->reader; }
}
function bookingFixture()
{
	$db = new BookingDatabase(); $member = new BookingMemberDouble($db); $member->id = 1; $member->typeid = 1; $member->entity = 1; $member->email = 'synthetic@example.invalid';
	$reader = new BookingPreviewDouble();
	$reader->row = array('start' => stamp('2026-10-10'), 'end' => stamp('2027-10-09'), 'amount' => 24.5, 'description' => 'Synthetic fee', 'fingerprint' => 'same', 'errors' => array(), 'overlaps' => array());
	$service = new BookingServiceDouble($db); $service->object = $member; $service->reader = $reader;
	return array($db, $service, $reader->row);
}
$options = array('invoice' => false, 'autocreate' => false, 'sendmail' => false, 'description' => 'Synthetic fee');
$user = new PreviewUser(); $conf->modules['member'] = 1; $conf->global = new stdClass();
foreach (array('', 'historical', 'r16', 'wrong_amount', 'wrong_observed', 'depth', 'fail') as $mode) {
	list($db, $service, $row) = bookingFixture(); $service->object->mode = $mode;
	$result = $service->book(1, $row, $options, $user, false);
	verify($result['status'] === (in_array($mode, array('', 'historical'), true) ? 'success' : ($mode === 'depth' ? 'unknown' : 'failed')), 'booking mode '.$mode);
	if ($result['status'] === 'success') { verify($db->saved->subscription === 24.5 && $service->object->arguments[2] === 0 && $service->object->arguments[3] === '', 'business API amount and no payment'); }
	elseif ($mode !== 'depth') { verify($db->saved === null && in_array('rollback', $db->events, true), 'owned rollback '.$mode); }
}
list($db, $service, $row) = bookingFixture(); $row['amount'] = 0; $service->reader->row = $row;
verify($service->book(1, $row, $options, $user, false)['status'] === 'success' && $db->saved->subscription === 0, 'zero amount booking');
foreach (array('fingerprint', 'overlap', 'duplicate', 'permission', 'invoice', 'autocreate', 'engine', 'lock') as $case) {
	list($db, $service, $row) = bookingFixture(); $opts = $options; $user->denied = array();
	if ($case === 'fingerprint') { $service->reader->row['fingerprint'] = 'changed'; }
	if ($case === 'overlap') { $service->reader->row['overlaps'] = array(array('id' => 1)); }
	if ($case === 'duplicate') { $service->reader->row['errors'] = array('SubscriptionBulkDuplicateStart'); }
	if ($case === 'permission') { $user->denied = array('adherent.cotisation.creer'); }
	if ($case === 'invoice' || $case === 'autocreate') { $opts[$case] = true; }
	if ($case === 'engine') { $db->engine = 'MyISAM'; }
	if ($case === 'lock') { $db->lockFail = true; }
	$res = $service->book(1, $row, $opts, $user, false);
	verify($res['status'] !== 'success' && !in_array('subscription', $db->events, true), 'no write '.$case);
}
$user->denied = array();
list($db, $service, $row) = bookingFixture(); $row['overlaps'] = array(array('id' => 3)); $service->reader->row = $row;
verify($service->book(1, $row, $options, $user, true)['status'] === 'success', 'explicit current overlap consent');
list($db, $service, $row) = bookingFixture(); $service->reader->row['fingerprint'] = 'changed overlap';
verify($service->book(1, $row, $options, $user, true)['status'] === 'skipped', 'changed overlap defeats old consent');
foreach (array('commit', 'rollback', 'foreign') as $case) {
	list($db, $service, $row) = bookingFixture();
	if ($case === 'commit') { $db->commitFail = true; }
	if ($case === 'rollback') { $db->rollbackFail = true; $service->object->mode = 'fail'; }
	if ($case === 'foreign') { $db->transaction_opened = 1; }
	$res = $service->book(1, $row, $options, $user, false);
	verify($res['stop'] && $res['status'] === 'unknown', 'stop ambiguous '.$case);
	if ($case === 'foreign') { verify(!$db->events, 'foreign transaction untouched'); }
}
$originalGlobals = $conf->global; $originalLangs = $langs; $originalCurrency = $conf->currency;
$conf->global = (object) array('MAIN_MAX_DECIMALS_UNIT'=>'6','MAIN_MAX_DECIMALS_TOT'=>'6','MAIN_MAX_DECIMALS_SHOWN'=>'6...');
$langs = new Translate(DOL_DOCUMENT_ROOT, $conf); $langs->setDefaultLang('en_US'); $langs->load('main');
foreach (array('mariadb','mysql') as $family) {
	foreach (array('default','zero','reduced','increased','default-changed','override-changed','context-changed','amount-changed','currency','precision') as $case) {
		list($amountDb, $amountFlow) = bookingFixture();
		$amountDb->family = $family;
		$amountFlow->reader = new PreviewFixtureService(new PreviewDatabase(), new PreviewMember());
		$amountFlow->reader->type = (object) array('duration'=>'1y','label'=>'Annual','amount'=>'120','status'=>1,'subscription'=>1);
		$override = array('default'=>null,'zero'=>'0','reduced'=>'60.123456','increased'=>'180.25')[$case] ?? '60.123456';
		if ($case === 'default') { $override = null; }
		$display = null;
		$confirmed = $amountFlow->reader->previewSubscriptionWithOptions($user,stamp('2027-01-01'),false,false,null,false,$options['description'],$display,null,$override);
		if ($case === 'default-changed') { $amountFlow->reader->type->amount = '121'; }
		if ($case === 'override-changed') { $confirmed['amount_override'] = '70'; }
		if ($case === 'context-changed') { $confirmed['amount_context']['currency'] = 'USD'; }
		if ($case === 'amount-changed') { $confirmed['amount'] = '20'; }
		if ($case === 'currency') { $conf->currency = 'USD'; }
		if ($case === 'precision') { $conf->global->MAIN_MAX_DECIMALS_TOT = '2'; }
		$outcome = $amountFlow->book(1,$confirmed,$options,$user,false);
		$conf->currency = $originalCurrency; $conf->global->MAIN_MAX_DECIMALS_TOT = '6';
		if (in_array($case,array('default','zero','reduced','increased'),true)) {
			verify($outcome['status'] === 'success' && $outcome['amount'] === ($override ?? 120.0)
				&& $amountDb->saved->subscription === $outcome['amount'], 'AMT-01–04/10 effective amount after locked real preview '.$family.' '.$case);
		} else {
			verify($outcome['status'] === 'skipped' && !in_array('subscription',$amountDb->events,true)
				&& $outcome['rollback'] === 'confirmed', 'AMT-09 copied fingerprint or changed context cannot book '.$family.' '.$case);
		}
	}
}
$conf->global = $originalGlobals; $langs = $originalLangs;
echo "AMT locked booking revalidation assertions passed.\n";

// Request consumption and server-held selection. No database operations here.
$state = array('phase' => 'confirm', 'revision' => 7, 'ids' => array(1), 'options' => $options, 'rows' => array(1 => $row));
$post = array('action' => 'book', 'revision' => '7');
$consumed = msmConsumeConfirmation($state, $post); verify($consumed['phase'] === 'processing', 'consume before effects');
fails(static function () use ($consumed, $post) { msmConsumeConfirmation($consumed, $post); }, 'MSMInvalidForm');
$invoiceState = $state; $invoiceState['options']['invoice'] = true; $invoiceState['options']['autocreate'] = true;
$invoiceConsumed = msmConsumeConfirmation($invoiceState, $post);
verify($invoiceConsumed['phase'] === 'processing' && $invoiceConsumed['options']['invoice'] && $invoiceConsumed['options']['autocreate'], 'server-held invoice consent consumed');
foreach (array('amount', 'amount_override', 'default_amount', 'amount_context', 'amount_mode', 'amount_value', 'invoice', 'autocreate', 'ids', 'email') as $field) { $bad = $post; $bad[$field] = '1'; fails(static function () use ($state, $bad) { msmConsumeConfirmation($state, $bad); }, 'MSMInvalidForm'); }
$bad = $post; $bad['overlap'] = array(999 => '1'); fails(static function () use ($state, $bad) { msmConsumeConfirmation($state, $bad); }, 'MSMInvalidForm');
// Mail hooks use the production dispatcher, but never a transport or real hook loader.
class MailHooksDouble
{
	public $throws = false; public $code = 0; public $replace = false; public $changeEmail = false; public $seen;
	public function executeHooks($name, $parameters, &$object, &$action)
	{
		$this->seen = array($name, $parameters, $action); if ($this->replace) { $object = clone $object; $action = 'replaced'; }
		if ($this->throws) { throw new RuntimeException('Synthetic hook uncertainty'); }
		if ($this->changeEmail) { $object->email = 'different@example.invalid'; }
		return $this->code;
	}
}
class MailDouble extends MsmSubscriptionMail
{
	protected function permitted($user) { return MsmPreviewService::canCreateSubscriptionWithOptions($user); }
	public $manager; public $delivered = 0; public $outcome = 'transport';
	protected function hooks() { return $this->manager; }
	protected function deliver($member, array $row, $user, &$isolatedSmtpFailure = null) { $this->delivered++; return $this->outcome; }
}
$hookmanager = (object) array('old' => true); $oldHook = $hookmanager; $oldLangs = $langs;
foreach (array('off', 'transport', 'negative', 'positive', 'exception', 'replace', 'redirect', 'missing', 'disabled', 'failed') as $case) {
	list($db, $service, $row) = bookingFixture(); $mail = new MailDouble($db); $mail->manager = new MailHooksDouble();
	$expected = 'transport'; $selected = true;
	if ($case === 'off') { $selected = false; $expected = 'not_selected'; }
	if ($case === 'negative') { $mail->manager->code = -1; $expected = 'failed'; }
	if ($case === 'positive') {
		$mail->manager->code = 1; $expected = 'hook';
		$row['amount'] = $row['amount_override'] = '73.123456';
	}
	if ($case === 'exception') { $mail->manager->throws = true; $expected = 'unknown'; }
	if ($case === 'replace') { $mail->manager->replace = true; }
	if ($case === 'redirect') { $mail->manager->changeEmail = true; $expected = 'failed'; }
	if ($case === 'missing') { $service->object->email = ''; $expected = 'missing'; }
	if ($case === 'disabled') { $conf->global->MAIN_DISABLE_ALL_MAILS = 1; $expected = 'disabled'; }
	if ($case === 'failed') { $mail->outcome = 'failed'; $expected = 'failed'; }
	verify($mail->send($service->object, $row, $user, $selected) === $expected, 'mail '.$case);
	if ($mail->manager->seen) {
		verify($mail->manager->seen[1] === array('datesubscription' => $row['start'], 'amount' => $row['amount'], 'accountid' => 0, 'ccountid' => 0, 'operation' => '', 'label' => $row['description'], 'num_chq' => '', 'emetteur_nom' => '', 'emetteur_banque' => '', 'datesubend' => $row['end'], 'invoice' => null), 'complete Core mail hook contract '.$case);
	}
	verify($hookmanager === $oldHook && $langs === $oldLangs, 'mail context restored '.$case);
	if (!in_array($case, array('transport', 'replace', 'failed'), true)) { verify($mail->delivered === 0, 'no standard transport '.$case); }
	$conf->global = new stdClass();
}
class BatchServiceDouble
{
	public $calls = 0; public $outcomes;
	public function book(...$args) { $this->calls++; return array_shift($this->outcomes); }
}
class BatchMailDouble
{
	public $calls = 0;
	public function send(...$args) { $this->calls++; return 'failed'; }
}
$ok = array('status' => 'success', 'message' => 'MSMBooked', 'id' => 9, 'amount' => 12, 'mail' => 'unknown', 'stop' => false, '_member' => new stdClass());
$failed = array('status' => 'failed', 'message' => 'MSMBookingFailed', 'id' => 0, 'amount' => 0, 'mail' => 'not_selected', 'stop' => false);
$state['ids'] = array(1,2); $state['rows'] = array(1 => $row, 2 => $row); $state['options']['sendmail'] = true;
$state = msmConsumeConfirmation($state, $post); $service = new BatchServiceDouble(); $service->outcomes = array($failed, $ok); $mail = new BatchMailDouble(); $saved = array();
$done = msmProcessBooking($state, $service, $mail, $user, static function ($s) use (&$saved) { $saved[] = $s; });
verify($service->calls === 2 && $mail->calls === 1 && $done['results'][2]['status'] === 'success' && $done['results'][2]['mail'] === 'failed', 'per-member failure isolation and mail failure after booking');
verify($saved[1]['results'][2]['status'] === 'success' && $saved[1]['results'][2]['mail'] === 'unknown', 'persist committed uncertainty before mail');
fails(static function () use ($done, $post) { msmConsumeConfirmation($done, $post); }, 'MSMInvalidForm');
$failed['status'] = 'unknown'; $failed['stop'] = true; $service->outcomes = array($failed, $ok); $service->calls = 0; $mail->calls = 0;
$done = msmProcessBooking($state, $service, $mail, $user, static function ($s) {});
verify($service->calls === 1 && $mail->calls === 0 && $done['results'][2]['status'] === 'not_processed' && $done['batch_stop'], 'C04-04/CPC-02 unknown commit stops batch and mail');
// Failure to persist a post-commit checkpoint prevents any mail or later booking.
$service->outcomes = array($ok, $ok); $service->calls = 0; $mail->calls = 0;
try {
	msmProcessBooking($state, $service, $mail, $user, static function ($s) { throw new RuntimeException('checkpoint failed'); });
	throw new LogicException('Expected checkpoint failure');
} catch (RuntimeException $e) {
	verify($e->getMessage() === 'checkpoint failed' && $service->calls === 1 && $mail->calls === 0, 'checkpoint failure stops mail and later writes');
}
// R16 observer invokes the actual V22 update_end_date implementation against a failing DB double.
class EndUpdateFailureDatabase extends BookingDatabase
{
	public function jdate($value) { return strtotime($value); }
	public function query($sql)
	{
		if (strpos($sql, 'SELECT rowid, datec as dateop') === 0) { return (object) array('rows' => array((object) array('rowid' => 1, 'dateop' => '2026-01-01', 'datedeb' => '2026-01-01', 'datefin' => '2026-12-31'))); }
		if (strpos($sql, 'UPDATE test_adherent SET') === 0) { return false; }
		return parent::query($sql);
	}
}
$observerDb = new EndUpdateFailureDatabase(); $observer = new MsmBookingMember($observerDb); $observer->id = 1;
verify($observer->update_end_date($user) === -1 && $observer->msmEndUpdate === -1, 'R16 actual V22 failed update observed');
// C1-01: execute the selected real Core update_end_date(), not a rewritten policy.
// SQL is interpreted only in memory; no connection or application bootstrap exists.
class CoreEndDatabase extends BookingDatabase
{
	public $prior = array();
	// Match Core empty-date conventions without converting NULL to epoch.
	public function jdate($value) { return ($value === null || $value === '') ? $value : strtotime($value); }
	private function periodsByStart()
	{
		$rows = $this->prior;
		if ($this->saved) { $rows[] = array('dateadh' => $this->saved->dateadh, 'datef' => $this->saved->datef); }
		foreach ($rows as $i => &$r) { $r['position'] = $i; } unset($r);
		// The Core SQL has no tie-breaker: model either possible returned tie order.
		usort($rows, static function ($a, $b) { return strcmp($b['dateadh'], $a['dateadh']) ?: $a['position'] <=> $b['position']; });
		return $rows;
	}
	public function query($sql)
	{
		if (strpos($sql, 'SELECT rowid, datec as dateop') === 0) {
			return (object) array('rows' => array_map(static function ($r) {
				return (object) array('rowid' => $r['position'] + 1, 'dateop' => $r['dateadh'], 'datedeb' => $r['dateadh'], 'datefin' => $r['datef']);
			}, $this->periodsByStart()));
		}
		if ($sql === 'UPDATE test_adherent SET datefin=null WHERE rowid = 1') { $this->datefin = null; return true; }
		if (preg_match("/^UPDATE test_adherent SET datefin='([^']+)' WHERE rowid = 1$/D", $sql, $match)) {
			$this->datefin = $match[1]; return true;
		}
		if (strpos($sql, 'SELECT MAX(datef) AS datef FROM') === 0 || strpos($sql, 'SELECT datef FROM') === 0) {
			$rows = $this->periodsByStart();
			$end = strpos($sql, 'MAX(datef)') !== false ? max(array_column($rows, 'datef')) : $rows[0]['datef'];
			$this->queries[] = $sql;
			return (object) array('rows' => array((object) array('datef' => $end)));
		}
		return parent::query($sql);
	}
}
class CoreEndMemberDouble extends BookingMemberDouble
{
	public $corruptEnd = false; public $corruptObserver = false; public $observerMode = '';
	public function subscription($date, $amount, $accountid = 0, $operation = '', $label = '', $num_chq = '', $emetteur_nom = '', $emetteur_banque = '', $datesubend = 0, $fk_type = null, $ref_ext = '')
	{
		$id = parent::subscription($date, $amount, $accountid, $operation, $label, $num_chq, $emetteur_nom, $emetteur_banque, $datesubend, $fk_type, $ref_ext);
		$observer = new MsmBookingMember($this->db); $observer->id = $this->id;
		$this->msmEndUpdate = $observer->update_end_date($GLOBALS['user']);
		$this->msmCoreEnd = $observer->msmCoreEnd; $this->datefin = $observer->datefin;
		if ($this->observerMode === 'missing') { $this->msmEndUpdate = null; $this->msmCoreEnd = null; }
		if ($this->observerMode === 'failed') { $this->msmEndUpdate = -1; }
		if ($this->observerMode === 'object') { $this->datefin = stamp('2042-01-01'); }
		if ($this->observerMode === 'observed') { $this->msmCoreEnd = '2042-01-01 00:00:00'; }
		if ($this->observerMode === 'empty-object') { $this->datefin = ''; }
		if ($this->observerMode === 'empty-storage') { $this->db->datefin = ''; }
		if ($this->corruptEnd) { $this->db->datefin = '2040-01-01 00:00:00'; }
		if ($this->corruptObserver) {
			// Synthetic alternative Core policy: observer/object/storage agree, while
			// neither historical SQL contract would select this end. No real Core changed.
			$this->db->datefin = $this->msmCoreEnd = '2040-01-01 00:00:00';
			$this->datefin = strtotime($this->msmCoreEnd);
		}
		return $id;
	}
}
$coreUsesMaxEnd = strpos(file_get_contents(DOL_DOCUMENT_ROOT.'/adherents/class/adherent.class.php'), '$dateendmember') !== false;
foreach (array('older-longer', 'newer-longer', 'equal-start-long-first', 'equal-start-short-first', 'wrong-stored-end', 'different-core-policy') as $case) {
	list($unused, $service, $row) = bookingFixture();
	$db = new CoreEndDatabase(); $service = new BookingServiceDouble($db);
	$service->object = new CoreEndMemberDouble($db); $service->object->id = 1; $service->object->typeid = 1;
	$service->object->corruptEnd = $case === 'wrong-stored-end';
	$service->object->corruptObserver = $case === 'different-core-policy';
	$row['start'] = stamp('2030-06-01'); $row['end'] = stamp('2030-06-30');
	$row['overlaps'] = array(array('id' => 2));
	$db->prior = array(array('dateadh' => '2030-01-01 00:00:00', 'datef' => '2030-12-31 00:00:00'));
	$expectedEnd = $coreUsesMaxEnd ? '2030-12-31' : '2030-06-30';
	if ($case === 'newer-longer') { $row['end'] = stamp('2031-05-31'); $expectedEnd = '2031-05-31'; }
	if (strpos($case, 'equal-start') === 0) {
		$db->prior[0]['dateadh'] = '2030-06-01 00:00:00';
		$db->prior[] = array('dateadh' => '2030-06-01 00:00:00', 'datef' => '2030-08-31 00:00:00');
		if ($case === 'equal-start-short-first') { $db->prior = array_reverse($db->prior); }
		$expectedEnd = $coreUsesMaxEnd || $case === 'equal-start-long-first' ? '2030-12-31' : '2030-08-31';
	}
	$service->reader = new BookingPreviewDouble(); $service->reader->row = $row;
	$outcome = $service->book(1, $row, $options, $user, true);
	if ($case === 'different-core-policy' && MsmCoreCompatibility::current()['latest_end'] === null) {
		verify($outcome['status'] === 'success' && $db->datefin === '2040-01-01 00:00:00', 'unverified consistent novel Core end commits');
		verify($db->transaction_opened === 0 && !$db->active && !in_array('rollback', $db->events, true), 'unverified novel Core owned commit');
	} elseif ($case === 'wrong-stored-end' || $case === 'different-core-policy') {
		verify($outcome['message'] === 'MSMConsistencyError' && $outcome['rollback'] === 'confirmed' && $db->saved === null, 'R16 corrupt stored end rolls back');
	} else {
		verify($outcome['status'] === 'success' && $db->datefin === $expectedEnd.' 00:00:00', 'R16 actual Core '.DOL_VERSION.' '.$case);
		verify($db->transaction_opened === 0 && !$db->active && !in_array('rollback', $db->events, true), 'R16 owned commit '.$case);
	}
}

// PR11-F01: latest-start Core can legitimately select a later NULL history row.
// MAX-end Core ignores that NULL and keeps the booked positive end. The actual
// pinned update_end_date() executes through MsmBookingMember in both cases.
foreach (array('mariadb', 'mysql') as $family) {
foreach (array('', 'empty-object', 'empty-storage', 'missing', 'failed', 'object', 'observed', 'storage') as $mode) {
	list($unused, $service, $row) = bookingFixture();
	$db = new CoreEndDatabase(); $db->family = $family; $service = new BookingServiceDouble($db);
	$service->object = new CoreEndMemberDouble($db); $service->object->id = 1; $service->object->typeid = 1;
	$service->object->observerMode = $mode;
	$service->object->corruptEnd = $mode === 'storage';
	$db->prior = array(array('dateadh' => '2032-01-01 00:00:00', 'datef' => null));
	$service->reader = new BookingPreviewDouble(); $service->reader->row = $row;
	$outcome = $service->book(1, $row, $options, $user, true);
	$valid = $mode === '' || (!$coreUsesMaxEnd && in_array($mode, array('empty-object', 'empty-storage'), true));
	verify($outcome['status'] === ($valid ? 'success' : 'failed'), 'PR11 nullable actual Core '.DOL_VERSION.' '.$mode);
	if ($valid) {
		verify($db->datefin === ($coreUsesMaxEnd ? $db->idate($row['end']) : ($mode === 'empty-storage' ? '' : null)), 'PR11 nullable Core policy preserved '.$mode);
	} else {
		verify($outcome['message'] === 'MSMConsistencyError' && $outcome['rollback'] === 'confirmed' && $db->saved === null, 'PR11 nullable inconsistency rollback '.$mode);
	}
}
}
// All-NULL histories exercise successful empty observations even on MAX-end Core.
foreach (array(null, '') as $emptyEnd) {
	$db = new CoreEndDatabase(); $db->prior = array(array('dateadh' => '2032-01-01', 'datef' => $emptyEnd));
	$observer = new MsmBookingMember($db); $observer->id = 1;
	verify($observer->msmEndUpdate === null, 'PR11 fresh observer not called');
	verify($observer->update_end_date($user) > 0 && $observer->msmEndUpdate > 0 && $observer->msmCoreEnd === null && $db->datefin === null, 'PR11 successful empty observation');
}

// Model two independent module connections contending on the same member lock.
class ContendedDatabase extends BookingDatabase
{
	public $onLock;
	public function query($sql) {
		if (strpos($sql, 'SELECT rowid, fk_adherent_type') === 0 && $this->onLock) { $callback = $this->onLock; $this->onLock = null; $callback(); }
		return parent::query($sql);
	}
}
list($otherDb, $otherService, $row) = bookingFixture(); $otherDb->lockFail = true;
$db = new ContendedDatabase(); $service = new BookingServiceDouble($db); $service->object = new BookingMemberDouble($db); $service->object->typeid = 1;
$service->reader = new BookingPreviewDouble(); $service->reader->row = $row;
$db->onLock = static function () use ($otherService, $otherDb, $row, $options, $user) {
	$res = $otherService->book(1, $row, $options, $user, false);
	verify($res['status'] !== 'success' && !in_array('subscription', $otherDb->events, true), 'concurrent module lock loser cannot write');
};
verify($service->book(1, $row, $options, $user, false)['status'] === 'success', 'concurrent module lock winner commits');
$otherDb->lockFail = false; $otherService->reader->row['errors'] = array('SubscriptionBulkDuplicateStart');
verify($otherService->book(1, $row, $options, $user, false)['status'] === 'skipped', 'subsequent contender checks duplicate again');
// Render production confirmation/results using hostile synthetic labels.
$conf->global->MAIN_MAX_DECIMALS_UNIT = 2; $conf->global->MAIN_MAX_DECIMALS_TOT = 2; $conf->global->MAIN_MAX_DECIMALS_SHOWN = 2;
$renderLangs = $langs;
$langs = new class {
	public function transnoentities($key, ...$values) { return $key.(in_array($key, array('Yes', 'No'), true) ? ' <&>' : '').($values ? ':'.implode('|', $values) : ''); }
	public function transnoentitiesnoconv($key, ...$values) { return $this->transnoentities($key, ...$values); }
	public function trans($key, ...$values) { return $this->transnoentities($key, ...$values); }
};
$display = array_merge($row, array('member' => '<script>alert(1)</script>', 'type' => '<type>', 'quantity' => 1, 'unit' => 'd', 'notices' => array(), 'warnings' => array(), 'thirdparty' => '', 'status' => 'ready'));
$display['invoice'] = array('date' => '2026-11-10', 'vat' => 19, 'product' => 7, 'term' => 3, 'term_label' => 'RECEP - <Immediate & safe>',
	'number_model' => 'mod_<unsafe>', 'pdf_model' => 'pdf_&unsafe', 'create_customer' => true,
	'product_snapshot' => array('ref' => 'P-<7>', 'label' => 'Service & support'), 'settings' => array('THIRDPARTY_DEFAULT_CREATE_CONTACT' => '1'));
$uiOptions = array_merge($options, array('invoice' => true, 'autocreate' => true));
$ui = array('phase' => 'confirm', 'revision' => 1, 'ids' => array(1), 'options' => $uiOptions, 'rows' => array(1 => $display), 'common' => '');
$html = msmRenderBooking($ui, str_repeat('a', 32));
verify(strpos($html, '<script>') === false && strpos($html, 'value="book"') !== false && strpos($html, 'MSMOneDay') !== false, 'confirmation escaping booking control and one-day notice');
verify(strpos($html, 'id="msm-confirm-form"') !== false && strpos($html, 'id="msm-final-submit"') !== false && strpos($html, 'id="msm-submit-status"') !== false, 'final-submit loader hooks rendered');
preg_match_all('/<button type="submit" class="button msm-footer-action"[^>]* name="action" value="([^"]+)"/', $html, $footerActions);
$backLink = ' href="'.dol_escape_htmltag(msmListUrl()).'">MSMBack</a>';
verify($footerActions[1] === array('edit', 'book') && strpos($html, '<a'.$backLink) !== false, 'Issue #65 confirmation native submit order and plain back link');
verify(strpos($html, '<input type="hidden" name="token" value="'.dol_escape_htmltag(newToken()).'">') !== false
	&& strpos($html, '<input type="hidden" name="preview" value="'.str_repeat('a', 32).'">') !== false
	&& strpos($html, '<input type="hidden" name="revision" value="1">') !== false, 'Issue #65 confirmation retains all server-bound fields');
$blocked = $ui;
$blocked['profile_notice'] = 'MSMCoreGuardedPending';
verify(strpos(msmRenderBooking($blocked, str_repeat('a', 32)), 'id="msm-final-submit" name="action" value="book" disabled>') !== false,
	'Issue #65 booking button remains disabled when refused by profile');
verify(strpos($html, 'P-&lt;7&gt; - Service &amp; support') !== false && strpos($html, 'RECEP - &lt;Immediate &amp; safe&gt;') !== false
	&& strpos($html, 'mod_&lt;unsafe&gt;') === false && strpos($html, 'pdf_&amp;unsafe') === false, 'confirmation renders escaped server-confirmed invoice profile');
verify(strpos($html, 'MSMThirdPartyContactMayBeCreated') !== false, 'confirmation warns about configured contact creation');
verify(strpos($html, 'MSMInvoicePlanModels') === false, 'technical models absent from confirmation');
$html = msmRenderPreview($ui, str_repeat('a', 32));
preg_match_all('/<button type="submit" class="button msm-footer-action"[^>]* name="action" value="([^"]+)"/', $html, $footerActions);
verify($footerActions[1] === array('refresh', 'confirm') && substr_count($html, 'msm-footer-action') === 3
	&& strpos($html, '<a'.$backLink) !== false, 'Issue #65 preview styles only the footer pair and retains plain navigation');
verify(strpos($html, 'name="sendmail"') < strpos($html, 'name="invoice"') && strpos($html, 'name="invoice"') < strpos($html, 'name="autocreate"'), 'required option order');
verify(strpos($html, 'P-&lt;7&gt; - Service &amp; support') !== false && strpos($html, 'RECEP - &lt;Immediate &amp; safe&gt;') !== false, 'preview renders escaped server-confirmed invoice profile');
verify(strpos($html, 'MSMThirdPartyContactMayBeCreated') !== false, 'preview warns about configured contact creation');
verify(strpos($html, 'MSMInvoicePlanModels') === false && strpos($html, 'mod_&lt;unsafe&gt;') === false, 'technical models absent from preview');
foreach (array(true, false) as $selected) {
	$optionsUi = $ui;
	foreach (array('sendmail', 'invoice', 'autocreate') as $option) { $optionsUi['options'][$option] = $selected; }
	$optionHtml = msmRenderBooking($optionsUi, str_repeat('a', 32));
	$expectedValue = ($selected ? 'Yes' : 'No').' &lt;&amp;&gt;';
	verify(substr_count($optionHtml, '<th scope="row">') === 3 && substr_count($optionHtml, '<td>'.$expectedValue.'</td>') === 3, 'confirmation options table escaped values '.(int) $selected);
}

/** Isolate summary and technical markup within each status cell. */
function bookingResultParts($html)
{
	preg_match_all('#<div class="msm-result-summary">(.*?)</div>(?:<div data-msm-result-detail>(.*?)</div>)?</td>#s', $html, $matches, PREG_SET_ORDER);
	return array_map(static function ($match) { return array($match[1], $match[2] ?? ''); }, $matches);
}

$conf->file = (object) array('dol_document_root' => array('main' => DOL_DOCUMENT_ROOT));
$totalGlobals = clone $conf->global;
foreach (array('UNIT','TOT','SHOWN') as $precision) { $conf->global->{'MAIN_MAX_DECIMALS_'.$precision} = '6'; }
// Compare the reported totals rather than individual amount cells.
$totalState = array('phase'=>'preview','revision'=>2,'ids'=>array(1,2,3),'common'=>'',
	'options'=>array('invoice'=>false,'sendmail'=>false,'autocreate'=>false,'description'=>'Fee'));
foreach (array(1e12, '0.000001', 99.0) as $index => $amount) {
	$id = $index+1;
	$totalState['rows'][$id] = array('member'=>'Member '.$id,'type'=>'Annual','quantity'=>1,'unit'=>'y',
		'amount'=>$amount,'start'=>stamp('2090-01-01'),'end'=>stamp('2090-12-31'),'thirdparty'=>'','description'=>'Fee',
		'errors'=>$id === 3 ? array('Ineligible') : array(),'status'=>$id === 3 ? 'error' : 'ready',
		'notices'=>array(),'warnings'=>array(),'overlaps'=>array());
	$totalState['results'][$id] = array('status'=>$id === 3 ? 'skipped' : 'success','amount'=>$amount,'id'=>$id,'mail'=>'not_selected');
}
$totalHtml = array(msmRenderPreview($totalState,str_repeat('a',32)),
	msmRenderBooking(array('phase'=>'confirm') + $totalState,str_repeat('a',32)),
	msmRenderBooking(array('phase'=>'done') + $totalState,str_repeat('a',32)));
foreach (array('MSMCounts','MSMConfirmTotals','MSMResultTotals') as $index => $label) {
	// Test the summary paragraph so an individual row cannot satisfy the assertion.
	verify(preg_match('/<p[^>]*>[^<]*'.preg_quote($label,'/').'[^<]*1 000 000 000 000,000001 EUR[^<]*<\/p>/', $totalHtml[$index]) === 1,
		'F103-01 consistent exact total in '.$label);
}
$conf->global = $totalGlobals;
$ui['phase'] = 'done'; $ui['results'] = array(1 => array('status' => 'success', 'message' => 'MSMBooked', 'id' => 9, 'amount' => 12, 'mail' => 'failed'));
$html = msmRenderBooking($ui, str_repeat('a', 32));
verify(strpos($html, 'data-msm-options') === false, 'options table absent from completed results');
verify(strpos($html, '<a class="button"'.$backLink) !== false && strpos($html, '<form') === false
	&& strpos($html, 'msm-footer-action') === false, 'Issue #65 completed results have native GET navigation and no submission');
$interrupted = $ui;
$interrupted['phase'] = 'processing';
verify(strpos(msmRenderBooking($interrupted, str_repeat('a', 32)), '<a'.$backLink) !== false, 'Issue #65 processing navigation remains plain');
list(list($summary, $details)) = bookingResultParts($html);
verify(strpos($html, '<script>') === false && strpos($summary, 'aria-label="MSMStatus_success"') !== false
	&& strpos($summary, 'Email: MailingStatusError') !== false && strpos($summary, 'MSMBooked') === false
	&& strpos($details, 'MSMBooked') !== false && strpos($details, 'MSMMail_failed') !== false
	&& strpos($html, 'value="book"') === false, 'result preserves booking success beside mail warning without replay button');
$ui['results'][1]['invoice'] = array('id' => 42, 'ref' => 'INV-<42>', 'entity' => 1, 'customer_id' => 5, 'customer_created' => true,
	'subscription_id' => 9, 'pdf' => array('status' => 'verified', 'message' => 'MSMPdfVerified'));
$html = msmRenderBooking($ui, str_repeat('a', 32), array(1 => array('invoice' => true, 'customer' => true)));
verify(strpos($html, '/compta/facture/card.php?facid=42') !== false && strpos($html, '/societe/card.php?socid=5') !== false, 'authorized invoice and created-customer links');
verify(strpos($html, 'INV-&lt;42&gt;') !== false && strpos($html, 'MSMPdfVerified') !== false && strpos($html, 'value="book"') === false, 'escaped invoice result and PDF status without replay');
$ui['results'][1] = array('status' => 'unknown', 'message' => 'MSMTransactionUnknown', 'id' => 0, 'amount' => 0, 'mail' => 'unknown', 'stop' => true,
	'rollback' => 'unconfirmed', 'diagnostic' => array('stage' => '<commit>', 'subscription_id' => 9, 'invoice_id' => 42, 'customer_id' => 5));
$unknownUi = $ui;
$html = msmRenderBooking($ui, str_repeat('a', 32));
verify(strpos($html, '&lt;commit&gt;') !== false && strpos($html, 'MSMRollbackUnconfirmed') !== false && strpos($html, 'MSMUnconfirmedIdentifier') !== false, 'unknown transaction renders reconciliation evidence');
// Narrow UI follow-up: state-specific title, no redundant cancel button, retained content.
verify(msmPageTitleKey('preview') === 'MSMTitle', 'UI preview title unchanged');
verify(msmPageTitleKey('confirm') === 'MSMConfirmTitle', 'UI separate confirmation title');
verify(msmPageTitleKey('done') === 'MSMResultsTitle', 'UI booking results title');
verify(msmPageTitleKey('processing') === 'MSMProcessingTitle', 'UI interrupted state is not completed results');
$de = file_get_contents(__DIR__.'/../../langs/de_DE/membersubscriptionmassaction.lang');
verify(strpos($de, "MSMResultsTitle=Mitgliedsbeiträge gesammelt - Buchungsergebnisse\n") !== false, 'UI exact German result title');
$ui['phase'] = 'preview'; $ui['rows'][1]['member'] = 'Synthetic Synthetic';
$html = msmRenderPreview($ui, str_repeat('a', 32));
verify(strpos($html, 'value="cancel"') === false && strpos($html, msmListUrl()) !== false, 'UI cancel removed and back link retained');
verify(strpos($html, 'Synthetic Synthetic #1') !== false, 'UI repeated name parts preserved');
$ui['phase'] = 'done'; $ui['results'][1] = array('status' => 'success', 'message' => 'MSMBooked', 'id' => 9, 'amount' => 12, 'mail' => 'not_selected');
$html = msmRenderBooking($ui, str_repeat('a', 32));
verify(strpos($html, '/adherents/subscription.php?rowid=1') !== false && strpos($html, ' #9</a>') !== false, 'UI member subscription link and contribution ID retained');
$normal = $ui;
$successResult = array('status' => 'success', 'message' => 'MSMBooked', 'id' => 9, 'amount' => 12, 'mail' => 'not_selected');
$normal['options'] = array('invoice' => false, 'sendmail' => false);
$normal['results'][1] = $successResult;
$html = msmRenderBooking($normal, '');
list(list($summary, $details)) = bookingResultParts($html);
verify(strpos($summary, 'aria-label="MSMStatus_success"') !== false && strpos($summary, 'rowid=1">Subscription #9</a>') !== false
	&& strpos($summary, 'MSMBooked') === false && strpos($summary, 'MSMMail') === false && strpos($summary, 'class="warning"') === false
	&& strpos($details, 'MSMBooked') !== false && strpos($details, 'MSMMail_not_selected') !== false, 'RES-01 compact success and routine details are separate');
verify(substr_count($html, 'id="msm-result-toggle"') === 1 && strpos($html, 'id="msm-result-toggle"') < strpos($html, '<table')
	&& strpos($html, 'type="button" class="button" id="msm-result-toggle" aria-controls="msm-booking-results" aria-expanded="true" hidden') !== false
	&& strpos($html, '<div data-msm-result-detail hidden') === false, 'RES-07 one initially inactive global control and visible no-JS details');

$finance = $normal;
$finance['options'] = array('invoice' => true, 'sendmail' => true);
$finance['profile'] = array('profile' => 'CoreGuarded');
$finance['results'][1] += array('invoice' => array('id' => 42, 'ref' => 'INV-<42>', 'customer_id' => 5, 'customer_created' => true,
	'pdf' => array('status' => 'verified', 'message' => 'MSMPdfVerified')), 'attachment_status' => 'verified_for_transport',
	'completion' => 'nonterminal_acknowledged');
$finance['results'][1]['mail'] = 'transport';
foreach (array(true, false) as $allowed) {
	$html = msmRenderBooking($finance, '', array(1 => array('invoice' => $allowed, 'customer' => $allowed)));
	list(list($summary, $details)) = bookingResultParts($html);
	verify(strpos($summary, 'Invoice INV-&lt;42&gt; (#42)') !== false && (strpos($summary, 'facid=42') !== false) === $allowed
		&& strpos($summary, 'CreatedThirdParty') === false && strpos($details, 'MSMCreatedThirdParty #5') !== false
		&& (strpos($details, 'socid=5') !== false) === $allowed, 'RES-02 confirmed links and authorized plain-text fallback '.(int) $allowed);
	foreach (array('MSMBooked', 'MSMPdfVerified', 'MSMAttachment_verified_for_transport', 'MSMMail_transport', 'MSMCompletion_nonterminal_acknowledged') as $key) {
		verify(strpos($summary, $key) === false && strpos($details, $key) !== false, 'RES-03 routine evidence in details '.$key);
	}
	verify(strpos($html, 'MSMMailTotals:1|0|0') !== false && strpos($html, 'MSMResultNotice') !== false, 'RES-03 transport count and caveat preserved');
}

foreach (array('failed' => 'MSMPdfUnsafePath', 'unknown' => 'MSMPdfUnknown', 'not_processed' => 'MSMPdfNotProcessed',
	'bad_key' => 'MSMPdfInterrupted', 'absent' => 'MSMPdfInterrupted') as $status => $expected) {
	$scenario = $finance;
	$scenario['results'][1]['invoice']['pdf'] = $status === 'absent' ? null : array('status' => $status, 'message' => $expected);
	$scenario['results'][1]['mail'] = 'attachment_missing';
	$scenario['results'][1]['attachment_status'] = 'missing';
	$html = msmRenderBooking($scenario, '', array(1 => array('invoice' => true)));
	list(list($summary, $details)) = bookingResultParts($html);
	verify(strpos($summary, $expected) !== false && strpos($summary, 'MSMMail_attachment_missing') !== false
		&& strpos($summary, 'MSMAttachment_missing') !== false && strpos($summary, 'facid=42') !== false
		&& strpos($summary, 'aria-label="MSMStatus_success"') !== false && strpos($details, $expected) === false
		&& strpos($html, 'MSMResultTotals:1|0|0|0|') !== false && strpos($html, 'MSMInvoiceTotals:1|1|0|1') !== false,
		'RES-04 visible PDF and attachment warnings preserve booked outcome '.$status);
}

foreach (array('hook' => 'verified_before_hook', 'failed' => 'not_sent', 'missing' => 'not_sent', 'disabled' => 'not_sent',
	'denied' => 'not_sent', 'unknown' => 'unknown', 'attachment_missing' => 'missing', 'not_processed' => 'not_processed',
	'unrecognized' => 'unknown') as $mail => $attachment) {
	$scenario = $finance;
	$scenario['results'][1]['mail'] = $mail;
	$scenario['results'][1]['attachment_status'] = $attachment;
	list(list($summary, $details)) = bookingResultParts(msmRenderBooking($scenario, ''));
	$expected = $mail === 'failed' ? 'Email: MailingStatusError' : 'MSMMail_'.($mail === 'unrecognized' ? 'unknown' : $mail);
	verify(strpos($summary, $expected) !== false && strpos($summary, 'rowid=1') !== false
		&& strpos($summary, 'Invoice INV-') !== false && strpos($summary, 'MSMMail_transport') === false, 'RES-04 visible mail outcome '.$mail);
	if ($mail === 'hook') {
		verify(strpos($summary, 'MSMAttachment_verified_before_hook') !== false && strpos($details, 'MSMAttachment_verified_for_transport') === false,
			'RES-04 verified pre-hook attachment does not imply actual attachment transport');
	}
}

foreach (array(
	'transport and missing attachment' => array('transport', 'missing'),
	'hook and verified transport' => array('hook', 'verified_for_transport'),
	'transport and unattempted attachment' => array('transport', 'not_processed'),
	'failed mail and incompatible attachment' => array('failed', 'verified_before_hook'),
	'selected mail recorded unselected' => array('not_selected', 'verified_for_transport'),
	'required attachment recorded unselected' => array('transport', 'not_selected'),
	'required attachment recorded unnecessary' => array('transport', 'not_required'),
	'selected stopped mail and unnecessary attachment' => array('not_processed', 'not_required'),
	'unrecognized attachment' => array('transport', '<private diagnostic>'),
) as $case => list($mail, $attachment)) {
	$scenario = $finance;
	$scenario['results'][1]['mail'] = $mail;
	$scenario['results'][1]['attachment_status'] = $attachment;
	$allowed = $mail !== 'hook';
	$html = msmRenderBooking($scenario, '', array(1 => array('invoice' => $allowed, 'customer' => $allowed)));
	list(list($summary, $details)) = bookingResultParts($html);
	verify(strpos($summary, 'class="warning">MSMMailEvidenceInconsistent') !== false
		&& strpos($summary, 'MSMAttachment_') === false && strpos($summary, 'MSMMail_'.$mail) === false
		&& strpos($summary, 'MailingStatusError') === false && strpos($summary, 'MSMTerminalBatchStop') === false
		&& strpos($summary, 'MSMRollback') === false, 'F102-01 contradictory evidence is visible as uncertainty only '.$case);
	verify(strpos($details, '<q>MSMMail_'.$mail.'</q>') !== false
		&& ($attachment === '<private diagnostic>' ? strpos($html, 'private diagnostic') === false : strpos($details, '<q>MSMAttachment_'.$attachment.'</q>') !== false),
		'F102-01 recognized evidence is quoted in details '.$case);
	verify(strpos($summary, 'rowid=1">Subscription #9</a>') !== false && strpos($summary, 'Invoice INV-&lt;42&gt; (#42)') !== false
		&& (strpos($summary, 'facid=42') !== false) === $allowed && (strpos($details, 'socid=5') !== false) === $allowed
		&& strpos($html, 'MSMResultTotals:1|0|0|0|'.price(12).' EUR') !== false && strpos($html, 'MSMInvoiceTotals:1|1|1|0') !== false
		&& strpos($html, 'MSMMailTotals:0|0|1') !== false, 'F102-01 invalid mail evidence preserves business results and excludes unsupported mail counts '.$case);
}

$unselectedMail = $finance;
$unselectedMail['results'][1]['mail'] = 'not_selected';
unset($unselectedMail['results'][1]['attachment_status']);
$html = msmRenderBooking($unselectedMail, '');
list(list($summary, $details)) = bookingResultParts($html);
verify(strpos($summary, 'MSMMailEvidenceInconsistent') !== false && strpos($details, '<q>MSMMail_not_selected</q>') !== false
	&& strpos($html, 'MSMMailTotals:0|0|1') !== false, 'F102-01 selected mail recorded unselected also warns without an attachment field');

foreach (array('CoreGuarded', 'EnhancedMySQL', 'MariaDBSnapshot') as $resultProfile) {
	foreach (array(false, true) as $null) {
		$scenario = $finance;
		$scenario['profile']['profile'] = $resultProfile;
		unset($scenario['results'][1]['attachment_status'], $scenario['results'][1]['completion']);
		if ($null) { $scenario['results'][1]['attachment_status'] = null; }
		$html = msmRenderBooking($scenario, '');
		list(list($summary, $details)) = bookingResultParts($html);
		$required = $resultProfile === 'CoreGuarded';
		verify((strpos($summary, 'class="warning">MSMAttachmentStatus: MSMAttachment_unknown') !== false) === $required
			&& strpos($summary, 'MSMMailEvidenceInconsistent') === false && strpos($summary, 'rowid=1') !== false
			&& strpos($summary, 'Invoice INV-') !== false && strpos($summary, 'MSMMail_transport') === false
			&& strpos($details, 'MSMMail_transport') !== false && strpos($details, 'MSMAttachment_verified_for_transport') === false
			&& strpos($html, $required ? 'MSMMailTotals:0|0|1' : 'MSMMailTotals:1|0|0') !== false,
			'F102-01 absent/null attachment field respects recorded profile for selected invoice and mail '.$resultProfile.' '.(int) $null);
	}
}

foreach (array(
	array(true, false, 'not_selected', 'not_required'),
	array(true, false, 'not_selected', 'not_selected'),
	array(false, false, 'not_selected', 'not_required'),
	array(false, true, 'transport', 'not_required'),
) as list($withInvoice, $sendmail, $mail, $attachment)) {
	$scenario = $withInvoice ? $finance : $normal;
	$scenario['profile'] = array('profile' => 'CoreGuarded');
	$scenario['options']['sendmail'] = $sendmail;
	$scenario['results'][1]['mail'] = $mail;
	$scenario['results'][1]['attachment_status'] = $attachment;
	$html = msmRenderBooking($scenario, '');
	list(list($summary, $details)) = bookingResultParts($html);
	verify(strpos($summary, 'class="warning"') === false && strpos($details, 'MSMAttachment_'.$attachment) !== false
		&& strpos($html, 'MSMMailTotals:'.(int) $sendmail.'|0|0') !== false,
		'F102-01 unselected or unnecessary attachment is routine '.(int) $withInvoice.' '.(int) $sendmail.' '.$attachment);
}

$pendingEffects = $finance;
$pendingEffects['phase'] = 'processing';
$pendingEffects['results'][1]['mail'] = 'unknown';
$pendingEffects['results'][1]['attachment_status'] = 'not_processed';
$html = msmRenderBooking($pendingEffects, '');
list(list($summary, $details)) = bookingResultParts($html);
verify(strpos($summary, 'MSMMail_unknown') !== false && strpos($summary, 'MSMAttachment_not_processed') !== false
	&& strpos($summary, 'MSMMailEvidenceInconsistent') === false && strpos($html, 'MSMMailTotals:0|0|1') !== false,
	'F102-01 valid intermediate checkpoint combines unknown mail with no attachment attempt');

foreach (array(false, true) as $selected) {
	$scenario = $selected ? $finance : $normal;
	$scenario['results'][1]['mail'] = $scenario['results'][1]['attachment_status'] = 'not_processed';
	$scenario['results'][1]['stop'] = true;
	$scenario['results'][1]['completion'] = 'terminal_acknowledged';
	$scenario['batch_stop'] = true;
	$html = msmRenderBooking($scenario, '');
	list(list($summary, $details)) = bookingResultParts($html);
	verify(strpos($summary, 'MSMCompletion_terminal_acknowledged') !== false && strpos($html, 'MSMTerminalBatchStop') !== false
		&& strpos($summary, 'aria-label="MSMStatus_success"') !== false
		&& (strpos($summary, 'MSMMail_not_processed') !== false) === $selected
		&& (strpos($summary, 'MSMAttachment_not_processed') !== false) === $selected,
		'RES-06 last-member terminal success with selected versus unselected effects '.(int) $selected);
}

$mixed = $finance;
$mixed['phase'] = 'processing';
$mixed['batch_stop'] = $mixed['checkpoint_failed'] = true;
$mixed['rows'] = array_fill(1, 7, $display);
$mixed['results'][2] = array('status' => 'failed', 'message' => 'MSMBookingFailed', 'rollback' => 'confirmed');
$mixed['results'][3] = array('status' => 'unknown', 'message' => 'MSMTransactionUnknown', 'rollback' => 'unconfirmed',
	'completion' => 'future_state', 'diagnostic' => array('stage' => '<commit>', 'invoice_id' => '777'));
$mixed['results'][4] = array('status' => 'skipped', 'message' => 'MSMNotConfirmed', 'completion' => 'terminal_acknowledged', 'rollback' => 'confirmed');
$mixed['results'][5] = array('status' => 'not_processed', 'message' => 'MSMBatchStopped');
$mixed['results'][6] = array('status' => 'success', 'id' => '99999999999999999999999999999999', 'message' => '<unexpected>');
$html = msmRenderBooking($mixed, '');
$parts = bookingResultParts($html);
verify(strpos($parts[1][0], 'MSMStatus_failed: MSMBookingFailed') !== false && strpos($parts[1][0], 'MSMRollbackConfirmed') !== false
	&& strpos($parts[2][0], 'MSMStatus_unknown: MSMTransactionUnknown') !== false && strpos($parts[2][0], 'MSMRollbackUnconfirmed') !== false
	&& strpos($parts[2][0], 'MSMCompletionStatus: Unknown') !== false && strpos($parts[2][0], 'future_state') === false,
	'RES-05 definite rollback and conditional reconciliation remain visible');
verify(strpos($parts[2][0], '777') === false && strpos($parts[2][1], '#777') !== false && strpos($parts[2][1], '&lt;commit&gt;') !== false
	&& strpos($parts[2][1], '<a ') === false, 'RES-08 diagnostic stage/IDs remain escaped details without links');
verify(strpos($parts[3][0], 'MSMStatus_skipped: MSMNotConfirmed') !== false && strpos($parts[3][0], 'MSMCompletion_terminal_acknowledged') !== false
	&& strpos($parts[4][0], 'MSMStatus_not_processed: MSMBatchStopped') !== false && strpos($parts[4][0], 'MSMNotConfirmed') === false
	&& strpos($html, 'MSMInterrupted') !== false && strpos($html, 'MSMSessionFailure') !== false, 'RES-06 valid skipped, not processed and interruption/checkpoint notices');
verify(strpos($parts[5][0], 'MSMStatus_unknown') !== false && strpos($parts[6][0], 'MSMStatus_unknown') !== false
	&& strpos($html, '<unexpected>') === false && strpos($html, '9999999999999') === false && strpos($html, 'MSMResultTotals:1|1|1|3|'.price(12).' EUR') !== false
	&& strpos($html, 'MSMNotProcessedTotal:1') !== false, 'RES-08 safe absent/invalid results and unchanged booked total');
$legacy = $finance;
unset($legacy['results'][1]['attachment_status'], $legacy['results'][1]['completion'], $legacy['profile']);
list(list($summary, $details)) = bookingResultParts(msmRenderBooking($legacy, ''));
verify(strpos($summary, 'class="warning"') === false && strpos($summary, 'Invoice INV-') !== false
	&& strpos($details, 'MSMMail_transport') !== false, 'RES-08 historical result without separate attachment evidence preserves transport semantics');
$legacyHook = $legacy;
$legacyHook['results'][1]['mail'] = 'hook';
$html = msmRenderBooking($legacyHook, '');
list(list($summary, $details)) = bookingResultParts($html);
verify(strpos($summary, 'MSMMail_hook') !== false && strpos($summary, 'MSMAttachment_unknown') !== false
	&& strpos($details, 'MSMAttachment_verified_for_transport') === false && strpos($html, 'MSMMailTotals:0|1|0') !== false,
	'F102-01 historical invoice hook leaves attachment uncertain and preserves known hook evidence');

$legacy['results'][1]['stop'] = true;
list(list($summary, $details)) = bookingResultParts(msmRenderBooking($legacy, ''));
verify(strpos($summary, 'MSMTerminalBatchStop') !== false && strpos($summary, 'rowid=1') !== false,
	'RES-06 displayed row STOP survives without a historical batch flag');
$legacy['results'][1]['completion'] = 'future';
unset($legacy['results'][1]['stop']);
list(list($summary, $details)) = bookingResultParts(msmRenderBooking($legacy, ''));
verify(strpos($summary, 'MSMCompletionStatus: Unknown') !== false && strpos($summary, 'MSMTerminalBatchStop') === false
	&& strpos($summary, 'MSMCompletion_unknown') === false, 'RES-08 unrecognized completion does not invent a STOP');
echo "RES-01–RES-08 booking result summary/detail assertions passed.\n";
echo "F102-01 profile-aware mail and attachment presentation assertions passed.\n";

foreach (array(
	array('CoreGuarded', false, true, 'transport', 'verified_for_transport', true),
	array('CoreGuarded', false, false, 'transport', 'not_required', true),
	array('EnhancedMySQL', false, true, 'transport', null, true),
	array('EnhancedMySQL', false, true, 'hook', null, true),
	array('MariaDBSnapshot', false, true, 'transport', null, true),
	array('MariaDBSnapshot', false, true, 'hook', null, true),
	array(null, null, true, 'transport', null, false),
	array(null, null, true, 'hook', null, false),
	array('CoreGuarded', true, true, 'not_selected', null, true),
) as list($savedProfile, $selection, $invoice, $outcome, $attachment, $conflict)) {
	$scenario = $invoice ? $finance : $normal;
	$case = ($savedProfile ?? 'historical').' '.$outcome.' '.($invoice ? 'invoice' : 'contribution');
	if ($savedProfile === null) { unset($scenario['profile']); }
	else { $scenario['profile']['profile'] = $savedProfile; }
	if ($selection === null) { unset($scenario['options']['sendmail']); }
	else { $scenario['options']['sendmail'] = $selection; }
	$scenario['results'][1]['mail'] = $outcome;
	unset($scenario['results'][1]['attachment_status']);
	if ($attachment !== null) { $scenario['results'][1]['attachment_status'] = $attachment; }
	$html = msmRenderBooking($scenario, '');
	list(list($summary, $details)) = bookingResultParts($html);
	$totals = $conflict ? '0|0|1' : ($outcome === 'transport' ? '1|0|0' : '0|1|0');
	verify((strpos($summary, 'class="warning">MSMMailEvidenceInconsistent') !== false) === $conflict
		&& strpos($html, 'MSMMailTotals:'.$totals) !== false, 'F102-01 cumulative selection and pair validation '.$case);
	if ($conflict) {
		verify(strpos($details, '<q>MSMMail_'.$outcome.'</q>') !== false
			&& ($attachment === null || strpos($details, '<q>MSMAttachment_'.$attachment.'</q>') !== false)
			&& strpos($summary, 'MSMRecordedMailOutcome') === false, 'F102-01 contradictory recognized statements are retained only in details '.$case);
	}
}

foreach (array('failed', 'denied', 'hook', 'disabled', 'missing', 'attachment_missing', 'unknown', 'not_processed', 'transport') as $index => $outcome) {
	$scenario = $finance;
	$scenario['results'][1]['mail'] = $outcome;
	unset($scenario['results'][1]['attachment_status']);
	if ($index % 2) { $scenario['results'][1]['attachment_status'] = null; }
	$allowed = $index % 2 === 0;
	$html = msmRenderBooking($scenario, '', array(1 => array('invoice' => $allowed, 'customer' => $allowed)));
	list(list($summary, $details)) = bookingResultParts($html);
	$recorded = '<q>MSMMail_'.$outcome.'</q>';
	verify(strpos($summary, 'class="warning">MSMAttachmentStatus: MSMAttachment_unknown') !== false
		&& (strpos($summary, 'class="warning">MSMRecordedMailOutcome: '.$recorded) !== false) === ($outcome !== 'transport')
		&& strpos($summary, 'MSMMailEvidenceInconsistent') === false
		&& strpos($summary, 'MSMTerminalBatchStop') === false && strpos($summary, 'MSMRollback') === false
		&& strpos($html, 'value="book"') === false && strpos($details, $recorded) !== false,
		'F102-02 incomplete evidence retains qualified actionable mail information '.$outcome);
	verify(strpos($summary, 'rowid=1">Subscription #9</a>') !== false && strpos($summary, 'Invoice INV-&lt;42&gt; (#42)') !== false
		&& strpos($html, 'INV-<42>') === false && (strpos($summary, 'facid=42') !== false) === $allowed
		&& (strpos($details, 'socid=5') !== false) === $allowed && strpos($html, 'MSMInvoiceTotals:1|1|1|0') !== false
		&& strpos($html, 'MSMResultTotals:1|0|0|0|'.price(12).' EUR') !== false && strpos($html, 'MSMMailTotals:0|0|1') !== false,
		'F102-02 one warning and preserved confirmed results, escaping and access '.$outcome);
}
echo "F102-01 and F102-02 selection and incomplete mail evidence assertions passed.\n";


// Use the same domain and module search path as Core, without bootstrapping Dolibarr.
require_once __DIR__.'/../../core/modules/modMemberSubscriptionMassaction.class.php';
$module = new modMemberSubscriptionMassaction(null);
$customRoot = sys_get_temp_dir().'/msm-languages-'.bin2hex(random_bytes(8));
mkdir($customRoot, 0700);
$modulePath = $customRoot.'/membersubscriptionmassaction';
$previousRoots = $conf->file->dol_document_root;
$conf->file->dol_document_root['alt0'] = $customRoot;
try {
 verify(symlink(dirname(__DIR__, 2), $modulePath), 'isolated native module search path');
 $coreLabels = array(
  'en_US' => array('Label', 'Invoice', 'Third party', 'Contribution'),
  'fr_FR' => array('Libellé', 'Facture', 'Tiers', 'Adhésion / cotisation'),
  'de_DE' => array('Bezeichnung', 'Rechnung', 'Kunde', 'Mitgliedsbeitrag'),
 );
 foreach ($coreLabels as $locale => [$label, $invoiceLabel, $thirdPartyLabel, $subscriptionLabel]) {
  $langs = new Translate('', $conf); $langs->setDefaultLang($locale);
  $langs->loadLangs(array('main', 'members', 'bills', 'companies', 'mails'));
  $catalog = array();
  foreach (file($modulePath.'/langs/'.$locale.'/membersubscriptionmassaction.lang', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $entry) {
   if ($entry[0] !== '#') { [$key, $value] = explode('=', $entry, 2); $catalog[$key] = $value; }
  }
  verify($module->getName() === $catalog['ModuleMemberSubscriptionMassactionName']
   && $module->getDesc() === $langs->trans('MSMDescription')
   && $langs->tab_translate['MSMDescription'] === $catalog['MSMDescription'], 'native module name and description '.$locale);
  $withoutFallback = new Translate('', $conf); $withoutFallback->setDefaultLang($locale);
  $withoutFallback->load('membersubscriptionmassaction@membersubscriptionmassaction', 2);
  verify($withoutFallback->tab_translate === $catalog, 'native catalog loading without fallback '.$locale);
  verify($langs->transnoentities('Label') === $label && $langs->transnoentities('Invoice') === $invoiceLabel
   && $langs->transnoentities('ThirdParty') === $thirdPartyLabel
   && $langs->transnoentities('Subscription') === $subscriptionLabel, 'native Core labels '.$locale);
  // Issue #129: exercise the native catalog through the actual booking result views.
  $signals = array(
   'en_US' => array('transport acceptance and delivery remain unverified', 'earlier hook', 'technical error', 'interrupted runs', 'standard send calls reported success'),
   'de_DE' => array('Transportannahme und Zustellung sind unbestätigt', 'vorherige Hook', 'technischer Fehler', 'unterbrochene Läufe', 'Standardversandaufrufe meldeten Erfolg'),
   'fr_FR' => array('transport et la remise restent à confirmer', 'activité antérieure des hooks', 'erreur technique', 'traitements interrompus', 'appels d’envoi standard ayant signalé un succès'),
  )[$locale];
  $html = msmRenderBooking($finance, '');
  verify(stripos($html, dol_escape_htmltag($signals[0])) !== false && strpos($html, dol_escape_htmltag($signals[4])) !== false
   && strpos($html, 'INV-&lt;42&gt;') !== false && strpos($html, 'INV-<42>') === false,
   'M01 recorded standard send result and summary preserve evidence limits and escaping '.$locale);
  $withheld = $finance;
  $withheld['results'][1]['mail'] = 'attachment_missing';
  $withheld['results'][1]['attachment_status'] = 'missing';
  $html = msmRenderBooking($withheld, '');
  verify(stripos($html, dol_escape_htmltag($signals[1])) !== false && strpos($html, msmText('MSMAttachment_missing')) !== false
   && strpos($html, msmText('MSMStatus_success')) !== false,
   'M01 withheld standard sending retains confirmed business result and acknowledges possible hook effects '.$locale);
  verify(stripos(msmBookingResultReason('MSMInvoicePreflightDatabaseError'), dol_escape_htmltag($signals[2])) !== false
   && msmBookingResultReason('private SQL <detail>') === ''
   && strpos(msmText('MSMPreviewCapacity'), dol_escape_htmltag($signals[3])) !== false,
   'M01 localized technical and capacity messages retain finite diagnostic and interrupted-run limits '.$locale);
  // Issue #87: render native Core labels in both production views with the same snapshot.
  $localizedUi = $ui;
  $localizedUi['phase'] = 'confirm';
  $localizedUi['rows'][1]['overlaps'] = array(array('id' => 141, 'start' => '2026-03-29 01:45:00', 'end' => '2026-10-25 23:30:00'));
  $localizedUi['invoice_display'][1]['product'] = array('id' => 7, 'ref' => 'P-<7>', 'locale' => $locale, 'label' => '<Localized & service>');
  foreach (array('RECEP', '30D', 'PT_5050', 'DEP30PCTDEL', 'CUSTOM_DEP', 'LOC_CUSTOM') as $code) {
   $raw = $code === 'LOC_CUSTOM' ? '<Custom & label>' : ($code === 'CUSTOM_DEP' ? '__DEPOSIT_PERCENT__% deposit & <custom>' : 'Dictionary label');
   $localizedUi['rows'][1]['invoice']['term_label'] = $code.' - '.$raw;
   $localizedUi['invoice_display'][1]['term'] = array('id' => 3, 'code' => $code, 'label' => $raw, 'deposit' => '27.5');
   $key = 'PaymentCondition'.$code;
   $literal = $code === 'LOC_CUSTOM' ? $raw : str_replace(array('__DEPOSIT_PERCENT__', '%%'), array('27.5', '%'), $code === 'CUSTOM_DEP' ? $raw : $langs->tab_translate[$key]);
   foreach (array(msmRenderPreview($localizedUi, str_repeat('a',32)), msmRenderBooking($localizedUi, str_repeat('a',32))) as $html) {
    verify(strpos($html, dol_escape_htmltag($code.' - '.$literal.' (#3)')) !== false
     && strpos($html, 'P-&lt;7&gt; - &lt;Localized &amp; service&gt; (#7)') !== false
     && strpos($html, '__DEPOSIT_PERCENT__') === false && strpos($html, $key) === false
     && strpos($html, '<Localized & service>') === false, 'LOC-01/02 native term and escaped product in production view '.$locale.' '.$code);
   }
  }
  $staleUi = $localizedUi;
  $staleUi['invoice_display'][1]['product']['locale'] = 'other';
  $staleUi['invoice_display'][1]['term']['code'] = 'RECEP';
  $stale = msmRenderBooking($staleUi, str_repeat('a',32));
  verify(strpos($stale, 'P-&lt;7&gt; (#7)') !== false && strpos($stale, 'LOC_CUSTOM - &lt;Custom &amp; label&gt; (#3)') !== false,
   'LOC stale locale and mismatched term metadata safely use permitted fallbacks');
  $localizedUi['rows'][1]['invoice']['product'] = 0;
  verify(strpos(msmRenderPreview($localizedUi, str_repeat('a',32)), msmText('MSMInvoiceProductNone')) !== false,
   'LOC-02 no product ignores stale selection metadata');

  require_once DOL_DOCUMENT_ROOT.'/core/db/mysqli.class.php';
  $nativeDates = (new ReflectionClass(DoliDBMysqli::class))->newInstanceWithoutConstructor();
  $oldZone = date_default_timezone_get(); $oldInputZone = $conf->tzuserinputkey;
  $oldDisplayZone = $conf->tzuserdisplaykey; $oldSession = $_SESSION;
  try {
   foreach (array(array('UTC', 'gmt'), array('Europe/Berlin', 'tzserver'), array('Europe/Berlin', 'tzuserrel')) as [$serverZone, $displayZone]) {
    date_default_timezone_set($serverZone); $conf->tzuserinputkey = $conf->tzuserdisplaykey = $displayZone;
    $_SESSION['dol_tz_string'] = 'America/New_York';
    [$overlap] = $localizedUi['rows'][1]['overlaps'];
    $startDay = dol_print_date($nativeDates->jdate($overlap['start']), 'day');
    $endDay = dol_print_date($nativeDates->jdate($overlap['end']), 'day');
    $confirmation = msmRenderBooking($localizedUi, str_repeat('a',32));
    verify(strpos($confirmation, '#141 '.dol_escape_htmltag($startDay.' – '.$endDay)) !== false
     && strpos($confirmation, 'title="'.dol_escape_htmltag($overlap['start'].' – '.$overlap['end']).'"') !== false
     && strpos($confirmation, 'name="overlap[1]" value="1"') !== false && strpos($confirmation, 'value="book"') !== false,
     'LOC-04 actual Core date conversion, retained timestamps and unchanged consent '.$locale.' '.$serverZone.' '.$displayZone);
   }
  } finally {
   date_default_timezone_set($oldZone); $conf->tzuserinputkey = $oldInputZone; $conf->tzuserdisplaykey = $oldDisplayZone; $_SESSION = $oldSession;
  }
  $localizedUi['rows'][1]['overlaps'][0]['start'] = null;
  $localizedUi['rows'][1]['overlaps'][0]['end'] = '0000-00-00 00:00:00';
  $confirmation = msmRenderBooking($localizedUi, str_repeat('a',32));
  verify(strpos($confirmation, '#141 '.dol_escape_htmltag(' – ').'</div>') !== false && strpos($confirmation, '0000-00-00') === false
   && msmExistingOverlapDay('2026-02-30 12:00:00') === '' && msmExistingOverlapDay('2026-03-29 25:00:00') === '',
   'LOC-04 missing and invalid endpoints produce no date '.$locale);
  $invoiceResult = $ui;
  $invoiceResult['results'][1]['invoice'] = array('id' => 42, 'ref' => 'INV-<42>', 'customer_created' => false);
  $invoiceText = $invoiceLabel.' INV-&lt;42&gt; (#42)';
  foreach (array(true, false) as $linked) {
   $resultHtml = msmRenderBooking($invoiceResult, str_repeat('a', 32), array(1 => array('invoice' => $linked)));
   $expected = $linked ? '<a href="/compta/facture/card.php?facid=42">'.$invoiceText.'</a>' : '<span>'.$invoiceText.'</span>';
   verify(strpos($resultHtml, $expected) !== false && strpos($resultHtml, 'INV-<42>') === false
    && (strpos($resultHtml, 'facid=42') !== false) === $linked, 'Issue #65 localized and escaped invoice result '.$locale.(int) $linked);
  }
  foreach (array('ShowDetails', 'Email', 'MailingStatusError', 'Unknown', 'MSMHideDetails', 'MSMMailEvidenceInconsistent', 'MSMRecordedMailOutcome') as $key) {
   verify(isset($langs->tab_translate[$key]) && strpos(msmText($key), '%') === false, 'RES-09 native or module result label without arguments '.$locale.' '.$key);
  }
  $invoiceResult['results'][1]['mail'] = 'failed';
  $resultHtml = msmRenderBooking($invoiceResult, str_repeat('a', 32));
  list(list($summary, $details)) = bookingResultParts($resultHtml);
  verify(strpos($resultHtml, 'data-show="'.msmText('ShowDetails').'" data-hide="'.msmText('MSMHideDetails').'"') !== false
   && strpos($summary, msmText('Email').': '.msmText('MailingStatusError')) !== false
   && strpos($details, msmText('MSMMail_failed')) !== false, 'RES-09 localized toggle and mail error use native Core loading '.$locale);
  $labelBeforeEscapeTest = $langs->tab_translate['ShowDetails'];
  $langs->tab_translate['ShowDetails'] = 'Show "&<safe>"';
  verify(strpos(msmRenderBooking($invoiceResult, ''), 'data-show="Show &quot;&amp;&lt;safe&gt;&quot;"') !== false,
   'RES-09 native toggle label is escaped in the DOM attributes '.$locale);
  $langs->tab_translate['ShowDetails'] = $labelBeforeEscapeTest;
  $args = array('FIRST', 'SECOND', 'THIRD', 'FOURTH', 'FIFTH <&>');
  verify(msmText('MSMInvoicePlanDetails', ...$args) === dol_escape_htmltag(vsprintf($catalog['MSMInvoicePlanDetails'], $args))
   && strpos(msmText('MSMInvoicePlanDetails', ...$args), 'FIFTH &lt;&amp;&gt;') !== false,
   'native five-argument interpolation and escaping '.$locale);
  $dateStart = stamp('2026-11-10'); $dateEnd = stamp('2026-12-10');
  verify(msmDescription('{Member type} | {Start date} | {End date} | {Other}', 'Équipe', $dateStart, $dateEnd)
   === implode(' | ', array('Équipe', dol_print_date($dateStart, 'day'), dol_print_date($dateEnd, 'day'), '{Other}')),
   'localized dates and literal description tokens '.$locale);
  $langs->tab_translate['G2LegacySeven'] = '%s %s %s %s %s %s %s';
  // PHP 7.4 warns/returns false for missing sprintf arguments; PHP 8 throws.
  $legacyWarning = false; $legacyException = false; $legacyResult = null;
  set_error_handler(static function ($severity, $message, $file, $line) use (&$legacyWarning) {
   if (strpos($message, 'sprintf') !== false) { $legacyWarning = true; return true; }
   throw new ErrorException($message, 0, $severity, $file, $line);
  });
  try { $legacyResult = $langs->transnoentities('G2LegacySeven','1','2','3','4','5','6','7'); }
  catch (ArgumentCountError $e) { $legacyException = true; }
  finally { restore_error_handler(); }
  verify(PHP_VERSION_ID >= 80000 ? $legacyException : ($legacyWarning && $legacyResult !== '1 2 3 4 5 6 7'), 'V22 seven-parameter regression reproduces');
  foreach (array(false,true) as $invoiceSelected) {
   $testui=$ui; $testui['phase']='preview'; $testui['options']['invoice']=$invoiceSelected;
   $testui['rows'][1]=$display;
   if (!$invoiceSelected) { unset($testui['rows'][1]['invoice']); }
   $missing=$display; unset($missing['invoice']); $missing['thirdparty']=''; $missing['status']='error';$missing['errors']=array('SubscriptionBulkThirdPartyMissing');$missing['notices']=$missing['errors'];
   $testui['rows'][13]=$missing;
   $rendered=msmRenderPreview($testui,str_repeat('a',32));
   verify(strpos($rendered,'name="start[1]"')!==false && strpos($rendered,'name="start[13]"')!==false,'V22 translated mixed preview renders '.$locale);
   if ($invoiceSelected) {
    foreach (array(dol_escape_htmltag(price($display['amount']).' '.$conf->currency), dol_escape_htmltag(dol_print_date(msmReadDate('2026-11-10'), 'day')), 'P-&lt;7&gt;', 'RECEP - &lt;Immediate &amp; safe&gt;', '19') as $expected) {
     verify(strpos($rendered,$expected)!==false,'V22 translated invoice details retained '.$locale);
    }
   }
   verify(strpos($rendered,'<script>')===false,'V22 translated renderer escapes hostile labels '.$locale);
   verify(strpos($rendered, '>'.msmText('Label').' <input') !== false, 'preview uses Core Label '.$locale.(int) $invoiceSelected);
   $testui['phase'] = 'confirm';
   $confirmed = msmRenderBooking($testui, str_repeat('a',32));
   verify(strpos($confirmed, '<th>'.msmText('Label').'</th>') !== false, 'confirmation uses Core Label '.$locale.(int) $invoiceSelected);

  }
  $pending = $ui;
  $pending['phase'] = 'processing';
  $pendingHtml = msmRenderBooking($pending, str_repeat('a', 32));
  verify(strpos($pendingHtml, msmText('MSMInterrupted')) !== false && strpos($pendingHtml, 'value="book"') === false,
   'localized processing notice without replay '.$locale);
  $unknownHtml = msmRenderBooking($unknownUi, str_repeat('a', 32));
  verify(strpos($unknownHtml, msmText('MSMTransactionUnknown')) !== false
   && strpos($unknownHtml, msmText('MSMRollbackUnconfirmed')) !== false && strpos($unknownHtml, '&lt;commit&gt;') !== false,
   'localized uncertain transaction and rollback '.$locale);
  $stopped = $ui;
  $stopped['rows'][2] = $display;
  $stopped['results'][1]['completion'] = 'nonterminal_acknowledged';
  $stopped['results'][1]['mail'] = 'unknown';
  $stopped['results'][1]['attachment_status'] = 'unknown';
  $stopped['results'][2] = array('status' => 'not_processed', 'message' => 'MSMBatchStopped');
  $stopped['batch_stop'] = $stopped['checkpoint_failed'] = true;
  $resultHtml = msmRenderBooking($stopped, str_repeat('a', 32));
  foreach (array('MSMBooked', 'MSMCompletion_nonterminal_acknowledged', 'MSMMail_unknown', 'MSMAttachment_unknown',
    'MSMStatus_not_processed', 'MSMTerminalBatchStop', 'MSMSessionFailure') as $message) {
   verify(strpos($resultHtml, msmText($message)) !== false, 'localized result '.$locale.' '.$message);
  }
  verify(strpos($resultHtml, '<script>') === false && strpos($resultHtml, 'value="book"') === false, 'localized STOP escapes values and offers no replay '.$locale);
 }
} finally {
 $conf->file->dol_document_root = $previousRoots;
 if (is_link($modulePath)) { unlink($modulePath); }
 rmdir($customRoot);
}
// FS4-01: actual V22 classification rules, invoice off/on, both renderers and mixed rows.
foreach (array(0, 1) as $disabled) {
 foreach (array(0, 1, 2, 3) as $client) {
  foreach (array(false, true) as $selected) {
   $case = $ui; $case['phase'] = 'confirm'; $case['options']['invoice'] = $selected;
   $case['rows'] = array(1 => $display, 2 => $display);
   $case['rows'][1]['invoice']['customer_id'] = 4;
   $case['rows'][1]['invoice']['create_customer'] = false;
   $case['rows'][1]['invoice']['customer_snapshot']['client'] = $client;
   $case['rows'][1]['invoice']['settings']['SOCIETE_DISABLE_PROSPECTSCUSTOMERS'] = (string) $disabled;
   $case['rows'][2]['invoice']['customer_id'] = 5;
   $case['rows'][2]['invoice']['create_customer'] = false;
   $case['rows'][2]['invoice']['customer_snapshot']['client'] = 1;
   $case['rows'][2]['invoice']['settings']['SOCIETE_DISABLE_PROSPECTSCUSTOMERS'] = (string) $disabled;
   $expected = $selected && ($client === 0 || $client === 2 || ($client === 3 && $disabled));
   $warning = msmText('MSMCustomerClassificationMayChange');
   foreach (array('preview', 'confirm') as $phase) {
    $case['phase'] = $phase;
    $rendered = $phase === 'preview' ? msmRenderPreview($case, str_repeat('a',32)) : msmRenderBooking($case, str_repeat('a',32));
    verify(substr_count($rendered, $warning) === ($expected ? 1 : 0), 'classification warning mixed rows '.$phase.$client.$disabled.(int) $selected);
    verify(strpos($rendered, '<script>') === false && strpos($rendered, 'P-&lt;7&gt;') !== false, 'classification warning keeps renderer escaping');
   }
  }
 }
}
$newCustomerRow = $case['rows'][1]; $newCustomerRow['invoice']['create_customer'] = true;
verify(!msmCustomerClassificationMayChange($newCustomerRow), 'classification warning excludes new customer');
$savedWarning = $langs->tab_translate['MSMCustomerClassificationMayChange'];
$langs->tab_translate['MSMCustomerClassificationMayChange'] = '<classification & warning>';
foreach (array('preview', 'confirm') as $phase) {
 $case['phase'] = $phase;
 $rendered = $phase === 'preview' ? msmRenderPreview($case, str_repeat('a',32)) : msmRenderBooking($case, str_repeat('a',32));
 verify(strpos($rendered, '&lt;classification &amp; warning&gt;') !== false && strpos($rendered, '<classification & warning>') === false, 'classification warning translation escaped '.$phase);
}
$langs->tab_translate['MSMCustomerClassificationMayChange'] = $savedWarning;
$langs = $renderLangs;
// I1 synthetic MySQL paths reuse the existing business fixtures, not live SQL.
class TransactionFaultMember extends BookingMemberDouble
{
	public $transactionFault = '';
	public function subscription($date, $amount, $accountid = 0, $operation = '', $label = '', $num_chq = '', $emetteur_nom = '', $emetteur_banque = '', $datesubend = 0, $fk_type = null, $ref_ext = '')
	{
		$result = parent::subscription(...func_get_args());
		if ($this->transactionFault === 'replace') { $this->db->commit(); $this->db->begin(); }
		if ($this->transactionFault === 'lost') { $this->db->lost = true; }
		if ($this->transactionFault === 'handle') { $this->db->native = clone $this->db->native; }
		if ($this->transactionFault === 'stale') { $this->db->currentInstrumented = false; }
		return $result;
	}
}
class AbstractStateFixture extends SyntheticDatabaseState
{
	public $state = MsmDatabaseState::BUSY; public $calls = 0;
	public function active()
	{
		if (++$this->calls <= 2) { return parent::active(); } // after BEGIN and before subscription
		return array('state' => $this->state, 'fresh' => $this->state === MsmDatabaseState::FAILED, 'owned' => $this->state === MsmDatabaseState::FAILED);
	}
	public function rollbackContext() { return $this->active(); }
}
$mysqlOptions = array('invoice' => false, 'autocreate' => false, 'sendmail' => false, 'description' => 'Synthetic fee');
$mysqlUser = new PreviewUser();
foreach (array('', 'historical', 'r16', 'wrong_amount', 'wrong_observed', 'depth', 'fail') as $mode) {
	list($db, $service, $row) = bookingFixture(); $db->family = 'mysql'; $service->object->mode = $mode;
	$r = $service->book(1, $row, $mysqlOptions, $mysqlUser, false);
	verify($r['status'] === (in_array($mode, array('', 'historical'), true) ? 'success' : ($mode === 'depth' ? 'unknown' : 'failed')), 'MySQL business mode '.$mode);
	if ($r['status'] !== 'success' && $mode !== 'depth') { verify($r['rollback'] === 'confirmed' && $db->saved === null, 'MySQL confirmed own rollback '.$mode); }
}
list($db, $service, $row) = bookingFixture(); $db->family = 'mysql'; $row['amount'] = 0; $service->reader->row = $row;
verify($service->book(1, $row, $mysqlOptions, $mysqlUser, false)['status'] === 'success' && $db->saved->subscription === 0, 'MySQL zero contribution');
foreach (array('replace','lost','handle','stale') as $fault) {
	list($db, $service, $row) = bookingFixture(); $db->family = 'mysql';
	$member = new TransactionFaultMember($db);
	foreach (array('id','typeid','entity','email') as $p) { $member->$p = $service->object->$p; }
	$member->transactionFault = $fault; $service->object = $member;
	$r = $service->book(1, $row, $mysqlOptions, $mysqlUser, false);
	verify($r['status'] === 'unknown' && $r['stop'] && !in_array('rollback', $db->events, true), 'MySQL uncertain Core context no rollback '.$fault);
	verify(count(array_keys($db->events, 'subscription', true)) === 1, 'no business retry '.$fault);
}
foreach (array(MsmDatabaseState::FAILED, MsmDatabaseState::BUSY) as $stateName) {
	list($db, $old, $row) = bookingFixture(); $db->family = 'mysql'; $state = new AbstractStateFixture($db); $state->state = $stateName;
	$service = new BookingServiceDouble($db, $state); $service->object = $old->object; $service->reader = $old->reader;
	$r = $service->book(1, $row, $mysqlOptions, $mysqlUser, false);
	verify($r['status'] === ($stateName === MsmDatabaseState::FAILED ? 'failed' : 'unknown'), 'abstract state conservative result '.$stateName);
	verify(in_array('rollback', $db->events, true) === ($stateName === MsmDatabaseState::FAILED), 'only fresh owned failed-but-open allows rollback '.$stateName);
}
// A positive acknowledgement cannot replace missing completion evidence; nor can persistence.
foreach (array('lost-end','false-ack','foreign','begin-false') as $fault) {
	$db = new class extends BookingDatabase {
		public $fault;
		public function commit() {
			$outer = $this->transaction_opened === 1; $r = parent::commit();
			if ($outer && $this->fault === 'lost-end') { $this->event = null; }
			return $outer && $this->fault === 'false-ack' ? 0 : $r;
		}
		public function begin() { return $this->fault === 'begin-false' ? 0 : parent::begin(); }
	};
	list($unused, $old, $row) = bookingFixture(); $db->family = 'mysql'; $db->fault = $fault;
	if ($fault === 'foreign') { $db->active = true; $db->modelEvent('ACTIVE'); }
	$member = new BookingMemberDouble($db); $member->id = $member->typeid = $member->entity = 1;
	$service = new BookingServiceDouble($db); $service->object = $member; $service->reader = $old->reader;
	$r = $service->book(1, $row, $mysqlOptions, $mysqlUser, false);
	verify($r['status'] === 'unknown' && $r['stop'] && !in_array('rollback', $db->events, true), 'MySQL unconfirmed/foreign no compensation '.$fault);
	if (in_array($fault, array('lost-end','false-ack'), true)) { verify($db->saved !== null, 'synthetic persistence cannot redeem unknown '.$fault); }
	if ($fault === 'foreign') { verify(!$db->events, 'physical foreign transaction untouched at depth zero'); }
}
foreach (array('rollback','missing-member') as $fault) {
	$db = new class extends BookingDatabase {
		public $missing = false;
		public function query($sql) { return $this->missing && strpos($sql, 'SELECT rowid, fk_adherent_type') === 0 ? (object) array('rows' => array()) : parent::query($sql); }
	};
	list($unused, $old, $row) = bookingFixture(); $db->family = 'mysql';
	$db->rollbackFail = $fault === 'rollback'; $db->missing = $fault === 'missing-member';
	$service = new BookingServiceDouble($db); $service->reader = $old->reader;
	$service->object = new BookingMemberDouble($db); $service->object->id = $service->object->typeid = 1; $service->object->mode = 'fail';
	$r = $service->book(1, $row, $mysqlOptions, $mysqlUser, false);
	verify($r['status'] === ($fault === 'rollback' ? 'unknown' : 'failed'), 'MySQL rollback/missing selected member '.$fault);
	if ($fault === 'missing-member') { verify(!in_array('subscription', $db->events, true) && $r['rollback'] === 'confirmed', 'no selected member: no business call, safe own rollback'); }
}
// FIX01: metadata can capture an old consistent view before a locking read.
// The model keeps committed rows, current locking reads and the Core view separate.
class BookingReadViewDatabase extends CoreEndDatabase
{
	public $committed = array(); public $view = null; public $concurrent = array(); public $locked = false;
	public function query($sql)
	{
		if (strpos($sql, 'SELECT ENGINE AS engine') === 0 && $this->active && $this->view === null) {
			$this->view = $this->committed;
		}
		if (strpos($sql, 'SELECT rowid, fk_adherent_type') === 0 && strpos($sql, 'FOR UPDATE') !== false) {
			// Model a previous owner's COMMIT while this caller waited for its lock.
			$this->committed = $this->concurrent; $this->locked = true;
		}
		if (strpos($sql, 'SELECT rowid, dateadh, datef FROM test_subscription') === 0) {
			$current = strpos($sql, 'FOR UPDATE') !== false;
			if (!$current && $this->view === null) { $this->view = $this->committed; }
			return (object) array('rows' => array_map(static function ($r) { return (object) $r; }, $current ? $this->committed : $this->view));
		}
		// Core update_end_date() must also use the post-lock view, not just preview.
		$this->prior = $this->view ?? $this->committed;
		return parent::query($sql);
	}
}
class BookingReadViewPreview extends BookingPreviewDouble
{
	public $db; public $rejectHistory = true;
	public function previewSubscriptionWithOptions(...$args)
	{
		$r = $this->db->query('SELECT rowid, dateadh, datef FROM test_subscription WHERE fk_adherent = 1');
		$row = $this->row;
		if ($this->db->fetch_object($r) && $this->rejectHistory) { $row['fingerprint'] = 'changed history'; }
		return $row;
	}
}
class BookingOldReadViewOrder extends BookingServiceDouble
{
	protected function lock($id) { $this->checkTables(); parent::lock($id); }
}
foreach (array('same-start', 'overlap', 'longer-end', 'non-overlap') as $case) {
	foreach (array(false, true) as $oldOrder) {
		list($unused, $old, $row) = bookingFixture(); $db = new BookingReadViewDatabase(); $db->family = 'mysql';
		$db->concurrent = array(array('dateadh' => $case === 'same-start' ? $db->idate($row['start']) : '2025-01-01 00:00:00', 'datef' => '2035-12-31 00:00:00'));
		$service = $oldOrder ? new BookingOldReadViewOrder($db) : new BookingServiceDouble($db);
		$service->object = new CoreEndMemberDouble($db); $service->object->id = $service->object->typeid = $service->object->entity = 1;
		$service->reader = new BookingReadViewPreview(); $service->reader->db = $db; $service->reader->row = $row;
		$service->reader->rejectHistory = $case !== 'non-overlap';
		$r = $service->book(1, $row, $options, $user, false);
		if ($oldOrder) {
			verify($db->view === array() && $db->committed !== array(), 'FIX01 old metadata order reproduces stale view '.$case);
			verify(in_array('subscription', $db->events, true), 'FIX01 old order incorrectly reaches Core '.$case);
		} else {
			verify($db->view === $db->committed && $db->locked, 'FIX01 first consistent view follows member lock '.$case);
			if ($case === 'non-overlap') {
				verify($r['status'] === 'success', 'FIX01 unchanged non-overlap consent remains usable');
				$end = $coreUsesMaxEnd ? '2035-12-31 00:00:00' : $db->idate($row['end']);
				verify($db->datefin === $end, 'FIX01 actual Core R16 sees newly committed history');
			} else {
				verify($r['status'] === 'skipped' && $r['message'] === 'MSMChangedConfirmation', 'FIX01 current history rejects old consent '.$case);
				verify(!in_array('subscription', $db->events, true) && $r['rollback'] === 'confirmed', 'FIX01 reject before Core, own rollback '.$case);
			}
		}
		// A current locking read still sees new rows even in the deliberately stale model.
		$locked = $db->query('SELECT rowid, dateadh, datef FROM test_subscription WHERE fk_adherent = 1 FOR UPDATE');
		verify((bool) $db->fetch_object($locked), 'FIX01 model distinguishes current and consistent rows '.$case);
	}
}

// I107-F01: only enabled, reachable regular Core Agenda events add engine gates.
class AgendaEngineDatabase extends BookingDatabase
{
	public $badTable = ''; public $badEngine = 'MyISAM'; public $onlyAfterLock = false;
	public function query($sql)
	{
		if ($this->badTable && strpos($sql, 'SELECT ENGINE AS engine') === 0 && strpos($sql, "'test_".$this->badTable."'") !== false && (!$this->onlyAfterLock || $this->active)) {
			$this->queries[] = $sql;
			return (object) array('rows' => $this->badEngine === null ? array() : array((object) array('engine' => $this->badEngine)));
		}
		return parent::query($sql);
	}
}
$agendaGlobals = $conf->global; $agendaModules = $conf->modules;
foreach (array('mariadb','mysql') as $family) {
	foreach (array('module-off','events-off','invoice-event-only','active','bad-action','bad-resources','missing-action','missing-resources','final-action','final-resources') as $case) {
		list($unused, $old, $row) = bookingFixture(); $db = new AgendaEngineDatabase(); $db->family = $family;
		$conf->modules = array('member' => 1, 'agenda' => $case !== 'module-off'); $conf->global = new stdClass();
		$conf->global->MAIN_AGENDA_ACTIONAUTO_MEMBER_SUBSCRIPTION_CREATE = !in_array($case, array('events-off','invoice-event-only'), true) ? 1 : 0;
		$conf->global->MAIN_AGENDA_ACTIONAUTO_BILL_VALIDATE = 1;
		$db->badTable = strpos($case, 'resources') !== false ? 'actioncomm_resources' : 'actioncomm';
		if ($case === 'active') { $db->badTable = ''; }
		if (strpos($case, 'missing') === 0) { $db->badEngine = null; }
		$db->onlyAfterLock = strpos($case, 'final') === 0;
		$service = new BookingServiceDouble($db); $service->reader = $old->reader; $service->object = new BookingMemberDouble($db); $service->object->id = $service->object->typeid = $service->object->entity = 1;
		$r = $service->book(1, $row, $mysqlOptions, new PreviewUser(), false);
		$allowed = in_array($case, array('module-off','events-off','invoice-event-only','active'), true);
		verify($r['status'] === ($allowed ? 'success' : 'failed'), 'I107 agenda '.$family.' '.$case);
		$agendaQueries = preg_grep("/TABLE_NAME = 'test_actioncomm(?:_resources)?'/", $db->queries);
		if (in_array($case, array('module-off','events-off','invoice-event-only'), true)) { verify(!$agendaQueries, 'I107 inactive/unreachable agenda has no dependency '.$family.' '.$case); }
		elseif ($allowed) { verify(count($agendaQueries) === 4, 'I107 both Agenda tables checked before BEGIN and after locks '.$family); }
		else {
			verify(!in_array('subscription', $db->events, true) && $db->saved === null, 'I107 agenda rejects before Core/DML '.$family.' '.$case);
			verify($db->onlyAfterLock ? $r['rollback'] === 'confirmed' : !in_array('begin', $db->events, true), 'I107 final/initial agenda gate '.$family.' '.$case);
		}
	}
}
// I107-F02: one-shot event isolation differs from a still-RR session default.
foreach (array('REPEATABLE READ','READ COMMITTED','SERIALIZABLE','READ UNCOMMITTED') as $isolation) {
	$conf->modules = array('member'=>1,'agenda'=>1); $conf->global = (object) array('MAIN_AGENDA_ACTIONAUTO_MEMBER_SUBSCRIPTION_CREATE'=>1);
	list($db, $service, $row) = bookingFixture(); $db->family = 'mysql'; $db->nextIsolation = $isolation;
	$r = $service->book(1, $row, $mysqlOptions, new PreviewUser(), false);
	if ($isolation === 'REPEATABLE READ') { verify($r['status'] === 'success', 'I107 actual RR admits booking and Agenda preflight'); }
	else {
		verify($r['status'] === 'failed' && $r['message'] === 'MSMTransactionUnsupported' && $r['rollback'] === 'confirmed' && !$r['stop'], 'I107 known own unsupported isolation safely rolled back '.$isolation);
		verify(!in_array('subscription', $db->events, true) && !in_array('lock', $db->events, true), 'I107 isolation denied before locks/Core/DML '.$isolation);
	}
}
$db = new class extends BookingDatabase { public function begin() { $r = parent::begin(); $this->native = clone $this->native; return $r; } };
$db->family = 'mysql'; $db->nextIsolation = 'READ COMMITTED'; list($unused, $old, $row) = bookingFixture();
$service = new BookingServiceDouble($db); $service->object = new BookingMemberDouble($db); $service->reader = $old->reader;
$r = $service->book(1, $row, $mysqlOptions, new PreviewUser(), false);
verify($r['status'] === 'unknown' && $r['stop'] && !in_array('rollback', $db->events, true), 'I107 uncertain identity never becomes a safe isolation error');
$conf->global = $agendaGlobals; $conf->modules = $agendaModules;

echo ($passed - $baseline)." booking/mail assertions passed (synthetic transactions and transports only).\n";

// Once per standalone booking invocation, re-label pinned Core source in separate
// processes. Existing actual Core and transaction fixtures still run in each child.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__ && ($argv[1] ?? '') !== '--r16-version') {
	foreach (array('22.0.6', '23.0.5', '23.1.0', '24.0.4', '25.0.0') as $label) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' --r16-version '.escapeshellarg($label).' 2>&1', $lines, $exit);
		verify($exit === 0, 'unverified-label novel policy and contradictory-storage rollback '.$label.' '.($exit ? implode("\n", $lines) : ''));
	}
	echo "5 unverified-version subprocesses passed (synthetic relabeling, not qualification).\n";
}
