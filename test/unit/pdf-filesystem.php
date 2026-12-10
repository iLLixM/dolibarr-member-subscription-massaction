<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$core = getenv('DOLIBARR_TEST_ROOT');
$module = $argv[1] ?? dirname(__DIR__, 2);
if (!$core || !is_file($core.'/htdocs/core/lib/functions.lib.php') || !is_file($module.'/class/invoicepdf.class.php')) {
	fwrite(STDERR, "Set DOLIBARR_TEST_ROOT to the pinned Core checkout. Optionally pass the module checkout to test.\n");
	exit(2);
}
define('DOL_DOCUMENT_ROOT', $core.'/htdocs');
require DOL_DOCUMENT_ROOT.'/core/lib/functions.lib.php';
require $module.'/class/invoicepdf.class.php';

// Business doubles only. Path resolution, verification and attachment are production code.
class Translate
{
	public function __construct($path, $conf) {}
	public function setDefaultLang($lang) {}
}

class MsmPreviewService
{
	public static function canCreateSubscriptionWithOptions($user, $invoice, $mail) { return true; }
}

class PdfFilesystemFixture extends MsmInvoicePdfService
{
	public $root;
	public $dir;
	public $path;
	public $calls = 0;
	public $mode = '';
	public $directoryRedirect = false;
	public $evidence = array();
	public $identity = array('id'=>42, 'entity'=>1, 'customer_id'=>4, 'ref'=>'INV-SYNTHETIC', 'subscription_id'=>9, 'pdf_model'=>'crabe');
	public $object;
	public $user;

	public function __construct($root)
	{
		parent::__construct(new stdClass());
		$this->root = $root.DIRECTORY_SEPARATOR;
		$this->dir = $this->root.$this->identity['ref'];
		$this->path = $this->dir.DIRECTORY_SEPARATOR.$this->identity['ref'].'.pdf';
		$this->object = (object) ($this->identity + array(
			'last_main_doc'=>'facture\\INV-SYNTHETIC\\INV-SYNTHETIC.pdf',
			'thirdparty'=>(object) array('default_lang'=>'en_US'),
		));
		$this->user = new stdClass();
	}

	protected function currentUser($user) { return $user; }
	protected function entityRoot($entity) { return $this->root; }
	protected function load(array $identity, $user)
	{
		if ($identity['id'] !== $this->object->id) { throw new RuntimeException('MSMPdfIdentityMismatch'); }
		return $this->object;
	}

	protected function generateCore($invoice, $model, $outputlangs)
	{
		$this->calls++;
		if ($this->mode === 'negative') { return -1; }
		if ($this->mode === 'exception') { throw new RuntimeException('fixture exception'); }
		if (!is_dir($this->dir)) { @mkdir($this->dir); }
		if ($this->mode !== 'missing') {
			if (@file_put_contents($this->path, $this->mode === 'invalid' ? 'not a pdf' : "%PDF-1.4\nfixture\n") === false) { return -1; }
		}
		return 1;
	}

	public function generateFixture() { return $this->generate($this->identity, $this->user); }
	public function verifyAttachment($descriptor) { return $this->attachment($this->identity, $descriptor, $this->user); }
}

function pdfWitnessAssert($condition, $diagnostic)
{
	if (!$condition) { throw new RuntimeException($diagnostic); }
}

function pdfWitnessRefuses($fixture, $descriptor, $key)
{
	try {
		$fixture->verifyAttachment($descriptor);
	} catch (RuntimeException $error) {
		pdfWitnessAssert($error->getMessage() === $key, 'expected '.$key.', got '.$error->getMessage());
		return;
	}
	throw new RuntimeException('expected '.$key.', attachment accepted');
}

function pdfWitnessDescriptor($file)
{
	clearstatcache(true, $file);
	$stat = stat($file);
	return array('status'=>'verified', 'message'=>'MSMPdfVerified', 'name'=>basename($file),
		'size'=>$stat['size'], 'mtime'=>$stat['mtime'], 'sha256'=>hash_file('sha256', $file));
}

