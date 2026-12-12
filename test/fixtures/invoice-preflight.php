<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require_once DOL_DOCUMENT_ROOT.'/core/db/mysqli.class.php';
require_once __DIR__.'/../../class/preview.class.php';

/** Drive the real Core dictionary methods with finite read observations. */
trait Gr02PaymentTermReads
{
	public $defaultTerm = 7;
	public $termFailure;
	public $termReads = array();

	protected function termQuery($sql)
	{
		$dictionary = ' FROM '.MAIN_DB_PREFIX.'c_payment_term as t';
		if (strpos($sql, $dictionary) === false) { return null; }
		$default = strpos($sql, "t.code = 'RECEP'") !== false;
		$this->termReads[] = $default ? 'default' : 'fetch';
		if ($this->termFailure instanceof Throwable) { throw $this->termFailure; }
		if ($this->termFailure === end($this->termReads)) { return false; }
		$row = $default ? ($this->defaultTerm > 0 ? array('rowid'=>$this->defaultTerm) : array())
			: ($this->termFailure === 'missing' ? array() : array('rowid'=>7,'entity'=>1,'code'=>'RECEP','libelle'=>'On receipt',
				'sortorder'=>1,'active'=>1,'libelle_facture'=>'','type_cdr'=>0,'nbjour'=>0,'decalage'=>0));
		return (object) array('rows'=>$row ? array((object) $row) : array());
	}
}

// The PaymentTerm constructor requires a DoliDB instance even for finite synthetic reads.
final class Gr02InvoiceReader extends DoliDBMysqli
{
	use Gr02PaymentTermReads;
	private $productReader;
	public function __construct($productReader = null)
	{
		$this->productReader = $productReader;
		$this->prefix_db = MAIN_DB_PREFIX;
	}
	public function query($query, $usesavepoint = 0, $type = 'auto', $result_mode = 0)
	{
		return $this->productReader === null ? $this->termQuery($query) : $this->productReader->query($query);
	}
	public function num_rows($resultset) { return count($resultset->rows); }
	public function fetch_object($resultset) { return array_shift($resultset->rows); }
	public function free($resultset = null) {}
	public function lasterror() { return 'Synthetic private SQL failure'; }
	public function escape($stringtoencode) { return $stringtoencode; }
}

class Gr02Preview extends MsmPreviewService
{
	private $reader;
	public function __construct($db, $member, Gr02InvoiceReader $reader)
	{
		parent::__construct($db, $member);
		$this->reader = $reader;
	}
	protected function invoiceProfile() { return new MsmInvoiceProfile($this->reader); }

	protected function subscriptionTypeForBatch($user)
	{
		return (object) array('duration'=>'1y','label'=>'Synthetic type','amount'=>'24.5','status'=>1,'subscription'=>1);
	}
	public function checkSubscriptionPeriodForBatch($start, $end) { return array(); }
	protected function subscriptionThirdPartyForBatch($user, $invoice, $autocreate)
	{
		$this->member->thirdparty = (object) array('id'=>(int) $this->member->socid,'entity'=>1,'client'=>1,'name'=>'Synthetic customer');
		return false;
	}
}
