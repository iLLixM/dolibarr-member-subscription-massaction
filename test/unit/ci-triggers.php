<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
// F38-04 and Issue #89. Check the restricted workflow syntax used here offline.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function msmCiRequire($condition, $message)
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

function msmCiEscalates(array $patterns, array $changes)
{
	foreach ($patterns as $pattern) {
		// The allowed trigger syntax uses positive paths, * and ** only.
		$glob = strtr(preg_quote($pattern, '~'), array('\*\*/' => '(?:.*/)?', '\*\*' => '.*', '\*' => '[^/]*'));
		foreach ($changes as $path) {
			if (preg_match('~^'.$glob.'$~D', $path)) { return true; }
		}
	}
	return false;
}

function msmCiExtendedGate($source)
{
	msmCiRequire(preg_match('/(?m)^on:\n  workflow_dispatch:\n  pull_request:\n    paths:\n((?:      (?:- |#)[^\n]*\n)+)permissions:$/', $source, $block), 'Missing manual or automatic extended event');
	$patterns = array();
	foreach (explode("\n", rtrim($block[1])) as $line) {
		if (strpos($line, '      #') === 0) { continue; }
		msmCiRequire(preg_match("/^      - '([a-zA-Z0-9._*\/-]+)'$/D", $line, $match), 'Unexpected extended path syntax');
		msmCiRequire(!in_array($match[1], $patterns, true), 'Duplicate extended path');
		$patterns[] = $match[1];
	}
	$protected = array(
		'class/**', 'lib/**', 'admin/**', 'subscription.php', '**/*.php', '**/*.js', 'js/**',
		'.github/workflows/**', '.github/actions/**', 'test/unit/**', 'test/fixtures/**',
		'tools/cf03-*', 'tools/build-release.py', 'tools/release.py', 'test/build_release.py', 'test/release.py',
		'docs/cf05-06-standard-core-source-qualification.md', 'docs/cf05-06-standard-core-qualification-plan.md',
		'docs/adr/ADR-0001-core-first-transaction-profiles.md', 'docs/adr/ADR-0001-risk-register.md',
		'docs/owner-core-parity-2026-11-22.md', 'docs/cf05-core-parity-regression.md',
	);
	msmCiRequire(!array_diff($protected, $patterns), 'Missing protected extended path rule');
	$ordinary = array('docs/current-development-baseline.md', 'docs/planning.md', 'README.md', 'CHANGELOG.md',
		'composer.json', 'langs/de_DE/membersubscriptionmassaction.lang', 'langs/en_US/membersubscriptionmassaction.lang',
		'langs/fr_FR/membersubscriptionmassaction.lang');
	msmCiRequire(!msmCiEscalates($patterns, $ordinary), 'Unexpected extended run for ordinary metadata');
	foreach (array('class/future.php', 'lib/future.php', 'admin/future.php', 'subscription.php', 'future.php',
		'future/runtime/handler.php', 'future/frontend.js', 'test/unit/coreguarded-session.php',
		'test/unit/cf05-finance.php', 'test/fixtures/mysql-wire.py', 'tools/cf03-source.lib.php',
		'core/modules/modMemberSubscriptionMassaction.class.php', '.github/actions/fixture/action.yml',
		'.github/workflows/release.yml', 'docs/adr/ADR-0001-risk-register.md') as $path) {
		msmCiRequire(msmCiEscalates($patterns, array($path)), 'Sensitive path does not escalate: '.$path);
		msmCiRequire(msmCiEscalates($patterns, array_merge($ordinary, array($path))), 'Mixed PR does not escalate: '.$path);
	}
	msmCiStaticGate($source);
}

function msmCiStaticGate($source)
{
	// Require the command in an unconditional run block, not in prose or a comment.
	$steps = preg_split('/(?m)^      - /', $source);
	foreach ($steps as $step) {
		if (preg_match('/(?m)^        run: \|\n((?:          [^\n]+\n)+)/', $step, $run)
			&& preg_match('/(?m)^          php test\/unit\/ci-triggers\.php$/', $run[1])
			&& !preg_match('/(?m)^        (?:if|continue-on-error):/', $step)) {
			return;
		}
	}
	throw new RuntimeException('Missing unconditional executable CI trigger test');
}

