<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
ob_start(); // F38-10 direct file-session fixture must run before output is flushed.
require __DIR__.'/booking.php';
require __DIR__.'/../../class/invoice.class.php';
$beforeInvoice = $passed;
class InvoiceDatabaseDouble extends BookingDatabase
{
	public $readOrder = array();
	public $invoice = null; public $invoiceLine = null; public $link = false; public $customerId = 4; public $mode = ''; public $calls = array(); public $nonTransactionalTable = '';
	public function query($sql)
	{
		if ($this->active && (strpos($sql, 'FOR UPDATE') !== false || strpos($sql, 'SELECT ENGINE AS engine') === 0)) { $this->readOrder[] = $sql; }
		if ($this->nonTransactionalTable !== '' && strpos($sql, 'SELECT ENGINE AS engine') === 0 && strpos($sql, "'test_".$this->nonTransactionalTable."'") !== false) {
			$this->queries[] = $sql; return (object) array('rows' => array((object) array('engine' => 'MyISAM')));
		}
		if (strpos($sql, 'SELECT fk_soc FROM') === 0) { $r = (object) array('fk_soc' => $this->customerId); }
		elseif (strpos($sql, 'SELECT entity, fk_soc') === 0) { $r = $this->invoice; }
		elseif (strpos($sql, 'SELECT COUNT(*) AS n, SUM(qty)') === 0) { $r = $this->invoiceLine; }
		elseif (strpos($sql, 'SELECT COUNT(*) AS n FROM test_element_element') === 0) { $r = (object) array('n' => $this->link ? 1 : 0); }
		elseif (strpos($sql, 'SELECT client FROM') === 0) { $r = (object) array('client' => 1); }
		else { return parent::query($sql); }
		$this->queries[] = $sql;
		return (object) array('rows' => $r ? array($r) : array());
	}
	public function rollback() { $this->invoice = null; $this->invoiceLine = null; $this->link = false; return parent::rollback(); }
}
class InvoiceObjectDouble
{
	private $db; public $ref = 'INV-SYNTHETIC';
	public $invoiceId = 42; public $linkedSubscription = 9;
	public function __construct($db) { $this->db = $db; }
	public function create($user)
	{
		$this->db->calls[] = 'invoice-create';
		if ($this->db->mode === 'create') { return -1; }
		$this->db->invoice = (object) array('entity' => $this->entity, 'fk_soc' => $this->socid, 'type' => $this->type, 'fk_statut' => 0, 'paye' => 0, 'total_ttc' => 0, 'ref' => $this->ref,
			'datef' => $this->db->idate($this->date), 'fk_cond_reglement' => $this->cond_reglement_id, 'fk_mode_reglement' => $this->mode_reglement_id,
			'fk_account' => $this->fk_account, 'multicurrency_code' => $this->multicurrency_code);
		$this->db->link = $this->linked_objects === array('subscription' => $this->linkedSubscription);
		return $this->invoiceId;
	}
	public function addline(...$args)
	{
		$this->db->calls[] = 'invoice-line';
		verify($args[1] === 0 && $args[2] === 1 && $args[13] === 'TTC' && in_array($args[15], array(0, 1), true), 'core gross-price arguments');
		if ($this->db->mode === 'line') { return -1; }
		$this->db->invoiceLine = (object) array('n' => 1, 'qty' => $args[2], 'total' => $args[14], 'description' => $args[0],
			'product' => $args[6], 'product_type' => $args[15], 'vat' => $args[3], 'localtax' => array($args[4], $args[5]), 'date_start' => $this->db->idate($args[8]), 'date_end' => $this->db->idate($args[9]));
		$this->db->invoice->total_ttc = $args[14];
		return 100;
	}
	public function validate($user)
	{
		$this->db->calls[] = 'invoice-validate';
		if ($this->db->mode === 'validate') { return -1; }
		if ($this->db->mode === 'link') { $this->db->link = false; }
		if ($this->db->mode === 'amount') { $this->db->invoice->total_ttc++; }
		if ($this->db->mode === 'vat') { $this->db->invoiceLine->vat++; }
		if ($this->db->mode === 'price_hook') { $this->db->invoiceLine->total++; }
		if ($this->db->mode === 'period') { $this->db->invoiceLine->date_end = ''; }
		if ($this->db->mode === 'depth') { $this->db->transaction_opened = 0; $this->db->active = false; }
		$this->db->invoice->fk_statut = 1;
		return 1;
	}
	public function fetch($id) { return 1; }
}
class InvoiceCustomerDouble
{
	private $db; public $entity = 1;
	public function __construct($db) { $this->db = $db; }
	public function fetch($id) { return $id === $this->db->customerId ? 1 : 0; }
	public function create_from_member($member, $name, $alias)
	{
		$this->db->calls[] = 'customer-create';
		if ($this->db->mode === 'customer') { return -1; }
		$this->db->customerId = 5; return 5;
	}
}
class InvoiceServiceDouble extends MsmInvoiceService
{
	protected function requireInvoiceAdmission() {} // Synthetic tests use admitted Enhanced/MariaDB fixture.
	protected function invoice() { return new InvoiceObjectDouble($this->db); }
	protected function customer() { return new InvoiceCustomerDouble($this->db); }
}
class InvoiceBookingDouble extends BookingServiceDouble
{
	public $adapter;
	protected function invoicing() { return $this->adapter; }
}
function invoiceBookingFixture($create = false)
{
	list($unused, $old, $row) = bookingFixture();
	$db = new InvoiceDatabaseDouble(); $db->customerId = $create ? 0 : 4;
	$member = new BookingMemberDouble($db); $member->id = 1; $member->entity = 1; $member->typeid = 1; $member->socid = $db->customerId; $member->morphy = 'phy'; $member->company = ''; $member->firstname = 'Synthetic'; $member->lastname = 'Invoice';
	$row['invoice'] = array('customer_id' => $db->customerId, 'create_customer' => $create, 'entity' => 1, 'date' => '2026-11-10', 'term' => 1, 'payment_mode' => 0, 'bank' => 0, 'currency' => 'EUR', 'pdf_model' => 'crabe', 'product' => 0, 'vat' => 0, 'quantity' => 1, 'price_base' => 'TTC', 'type' => 1);
	$row['autocreate'] = $create;
	$service = new InvoiceBookingDouble($db); $service->object = $member; $service->reader = new BookingPreviewDouble(); $service->reader->row = $row; $service->adapter = new InvoiceServiceDouble($db, $service->observer(), $service->observer());
	return array($db, $service, $row);
}
// FIX01: no consistent metadata read before customer/product lock acquisition.
$conf->global = new stdClass(); $conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS = 9;
list($db, $service, $row) = invoiceBookingFixture(); $db->family = 'mysql';
$invoiceOptions = array('invoice' => true, 'autocreate' => false, 'sendmail' => false, 'description' => 'Synthetic fee');
$r = $service->book(1, $row, $invoiceOptions, new PreviewUser(), false);
$locks = array_filter(array_keys($db->readOrder), static function ($i) use ($db) { return strpos($db->readOrder[$i], 'FOR UPDATE') !== false; });
$engines = array_filter(array_keys($db->readOrder), static function ($i) use ($db) { return strpos($db->readOrder[$i], 'SELECT ENGINE AS engine') === 0; });
verify($r['status'] === 'success' && max($locks) < min($engines), 'FIX01 all invoice locks precede first consistent metadata read');
verify(count(array_filter($db->readOrder, static function ($sql) { return strpos($sql, 'product WHERE rowid = 9 FOR UPDATE') !== false; })) === 1, 'FIX01 product lock retained');

