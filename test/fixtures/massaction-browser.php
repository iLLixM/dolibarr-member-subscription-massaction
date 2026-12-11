<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (PHP_SAPI !== 'cli' || $argc !== 7) { exit(64); }
$version = $argv[1];
$mode = $argv[2];
$setting = $argv[3];
$eligible = $argv[4] === 'eligible';
$locale = $argv[5];
define('DOL_VERSION', $version);
define('DOL_DOCUMENT_ROOT', $argv[6].'/core-'.$version.'/htdocs');
define('DOL_URL_ROOT', '');
require DOL_DOCUMENT_ROOT.'/core/lib/ajax.lib.php';
require DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require dirname(__DIR__, 2).'/class/actions_membersubscriptionmassaction.class.php';
function getDolGlobalString($key, $default = '') { return $key === 'MAIN_USE_JQUERY_MULTISELECT' ? '1' : $default; }
function getNonce() { return 'fixture'; }
function dol_escape_htmltag($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function dol_escape_js($value) { return addslashes($value); }
function getEntity($element) { return '1'; }
function restrictedArea(...$args) { return 1; }
function isModEnabled($module) { return true; }
$user = new class($eligible) {
	public $id = 1;
	public $socid = 0;
	private $eligible;
	public function __construct($eligible) { $this->eligible = $eligible; }
	public function hasRight($type, $permission, $sub = '') { return $permission !== 'cotisation' || $this->eligible; }
};
$langs = new class($locale) {
	private $labels = array();
	public function __construct($locale) {
		foreach (file(dirname(__DIR__, 2).'/langs/'.$locale.'/membersubscriptionmassaction.lang', FILE_IGNORE_NEW_LINES) as $line) {
			if (strpos($line, '=') !== false) { [$key,$value] = explode('=', $line, 2); $this->labels[$key] = $value; }
		}
	}
	public function trans($key) { return $this->labels[$key] ?? $key; }
	public function load($domain) {}
};
$conf = (object) array('use_javascript_ajax'=>$mode !== 'nojscss', 'dol_optimize_smallscreen'=>$mode === 'native',
	'global'=>(object) array(MSM_REPLACE_CORE_MASSACTION_SETTING=>$setting));
$hookmanager = new class {
	public $resPrint;
	private $extension;
	public function __construct() { $this->extension = new ActionsMemberSubscriptionMassaction(null); }
	public function executeHooks($method, $parameters) {
		$object = null;
		$action = '';
		$result = $this->extension->{$method}(array('currentcontext'=>'memberlist'), $object, $action);
		$this->resPrint = '<option value="thirdparty">Third party</option>'.$this->extension->resprints;
		return $result;
	}
};
$assets = 'core-'.$version.'/htdocs/includes/jquery';
echo '<!DOCTYPE html><html lang="en"><meta charset="UTF-8"><title>Mass-action fixture</title>';
echo '<style>.hideobject {display:none}</style><link rel="stylesheet" href="'.$assets.'/plugins/select2/dist/css/select2.min.css">';
echo '<script src="'.$assets.'/js/jquery.min.js"></script><script src="'.$assets.'/plugins/select2/dist/js/select2.full.min.js"></script>';
echo '<body><form action="/adherents/list.php"><input type="checkbox" class="checkforselect">';
$form = new Form(null);
echo $form->selectMassAction('', array('close'=>'Close', 'createsubscription'=>'Native subscription'));
$hookmanager->executeHooks('printFieldPreListTitle', array());
echo '</form><select name="other" id="other"><option value="createsubscription">Other selector</option></select>';
echo '<pre id="result">script did not execute</pre>';
?>
<script>
window.addEventListener('load', function () {
 setTimeout(function () {
  const box = document.querySelector('.checkforselect');
  const select = document.querySelector('#massaction');
  const button = document.querySelector('[name=confirmmassaction]');
  const choices = Array.from(select.options, o => [o.value,o.textContent]);
  const select2 = jQuery(select).hasClass('select2-hidden-accessible');
  const visible = () => (select2 ? document.querySelector('span.select2-selection') : select).getBoundingClientRect().width > 0;
  const before = visible();
  box.click();
  const after = visible();
  select.value='close';
  select.dispatchEvent(new Event('change', {bubbles:true}));
  const canSubmit = !button.disabled;
  let dropdown = null;
  if (select2) {
   jQuery(select).select2('open');
   dropdown = Array.from(document.querySelectorAll('.select2-results__option'), node=>node.textContent);
   jQuery(select).select2('close');
  }
  box.click();
  document.querySelector('#result').textContent = JSON.stringify({choices,select2,before,after,cleared:!visible(),canSubmit,dropdown});
 }, 350);
});
</script>
</body></html>
