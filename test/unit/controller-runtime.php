<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
// Included by request.php; isolated workers execute the instrumented real controller.
$controllerBaseline=$passed;$controllerEvidence=array();
foreach (array(array('session','CoreGuarded'),array('logger','CoreGuarded'),array('binding','CoreGuarded'),array('after_dml','CoreGuarded'),array('logger','MariaDBSnapshot'),array('logger','EnhancedMySQL'),array('durability','PostgreSQLGuarded'),array('csrf','CoreGuarded'),array('entity','CoreGuarded'),array('debugbar','CoreGuarded'),array('debugbar-result','CoreGuarded')) as $case) {
	$directory=sys_get_temp_dir().'/f28'.bin2hex(random_bytes(8));mkdir($directory,0700);
	$spec=array('case'=>$case[0],'profile'=>$case[1],'method'=>'POST','directory'=>$directory);
	try {
		$execute=static function($method)use(&$spec,$directory){
			$spec['method']=$method;file_put_contents($directory.'/spec.json',json_encode($spec));
			$cmd=escapeshellarg(PHP_BINARY).' -d xdebug.mode=off '.escapeshellarg(__DIR__.'/../fixtures/controller-runtime.php').' --fixture '.escapeshellarg($directory.'/spec.json');
			$lines=array();exec($cmd,$lines,$exit);$result=json_decode(implode("\n",$lines),true);
			verify($exit===0&&is_array($result),'F28 actual controller fixture completion');return $result;
		};
		$postResult=$execute($case[0]==='debugbar-result'?'GET':'POST');
		if ($case[0]==='debugbar') {
			verify($postResult['phase']==='confirm'&&$postResult['revision']===5&&$postResult['book_calls']===0
				&&!in_array('session_closed',$postResult['events'],true)&&$postResult['debugbar_denied'],'unsupported original wrapper refused before consumption');
		} elseif ($case[0]==='debugbar-result') {
			verify($postResult['phase']==='done'&&$postResult['result_rendered']&&$postResult['book_calls']===0,'authorized result rendered without wrapper database admission');
		} elseif ($case[0] === 'durability') {
			verify($postResult['events'] === array('header', 'admission_spy', 'postgresql_readiness_spy', 'redirect:303')
				&& $postResult['book_calls'] === 0, 'F107-05 readiness refusal precedes BEGIN, business DML and session close');
			verify($postResult['phase'] === 'confirm' && $postResult['revision'] === 5 && $postResult['result_status'] === null,
				'F107-05 durable readback retains the original confirmation');
			verify($postResult['flash'] === 'MSMPostgreSQLDurability', 'F107-05 controller flash received '.($postResult['flash'] ?? '(none)'));
			$getResult = $execute('GET');
			verify($getResult['visible_specific_error'] && $getResult['has_confirmation_form'],
				'F107-05 redirected controller GET shows the translated durability refusal');
		} elseif ($case[1]==='CoreGuarded'&&in_array($case[0],array('session','logger'),true)) {
			verify($postResult['phase']==='confirm'&&$postResult['revision']===5&&$postResult['result_status']===null,'F28 known denial leaves confirmation without UNKNOWN');
			verify($postResult['book_calls']===0&&!in_array('session_closed',$postResult['events'],true),'F28 refusal precedes close/member invocation');
			verify($postResult['flash']===($case[0]==='session'?'MSMCoreGuardedSessionUnsupported':'MSMCoreGuardedLoggerUnsupported'),'F28 precise active-session flash');
			$getResult=$execute('GET');verify($getResult['visible_specific_error']&&$getResult['has_confirmation_form'],'F28 actual redirected GET displays localized diagnosis');
		} elseif ($case[1]==='CoreGuarded'&&in_array($case[0],array('binding','after_dml'),true)) {
			verify($postResult['phase']==='processing'&&$postResult['revision']===6&&$postResult['result_status']==='unknown','F28 post-close failure never unconsumes');
			verify($postResult['book_calls']===($case[0]==='after_dml'?1:0),'F28 renewed binding precedes service');
			$spec['revision']='6'; $replay=$execute('POST');verify($replay['phase']==='processing'&&$replay['book_calls']===0,'F28 consumed replay cannot invoke service');
		} elseif ($case[1]!=='CoreGuarded') {
			verify($postResult['phase']==='done'&&$postResult['result_status']==='success'&&$postResult['book_calls']===1,'F28 legacy profiles do not gain CG runtime restrictions');
		} else { verify($postResult['book_calls']===0&&in_array('forbidden',$postResult['events'],true),'F28 CSRF/entity guards retained'); }
		$controllerEvidence[]=$postResult;
	} finally { foreach(glob($directory.'/*')as$file){unlink($file);}rmdir($directory); }
}
if(getenv('F28_CONTROLLER_TRACE'))file_put_contents(getenv('F28_CONTROLLER_TRACE'),json_encode(array('kind'=>'actual controller with synthetic bootstrap/admission/services; local PHP sessions; no DB/HTTP','cases'=>$controllerEvidence),JSON_PRETTY_PRINT)."\n");
echo ($passed-$controllerBaseline)." F28 controller assertions passed (actual instrumented control flow; no DB/HTTP).\n";

