<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require_once __DIR__.'/../fixtures/preview.php';
require_once __DIR__.'/../../class/invoiceprofile.class.php';
$before = $passed;
// F60-04: use the production label accessor and actual pinned Core PaymentTerm.
require_once DOL_DOCUMENT_ROOT.'/core/db/mysqli.class.php';
$termDb = new class extends DoliDBMysqli {
	public $result;
	public $deposit;
	public $baseLabel;
	public $translations = array();
	public $displayReads = array();
	public $queries = array();
	public function __construct() {}
	public function query($query, $usesavepoint = 0, $type = 'auto', $result_mode = 0)
	{
		if (preg_match("/^SELECT code, deposit_percent FROM test_c_payment_term WHERE rowid = 7 AND code = '(DEP30PCTDEL|CUSTOM_DEP)'$/D", $query, $parts)) {
			$this->displayReads[] = 'deposit';
			return $this->deposit === false ? false : (object) array('rows' => $this->deposit === null ? array()
				: array((object) array('code' => $parts[1], 'deposit_percent' => $this->deposit)));
		}
		if ($query === "SELECT ref, label FROM test_product WHERE rowid = 5 AND entity = 1 AND ref = 'P-5' AND tosell = 1") {
			$this->displayReads[] = 'base label';
			return (object) array('rows' => $this->baseLabel === null ? array()
				: array((object) array('ref' => 'P-5', 'label' => $this->baseLabel)));
		}
		if ($query === 'SELECT lang, label, description, note as other FROM test_product_lang WHERE fk_product = 5') {
			return (object) array('rows' => $this->translations);
		}
		verify(strpos($query, ' FROM test_c_payment_term as t WHERE t.rowid = 7') !== false,
			'F60-04 Core fetch queries the requested term');
		$this->queries[] = $query;
		return is_object($this->result) ? clone $this->result : $this->result;
	}
	public function escape($value) { return addslashes($value); }
	public function num_rows($resultset) { return count($resultset->rows); }
	public function fetch_object($resultset) { return array_shift($resultset->rows); }
	public function free($resultset = null) {}
	public function lasterror() { return 'Synthetic payment-term read failure'; }
};
$termProfile = new class($termDb) extends MsmInvoiceProfile {
	public $item;
	public function label() { return $this->paymentTermLabel(7); }
	protected function paymentTerm() { return 7; }
	protected function product($id, $user) { return $this->item; }
};
foreach (array(
	'query failure' => array(false, null),
	'no row' => array(null, null),
	'wrong ID' => array(array(8, 'RECEP', 'On receipt'), null),
	'empty code and label' => array(array(7, '', ''), null),
	'whitespace code without label' => array(array(7, " \t ", ''), null),
	'code with label' => array(array(7, 'RECEP', 'On receipt'), 'RECEP - On receipt'),
	'code without label' => array(array(7, 'RECEP', ''), 'RECEP'),
) as $case => [$fixture, $expected]) {
	$rows = array();
	if (is_array($fixture)) {
		[$id, $code, $label] = $fixture;
		$rows[] = (object) array('rowid' => $id, 'entity' => 1, 'code' => $code, 'libelle' => $label,
			'sortorder' => 1, 'active' => 1, 'libelle_facture' => '', 'type_cdr' => 0, 'nbjour' => 0, 'decalage' => 0);
	}
	$termDb->result = $fixture === false ? false : (object) array('rows' => $rows);
	if ($expected === null) {
		fails(array($termProfile, 'label'), $fixture === false ? 'MSMInvoicePreflightDatabaseError' : 'MSMInvoicePaymentTermUnsupported');
	} else {
		verify($termProfile->label() === $expected, 'F60-04 effective payment-term label: '.$case);
	}
}
verify(count($termDb->queries) === 7, 'F60-04 all seven cases reached the Core payment-term query');

