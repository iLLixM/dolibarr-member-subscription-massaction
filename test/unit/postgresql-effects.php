<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
// Production batch and original file-session checkpoints. Business, PDF and mail are spies.
ob_start();
// Explicit preview and booking prerequisites on the PostgreSQL CI lanes.
require_once __DIR__.'/preview.php';
require_once __DIR__.'/booking.php';
require_once DOL_DOCUMENT_ROOT.'/core/modules/syslog/mod_syslog_file.php';
$originalPath = session_save_path();
$root = sys_get_temp_dir().'/msm-pg-effects-'.bin2hex(random_bytes(8));
mkdir($root, 0700);
ini_set('session.use_cookies', '0');
session_cache_limiter('');
session_save_path($root);
$conf->modules['syslog'] = 1;
$conf->loghandlers = array(new mod_syslog_file());
$conf->global->SYSLOG_FILE = $root.'/core.log';
$key = str_repeat('a',32);
$actor = (object) array('id'=>14);
$current = array('profile'=>'PostgreSQLGuarded','family'=>'postgresql','revision'=>'test-pg-profile',
	'features'=>array('booking'=>true,'invoice'=>true,'autocreate'=>true,'sendmail'=>true));
$row = array('errors'=>array(),'overlaps'=>array(),'fingerprint'=>'bound-row','invoice'=>array('backend'=>'fixture'));
try {
	foreach (array('transport','unknown_pdf','missing_pdf','unknown_mail','final_mail','not_acknowledged','readback_failed') as $case) {
		$ids = $case === 'final_mail' ? array(1) : array(1,2);
		$options = array('invoice'=>true,'sendmail'=>true);
		$confirmed = array('phase'=>'confirm','revision'=>4,'ids'=>$ids,'owner'=>14,'entity'=>1,
			'profile'=>$current + array('entity'=>1),'options'=>$options,'rows'=>array_fill_keys($ids,$row));
		$post = array('action'=>'book','revision'=>'4');
		session_id('msmpgeffect'.bin2hex(random_bytes(6)));
		session_start();
		$_SESSION = array('msm_previews'=>array($key=>$confirmed));
		$checkpoint = new MsmFileBookingCheckpoint($key);
		$processing = msmConsumeConfirmation($confirmed,$post);
		$_SESSION['msm_previews'][$key] = $processing;
		session_write_close();
		$booking = new class($case) {
			public $calls = array();
			private $case;
			public function __construct($case) { $this->case = $case; }
			public function book($id, $row, $options, $user, $overlap, $checkpoint)
			{
				$checkpoint->requireProcessing($id,$row['_profile'],$user,$row,$options);
				$member = (object) array('id'=>$id,'entity'=>1,'typeid'=>2,'email'=>'test@example.invalid');
				$checkpoint->bindMailRecipient($id,$member,$row);
				$this->calls[] = $id;
				$completion = $this->case === 'not_acknowledged' ? 'unknown' : 'nonterminal_acknowledged';
				return array('status'=>$completion === 'unknown' ? 'unknown' : 'success',
					'completion'=>$completion,'message'=>'Synthetic','id'=>$id,'amount'=>12,'stop'=>false,
					'mail'=>'not_selected','_member'=>$member,'invoice'=>array('id'=>50+$id,'member_id'=>$id,'entity'=>1,'pdf'=>'pending'));
			}
		};
		$pdf = new class($case,$current) {
			public $calls = 0;
			private $case;
			private $current;
			public function __construct($case,$current) { $this->case = $case; $this->current = $current; }
			public function generateWithEvidence($invoice,$actor,$checkpoint,$id)
			{
				fails(function () use ($invoice,$actor,$checkpoint,$id) {
					$checkpoint->requirePostgreSQLPdfEvidence($id,array_replace($invoice,array('id'=>999)),$actor,$this->current);
				},'MSMSessionFailure');
				$checkpoint->requirePostgreSQLPdfEvidence($id,$invoice,$actor,$this->current);
				fails(function () use ($invoice,$actor,$checkpoint,$id) {
					$checkpoint->requirePostgreSQLPdfEvidence($id,$invoice,$actor,$this->current);
				},'MSMSessionFailure');
				$this->calls++;
				if ($this->case === 'readback_failed') { session_save_path(session_save_path().'/absent'); }
				$status = array('unknown_pdf'=>'unknown','missing_pdf'=>'failed')[$this->case] ?? 'verified';
				return array('status'=>$status);
			}
		};
		$mail = new class($case,$current) {
			public $calls = 0;
			private $case;
			private $current;
			public function __construct($case,$current) { $this->case = $case; $this->current = $current; }
			public function sendWithEvidence($member,$row,$actor,$selected,$invoice,$checkpoint,$id)
			{
				$other = clone $member;
				$other->email = 'other@example.invalid';
				fails(function () use ($other,$row,$actor,$invoice,$checkpoint,$id) {
					$checkpoint->requireMailEvidence($id,$actor,$invoice,$this->current,$other,$row);
				},'MSMCoreGuardedSessionUnsupported');
				$checkpoint->requireMailEvidence($id,$actor,$invoice,$this->current,$member,$row);
				$this->calls++;
				if (in_array($this->case,array('unknown_mail','final_mail'),true)) {
					return array('mail'=>'unknown','attachment'=>'unknown','continuation'=>'isolated_smtp_failure');
				}
				return array('mail'=>'transport','attachment'=>'verified_for_transport');
			}
		};
		$done = msmProcessBooking($processing,$booking,$mail,$actor,$checkpoint,$pdf);
		session_save_path($root);
		$stops = !in_array($case,array('transport','missing_pdf'),true);
		verify(!empty($done['batch_stop']) === $stops,'PostgreSQL STOP '.$case);
		verify($booking->calls === ($stops ? array(1) : $ids),'No follower on STOP '.$case);
		verify($pdf->calls === ($case === 'not_acknowledged' ? 0 : count($booking->calls)),'PDF gated '.$case);
		verify($mail->calls === (in_array($case,array('not_acknowledged','unknown_pdf','missing_pdf','readback_failed'),true) ? 0 : count($booking->calls)),'Mail gated '.$case);
		verify($done['results'][1]['status'] === ($case === 'not_acknowledged' ? 'unknown' : 'success'),'Truthful DB status '.$case);
		if ($stops && count($ids) > 1) { verify($done['results'][2]['status'] === 'not_processed','Follower result '.$case); }
		session_start();
		$stored = $_SESSION['msm_previews'][$key];
		session_write_close();
		if ($case === 'readback_failed') {
			verify($done['checkpoint_failed'] && $stored['phase'] === 'processing','Failed result persistence cannot claim durable STOP');
		} else {
			verify($stored === $done && $stored['phase'] === 'done','Original session result readback '.$case);
		}
		fails(static function () use ($stored,$post) { msmConsumeConfirmation($stored,$post); },'MSMInvalidForm');
	}
} finally {
	if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
	session_save_path($originalPath);
	foreach (glob($root.'/*') as $path) { unlink($path); }
	rmdir($root);
}
ob_end_flush();
print "PASS: PostgreSQL original-session and post-commit gates (business/PDF/SMTP spies).\n";
