<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
// Called by postgresql.php after it verifies the disposable database and non-owner role.
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/modules/syslog/mod_syslog_file.php';
require_once __DIR__.'/../../class/booking.class.php';
require_once __DIR__.'/../../class/invoice.class.php';
require_once __DIR__.'/../../lib/booking.lib.php';
require_once __DIR__.'/../../lib/preview.lib.php';
require_once __DIR__.'/../fixtures/finance-origin.php';
require_once __DIR__.'/../fixtures/invoice-preflight.php';

final class PgFixtureActor
{
	public $id = 1;
	public $entity = 1;
	public $admin = true;
	public $socid = 0;
	public function hasRight($module, $right, $sub = '') { return true; }
}
final class PgFixtureMember
{
	public $id;
	public $entity = 1;
	public $email = 'postgresql-fixture@example.invalid';
	public $typeid = 2;
	public $socid;
	public $fk_soc;
	public $thirdparty;
	public $morphy = 'phy';
	public $company = '';
	public $datefin;
	public $default_lang = 'en_US';
	public $address = '';
	public $zip = '';
	public $town = '';
	public $country_id = 0;
	public $phone = '';
	public $subscriptionCalls = 0;
	public $msmCoreEnd;
	public $msmEndUpdate;
	private $native;
	private $db;
	public function __construct($db, $native, $id)
	{
		$this->native = $native; $this->db = $db; $this->id = $id;
		$this->socid = (int) $native->row('SELECT fk_soc FROM llx_adherent WHERE rowid=$1', array($id))['fk_soc'];
	}
	public function getFullName($langs) { return 'Disposable fixture'; }
	public function subscription($start, $amount, $pay, $mode, $description, $email, $payment, $bank, $end, $type)
	{
		$this->subscriptionCalls++;
		$id = 100 + $this->id;
		$lock = $this->native->row("SELECT EXISTS(SELECT 1 FROM pg_catalog.pg_locks WHERE pid=pg_backend_pid()
			AND mode='ShareRowExclusiveLock' AND relation=to_regclass('llx_subscription')) AS present");
		pgCheck($lock['present'] === 't', 'Fence still held at subscription API');
		pgCheck($this->db->begin() === 1 && $this->db->transaction_opened === 2, 'Synthetic nested Core transaction');
		pgCheck((bool) $this->native->query('INSERT INTO llx_subscription
			(rowid,fk_adherent,fk_type,subscription,dateadh,datef,note) VALUES ($1,$2,$3,$4,$5,$6,$7)',
			array($id,$this->id,$type,$amount,$this->db->idate($start),$this->db->idate($end),$description)), 'Scratch contribution');
		$this->msmCoreEnd = $this->native->row('SELECT MAX(datef) AS last FROM llx_subscription WHERE fk_adherent=$1',
			array($this->id))['last'];
		$this->datefin = $this->db->jdate($this->msmCoreEnd); $this->msmEndUpdate = 1;
		pgCheck((bool) $this->native->query('UPDATE llx_adherent SET datefin=$1 WHERE rowid=$2',
			array($this->msmCoreEnd,$this->id)), 'Scratch R16 readback fixture');
		pgCheck($this->db->commit() === 1 && $this->db->transaction_opened === 1, 'Synthetic nested Core completion');
		return $id;
	}
}
final class PgFixtureInvoiceService extends MsmInvoiceService
{
	public $createCalls = 0;
	private $memberId;
	private $failure;
	private $otherCheckpoint;
	public function __construct($db,$observer,$guard,$checkpoint,$booking,$id,$failure,$otherCheckpoint)
	{
		parent::__construct($db,$observer,$guard,$checkpoint,$booking);
		$this->memberId = $id; $this->failure = $failure; $this->otherCheckpoint = $otherCheckpoint;
	}
	public function create($member,$subscription,array $row,$actor,array &$diagnostic)
	{
		$this->createCalls++;
		if ($this->memberId === 1) {
			// Each guard can independently observe the real scratch XID and an identical
			// confirmed row. Only the original Booking operation can authorize finance.
			$otherContext = clone $this->databaseState->context();
			$otherGuard = clone $this->activeGuard;
			$guardContext = new ReflectionProperty(MsmPostgreSQLGuardedTransaction::class,'context');
			$guardContext->setAccessible(true);
			$guardContext->setValue($otherGuard,$otherContext);
			foreach (array(
				array($this->databaseState,clone $this->activeGuard,$this->coreCheckpoint,$member,$row,$actor),
				array(new MsmDatabaseState($this->db,$otherContext),$otherGuard,$this->coreCheckpoint,$member,$row,$actor),
				array($this->databaseState,$this->activeGuard,$this->otherCheckpoint,$member,$row,$actor),
				array($this->databaseState,$this->activeGuard,$this->coreCheckpoint,clone $member,$row,$actor),
				array($this->databaseState,$this->activeGuard,$this->coreCheckpoint,$member,array_replace($row,array('amount'=>9)),$actor),
				array($this->databaseState,$this->activeGuard,$this->coreCheckpoint,$member,$row,clone $actor),
			) as list($observer,$guard,$checkpoint,$candidate,$proposed,$caller)) {
				pgCheck($guard->active()['owned'], 'F107-03 fixture has independent active guard evidence');
				$probe = new class($this->db,$observer,$guard,$checkpoint,$this->booking ?? null) extends MsmInvoiceService {
					protected function customer()
					{
						print "F107-03 foreign originating finance evidence reached Core customer boundary.\n";
						throw new LogicException('Synthetic fail-on-call customer boundary');
					}
				};
				pgReject(function () use ($probe,$candidate,$subscription,$proposed,$caller,&$diagnostic) {
					$probe->create($candidate,$subscription,$proposed,$caller,$diagnostic);
				},'F107-03 substituted originating evidence');
			}
		}
		$result = parent::create($member,$subscription,$row,$actor,$diagnostic);
		if ($this->memberId === 1) {
			pgReject(function () use ($member,$subscription,$row,$actor,&$diagnostic) {
				parent::create($member,$subscription,$row,$actor,$diagnostic);
			},'F107-03 finance capability is one-shot');
		}
		return $result;
	}