class InvoiceProfileFixture extends MsmInvoiceProfile
{
	public $term = 1; public $rate = 0; public $item; public $useCoreVat = false;
	public $vatProduct;
	public $extraModelDir = null;
	protected function paymentTerm() { return $this->term; }
	protected function paymentTermLabel($id, ?array &$display = null) { return 'Synthetic term'; }
	protected function vat($product)
	{
		$this->vatProduct = $product;
		return $this->useCoreVat ? parent::vat($product) : $this->rate;
	}
	protected function product($id, $user) { return $this->item; }
	protected function modelDirectories()
	{
		$dirs = parent::modelDirectories();
		if ($this->extraModelDir !== null) { $dirs[] = $this->extraModelDir; }
		return $dirs;
	}
	protected function models($number, $pdf) { parent::models($number, $pdf); }
}
$conf->global = new stdClass(); $conf->entity = 1; $conf->currency = 'EUR';
$conf->modules = array('member' => 1, 'invoice' => 1, 'societe' => 1);
$user = new PreviewUser(); $mysoc = (object) array('country_id' => 1);
$member = (object) array('entity' => 1, 'socid' => 0, 'thirdparty' => null);
$profile = new InvoiceProfileFixture(null);
foreach (array('', 'none', 'bankdirect', 'bankviainvoice', 'invoiceonly') as $option) {
	$conf->global->ADHERENT_BANK_USE = $option;
	verify(msmInvoiceDefault($user) === ($option === 'invoiceonly'), 'invoiceonly default without bank');
}
$user->denied = array('societe.lire'); verify(!msmInvoiceDefault($user), 'default respects customer read rights'); $user->denied = array();
$conf->global->ADHERENT_BANK_USE = 'invoiceonly'; $conf->global->ADHERENT_DEFAULT_SENDINFOBYMAIL = 1; $conf->global->MAIN_USE_ADVANCED_PERMS = 1;
$user->denied = array('facture.invoice_advance.send');
verify(msmInvoiceDefault($user), 'invoiceonly default independent from configured mail and advanced send right');
fails(static function () use ($profile, $member, $user) { $profile->resolve($member, $user, true, true); }, 'NotEnoughPermissions');
verify($profile->resolve($member, $user, true, false)['term_label'] === 'Synthetic term', 'invoice without mail preserves confirmed payment term');
$user->denied = array(); unset($conf->global->ADHERENT_DEFAULT_SENDINFOBYMAIL, $conf->global->MAIN_USE_ADVANCED_PERMS);
$plan = $profile->resolve($member, $user, true, false);
verify($plan['quantity'] === 1 && $plan['price_base'] === 'TTC' && $plan['currency'] === 'EUR' && $plan['vat'] === 0.0 && $plan['term_label'] === 'Synthetic term', 'gross unit invoice plan with display metadata');
verify($plan['create_customer'] && $plan['customer_id'] === 0, 'explicit planned customer');
fails(static function () use ($profile, $member, $user) { $profile->resolve($member, $user, false, false); }, 'SubscriptionBulkThirdPartyMissing');
$member->socid = 4;
fails(static function () use ($profile, $member, $user) { $profile->resolve($member, $user, true, false); }, 'SubscriptionBulkThirdPartyMissing');
$member->thirdparty = (object) array('id' => 4, 'entity' => 1, 'multicurrency_code' => 'USD');
fails(static function () use ($profile, $member, $user) { $profile->resolve($member, $user, false, false); }, 'MSMInvoiceCurrencyUnsupported');
$member->thirdparty->multicurrency_code = 'EUR';
$old = $profile->resolve($member, $user, false, false);
$member->thirdparty->name = 'Changed';
verify($old !== $profile->resolve($member, $user, false, false), 'customer changes invalidate profile');
$configured = $profile->resolve($member, $user, false, false); $conf->global->ADHERENT_BANK_USE = 'bankdirect';
verify($configured !== $profile->resolve($member, $user, false, false), 'invoice setting changes invalidate profile'); unset($conf->global->ADHERENT_BANK_USE);
$profile->term = 0;
fails(static function () use ($profile, $member, $user) { $profile->resolve($member, $user, false, false); }, 'MSMInvoicePaymentTermUnsupported'); $profile->term = 1;
$profile->rate = '20*';
fails(static function () use ($profile, $member, $user) { $profile->resolve($member, $user, false, false); }, 'MSMInvoiceEffectiveVatUnsupported'); $profile->rate = 0;
$conf->global->FACTURE_ADDON_PDF = '../crabe';
fails(static function () use ($profile, $member, $user) { $profile->resolve($member, $user, false, false); }, 'MSMInvoicePdfModelUnsupported'); unset($conf->global->FACTURE_ADDON_PDF);
// F30-02: the order of the previously combined gates remains significant.
$checkProfile = static function () use ($profile, $member, $user) { return $profile->resolve($member, $user, false, false); };
$conf->currency = '';
$member->entity = 2;
fails($checkProfile, 'MSMInvoiceEntityUnsupported');
$member->entity = 1;
fails($checkProfile, 'MSMInvoiceCurrencyUnsupported');
$conf->currency = 'EUR';
$member->thirdparty->entity = 2;
$member->thirdparty->multicurrency_code = 'USD';
fails($checkProfile, 'MSMInvoiceEntityUnsupported');
$member->thirdparty->entity = 1;
fails($checkProfile, 'MSMInvoiceCurrencyUnsupported');
$member->thirdparty->multicurrency_code = 'EUR';
$conf->global->FACTURE_ADDON = 'missing_synthetic_number_model';
$conf->global->FACTURE_ADDON_PDF = '../sponge';
fails($checkProfile, 'MSMInvoicePdfModelUnsupported'); // Shape checks precede file lookup.
$conf->global->FACTURE_ADDON = '../number';
fails($checkProfile, 'MSMInvoiceNumberModelUnsupported');
unset($conf->global->FACTURE_ADDON, $conf->global->FACTURE_ADDON_PDF);

