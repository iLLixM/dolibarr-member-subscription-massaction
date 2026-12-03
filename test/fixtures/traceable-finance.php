<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
// Included by CF05 with its business doubles and private PHP file-session.
require_once DOL_DOCUMENT_ROOT.'/core/db/mysqli.class.php';
require_once DOL_DOCUMENT_ROOT.'/debugbar/class/TraceableDB.php';

class F64FinanceMysqli extends mysqli
{
	public $model;
	public $eventsBeforeReplacement = 0;

	#[\ReturnTypeWillChange]
	public function query($sql, $resultMode = MYSQLI_STORE_RESULT)
	{
		// Business rows come from the existing CF05 model. Transaction control,
		// isolation, depth and observers use the real driver and wire peer.
		if (preg_match('/^SELECT .* (?:FROM test_|FOR UPDATE)/D', $sql) && $sql !== 'SELECT rowid FROM test_adherent ORDER BY rowid LIMIT 1') {
			$result = $this->model->query($sql);
			return new class($result->rows) {
				private $rows;
				public function __construct($rows) { $this->rows = $rows; }
				public function fetch_object() { return array_shift($this->rows); }
				public function free_result() {}
			};
		}
		$result = parent::query($sql, $resultMode);
		if ($this->eventsBeforeReplacement && strpos($sql, 'FROM performance_schema.events_transactions_current ') !== false
			&& --$this->eventsBeforeReplacement === 0) {
			$GLOBALS['db']->prefix_db = 'mismatch_';
		}
		if ($result === true && in_array($sql, array('BEGIN', 'COMMIT', 'ROLLBACK'), true)) {
			$this->model->{strtolower($sql)}();
		}
		return $result;
	}
}

class F64FinanceFlow extends Cf05FinanceBooking
{
	public $model;
	public $members = array();
	public $fault;
	public $entered = array();
	public $continuations = 0;

	public function book($id, array $expected, array $options, $user, $overlapConfirmed, $checkpoint = null)
	{
		$this->entered[] = $id;
		return parent::book($id, $expected, $options, $user, $overlapConfirmed, $checkpoint);
	}
	protected function profiles() { return new MsmTransactionProfile($this->profileDb, $this->databaseState, 1); }
	public function requireIsolatedMailContinuation()
	{
		$this->continuations++;
		parent::requireIsolatedMailContinuation();
	}
	protected function member($id) { return $this->members[$id]; }
	protected function preview($member)
	{
		if ($this->fault === 'before-write') { $GLOBALS['db']->prefix_db = 'mismatch_'; }
		return $this->reader;
	}
	protected function verifyStored($id, $subscription, $member, array $row)
	{
		parent::verifyStored($id, $subscription, $member, $row);
		if ($this->fault === 'before-commit') { $GLOBALS['db']->prefix_db = 'mismatch_'; }
		if ($this->fault === 'final-observation') {
			// The final sample of the active/SAVEPOINT/release verification.
			$this->profileDb->db->eventsBeforeReplacement = 3;
		}
	}
	protected function makeInvoice($guard, $checkpoint)
	{
		$model = $this->model;
		$fault = $this->fault;
		return new class($this->profileDb, $this->databaseState, $guard, $checkpoint, $model, $fault, $this) extends MsmInvoiceService {
			private $model;
			private $fault;
			public function __construct($db, $observer, $guard, $checkpoint, $model, $fault, $booking)
			{
				parent::__construct($db, $observer, $guard, $checkpoint, $booking);
				$this->model = $model; $this->fault = $fault;
			}
			protected function invoice()
			{
				$member = $this->model->saved->fk_adherent;
				$invoice = new InvoiceObjectDouble($this->model);
				$invoice->invoiceId = 41 + $member;
				$invoice->ref = 'INV-SYNTHETIC-'.$member;
				$invoice->linkedSubscription = 8 + $member;
				return $invoice;
			}
			protected function customer()
			{
				$afterWrite = $this->fault === 'after-customer';
				return new class($this->model, $afterWrite) extends InvoiceCustomerDouble {
					private $afterWrite;
					public function __construct($model, $afterWrite) { parent::__construct($model); $this->afterWrite = $afterWrite; }
					public function create_from_member($member, $name, $alias)
					{
						$result = parent::create_from_member($member, $name, $alias);
						if ($this->afterWrite) { $GLOBALS['db'] = new TraceableDB($GLOBALS['db']->db); }
						return $result;
					}
				};
			}
		};
	}
}
class F64FinancePdf extends MsmInvoicePdfService
{
	public $calls = 0;
	public $root;
	public $fault;
	public function generate(array $identity, $user)
	{
		$result = parent::generate($identity,$user);
		if ($this->fault === 'pdf-after-return') { $GLOBALS['db']->prefix_db = 'mismatch_'; }
		return $result;
	}