$conf->global = new stdClass(); $conf->modules = array('member' => 1, 'invoice' => 1, 'societe' => 1);
$user = new PreviewUser(); $opts = array('invoice' => true, 'autocreate' => false, 'sendmail' => false, 'description' => 'Synthetic fee');
foreach (array('', 'create', 'line', 'validate', 'link', 'amount', 'vat', 'price_hook', 'period', 'depth') as $mode) {
	list($db, $service, $row) = invoiceBookingFixture(); $db->mode = $mode;
	$r = $service->book(1, $row, $opts, $user, false);
	verify($r['status'] === ($mode === '' ? 'success' : ($mode === 'depth' ? 'unknown' : 'failed')), 'transactional invoice '.$mode);
	if ($mode === '') {
		verify($r['invoice']['id'] === 42 && $r['invoice']['subscription_id'] === 9 && $db->transaction_opened === 0, 'committed linked invoice identity');
		verify($db->invoiceLine->date_start === $db->idate($row['start']) && $db->invoiceLine->date_end === $db->idate($row['end']) && $db->invoiceLine->date_end !== '', 'invoice line carries the membership period as service period');
	}
	elseif ($mode !== 'depth') { verify($db->saved === null && $db->invoice === null && $r['rollback'] === 'confirmed', 'invoice failure rolls subscription back '.$mode); }
	else { verify($r['stop'] && $r['diagnostic']['invoice_id'] === 42 && $r['diagnostic']['subscription_id'] === 9, 'unknown retains unconfirmed identifiers'); }
}
foreach (array('success', 'customer', 'commit') as $mode) {
	list($db, $service, $row) = invoiceBookingFixture(true); $db->mode = $mode; $db->commitFail = $mode === 'commit'; $opts['autocreate'] = true;
	$r = $service->book(1, $row, $opts, $user, false);
	verify($r['status'] === ($mode === 'success' ? 'success' : ($mode === 'commit' ? 'unknown' : 'failed')), 'customer and commit '.$mode);
	if ($mode === 'commit') { verify($r['stop'] && $r['diagnostic']['customer_id'] === 5 && $r['diagnostic']['invoice_id'] === 42, 'unknown customer creation diagnostic'); }
}
list($db, $service, $row) = invoiceBookingFixture(); $row['amount'] = 0; $service->reader->row = $row; $opts['autocreate'] = false;
verify($service->book(1, $row, $opts, $user, false)['status'] === 'success', 'zero gross invoice allowed');
foreach (array(array('0', 0, ''), array('73.125', 19, ''), array('73.125', 19, 'amount')) as list($amount, $vat, $mode)) {
	list($db, $service, $row) = invoiceBookingFixture();
	$row['default_amount'] = $row['amount'];
	$row['amount'] = $row['amount_override'] = $amount;
	$row['invoice']['vat'] = $vat;
	$service->reader->row = $row; $db->mode = $mode;
	$result = $service->book(1, $row, $opts, $user, false);
	if ($mode === '') {
		verify($result['status'] === 'success' && (float) $db->saved->subscription === (float) $amount
			&& (float) $db->invoice->total_ttc === (float) $amount && (float) $db->invoiceLine->total === (float) $amount
			&& (float) $db->invoiceLine->vat === (float) $vat, 'AMT override subscription and TTC line/header match '.$amount.'/'.$vat);
	} else {
		verify($result['status'] === 'failed' && $result['rollback'] === 'confirmed'
			&& $db->saved === null && $db->invoice === null, 'AMT override invoice mismatch rolls back');
	}
}
// Independent literal expectations: one HTML rendering must reproduce confirmed plain text.
$descriptions = array(
	array('Fee &amp;', 'Fee &amp;amp;'),
	array('5 &lt; 6', '5 &amp;lt; 6'),
	array('&#60;script&#62;', '&amp;#60;script&amp;#62;'),
	array('<b>Text</b>', '&lt;b&gt;Text&lt;/b&gt;'),
	array('Fee & < > "quoted" \'single\' Ä ü € {Unknown}', 'Fee &amp; &lt; &gt; &quot;quoted&quot; &#039;single&#039; Ä ü € {Unknown}')
);
foreach ($descriptions as $case) {
	list($db, $service, $row) = invoiceBookingFixture();
	$description = $case[0];
	$row['description'] = $description; $service->reader->row = $row; $opts['description'] = $description;
	verify($service->book(1, $row, $opts, $user, false)['status'] === 'success', 'invoice description special characters booked');
	verify($db->invoiceLine->description === $case[1], 'invoice description literal HTML persistence value');
	verify(htmlspecialchars_decode($db->invoiceLine->description, ENT_QUOTES) === $description, 'invoice description renders original confirmed plain text');
	verify($db->saved->note === $description, 'contribution description remains confirmed plain text');
}
list($db, $service, $row) = invoiceBookingFixture(); $db->nonTransactionalTable = 'ecm_files';
$blocked = $service->book(1, $row, $opts, $user, false);
verify($blocked['status'] === 'failed' && $blocked['message'] === 'MSMTransactionUnsupported' && !$db->calls && !in_array('subscription', $db->events, true), 'nontransactional ecm_files rejected before writes');
list($db, $service, $row) = invoiceBookingFixture(); $user->denied = array('facture.creer');
verify($service->book(1, $row, $opts, $user, false)['status'] === 'failed' && !$db->calls && !$db->events, 'invoice permission checked before writes');
$user->denied = array();
// C1-02: re-resolve the real tax/profile snapshot before any synthetic business API.
class TaxPreflightProfile extends MsmInvoiceProfile
{
	protected function paymentTerm() { return 1; }
	protected function paymentTermLabel($id, ?array &$display = null) { return 'Synthetic term'; }
}
class TaxPreflightPreview extends PreviewFixtureService
{
	protected function invoiceProfile() { return new TaxPreflightProfile($this->db); }
}
$conf->global = new stdClass(); $mysoc = (object) array('country_id' => 1);
list($db, $service, $unusedRow) = invoiceBookingFixture(true);
$sourceMember = new PreviewMember();
$service->reader = new TaxPreflightPreview($db, $sourceMember);
$service->reader->type = (object) array('duration' => '1y', 'label' => 'Synthetic type', 'amount' => '12', 'status' => 1, 'subscription' => 1);
// Only the preview period reads are delegated to the existing in-memory reader.
$service->reader->db = new PreviewDatabase();
$opts = array('invoice' => true, 'autocreate' => true, 'sendmail' => false, 'description' => 'Synthetic fee');
$conf->global->ADHERENT_VAT_FOR_SUBSCRIPTIONS = '0';
$confirmed = $service->reader->previewSubscriptionWithOptions($user, stamp('2030-01-01'), true, false, null, true, $opts['description']);
verify(!$confirmed['errors'], 'VAT confirmed invoice profile');
foreach (array('7', '7foo', ' 7bad', '0foo', '-1', 'garbage') as $setting) {
	$conf->global->ADHERENT_VAT_FOR_SUBSCRIPTIONS = $setting;
	$fresh = $service->reader->previewSubscriptionWithOptions($user, $confirmed['start'], true, false, $confirmed['end'], true, $opts['description']);
	verify(in_array('MSMInvoiceVatIdUnsupported', $fresh['errors'], true) === true, 'PR6 real preflight rejects unsupported VAT '.DOL_VERSION.' '.$setting);
	$result = $service->book(1, $confirmed, $opts, $user, false);
	verify($result['status'] === 'skipped' && $result['message'] === 'MSMChangedConfirmation', 'VAT changed confirmation rejects booking '.DOL_VERSION.' '.$setting);
	verify(!in_array('subscription', $db->events, true) && !$db->calls && $result['rollback'] === 'confirmed', 'VAT change causes no business API call');
}
// Fresh subscription-only consent remains usable even with the same tax setting.
$opts['invoice'] = false; $opts['autocreate'] = false;
$confirmed = $service->reader->previewSubscriptionWithOptions($user, stamp('2030-01-01'), false, false, null, false, $opts['description']);
verify(!$confirmed['errors'] && !isset($confirmed['invoice']), 'VAT subscription-only confirmation valid');
$result = $service->book(1, $confirmed, $opts, $user, false);
verify($result['status'] === 'success' && !$db->calls, 'VAT ID does not block subscription-only booking');
// The same context must survive every factory call and every nested invoice API.
$opts = array('invoice' => true, 'autocreate' => true, 'sendmail' => false, 'description' => 'Synthetic fee');
foreach (array(false,true) as $create) {
	foreach (array(0,24.5) as $amount) {
		list($db, $service, $row) = invoiceBookingFixture($create); $db->family = 'mysql'; $row['amount'] = $amount; $service->reader->row = $row;
		$r = $service->book(1, $row, $opts, new PreviewUser(), false);
		verify($r['status'] === 'success' && $r['invoice']['customer_created'] === $create && $r['invoice']['subscription_id'] === 9, 'MySQL shared invoice/customer/zero context '.(int) $create.'/'.$amount);
		verify($db->invoice->fk_statut === 1 && $db->link && $db->invoice->total_ttc === $amount && $db->transaction_opened === 0, 'MySQL confirmed linked validated invoice');
	}
}
foreach (array('customer','create','line','validate','link','amount','vat','price_hook','period','depth') as $mode) {
	list($db, $service, $row) = invoiceBookingFixture(true); $db->family = 'mysql'; $db->mode = $mode;
	$r = $service->book(1, $row, $opts, new PreviewUser(), false);
	verify($r['status'] === ($mode === 'depth' ? 'unknown' : 'failed'), 'MySQL invoice negative '.$mode);
	if ($mode !== 'depth') { verify($r['rollback'] === 'confirmed' && $db->invoice === null && $db->saved === null, 'MySQL invoice and contribution rollback '.$mode); }
}
// A replacement still ACTIVE event after each Core write cannot permit the NEXT API.
class ReplacingInvoice extends InvoiceObjectDouble
{
	private $database; public $replaceAt;
	public function __construct($db, $stage) { parent::__construct($db); $this->database = $db; $this->replaceAt = $stage; }
	private function replace($stage) { if ($this->replaceAt === $stage) { $this->database->modelEvent('ACTIVE'); } }
	public function create($user) { $r = parent::create($user); $this->replace('create'); return $r; }
	public function addline(...$args) { $r = parent::addline(...$args); $this->replace('line'); return $r; }
	public function validate($user) { $r = parent::validate($user); $this->replace('validate'); return $r; }
}
class ReplacingCustomer extends InvoiceCustomerDouble
{
	private $database;
	public function __construct($db) { parent::__construct($db); $this->database = $db; }
	public function create_from_member($member, $name, $alias) { $r = parent::create_from_member($member,$name,$alias); $this->database->modelEvent('ACTIVE'); return $r; }
}
class FaultInvoiceService extends InvoiceServiceDouble
{
	public $replaceAt;
	protected function invoice() { return new ReplacingInvoice($this->db, $this->replaceAt); }
	protected function customer() { return $this->replaceAt === 'customer' ? new ReplacingCustomer($this->db) : parent::customer(); }
}
foreach (array('customer','create','line','validate') as $stage) {
	list($db, $service, $row) = invoiceBookingFixture(true); $db->family = 'mysql';
	$service->adapter = new FaultInvoiceService($db, $service->observer(), $service->observer()); $service->adapter->replaceAt = $stage;
	$r = $service->book(1, $row, $opts, new PreviewUser(), false);
	verify($r['status'] === 'unknown' && $r['stop'] && !in_array('rollback', $db->events, true), 'invoice API event replacement unknown/stop '.$stage);
	$expectedCalls = array('customer-create','invoice-create','invoice-line','invoice-validate');
	verify($db->calls === array_slice($expectedCalls,0,array_search($stage,array('customer','create','line','validate'),true)+1), 'no API after lost invoice context '.$stage);
}
// Exercise the actual production factory repeatedly, not just the static invoice double.
class FactoryBookingFixture extends BookingServiceDouble { public function invoiceFactory() { return parent::invoicing(); } }
$db = new BookingDatabase(); $db->family = 'mysql'; $service = new FactoryBookingFixture($db);
verify($service->observer()->beforeBegin()['state'] === 'IDLE', 'factory idle setup'); $db->begin();
verify($service->observer()->afterBegin()['state'] === 'ACTIVE', 'factory owned setup');
$ownedCheck = new ReflectionMethod(MsmInvoiceService::class, 'owned'); $ownedCheck->setAccessible(true);
$token = $db->event->EVENT_ID;
foreach (array($service->invoiceFactory(), $service->invoiceFactory()) as $freshFactory) { $ownedCheck->invoke($freshFactory); }
verify($db->event->EVENT_ID === $token && !$db->markers, 'all production invoice factories share unchanged owned context');
$db->rollback(); verify($service->observer()->completed('ROLLBACK', true)['state'] === 'IDLE', 'factory own rollback setup complete');
$otherDb = new BookingDatabase(); $otherState = new SyntheticDatabaseState($otherDb);
fails(static function () use ($db,$otherState) { new MsmBookingService($db, $otherState); }, 'MSMDatabaseUnsupported');
fails(static function () use ($db,$otherState) { new MsmInvoiceService($db, $otherState, $otherState); }, 'MSMDatabaseUnsupported');
fails(static function () use ($db,$otherState) { new MsmInvoiceService($db, new SyntheticDatabaseState($db), $otherState); }, 'MSMDatabaseUnsupported');
// CF05-01/02: metadata observation and transaction ownership are different
// objects for CoreGuarded. The real Booking factory must reuse its current
// exact guard, and direct Invoice construction may never substitute another DB.
$activeProperty = new ReflectionProperty(MsmBookingService::class, 'activeTransaction');
$activeProperty->setAccessible(true);
$invoiceGuardProperty = new ReflectionProperty(MsmInvoiceService::class, 'activeGuard');
$invoiceGuardProperty->setAccessible(true);
$invoiceMetaProperty = new ReflectionProperty(MsmInvoiceService::class, 'databaseState');
$invoiceMetaProperty->setAccessible(true);
$db = new BookingDatabase(); $db->family = 'mysql';
$service = new FactoryBookingFixture($db); $metadata = $service->observer();
$guardForCore = new class($db) extends MsmCoreGuardedTransaction {
	private $fixtureDb;
	public $probeCount = 0;
	public $supportedCount = 0;
	public function __construct($db) { $this->fixtureDb = $db; parent::__construct($db); }
	public function active() {
		$this->probeCount++;
		return array('state'=>MsmDatabaseState::ACTIVE,'fresh'=>true,'owned'=>true);
	}
	public function requireSupportedIsolation(array $state) { $this->supportedCount++; }
};
$activeProperty->setValue($service, $guardForCore);
$factories = array($service->invoiceFactory(), $service->invoiceFactory());
foreach ($factories as $invoiceService) {
	verify($invoiceGuardProperty->getValue($invoiceService) === $guardForCore,
		'CF05 factory passes identical active CoreGuarded guard');
	verify($invoiceMetaProperty->getValue($invoiceService) === $metadata,
		'CF05 invoice metadata remains separate original database observer');
	$ownedCheck->invoke($invoiceService);
}
verify($guardForCore->probeCount === 2 && $guardForCore->supportedCount === 2,
	'CF05 CoreGuarded invoice ownership uses only injected guard');