function msmCiLaneMap(array $rows)
{
	$result = array();
	foreach ($rows as $row) {
		msmCiRequire(array_keys($row) === array('php', 'core', 'core-ref')
			&& preg_match('/^(?:7\.4|8\.2)$/D', $row['php'])
			&& preg_match('/^\d+\.\d+\.\d+$/D', $row['core'])
			&& preg_match('/^[a-f0-9]{40}$/D', $row['core-ref']), 'Invalid matrix lane');
		$key = $row['php'].'/'.$row['core'];
		msmCiRequire(!isset($result[$key]), 'Duplicate matrix lane');
		$result[$key] = $row['core-ref'];
	}
	ksort($result);
	return $result;
}

function msmCiMatrices($standard, $full)
{
	msmCiRequire(strpos($standard, "on:\n  pull_request:\n  push:\n    branches:\n      - main\n") !== false, 'Standard PR and main push triggers differ');
	msmCiRequire(strpos($standard, 'name: PHP ${{ matrix.php }} / Dolibarr ${{ matrix.core }}') !== false
		&& strpos($full, 'name: Full PHP ${{ matrix.php }} / Dolibarr ${{ matrix.core }}') !== false, 'Matrix job names differ');
	$pinPattern = "/          - php: '([^']+)'\n            core: '([^']+)'\n            core-ref: ([a-f0-9]{40})\n/";
	msmCiRequire(preg_match('/(?m)^      matrix:\n        include:\n((?:          [^\n]+\n)+)/', $standard, $block), 'Unexpected Standard matrix source');
	preg_match_all($pinPattern, $block[1], $matches, PREG_SET_ORDER);
	msmCiRequire(preg_replace($pinPattern, '', $block[1]) === '', 'Unrecognized Standard lane');
	$standardLanes = msmCiLaneMap(array_map(static function ($match) {
		return array_combine(array('php', 'core', 'core-ref'), array_slice($match, 1));
	}, $matches));

	// Fold the exact YAML block and exercise its format/fromJSON arguments for both
	// events. Require the dispatch-only suffix and the empty suffix for PRs.
	msmCiRequire(preg_match('/(?m)^      matrix:\n(?:        #[^\n]+\n)?        include: >-\n((?:          [^\n]+\n)+)    steps:$/', $full, $block), 'Unexpected Full matrix source');
	$expression = trim(preg_replace('/\n +/', ' ', $block[1]));
	$select = <<<'REGEX'
~^\$\{\{ fromJSON\(format\('\[\{0\}\{1\}\]', '([^']+)', github\.event_name == 'workflow_dispatch' && '(,[^']+)' \|\| ''\)\) \}\}$~D
REGEX;
	msmCiRequire(preg_match($select, $expression, $parts), 'Expected the dispatch-only Full matrix suffix');
	$modes = array();
	foreach (array('pull_request', 'workflow_dispatch') as $event) {
		$argument = $event === 'workflow_dispatch' ? $parts[2] : '';
		$modes[$event] = msmCiLaneMap(json_decode('['.$parts[1].$argument.']', true, 512, JSON_THROW_ON_ERROR));
	}
	$auto = $modes['pull_request'];
	$manual = $modes['workflow_dispatch'];
	$standardKeys = array('7.4/22.0.0', '7.4/22.0.5', '8.2/22.0.5', '8.2/23.0.0', '8.2/23.0.4',
		'8.2/24.0.0', '8.2/24.0.1', '8.2/24.0.2', '8.2/24.0.3');
	$autoKeys = array('7.4/22.0.1', '7.4/22.0.2', '7.4/22.0.3', '7.4/22.0.4',
		'8.2/22.0.0', '8.2/22.0.1', '8.2/22.0.2', '8.2/22.0.3', '8.2/22.0.4', '8.2/23.0.1', '8.2/23.0.2', '8.2/23.0.3');
	msmCiRequire(!array_intersect_key($auto, $standardLanes), 'Unexpected Standard/PR overlap');
	msmCiRequire(array_keys($standardLanes) === $standardKeys && array_keys($auto) === $autoKeys, 'Missing or unexpected matrix lane');
	$union = $standardLanes + $auto;
	ksort($union);
	msmCiRequire($union === $manual, 'Manual matrix is missing Full coverage or has a changed pin');
	$pins = array();
	foreach ($manual as $key => $sha) {
		$core = explode('/', $key)[1];
		msmCiRequire(!isset($pins[$core]) || $pins[$core] === $sha, 'Inconsistent pin for '.$core);
		$pins[$core] = $sha;
	}
	ksort($pins);
	$pinRows = array();
	foreach ($pins as $core => $sha) { $pinRows[] = $core.'='.$sha; }
	// Sorted version=SHA pairs of the approved pre-optimization Full21 baseline (85d0d0a).
	msmCiRequire(hash('sha256', implode("\n", $pinRows)) === '71252aefda8ee0b84c9b6d9a1a44f5ac260d6e990977a6cd7818bee46e49291f', 'Core pin changed from approved baseline');
	return array($standardLanes, $auto, $manual);
}