// Core model resolution also searches installed module model paths. This
// fixture overrides ONLY the directory list, not the production models() logic.
$extra = sys_get_temp_dir().'/msm-parity-models-'.bin2hex(random_bytes(6));
if (!mkdir($extra.'/doc', 0700, true)) { throw new RuntimeException('Cannot create custom model fixture'); }
try {
	file_put_contents($extra.'/mod_facture_custom.php', '<?php // valid installed numbering model');
	file_put_contents($extra.'/doc/pdf_custom.modules.php', '<?php // valid installed PDF model');
	$profile->extraModelDir = $extra;
	$conf->global->FACTURE_ADDON = 'mod_facture_custom';
	$conf->global->FACTURE_ADDON_PDF_0 = 'custom';
	$customPlan = $profile->resolve($member, $user, false, false);
	verify($customPlan['number_model']==='mod_facture_custom' && $customPlan['pdf_model']==='custom',
		'Core-parity installed custom numbering and PDF models admitted by normal model lookup');
	// F38-11: read-only effective Core numbering defaults and historical aliases.
	$default = version_compare(DOL_VERSION, '23.0.0', '>=') ? 'mod_facture_mars' : 'mod_facture_terre';
	foreach (array(
		array(null, $default),
		array('', $default),
		array('0', $default),
		array(0, $default),
		array('terre', $default),
		array('mercure', 'mod_facture_mercure'),
		array($default, $default)
	) as $numberCase) {
		if ($numberCase[0] === null) { unset($conf->global->FACTURE_ADDON); }
		else { $conf->global->FACTURE_ADDON = $numberCase[0]; }
		$resolved = $profile->resolve($member, $user, false, false);
		verify($resolved['number_model'] === $numberCase[1],
			'F38-11 Core effective numbering '.DOL_VERSION.' '.var_export($numberCase[0],true));
	}
	// F38-12: the snapshot must represent effective numbering identity, not
	// Core's mutable raw FACTURE_ADDON alias. No production settings mutation.
	foreach (array(null, '', '0', 0, 'terre', 'mercure') as $raw) {
		if ($raw === null) { unset($conf->global->FACTURE_ADDON); }
		else { $conf->global->FACTURE_ADDON = $raw; }
		$beforeRaw = getDolGlobalString('FACTURE_ADDON');
		$canonicalPlan = $profile->resolve($member,$user,false,false);
		verify($canonicalPlan['settings']['FACTURE_ADDON'] === $canonicalPlan['number_model'],
			'F38-12 canonical effective snapshot '.DOL_VERSION.' '.var_export($raw,true));
		verify(getDolGlobalString('FACTURE_ADDON') === $beforeRaw,
			'F38-12 read-only preview leaves raw Core global untouched '.var_export($raw,true));
		$conf->global->FACTURE_ADDON = $canonicalPlan['number_model'];
		$normalizedPlan = $profile->resolve($member,$user,false,false);
		verify($normalizedPlan === $canonicalPlan,
			'F38-12 Core normalized and legacy alias invoice plans identical '.var_export($raw,true));
		$conf->global->FACTURE_ADDON = 'mod_facture_custom';
		$changedPlan = $profile->resolve($member,$user,false,false);
		verify($changedPlan['number_model'] !== $canonicalPlan['number_model']
			&& $changedPlan['settings']['FACTURE_ADDON'] !== $canonicalPlan['settings']['FACTURE_ADDON'],
			'F38-12 actual effective numbering model change invalidates plan '.var_export($raw,true));
	}
	// F38-13: only the PHP-falsy zero string is a Core default. Numeric-
	// looking non-falsy model names still fail safe; do not broaden paths.
	foreach (array('00', '0.0', '../mod_facture_custom', 'missing_synthetic_number_model') as $badNumber) {
		$conf->global->FACTURE_ADDON = $badNumber;
		fails(static function()use($profile,$member,$user) { $profile->resolve($member,$user,false,false); },
			'MSMInvoiceNumberModelUnsupported');
	}
	$conf->global->FACTURE_ADDON = 'mod_facture_custom';
	$financePlan = $profile->resolve($member,$user,false,false);
	$conf->global->ADHERENT_BANK_USE = 'bankviainvoice';
	$financeChanged = $profile->resolve($member,$user,false,false);
	verify($financeChanged !== $financePlan
		&& $financeChanged['settings']['ADHERENT_BANK_USE'] !== $financePlan['settings']['ADHERENT_BANK_USE'],
		'F38-12 other financial setting remains confirmation-bound');
	unset($conf->global->ADHERENT_BANK_USE);
	// Exercise the PRODUCTION legacy lookup through Core's document roots,
	// not a test-only implementation of models().
	$oldFileRoots = $conf->file ?? null;
	$legacyRoot = $extra.'/legacy-document-root';
	$legacyModelDir = $legacyRoot.'/core/modules/facture/legacy';
	if (!mkdir($legacyModelDir, 0700, true)) { throw new RuntimeException('Cannot create legacy model fixture'); }
	file_put_contents($legacyModelDir.'/legacy.modules.php', '<?php // valid legacy Core numbering model');
	try {
		$conf->file = (object) array('dol_document_root'=>array($legacyRoot));
		$conf->global->FACTURE_ADDON = 'legacy';
		$legacyPlan = $profile->resolve($member, $user, false, false);
		verify($legacyPlan['number_model'] === 'legacy', 'F38-11 legacy model from Core document root admitted');
		foreach (array('../legacy','missing_synthetic_number_model') as $invalid) {
			$conf->global->FACTURE_ADDON = $invalid;
			fails(static function()use($profile,$member,$user) { $profile->resolve($member,$user,false,false); },
				'MSMInvoiceNumberModelUnsupported');
		}
	} finally {
		if ($oldFileRoots === null) { unset($conf->file); } else { $conf->file = $oldFileRoots; }
		@unlink($legacyModelDir.'/legacy.modules.php'); @rmdir($legacyModelDir);
		@rmdir($legacyRoot.'/core/modules/facture'); @rmdir($legacyRoot.'/core/modules');
		@rmdir($legacyRoot.'/core'); @rmdir($legacyRoot);
	}
	$conf->global->FACTURE_ADDON_PDF_0 = '../custom';
	fails(static function()use($profile,$member,$user) { $profile->resolve($member,$user,false,false); }, 'MSMInvoicePdfModelUnsupported');
} finally {
	$profile->extraModelDir = null;
	unset($conf->global->FACTURE_ADDON, $conf->global->FACTURE_ADDON_PDF_0);
	@unlink($extra.'/mod_facture_custom.php'); @unlink($extra.'/doc/pdf_custom.modules.php');
	@rmdir($extra.'/doc'); @rmdir($extra);
}
// F30-01: the neutral control must pass through the production invoice resolver.
$conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS = 1;
$profile->item = (object) array('type' => 1, 'ref' => 'SYN', 'label' => 'Synthetic service');
$resolve = static function () use ($profile, $member, $user) { return $profile->resolve($member, $user, false, false); };
$taxFields = array('localtax1_tx', 'localtax2_tx');
$plan = $resolve();
verify($plan['quantity'] === 1 && $plan['product'] === 1
	&& $plan['product_snapshot']['localtax1_tx'] === null && $plan['product_snapshot']['localtax2_tx'] === null,
	'F30-01 absent taxes admit otherwise valid product');
