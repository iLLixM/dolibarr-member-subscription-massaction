<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
// Included by the existing request runner. Only the server clock in the private source copy is replaced.
$retentionRoot = sys_get_temp_dir().'/msm-retention-'.bin2hex(random_bytes(8));
$retentionBefore = $passed;
mkdir($retentionRoot, 0700);
$retentionSource = $retentionRoot.'/module';
try {
	$root = dirname(__DIR__, 2);
	foreach (array('class/*.php', 'lib/*.php', 'langs/*/*.lang', 'subscription.php') as $pattern) {
		foreach (glob($root.'/'.$pattern) as $file) {
			$target = $retentionSource.substr($file, strlen($root));
			if (!is_dir(dirname($target))) { mkdir(dirname($target), 0700, true); }
			copy($file, $target);
		}
	}
	$clockPath = $retentionSource.'/lib/membersubscriptionmassaction.lib.php';
	$clockSource = str_replace("= time() + 3600;", "= f28Now() + 3600;", file_get_contents($clockPath), $clockHooks);
	verify($clockHooks === 1, 'One private retention clock seam');
	file_put_contents($clockPath, $clockSource);
	$request = static function ($name, $now, array $parameters = array()) use ($retentionRoot, $retentionSource) {
		$directory = $retentionRoot.'/'.$name;
		if (!is_dir($directory)) { mkdir($directory, 0700); }
		$spec = $parameters + array('case'=>'retention','profile'=>'MariaDBSnapshot','method'=>'GET',
			'directory'=>$directory,'source'=>$retentionSource,'now'=>$now);
		$path = $directory.'/spec.json';
		file_put_contents($path, json_encode($spec));
		exec(escapeshellarg(PHP_BINARY).' -d xdebug.mode=off '.escapeshellarg(__DIR__.'/../fixtures/controller-runtime.php').' --fixture '.escapeshellarg($path), $lines, $code);
		$result = json_decode(implode("\n", $lines), true);
		verify($code === 0 && is_array($result), 'Actual retained-result controller '.$name);
		return $result;
	};
	$owned = array('owner'=>1,'entity'=>1,'ids'=>array(1));
	$selection = $owned + array('expires'=>1900);
	$selectionRequest = $request('selection', 1899, array('selection'=>$selection));
	$newKey = array_key_last($selectionRequest['runs']);
	verify($selectionRequest['runs'][$newKey]['phase'] === 'preview' && $selectionRequest['runs'][$newKey]['expires'] === 5499,
		'Selection valid before 15-minute deadline, creates a 60-minute preview');
	verify($request('selection', 1900, array('selection'=>$selection))['denial'] !== null, 'Selection deadline is exclusive');
	$before = $request('consent', 4599, array('seed'=>array('expires'=>4600)));
	verify(strpos($before['html'], 'msm-confirm-form') !== false, 'Legacy unconsumed confirmation usable at original time');
	foreach (array('preview','confirm') as $phase) {
		$expired = $request('consent-expired-'.$phase, 4600, array('method'=>'POST','seed'=>array('expires'=>4600,'phase'=>$phase)));
		verify($expired['denial'] !== null && $expired['book_calls'] === 0 && $expired['stored']['phase'] === $phase,
			'Original consent still rejected at the deadline '.$phase);
	}
	$row = $before['stored']['rows'][1];
	$rows = array(1=>$row, 2=>$row, 3=>array_replace($row,array('errors'=>array('MSMNotConfirmed'))));
	$unavailable = 'This booking page is unavailable or expired.';
	foreach (array('MariaDBSnapshot','EnhancedMySQL','CoreGuarded','PostgreSQLGuarded') as $profile) {
		$params = array('profile'=>$profile);
		$run = $request($profile, 4595, $params + array('method'=>'POST',
			'seed'=>array('expires'=>4600,'rows'=>$rows,'ids'=>array(1,2,3)),
			'after_consumption'=>4597,'book_times'=>array(1=>4605,2=>8210),'reads'=>array(1=>array(4601,4602),2=>array(8195,8205))));
		verify($run['book_calls'] === 2 && strpos($run['location'], '?preview='.str_repeat('a',32)) !== false
			&& $run['stored']['phase'] === 'done' && $run['stored']['revision'] === 6 && $run['stored']['expires'] === 4600
			&& $run['stored']['result_expires'] === 11810 && $run['stored']['results'][1]['id'] === 8
			&& $run['stored']['results'][2]['status'] === 'success' && $run['stored']['results'][3]['status'] === 'skipped',
			'Admitted batch finishes despite elapsed result access, retaining genuine skip '.$profile);
		list($consumed, $again, $progress, $progressExpired) = $run['reads'];
		verify($consumed['stored']['phase'] === 'processing' && $consumed['stored']['result_expires'] === 8195
			&& $consumed['stored']['results'][1]['status'] === 'unknown' && $consumed['denial'] === null
			&& $again['stored'] === $consumed['stored'] && $again['book_calls'] === 0,
			'Consumed checkpoint readable after preview expiry without GET changes '.$profile);
		verify($progress['stored']['results'][1]['id'] === 8 && $progress['stored']['result_expires'] === 8205
			&& $progress['denial'] === null && strpos($progressExpired['denial'] ?? '', $unavailable) === 0,
			'Persisted progress renews the window and expires exactly at the boundary '.$profile);
		$final = $request($profile, 8211, $params);
		$last = $request($profile, 11809, $params);
		$expired = $request($profile, 11810, $params);
		verify($final['stored'] === $run['stored'] && $last['stored'] === $final['stored'] && $expired['stored'] === $final['stored']
			&& $final['denial'] === null && $last['denial'] === null && strpos($expired['denial'] ?? '', $unavailable) === 0
			&& $final['book_calls'] === 0 && strpos($final['html'], 'msm-confirm-form') === false,
			'Final result readable for precisely one hour without GET renewal '.$profile);
	}

	$original = $request('CoreGuarded', 8211, array('profile'=>'CoreGuarded'));
	foreach (array(array('actor'=>2), array('entity'=>2), array('foreign_session'=>true),
		array('run_key'=>str_repeat('e',32)), array('run_key'=>array('bad'))) as $foreign) {
		$denied = $request('CoreGuarded', 8211, $foreign);
		verify(strpos($denied['denial'] ?? '', $unavailable) === 0 && $denied['book_calls'] === 0 && $denied['html'] === '',
			'Foreign, unknown and malformed identities have the same generic denial');
	}
	$denied = $request('CoreGuarded', 8211, array('deny_right'=>true));
	$deniedUnknown = $request('CoreGuarded', 8211, array('deny_right'=>true,'run_key'=>str_repeat('e',32)));
	verify($denied['events'] === $deniedUnknown['events'] && $denied['denial'] === $deniedUnknown['denial']
		&& $denied['book_calls'] === 0 && $denied['html'] === '', 'Missing permission refuses result access before run disclosure');
	foreach (array('book','edit','confirm','amount_apply') as $action) {
		$replay = $request('CoreGuarded', 8211, array('method'=>'POST','post'=>array('action'=>$action,'revision'=>'6')));
		verify($replay['stored'] === $original['stored'] && $replay['book_calls'] === 0 && in_array('redirect:303',$replay['events'],true),
			'Consumed request rejected without a session mutation '.$action);
	}
	foreach (array('processing','done') as $phase) {
		$seed = array('format'=>4,'phase'=>$phase,'expires'=>4600,'results'=>$original['stored']['results']);
		$legacy = $request('legacy-'.$phase, 4599, array('seed'=>$seed));
		$replay = $request('legacy-'.$phase, 4599, array('method'=>'POST'));
		$expired = $request('legacy-'.$phase, 4600);
		verify($legacy['denial'] === null && $legacy['stored']['phase'] === $phase && $legacy['stored']['format'] === 4
			&& !isset($legacy['stored']['result_expires']) && $replay['stored'] === $legacy['stored'] && $replay['book_calls'] === 0
			&& strpos($expired['denial'] ?? '', $unavailable) === 0, 'Legacy consumed state retains only its original window '.$phase);
	}

	foreach (array('MariaDBSnapshot','CoreGuarded','PostgreSQLGuarded') as $profile) {
		$failed = $request('failed-'.$profile, 4595, array('profile'=>$profile,'method'=>'POST','failed_progress'=>true,
			'seed'=>array('expires'=>4600,'rows'=>$rows,'ids'=>array(1,2,3)),'book_times'=>array(1=>4605)));
		verify($failed['book_calls'] === 1 && $failed['stored']['phase'] === 'processing'
			&& $failed['stored']['result_expires'] === 8195 && $failed['stored']['results'][1]['status'] === 'unknown',
			'Failed progress write leaves only the original consumed result '.$profile);
	}
	$request('failed-initial', 4594, array('seed'=>array('expires'=>4600)));
	$failed = $request('failed-initial', 4595, array('method'=>'POST','write_failure'=>true));
	verify($failed['book_calls'] === 0 && $failed['stored']['phase'] === 'confirm' && !isset($failed['stored']['result_expires']),
		'Native write failure warning aborts before any effect or renewed evidence');
	$request('failed-final', 4594, array('seed'=>array('expires'=>4600)));
	$failed = $request('failed-final', 4595, array('method'=>'POST','write_failure'=>'final','book_times'=>array(1=>4605),
		'after_progress'=>4615));
	verify($failed['book_calls'] === 1 && $failed['stored']['phase'] === 'processing'
		&& $failed['stored']['results'][1]['status'] === 'success' && $failed['stored']['result_expires'] === 8205,
		'Failed final write leaves only the last successful progress, including its acknowledgement');

	foreach (array('terminal','unknown') as $outcome) {
		$stopped = $request($outcome, 4595, array('profile'=>'CoreGuarded','method'=>'POST','outcome'=>$outcome,
			'seed'=>array('expires'=>4600,'rows'=>$rows,'ids'=>array(1,2,3)),'book_times'=>array(1=>4605)));
		$view = $request($outcome, 4606, array('unavailable_context'=>true));
		verify($stopped['book_calls'] === 1 && $stopped['stored']['batch_stop']
			&& $stopped['stored']['results'][1]['status'] === ($outcome === 'terminal' ? 'success' : 'unknown')
			&& $stopped['stored']['results'][2]['status'] === 'not_processed'
			&& $view['stored'] === $stopped['stored'] && $view['denial'] === null && $view['book_calls'] === 0
			&& $view['events'] === array('header'), 'Terminal or unavailable-context result read is independent of database readiness '.$outcome);
	}
	$failed = $request('known-failure', 4595, array('method'=>'POST','outcome'=>'failed','seed'=>array('expires'=>4600),
		'book_times'=>array(1=>4605)));
	$failureView = $request('known-failure', 4606);
	verify($failed['stored']['phase'] === 'done' && $failed['stored']['results'][1]['status'] === 'failed'
		&& $failureView['stored'] === $failed['stored'] && $failureView['denial'] === null && $failureView['book_calls'] === 0,
		'Completed determinate failure keeps the same read-only retention window');

	$retained = $owned + array('phase'=>'done','expires'=>4600,'result_expires'=>8205);
	$protected = array();
	foreach (array('c','d','e','f') as $keyPrefix) { $protected[str_repeat($keyPrefix,32)] = $retained; }
	$capacity = $request('capacity', 4605, array('seed'=>$retained, 'extra_runs'=>$protected,
		'selection'=>$owned + array('expires'=>9000)));
	verify(count($capacity['runs']) === 5 && strpos($capacity['denial'] ?? '', 'All five run slots are occupied') === 0,
		'Five retained results protect the just-produced result and refuse creation');
	$reopened = $request('capacity', 8205, array('selection'=>$owned + array('expires'=>9000)));
	verify(count($reopened['runs']) === 1 && $reopened['denial'] === null, 'Expired completed results can be removed at the boundary');
	$protected[str_repeat('c',32)] = $owned + array('phase'=>'processing','expires'=>4000,'result_expires'=>4600);
	$protected[str_repeat('d',32)] = $owned + array('phase'=>'preview','expires'=>4605);
	$protected[str_repeat('e',32)] = $owned + array('phase'=>'confirm','expires'=>8000);
	$evicted = $request('capacity-mixed', 4605, array('seed'=>$retained,'extra_runs'=>$protected,
		'selection'=>$owned + array('expires'=>9000)));
	verify(count($evicted['runs']) === 5 && isset($evicted['runs'][str_repeat('c',32)], $evicted['runs'][str_repeat('a',32)])
		&& !isset($evicted['runs'][str_repeat('d',32)]), 'Cleanup removes expired unconsumed state and protects expired processing');
	$evicted = $request('capacity-mixed', 4606, array('selection'=>$owned + array('expires'=>9000)));
	verify(count($evicted['runs']) === 5 && !isset($evicted['runs'][str_repeat('e',32)])
		&& isset($evicted['runs'][str_repeat('a',32)]), 'Capacity evicts the oldest eligible preview only');
} finally {
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($retentionRoot, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST);
	foreach ($files as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
	rmdir($retentionRoot);
}
echo ($passed-$retentionBefore)." #125 request and original file-session retention assertions passed (synthetic services, deterministic server clock).\n";
