<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
ob_start(); // Later descriptor cases open real temporary file sessions.
require __DIR__.'/../fixtures/booking.php';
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
	public $statOverride; public $digestOverride;
	public $generations = 0;
	public $profile;
	public function generateWithEvidence(array $identity, $user, MsmFileBookingCheckpoint $checkpoint, $memberId)
	{
		// Native context is covered by the PostgreSQL runner. Keep its exact file-session effect claim here.
		$checkpoint->requirePostgreSQLPdfEvidence($memberId, $identity, $user, $this->profile);
		return $this->generate($identity, $user);
	}
	protected function fileStat($path) { return $this->statOverride ?? parent::fileStat($path); }
	protected function fileDigest($path) { return $this->digestOverride ?? parent::fileDigest($path); }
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
		$this->generations++;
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
verify(is_int($verified['size']) && is_int($verified['mtime'])
	&& $verified['sha256'] === hash_file('sha256', $attachment['_path']), '#122 positive native evidence');
$pdf->statOverride = array('size' => $verified['size'], 'mtime' => -1);
$signedTime = $pdf->attachment($identity, array_replace($verified, array('mtime' => -1)), $user);
verify($signedTime['mtime'] === -1, '#122 native signed timestamp is retained');
$pdf->statOverride = null;
foreach (array('name', 'size', 'mtime', 'sha256') as $field) {
	$incomplete = $verified;
	unset($incomplete[$field]);
	fails(static function () use ($pdf, $identity, $incomplete, $user) {
		$pdf->attachment($identity, $incomplete, $user);
	}, $field === 'name' ? 'MSMPdfChanged' : 'MSMPdfInvalid');
}
foreach (array('size' => '20', 'mtime' => false, 'sha256' => strtoupper($verified['sha256'])) as $field => $value) {
	fails(static function () use ($pdf, $identity, $verified, $field, $value, $user) {
		$pdf->attachment($identity, array_replace($verified, array($field => $value)), $user);
	}, 'MSMPdfInvalid');
}
file_put_contents($attachment['_path'], "%PDF-1.4\nchanged\n");
fails(static function () use ($pdf, $identity, $verified, $user) { $pdf->attachment($identity, $verified, $user); }, 'MSMPdfChanged');
pdfCleanup($root);

foreach (array(
	'stat failure' => array(false, null),
	'missing stat fields' => array(array(), null),
	'malformed size' => array(array('size' => '20', 'mtime' => 17), null),
	'negative size' => array(array('size' => -1, 'mtime' => 17), null),
	'malformed time' => array(array('size' => 20, 'mtime' => false), null),
	'digest failure' => array(null, false),
	'malformed digest' => array(null, str_repeat('g', 64)),
) as $label => $observations) {
	list($root, $pdf, $identity) = pdfFixture();
	try {
		list($pdf->statOverride, $pdf->digestOverride) = $observations;
		$result = $pdf->generate($identity, $user);
		verify($result === array('status' => 'unknown', 'message' => 'MSMPdfUnknown') && $pdf->generations === 1,
			'#122 post-generator UNKNOWN on '.$label);
		list($pdf->statOverride, $pdf->digestOverride) = array(null, null);
		$file = $root.'/INV-SYNTHETIC/INV-SYNTHETIC.pdf';
		$observed = stat($file);
		$original = array('status' => 'verified', 'name' => basename($file), 'size' => $observed['size'],
			'mtime' => $observed['mtime'], 'sha256' => hash_file('sha256', $file));
		list($pdf->statOverride, $pdf->digestOverride) = $observations;
		fails(static function () use ($pdf, $identity, $original, $user) {
			$pdf->attachment($identity, $original, $user);
		}, 'MSMPdfInvalid');
		if ($label === 'stat failure' || $label === 'digest failure') {
			$legacy = $label === 'stat failure' ? array('size' => 0, 'mtime' => 0) : array('sha256' => false);
			fails(static function () use ($pdf, $identity, $original, $legacy, $user) {
				$pdf->attachment($identity, array_replace($original, $legacy), $user);
			}, 'MSMPdfInvalid');
		}
	} finally {
		pdfCleanup($root);
	}
}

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

require_once __DIR__.'/../../class/mail.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/modules/syslog/mod_syslog_file.php';

class PdfDescriptorMailProbe extends MsmSubscriptionMail
{
	public $hookCalls = 0;
	public $transportCalls = 0;
	public $failAfterHook = false;
	private $pdf;
	public function __construct(PdfServiceDouble $pdf) { parent::__construct(new stdClass()); $this->pdf = $pdf; }
	protected function permitted($user) { return true; }
	protected function invoicePermitted($user) { return true; }
	protected function pdf() { return $this->pdf; }
	protected function hooks() { return $this; }
	public function executeHooks($name, $parameters, &$object, &$action)
	{
		$this->hookCalls++;
		if ($this->failAfterHook) { $this->pdf->digestOverride = false; }
		return 0;
	}
	protected function deliver($member, array $row, $user, &$isolatedSmtpFailure = null)
	{
		$this->transportCalls++;
		verify(($row['_attachment']['status'] ?? null) === 'verified', '#122 transport receives verified attachment');
		return 'transport';
	}
}

