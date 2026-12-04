<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require __DIR__.'/booking.php';
require __DIR__.'/../../class/invoicepdf.class.php';
$pdfBaseline = $passed;

class PdfInvoiceDouble
{
	public $id = 42; public $entity = 1; public $socid = 4; public $ref = 'INV-SYNTHETIC';
	public $status = 1; public $last_main_doc = '';
}
class PdfServiceDouble extends MsmInvoicePdfService
{
	public $root; public $object; public $mode = '';
	protected function currentUser($user) { return $user; }
	protected function entityRoot($entity) { return $this->root; }
	protected function load(array $identity, $user)
	{
		if ((int) $this->object->entity !== (int) $identity['entity'] || (int) $this->object->socid !== (int) $identity['customer_id']
			|| $this->object->ref !== $identity['ref'] || $this->object->status !== 1) { throw new RuntimeException('NotEnoughPermissions'); }
		return $this->object;
	}
	protected function generateCore($invoice, $model, $outputlangs)
	{
		if ($this->mode === 'negative') { return -1; }
		if ($this->mode === 'exception') { throw new RuntimeException('synthetic'); }
		$dir = $this->root.'/'.$invoice->ref;
		if (!is_dir($dir)) { mkdir($dir, 0700); }
		$path = $dir.'/'.$invoice->ref.'.pdf';
		if ($this->mode === 'symlink') { symlink('/etc/passwd', $path); }
		elseif ($this->mode !== 'missing') { file_put_contents($path, $this->mode === 'invalid' ? 'not-pdf' : "%PDF-1.4\nsynthetic\n"); }
		$invoice->last_main_doc = $this->mode === 'metadata' ? 'facture/OTHER/OTHER.pdf' : 'facture/'.$invoice->ref.'/'.$invoice->ref.'.pdf';
		return 1;
	}
}
function pdfFixture()
{
	$root = sys_get_temp_dir().'/msm-pdf-'.bin2hex(random_bytes(8));
	mkdir($root, 0700);
	$service = new PdfServiceDouble(new stdClass()); $service->root = $root; $service->object = new PdfInvoiceDouble();
	$identity = array('id' => 42, 'entity' => 1, 'customer_id' => 4, 'ref' => 'INV-SYNTHETIC', 'subscription_id' => 9, 'pdf_model' => 'crabe');
	return array($root, $service, $identity);
}
function pdfCleanup($root)
{
	$dir = $root.'/INV-SYNTHETIC'; $file = $dir.'/INV-SYNTHETIC.pdf';
	if (is_link($file) || is_file($file)) { unlink($file); }
	if (is_dir($dir)) { rmdir($dir); }
	if (is_dir($root)) { rmdir($root); }
}
function pdfSymlinkDirectoryCase($outside, $attachment)
{
	list($root, $pdf, $identity) = pdfFixture();
	$target = $outside ? sys_get_temp_dir().'/msm-pdf-target-'.bin2hex(random_bytes(8)) : $root.'/target';
	mkdir($target, 0700);
	$targetFile = $target.'/INV-SYNTHETIC.pdf';
	file_put_contents($targetFile, "%PDF-1.4\nsymlink-target\n");
	symlink($target, $root.'/INV-SYNTHETIC');
	if ($attachment) {
		$pdf->object->last_main_doc = 'facture/INV-SYNTHETIC/INV-SYNTHETIC.pdf';
		$stat = stat($targetFile);
		$descriptor = array('status' => 'verified', 'message' => 'MSMPdfVerified', 'name' => 'INV-SYNTHETIC.pdf',
			'size' => $stat['size'], 'mtime' => $stat['mtime'], 'sha256' => hash_file('sha256', $targetFile));
		fails(static function () use ($pdf, $identity, $descriptor) { $pdf->attachment($identity, $descriptor, new PreviewUser()); }, 'MSMPdfUnsafePath');
	} else {
		verify($pdf->generate($identity, new PreviewUser())['message'] === 'MSMPdfUnsafePath', 'symlink invoice directory blocks generation '.($outside ? 'outside' : 'inside').' root');
	}
	unlink($root.'/INV-SYNTHETIC'); unlink($targetFile); rmdir($target); rmdir($root);
}
$user = new PreviewUser();
list($root, $pdf, $identity) = pdfFixture();
$verified = $pdf->generate($identity, $user);
verify($verified['status'] === 'verified' && $verified['name'] === 'INV-SYNTHETIC.pdf' && $verified['size'] > 5, 'verified generated PDF descriptor');
$attachment = $pdf->attachment($identity, $verified, $user);
verify($attachment['sha256'] === $verified['sha256'] && strpos($attachment['_path'], $root.'/') === 0, 'attachment re-resolved below entity root');
file_put_contents($attachment['_path'], "%PDF-1.4\nchanged\n");
fails(static function () use ($pdf, $identity, $verified, $user) { $pdf->attachment($identity, $verified, $user); }, 'MSMPdfChanged');
pdfCleanup($root);