verify(!array_filter($db->queries, static function($q){return stripos($q, 'performance_schema') !== false;}),
	'CF05 CoreGuarded invoice checkpoints never use Performance Schema');
$otherDb = new BookingDatabase();
fails(static function() use($db,$metadata,$otherDb) {
	new MsmInvoiceService($db, $metadata, new MsmCoreGuardedTransaction($otherDb));
}, 'MSMDatabaseUnsupported');

// Strict synthetic checkpoints: the same injected guard is queried before
// and after EACH Core operation. Losing it at any one boundary must prevent
// the next business operation and cannot silently fall back to metadata.
class Cf05BoundaryGuard implements MsmActiveTransactionGuard
{
	private $db;
	public $blockedAfter = '';
	public $blockedOnProbe = 0;
	public $blockedAfterCall = '';
	public $blockedAfterSql = '';
	public $probes = 0;
	public $probesAt = array();
	public $isolationChecks = 0;
	public function __construct($db) { $this->db = $db; }
	public function isFor($db) { return $this->db === $db; }
	public function active() {
		$this->probes++;
		$this->probesAt[] = array('calls'=>$this->db->calls, 'queries'=>$this->db->queries);
		$lost = ($this->blockedOnProbe > 0 && $this->probes === $this->blockedOnProbe)
			|| ($this->blockedAfter !== '' && in_array($this->blockedAfter, $this->db->calls, true))
			|| ($this->blockedAfterCall !== '' && in_array($this->blockedAfterCall, $this->db->calls, true));
		if ($this->blockedAfterSql !== '') {
			foreach ($this->db->queries as $sql) {
				if (strpos($sql, $this->blockedAfterSql) === 0) { $lost = true; break; }
			}
		}
		if ($lost) { return array('state'=>MsmDatabaseState::UNKNOWN,'fresh'=>false,'owned'=>false); }
		return array('state'=>MsmDatabaseState::ACTIVE,'fresh'=>true,'owned'=>true);
	}
	public function requireSupportedIsolation(array $state) { $this->isolationChecks++; }
}
foreach (array('customer-create','invoice-create','invoice-line','invoice-validate') as $stage) {
	list($db,$booking,$row)=invoiceBookingFixture(true);
	$spy = new Cf05BoundaryGuard($db); $spy->blockedAfter = $stage;
	$service = new InvoiceServiceDouble($db, $booking->observer(), $spy);
	$member = $booking->object;
	$diagnostic = array('stage'=>'preflight','subscription_id'=>9,'invoice_id'=>0,'customer_id'=>0);
	fails(static function() use($service,$member,$row,&$diagnostic) {
		$service->create($member,9,$row,new PreviewUser(),$diagnostic);
	},'MSMTransactionUnknown');
	$expectedCalls = array('customer-create','invoice-create','invoice-line','invoice-validate');
	verify($db->calls === array_slice($expectedCalls,0,array_search($stage,$expectedCalls,true)+1),
		'CF05 no subsequent Core API after guard loss '.$stage);
	verify($spy->probes > 1 && $spy->isolationChecks === $spy->probes-1,
		'CF05 direct-service guard checked at each boundary '.$stage);
}
list($db,$booking,$row)=invoiceBookingFixture(true);
$spy = new Cf05BoundaryGuard($db);
$service = new InvoiceServiceDouble($db, $booking->observer(), $spy);
$member = $booking->object;
$diagnostic = array('stage'=>'preflight','subscription_id'=>9,'invoice_id'=>0,'customer_id'=>0);
$created = $service->create($member,9,$row,new PreviewUser(),$diagnostic);
verify($created['id'] === 42 && $spy->probes >= 10 && $spy->probes === $spy->isolationChecks,
	'CF05 complete customer/invoice chain uses shared guard before and after Core calls');
// F34-01: fail before EACH Core business operation, not just after it.
// Find the last guard probe that observed exactly N previous Core writes in
// the successful reference run; do not hard-code a PHP-version-specific count.
$expectedCalls = array('customer-create','invoice-create','invoice-line','invoice-validate');
foreach ($expectedCalls as $index => $call) {
	$preProbe = 0;
	foreach ($spy->probesAt as $position => $snapshot) {
		if ($snapshot['calls'] === array_slice($expectedCalls, 0, $index)) { $preProbe = $position + 1; }
	}
	verify($preProbe > 0, 'F34-01 successful reference has pre-Core probe '.$call);
	list($db,$booking,$row)=invoiceBookingFixture(true);
	$preGuard = new Cf05BoundaryGuard($db); $preGuard->blockedOnProbe = $preProbe;
	$service = new InvoiceServiceDouble($db, $booking->observer(), $preGuard);
	$diagnostic = array('stage'=>'preflight','subscription_id'=>9,'invoice_id'=>0,'customer_id'=>0);
	fails(static function()use($service,$booking,$row,&$diagnostic) {
		$service->create($booking->object,9,$row,new PreviewUser(),$diagnostic);
	}, 'MSMTransactionUnknown');
	verify($db->calls === array_slice($expectedCalls, 0, $index),
		'F34-01 guard loss BEFORE '.$call.' prohibits that write and later writes');
	verify($preGuard->isolationChecks === $preGuard->probes-1,
		'F34-01 failed pre-Core ownership probe is not isolation-admitted '.$call);
}