function msmCiReject(callable $check)
{
	try {
		$check();
	} catch (RuntimeException $error) {
		return;
	}
	throw new RuntimeException('CI negative fixture unexpectedly passed');
}

$directory = dirname(__DIR__, 2).'/.github/workflows/';
$standard = file_get_contents($directory.'ci.yml');
$full = file_get_contents($directory.'ci-full.yml');
$hosted = file_get_contents($directory.'cf03-php83-hosted.yml');
msmCiStaticGate($standard);
msmCiRequire(strpos($hosted, "php-version: '8.3'") !== false
	&& strpos($hosted, "ref: 88ad132763be45e9620128c1830e41493e1cdd05") !== false
	&& strpos($hosted, "DOLIBARR_TEST_VERSION: '22.0.5'") !== false, 'Hosted PHP/Core pin changed');
foreach (array($full, $hosted) as $workflow) {
	msmCiExtendedGate($workflow);
	foreach (array('class/**', '**/*.php', 'docs/adr/ADR-0001-risk-register.md', 'tools/cf03-*', 'test/fixtures/**') as $pattern) {
		msmCiReject(static function () use ($workflow, $pattern) {
			msmCiExtendedGate(str_replace("      - '".$pattern."'\n", '', $workflow));
		});
	}
	msmCiReject(static function () use ($workflow) {
		msmCiExtendedGate(str_replace("  workflow_dispatch:\n", '', $workflow));
	});
	msmCiReject(static function () use ($workflow) {
		msmCiExtendedGate(str_replace("    paths:\n", "    paths:\n      - 'langs/**'\n", $workflow));
	});
}
foreach (array($standard, $full, $hosted) as $workflow) {
	foreach (array('', '          # php test/unit/ci-triggers.php') as $replacement) {
		msmCiReject(static function () use ($workflow, $replacement) {
			msmCiStaticGate(str_replace('          php test/unit/ci-triggers.php', $replacement, $workflow));
		});
	}
}
$matrices = msmCiMatrices($standard, $full);
preg_match('/\{"php":"8\.2","core":"22\.0\.0","core-ref":"[a-f0-9]{40}"\}/', $full, $first);
preg_match('/\{"php":"7\.4","core":"22\.0\.0","core-ref":"[a-f0-9]{40}"\}/', $full, $shared);
foreach (array(
	str_replace($first[0].",\n          ", '', $full),
	str_replace($first[0], $first[0].','.$first[0], $full),
	str_replace($first[0], $shared[0], $full),
	str_replace($shared[0].",\n          ", '', $full),
	str_replace('ccef1102e6850b7545be7bad91cf0cc4c74ac6ea', str_repeat('a', 40), $full),
	str_replace("github.event_name == 'workflow_dispatch'", "github.event_name == 'pull_request'", $full),
) as $mutated) {
	msmCiReject(static function () use ($standard, $mutated) {
		msmCiMatrices($standard, $mutated);
	});
}
echo 'F38-04 risk-based executable trigger coverage PASS. Standard/PR complement/manual Full '
	.implode('/', array_map('count', $matrices)).', exact pins and negative fixtures PASS.'.PHP_EOL;