foreach ($taxFields as $field) {
	foreach (array(null, '', 0, 0.0, -0.0, '0', '0.0', '0.00', '0.000', '0.0000', '-0', '-0.0', '-0.00', '-0.000', '-0.0000') as $zero) {
		$profile->item->$field = $zero;
		verify($resolve()['product_snapshot'][$field] === $zero,
			'F30-01 admits and preserves '.$field.' '.var_export($zero, true));
	}
	foreach (array(1, 1.0, 0.0001, '0.0001', '5.0000', -1, -0.0001, '-0.0001', '1e-999',
		'0e0', '0.00x', '0 foo', ' 0', "0\n", '+0.0', '00.00', '.0', '0.', '0.00000', 'garbage',
		INF, -INF, NAN, true, false, array(), new stdClass()) as $invalid) {
		$profile->item->$field = $invalid;
		fails($resolve, 'MSMInvoiceProductLocalTaxUnsupported');
	}
	$profile->item->$field = null;
}
verify($resolve()['quantity'] === 1, 'F30-01 explicit NULL pair admitted');
$profile->item->localtax1_tx = '0.00';
$profile->item->localtax2_tx = '0.000';
$plan = $resolve();
verify($plan['product_snapshot']['localtax1_tx'] === '0.00'
	&& $plan['product_snapshot']['localtax2_tx'] === '0.000', 'F30-01 decimal zero pair admitted');