	protected function customer()
	{
		return new class($this->databaseState->context()->postgresql()) {
			public $entity = 1;
			private $native;
			public function __construct($native) { $this->native = $native; }
			public function create_from_member($member,$name,$alias)
			{
				$id = 30+$member->id;
				pgCheck((bool) $this->native->query('INSERT INTO llx_societe VALUES ($1,1,1)',array($id)), 'Scratch customer');
				pgCheck((bool) $this->native->query('UPDATE llx_adherent SET fk_soc=$1 WHERE rowid=$2',array($id,$member->id)), 'Scratch customer link');
				return $id;
			}
			public function fetch($id)
			{
				return $this->native->row('SELECT count(*) AS n FROM llx_societe WHERE rowid=$1',array($id))['n'] === '1' ? 1 : 0;
			}
		};
	}
	protected function invoice()
	{
		return new class($this->db,$this->databaseState->context()->postgresql(),$this->memberId,$this->failure) extends stdClass {
			public $ref = 'FIXTURE-INVOICE';
			private $db;
			private $native;
			private $id;
			private $failure;
			public function __construct($db,$native,$member,$failure)
			{
				$this->db=$db; $this->native=$native; $this->id=200+$member; $this->failure=$failure;
			}
			public function create($actor)
			{
				pgCheck((bool) $this->native->query('INSERT INTO llx_facture VALUES ($1,$2,$3,$4,0,0,0,$5,$6,$7,$8,$9,$10)',
					array($this->id,$this->entity,$this->socid,$this->type,$this->ref,$this->db->idate($this->date),
						$this->cond_reglement_id,$this->mode_reglement_id,$this->fk_account,$this->multicurrency_code)), 'Scratch invoice');
				pgCheck((bool) $this->native->query("INSERT INTO llx_element_element VALUES ('subscription','facture',$1,$2)",
					array($this->linked_objects['subscription'],$this->id)), 'Scratch invoice association');
				return $this->id;
			}
			public function addline(...$args)
			{
				pgCheck($args[1] === 0 && $args[13] === 'TTC', 'Confirmed gross invoice API argument shape');
				pgCheck((bool) $this->native->query('INSERT INTO llx_facturedet VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9)',
					array($this->id,$args[2],$args[14],$args[0],$args[6],$args[15],$args[3],$this->db->idate($args[8]),$this->db->idate($args[9]))), 'Scratch invoice line');
				pgCheck((bool) $this->native->query('UPDATE llx_facture SET total_ttc=$1 WHERE rowid=$2',
					array($args[14]+($this->failure ? 1 : 0),$this->id)), 'Scratch amount verifiable');
				return 1;
			}
			public function validate($actor)
			{
				return $this->native->query('UPDATE llx_facture SET fk_statut=1 WHERE rowid=$1',array($this->id)) ? 1 : 0;
			}
			public function fetch($id) { return $id === $this->id ? 1 : 0; }
		};
	}
}
final class PgFixtureBooking extends MsmBookingService
{
	public $otherCheckpoint;
	public $invoiceReader;
	public $members = array();
	public $invoiceServices = array();
	private $fixtureContext;
	private $row;
	private $memberId;
	private $failure;
	public function __construct($db,$observer,$memberId,$row,$failure)
	{
		parent::__construct($db,$observer);
		$this->fixtureContext=$observer->context(); $this->row=$row; $this->memberId=$memberId; $this->failure=$failure;
	}
	protected function currentUser($user,$checkpointRequired=false) { return $user; }
	protected function member($id)
	{
		$member = new PgFixtureMember($this->fixtureContext->driver(),$this->fixtureContext->postgresql(),$id);
		$this->members[$id] = $member;
		return $member;
	}
	protected function preview($member)
	{
		if ($this->invoiceReader !== null) {
			return new Gr02Preview($this->fixtureContext->driver(),$member,$this->invoiceReader);
		}
		return new class($this->row) {
			private $row;
			public function __construct($row) { $this->row=$row; }
			public function previewSubscriptionWithOptions(...$args) { return $this->row; }
		};
	}
	protected function invoicing()
	{
		$service = parent::invoicing();
		// Preserve the production factory's exact context, guard and checkpoint in the API-only double.
		$state = (function () { return array($this->db,$this->databaseState,$this->activeGuard,$this->coreCheckpoint,$this->booking ?? null); })->call($service);
		$fixture = new PgFixtureInvoiceService(...array_merge($state,array($this->memberId,$this->failure,$this->otherCheckpoint)));
		$this->invoiceServices[] = $fixture;
		return $fixture;
	}
}

