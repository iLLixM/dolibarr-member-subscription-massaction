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
		'doMassActions' => array(4, 3, array(1, 2)), 'doActions' => array(4, 3, array(1, 2)), '__construct' => array(1, 1, array())
	));
} catch (Throwable $e) { $msmHookCompatible = false; }
require_once __DIR__.'/../lib/membersubscriptionmassaction.lib.php';

/** Member-list entry point for the technical selection assistant. */
if ($msmHookCompatible) {
class ActionsMemberSubscriptionMassaction extends CommonHookActions
{
	const ACTION = 'memberSubscriptionMassactionStart';
	/** @var DoliDB */
	public $db;
	private $filteringMassAction = false;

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
		global $user, $langs;
		$this->resprints = '';
		if (($parameters['currentcontext'] ?? '') !== 'memberlist' || !msmCanUse($user)) {
			return 0;
		}
		$langs->load('membersubscriptionmassaction@membersubscriptionmassaction');
		$this->resprints = '<option value="'.self::ACTION.'">'.dol_escape_htmltag($langs->trans('MSMAction')).'</option>';
		if (msmReplaceCoreMassAction() && !$this->filteringMassAction) {
			// The hook can append options only. Filter the rendered select on the
			// server so the same options reach native, Select2 and scriptless views.
			$this->filteringMassAction = ob_start(static function ($html) {
				return preg_replace_callback('~(<select\b[^>]*\sid="massaction" name="massaction"[^>]*>)(.*?)(</select>)~s',
					static function ($select) {
						if (strpos($select[2], '<option value="'.self::ACTION.'">') === false) { return $select[0]; }
						$options = preg_replace('~<option value="createsubscription" [^>]*>.*?</option>~s', '', $select[2]);
						return $options === null ? $select[0] : $select[1].$options.$select[3];
					}, $html) ?? $html;
			});
		}
		return 0;
	}

	/** Stop obsolete native requests before the member-list controller handles them. */
	public function doActions($parameters, &$object, &$action, $hookmanager = null)
	{
		global $user, $langs;
		if (($parameters['currentcontext'] ?? '') === 'memberlist' && msmReplaceCoreMassAction() && msmCanUse($user)
			&& ($action === 'createsubscription_confirm' || GETPOST('action', 'aZ09') === 'createsubscription_confirm'
				|| GETPOST('massaction', 'alpha') === 'createsubscription')) {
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