$profile->item->localtax1_tx = $profile->item->localtax2_tx = '0.0000';
verify($resolve()['quantity'] === 1, 'F30-01 database-default zero pair admitted');
foreach ($taxFields as $field) {
	$profile->item->$field = '5.0000';
	fails($resolve, 'MSMInvoiceProductLocalTaxUnsupported');
	$profile->item->$field = '0.0000';
}
foreach (array($mysoc, $member->thirdparty) as $party) {
	foreach (array('localtax1_assuj', 'localtax2_assuj') as $flag) {
		$party->$flag = 1;
		fails($resolve, 'MSMInvoiceLocalTaxLiabilityUnsupported');
		unset($party->$flag);
	}
}
$profile->item->packaging = 2;
$profile->item->localtax1_tx = '5.0000';
fails($resolve, 'MSMInvoicePackagingUnsupported');
unset($profile->item->packaging);
fails($resolve, 'MSMInvoiceProductLocalTaxUnsupported');
$profile->item->localtax1_tx = '0.0000';
$conf->modules['stock'] = 1;
$conf->global->STOCK_CALCULATE_ON_BILL = 1;
$mysoc->localtax1_assuj = 1;
fails($resolve, 'ErrorMassValidationNotAllowedWhenStockIncreaseOnAction');
unset($conf->modules['stock'], $conf->global->STOCK_CALCULATE_ON_BILL);
fails($resolve, 'MSMInvoiceLocalTaxLiabilityUnsupported');
unset($mysoc->localtax1_assuj);
verify($resolve()['quantity'] === 1, 'F30-02 valid zero profile remains usable after removing blockers');
unset($conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS);
foreach (array('processing', 'done') as $phase) {
	$old = array('format' => 3, 'phase' => $phase, 'revision' => 7, 'options' => array('invoice' => false));
	verify(msmUpgradePreview($old) === $old, 'consumed old state never reopened');
}
$old['phase'] = 'confirm'; $new = msmUpgradePreview($old);
verify($new['phase'] === 'preview' && $new['revision'] === 8 && !$new['options']['invoice'], 'old confirmation needs fresh consent');
verify(msmUpgradePreview($new) === $new, 'format migration idempotent');
$conf->global->SOCIETE_DISABLE_PROSPECTSCUSTOMERS = 0;
$initial = $profile->resolve($member, $user, false, false);
$conf->global->SOCIETE_DISABLE_PROSPECTSCUSTOMERS = 1;
$changed = $profile->resolve($member, $user, false, false);
verify($initial !== $changed && $changed['settings']['SOCIETE_DISABLE_PROSPECTSCUSTOMERS'] === '1', 'customer classification configuration invalidates confirmed profile');
// C1-02/03: no application bootstrap; actual profile and pinned Core VAT function.
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
$conf->global = new stdClass(); $profile->useCoreVat = true;
$conf->cache['country_code_in_EEC'] = array('DE'); // Synthetic country cache, no dictionary connection.
$mysoc = new Societe(new PreviewDatabase()); $mysoc->country_id = 1; $mysoc->country_code = 'DE';
$mysoc->tva_assuj = 0; $mysoc->tva_intra = ''; $mysoc->state_id = 0;
$hookmanager = new class { public function executeHooks(...$args) { return 0; } };
foreach (array('0', 'defaultforfoundationcountry', '7') as $setting) {
	$conf->global->ADHERENT_VAT_FOR_SUBSCRIPTIONS = $setting;
	if ($setting === '7') {
		fails(static function () use ($profile, $member, $user) { $profile->resolve($member, $user, false, false); }, 'MSMInvoiceVatIdUnsupported');
	} else {
		verify($profile->resolve($member, $user, false, false)['vat'] === 0.0, 'Core VAT policy '.DOL_VERSION.' '.$setting);
	}
}
// PR6-01: strict supported literals; malformed IDs must execute the real rejection.
foreach (array(null, '', '0', 'defaultforfoundationcountry') as $setting) {
	if ($setting === null) { unset($conf->global->ADHERENT_VAT_FOR_SUBSCRIPTIONS); }
	else { $conf->global->ADHERENT_VAT_FOR_SUBSCRIPTIONS = $setting; }
	verify($profile->resolve($member, $user, false, false)['vat'] === 0.0, 'PR6 supported VAT literal '.var_export($setting, true));
}
foreach (array('7', 'garbage', '00') as $setting) {
	$conf->global->ADHERENT_VAT_FOR_SUBSCRIPTIONS = $setting;
	fails(static function () use ($profile, $member, $user) { $profile->resolve($member, $user, false, false); }, 'MSMInvoiceVatIdUnsupported');
}
// Both cores delegate to Core VAT; only V24 invokes the VAT hook (V22 returns zero early).
$conf->global->ADHERENT_VAT_FOR_SUBSCRIPTIONS = 'defaultforfoundationcountry';
$coreHasVatHook = strpos(file_get_contents(DOL_DOCUMENT_ROOT.'/core/lib/functions.lib.php'), "executeHooks('get_default_tva'") !== false;
$hookmanager = new class {
	public $resArray = array('vatvalue' => 19, 'vatrule' => 'Synthetic override');
	public function executeHooks(...$args) { return 1; }
};
verify($profile->resolve($member, $user, false, false)['vat'] === ($coreHasVatHook ? 19.0 : 0.0), 'foundation-country preserves Core VAT result');
$conf->global->ADHERENT_VAT_FOR_SUBSCRIPTIONS = '0';
verify($profile->resolve($member, $user, false, false)['vat'] === 0.0, 'zero configuration does not call Core VAT');
// Issue #68: use the production plan and real supported VAT paths.
foreach (array('0', 'defaultforfoundationcountry') as $vatPolicy) {
	$conf->global->ADHERENT_VAT_FOR_SUBSCRIPTIONS = $vatPolicy;
	unset($conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS);
	$emptyPlan = $profile->resolve($member, $user, false, false);
	foreach (array(null, '', '0', '-1') as $raw) {
		if ($raw === null) { unset($conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS); }
		else { $conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS = $raw; }
		$plan = $profile->resolve($member, $user, false, false);
		verify($plan['product'] === 0 && $plan['type'] === 1 && $plan['quantity'] === 1 && $plan['price_base'] === 'TTC'
			&& $plan['product_snapshot']['id'] === null && $plan['vat'] === $emptyPlan['vat'] && $profile->vatProduct === 0
			&& $plan['settings']['ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS'] === (string) $raw
			&& getDolGlobalString('ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS') === (string) $raw,
			'Issue #68 no-product invoice preserves the raw setting and uses effective ID zero with VAT '.$vatPolicy.' '.var_export($raw, true));
	}
}
$maxProduct = (string) PHP_INT_MAX;
foreach (array(array('9', 9), array('0009', 9), array('0'.$maxProduct, PHP_INT_MAX)) as [$raw, $expected]) {
	$conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS = $raw;
	verify(MsmInvoiceProfile::configuredProductId() === $expected, 'Issue #68 positive decimal product ID');
}
foreach (array('00', '-0', '-01', '-2', '+9', '9.0', '9e0', '9x', ' 9', "9\n", $maxProduct.'0', substr($maxProduct, 0, -1).'8') as $raw) {
	$conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS = $raw;
	fails(array('MsmInvoiceProfile', 'configuredProductId'), 'MSMProductUnavailable');
}
$conf->global = new stdClass();
$expectedModel = is_readable(DOL_DOCUMENT_ROOT.'/core/modules/facture/doc/pdf_crabe.modules.php') ? 'crabe' : 'sponge';
verify($profile->resolve($member, $user, false, false)['pdf_model'] === $expectedModel, 'empty PDF configuration pinned fallback');
$conf->global->FACTURE_ADDON_PDF = 'sponge';
verify($profile->resolve($member, $user, false, false)['pdf_model'] === 'sponge', 'explicit PDF model precedes fallback');
$conf->global->FACTURE_ADDON_PDF_0 = 'sponge'; $conf->global->FACTURE_ADDON_PDF = 'missing_synthetic_model';
verify($profile->resolve($member, $user, false, false)['pdf_model'] === 'sponge', 'type PDF model precedes general model');
foreach (array('../sponge', 'missing_synthetic_model') as $model) {
	$conf->global->FACTURE_ADDON_PDF_0 = $model; $conf->global->FACTURE_ADDON_PDF = 'sponge';
	fails(static function () use ($profile, $member, $user) { $profile->resolve($member, $user, false, false); }, 'MSMInvoicePdfModelUnsupported');
}
$conf->global = new stdClass();
class ConfiguredInvoicePreview extends PreviewFixtureService
{
	public $profile;
	protected function invoiceProfile() { return $this->profile; }
}
$db = new PreviewDatabase(); $synthetic = new PreviewMember();
$preview = new ConfiguredInvoicePreview($db, $synthetic); $preview->profile = $profile;
$preview->type = (object) array('duration' => '1y', 'label' => 'Synthetic type', 'amount' => '12', 'status' => 1, 'subscription' => 1);
$start = stamp('2030-01-01');
$conf->global->ADHERENT_VAT_FOR_SUBSCRIPTIONS = '0';
$confirmed = $preview->previewSubscriptionWithOptions($user, $start, true, false, null, true);
verify(!$confirmed['errors'] && isset($confirmed['invoice']), 'VAT original invoice preview valid');
foreach (array('defaultforfoundationcountry', '7') as $setting) {
	$conf->global->ADHERENT_VAT_FOR_SUBSCRIPTIONS = $setting;
	$changed = $preview->previewSubscriptionWithOptions($user, $start, true, false, null, true);
	verify($changed['fingerprint'] !== $confirmed['fingerprint'], 'VAT configuration invalidates confirmation '.$setting);
	if ($setting === '7') {
		verify(in_array('MSMInvoiceVatIdUnsupported', $changed['errors'], true) === true, 'VAT ID localized preflight error on all admitted versions');
		$without = $preview->previewSubscriptionWithOptions($user, $start, false, false);
		verify(!$without['errors'] && !isset($without['invoice']), 'VAT ID does not block subscription-only preview');
	}
}