	protected function currentUser($user) { return $user; }
	protected function entityRoot($entity) { return $this->root; }
	protected function load(array $identity, $user)
	{
		$ref = $identity['ref'];
		if (in_array($this->fault, array('before-pdf', 'invoice-only', 'early-pdf-denial'), true)) {
			$GLOBALS['db']->prefix_db = 'mismatch_';
			if ($this->fault === 'early-pdf-denial') { throw new RuntimeException('NotEnoughPermissions'); }
		}
		return (object) array('ref' => $ref, 'last_main_doc' => $ref.'/'.$ref.'.pdf');
	}
	protected function generateCore($invoice, $model, $langs)
	{
		$this->calls++;
		$dir = $this->root.'/'.$invoice->ref;
		mkdir($dir, 0700);
		file_put_contents($dir.'/'.$invoice->ref.'.pdf', "%PDF-1.4\nsynthetic file\n%%EOF\n");
		if ($this->fault === 'after-pdf') { $GLOBALS['db']->prefix_db = 'mismatch_'; }
		return 1;
	}
}
class F64FinanceMail extends MsmSubscriptionMail
{
	public $pdfFixture;
	public $fault;
	public $hookCalls = 0;
	public $transportCalls = 0;
	public function sendWithEvidence($member,array $row,$user,$selected,array $invoice = null,$checkpoint = null,$id = null)
	{
		$result = parent::sendWithEvidence($member,$row,$user,$selected,$invoice,$checkpoint,$id);
		if (in_array($this->fault,array('mail-after-return','no-attachment-after-return'),true)) {
			$GLOBALS['db']->prefix_db = 'mismatch_';
		}
		return $result;
	}

	protected function permitted($user)
	{
		if (in_array($this->fault, array('early-mail-denial', 'no-attachment-denial'), true)) {
			$GLOBALS['db']->prefix_db = 'mismatch_';
			return false;
		}
		return true;
	}
	protected function invoicePermitted($user) { return true; }
	protected function pdf() { return $this->pdfFixture; }
	protected function hooks()
	{
		if ($this->fault === 'before-hook') { $GLOBALS['db']->prefix_db = 'mismatch_'; }
		return new class($this) {
			private $fixture;
			public function __construct($fixture) { $this->fixture = $fixture; }
			public function executeHooks($name, $parameters, &$object, &$action)
			{
				$this->fixture->hookCalls++;
				if (in_array($this->fixture->fault, array('in-hook', 'no-attachment-unknown'), true)) { $GLOBALS['db']->prefix_db = 'mismatch_'; }
				return 0;
			}
		};
	}
	protected function deliver($member, array $row, $user, &$isolatedSmtpFailure = null)
	{
		$this->transportCalls++;
		if ($this->fault === 'in-smtp') {
			$GLOBALS['db']->prefix_db = 'mismatch_';
			$isolatedSmtpFailure = true; // Contradictory transport evidence cannot authorize ADR-08A.
			return 'failed';
		}
		return 'transport';
	}
}