/** Run the real invoice plan and Booking on the native guarded transaction, with dictionary reads simulated. */
function pgInvoicePreflightFixture(MsmDatabaseContext $context, $peer, $config, $observer, $actor, $key)
{
	global $conf, $langs;
	$conf->currency = 'EUR';
	$conf->global->ADHERENT_VAT_FOR_SUBSCRIPTIONS = '0';
	require_once DOL_DOCUMENT_ROOT.'/core/class/translate.class.php';
	$conf->format_date_short = '%Y-%m-%d';
	$langs = new Translate(DOL_DOCUMENT_ROOT, $conf);
	$langs->setDefaultLang('en_US');
	$db = $context->driver();
	$options = array('invoice'=>true,'autocreate'=>false,'sendmail'=>true,'description'=>'Synthetic fee');
	$snapshotQuery = 'SELECT (SELECT count(*) FROM llx_subscription) AS subscriptions, '
		.'(SELECT count(*) FROM llx_facture) AS invoices, (SELECT count(*) FROM llx_facturedet) AS lines';
	$before = $peer->fetch_object($peer->query($snapshotQuery));
	$effects = new class {
		public $calls = 0;
		public function generateWithEvidence(...$args) { $this->calls++; }
		public function sendWithEvidence(...$args) { $this->calls++; }
	};

	foreach (array('fetch','missing') as $case) {
		$reader = new Gr02InvoiceReader();
		$rows = array();
		foreach (array(1,2) as $id) {
			$member = new PgFixtureMember($db,$context->postgresql(),$id);
			$rows[$id] = (new Gr02Preview($db,$member,$reader))->previewSubscriptionWithOptions(
				$actor,msmReadDate('2092-01-01'),true,true,null,false,$options['description']);
			pgCheck(!$rows[$id]['errors'] && $rows[$id]['invoice']['term'] === 7 && $rows[$id]['amount'] === 24.5,
				'GR02 PostgreSQL positive initial invoice plan');
		}
		$binding = $config->binding($config->current(),$actor,1);
		$initial = array('owner'=>1,'entity'=>1,'phase'=>'confirm','revision'=>1,'ids'=>array(1,2),'rows'=>$rows,
			'profile'=>$binding,'options'=>$options);
		session_id('msmpggr02'.bin2hex(random_bytes(6)));
		session_start();
		$_SESSION['msm_previews'] = array($key=>$initial);
		$checkpoint = new MsmFileBookingCheckpoint($key);
		$processing = msmConsumeConfirmation($initial,array('action'=>'book','revision'=>'1'));
		$_SESSION['msm_previews'][$key] = $processing;
		session_write_close();

		$reader->termFailure = $case;
		$reader->termReads = array();
		$booking = new PgFixtureBooking($db,$observer,1,null,false);
		$booking->invoiceReader = $reader;
		$done = msmProcessBooking($processing,$booking,$effects,$actor,$checkpoint,$effects,$context);
		$result = $done['results'][1];
		$technical = $case === 'fetch';
		pgCheck($result['status'] === ($technical ? 'failed' : 'skipped')
			&& $result['message'] === ($technical ? 'MSMInvoicePreflightDatabaseError' : 'MSMChangedConfirmation')
			&& $result['completion'] === 'nonterminal_acknowledged' && $result['rollback'] === 'confirmed'
			&& $result['stop'] === $technical, 'GR02 PostgreSQL native acknowledged rollback and profile-specific disposition');
		pgCheck($done['results'][2]['status'] === ($technical ? 'not_processed' : 'skipped')
			&& $reader->termReads === ($technical ? array('default','fetch') : array('default','fetch','default','fetch')),
			'GR02 PostgreSQL technical STOP versus qualified business continuation');
		pgCheck(array_sum(array_column($booking->members,'subscriptionCalls')) === 0 && array_sum(array_column($booking->invoiceServices,'createCalls')) === 0,
			'GR02 PostgreSQL locked invoice preflight precedes business APIs');
		pgCheck($effects->calls === 0 && $peer->fetch_object($peer->query($snapshotQuery)) == $before,
			'GR02 PostgreSQL no surviving finance delta and no post-commit effect');
	}
	print "PASS: GR02 PostgreSQLGuarded native rollback with simulated dictionary failure and empty row.\n";
}