// F30-02: carry only allowlisted keys through preview and the confirmation renderer.
require_once __DIR__.'/../../lib/booking_renderer.lib.php';
$conf->global = (object) array('MAIN_MAX_DECIMALS_UNIT' => 2, 'MAIN_MAX_DECIMALS_TOT' => 2, 'MAIN_MAX_DECIMALS_SHOWN' => 2);
$diagnosticKeys = array(
	'MSMInvoiceEntityUnsupported', 'MSMInvoiceCurrencyUnsupported',
	'MSMInvoiceLocalTaxLiabilityUnsupported', 'MSMInvoiceProductLocalTaxUnsupported',
	'MSMInvoicePackagingUnsupported', 'MSMInvoiceEffectiveVatUnsupported',
	'MSMInvoicePaymentTermUnsupported', 'MSMInvoiceNumberModelUnsupported', 'MSMInvoicePdfModelUnsupported'
);
$sensitive = 'internal SQL witness <credential:synthetic-private>';
$fixture = new class {
	public $error;
	public function resolve(...$args) { throw new RuntimeException($this->error); }
};
$preview->profile = $fixture;
$originalTranslations = $langs->tab_translate;
try {
	foreach (array('de_DE', 'en_US', 'fr_FR') as $language) {
		$file = dirname(__DIR__, 2).'/langs/'.$language.'/membersubscriptionmassaction.lang';
		$translations = array();
		foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
			if (preg_match('/^([A-Za-z0-9_]+)=(.+)$/D', $line, $parts)) { $translations[$parts[1]] = $parts[2]; }
		}
		foreach (array_merge($diagnosticKeys, array('MSMInvoiceProfileUnsupported')) as $key) {
			verify(isset($translations[$key]) && trim($translations[$key]) !== '', 'F30-02 translation '.$language.' '.$key);
		}
		$langs->tab_translate = $translations + $originalTranslations;
		foreach (array_merge($diagnosticKeys, array($sensitive)) as $error) {
			$fixture->error = $error;
			$expectedKey = $error === $sensitive ? 'MSMInvoiceProfileUnsupported' : $error;
			$row = $preview->previewSubscriptionWithOptions($user, $start, true, false, null, true, 'Synthetic <label>');
			verify($row['status'] === 'error' && $row['errors'] === array($expectedKey) && !isset($row['invoice']),
				'F30-02 preview maps blocking diagnostic '.$language.' '.$expectedKey);
			$state = array('phase' => 'confirm', 'revision' => 1, 'ids' => array(1), 'common' => '',
				'options' => array('invoice' => true, 'sendmail' => false, 'autocreate' => true, 'description' => ''),
				'rows' => array(1 => $row));
			foreach (array(msmRenderPreview($state, str_repeat('a', 32)), msmRenderBooking($state, str_repeat('a', 32))) as $html) {
				verify(strpos($html, dol_escape_htmltag($translations[$expectedKey])) !== false
					&& strpos($html, 'synthetic-private') === false && strpos($html, 'Synthetic <label>') === false,
					'F30-02 translated safe diagnostic in preview or confirmation '.$language.' '.$expectedKey);
			}
		}
	}
} finally {
	$langs->tab_translate = $originalTranslations;
}