foreach (array('negative' => 'unknown', 'exception' => 'unknown', 'missing' => 'unknown', 'invalid' => 'unknown', 'symlink' => 'unknown', 'metadata' => 'unknown') as $mode => $status) {
	list($root, $pdf, $identity) = pdfFixture(); $pdf->mode = $mode;
	$result = $pdf->generate($identity, $user);
	verify($result['status'] === $status, 'PDF outcome '.$mode);
	pdfCleanup($root);
}
list($root, $pdf, $identity) = pdfFixture();
mkdir($root.'/INV-SYNTHETIC', 0700); file_put_contents($root.'/INV-SYNTHETIC/INV-SYNTHETIC.pdf', "%PDF-1.4\nstale\n");
verify($pdf->generate($identity, $user)['message'] === 'MSMPdfStale', 'preexisting artifact rejected'); pdfCleanup($root);
list($root, $pdf, $identity) = pdfFixture(); $pdf->object->entity = 2;
verify($pdf->generate($identity, $user)['message'] === 'NotEnoughPermissions', 'wrong invoice entity rejected'); pdfCleanup($root);
list($root, $pdf, $identity) = pdfFixture(); $identity['pdf_model'] = '../unsafe';
verify($pdf->generate($identity, $user)['status'] === 'failed'
	&& $pdf->generate($identity, $user)['message'] === 'MSMPdfGenerationFailed',
	'unsafe model denied before starting generator with deterministic failure'); pdfCleanup($root);
foreach (array(false, true) as $outside) {
	pdfSymlinkDirectoryCase($outside, false);
	pdfSymlinkDirectoryCase($outside, true);
}
echo ($passed - $pdfBaseline)." invoice PDF assertions passed (isolated temporary files; no Dolibarr documents).\n";

// F107-06: actual Core Facture reads and authorization, synthetic SQL results and PDF bytes.
require_once DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';
$accessBaseline = $passed;

require_once DOL_DOCUMENT_ROOT.'/core/db/mysqli.class.php';
class InvoiceAccessDatabase extends DoliDBMysqli
{
	public $invoice = array('rowid'=>42, 'entity'=>1, 'fk_soc'=>4, 'ref'=>'INV-SYNTHETIC', 'status'=>1, 'last_main_doc'=>'');
	public $assigned = true;
	public $queries = array();
	public function __construct() { $this->prefix_db = MAIN_DB_PREFIX; }
	public function fetch_object($result) { return array_shift($result->rows); }
	public function free($result = null) {}
	public $accessUnavailable = false;
	public $linked = true;

	public function escape($value) { return str_replace("'", "''", $value); }
	public function num_rows($result) { return count($result->rows); }

	public function query($sql, $usesavepoint = 0, $type = 'auto', $result_mode = 0)
	{
		$this->queries[] = $sql;
		if (strpos($sql, ' FROM test_facture as f ') !== false && preg_match('/ WHERE f\.rowid = (\d+)$/D', $sql, $id)) {
			$row = new class {
				public function __get($key) { return null; }
				public function __isset($key) { return false; }
			};
			foreach ($this->invoice as $key => $value) { $row->$key = $value; }
			return (object) array('rows'=> (int) $id[1] === $row->rowid ? array($row) : array());
		}
		if ($sql === "SELECT COUNT(*) AS n FROM test_element_element WHERE sourcetype = 'subscription' AND targettype = 'facture' AND fk_source = 9 AND fk_target = 42") {
			return (object) array('rows'=>array((object) array('n'=>(int) $this->linked)));
		}
		if (strpos($sql, 'SELECT COUNT(sc.fk_soc) as nb FROM test_facture as dbt') === 0) {
			if ($this->accessUnavailable || strpos($sql, 'sc.fk_soc = dbt.fk_soc AND (sc.fk_user = 1)') === false) { return false; }
			verify(strpos($sql, 'dbt.rowid IN (42)') !== false && strpos($sql, 'dbt.entity IN (1)') !== false, 'Core scoped invoice and entity');
			return (object) array('rows'=>array((object) array('nb'=>(int) $this->assigned)));
		}
		if (strpos($sql, ' FROM test_extrafields ') !== false || strpos($sql, ' FROM test_facturedet ') !== false) {
			return (object) array('rows'=>array());
		}
		throw new LogicException('Unexpected fixture query: '.$sql);
	}
}

class InvoiceAccessPdf extends MsmInvoicePdfService
{
	public $root;
	public $generations = 0;
	protected function currentUser($user) { return $user; }
	protected function entityRoot($entity) { return $this->root; }
	protected function generateCore($invoice, $model, $outputlangs)
	{
		$this->generations++;
		mkdir($this->root.'/'.$invoice->ref, 0700);
		file_put_contents($this->root.'/'.$invoice->ref.'/'.$invoice->ref.'.pdf', "%PDF-1.4\naccess fixture\n");
		$this->db->invoice['last_main_doc'] = 'facture/'.$invoice->ref.'/'.$invoice->ref.'.pdf';
		return 1;
	}
}

