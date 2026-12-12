<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once __DIR__.'/filebookingcheckpoint.class.php';

/** Generate and resolve one confirmed invoice PDF after the business commit. */
class MsmInvoicePdfService
{
	protected $db;
	private $context;
	public function __construct($db, MsmDatabaseContext $context = null)
	{
		if ($context !== null && !$context->isFor($db)) { throw new InvalidArgumentException('MSMDatabaseUnsupported'); }
		$this->db = $db; $this->context = $context;
	}

	protected function invoice()
	{
		require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
		return new Facture($this->db);
	}

	protected function currentUser($user)
	{
		$current = new User($this->db);
		if ($current->fetch($user->id) <= 0 || empty($current->status)) { throw new RuntimeException('NotEnoughPermissions'); }
		$current->loadRights('', 1);
		return $current;
	}

	protected function entityRoot($entity)
	{
		global $conf;
		return $conf->invoice->multidir_output[$entity] ?? '';
	}

	protected function generateCore($invoice, $model, $outputlangs)
	{
		return $invoice->generateDocument($model, $outputlangs);
	}

	protected function load(array $identity, $user)
	{
		$invoice = $this->invoice();
		if ($invoice->fetch((int) $identity['id']) <= 0
			|| (int) $invoice->entity !== (int) $identity['entity']
			|| (int) $invoice->socid !== (int) $identity['customer_id']
			|| (string) $invoice->ref !== (string) $identity['ref']
			|| (int) $invoice->status !== 1
			|| !in_array((int) $invoice->entity, array_map('intval', explode(',', getEntity('invoice'))), true)
			|| !checkUserAccessToObject($user, array('facture'), $invoice, '', '', 'fk_soc')) {
			throw new RuntimeException('NotEnoughPermissions');
		}
		$res = $this->db->query("SELECT COUNT(*) AS n FROM ".$this->db->prefix()."element_element WHERE sourcetype = 'subscription' AND targettype = 'facture' AND fk_source = ".((int) $identity['subscription_id']).' AND fk_target = '.((int) $identity['id']));
		$link = $res ? $this->db->fetch_object($res) : null;
		if ($res) { $this->db->free($res); }
		if (!$link || (int) $link->n !== 1) { throw new RuntimeException('MSMPdfIdentityMismatch'); }
		return $invoice;
	}

