<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

require_once __DIR__.'/corecompatibility.class.php';
require_once __DIR__.'/databasecontext.class.php';
$msmHookCompatible = true;
try {
	MsmCoreCompatibility::load('core/class/commonhookactions.class.php', 'CommonHookActions', array());
	MsmCoreCompatibility::extension('CommonHookActions', 'addMoreMassActions', 4, 3, array(1, 2), array(
		'doMassActions' => array(4, 3, array(1, 2)), 'doActions' => array(4, 3, array(1, 2)),
		'printFieldPreListTitle' => array(4, 3, array(1, 2)), '__construct' => array(1, 1, array())
	));
} catch (Throwable $e) { $msmHookCompatible = false; }
require_once __DIR__.'/../lib/membersubscriptionmassaction.lib.php';

/** Filter each requested selector, then stream the remaining pre-list output. */
final class MsmMemberListOptionBuffer
{
	private const MAX_BYTES = 262144;
	private $level = 0;
	private $pending = '';
	private $selectors = 1;
	private $failed = false;
	private $complete = false;
	private $discarded = false;
	private $marker = '';
	private $option;
	private $failure;

	public function __construct($option, $failure)
	{
		$this->option = $option;
		$this->failure = $failure;
		if (ob_start($this, 8192)) { $this->level = ob_get_level(); }
		else { $this->discarded = true; }
	}

	public function active()
	{
		return $this->level !== 0 && !$this->complete && $this->marker === '';
	}

	public function expectSelector()
	{
		$this->selectors++;
	}

	public function finish()
	{
		if ($this->discarded) {
			$this->discarded = false;
			print $this->failure;
		} elseif ($this->level !== 0) {
			$status = ob_get_status();
			if (ob_get_level() === $this->level && ($status['name'] ?? '') === self::class.'::__invoke') {
				ob_end_flush();
			} elseif (!$this->complete && $this->marker === '') {
				// Keep any foreign frame untouched. Its eventual flush delivers
				// the boundary in order, even when it also carries later rows.
				$this->marker = '<!-- msm-massaction-end-'.spl_object_id($this).' -->';
				print $this->marker;
			}
		}
	}

	public function __invoke($chunk, $phase)
	{
		$final = (bool) ($phase & PHP_OUTPUT_HANDLER_FINAL);
		if ($final) { $this->level = 0; }
		if ($phase & PHP_OUTPUT_HANDLER_CLEAN) {
			$this->pending = '';
			$this->failed = false;
			$this->discarded = $final && !$this->complete;
			return '';
		}
		if ($this->complete) { return $chunk; }
		$html = $this->pending.$chunk;
		$boundary = $this->marker === '' ? false : strpos($html, $this->marker);
		$overlap = '';
		if ($boundary !== false) {
			$prefix = substr($html, 0, $boundary);
		} elseif ($this->marker !== '' && !$final) {
			// A foreign frame may deliver the completion marker in fragments.
			$split = max(0, strlen($html) - strlen($this->marker) + 1);
			$prefix = substr($html, 0, $split);
			$overlap = substr($html, $split);
		} else {
			$prefix = $html;
		}

		$output = '';
		while ($this->selectors > 0 && !$this->failed) {
			if (!$this->filterSelector($prefix, $output)) { break; }
			$this->selectors--;
		}
		if (!$this->failed && $this->selectors === 0) {
			$output .= $prefix;
			$prefix = '';
		}
		$this->failed = $this->failed || strlen($prefix) + strlen($overlap) > self::MAX_BYTES;
		if (!$final && $boundary === false) {
			$this->pending = ($this->failed ? '' : $prefix).$overlap;
			return $output;
		}

		$this->complete = true;
		$this->pending = '';
		$suffix = $boundary === false ? '' : substr($html, $boundary + strlen($this->marker));
		if ($this->failed || $this->selectors !== 0 || ($this->marker !== '' && $boundary === false)) {
			return $output.$this->failure.$suffix;
		}
		return $output.$suffix;
	}

	/** Consume a complete selector without inspecting its potentially large suffix. */
	private function filterSelector(&$html, &$output)
	{
		$select = '~<select\b[^>]*\sid="massaction" name="massaction"[^>]*>(?:(?!<select\b).)*?</select>~s';
		$found = preg_match($select, substr($html, 0, self::MAX_BYTES), $match, PREG_OFFSET_CAPTURE);
		if ($found !== 1) { return false; }
		list($markup, $offset) = $match[0];
		$options = preg_replace('~<option value="createsubscription"(?:\s[^>]*)?>(?:(?!<option\b).)*?</option>~s', '', $markup);
		if (strpos($markup, $this->option) === false || $options === null
			|| preg_match('~<option\b[^>]*\svalue="createsubscription"~s', $options) !== 0) {
			$this->failed = true;
			return false;
		}
		$output .= substr($html, 0, $offset).$options;
		$html = substr($html, $offset + strlen($markup));
		return true;
	}
}