function f64FinanceCase($profile, $fault, array $order, $root)
{
	global $conf, $db;
	$base = $GLOBALS['passed'];
	$family = $profile === 'MariaDBSnapshot' ? 'mariadb' : 'mysql';
	$model = new Cf05MixedFinanceDb();
	$model->family = $family;
	$model->profileRaw = json_encode(array('version'=>1,'family'=>$family,'profile'=>$profile,'nonce'=>str_repeat('c',32)));
	$native = new F64FinanceMysqli('localhost', 'fixture', '', '', 0, getenv('MSM_WIRE_SOCKET'));
	$native->model = $model;
	$thread = $native->thread_id;
	$driver = (new ReflectionClass(DoliDBMysqli::class))->newInstanceWithoutConstructor();
	$driver->db = $native;
	$driver->connected = $driver->database_selected = true;
	$driver->database_name = 'fixture';
	$driver->transaction_opened = 0;
	$db = $wrapper = new TraceableDB($driver);
	if ($family === 'mariadb') { $driver->query('TEST MARIA'); }
	$context = new MsmDatabaseContext($db);
	$observer = new MsmDatabaseState($driver, $context);
	$flow = new F64FinanceFlow($driver, $observer);
	$flow->autoBindProfile = false;
	$flow->model = $model;
	$flow->fault = $fault;
	$invoiceSelected = strpos($fault, 'no-attachment-') !== 0;
	$options = array('invoice'=>$invoiceSelected,'autocreate'=>$invoiceSelected,'sendmail'=>$fault !== 'invoice-only','description'=>'Synthetic fee');
	$actor = new PreviewUser();
	$profileStore = new MsmTransactionProfile($driver, $observer, 1);
	$binding = $profileStore->binding($profileStore->current(), $actor, 5);
	$rows = array();
	foreach ($order as $id) {
		$member = new BookingMemberDouble($model);
		$member->id = $id;
		$member->entity = 1;
		$member->typeid = 1;
		$member->socid = $model->memberCustomers[$id];
		$member->morphy = 'phy';
		$member->firstname = 'Synthetic';
		$member->lastname = 'Member';
		$member->email = 'member@example.invalid';
		$member->subscriptionId = 8 + $id;
		$flow->members[$id] = $member;
		$rows[$id] = array('start'=>stamp('2026-10-10'),'end'=>stamp('2027-10-09'),
			'amount'=>24.5,'description'=>'Synthetic fee','fingerprint'=>'f64-'.$id,
			'errors'=>array(),'overlaps'=>array(),'autocreate'=>$invoiceSelected && $id===2,
			'invoice'=>$invoiceSelected ? array('customer_id'=>$member->socid,'create_customer'=>$id===2,'entity'=>1,
				'date'=>'2026-11-10','term'=>1,'payment_mode'=>0,'bank'=>0,'currency'=>'EUR',
				'pdf_model'=>'crabe','product'=>0,'vat'=>0,'quantity'=>1,'price_base'=>'TTC','type'=>1) : null, 'manualend'=>false);
	}
	$flow->reader = new class($rows, $model) extends BookingPreviewDouble {
		private $rows;
		private $model;
		public function __construct($rows, $model) { $this->rows = $rows; $this->model = $model; }
		public function previewSubscriptionWithOptions(...$args)
		{
			$id = $this->model->customerId === 0 ? 2 : 1;
			$row = $this->rows[$id];
			unset($row['manualend']);
			return $row;
		}
	};
	$key = bin2hex(random_bytes(16));
	$original = array('phase'=>'confirm','revision'=>5,'owner'=>$actor->id,'entity'=>1,'ids'=>$order,
		'profile'=>$binding,'options'=>$options,'rows'=>$rows);
	$post = array('action'=>'book','revision'=>'5');
	$core = $profile === 'CoreGuarded';
	if ($core) {
		session_id('f64'.bin2hex(random_bytes(8)));
		verify(session_start(), 'F64 original file session');
		$_SESSION = array('msm_previews'=>array($key=>$original));
		$save = new MsmFileBookingCheckpoint($key);
	}
	$state = msmConsumeConfirmation($original, $post);
	if ($core) {
		$_SESSION['msm_previews'][$key] = $state;
		verify(session_write_close(), 'F64 durable consumption');
	} else {
		$persisted = $state;
		$save = static function ($updated) use (&$persisted, $fault, $order) {
			$persisted = $updated;
			$first = $updated['results'][$order[0]];
			if ($fault === 'after-commit' && $first['status'] === 'success') { $GLOBALS['db']->prefix_db = 'mismatch_'; }
			if ($fault === 'next-member' && $first['mail'] === 'transport') { $GLOBALS['db']->prefix_db = 'mismatch_'; }
		};
	}
	$pdf = new F64FinancePdf($driver, $context);
	$pdf->root = $root.'/'.$profile.'-'.$fault;
	mkdir($pdf->root, 0700);
	$pdf->fault = $fault;
	$mailer = new F64FinanceMail($driver, $context);
	$mailer->pdfFixture = $pdf;
	$mailer->fault = $fault;
	try {
		if ($fault === 'before-admission') { $db->prefix_db = 'mismatch_'; }
		$done = msmProcessBooking($state, $flow, $mailer, $actor, $save, $pdf, $context);
		if ($core) {
			verify(session_start(), 'F64 reopen original file session');
			$persisted = $_SESSION['msm_previews'][$key];
			verify(session_write_close(), 'F64 close verified session');
		}
		verify($done === $persisted && $done['phase'] === 'done' && empty($done['checkpoint_failed']), 'F64 resulting checkpoint '.$fault);
		$replay = array_replace($post, array('revision'=>(string) $persisted['revision']));
		fails(static function () use ($persisted, $replay) { msmConsumeConfirmation($persisted, $replay); }, 'MSMInvalidForm');
		$wire = file(getenv('MSM_WIRE_LOG'), FILE_IGNORE_NEW_LINES);
		$sql = array_values(array_map(static function ($line) { return explode(' ', $line, 2)[1]; }, preg_grep('/^'.$thread.' /', $wire)));
		$contributions = count(array_keys($model->events, 'subscription', true));
		$commits = count(array_keys($sql, 'COMMIT', true));
		$begins = count(array_keys($sql, 'BEGIN', true));
		$first = $done['results'][$order[0]];
		$next = $done['results'][$order[1]];
		$summary = array($first['status'], $next['status'], $first['invoice']['pdf']['status'] ?? null,
			$first['mail'], $pdf->calls, $mailer->hookCalls, $mailer->transportCalls, $begins, $contributions, $commits);
		$expected = array(
			'control' => array('success','success','verified','transport',2,2,2,2,2,2),
			'before-admission' => array('not_processed','not_processed',null,'not_selected',0,0,0,0,0,0),
			'before-write' => array('unknown','not_processed',null,'not_selected',0,0,0,1,0,0),
			'after-customer' => array('unknown','not_processed',null,'not_selected',0,0,0,1,1,0),
			'before-commit' => array('unknown','not_processed',null,'not_selected',0,0,0,1,1,0),
			'final-observation' => array('unknown','not_processed',null,'not_selected',0,0,0,1,1,0),
			'after-commit' => array('success','not_processed','not_processed','not_processed',0,0,0,1,1,1),
			'before-pdf' => array('success','not_processed','not_processed','not_processed',0,0,0,1,1,1),
			'after-pdf' => array('success','not_processed','unknown','not_processed',1,0,0,1,1,1),
			'pdf-after-return' => array('success','not_processed','unknown','not_processed',1,0,0,1,1,1),
			'mail-after-return' => array('success','not_processed','verified','unknown',1,1,1,1,1,1),
			'no-attachment-after-return' => array('success','not_processed',null,'unknown',0,1,1,1,1,1),
			'before-hook' => array('success','not_processed','verified','not_processed',1,0,0,1,1,1),
			'in-hook' => array('success','not_processed','verified','unknown',1,1,0,1,1,1),
			'in-smtp' => array('success','not_processed','verified','unknown',1,1,1,1,1,1),
			'invoice-only' => array('success','not_processed','not_processed','not_selected',0,0,0,1,1,1),
			'early-pdf-denial' => array('success','not_processed','not_processed','not_processed',0,0,0,1,1,1),
			'early-mail-denial' => array('success','not_processed','verified','not_processed',1,0,0,1,1,1),
			'no-attachment-denial' => array('success','not_processed',null,'not_processed',0,0,0,1,1,1),
			'no-attachment-unknown' => array('success','not_processed',null,'unknown',0,1,0,1,1,1),
			'next-member' => array('success','not_processed','verified','transport',1,1,1,1,1,1),
		);
		verify($summary === $expected[$fault], 'F64 '.$profile.' '.$fault.' observed '.json_encode(array($summary,$first,$model->calls)));
		verify(!in_array('ROLLBACK', $sql, true) && $flow->continuations === 0
			&& $flow->entered === (in_array($fault, array('control','next-member'), true) ? $order : array($order[0])),
			'F64 no rollback, unauthorized continuation or follower effects '.$fault);
		verify(!empty($persisted['batch_stop']) === ($fault !== 'control'), 'F64 batch STOP follows observed outcome '.$fault);
		if ($first['status'] === 'unknown') {
			verify($first['rollback'] === 'unconfirmed' && !isset($first['completion']), 'F64 no unproven database completion '.$fault);
		}
		if ($first['status'] === 'success' && $fault !== 'control' && $fault !== 'next-member') {
			$attachment = !$options['invoice'] || !$options['sendmail'] ? 'not_required'
				: ($first['mail'] === 'unknown' ? 'unknown' : 'not_processed');
			verify(($first['attachment_status'] ?? null) === $attachment, 'F64 truthful attachment outcome '.$fault);
		}
		if ($fault === 'control') {
			verify($model->committed === array(
				array('member'=>1,'customer'=>4,'validated'=>true,'linked'=>true),
				array('member'=>2,'customer'=>5,'validated'=>true,'linked'=>true))
				&& ($next['invoice']['pdf']['status'] ?? null) === 'verified' && $next['mail'] === 'transport',
				'F64 positive existing/new customer and isolated file/transport doubles');
		}
		if ($fault === 'after-customer') {
			verify($model->calls === array('customer-create') && !$model->committed && $first['rollback'] === 'unconfirmed', 'F64 no invoice after customer effect with lost guard');
		}
		if ($commits) {
			$expectedMember = $order[0];
			$customer = $invoiceSelected ? ($expectedMember === 1 ? 4 : 5) : null;
			verify($model->committed[0] === array('member'=>$expectedMember,'customer'=>$customer,'validated'=>$invoiceSelected,'linked'=>$invoiceSelected)
				&& (!$core || $first['completion'] === 'nonterminal_acknowledged'), 'F64 durable business success and invoice relations '.$fault);
		}
		foreach ($sql as $index => $statement) {
			if ($statement === 'BEGIN' && $core) { verify($sql[$index - 1] === 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ', 'F64 wire D-01 adjacency'); }
		}
		if ($begins && !$core) {
			$observed = $family === 'mysql' ? in_array('SAVEPOINT', $sql, true) && in_array('RELEASE SAVEPOINT', $sql, true)
				: in_array('SELECT @@in_transaction AS active, DATABASE() AS msm_schema', $sql, true) && !in_array('SAVEPOINT', $sql, true);
			verify($observed, 'F64 profile-specific wire observations');
		}
		if ($fault !== 'control') {
			$db = $wrapper;
			$db->prefix_db = null;
			fails(array($context, 'requireCurrent'), 'MSMTransactionUnknown');
		}
	} finally {
		foreach (glob($pdf->root.'/*/*.pdf') ?: array() as $file) { unlink($file); rmdir(dirname($file)); }
		rmdir($pdf->root);
		$native->close();
	}
	return $GLOBALS['passed'] - $base;
}

$cases = array(
	array('CoreGuarded','control',array(1,2)),
	array('CoreGuarded','before-admission',array(1,2)),
	array('EnhancedMySQL','before-write',array(1,2)),
	array('CoreGuarded','after-customer',array(2,1)),
	array('EnhancedMySQL','after-customer',array(2,1)),
	array('MariaDBSnapshot','before-commit',array(1,2)),
	array('EnhancedMySQL','final-observation',array(1,2)),
	array('EnhancedMySQL','after-commit',array(1,2)),
	array('CoreGuarded','before-pdf',array(1,2)),
	array('MariaDBSnapshot','after-pdf',array(2,1)),
	array('CoreGuarded','pdf-after-return',array(1,2)),
	array('CoreGuarded','mail-after-return',array(1,2)),
	array('CoreGuarded','no-attachment-after-return',array(1,2)),
	array('CoreGuarded','before-hook',array(1,2)),
	array('MariaDBSnapshot','before-hook',array(2,1)),
	array('CoreGuarded','in-hook',array(1,2)),
	array('CoreGuarded','in-smtp',array(1,2)),
	array('EnhancedMySQL','next-member',array(1,2)),
	array('CoreGuarded','invoice-only',array(1,2)),
	array('CoreGuarded','early-pdf-denial',array(1,2)),
	array('CoreGuarded','early-mail-denial',array(1,2)),
	array('EnhancedMySQL','early-mail-denial',array(1,2)),
	array('MariaDBSnapshot','no-attachment-denial',array(1,2)),
	array('CoreGuarded','no-attachment-unknown',array(1,2)),
);
$f64Checks = 0;
foreach ($cases as $scenario) { $f64Checks += f64FinanceCase($scenario[0], $scenario[1], $scenario[2], $cf05Tmp); }
echo $f64Checks.' TraceableDB finance assertions across '.count($cases)." cases (CF05 business fixtures, actual guards and file-session where applicable).\n";
