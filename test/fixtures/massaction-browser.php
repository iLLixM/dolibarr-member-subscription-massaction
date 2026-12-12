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
require DOL_DOCUMENT_ROOT.'/core/lib/functions.lib.php';
require DOL_DOCUMENT_ROOT.'/core/lib/ajax.lib.php';
require DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require dirname(__DIR__, 2).'/class/actions_membersubscriptionmassaction.class.php';
function restrictedArea(...$args) { throw new LogicException('Object access is outside the display fixture'); }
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
	'theme'=>'eldy', 'currency'=>'EUR', 'cache'=>array('nonce'=>'fixture'),
	'modules'=>array('member'=>true, 'membersubscriptionmassaction'=>true),
	'global'=>(object) array('MAIN_USE_JQUERY_MULTISELECT'=>'1', MSM_REPLACE_CORE_MASSACTION_SETTING=>$setting));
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
$iconCss = 'core-'.$version.'/htdocs/theme/common/fontawesome-5/css/all.min.css';
$coreHead = file_get_contents(DOL_DOCUMENT_ROOT.'/core/js/lib_head.js.php');
if (!preg_match('/^function htmlEntityDecodeJs\(inp\)\{.*?^\}/ms', $coreHead, $decoder)) { exit(65); }
echo '<!DOCTYPE html><html lang="en"><meta charset="UTF-8"><title>Mass-action fixture</title>';
echo '<style>.hideobject {display:none}</style><link rel="stylesheet" href="'.$assets.'/plugins/select2/dist/css/select2.min.css">';
echo '<link rel="stylesheet" href="'.$iconCss.'">';
echo '<script src="'.$assets.'/js/jquery.min.js"></script><script src="'.$assets.'/plugins/select2/dist/js/select2.full.min.js"></script>';
echo '<script>'.$decoder[0].'</script>';
echo '<body><form action="/adherents/list.php"><input type="checkbox" class="checkforselect">';
$form = new Form(null);
$arrayofmassactions = array('close'=>'Close', 'createsubscription'=>img_picto('', 'payment', 'class="pictofixedwidth"').'Native subscription');
echo $form->selectMassAction('', $arrayofmassactions);
$hookmanager->executeHooks('printFieldPreListTitle', array());
echo '</form><select name="other" id="other"><option value="createsubscription">Other selector</option></select>';
echo '<pre id="result">script did not execute</pre>';
?>
<script>
window.addEventListener('load', function () {
 setTimeout(async function () {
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
  let dropdown = null, selected = null, fontLoaded = false;
  if (select2) {
   jQuery(select).select2('open');
   const results = [...document.querySelectorAll('.select2-results__option')];
   await document.fonts.ready;
   dropdown = results.map(node => {
    const icon = node.querySelector('.pictofixedwidth');
    return {text:node.textContent, markup:icon?.outerHTML ?? null,
     glyph:icon ? getComputedStyle(icon, '::before').content : null,
     visible:!!icon && icon.getBoundingClientRect().width > 0};
   });
   fontLoaded = [...document.fonts].some(font => font.family === 'Font Awesome 5 Free' && font.weight === '900' && font.status === 'loaded');
   jQuery(select).select2('close');
   select.value = choices.some(([value]) => value === 'memberSubscriptionMassactionStart') ? 'memberSubscriptionMassactionStart' : 'createsubscription';
   select.dispatchEvent(new Event('change', {bubbles:true}));
   const current = document.querySelector('.select2-selection__rendered');
   selected = {text:current.textContent, icon:!!current.querySelector('.pictofixedwidth')};
  }
  box.click();
  document.querySelector('#result').textContent = JSON.stringify({choices,select2,before,after,cleared:!visible(),canSubmit,dropdown,selected,fontLoaded});
 }, 350);
});
</script>
</body></html>