$beforeCorrection = ($argv[1] ?? '') === '--f10706-before';
$conf->modules = array('member'=>1, 'invoice'=>1, 'societe'=>1);
$conf->global = new stdClass();
$conf->cache = array();
$extrafields = null;
$hookmanager = null;
foreach (array('assigned', 'global', 'unassigned', 'no_read', 'external', 'wrong_customer', 'wrong_entity',
	'wrong_reference', 'missing_invoice', 'unlinked', 'draft', 'unavailable') as $case) {
	$db = new InvoiceAccessDatabase();
	$actor = new PreviewUser();
	$pdf = new InvoiceAccessPdf($db);
	$pdf->root = sys_get_temp_dir().'/msm-pdf-'.bin2hex(random_bytes(8));
	mkdir($pdf->root, 0700);
	$identity = array('id'=>42, 'entity'=>1, 'customer_id'=>4, 'ref'=>'INV-SYNTHETIC', 'subscription_id'=>9, 'pdf_model'=>'crabe');
	if ($case !== 'global') { $actor->denied[] = 'societe.client.voir'; }
	if ($case === 'unassigned') { $db->assigned = false; }
	if ($case === 'no_read') { $actor->denied[] = 'facture.lire'; }
	if ($case === 'external') { $actor->socid = 4; }
	if ($case === 'wrong_customer') { $db->invoice['fk_soc'] = 5; }
	if ($case === 'wrong_entity') { $db->invoice['entity'] = $identity['entity'] = 2; }
	if ($case === 'wrong_reference') { $db->invoice['ref'] = 'OTHER'; }
	if ($case === 'missing_invoice') { $identity['id'] = 43; }
	if ($case === 'unlinked') { $db->linked = false; }
	if ($case === 'draft') { $db->invoice['status'] = 0; }
	if ($case === 'unavailable') { $db->accessUnavailable = true; }
	// Old Core reports the intentionally malformed access query during the before comparison.
	ob_start();
	try {
		$access = msmResultAccess($db, $actor, array('results'=>array(1=>array('invoice'=>$identity))));
		$result = $pdf->generate($identity, $actor);
		$allow = $case === 'global' || ($case === 'assigned' && !$beforeCorrection);
		$linkAllowed = $allow || (!$beforeCorrection && in_array($case, array('wrong_reference', 'unlinked', 'draft'), true));
		verify($access[1]['invoice'] === $linkAllowed, 'invoice result link '.$case);
		verify($result['status'] === ($allow ? 'verified' : 'failed') && $pdf->generations === (int) $allow, 'PDF admission '.$case);
		if ($allow) {
			verify($pdf->attachment($identity, $result, $actor)['sha256'] === $result['sha256'], 'attachment re-verification '.$case);
			$actor->denied[] = 'facture.lire';
			fails(static function () use ($pdf, $identity, $result, $actor) { $pdf->attachment($identity, $result, $actor); }, 'NotEnoughPermissions');
		}
	} finally {
		ob_end_clean();
		pdfCleanup($pdf->root);
	}
}

foreach (array('NotEnoughPermissions', 'synthetic SQL error <private>') as $reason) {
	$counts = array_fill_keys(array('success','not_processed','skipped','failed','unknown','transport','hook','mailwarning','invoice','pdf','pdfwarning','customer'), 0);
	$amounts = array();
	$invoice = array('id'=>42,'ref'=>'INV-SYNTHETIC','pdf'=>array('status'=>'failed','message'=>$reason));
	$result = array('status'=>'success','id'=>9,'amount'=>120,'invoice'=>$invoice,'mail'=>'attachment_missing','attachment_status'=>'missing');
	$html = msmRenderBookingResult(1, $result, array('invoice'=>true,'sendmail'=>true), 'PostgreSQLGuarded', array(), $counts, $amounts);
	$expected = !$beforeCorrection && $reason === 'NotEnoughPermissions' ? $reason : 'MSMPdfGenerationFailed';
	verify(strpos($html, msmText($expected)) !== false && strpos($html, 'synthetic SQL error') === false, 'finite permission diagnostic');
	verify($counts['success'] === 1 && $counts['failed'] === 0 && $counts['invoice'] === 1 && $counts['pdfwarning'] === 1
		&& $counts['transport'] === 0 && $counts['mailwarning'] === 1 && $amounts === array(120), 'confirmed booking and effect counters');
}
echo ($passed - $accessBaseline)." F107-06 access and diagnostic assertions passed (actual Core authorization; synthetic SQL and PDF).\n";