// Issue #87: native Core term lookup followed only on demand by the scoped UI read.
$conf->global->ADHERENT_VAT_FOR_SUBSCRIPTIONS = '0';
$preview->profile = $termProfile;
$uiLangs = $langs;
$langs = new Translate(DOL_DOCUMENT_ROOT, $conf); $langs->setDefaultLang('en_US');
$langs->load('bills');
$langs->tab_translate['MSMInvoicePlanDetails'] = '%s | %s | %s | %s | %s';
$setTerm = static function ($code, $label) use ($termDb) {
	$termDb->result = (object) array('rows' => array((object) array(
		'rowid' => 7, 'entity' => 1, 'code' => $code, 'libelle' => $label, 'sortorder' => 1, 'active' => 1,
		'libelle_facture' => '', 'type_cdr' => 0, 'nbjour' => 0, 'decalage' => 0)));
};
$setTerm('DEP30PCTDEL', 'Dictionary display');
$termDb->deposit = '23.75';
$display = array();
$canonical = $preview->previewSubscriptionWithOptions($user, $start, true, false, null, true, 'Confirmed fee', $display);
verify(!$canonical['errors'] && $display === array('term' => array(
	'id' => 7, 'code' => 'DEP30PCTDEL', 'label' => 'Dictionary display', 'deposit' => '23.75')),
	'LOC-01 exact-ID term and configured deposit projection');
verify($termDb->displayReads === array('deposit'), 'LOC-01 one auxiliary read for dynamic term');
$termDb->deposit = '41';
$display = array();
$updated = $preview->previewSubscriptionWithOptions($user, $start, true, false, null, true, 'Confirmed fee', $display);
verify($canonical === $updated && $display['term']['deposit'] === '41', 'LOC display-only change preserves full preview row, invoice plan and fingerprint');
$termDb->displayReads = array();
$revalidated = $preview->previewSubscriptionWithOptions($user, $start, true, false, null, true, 'Confirmed fee');
verify($revalidated === $canonical && $termDb->displayReads === array(), 'LOC booking revalidation call shape performs no auxiliary read');
foreach (array(null, false, 'auto', '101', '100.0000000000000000001', '1e1', '-1', '') as $invalid) {
	$termDb->deposit = $invalid;
	$preview->previewSubscriptionWithOptions($user, $start, true, false, null, true, 'Confirmed fee', $display);
	verify($display['term']['deposit'] === null && strpos(msmInvoicePlanDetails($canonical, $display), 'DEP30PCTDEL (#7)') !== false,
		'LOC-01 missing/invalid deposit shows only term code and ID');
}
foreach (array(
	array('__DEPOSIT_PERCENT__% deposit', '27.5', 'CUSTOM_DEP - 27.5% deposit', true),
	array('__DEPOSIT_PERCENT__% deposit', '0', 'CUSTOM_DEP - 0% deposit', true),
	array('__DEPOSIT_PERCENT__% deposit', '100', 'CUSTOM_DEP - 100% deposit', true),
	array('__DEPOSIT_PERCENT__% deposit', null, 'CUSTOM_DEP', true),
	array('__DEPOSIT_PERCENT__% deposit', '100.0000000000000000001', 'CUSTOM_DEP', true),
	array('30% deposit & <custom>', '27.5', 'CUSTOM_DEP - 30% deposit & <custom>', false)
) as [$label, $percentage, $expected, $read]) {
	$setTerm('CUSTOM_DEP', $label);
	$termDb->deposit = $percentage; $termDb->displayReads = array();
	$display = array();
	$row = $preview->previewSubscriptionWithOptions($user, $start, true, false, null, true, 'Confirmed fee', $display);
	$html = msmInvoicePlanDetails($row, $display);
	verify($row['invoice']['term_label'] === 'CUSTOM_DEP - '.$label
		&& $termDb->displayReads === ($read ? array('deposit') : array())
		&& strpos($html, dol_escape_htmltag($expected.' (#7)')) !== false
		&& strpos($html, '__DEPOSIT_PERCENT__') === false && strpos($html, '<custom>') === false,
		'F91-02 custom effective label, exact deposit and escaped fallback');
	$langs->tab_translate['PaymentConditionCUSTOM_DEP'] = '   ';
	verify(msmInvoicePlanDetails($row, $display) === $html, 'F91-02 empty native translation uses dictionary label');
	unset($langs->tab_translate['PaymentConditionCUSTOM_DEP']);
}
$setTerm('30D', 'Changed dictionary value');
$changed = $preview->previewSubscriptionWithOptions($user, $start, true, false, null, true, 'Confirmed fee');
verify($changed['fingerprint'] !== $canonical['fingerprint'], 'LOC real payment term data remains confirmation-bound');
$setTerm('DEP30PCTDEL', 'Dictionary display');
$changed = $preview->previewSubscriptionWithOptions($user, $start, true, false, null, true, 'Changed confirmed fee');
verify($changed['fingerprint'] !== $canonical['fingerprint'], 'LOC real description remains confirmation-bound');
$termDb->displayReads = array();
$display = array();
$withoutInvoice = $preview->previewSubscriptionWithOptions($user, $start, false, false, null, false, 'Confirmed fee', $display);
verify(!$withoutInvoice['errors'] && $display === array() && $termDb->displayReads === array(), 'LOC contribution-only skips new reads and projection');

