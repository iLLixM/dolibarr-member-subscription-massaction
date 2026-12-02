<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (PHP_SAPI !== 'cli' || !getenv('MSM_WIRE_SOCKET')) { exit(77); }
require __DIR__.'/../unit/preview.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/price.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/db/mysqli.class.php';
require_once DOL_DOCUMENT_ROOT.'/debugbar/class/TraceableDB.php';
require_once __DIR__.'/../../class/databasecontext.class.php';

mysqli_report(MYSQLI_REPORT_OFF);
function displayWire($wrapped = true, $native = null)
{
	$driver = (new ReflectionClass(DoliDBMysqli::class))->newInstanceWithoutConstructor();
	$driver->db = $native ?? mysqli_init();
	verify($driver->db->real_connect('localhost', 'fixture', '', '', 0, getenv('MSM_WIRE_SOCKET')), 'display peer connected');
	$driver->database_name = 'fixture';
	$driver->connected = $driver->database_selected = true;
	$driver->transaction_opened = 0;
	$GLOBALS['db'] = $wrapped ? new TraceableDB($driver) : $driver;
	return array($driver, new MsmDatabaseContext($GLOBALS['db']));
}

function displayQueries($thread)
{
	$result = array();
	foreach (file(getenv('MSM_WIRE_LOG'), FILE_IGNORE_NEW_LINES) as $line) {
		list($owner, $sql) = explode(' ', $line, 2);
		if ($owner === (string) $thread && strpos($sql, 'TEST ') !== 0) { $result[] = $sql; }
	}
	return $result;
}

$deposit = new ReflectionMethod(MsmInvoiceProfile::class, 'paymentTermDeposit');
$deposit->setAccessible(true);
$term = array('id' => 7, 'code' => 'CUSTOM_DEP');
$expectedLookup = "SELECT code, deposit_percent, DATABASE() AS msm_schema FROM test_c_payment_term WHERE rowid = 7 AND code = 'CUSTOM_DEP'";
foreach (array(
	array('row', false, true), array('empty', false, true), array('failed', false, true),
	array('row', true, false), array('empty', true, false), array('failed', true, false),
	array('probe-empty', false, false), array('probe-missing', false, false), array('probe-null', false, false),
	array('probe-empty-schema', false, false), array('probe-error', false, false)
) as [$mode, $otherSchema, $allowed]) {
	list($driver, $context) = displayWire();
	$thread = $driver->db->thread_id;
	$driver->query('TEST DISPLAY '.$mode);
	if ($otherSchema) { $driver->query('TEST SCHEMA MISMATCH'); }
	$read = static function () use ($deposit, $driver, $term, $context) {
		return $deposit->invoke(new MsmInvoiceProfile($driver), $term, $context);
	};
	if ($allowed) {
		verify($read() === ($mode === 'row' ? '27.5' : null), 'display value or qualified fallback '.$mode);
		$context->requireCurrent();
	} else {
		fails($read, 'MSMTransactionUnknown');
		fails(array($context, 'requireCurrent'), 'MSMTransactionUnknown');
	}
	$queries = $mode === 'row' ? array($expectedLookup) : array($expectedLookup, 'SELECT DATABASE() AS msm_schema');
	verify(displayQueries($thread) === $queries, 'exact auxiliary reads on original peer '.$mode);
}
foreach (array('wrapper', 'driver', 'handle') as $case) {
	list($driver, $context) = displayWire();
	$thread = $driver->db->thread_id;
	$wrapper = $GLOBALS['db'];
	list($replacement) = displayWire(false);
	$GLOBALS['db'] = $wrapper;
	if ($case === 'wrapper') { $GLOBALS['db'] = new TraceableDB($driver); }
	if ($case === 'driver') { $wrapper->db = $replacement; }
	if ($case === 'handle') { $driver->db = $replacement->db; }
	fails(static function () use ($deposit, $driver, $term, $context) {
		$deposit->invoke(new MsmInvoiceProfile($driver), $term, $context);
	}, 'MSMTransactionUnknown');
	verify(!displayQueries($thread) && !displayQueries($replacement->db->thread_id), 'replacement blocked before SQL '.$case);
}
$native = new class extends mysqli {
	#[\ReturnTypeWillChange]
	public function query($sql, $resultMode = MYSQLI_STORE_RESULT)
	{
		$result = parent::query($sql, $resultMode);
		if (strpos($sql, 'SELECT code, deposit_percent') === 0) {
			$GLOBALS['db'] = new TraceableDB($GLOBALS['db']->db);
		}
		return $result;
	}
};
list($driver, $context) = displayWire(true, $native);
$driver->query('TEST DISPLAY empty');
fails(static function () use ($deposit, $driver, $term, $context) {
	$deposit->invoke(new MsmInvoiceProfile($driver), $term, $context);
}, 'MSMTransactionUnknown');
verify(displayQueries($driver->db->thread_id) === array($expectedLookup), 'replacement during lookup prevents schema query');

list($driver, $context) = displayWire(false);
$driver->query('TEST DISPLAY failed');
verify($deposit->invoke(new MsmInvoiceProfile($driver), $term, $context) === null
	&& displayQueries($driver->db->thread_id) === array(str_replace(', DATABASE() AS msm_schema', '', $expectedLookup)),
	'direct-driver contract adds no schema witness');

foreach (array(false, true) as $wrongSchema) {
	list($driver, $context) = displayWire();
	$driver->query('TEST DISPLAY empty');
	if ($wrongSchema) { $driver->query('TEST SCHEMA MISMATCH'); }
	$conf->entity = 1; $conf->global = new stdClass();
	$conf->modules = array('member' => 1, 'invoice' => 1, 'societe' => 1);
	$mysoc = (object) array('country_id' => 1);
	$user = new PreviewUser();
	$service = new class($driver, new PreviewMember()) extends PreviewFixtureService {
		public function checkSubscriptionPeriodForBatch($start, $end) { return array(); }
		protected function invoiceProfile()
		{
			return new class($this->db) extends MsmInvoiceProfile {
				protected function paymentTerm() { return 7; }
				protected function paymentTermLabel($id, ?array &$display = null)
				{
					$label = '__DEPOSIT_PERCENT__% deposit';
					$display = array('id' => $id, 'code' => 'CUSTOM_DEP', 'label' => $label);
					return 'CUSTOM_DEP - '.$label;
				}
			};
		}
	};
	$service->type = (object) array('duration' => '1y', 'label' => 'Synthetic', 'amount' => '3', 'status' => 1, 'subscription' => 1);
	$display = array();
	$next = false;
	$preview = static function () use ($service, $user, $context, &$display, &$next) {
		$row = $service->previewSubscriptionWithOptions($user, stamp('2030-01-01'), true, false, null, true, 'Synthetic', $display, $context);
		$next = true;
		return $row;
	};
	if ($wrongSchema) {
		fails($preview, 'MSMTransactionUnknown');
		verify(!$next && $display === array(), 'actual Preview propagates context loss without a row or display fallback');
	} else {
		verify(!$preview()['errors'] && $display['term']['deposit'] === null && $next, 'actual Preview permits verified empty fallback');
	}
	verify(displayQueries($driver->db->thread_id) === array($expectedLookup, 'SELECT DATABASE() AS msm_schema'),
		'Preview ends at the schema witness on the bound connection');
}

echo "F91-01 auxiliary reads and Preview PASS\n";