// F34-01: the real, non-overridden direct-service admission rejects a
// mismatched guard profile even if metadata and guard share the SAME DoliDB.
class Cf05ProfileConfigDb extends InvoiceDatabaseDouble
{
	public $profileName = 'EnhancedMySQL';
	public function decrypt($s) { return $s; }
	public function encrypt($s) { return "'".$s."'"; }
	public function query($sql) {
		if (strpos($sql, ' FROM test_const WHERE ') !== false) {
			$this->queries[] = $sql;
			$raw = json_encode(array('version'=>1, 'family'=>'mysql',
				'profile'=>$this->profileName, 'nonce'=>str_repeat('a',32)));
			return (object) array('rows'=>array((object)array('value'=>$raw)));
		}
		return parent::query($sql);
	}
}
$profileDb = new Cf05ProfileConfigDb(); $profileDb->family = 'mysql';
$profileMeta = new SyntheticDatabaseState($profileDb);
$profileGuard = new MsmCoreGuardedTransaction($profileDb);
$profileService = new MsmInvoiceService($profileDb, $profileMeta, $profileGuard);
$admission = new ReflectionMethod(MsmInvoiceService::class, 'requireInvoiceAdmission');
$admission->setAccessible(true);
fails(static function()use($admission,$profileService){$admission->invoke($profileService);},
	'MSMTransactionUnknown');
verify(!$profileDb->calls && !$profileDb->events && $profileDb->transaction_opened === 0,
	'F34-01 same-DoliDB Enhanced profile rejects CoreGuarded type before business APIs');
$admitted = new MsmInvoiceService($profileDb, $profileMeta, $profileMeta);
$admission->invoke($admitted);
verify(true, 'F34-01 matching Enhanced profile and guard remain admitted');
$profileDb->profileName = 'CoreGuarded';
fails(static function()use($admission,$admitted){$admission->invoke($admitted);},
	'MSMTransactionUnknown');
$admission->invoke($profileService);
verify(true,'Owner finance profile admits matching CoreGuarded guard without new P_S observer');
verify(!$profileDb->calls && !$profileDb->events && $profileDb->transaction_opened===0,
	'Owner direct Invoice admission reuses matching CoreGuarded guard with zero DML');
$guardProbe = new class($profileDb) extends MsmCoreGuardedTransaction {
	public function active() { return array('state'=>MsmDatabaseState::ACTIVE,'fresh'=>true,'owned'=>true); }
	public function requireSupportedIsolation(array $state) {}
};
$noCapability = new MsmInvoiceService($profileDb, $profileMeta, $guardProbe);
$expectedPlan = array('invoice'=>array('customer_id'=>4,'entity'=>1,'create_customer'=>false));
fails(static function()use($noCapability,$expectedPlan){
	$diagnostic=array('stage'=>'preflight'); $member=(object)array('id'=>1,'entity'=>1,'socid'=>4);
	$noCapability->create($member,9,$expectedPlan,new PreviewUser(),$diagnostic);
}, 'MSMCoreGuardedSessionUnsupported');
verify(!$profileDb->calls && !$profileDb->events && $profileDb->transaction_opened===0,
	'Owner finance admission still requires active owned guard and consumed file capability before DML');
// F38-10: actual public Invoice::create() must reject an altered FIRST
// direct-service call after the original controller capability was consumed.
// No synthetic Invoice factory is involved: denial precedes all Core APIs.
$sessionDir = sys_get_temp_dir().'/f38-10-invoice-'.bin2hex(random_bytes(8));
if (!mkdir($sessionDir, 0700)) { throw new RuntimeException('Cannot create F38-10 session'); }
$oldSessionPath = session_save_path();
$oldCookies = ini_get('session.use_cookies');
$oldLimiter = session_cache_limiter();
ini_set('session.use_cookies','0'); session_cache_limiter('');
session_save_path($sessionDir);
try {
	foreach (array('amount','invoice') as $mutation) {
		$sessionId='f38'.bin2hex(random_bytes(10));
		session_id($sessionId);
		verify(session_start(),'F38-10 invoice first-call session '.$mutation);
		$actor = new PreviewUser();
		$profile = new MsmTransactionProfile($profileDb,$profileMeta,1);
		$binding = $profile->binding($profile->current(),$actor,0);
		$originalRow = array('start'=>123,'end'=>456,'amount'=>24.5,
			'description'=>'Original fee','fingerprint'=>'original-fingerprint',
			'autocreate'=>false,'invoice'=>array('customer_id'=>4,
				'entity'=>1,'create_customer'=>false));
		$options = array('invoice'=>true,'autocreate'=>false,
			'sendmail'=>false,'description'=>'Original fee');
		$key=bin2hex(random_bytes(16));
		$_SESSION=array('msm_previews'=>array($key=>array(
			'owner'=>$actor->id,'entity'=>1,'phase'=>'confirm','revision'=>5,
			'profile'=>$binding,'ids'=>array(1),'options'=>$options,
			'rows'=>array(1=>$originalRow),
			'results'=>array(1=>array('status'=>'unknown','stop'=>false)))));
		$capability = new MsmFileBookingCheckpoint($key);
		verify(session_write_close(),'F38-10 invoice persist confirmation '.$mutation);
		verify(session_start(),'F38-10 invoice consume confirmation '.$mutation);
		$_SESSION['msm_previews'][$key]['phase']='processing';
		$_SESSION['msm_previews'][$key]['revision']=6;
		verify(session_write_close(),'F38-10 invoice persist consumed state '.$mutation);
		$expected = $originalRow; $expected['_profile']=$binding;
		$capability->requireProcessing(1,$binding,$actor,$expected,$options);
		$changedRow = $originalRow;
		if ($mutation === 'amount') { $changedRow['amount']=999; }
		else { $changedRow['invoice']['customer_id']=99; }
		$direct = new MsmInvoiceService($profileDb,$profileMeta,$guardProbe,$capability);
		$diagnostic = array();
		$beforeCalls = count($profileDb->calls);
		fails(static function()use($direct,$changedRow,$actor,&$diagnostic) {
			$member=(object)array('id'=>1,'entity'=>1,'socid'=>4);
			$direct->create($member,9,$changedRow,$actor,$diagnostic);
		}, 'MSMCoreGuardedSessionUnsupported');
		verify($diagnostic['stage']==='finance_precheck'
			&& count($profileDb->calls)===$beforeCalls,
			'F38-10 modified first direct Invoice call has zero Core business APIs '.$mutation);
		verify(session_start(),'F38-10 reopen for cleanup '.$mutation);
		session_destroy(); session_write_close();
		@unlink($sessionDir.'/sess_'.$sessionId);
	}
} finally {
	if (session_status()===PHP_SESSION_ACTIVE) { session_abort(); }
	foreach (glob($sessionDir.'/sess_*') ?: array() as $leftover) { @unlink($leftover); }
	@rmdir($sessionDir);
	session_save_path($oldSessionPath);
	ini_set('session.use_cookies',(string)$oldCookies);
	session_cache_limiter($oldLimiter);
}


// F34-02: after customer fetch, loss of the injected active guard must
// prevent even the NEXT member-link readback. The synthetic Core double
// makes the fetch boundary observable without any database/HTTP access.
class Cf05ReadbackCustomer extends InvoiceCustomerDouble
{
	private $fixtureDb;
	public function __construct($db) { parent::__construct($db); $this->fixtureDb = $db; }
	public function fetch($id) { $value = parent::fetch($id); $this->fixtureDb->calls[] = 'customer-fetch'; return $value; }
}
class Cf05ReadbackInvoiceService extends InvoiceServiceDouble
{
	protected function customer() { return new Cf05ReadbackCustomer($this->db); }
}
list($db,$booking,$row)=invoiceBookingFixture(true);
$readGuard = new Cf05BoundaryGuard($db); $readGuard->blockedAfterCall = 'customer-fetch';
$readService = new Cf05ReadbackInvoiceService($db, $booking->observer(), $readGuard);
$diagnostic = array('stage'=>'preflight','subscription_id'=>9,'invoice_id'=>0,'customer_id'=>0);
fails(static function()use($readService,$booking,$row,&$diagnostic) {
	$readService->create($booking->object,9,$row,new PreviewUser(),$diagnostic);
}, 'MSMTransactionUnknown');
verify($db->calls === array('customer-create','customer-fetch') && !$db->queries,
	'F34-02 customer-fetch context loss stops before member-link SELECT and Facture::create');

// Every persisted Invoice SELECT gets its own post-readback guard check.
// If one SELECT loses ownership, no subsequent SELECT or Core API may run.
$readbackSql = array(
	'SELECT entity, fk_soc',
	'SELECT COUNT(*) AS n, SUM(qty)',
	'SELECT COUNT(*) AS n FROM test_element_element',
	'SELECT client FROM'
);
foreach ($readbackSql as $index => $sqlPrefix) {
	list($db,$booking,$row)=invoiceBookingFixture(true);
	$readGuard = new Cf05BoundaryGuard($db); $readGuard->blockedAfterSql = $sqlPrefix;
	$readService = new InvoiceServiceDouble($db, $booking->observer(), $readGuard);
	$diagnostic = array('stage'=>'preflight','subscription_id'=>9,'invoice_id'=>0,'customer_id'=>0);
	fails(static function()use($readService,$booking,$row,&$diagnostic) {
		$readService->create($booking->object,9,$row,new PreviewUser(),$diagnostic);
	}, 'MSMTransactionUnknown');
	$readbackQueries = array_values(array_filter($db->queries, static function($query)use($readbackSql) {
		foreach ($readbackSql as $prefix) { if (strpos($query,$prefix)===0) { return true; } }
		return false;
	}));
	verify(count($readbackQueries) === $index + 1
		&& strpos($readbackQueries[$index],$sqlPrefix) === 0,
		'F34-02 guard loss after persisted readback stops next SELECT '.($index+1));
	verify($db->calls === $expectedCalls,
		'F34-02 lost readback prevents further Core operations '.($index+1));
}