// Use Core's actual multilang reader to distinguish the effective UI label from the base.
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
$termDb->translations = array(
	(object) array('lang' => 'en_US', 'label' => 'UI <service>', 'description' => 'UI description', 'other' => ''),
	(object) array('lang' => 'fr_FR', 'label' => 'Service client', 'description' => 'French description', 'other' => ''),
	(object) array('lang' => 'de_DE', 'label' => '', 'description' => '', 'other' => ''),
);
$termDb->baseLabel = 'Base label';
$item = new Product($termDb);
$item->id = 5; $item->entity = 1; $item->ref = 'P-5'; $item->status = 1;
$item->label = $termDb->baseLabel; $item->description = 'Base description';
$item->type = 1; $item->packaging = 0; $item->localtax1_tx = 0; $item->localtax2_tx = 0;
$termProfile->item = $item;
$conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS = '5';
$setTerm('RECEP', 'Dictionary display');
$member->thirdparty->default_lang = 'fr_FR';
$display = array();
$termProfile->resolve($member, $user, false, false, $display);
verify($display['product']['label'] === 'Base label' && $termDb->displayReads === array(),
	'LOC-02 disabled multilingual mode uses original label without reads');
$conf->global->MAIN_MULTILANGS = 1;
verify($item->getMultiLangs() === 1 && $item->label === 'UI <service>' && $item->description === 'UI description',
	'LOC-02 actual Core multilang mutates effective UI label and description');
foreach (array(
	array(false, 'fr_FR', false, 'UI <service>', array()),
	array(true, 'fr_FR', false, 'Service client', array()),
	array(true, '', false, 'UI <service>', array()),
	array(true, 'fr_FR', true, 'UI <service>', array()),
	array(true, 'de_DE', false, 'Base label', array('base label')),
	array(true, 'es_ES', false, 'Base label', array('base label')),
) as [$preferCustomer, $language, $planned, $expected, $reads]) {
	$target = $planned ? (object) array('entity' => 1, 'socid' => 0, 'thirdparty' => null) : $member;
	$member->thirdparty->default_lang = $language;
	$conf->global->PRODUIT_TEXTS_IN_THIRDPARTY_LANGUAGE = (int) $preferCustomer;
	$termDb->displayReads = array();
	$display = array();
	$canonical = $termProfile->resolve($target, $user, $planned, false);
	$localized = $termProfile->resolve($target, $user, $planned, false, $display);
	verify($display['product'] === array('id' => 5, 'ref' => 'P-5', 'locale' => 'en_US', 'label' => $expected)
		&& $termDb->displayReads === $reads, 'LOC-02 exact locale or base fallback '.$language.' '.(int) $planned);
	verify($canonical === $localized && $item->label === 'UI <service>' && $item->description === 'UI description',
		'LOC-02 canonical business snapshot and Core product remain identical');
}
$termDb->baseLabel = null;
$termProfile->resolve($member, $user, false, false, $display);
verify($display['product']['label'] === '', 'LOC-02 unavailable base uses reference and ID only');
unset($item->multilangs['en_US']);
$item->label = 'Original label still present';
$termDb->displayReads = array();
$termProfile->resolve($member, $user, false, false, $display);
verify($display['product']['label'] === 'Original label still present' && $termDb->displayReads === array(),
	'LOC-02 absent UI translation leaves the base label available without another query');
$langs = $uiLangs;
unset($conf->global->MAIN_MULTILANGS, $conf->global->PRODUIT_TEXTS_IN_THIRDPARTY_LANGUAGE, $conf->global->ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS);

// Exercise the actual internal Core price hook independently of the profile policy.
require_once DOL_DOCUMENT_ROOT.'/core/lib/price.lib.php';
$hookmanager = new class {
	public $calls = array(); public $resArray = array();
	public function executeHooks($name, ...$args) { $this->calls[] = $name; return 0; }
};
$totals = calcul_price_total(1, 120, 0, 0, 0, 0, 0, 'TTC', 0, 1, null, array(0, 0, 0, 0));
verify(abs($totals[2] - 120) < 0.00000001, 'actual Core unit TTC calculation');
$coreHasPriceHook = strpos(file_get_contents(DOL_DOCUMENT_ROOT.'/core/lib/price.lib.php'), "executeHooks('calcul_price_total'") !== false;
verify(in_array('calcul_price_total', $hookmanager->calls, true) === $coreHasPriceHook, 'actual Core price hook boundary');
if ($coreHasPriceHook) {
	$hookmanager = new class {
		public $resArray = array();
		public function executeHooks($name, $parameters, ...$args) {
			if ($name !== 'calcul_price_total') { return 0; }
			$this->resArray['result'] = $parameters['result']; $this->resArray['result'][2] = 121;
			return 1;
		}
	};
	$totals = calcul_price_total(1, 120, 0, 0, 0, 0, 0, 'TTC', 0, 1, null, array(0, 0, 0, 0));
	verify($totals[2] === 121, 'actual Core price hook override is observable');
}
echo ($passed - $before)." invoice profile assertions passed (synthetic; no database).\n";