	/** Resolve the only acceptable filename from trusted object identity and entity root. */
	protected function expected(array $identity, $requireDirectory = false)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
		// Invalidate cached paths for ancestors as well as the invoice directory.
		clearstatcache(true);
		$root = $this->entityRoot((int) $identity['entity']);
		$root = $root !== '' ? realpath($root) : false;
		$ref = dol_sanitizeFileName((string) $identity['ref']);
		if ($root === false || $ref === '' || $ref === '.' || $ref === '..') { throw new RuntimeException('MSMPdfUnsafePath'); }
		$rootPrefix = substr($root, -1) === DIRECTORY_SEPARATOR ? $root : $root.DIRECTORY_SEPARATOR;
		$directory = $rootPrefix.$ref;
		$entry = @lstat($directory);
		$resolvedDirectory = realpath($directory);
		if ($entry === false && $resolvedDirectory === false && !$requireDirectory) {
			// A failed lookup alone also covers inaccessible or unresolvable entries.
			$entries = @scandir($root, SCANDIR_SORT_NONE);
			if ($entries === false || in_array($ref, $entries, true)) {
				throw new RuntimeException('MSMPdfUnsafePath');
			}
		} elseif ($entry === false || ($entry['mode'] & 0170000) !== 0040000
			|| $resolvedDirectory !== $directory || strpos($resolvedDirectory, $rootPrefix) !== 0) {
			// The unfollowed entry must be an ordinary directory. PHP on Windows
			// does not mark a junction as either a directory or a symbolic link.
			throw new RuntimeException('MSMPdfUnsafePath');
		}
		return array($rootPrefix, $directory.DIRECTORY_SEPARATOR.$ref.'.pdf', $ref.'.pdf');
	}

	protected function fileStat($path)
	{
		return @stat($path);
	}

	protected function fileDigest($path)
	{
		return @hash_file('sha256', $path);
	}

	private function hasValidFileEvidence(array $evidence)
	{
		return is_int($evidence['size'] ?? null) && $evidence['size'] >= 0
			&& is_int($evidence['mtime'] ?? null)
			&& is_string($evidence['sha256'] ?? null)
			&& preg_match('/^[0-9a-f]{64}$/D', $evidence['sha256']) === 1;
	}

	protected function verifyFile(array $identity, $invoice, array $descriptor = null)
	{
		list($rootPrefix, $path, $name) = $this->expected($identity, true);
		$entry = @lstat($path);
		$resolved = realpath($path);
		if ($entry === false || ($entry['mode'] & 0170000) !== 0100000
			|| $resolved !== $path || strpos($resolved, $rootPrefix) !== 0 || !is_readable($resolved)) {
			throw new RuntimeException('MSMPdfUnsafePath');
		}
		$handle = fopen($resolved, 'rb');
		$signature = $handle ? fread($handle, 5) : false;
		if ($handle) { fclose($handle); }
		if ($signature !== '%PDF-') { throw new RuntimeException('MSMPdfInvalid'); }
		if (class_exists('finfo')) {
			$finfo = new finfo(FILEINFO_MIME_TYPE);
			if ($finfo->file($resolved) !== 'application/pdf') { throw new RuntimeException('MSMPdfInvalid'); }
		}
		$last = str_replace('\\', '/', (string) ($invoice->last_main_doc ?? ''));
		$ref = substr($name, 0, -4);
		if ($last === '' || substr('/'.$last, -strlen('/'.$ref.'/'.$name)) !== '/'.$ref.'/'.$name || strpos($last, '../') !== false) {
			throw new RuntimeException('MSMPdfMetadataMismatch');
		}
		if ($descriptor !== null && (($descriptor['status'] ?? '') !== 'verified' || !$this->hasValidFileEvidence($descriptor))) {
			throw new RuntimeException('MSMPdfInvalid');
		}
		$stat = $this->fileStat($resolved);
		if (!is_array($stat)) { throw new RuntimeException('MSMPdfInvalid'); }
		$evidence = array('size' => $stat['size'] ?? null, 'mtime' => $stat['mtime'] ?? null, 'sha256' => $this->fileDigest($resolved));
		if (!$this->hasValidFileEvidence($evidence)) { throw new RuntimeException('MSMPdfInvalid'); }
		$result = array('status' => 'verified', 'message' => 'MSMPdfVerified', 'name' => $name) + $evidence;
		foreach (array('name', 'size', 'mtime', 'sha256') as $field) {
			if ($descriptor !== null && ($descriptor[$field] ?? null) !== $result[$field]) { throw new RuntimeException('MSMPdfChanged'); }
		}
		$result['_path'] = $resolved;
		return $result;
	}

	public function generate(array $identity, $user)
	{
		if (($this->db->type ?? null) === 'pgsql') {
			return array('status'=>'failed', 'message'=>'MSMPdfGenerationFailed');
		}
		return $this->generateInvoice($identity, $user);
	}

	public function generateWithEvidence(array $identity, $user, MsmFileBookingCheckpoint $checkpoint, $memberId)
	{
		global $conf;
		if ($this->context === null || ($this->db->type ?? null) !== 'pgsql') {
			throw new RuntimeException('MSMDatabaseUnsupported');
		}
		$this->context->requireEffectContext();
		$profile = new MsmTransactionProfile($this->db, new MsmDatabaseState($this->db, $this->context), (int) $conf->entity);
		$checkpoint->requirePostgreSQLPdfEvidence((int) $memberId, $identity, $user, $profile->current(), $this->context);
		return $this->generateInvoice($identity, $user);
	}

	private function generateInvoice(array $identity, $user)
	{
		// Once generateCore() was entered, even a negative return or failed
		// metadata/signature check cannot prove the absence of filesystem effects.
		$generationStarted = false;
		try {
			$user = $this->currentUser($user);
			if (!MsmPreviewService::canCreateSubscriptionWithOptions($user, true, false)) { throw new RuntimeException('NotEnoughPermissions'); }
			$invoice = $this->load($identity, $user);
			list(, $path) = $this->expected($identity);
			clearstatcache(true, $path);
			if (file_exists($path) || is_link($path)) { throw new RuntimeException('MSMPdfStale'); }
			global $conf, $mysoc;
			$outputlangs = new Translate('', $conf);
			$defaultlang = !empty($invoice->thirdparty->default_lang) ? $invoice->thirdparty->default_lang
				: (!empty($mysoc->default_lang) ? $mysoc->default_lang : getDolGlobalString('MAIN_LANG_DEFAULT', 'en_US'));
			$outputlangs->setDefaultLang($defaultlang);
			$model = (string) $identity['pdf_model'];
			if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $model)) {
				throw new RuntimeException('MSMPdfGenerationFailed');
			}
			if ($this->context !== null) { $this->context->requireEffectContext(); }
			$generationStarted = true; // Point of no proved filesystem non-effect.
			if ($this->generateCore($invoice, $model, $outputlangs) <= 0) {
				throw new RuntimeException('MSMPdfGenerationFailed');
			}
			if ($this->context !== null) { $this->context->requireEffectContext(); }
			$invoice = $this->load($identity, $user);
			$result = $this->verifyFile($identity, $invoice);
			unset($result['_path']);
			return $result;
		} catch (MsmDatabaseContextChanged $e) {
			if ($generationStarted) { $e->markEffectStarted(); }
			throw $e;
		} catch (Throwable $e) {
			$key = in_array($e->getMessage(), array('NotEnoughPermissions', 'MSMPdfStale', 'MSMPdfUnsafePath', 'MSMPdfInvalid', 'MSMPdfMetadataMismatch', 'MSMPdfIdentityMismatch', 'MSMPdfGenerationFailed'), true) ? $e->getMessage() : 'MSMPdfUnknown';
			// A post-generation failure is never a deterministic "failed" file
			// outcome, even if the diagnostic code is otherwise recognizable.
			if ($generationStarted) { return array('status' => 'unknown', 'message' => 'MSMPdfUnknown'); }
			return array('status' => $key === 'MSMPdfUnknown' ? 'unknown' : 'failed', 'message' => $key);
		} finally {
			if ($this->context !== null) { $this->context->requireCurrentAfterEffect($generationStarted); }
		}
	}

	/** Re-resolve and re-hash just before transport; the returned path is never persisted. */
	public function attachment(array $identity, array $descriptor, $user)
	{
		if ($this->context !== null) { $this->context->requireEffectContext(); }
		$user = $this->currentUser($user);
		if (!MsmPreviewService::canCreateSubscriptionWithOptions($user, true, true)) { throw new RuntimeException('NotEnoughPermissions'); }
		$invoice = $this->load($identity, $user);
		return $this->verifyFile($identity, $invoice, $descriptor);
	}
}