// Early read-only table readiness is invoice-selective; final lock checks remain.
foreach (array('ecm_files', 'product') as $unsupportedTable) {
	list($db, $service, $row) = invoiceBookingFixture(); $db->family = 'mysql'; $db->nonTransactionalTable = $unsupportedTable;
	$oldProduct = $conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS ?? null;
	$conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS = $unsupportedTable === 'product' ? 7 : 0;
	$service->checkTables(false);
	verify(!$db->events && !$db->calls, 'contribution-only readiness ignores invoice/product engine '.$unsupportedTable);
	fails(static function () use ($service) { $service->checkTables(true); }, 'MSMTransactionUnsupported');
	verify(!$db->events && !$db->calls, 'invoice readiness fails before BEGIN/business writes '.$unsupportedTable);
	if ($oldProduct === null) { unset($conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS); }
	else { $conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS = $oldProduct; }
}
// I107-F01: only possible selected invoice/customer/contact events need Agenda.
$invoiceAgendaGlobals = $conf->global; $invoiceAgendaModules = $conf->modules;
foreach (array('BILL_CREATE','LINEBILL_INSERT','BILL_VALIDATE','COMPANY_CREATE','CONTACT_CREATE','COMPANY_MODIFY') as $event) {
	foreach (array(false,true) as $create) {
		foreach (array(false,true) as $badEngine) {
			$conf->modules = array('member'=>1,'invoice'=>1,'societe'=>1,'agenda'=>1);
			$conf->global = (object) array('THIRDPARTY_DEFAULT_CREATE_CONTACT'=>1);
			$conf->global->{'MAIN_AGENDA_ACTIONAUTO_'.$event} = 1;
			list($db, $service, $row) = invoiceBookingFixture($create); $db->family = 'mysql';
			if ($badEngine) { $db->nonTransactionalTable = 'actioncomm_resources'; }
			$selected = array('invoice'=>true,'autocreate'=>$create,'sendmail'=>false,'description'=>'Synthetic fee');
			$r = $service->book(1, $row, $selected, new PreviewUser(), false);
			$reachable = in_array($event,array('BILL_CREATE','LINEBILL_INSERT','BILL_VALIDATE'),true) || ($create && in_array($event,array('COMPANY_CREATE','CONTACT_CREATE'),true));
			$blocked = $badEngine && $reachable;
			verify($r['status'] === ($blocked ? 'failed' : 'success'), 'I107 invoice Agenda reachability '.$event.'/'.(int)$create.'/'.(int)$badEngine);
			$queries = preg_grep("/TABLE_NAME = 'test_actioncomm(?:_resources)?'/", $db->queries);
			verify((bool)$queries === $reachable, 'I107 no unreachable invoice Agenda dependency '.$event.'/'.(int)$create);
			if ($blocked) { verify(!$db->calls && !in_array('subscription',$db->events,true), 'I107 invoice Agenda nontransactional gate before all business APIs '.$event); }
			elseif ($reachable) {
				$locks = array_keys(array_filter($db->readOrder,static function($sql){return strpos($sql,'FOR UPDATE')!==false;}));
				$engines = array_keys(array_filter($db->readOrder,static function($sql){return strpos($sql,'SELECT ENGINE AS engine')===0;}));
				verify(max($locks)<min($engines), 'I107 Agenda metadata remains after all invoice locks '.$event);
			}
		}
	}
}
$conf->modules = array('member'=>1,'invoice'=>1,'societe'=>1,'agenda'=>1);
$conf->global = (object) array('MAIN_AGENDA_ACTIONAUTO_CONTACT_CREATE'=>1);
list($db,$service,$row)=invoiceBookingFixture(true); $db->nonTransactionalTable='actioncomm';
$selected=array('invoice'=>true,'autocreate'=>true,'sendmail'=>false,'description'=>'Synthetic fee');
verify($service->book(1,$row,$selected,new PreviewUser(),false)['status']==='success', 'I107 disabled automatic contact creation has no CONTACT_CREATE dependency');
foreach (array('REPEATABLE READ','READ COMMITTED','SERIALIZABLE','READ UNCOMMITTED') as $level) {
	$conf->global=(object)array('MAIN_AGENDA_ACTIONAUTO_BILL_CREATE'=>1);
	list($db,$service,$row)=invoiceBookingFixture(true);$db->family='mysql';$db->nextIsolation=$level;
	$r=$service->book(1,$row,$selected,new PreviewUser(),false);
	verify($r['status']===($level==='REPEATABLE READ'?'success':'failed'), 'I107 invoice isolation and Agenda combined '.$level);
	if($level!=='REPEATABLE READ'){verify(!$db->calls&&!in_array('subscription',$db->events,true)&&$r['rollback']==='confirmed','I107 invoice isolation rejects before customer/subscription/invoice '.$level);}
}
// Direct nested Invoice guard uses the same event policy and retains safe teardown.
list($db,$service,$row)=invoiceBookingFixture();$db->family='mysql';$state=$service->observer();$state->beforeBegin();$db->nextIsolation='READ COMMITTED';$db->begin();$state->afterBegin();
$guard=new ReflectionMethod(MsmInvoiceService::class,'owned');$guard->setAccessible(true);
fails(static function()use($guard,$service){$guard->invoke($service->adapter);},'MSMTransactionUnsupported');
verify($state->rollbackContext()['owned']&&!$db->calls,'I107 Invoice policy rejection preserves own rollback eligibility');$db->rollback();verify($state->completed('ROLLBACK',true)['state']==='IDLE','I107 Invoice policy own rollback confirmed');
$conf->global=$invoiceAgendaGlobals;$conf->modules=$invoiceAgendaModules;