/** Member-list entry point for the technical selection assistant. */
if ($msmHookCompatible) {
class ActionsMemberSubscriptionMassaction extends CommonHookActions
{
	const ACTION = 'memberSubscriptionMassactionStart';
	/** @var DoliDB */
	public $db;
	private $massActionBuffer;

	/** @param DoliDB $db Database handler */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Append an option without replacing the core options.
	 * @param array $parameters Hook context
	 * @param mixed $object Hook object
	 * @param string $action Current action
	 * @param HookManager|null $hookmanager Hook manager
	 * @return int
	 */
	public function addMoreMassActions($parameters, &$object, &$action, $hookmanager = null)
	{
		global $user, $langs, $arrayofmassactions;
		$this->resprints = '';
		if (($parameters['currentcontext'] ?? '') !== 'memberlist' || !msmCanUse($user)) {
			return 0;
		}
		$langs->load('membersubscriptionmassaction@membersubscriptionmassaction');
		$escape = ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5;
		$label = htmlspecialchars($langs->transnoentities('MSMAction'), $escape, 'UTF-8');
		// Core's Select2 template decodes data-html again before rendering HTML.
		$select2Label = htmlspecialchars($label, $escape, 'UTF-8');
		$picto = img_picto('', 'payment', 'class="pictofixedwidth"');
		$openingTag = '<option value="'.self::ACTION
			.'" data-html="'.htmlspecialchars($picto.$select2Label, $escape, 'UTF-8').'">';
		$this->resprints = $openingTag.$label.'</option>';
		// Core has already suppressed its options on confirmation and nomassaction paths.
		if (msmReplaceCoreMassAction() && (!is_array($arrayofmassactions) || array_key_exists('createsubscription', $arrayofmassactions))) {
			if ($this->massActionBuffer && $this->massActionBuffer->active()) {
				$this->massActionBuffer->expectSelector();
			} else {
				$this->massActionBuffer = new MsmMemberListOptionBuffer($openingTag,
					'<div class="error">'.dol_escape_htmltag($langs->trans('MSMReplaceCoreRenderFailed')).'</div>');
			}
		}
		return 0;
	}

	/** Core has printed the selector and confirmation area before this hook. */
	public function printFieldPreListTitle($parameters, &$object, &$action, $hookmanager = null)
	{
		$this->resprints = '';
		if (($parameters['currentcontext'] ?? '') === 'memberlist' && $this->massActionBuffer) {
			$this->massActionBuffer->finish();
		}
		return 0;
	}

	/** Stop obsolete native requests before the member-list controller handles them. */
	public function doActions($parameters, &$object, &$action, $hookmanager = null)
	{
		global $user, $langs, $massaction;
		// The member list has already applied Core cancellation and the
		// confirmmassaction gate, using Core's GETPOST precedence.
		if (($parameters['currentcontext'] ?? '') === 'memberlist' && msmReplaceCoreMassAction() && msmCanUse($user)
			&& ($massaction === 'createsubscription'
				|| ($action === 'createsubscription_confirm' && GETPOST('confirm', 'alpha') === 'yes'))) {
			$langs->load('membersubscriptionmassaction@membersubscriptionmassaction');
			http_response_code(403);
			accessforbidden('MSMReplaceCoreRefused', 1, 1, 1);
		}
		return 0;
	}

	/**
	 * Dispatch only the confirmed member-list POST, before the core sends headers.
	 * @param array $parameters Hook parameters
	 * @param mixed $object Hook object
	 * @param string $action Current action
	 * @param HookManager|null $hookmanager Hook manager
	 * @return int
	 */
	public function doMassActions($parameters, &$object, &$action, $hookmanager = null)
	{
		global $user, $conf, $langs;
		if (($parameters['currentcontext'] ?? '') !== 'memberlist' || ($parameters['massaction'] ?? '') !== self::ACTION) {
			return 0;
		}
		$langs->load('membersubscriptionmassaction@membersubscriptionmassaction');
		if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !GETPOST('confirmmassaction', 'alpha', 2)
			|| !msmCanUse($user) || !msmValidCsrf($_POST['token'] ?? null, $_SESSION)) {
			accessforbidden();
		}
		try {
			$selection = $_POST['toselect'] ?? null;
			$limit = msmBatchLimit();
			if (is_array($selection) && ($count = count($selection)) > $limit) {
				// Report submitted elements before inspecting individual IDs or the hook selection.
				$notice = msmBatchNotice($_SESSION, $count, (int) $user->id, (int) $conf->entity, dol_now());
				header('Location: '.dol_buildpath('/membersubscriptionmassaction/subscription.php', 1).'?batchlimit='.$notice, true, 303);
				exit;
			}
			// Validate raw shape before integer normalization can hide malformed IDs.
			$ids = msmSelectionIds($selection, $limit);
			if ($ids !== msmSelectionIds($parameters['toselect'] ?? null, count($ids))) {
				throw new InvalidArgumentException('MSMInvalidSelection');
			}
			// Core may construct HookManager before DebugBar wraps the global driver.
			$handler = $GLOBALS['db'] ?? null;
			$databaseContext = new MsmDatabaseContext($handler);
			if ($this->db !== $handler && !$databaseContext->isFor($this->db)) {
				throw new RuntimeException('MSMSelectionUnavailable');
			}
			$databaseContext->requireCurrent();
			msmCheckMembers($databaseContext->driver(), $user, $ids);
			$databaseContext->requireCurrent();
			$token = msmCreateRun($_SESSION, $ids, (int) $user->id, (int) $conf->entity, dol_now());
		} catch (Exception $e) {
			$this->error = $langs->trans($e->getMessage() === 'MSMDebugBarDatabaseUnsupported' ? $e->getMessage() : 'MSMSelectionUnavailable');
			return -1;
		}
		header('Location: '.dol_buildpath('/membersubscriptionmassaction/subscription.php', 1).'?run='.$token, true, 303);
		exit;
	}
}
}
else {
	/** Disabled adapter: no inheritance or business effects on incompatible Cores. */
	class ActionsMemberSubscriptionMassaction
	{
		public $resprints = '';
		public $error = 'MSMCoreContractUnsupported';
		public $errors = array('MSMCoreContractUnsupported');
		public function __construct($db) {}
		public function addMoreMassActions($parameters, &$object, &$action, $hookmanager = null) { return 0; }
		public function doMassActions($parameters, &$object, &$action, $hookmanager = null)
		{
			return ($parameters['massaction'] ?? '') === 'memberSubscriptionMassactionStart' ? -1 : 0;
		}
	}
}
unset($msmHookCompatible);