function pdfWitnessJunction($link, $target)
{
	if (!function_exists('proc_open')) { return false; }
	putenv('MSM_PDF_WITNESS_LINK='.$link);
	putenv('MSM_PDF_WITNESS_TARGET='.$target);
	try {
		$process = @proc_open(array('powershell.exe', '-NoProfile', '-NonInteractive', '-Command',
			'New-Item -ItemType Junction -Path $env:MSM_PDF_WITNESS_LINK -Target $env:MSM_PDF_WITNESS_TARGET -ErrorAction Stop | Out-Null'),
			array(0=>array('file','NUL','r'), 1=>array('file','NUL','w'), 2=>array('file','NUL','w')), $pipes);
		if (!is_resource($process)) { return false; }
		return proc_close($process) === 0;
	} finally {
		putenv('MSM_PDF_WITNESS_LINK');
		putenv('MSM_PDF_WITNESS_TARGET');
	}
}

function pdfWitnessCase($label, $case, $backslashRoot = false)
{
	$base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'msm-pdf-'.bin2hex(random_bytes(8));
	pdfWitnessAssert(mkdir($base, 0700), 'temporary directory creation failed');
	$base = realpath($base);
	pdfWitnessAssert($base !== false, 'temporary directory canonicalization failed');
	$root = $base.DIRECTORY_SEPARATOR.($backslashRoot ? 'invoice\\root' : 'invoice');
	$sibling = $root.'-sibling';
	$fixture = new PdfFilesystemFixture($root);
	$status = 'PASS';
	$reason = null;
	try {
		pdfWitnessAssert(mkdir($root, 0700), 'invoice root creation failed');
		$reason = $case($fixture, $sibling);
		if ($reason !== null) { $status = 'NOT EXECUTED'; }
	} catch (Throwable $error) {
		$status = 'FAIL';
		$reason = $error instanceof RuntimeException ? $error->getMessage() : get_class($error);
	} finally {
		// Remove possible file links without dereferencing their targets. Remove
		// directory redirects in the case itself before cleaning ordinary paths.
		foreach (array($fixture->dir, $fixture->root.'target', $sibling) as $dir) {
			clearstatcache(true);
			if ($fixture->directoryRedirect && $dir === $fixture->dir) { continue; }
			$file = $dir.DIRECTORY_SEPARATOR.basename($fixture->path);
			if (is_link($file) || is_file($file)) { unlink($file); }
			if (is_dir($dir)) { rmdir($dir); }
			elseif (is_file($dir)) { unlink($dir); }
		}
		if (!@rmdir($root) || !@rmdir($base)) {
			$status = 'FAIL';
			$reason = 'temporary fixture cleanup incomplete'.($reason === null ? '' : ' / '.$reason);
		}
	}
	echo json_encode(array('case'=>$label, 'status'=>$status, 'reason'=>$reason) + $fixture->evidence, JSON_UNESCAPED_SLASHES).PHP_EOL;
	return $status !== 'FAIL';
}

$conf = new stdClass();
$windows = PHP_OS_FAMILY === 'Windows';
echo json_encode(array('os'=>PHP_OS, 'os_release'=>php_uname('r'), 'php'=>PHP_VERSION,
	'separator'=>DIRECTORY_SEPARATOR, 'fileinfo'=>extension_loaded('fileinfo'),
	'service_sha256'=>hash_file('sha256', $module.'/class/invoicepdf.class.php')), JSON_UNESCAPED_SLASHES).PHP_EOL;

