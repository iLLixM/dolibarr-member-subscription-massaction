<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require_once __DIR__.'/corecompatibility.class.php';
/** Read-only invoice plan. Only server-derived values may enter confirmation. */
class MsmInvoiceProfile
{
	protected $db;
	public function __construct($db) { $this->db = $db; }
	public static function configuredProductId(): int
	{
		$raw = getDolGlobalString('ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS');
		if (in_array($raw, array('', '0', '-1'), true)) { return 0; }
		// Compare decimal strings before converting to a native integer.
		$digits = ltrim($raw, '0');
		$max = (string) PHP_INT_MAX;
		if (!preg_match('/\A[0-9]+\z/', $raw) || $digits === '' || strlen($digits) > strlen($max)
			|| (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
			throw new RuntimeException('MSMProductUnavailable');
		}
		return (int) $digits;
	}
	/** Preserve technical failures from the native calls before applying business checks. */
	private static function readInvoiceData(callable $read)
	{
		try {
			$result = $read();
		} catch (MsmDatabaseContextChanged $e) {
			throw $e;
		} catch (Throwable $e) {
			throw new RuntimeException('MSMInvoicePreflightDatabaseError', 0, $e);
		}
		if ($result < 0) { throw new RuntimeException('MSMInvoicePreflightDatabaseError'); }
		return $result;
	}

	/** Return null for an unavailable product under Core's normal access contract. */
	public static function usableProduct($db, $id, $user)
	{
		require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
		$product = new Product($db);
		$fetched = self::readInvoiceData(static function () use ($product, $id) { return $product->fetch($id); });
		if ($fetched === 0 || $product->status != 1
			|| !(isModEnabled('product') || isModEnabled('service'))
			|| !in_array((int) $product->entity, array_map('intval', explode(',', getEntity('product'))), true)) { return null; }
		$allowed = self::readInvoiceData(static function () use ($user, $product) {
			return checkUserAccessToObject($user, array('produit', 'service'), $product, 'product');
		});
		return $allowed ? $product : null;
	}
	protected function product($id, $user)
	{
		$product = self::usableProduct($this->db, $id, $user);
		if ($product === null) { throw new RuntimeException('MSMProductUnavailable'); }
		return $product;
	}
	protected function paymentTerm()
	{
		require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/paymentterm.class.php';
		$term = new PaymentTerm($this->db);
		return (int) self::readInvoiceData(array($term, 'getDefaultId'));
	}
	protected function paymentTermLabel($id, ?array &$display = null)
	{
		require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/paymentterm.class.php';
		$term = new PaymentTerm($this->db);
		$fetched = self::readInvoiceData(static function () use ($term, $id) { return $term->fetch($id); });
		// Core PaymentTerm::fetch() can return 1 for an empty result.
		if ($fetched === 0 || (int) $term->id !== (int) $id) { throw new RuntimeException('MSMInvoicePaymentTermUnsupported'); }
		$label = trim((string) $term->code.((string) $term->libelle !== '' ? ' - '.$term->libelle : ''));
		if ($label === '') { throw new RuntimeException('MSMInvoicePaymentTermUnsupported'); }
		if ($display !== null) {
			$display = array('id' => (int) $term->id, 'code' => (string) $term->code, 'label' => (string) $term->libelle);
		}
		return $label;
	}
	public static function paymentTermDisplayLabel($code, $dictionaryLabel)
	{
		global $langs;
		if ($code === '') { return $dictionaryLabel; }
		$key = 'PaymentCondition'.$code;
		$translated = $langs->transnoentities($key);
		return $translated !== $key && trim($translated) !== '' ? $translated : $dictionaryLabel;
	}

	private function fetchDisplayRow($sql, ?MsmDatabaseContext $context)
	{
		if ($context !== null) { $context->requireCurrent(); }
		$result = $this->db->query($sql);
		try {
			if ($context !== null) { $context->requireCurrent(); }
			return $result ? $this->db->fetch_object($result) : null;
		} finally {
			if ($result) { $this->db->free($result); }
		}
	}

	/** An auxiliary UI read uses only an already admitted driver and object identity. */
	private function displayRow($columns, $table, $where, ?MsmDatabaseContext $context)
	{
		$schemaColumn = $context !== null ? $context->databaseColumn() : '';
		$row = null;
		try {
			$row = $this->fetchDisplayRow('SELECT '.$columns.$schemaColumn
				.' FROM '.$this->db->prefix().$table.' WHERE '.$where, $context);
		} finally {
			if ($context !== null) {
				$context->requireCurrent();
				$evidence = $row;
				try {
					if (!$row && $schemaColumn !== '') {
						$evidence = $this->fetchDisplayRow('SELECT DATABASE() AS msm_schema', $context);
					}
				} finally {
					$context->requireDatabase($evidence);
				}
			}
		}
		return $row;
	}

	private function paymentTermDeposit(array $term, ?MsmDatabaseContext $context)
	{
		$row = $this->displayRow('code, deposit_percent', 'c_payment_term',
			'rowid = '.$term['id']." AND code = '".$this->db->escape($term['code'])."'", $context);
		$value = is_string($row->deposit_percent ?? null) ? trim($row->deposit_percent) : '';
		// Compare the stored decimal exactly, including values close to 100.
		return ($row->code ?? null) === $term['code']
			&& preg_match('/\A0*(?:[0-9]{1,2}(?:\.[0-9]+)?|100(?:\.0+)?)\z/', $value) ? $value : null;
	}

	private function productDisplay($product, $customer, $locale, ?MsmDatabaseContext $context)
	{
		$label = (string) $product->label;
		if (getDolGlobalInt('MAIN_MULTILANGS')) {
			$selected = getDolGlobalInt('PRODUIT_TEXTS_IN_THIRDPARTY_LANGUAGE') && !empty($customer->default_lang)
				? $customer->default_lang : $locale;
			$translations = (array) $product->multilangs;
			$translated = (string) ($translations[$selected]['label'] ?? '');
			if (trim($translated) !== '') {
				$label = $translated;
			} elseif (array_key_exists($locale, $translations)) {
				// Core replaced label for the UI locale. Read only the original label
				// of the already authorized, sellable product in its admitted entity.
				$row = $this->displayRow('ref, label', 'product', 'rowid = '.((int) $product->id)
					.' AND entity = '.((int) $product->entity)." AND ref = '".$this->db->escape($product->ref)."' AND tosell = 1", $context);
				$label = ($row->ref ?? null) === $product->ref ? (string) $row->label : '';
			}
		}
		return array('id' => (int) $product->id, 'ref' => (string) $product->ref, 'locale' => $locale, 'label' => $label);
	}
	protected function vat($product)
	{
		global $mysoc;
		return getDolGlobalString('ADHERENT_VAT_FOR_SUBSCRIPTIONS') === 'defaultforfoundationcountry' ? get_default_tva($mysoc, $mysoc, $product) : 0;
	}
	/** Use Dolibarr's normal model search roots, including installed modules.
	 * Keep strict model-name shape so confirmed values cannot supply paths.
	 * This checks configured model availability, NOT PHP source identity.
	 */
	protected function modelDirectories()
	{
		global $conf;
		// The installed Core directory does not need dol_buildpath() (which
		// relies on fully bootstrapped $conf->file even in offline fixtures).
		// Resolve optional module roots exactly through Dolibarr's resolver.
		$result = array(DOL_DOCUMENT_ROOT.'/core/modules/facture/');
		foreach ((array) ($conf->modules_parts['models'] ?? array()) as $relative) {
			if (!is_string($relative) || $relative === '' || $relative === '/') { continue; }
			$result[] = dol_buildpath($relative.'core/modules/facture/', 0);
		}
		return $result;
	}
	/** Resolve the effective invoice numbering choice without invoking Core DML.
	 * V22 defaults to terre; V23+ defaults to mars. Core also maps the
	 * historical terre/mercure aliases before including the model.
	 */
	protected function numberModel()
	{
		$number = getDolGlobalString('FACTURE_ADDON');
		// F38-13: Core uses a falsy check, so string '0' (also integer 0
		// after getDolGlobalString()) selects the version-specific default.
		// Do not normalize other invalid names such as '00' or '0.0'.
		if (!$number || $number === 'terre') {
			return version_compare(DOL_VERSION, '23.0.0', '>=') ? 'mod_facture_mars' : 'mod_facture_terre';
		}
		if ($number === 'mercure') { return 'mod_facture_mercure'; }
		return $number;
	}
	/** Legacy Core numbering models resolve through dol_document_root.
	 * This is availability checking only, not PHP source qualification.
	 */
	protected function legacyNumberModelDirectories()
	{
		global $conf;
		$result = array();
		foreach ((array) ($conf->file->dol_document_root ?? array()) as $root) {
			if (is_string($root) && $root !== '') {
				$result[] = rtrim($root, '/').'/core/modules/facture/';
			}
		}
		return $result;
	}
	protected function models($number, $pdf)
	{
		if (!is_string($number) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $number)) {
			throw new RuntimeException('MSMInvoiceNumberModelUnsupported');
		}
		if (!is_string($pdf) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $pdf)) {
			throw new RuntimeException('MSMInvoicePdfModelUnsupported');
		}
		$numberFound = false; $pdfFound = false;
		foreach ($this->modelDirectories() as $root) {
			if (!is_string($root) || $root === '') { continue; }
			$root = rtrim($root, '/').'/';
			$numberFound = $numberFound || (is_file($root.$number.'.php') && is_readable($root.$number.'.php'));
			$pdfFound = $pdfFound || (is_file($root.'doc/pdf_'.$pdf.'.modules.php') && is_readable($root.'doc/pdf_'.$pdf.'.modules.php'));
		}
		if (!$numberFound) {
			// Facture::getNextNumRef() uses this legacy fallback if no modern
			// <model>.php was loaded, including installed document roots.
			foreach ($this->legacyNumberModelDirectories() as $root) {
				$root = rtrim($root, '/').'/';
				$file = $root.$number.'/'.$number.'.modules.php';
				if (is_file($file) && is_readable($file)) { $numberFound = true; break; }
			}
		}
		if (!$numberFound) { throw new RuntimeException('MSMInvoiceNumberModelUnsupported'); }
		if (!$pdfFound) { throw new RuntimeException('MSMInvoicePdfModelUnsupported'); }
	}
	public static function fields($object, array $names)
	{
		$result = array();
		foreach ($names as $name) { $result[$name] = $object->$name ?? null; }
		return $result;
	}
	private static function isAbsentOrZeroLocalTax($value)
	{
		// Core loads nullable DOUBLE(7,4) fields as numbers or fixed-point strings.
		// Match exact zero without coercing text or rounding nonzero values.
		return $value === null || $value === '' || $value === 0 || $value === 0.0
			|| (is_string($value) && preg_match('/\A-?0(?:\.0{1,4})?\z/', $value) === 1);
	}
	public function resolve($member, $user, $autocreate, $sendmail, ?array &$display = null, ?MsmDatabaseContext $context = null)
	{
		global $conf, $langs, $mysoc;
		if (!MsmPreviewService::canCreateSubscriptionWithOptions($user, true, $sendmail)) { throw new RuntimeException('NotEnoughPermissions'); }
		MsmCoreCompatibility::invoice();
		$vatSetting = getDolGlobalString('ADHERENT_VAT_FOR_SUBSCRIPTIONS');
		// D-P1-01: accept only supported literals, never coerce malformed IDs to zero.
		if (!in_array($vatSetting, array('', '0', 'defaultforfoundationcountry'), true)) { throw new RuntimeException('MSMInvoiceVatIdUnsupported'); }
		if ((int) $member->entity !== (int) $conf->entity) { throw new RuntimeException('MSMInvoiceEntityUnsupported'); }
		if (empty($conf->currency)) { throw new RuntimeException('MSMInvoiceCurrencyUnsupported'); }
		$customer = $member->thirdparty ?? null;
		if (!$customer && (!$autocreate || !empty($member->socid) || !$user->hasRight('societe', 'creer'))) { throw new RuntimeException('SubscriptionBulkThirdPartyMissing'); }
		if ($customer && (int) $customer->entity !== (int) $conf->entity) { throw new RuntimeException('MSMInvoiceEntityUnsupported'); }
		if ($customer && !empty($customer->multicurrency_code) && $customer->multicurrency_code !== $conf->currency) {
			throw new RuntimeException('MSMInvoiceCurrencyUnsupported');
		}
		if (isModEnabled('stock') && getDolGlobalInt('STOCK_CALCULATE_ON_BILL')) {
			throw new RuntimeException('ErrorMassValidationNotAllowedWhenStockIncreaseOnAction');
		}
		if (!empty($mysoc->localtax1_assuj) || !empty($mysoc->localtax2_assuj)
			|| !empty($customer->localtax1_assuj) || !empty($customer->localtax2_assuj)) {
			throw new RuntimeException('MSMInvoiceLocalTaxLiabilityUnsupported');
		}
		$productid = self::configuredProductId();
		$product = $productid ? $this->product($productid, $user) : null;
		// Core packaging may change quantity; the supported profile is exactly one unit.
		if ($product && !empty($product->packaging)) { throw new RuntimeException('MSMInvoicePackagingUnsupported'); }
		if ($product && (!self::isAbsentOrZeroLocalTax($product->localtax1_tx ?? null)
			|| !self::isAbsentOrZeroLocalTax($product->localtax2_tx ?? null))) {
			throw new RuntimeException('MSMInvoiceProductLocalTaxUnsupported');
		}
		$vat = $this->vat($productid);
		if (!is_numeric($vat) || !is_finite((float) $vat) || $vat < 0) { throw new RuntimeException('MSMInvoiceEffectiveVatUnsupported'); }
		$term = !empty($customer->cond_reglement_id) ? (int) $customer->cond_reglement_id : $this->paymentTerm();
		if ($term <= 0) { throw new RuntimeException('MSMInvoicePaymentTermUnsupported'); }
		$termDisplay = $display === null ? null : array();
		$termLabel = $this->paymentTermLabel($term, $termDisplay);
		$number = $this->numberModel();
		$pdf = getDolGlobalString('FACTURE_ADDON_PDF_0');
		if ($pdf === '') { $pdf = getDolGlobalString('FACTURE_ADDON_PDF'); }
		if ($pdf === '') { $pdf = MsmCoreCompatibility::defaultPdf(); }
		$this->models($number, $pdf);
		$settings = array();
		foreach (array('ADHERENT_BANK_USE', 'ADHERENT_VAT_FOR_SUBSCRIPTIONS', 'ADHERENT_PRODUCT_ID_FOR_SUBSCRIPTIONS', 'FACTURE_ADDON', 'FACTURE_ADDON_PDF_0', 'FACTURE_ADDON_PDF', 'FACTURE_ADDON_PDF_STANDARD', 'FACTURE_RIB_NUMBER', 'SOCIETE_CODECLIENT_ADDON', 'THIRDPARTY_DEFAULT_CREATE_CONTACT', 'THIRDPARTY_CUSTOMERCODE_EQUALS_MEMBERREF', 'SOCIETE_USEPREFIX', 'SOCIETE_DISABLE_PROSPECTSCUSTOMERS', 'MAIN_USE_ADVANCED_PERMS', 'MAIN_ROUNDOFTOTAL_NOT_TOTALOFROUND', 'MAIN_MAX_DECIMALS_TOT', 'MAIN_MAX_DECIMALS_UNIT', 'MAIN_MAX_DECIMALS_SHOWN', 'MAIN_DISABLE_ALL_MAILS') as $name) { $settings[$name] = getDolGlobalString($name); }
		// F38-12: Core normalizes missing/legacy FACTURE_ADDON in-process during
		// Facture::validate(). Fingerprints compare the effective numbering model,
		// not that mutable raw alias. Keep all other confirmation settings intact.
		// Read-only snapshot: never write to $conf->global here.
		$settings['FACTURE_ADDON'] = $number;
		$plan = array('entity' => (int) $conf->entity, 'currency' => $conf->currency,
			'date' => dol_print_date(dol_now(), '%Y-%m-%d'), 'product' => $productid, 'vat' => (float) $vat,
			'quantity' => 1, 'type' => $product ? (int) $product->type : 1, 'price_base' => 'TTC', 'term' => $term, 'term_label' => $termLabel,
			'payment_mode' => (int) ($customer->mode_reglement_id ?? 0), 'bank' => (int) ($customer->fk_account ?? getDolGlobalInt('FACTURE_RIB_NUMBER')),
			'number_model' => $number, 'pdf_model' => $pdf, 'customer_id' => (int) ($customer->id ?? 0), 'create_customer' => !$customer,
			'customer_snapshot' => self::fields($customer, array('id', 'entity', 'client', 'code_client', 'name', 'address', 'zip', 'town', 'country_id', 'tva_assuj', 'tva_intra', 'localtax1_assuj', 'localtax2_assuj', 'default_lang', 'email', 'cond_reglement_id', 'mode_reglement_id', 'fk_account', 'multicurrency_code')),
			'product_snapshot' => self::fields($product, array('id', 'entity', 'status', 'type', 'ref', 'label', 'packaging', 'tva_tx', 'localtax1_tx', 'localtax2_tx', 'fk_unit')),
			'company_snapshot' => self::fields($mysoc, array('country_id', 'tva_assuj', 'tva_intra', 'localtax1_assuj', 'localtax2_assuj', 'default_lang')),
			'settings' => $settings);
		if ($display !== null) {
			$display = array();
			if ($termDisplay) {
				$label = self::paymentTermDisplayLabel($termDisplay['code'], $termDisplay['label']);
				if (strpos($label, '__DEPOSIT_PERCENT__') !== false) {
					$termDisplay['deposit'] = $this->paymentTermDeposit($termDisplay, $context);
				}
				$display['term'] = $termDisplay;
			}
			if ($product) { $display['product'] = $this->productDisplay($product, $customer, $langs->getDefaultLang(), $context); }
		}
		return $plan;
	}
}