function pgBusinessFixtures(MsmDatabaseContext $context, $peer)
{
	global $conf;
	$db = $context->driver();
	$observer = new MsmDatabaseState($db,$context);
	$conf->modules += array('member'=>1,'invoice'=>1,'societe'=>1,'syslog'=>1,'agenda'=>1);
	$conf->global->MAIN_AGENDA_ACTIONAUTO_MEMBER_SUBSCRIPTION_CREATE = 1;
	$root = sys_get_temp_dir().'/msm-pg-business-'.bin2hex(random_bytes(6));
	mkdir($root,0700);
	$originalPath = session_save_path();
	session_save_path($root); session_cache_limiter(''); ini_set('session.use_cookies','0');
	$conf->global->SYSLOG_FILE = $root.'/core.log';
	$conf->loghandlers = array(new mod_syslog_file());
	$config = new MsmTransactionProfile($db,$observer,1);
	$actor = new PgFixtureActor();
	$key = str_repeat('b',32);
	try {
		$guard = beginFixture($context);
		$diagnostic = array();
		pgReject(function () use ($db,$observer,$guard,$actor,&$diagnostic) {
			(new MsmInvoiceService($db,$observer,$guard))->create((object) array('id'=>1),101,array(),$actor,$diagnostic);
		},'PG direct finance without original checkpoint');
		$otherContext = clone $context;
		pgReject(function () use ($db,$observer,$otherContext,$actor,&$diagnostic) {
			(new MsmInvoiceService($db,$observer,new MsmPostgreSQLGuardedTransaction($otherContext)))
				->create((object) array('id'=>1),101,array(),$actor,$diagnostic);
		},'PG direct finance with distinct context guard');
		rollbackFixture($context,$guard);
		foreach (array(1=>'existing',2=>'autocreate',3=>'wrong_total',4=>'changed_overlap',5=>'zero_contribution') as $id=>$case) {
			$invoiced = $id <= 3;
			$options = array('invoice'=>$invoiced,'autocreate'=>$id === 2 || $id === 3,'sendmail'=>$id === 1,'description'=>'Fee & term');
			$row = array('errors'=>array(),'overlaps'=>array(),'fingerprint'=>'exact-pg-fixture','start'=>msmReadDate('2091-01-01'),
				'end'=>msmReadDate('2091-12-31'),'description'=>$options['description'],'amount'=>$id === 5 ? 0.0 : 35.25,
				'default_amount'=>120.0,'amount_override'=>$id === 5 ? 0.0 : 35.25,'autocreate'=>$options['autocreate']);
			if ($invoiced) {
				$row['invoice'] = array('customer_id'=>$id === 1 ? 31 : 0,'create_customer'=>$id !== 1,'entity'=>1,
					'date'=>'2091-01-01','term'=>1,'payment_mode'=>0,'bank'=>0,'currency'=>'EUR',
					'pdf_model'=>'crabe','product'=>0,'vat'=>19.0,'quantity'=>1,'price_base'=>'TTC','type'=>1);
			}
			$binding = $config->binding($config->current(),$actor,1);
			$initial = array('owner'=>1,'entity'=>1,'phase'=>'confirm','revision'=>1,'ids'=>array($id),'rows'=>array($id=>$row),
				'profile'=>$binding,'options'=>$options);
			session_id('msmpgfinance'.bin2hex(random_bytes(6))); session_start();
			$_SESSION = array('msm_previews'=>array($key=>$initial));
			$checkpoint = new MsmFileBookingCheckpoint($key);
			$processing = msmConsumeConfirmation($initial,array('action'=>'book','revision'=>'1'));
			$_SESSION['msm_previews'][$key] = $processing;
			session_write_close();
			$fresh = $row;
			if ($id === 4) { $fresh['overlaps'] = array(array('id'=>9)); }
			$book = new PgFixtureBooking($db,$observer,$id,$fresh,$id === 3);
			if ($id === 1) { $book->otherCheckpoint = f107OtherFinanceCheckpoint($initial,$id,$actor,'CoreGuarded',$context); }
			$result = $book->book($id,$row+array('_profile'=>$binding),$options,$actor,false,$checkpoint);
			$good = in_array($id,array(1,2,5),true);
			pgCheck($result['status'] === ($good ? 'success' : ($id === 4 ? 'skipped' : 'failed'))
				&& ($result['completion'] ?? null) === 'nonterminal_acknowledged'
				&& (!$good || $result['amount'] === $row['amount'])
				&& ($good || $result['rollback'] === 'confirmed'), 'Shared Booking result: '.$case.' ('.($result['diagnostic']['stage'] ?? '').')');
			pgCheck(persisted($peer,100+$id) === (int) $good, 'Independent contribution disposition '.$case);
			$q = $peer->query('SELECT fk_soc,datefin FROM llx_adherent WHERE rowid='.(int) $id);
			$member = $peer->fetch_object($q);
			pgCheck($member->datefin === ($good ? $db->idate($row['end']) : null)
				&& ($id !== 2 || (int) $member->fk_soc === 32)
				&& ($id !== 3 || $member->fk_soc === null), 'Independent R16/customer reconciliation '.$case);
			$q = $peer->query('SELECT total_ttc,fk_statut FROM llx_facture WHERE rowid='.(200+$id));
			$saved = $peer->fetch_object($q);
			pgCheck($good && $invoiced ? $saved && (float) $saved->total_ttc === $row['amount'] && $saved->fk_statut === '1' : !$saved,
				'Independent invoice reconciliation '.$case);
			if ($id === 1) {
				$member = $result['_member'];
				unset($result['_member']);
				$result['mail'] = 'unknown';
				$result['invoice']['pdf'] = array('status'=>'unknown');
				$processing['results'][$id] = $result;
				$checkpoint($processing);
				$checkpoint->requirePostCommitEffect($id,'pdf');
				$current = $config->current();
				$otherContext = clone $context;
				pgReject(function () use ($checkpoint,$id,$result,$actor,$current,$otherContext) {
					$checkpoint->requirePostgreSQLPdfEvidence($id,$result['invoice'],$actor,$current,$otherContext);
				},'PG PDF denies a distinct context with identical valid data');
				$checkpoint->requirePostgreSQLPdfEvidence($id,$result['invoice'],$actor,$current,$context);
				$result['invoice']['pdf'] = array('status'=>'verified');
				$processing['results'][$id] = $result;
				$checkpoint($processing);
				$checkpoint->requirePostCommitEffect($id,'mail');
				$verifiedRow = $row + array('_profile'=>$binding);
				pgReject(function () use ($checkpoint,$id,$actor,$result,$current,$member,$verifiedRow,$otherContext) {
					$checkpoint->requireMailEvidence($id,$actor,$result['invoice'],$current,$member,$verifiedRow,$otherContext);
				},'PG mail denies a distinct context with identical verified attachment');
				$checkpoint->requireMailEvidence($id,$actor,$result['invoice'],$current,$member,$verifiedRow,$context);
			}
		}
		pgInvoicePreflightFixture($context,$peer,$config,$observer,$actor,$key);
	} finally {
		if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
		session_save_path($originalPath);
		foreach (glob($root.'/*') as $path) { unlink($path); }
		rmdir($root);
	}
	print "PASS: production Booking/Invoice and original file-session on native PostgreSQL with synthetic Core business APIs.\n";
}