$positive = static function ($fixture) {
	$descriptor = $fixture->generateFixture();
	pdfWitnessAssert(($descriptor['status'] ?? '') === 'verified'
		&& $fixture->calls === 1 && !isset($descriptor['_path']), 'generation status '.$descriptor['status'].' / '.$descriptor['message']);
	$attachment = $fixture->verifyAttachment($descriptor);
	pdfWitnessAssert($attachment['_path'] === realpath($fixture->path)
		&& $attachment['sha256'] === hash_file('sha256', $fixture->path), 'attachment path or digest mismatch');
	$changedDescriptor = $descriptor;
	$changedDescriptor['mtime']++;
	pdfWitnessRefuses($fixture, $changedDescriptor, 'MSMPdfChanged');
	$bytes = file_get_contents($fixture->path);
	file_put_contents($fixture->path, str_replace('fixture', 'changed', $bytes));
	touch($fixture->path, $descriptor['mtime']);
	pdfWitnessRefuses($fixture, $descriptor, 'MSMPdfChanged');
};
$cases = array(
	'initially absent directory and attachment' => $positive,
	'existing empty directory and attachment' => static function ($fixture) use ($positive) {
		pdfWitnessAssert(mkdir($fixture->dir), 'empty directory creation failed');
		$positive($fixture);
	},
	'stale file is not overwritten' => static function ($fixture) {
		mkdir($fixture->dir);
		file_put_contents($fixture->path, "%PDF-1.4\nstale\n");
		$result = $fixture->generateFixture();
		pdfWitnessAssert($result === array('status'=>'failed', 'message'=>'MSMPdfStale')
			&& $fixture->calls === 0 && file_get_contents($fixture->path) === "%PDF-1.4\nstale\n", 'stale refusal or bytes');
	},
	'invoice directory occupied by a regular file' => static function ($fixture) {
		file_put_contents($fixture->dir, 'existing entry');
		$fixture->mode = 'negative';
		$result = $fixture->generateFixture();
		$fixture->evidence = array('generation'=>$result, 'generator_calls'=>$fixture->calls);
		pdfWitnessAssert($result === array('status'=>'failed', 'message'=>'MSMPdfUnsafePath')
			&& $fixture->calls === 0 && file_get_contents($fixture->dir) === 'existing entry', 'non-directory entry refusal');
	},
	'wrong invoice identity' => static function ($fixture) {
		$fixture->object->id++;
		pdfWitnessAssert($fixture->generateFixture() === array('status'=>'failed', 'message'=>'MSMPdfIdentityMismatch')
			&& $fixture->calls === 0, 'identity refusal');
	},
	'wrong directory / root-prefix sibling' => static function ($fixture, $sibling) {
		mkdir($sibling);
		file_put_contents($sibling.DIRECTORY_SEPARATOR.basename($fixture->path), "%PDF-1.4\nwrong root\n");
		$fixture->mode = 'missing';
		pdfWitnessAssert($fixture->generateFixture() === array('status'=>'unknown', 'message'=>'MSMPdfUnknown')
			&& $fixture->calls === 1 && !file_exists($fixture->path), 'wrong location accepted');
		pdfWitnessRefuses($fixture, array('status'=>'verified'), 'MSMPdfUnsafePath');
	},
);
foreach (array('negative', 'exception', 'invalid', 'metadata') as $mode) {
	$cases['post-generation '.$mode] = static function ($fixture) use ($mode) {
		$fixture->mode = $mode;
		if ($mode === 'metadata') { $fixture->object->last_main_doc = 'facture/OTHER/OTHER.pdf'; }
		pdfWitnessAssert($fixture->generateFixture() === array('status'=>'unknown', 'message'=>'MSMPdfUnknown')
			&& $fixture->calls === 1, 'expected post-generation UNKNOWN');
	};
}
foreach (array('symlink inside', 'symlink sibling', 'junction inside', 'junction sibling') as $redirect) {
	foreach (array('empty generation', 'existing generation', 'attachment') as $operation) {
		$cases['directory '.$redirect.' / '.$operation] = static function ($fixture, $sibling) use ($redirect, $operation, $windows) {
			$junction = strpos($redirect, 'junction') === 0;
			if ($junction && !$windows) { return 'Windows junction capability required'; }
			$target = strpos($redirect, 'inside') !== false ? $fixture->root.'target' : $sibling;
			pdfWitnessAssert(mkdir($target), 'redirect target creation failed');
			$name = basename($fixture->path);
			$file = $target.DIRECTORY_SEPARATOR.$name;
			$bytes = "%PDF-1.4\nredirect target\n";
			$empty = $operation === 'empty generation';
			if (!$empty) { pdfWitnessAssert(file_put_contents($file, $bytes) === strlen($bytes), 'redirect target PDF setup failed'); }
			$fixture->directoryRedirect = true;
			$created = $junction ? pdfWitnessJunction($fixture->dir, $target)
				: (function_exists('symlink') && @symlink($target, $fixture->dir));
			clearstatcache(true);
			$linkStat = @lstat($fixture->dir);
			$targetPath = realpath($target);
			$reportedTarget = @readlink($fixture->dir);
			if (!$created && $linkStat === false && !in_array($fixture->identity['ref'], scandir($fixture->root), true)) {
				return 'temporary directory link capability unavailable';
			}
			try {
				pdfWitnessAssert($created && $targetPath === $target && $reportedTarget !== false
					&& realpath($reportedTarget) === $targetPath, 'redirect creation or canonical target could not be verified');
				$resolved = realpath($fixture->dir);
				$fixture->evidence = array('target_verified'=>true,
					'lstat_type'=>$linkStat === false ? null : decoct($linkStat['mode'] & 0170000),
					'redirect_realpath'=>$resolved === false ? 'unresolved' : ($resolved === $targetPath ? 'target' : 'other'));
				if ($operation === 'attachment') {
					$descriptor = pdfWitnessDescriptor($file);
					pdfWitnessAssert($descriptor['name'] === $name && $descriptor['sha256'] === hash('sha256', $bytes),
						'matching attachment descriptor setup failed');
					try {
						pdfWitnessRefuses($fixture, $descriptor, 'MSMPdfUnsafePath');
						$fixture->evidence['attachment'] = 'MSMPdfUnsafePath';
					} finally {
						$fixture->evidence['target_unchanged'] = file_get_contents($file) === $bytes;
						$fixture->evidence['generator_calls'] = $fixture->calls;
					}
					pdfWitnessAssert($fixture->evidence['target_unchanged'] && $fixture->calls === 0, 'attachment attempt altered fixture');
				} else {
					$result = $fixture->generateFixture();
					clearstatcache(true);
					$entries = array_values(array_diff(scandir($target), array('.', '..')));
					$unchanged = $empty ? $entries === array() : $entries === array($name) && file_get_contents($file) === $bytes;
					$fixture->evidence += array('generation'=>$result, 'generator_calls'=>$fixture->calls, 'target_unchanged'=>$unchanged);
					pdfWitnessAssert($result === array('status'=>'failed', 'message'=>'MSMPdfUnsafePath')
						&& $fixture->calls === 0 && $unchanged, 'expected pre-generation unsafe-path refusal and unchanged target');
				}
			} finally {
				clearstatcache(true);
				if ($windows) { pdfWitnessAssert(@rmdir($fixture->dir) || @unlink($fixture->dir), 'directory redirect cleanup failed'); }
				else { pdfWitnessAssert(@unlink($fixture->dir), 'directory redirect cleanup failed'); }
			}
		};
	}
}
$cases['linked file inside root'] = static function ($fixture) {
	$targetDir = $fixture->root.'target';
	mkdir($fixture->dir);
	mkdir($targetDir);
	$target = $targetDir.DIRECTORY_SEPARATOR.basename($fixture->path);
	file_put_contents($target, "%PDF-1.4\nlinked pdf\n");
	if (!function_exists('symlink') || !@symlink($target, $fixture->path)) { return 'temporary file link capability unavailable'; }
	pdfWitnessAssert($fixture->generateFixture() === array('status'=>'failed', 'message'=>'MSMPdfStale')
		&& $fixture->calls === 0, 'linked file accepted for generation');
	pdfWitnessRefuses($fixture, pdfWitnessDescriptor($target), 'MSMPdfUnsafePath');
};

$passed = true;
foreach ($cases as $label => $case) { $passed = pdfWitnessCase($label, $case) && $passed; }
if (!$windows) { $passed = pdfWitnessCase('POSIX literal backslash in root', $positive, true) && $passed; }
exit($passed ? 0 : 1);