// F38-12: real production Preview->fingerprint->Booking->Invoice flow for
// TWO independently confirmed members in a single synthetic batch, with
// Facture::validate() fixture reproducing Core's in-process alias rewrite.
// This uses the actual Preview and Booking validation, not a fake comparator.
class F3812InvoiceProfile extends MsmInvoiceProfile
{
	protected function paymentTerm() { return 1; }
	protected function paymentTermLabel($id, ?array &$display = null) { return 'Synthetic term'; }
	protected function vat($product) { return 0; }
}
class F3812PreviewMember extends PreviewMember
{
	public function fetch_thirdparty()
	{
		$this->thirdparty=(object)array('id'=>4,'entity'=>1,'client'=>1,
			'name'=>'Synthetic customer','multicurrency_code'=>'EUR');
		return 1;
	}
}
class F3812Preview extends PreviewFixtureService
{
	public function __construct($db,$member)
	{
		// Preview fixture models only the read-only Core member fields,
		// while Booking still uses its original Adherent/transaction double.
		$readMember=new F3812PreviewMember();
		foreach (array('id','typeid','entity','socid','email','morphy','company') as $field) {
			$readMember->$field=$member->$field;
		}
		parent::__construct($db,$readMember);
		$this->type=(object)array('duration'=>'1y','label'=>'Synthetic type',
			'amount'=>'24.5','status'=>1,'subscription'=>1);
	}
	protected function invoiceProfile() { return new F3812InvoiceProfile($this->db); }
	// A known readable synthetic linked customer; actual Core third-party
	// access checks are covered in the existing dedicated rights tests.
	protected function subscriptionThirdPartyForBatch($user,$invoice,$autocreate)
	{
		$this->member->thirdparty=(object)array('id'=>4,'entity'=>1,'client'=>1,
			'name'=>'Synthetic customer','multicurrency_code'=>'EUR');
		return false;
	}
}
class F3812Database extends InvoiceDatabaseDouble
{
	public function query($sql)
	{
		if (strpos($sql,'SELECT rowid FROM test_subscription WHERE fk_adherent = ')===0
			|| strpos($sql,'SELECT rowid, dateadh, datef FROM test_subscription WHERE fk_adherent = ')===0) {
			$this->queries[]=$sql;
			return (object)array('rows'=>array()); // no overlapping synthetic contributions
		}
		return parent::query($sql);
	}
}
class F3812Member extends BookingMemberDouble
{
	public function fetch_thirdparty($force_thirdparty_id = 0)
	{
		$this->thirdparty=(object)array('id'=>4,'entity'=>1,'client'=>1,
			'name'=>'Synthetic customer','multicurrency_code'=>'EUR');
		return 1;
	}
}
class F3812NormalizingInvoice extends InvoiceObjectDouble
{
	public static $canonical='mod_facture_mercure';
	public function validate($user)
	{
		$answer=parent::validate($user);
		if ($answer>0) {
			global $conf;
			$conf->global->FACTURE_ADDON=self::$canonical;
		}
		return $answer;
	}
}
class F3812InvoiceService extends InvoiceServiceDouble
{
	protected function invoice() { return new F3812NormalizingInvoice($this->db); }
}
class F3812Booking extends BookingServiceDouble
{
	public $adapter;
	protected function preview($member) { return new F3812Preview($this->profileDb,$member); }
	protected function invoicing() { return $this->adapter; }
}
$f3812OriginalGlobal=$conf->global;
$f3812OriginalModules=$conf->modules;
$f3812OriginalCurrency=$conf->currency;
$f3812OriginalMysoc=$mysoc;
try {
	$conf->modules=array('member'=>1,'invoice'=>1,'societe'=>1);
	$conf->currency='EUR';
	$mysoc=(object)array('country_id'=>1);
	foreach (array(null,'','0',0,'terre','mercure') as $rawModel) {
		$conf->global=new stdClass();
		$conf->global->ADHERENT_VAT_FOR_SUBSCRIPTIONS='0';
		if ($rawModel!==null) { $conf->global->FACTURE_ADDON=$rawModel; }
		$canonical=$rawModel==='mercure'?'mod_facture_mercure'
			:(version_compare(DOL_VERSION,'23.0.0','>=')?'mod_facture_mars':'mod_facture_terre');
		F3812NormalizingInvoice::$canonical=$canonical;
		$db=new F3812Database();
		$db->family='mysql';
		$db->customerId=4;
		$booking=new F3812Booking($db);
		$actor=new PreviewUser();
		$booking->object=new F3812Member($db);
		$booking->object->entity=1; $booking->object->typeid=1;
		$booking->object->socid=4; $booking->object->email='synthetic@example.invalid';
		$booking->object->morphy='phy'; $booking->object->firstname='Synthetic';
		$booking->object->lastname='Member';
		$booking->object->status=Adherent::STATUS_VALIDATED;
		$booking->adapter=new F3812InvoiceService($db,$booking->observer(),$booking->observer());
		$options=array('invoice'=>true,'autocreate'=>false,
			'sendmail'=>false,'description'=>'Synthetic fee');
		$requestedStart=stamp('2030-01-01');
		$expectedRows=array();
		foreach (array(1,2) as $id) {
			$member=clone $booking->object;
			$member->id=$id;
			$row=(new F3812Preview($db,$member))->previewSubscriptionWithOptions(
				$actor,$requestedStart,true,false,null,false,$options['description']);
			verify(!$row['errors'] && !empty($row['fingerprint'])
				&& $row['invoice']['number_model']===$canonical,
				'F38-12 original confirmed invoice preview member '.$id.' '.var_export($rawModel,true));
			$expectedRows[$id]=$row;
		}
		$preCoreRaw=getDolGlobalString('FACTURE_ADDON');
		verify($preCoreRaw===($rawModel===null?'':(string)$rawModel), 'F38-12 original Core setting not mutated by previews');
		$batch=array('profile'=>FixtureTransactionProfile::context($db,$actor),
			'ids'=>array(1,2),'rows'=>$expectedRows,'options'=>$options,
			'revision'=>5,'phase'=>'processing','results'=>array(),'overlap'=>array());
		$pdf=new class {
			public $calls=0;
			public function generate($identity,$user) {
				$this->calls++;
				return array('status'=>'verified','message'=>'Synthetic PDF');
			}
		};
		$save=static function(array $value) { return true; };
		$mail=new MsmSubscriptionMail($db);
		$done=msmProcessBooking($batch,$booking,$mail,$actor,$save,$pdf);
		verify(($done['results'][1]['status']??null)==='success'
			&& ($done['results'][2]['status']??null)==='success'
			&& $pdf->calls===2
			&& count(array_keys($db->events,'subscription',true))===2
			&& count(array_keys($db->calls,'invoice-validate',true))===2,
			'F38-12 two confirmed members survive Core normalized model in real Booking/Invoice adapter flow '
			.var_export($rawModel,true).' results='.json_encode($done['results'])
			.' calls='.json_encode($db->calls).' events='.json_encode($db->events));
		verify(getDolGlobalString('FACTURE_ADDON')===$canonical,
			'F38-12 Core validate adapter reproduced in-process normalization');
		$after=new F3812Preview($db,(function()use($booking) {
			$member=clone $booking->object; $member->id=2; return $member;
		})());
		$fresh=$after->previewSubscriptionWithOptions($actor,$requestedStart,true,false,
			$expectedRows[2]['end'],false,$options['description']);
		verify($fresh['fingerprint']===$expectedRows[2]['fingerprint'],
			'F38-12 second-member full production preview fingerprint stable after Core normalization');
	}
	// Genuine effective model modification, after original confirmation, must
	// STILL fail before the second business write.
	$conf->global=new stdClass();
	$conf->global->ADHERENT_VAT_FOR_SUBSCRIPTIONS='0';
	$conf->global->FACTURE_ADDON='terre';
	$otherNumber=version_compare(DOL_VERSION,'23.0.0','>=')?'mod_facture_mars':'mod_facture_terre';
	$db=new F3812Database(); $db->family='mysql'; $db->customerId=4;
	$booking=new F3812Booking($db); $actor=new PreviewUser();
	$booking->object=new F3812Member($db);
	$booking->object->entity=1; $booking->object->typeid=1;
	$booking->object->socid=4; $booking->object->email='synthetic@example.invalid';
	$booking->object->morphy='phy'; $booking->object->firstname='Synthetic';
	$booking->object->lastname='Member'; $booking->object->status=Adherent::STATUS_VALIDATED;
	$booking->adapter=new F3812InvoiceService($db,$booking->observer(),$booking->observer());
	$opts=array('invoice'=>true,'autocreate'=>false,'sendmail'=>false,'description'=>'Synthetic fee');
	$start=stamp('2030-01-01');
	$member=clone $booking->object; $member->id=2;
	$original=(new F3812Preview($db,$member))->previewSubscriptionWithOptions($actor,$start,true,false,null,false,$opts['description']);
	verify(!$original['errors'] && $original['invoice']['number_model']===$otherNumber,
		'F38-12 negative original confirmation supported');
	$conf->global->FACTURE_ADDON='mod_facture_mercure';
	$changed=(new F3812Preview($db,$member))->previewSubscriptionWithOptions($actor,$start,true,false,
		$original['end'],false,$opts['description']);
	verify(!$changed['errors'] && $changed['fingerprint']!==$original['fingerprint'],
		'F38-12 different effective numbering model changes full fingerprint');
	$result=$booking->book(2,$original,$opts,$actor,false);
	verify(($result['status']??null)==='skipped'
		&& ($result['message']??null)==='MSMChangedConfirmation'
		&& !in_array('subscription',$db->events,true)
		&& !$db->calls,
		'F38-12 changed effective model rejects second member before all business APIs');
} finally {
	$conf->global=$f3812OriginalGlobal;
	$conf->modules=$f3812OriginalModules;
	$conf->currency=$f3812OriginalCurrency;
	$mysoc=$f3812OriginalMysoc;
}

// F30-01: use Core Product::fetch() and the real preview, fingerprint and booking paths.
require_once DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';
class F30ProductDatabase extends F3812Database
{
	public $product = array('rowid' => 9, 'ref' => 'SYN', 'label' => 'Synthetic service',
		'entity' => 1, 'tosell' => 1, 'fk_product_type' => 1, 'duration' => '',
		'localtax1_tx' => '0.0000', 'localtax2_tx' => '0.0000');
	public $productAccessible = true;
	public $productAccess = array();
	public $productLookupFails = false;
	public $productQueries = array();
	public $displayReads = 0;
	public $productReadFailure;
	public $productReadsUntilFailure = 0;

	public function query($sql)
	{
		if (preg_match('/\btest_product\b/', $sql)) { $this->productQueries[] = $sql; }
		if ($sql === "SELECT lang, label, description, note as other FROM test_product_lang WHERE fk_product = 9") {
			global $langs;
			return (object) array('rows' => array((object) array(
				'lang' => $langs->getDefaultLang(), 'label' => '', 'description' => '', 'other' => '')));
		}
		if ($sql === "SELECT ref, label FROM test_product WHERE rowid = 9 AND entity = 1 AND ref = 'SYN' AND tosell = 1") {
			$this->displayReads++;
			return (object) array('rows' => array((object) array('ref' => 'SYN', 'label' => $this->product['label'])));
		}
		if (strpos($sql, 'FROM test_product as p') !== false && preg_match('/ WHERE p\.rowid = (-?[0-9]+)\b/', $sql, $id)) {
			if ($this->productReadFailure && $this->productReadsUntilFailure-- === 0) {
				if ($this->productReadFailure instanceof Throwable) { throw $this->productReadFailure; }
				return false;
			}
			if ((int) $id[1] !== $this->product['rowid']) { return (object) array('rows' => array()); }
			// Supply nullable fields projected by each pinned Core version.
			preg_match_all('/\bp\.([a-z_][a-z_0-9]*)/', strstr($sql, ' FROM ', true), $fields);
			$row = $this->product + array_fill_keys($fields[1], null)
				+ array('note_private' => null, 'tva_npr' => 0, 'tms' => null);
			return (object) array('rows' => array((object) $row));
		}
		if (preg_match('/^SELECT COUNT\(dbt\.rowid\) as nb FROM test_(product|produit) as dbt WHERE dbt\.rowid IN \(([0-9]+)\) AND dbt\.entity IN \(([0-9,]+)\)$/D', $sql, $access)) {
			$this->productAccess[] = array($access[1], (int) $access[2], $access[3]);
			if ($access[1] !== 'product' || $this->productLookupFails) { return false; }
			$allowed = $this->productAccessible && (int) $access[2] === $this->product['rowid']
				&& in_array((string) $this->product['entity'], explode(',', $access[3]), true);
			return (object) array('rows' => array((object) array('nb' => (int) $allowed)));
		}
		if (strpos($sql, ' FROM test_extrafields ') !== false) { return (object) array('rows' => array()); }
		return parent::query($sql);
	}

