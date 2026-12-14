<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/booking.php';
require_once __DIR__.'/../../class/invoice.class.php';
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

class TaxPreflightProfile extends MsmInvoiceProfile
{
	protected function paymentTerm() { return 1; }
	protected function paymentTermLabel($id, ?array &$display = null) { return 'Synthetic term'; }
}
class TaxPreflightPreview extends PreviewFixtureService
{
	protected function invoiceProfile() { return new TaxPreflightProfile($this->db); }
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

require_once __DIR__.'/invoice-preflight.php';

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