$beforeInlineController = $passed;
$directory = sys_get_temp_dir().'/f103'.bin2hex(random_bytes(8)); mkdir($directory,0700);
try {
	$runAmount = static function ($method, array $post = array(), array $runtime = array()) use ($directory) {
		$spec = $runtime + array('case'=>'amount','profile'=>'MariaDBSnapshot','method'=>$method,'post'=>$post,'directory'=>$directory);
		file_put_contents($directory.'/spec.json',json_encode($spec));
		$command = escapeshellarg(PHP_BINARY).' -d xdebug.mode=off '.escapeshellarg(__DIR__.'/../fixtures/controller-runtime.php').' --fixture '.escapeshellarg($directory.'/spec.json');
		exec($command, $lines, $code);
		$result = json_decode(implode("\n", $lines), true);
		verify($code === 0 && is_array($result) && $result['book_calls'] === 0, 'REV-98-C controller/session completion without booking');
		return $result;
	};
	$ordinary = array('description'=>'Changed ordinary preview text','common'=>'','sendmail'=>'1',
		'start'=>array_fill(1,5,'2090-04-01'),'end'=>array_fill(1,5,'2091-03-31'));
	$open = array('action'=>'amount_edit','revision'=>'5') + $ordinary;
	$opened = $runAmount('POST', $open);
	verify($opened['revision'] === 6 && $opened['editing'] && $opened['options']['sendmail'] && in_array('redirect:303',$opened['events'],true), 'UX inline entry applies pending ordinary edits and redirects');
	$view = $runAmount('GET');
	verify(substr_count($view['html'],'data-member=') === 5 && substr_count($view['html'],'form="msm-amount-form"') === 8
		&& strpos($view['html'],'Changed ordinary preview text') !== false && strpos($view['html'],'2090-04-01') !== false
		&& strpos($view['html'],'value="confirm"') === false, 'UX redirected inline view keeps every selected member and the ordinary context');

	$apply = array('action'=>'amount_apply','revision'=>'6','amount_mode'=>array_fill(1,4,'custom'),'amount_value'=>array(1=>'40.25',2=>'135.67',3=>'0',4=>'120'));
	$invalid = $apply; $invalid['amount_value'][2] = 'bad<value>';
	$refused = $runAmount('POST', $invalid);
	verify($refused['flash'] === 'MSMAmountInvalid' && $refused['has_draft'] && $refused['editing'] && !$refused['overrides']
		&& in_array('redirect:303',$refused['events'],true), 'REV-98-C invalid apply preserves only a transient draft');
	$view = $runAmount('GET');
	verify(!$view['has_draft'] && strpos($view['html'],'bad&lt;value&gt;') !== false && strpos($view['html'],'40.25') !== false
		&& !$view['overrides'], 'REV-98-C bounded draft is escaped, shown once and never applied');
	foreach (array(
		array('revision'=>'5'),
		array('amount_value'=>array(1=>'20')),
		array('amount_value'=>array(1=>'20',2=>'20',3=>'20',5=>'20')),
		array('amount_value'=>array(1=>array('20'),2=>'20',3=>'20',4=>'20')),
		array('amount_mode'=>array_fill(1,4,'unknown')),
		array('common'=>'2090-01-01'),
		array('action'=>'refresh'),array('action'=>'confirm'),array('action'=>'book'),
	) as $altered) {
		$refused = $runAmount('POST', $altered + $apply);
		verify($refused['flash'] === 'MSMInvalidForm' && $refused['editing'] && $refused['revision'] === 6
			&& !$refused['has_draft'] && !$refused['overrides'] && in_array('redirect:303',$refused['events'],true), 'REV-98-C malformed, truncated or conflicting request cannot mutate amounts');
	}
	foreach (array(array('actor'=>2),array('entity'=>2)) as $foreign) {
		$refused = $runAmount('POST', $apply, $foreign);
		verify(in_array('forbidden',$refused['events'],true) && !$refused['overrides'] && $refused['revision'] === 6, 'REV-98-C foreign identity refused');
	}
	$refused = $runAmount('POST', array('token'=>'bad') + $apply);
	verify(in_array('forbidden',$refused['events'],true) && !$refused['overrides'], 'REV-98-C amount CSRF refused');
	$refused = $runAmount('POST', $apply, array('ineligible'=>2));
	verify($refused['flash'] === 'MSMAmountReview' && !$refused['overrides'] && $refused['revision'] === 6, 'REV-98-C current eligibility checked before applying');
	$refused = $runAmount('POST', $apply, array('precision'=>'0'));
	verify($refused['flash'] === 'MSMAmountPrecision' && !$refused['overrides'], 'REV-98-C current precision checked before applying');
	$applied = $runAmount('POST', $apply);
	$overrides = $apply['amount_value'];
	verify(!$applied['editing'] && $applied['revision'] === 7 && $applied['overrides'] === $overrides && $applied['amounts'][2] === '0'
		&& in_array('redirect:303',$applied['events'],true), 'REV-98-C corrected apply preserves reduced, increased, explicit zero and equal-to-default');
	$refused = $runAmount('POST', $apply);
	verify($refused['flash'] === 'MSMInvalidForm' && $refused['overrides'] === $overrides, 'REV-98-C stale tab cannot replace applied amounts');
	$runAmount('POST', array('revision'=>'7') + $open);
	$cancel = $runAmount('POST', array('action'=>'amount_cancel','revision'=>'8'));
	verify(!$cancel['editing'] && $cancel['revision'] === 9 && $cancel['overrides'] === $overrides && $cancel['input'] === $applied['input']
		&& $cancel['options'] === $applied['options'] && in_array('redirect:303',$cancel['events'],true), 'REV-98-C cancel independent of full amount form');
	$runAmount('POST', array('revision'=>'9') + $open);
	$reset = $apply; $reset['revision'] = '10'; $reset['amount_mode'][1] = 'default';
	$reset = $runAmount('POST', $reset, array('default'=>'140'));
	unset($overrides[1]);
	verify($reset['overrides'] === $overrides && $reset['amounts'][0] === 140 && $reset['revision'] === 11, 'REV-98-C reset uses newly resolved default');
	$confirmed = $runAmount('POST', array('action'=>'confirm','revision'=>'11') + $ordinary, array('default'=>'140'));
	$confirmView = $runAmount('GET');
	verify($confirmed['phase'] === 'confirm' && $confirmed['overrides'] === $overrides
		&& strpos($confirmView['html'],'name="amount_value') === false && strpos($confirmView['html'],'msm-confirm-form') !== false, 'REV-98-C confirmation is financially read-only');
	$edited = $runAmount('POST', array('action'=>'edit','revision'=>'12'));
	verify($edited['phase'] === 'preview' && $edited['overrides'] === $overrides
		&& in_array('redirect:303',$edited['events'],true), 'REV-98-C returning to preview preserves overrides');
} finally { foreach (glob($directory.'/*') as $file) { unlink($file); } rmdir($directory); }
echo ($passed-$beforeInlineController)." REV-98-C inline controller/session assertions passed.\n";

require __DIR__.'/result-retention.php';