	public function num_rows($result) { return count($result->rows); }
	public function jdate($date) { return $date === null ? null : strtotime($date); }
	public function sanitize($value, $numericList = 0) { return $value; }
}
$f30Global = $conf->global; $f30Modules = $conf->modules; $f30Company = $mysoc;
$f30Hooks = $hookmanager ?? null; $f30ExtraFields = $extrafields ?? null;
try {
	$hookmanager = null; $extrafields = null;
	$conf->global = (object) array('ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS' => 9, 'ADHERENT_VAT_FOR_SUBSCRIPTIONS' => '0');
	$conf->modules = array('member' => 1, 'invoice' => 1, 'societe' => 1, 'product' => 1);
	$mysoc = (object) array('country_id' => 1);
	$actor = new PreviewUser();
	$options = array('invoice' => true, 'autocreate' => false, 'sendmail' => false, 'description' => 'Synthetic fee');
	$baseModules = array('member' => 1, 'invoice' => 1, 'societe' => 1);
	$cases = array(
		'tax1 becomes nonzero' => array('localtax1_tx' => '5.0000'),
		'tax2 becomes nonzero' => array('localtax2_tx' => '5.0000'),
		'tax1 changes zero spelling' => array('localtax1_tx' => '0.00'),
		'tax2 changes zero spelling' => array('localtax2_tx' => '0.00'),
		'product no longer saleable' => array('tosell' => 0),
		'product no longer accessible' => array(),
		'product changes entity' => array('entity' => 2),
		'product no longer exists' => array('rowid' => 10),
		'product changes identity' => array('rowid' => 10),
		'product access query fails' => array(),
		'product modules disabled' => array(),
		'invoice right revoked' => array(),
		'contribution only' => array('localtax1_tx' => '5.0000'),
		'changed confirmed description' => array(),
	);
	$noProductSettings = array('invoice without product' => '0', 'invoice with unset product' => null,
		'invoice with empty product' => '', 'invoice with no-product sentinel' => '-1');
	$staleProductSettings = array('sentinel changes to empty' => array('-1', ''), 'empty changes to product' => array('', '9'));
	$invalidProductSettings = array('malformed product setting' => '9x', 'overflowing product setting' => (string) PHP_INT_MAX.'0',
		'negative product setting' => '-2');
	$cases += array_fill_keys(array_keys($noProductSettings + $staleProductSettings + $invalidProductSettings), array());
	$initialProductSettings = $noProductSettings
		+ array_map(static function ($change) { return $change[0]; }, $staleProductSettings)
		+ array_fill_keys(array_keys($invalidProductSettings), '') + array('contribution only' => '9x');
	$positive = array();
	foreach (array('product' => 0, 'service' => 1) as $kind => $type) {
		foreach (array(array('product'), array('service'), array('product', 'service')) as $modules) {
			$positive[$kind.' / '.implode('+', $modules)] = array($type, $modules);
		}
	}
	$positive['localized product'] = array(1, array('product'));
	$completed = array();
	foreach ($cases + array_fill_keys(array_keys($positive), array()) as $case => $change) {
		[$type, $modules] = $positive[$case] ?? array(1, array('product'));
		$conf->modules = $baseModules + array_fill_keys($modules, 1);
		$noProduct = array_key_exists($case, $noProductSettings);
		$initialProduct = array_key_exists($case, $initialProductSettings) ? $initialProductSettings[$case] : '9';
		if ($initialProduct === null) { unset($conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS); }
		else { $conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS = $initialProduct; }
		$actor->denied = array();
		$db = new F30ProductDatabase();
		$db->product['fk_product_type'] = $type;
		$booking = new F3812Booking($db);
		$booking->object = new F3812Member($db);
		$booking->object->id = 1;
		$booking->object->entity = 1;
		$booking->object->typeid = 1;
		$booking->object->socid = 4;
		$booking->object->email = 'synthetic@example.invalid';
		$booking->object->morphy = 'phy';
		$booking->object->status = Adherent::STATUS_VALIDATED;
		$booking->adapter = new InvoiceServiceDouble($db, $booking->observer(), $booking->observer());
		$conf->global->MAIN_MULTILANGS = (int) ($case === 'localized product');
		$options['description'] = 'Synthetic fee';
		$invoiceSelected = $case !== 'contribution only';
		$options['invoice'] = $invoiceSelected;
		$preview = new F3812Preview($db, $booking->object);
		$confirmed = $preview->previewSubscriptionWithOptions($actor, stamp('2030-01-01'), $invoiceSelected, false, null, false, $options['description']);
		$configured = $invoiceSelected && $initialProduct === '9';
		verify($db->productAccess === ($configured ? array_fill(0, 4, array('product', 9, '1')) : array()),
			'F60-01 both production guards use configured-prefix product and current entity: '.$case);
		verify(!$confirmed['errors'], 'F60-01 valid original confirmation: '.$case);
		if ($configured) {
			$snapshot = $confirmed['invoice']['product_snapshot'];
			verify($snapshot['localtax1_tx'] === '0.0000' && $snapshot['localtax2_tx'] === '0.0000'
				&& $confirmed['invoice']['product'] === 9 && $confirmed['invoice']['type'] === $type,
				'F60-01 confirmation binds product type and original tax strings');
		} elseif ($invoiceSelected) {
			verify($confirmed['invoice']['product'] === 0
				&& $confirmed['invoice']['settings']['ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS'] === (string) $initialProduct,
				'Issue #68 free-line confirmation preserves raw product setting: '.$case);
		} else {
			verify(!isset($confirmed['invoice']), 'F60-01 contribution-only confirmation has no invoice plan');
		}

		if ($case === 'localized product') {
			$display = array();
			$localized = $preview->previewSubscriptionWithOptions($actor, $confirmed['start'], true, false,
				$confirmed['end'], false, $options['description'], $display);
			verify($localized === $confirmed && $confirmed['invoice']['product_snapshot']['label'] === ''
				&& $display['product']['label'] === 'Synthetic service' && $db->displayReads === 1,
				'LOC-02 actual Product::fetch and preview keep effective snapshot while displaying base label');
			$db->displayReads = 0;
		}
		if ($case === 'changed confirmed description') { $options['description'] = 'Changed confirmed fee'; }

		$db->product = $change + $db->product;
		$db->productAccessible = $case !== 'product no longer accessible';
		$db->productLookupFails = $case === 'product access query fails';
		if ($case === 'product modules disabled') { $conf->modules = $baseModules; }
		if ($case === 'product changes identity') { $conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS = 10; }
		if ($case === 'invoice right revoked') { $actor->denied = array('facture.creer'); }
		if (isset($staleProductSettings[$case])) { $conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS = $staleProductSettings[$case][1]; }
		if (isset($invalidProductSettings[$case])) { $conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS = $invalidProductSettings[$case]; }
		$fresh = $preview->previewSubscriptionWithOptions($actor, $confirmed['start'], $invoiceSelected, false, $confirmed['end'], false, $options['description']);
		if (strpos($case, 'becomes nonzero') !== false) {
			verify($fresh['errors'] === array('MSMInvoiceProductLocalTaxUnsupported'), 'F30-01 fresh local-tax rejection: '.$case);
		} elseif (isset($cases[$case]) && strpos($case, 'product ') === 0 && $case !== 'product changes identity') {
			verify($fresh['errors'] === array('MSMProductUnavailable'), 'F30-01 fresh product rejection: '.$case);
		} elseif (isset($staleProductSettings[$case]) || strpos($case, 'changes zero spelling') !== false || $case === 'product changes identity') {
			verify(!$fresh['errors'] && $fresh['fingerprint'] !== $confirmed['fingerprint'],
				'F60-01 changed product or tax representation invalidates fingerprint: '.$case);
		}

		$result = $booking->book(1, $confirmed, $options, $actor, false);
		if ($case === 'localized product' || $case === 'changed confirmed description') {
			verify($db->displayReads === 0, 'LOC booking revalidation never reads base-label projection');
		}
		if (isset($positive[$case]) || $noProduct) {
			verify($result['status'] === 'success' && $db->saved !== null && $db->link
				&& $db->invoice->fk_statut === 1 && $db->invoiceLine->product === ($configured ? 9 : 0)
				&& $db->invoiceLine->product_type === $type && (float) $db->invoiceLine->vat === 0.0
				&& $db->invoiceLine->localtax === array(0, 0) && $confirmed['amount'] === 24.5
				&& $db->invoiceLine->qty === 1 && $db->invoiceLine->total === $confirmed['amount']
				&& $db->calls === array('invoice-create', 'invoice-line', 'invoice-validate'),
				'F30-01 decimal-zero product reaches normal linked invoice workflow');
			if ($noProduct) {
				verify(!$db->productQueries, 'Issue #68 no product fetch, engine check or lock: '.$case);
			}
			$completed[] = $case;
		} elseif (!$invoiceSelected) {
			verify($result['status'] === 'success' && $db->saved !== null && !$db->calls && !$db->productQueries,
				'Issue #68 contribution-only booking ignores malformed product setting');
			$completed[] = $case;
		} elseif (isset($invalidProductSettings[$case])) {
			verify($fresh['errors'] === array('MSMProductUnavailable') && $result['status'] === 'failed'
				&& $result['message'] === 'MSMProductUnavailable' && !$db->events && !$db->calls && !$db->productQueries && $db->saved === null,
				'Issue #68 invalid product setting is rejected without transaction or business writes: '.$case);
		} elseif ($case === 'invoice right revoked') {
			verify($result['status'] === 'failed' && $result['message'] === 'NotEnoughPermissions'
				&& !$db->events && !$db->calls, 'F60-01 revoked invoice right blocks booking before business APIs');
		} else {
			verify($result['status'] === 'skipped' && $result['message'] === 'MSMChangedConfirmation'
				&& $result['rollback'] === 'confirmed' && !in_array('subscription', $db->events, true) && !$db->calls,
				'F30-01 changed confirmation rejects before all business APIs: '.$case);
		}
	}
	verify($completed === array_merge(array('contribution only'), array_keys($noProductSettings), array_keys($positive)),
		'F60-01 all configured workflows and no-product controls executed');

	// Contract-only sharing hook, with no booking of a foreign-entity product.
	$db->product['entity'] = 2;
	$db->productAccess = array();
	$unshared = $preview->previewSubscriptionWithOptions($actor, $confirmed['start'], true, false);
	verify($unshared['errors'] === array('MSMProductUnavailable') && !$db->productAccess,
		'F60-01 the independent entity gate rejects a nonshared foreign product before Core lookup');
	$hookmanager = new class {
		public $resPrint = '';
		public function executeHooks($name, $parameters, ...$args)
		{
			$this->resPrint = $name === 'hookGetEntity' && $parameters['element'] === 'product'
				&& $parameters['shared'] === 1 ? '2' : '';
			return 0;
		}
	};
	$shared = $preview->previewSubscriptionWithOptions($actor, $confirmed['start'], true, false);
	verify(!$shared['errors'] && $shared['invoice']['product_snapshot']['entity'] === 2
		&& $db->productAccess === array_fill(0, 4, array('product', 9, '1,2')),
		'F60-01 the two Core checks use the same explicit product sharing scope as the entity precheck');
} finally {
	$conf->global = $f30Global;
	$conf->modules = $f30Modules;
	$mysoc = $f30Company;
	$hookmanager = $f30Hooks;
	$extrafields = $f30ExtraFields;
}