$descriptorBaseline = $passed;
$actor = new PreviewUser();
$actor->id = 14;
$member = new Adherent(new stdClass());
$member->id = 1;
$member->entity = 1;
$member->typeid = 2;
$member->email = 'pdf-probe@example.invalid';
$row = array('start' => 1, 'end' => 2, 'amount' => 12, 'description' => 'Synthetic', 'errors' => array(), 'overlaps' => array());
foreach (array('initial', 'before_hook', 'after_hook', 'valid') as $case) {
	list($root, $pdf, $invoice) = pdfFixture();
	try {
		$pdf->digestOverride = $case === 'initial' ? false : null;
		$invoice['pdf'] = $pdf->generate($invoice, $actor);
		$pdf->digestOverride = $case === 'before_hook' ? false : null;
		$mail = new PdfDescriptorMailProbe($pdf);
		$mail->failAfterHook = $case === 'after_hook';
		$status = $mail->send($member, $row, $actor, true, $invoice);
		verify($status === ($case === 'valid' ? 'transport' : 'attachment_missing')
			&& $mail->hookCalls === (int) in_array($case, array('after_hook', 'valid'), true)
			&& $mail->transportCalls === (int) ($case === 'valid'), '#122 actual attachment gate '.$case);
	} finally {
		pdfCleanup($root);
	}
}

// Use the original consumed confirmation and the actual batch loop, with acknowledged business doubles.
$originalSessionPath = session_save_path();
$sessionRoot = sys_get_temp_dir().'/msm-pdf-session-'.bin2hex(random_bytes(8));
mkdir($sessionRoot, 0700);
ini_set('session.use_cookies', '0');
session_cache_limiter('');
session_save_path($sessionRoot);
$conf->modules['syslog'] = 1;
$conf->loghandlers = array(new mod_syslog_file());
$conf->global->SYSLOG_FILE = $sessionRoot.'/core.log';
$key = str_repeat('b', 32);
try {
	foreach (array('MariaDBSnapshot', 'EnhancedMySQL', 'CoreGuarded', 'PostgreSQLGuarded') as $profile) {
		list($root, $pdf, $invoice) = pdfFixture();
		$checkpointed = MsmTransactionProfile::requiresCheckpoint($profile);
		$binding = array('profile' => $profile, 'revision' => 'synthetic', 'entity' => 1, 'features' => array('invoice' => true));
		$confirmed = array('phase' => 'confirm', 'revision' => 4, 'ids' => array(1, 2), 'owner' => 14, 'entity' => 1,
			'profile' => $binding, 'options' => array('invoice' => true, 'sendmail' => true), 'rows' => array(1 => $row, 2 => $row));
		$post = array('action' => 'book', 'revision' => '4');
		$pdf->profile = $binding;
		$pdf->digestOverride = false;
		$mail = new PdfDescriptorMailProbe($pdf);
		$booking = new class($invoice, $member) {
			public $calls = array();
			private $invoice;
			private $member;
			public function __construct($invoice, $member) { $this->invoice = $invoice; $this->member = $member; }
			public function book($id, $row, $options, $user, $overlap, $checkpoint = null)
			{
				$this->calls[] = $id;
				if ($checkpoint !== null) { $checkpoint->requireProcessing($id, $row['_profile'], $user, $row, $options); }
				if ($id === 2) { return array('status' => 'skipped'); }
				return array('status' => 'success', 'completion' => 'nonterminal_acknowledged', 'id' => 9, 'amount' => 12,
					'_member' => $this->member, 'invoice' => $this->invoice + array('member_id' => $id, 'pdf' => 'pending'));
			}
		};
		try {
			session_id('msmpdf'.bin2hex(random_bytes(6)));
			session_start();
			$_SESSION['msm_previews'] = array($key => $confirmed);
			$save = $checkpointed ? new MsmFileBookingCheckpoint($key) : static function (array $updated) use ($key) {
				session_start();
				$_SESSION['msm_previews'][$key] = $updated;
				return session_write_close();
			};
			$processing = msmConsumeConfirmation($confirmed, $post);
			$_SESSION['msm_previews'][$key] = $processing;
			session_write_close();
			$done = msmProcessBooking($processing, $booking, $mail, $actor, $save, $pdf);
			$result = $done['results'][1];
			verify($result['status'] === 'success' && $result['id'] === 9 && $result['amount'] === 12
				&& $result['invoice']['id'] === $invoice['id'] && $result['invoice']['pdf']['status'] === 'unknown',
				'#122 acknowledged business and PDF UNKNOWN '.$profile);
			verify($booking->calls === ($checkpointed ? array(1) : array(1, 2)) && $pdf->generations === 1
				&& $mail->hookCalls === 0 && $mail->transportCalls === 0
				&& $result['mail'] === ($checkpointed ? 'not_processed' : 'attachment_missing')
				&& ($done['batch_stop'] ?? false) === $checkpointed
				&& $done['results'][2]['status'] === ($checkpointed ? 'not_processed' : 'skipped'),
				'#122 existing continuation, STOP and effect gates '.$profile);
			session_start();
			$stored = $_SESSION['msm_previews'][$key];
			session_write_close();
			verify($stored === $done, '#122 original result readback '.$profile);
			fails(static function () use ($stored, $post) { msmConsumeConfirmation($stored, $post); }, 'MSMInvalidForm');
		} finally {
			if (session_status() === PHP_SESSION_ACTIVE) { session_abort(); }
			pdfCleanup($root);
		}
	}
} finally {
	session_save_path($originalSessionPath);
	foreach (glob($sessionRoot.'/*') as $file) { unlink($file); }
	rmdir($sessionRoot);
}
echo ($passed - $descriptorBaseline)." #122 mail and profile assertions passed (actual verifier and batch; synthetic effects).\n";
ob_end_flush();