require_once __DIR__.'/../fixtures/invoice-preflight.php';
class Gr02InvoiceDatabase extends F30ProductDatabase
{
	use Gr02PaymentTermReads;
	public $profileRaw;
	public function query($sql)
	{
		if ($this->active && $this->termFailure instanceof MsmDatabaseContextChanged
			&& strpos($sql, ' FROM '.MAIN_DB_PREFIX.'c_payment_term as t') !== false) {
			$this->native = clone $this->native;
		}
		return $this->termQuery($sql) ?? parent::query($sql);
	}
	public function lasterror() { return 'Synthetic private SQL failure'; }
}

$originalConf = clone $conf;
try {
	$hookmanager = null; $extrafields = null;
	$mysoc = (object) array('country_id'=>1);
	$conf->currency = 'EUR';
	$conf->modules = array('member'=>1,'invoice'=>1,'societe'=>1,'product'=>1);
	$conf->global = (object) array('ADHERENT_VAT_FOR_SUBSCRIPTIONS'=>'0','ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS'=>'9');
	$options = array('invoice'=>true,'autocreate'=>false,'sendmail'=>false,'description'=>'Synthetic fee');
	$actor = new PreviewUser();
	foreach (array('mariadb','mysql') as $family) {
		foreach (array('fetch','default','missing','product-first','product-plan','product-throw','native-throw','context','lost-rollback') as $case) {
			$db = new Gr02InvoiceDatabase();
			$db->family = $family;
			if ($family === 'mysql') {
				$db->profileRaw = json_encode(array('version'=>1,'family'=>'mysql','profile'=>'EnhancedMySQL','nonce'=>str_repeat('a',32)));
			}
			$booking = new class($db) extends F3812Booking {
				protected function preview($member) { return new Gr02Preview($this->profileDb, $member, new Gr02InvoiceReader($this->profileDb)); }
			};
			$member = new F3812Member($db);
			$member->id = 1; $member->entity = 1; $member->socid = 4; $member->typeid = 1;
			$member->email = 'synthetic@example.invalid'; $member->morphy = 'phy'; $member->company = '';
			$member->status = Adherent::STATUS_VALIDATED;
			$member->firstname = 'Synthetic'; $member->lastname = 'Preflight';
			$booking->object = $member;
			$booking->adapter = new InvoiceServiceDouble($db, $booking->observer(), $booking->observer());
			$preview = new Gr02Preview($db, $member, new Gr02InvoiceReader($db));
			$start = stamp('2030-01-01');
			$confirmed = $preview->previewSubscriptionWithOptions($actor, $start, true, false, null, false, $options['description']);
			verify(!$confirmed['errors'] && $confirmed['invoice']['term'] === 7 && $confirmed['invoice']['product'] === 9
				&& $confirmed['invoice']['quantity'] === 1 && $confirmed['invoice']['price_base'] === 'TTC'
				&& $confirmed['amount'] === 24.5 && $db->termReads === array('default','fetch'), 'GR02 actual positive plan '.$family.'/'.$case);
			$member->id = 2;
			$second = (new Gr02Preview($db, $member, new Gr02InvoiceReader($db)))->previewSubscriptionWithOptions($actor, $start, true, false, null, false, $options['description']);

			$fault = static function () use ($db, $case) {
				$db->termFailure = array('fetch'=>'fetch','default'=>'default','missing'=>'missing','lost-rollback'=>'fetch',
					'native-throw'=>new RuntimeException('MSMChangedConfirmation'),
					'context'=>new MsmDatabaseContextChanged('MSMTransactionUnknown'))[$case] ?? null;
				if (strpos($case, 'product-') === 0) {
					$db->productReadFailure = $case === 'product-throw' ? new RuntimeException('Synthetic private SQL failure') : true;
					$db->productReadsUntilFailure = $case === 'product-first' ? 0 : 1;
				}
				$db->rollbackFail = $case === 'lost-rollback';
			};
			$fault();
			$result = $booking->book(1, $confirmed, $options, $actor, false);
			$uncertain = in_array($case, array('context','lost-rollback'), true);
			$expectedStatus = $uncertain ? 'unknown' : ($case === 'missing' ? 'skipped' : 'failed');
			$expectedReason = $uncertain ? 'MSMTransactionUnknown' : ($case === 'missing' ? 'MSMChangedConfirmation' : 'MSMInvoicePreflightDatabaseError');
			verify($result['status'] === $expectedStatus && $result['message'] === $expectedReason && $result['stop'] === $uncertain
				&& $result['rollback'] === ($uncertain ? 'unconfirmed' : 'confirmed'),
				'GR02 actual Booking '.$family.'/'.$case.' observed '.$result['status'].'/'.$result['message'].'/'.$result['rollback']);
			verify($db->saved === null && !$db->calls && !in_array('subscription', $db->events, true)
				&& count(array_keys($db->events, 'rollback', true)) === (int) ($case !== 'context'),
				'GR02 no business write, only eligible rollback '.$family.'/'.$case);
			$fault();
			if ($case === 'missing') {
				$fresh = $preview->previewSubscriptionWithOptions($actor, $start, true, false, null, false, $options['description']);
				verify($fresh['errors'] === array('MSMInvoicePaymentTermUnsupported'), 'GR02 missing native dictionary row is an ordinary refusal');
			} elseif ($case === 'context') {
				try {
					$preview->previewSubscriptionWithOptions($actor, $start, true, false, null, false, $options['description']);
					throw new LogicException('Expected original context exception');
				} catch (MsmDatabaseContextChanged $error) { verify($error === $db->termFailure, 'GR02 preview propagates the original context exception'); }
			} else {
				fails(static function () use ($preview, $actor, $start, $options) {
					$preview->previewSubscriptionWithOptions($actor, $start, true, false, null, false, $options['description']);
				}, 'MSMInvoicePreflightDatabaseError');
			}
			if (!$uncertain) {
				$db->termFailure = null; $db->productReadFailure = null;
				$next = $booking->book(2, $second, $options, $actor, false);
				verify($next['status'] === 'success' && $db->saved->fk_adherent === 2, 'GR02 safe rollback allows independent next member '.$family.'/'.$case);
			}
		}
	}
} finally {
	$conf = $originalConf;
	$hookmanager = $f30Hooks; $extrafields = $f30ExtraFields; $mysoc = $f30Company;
}
verify(msmBookingResultReason('MSMInvoicePreflightDatabaseError') === msmText('MSMInvoicePreflightDatabaseError')
	&& msmBookingResultReason('Synthetic private SQL failure') === '',
	'GR02 booking presents the finite diagnostic key without private SQL details');
echo "PASS: GR02 invoice planning, actual MariaDBSnapshot and EnhancedMySQL Booking classification (synthetic reads and transaction observations).\n";

echo ($passed - $beforeInvoice)." invoice transaction assertions passed (synthetic Core API doubles; no database).\n";
ob_end_flush();
