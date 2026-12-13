<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/preview.php';
require_once __DIR__.'/../../class/booking.class.php';
require_once __DIR__.'/../../class/bookingmember.class.php';
require_once __DIR__.'/../../class/mail.class.php';
require_once __DIR__.'/../../lib/booking.lib.php';
require_once __DIR__.'/../../lib/booking_renderer.lib.php';
require_once __DIR__.'/database_state.php';
require_once __DIR__.'/profile.php';
class BookingDatabase extends PreviewDatabase
{
	use DatabaseStateModel;
	public function __construct() { $this->observationInit(); }
	public $type = 'mysqli'; public $transaction_opened = 0; public $active = false;
	public $saved = null; public $datefin = null; public $commitFail = false; public $rollbackFail = false;
	public $events = array(); public $lockFail = false; public $engine = 'InnoDB';
	public function escape($s) { return $s; }
	public function begin() { $this->events[] = 'begin'; if ($this->transaction_opened === 0) { $this->modelBegin(); } $this->transaction_opened++; $this->active = true; return 1; }
	public function commit() { $this->events[] = 'commit'; if ($this->commitFail && $this->transaction_opened === 1) { return 0; } $this->transaction_opened--; if (!$this->transaction_opened) { $this->modelEnd('COMMITTED'); $this->active = false; } return 1; }
	public function rollback() { $this->events[] = 'rollback'; $this->modelEnd('ROLLED BACK'); $this->transaction_opened = 0; $this->active = false; $this->saved = null; return !$this->rollbackFail; }
	public function query($sql)
	{
		$this->queries[] = $sql;
		$observed = $this->observationQuery($sql);
		if ($observed !== null) { return $observed; }
		if ($sql === 'SELECT @@in_transaction AS active') { $row = (object) array('active' => (int) $this->active); }
		elseif (strpos($sql, 'SELECT ENGINE AS engine') === 0) { $row = (object) array('engine' => $this->engine); }
		elseif (strpos($sql, 'FOR UPDATE') !== false) { if ($this->lockFail) { return false; } $this->events[] = 'lock'; $row = (object) array('rowid' => 1, 'fk_adherent_type' => 1); }
		elseif (strpos($sql, 'SELECT fk_adherent, fk_type') === 0) { $row = $this->saved; }
		elseif (strpos($sql, 'SELECT datef FROM') === 0 || strpos($sql, 'SELECT MAX(datef) AS datef FROM') === 0) { $row = (object) array('datef' => $this->datefin); }
		elseif (strpos($sql, 'SELECT datefin FROM') === 0) { $row = (object) array('datefin' => $this->datefin); }
		else { throw new LogicException('Unexpected booking query '.$sql); }
		return (object) array('rows' => $row ? array($row) : array());
	}
}
class BookingMemberDouble extends Adherent
{
	public $msmEndUpdate = 1; public $msmCoreEnd; public $mode = ''; public $arguments;
	public $subscriptionId = 9;
	public function subscription($date, $amount, $accountid = 0, $operation = '', $label = '', $num_chq = '', $emetteur_nom = '', $emetteur_banque = '', $datesubend = 0, $fk_type = null, $ref_ext = '')
	{
		$this->arguments = func_get_args(); $this->db->events[] = 'subscription';
		$this->db->begin(); $this->db->begin(); $this->db->commit(); $this->db->begin(); $this->db->commit(); $this->db->commit();
		$this->db->saved = (object) array('fk_adherent' => $this->id, 'fk_type' => $fk_type, 'subscription' => $amount, 'dateadh' => $this->db->idate($date), 'datef' => $this->db->idate($datesubend), 'note' => $label);
		$this->db->datefin = $this->db->saved->datef;
		if ($this->mode === 'r16') { $this->msmEndUpdate = -1; }
		if ($this->mode === 'wrong_amount') { $this->db->saved->subscription++; }
		if ($this->mode === 'historical') { $this->db->datefin = '2030-12-31 00:00:00'; }
		$this->msmCoreEnd = $this->db->datefin; $this->datefin = strtotime($this->msmCoreEnd);
		if ($this->mode === 'wrong_observed') { $this->msmCoreEnd = '2041-01-01 00:00:00'; }
		if ($this->mode === 'depth') { $this->db->transaction_opened = 0; $this->db->active = false; }
		if ($this->mode === 'fail') { return -1; }
		return $this->subscriptionId;
	}
}
class BookingPreviewDouble
{
	public $row;
	public function previewSubscriptionWithOptions(...$args) { return $this->row; }
}
class BookingServiceDouble extends MsmBookingService
{
	use ProfileBookingFixture;
	public $object; public $reader;
	public function __construct($db, $state = null) { $this->profileDb = $db; parent::__construct($db, $state ?? new SyntheticDatabaseState($db)); }
	public function observer() { return $this->databaseState; }
	protected function currentUser($user, $coreGuarded = false) { return $user; }
	protected function member($id) { $this->object->id = $id; return $this->object; }
	protected function preview($member) { return $this->reader; }
}
function bookingFixture()
{
	$db = new BookingDatabase(); $member = new BookingMemberDouble($db); $member->id = 1; $member->typeid = 1; $member->entity = 1; $member->email = 'synthetic@example.invalid';
	$reader = new BookingPreviewDouble();
	$reader->row = array('start' => stamp('2026-10-10'), 'end' => stamp('2027-10-09'), 'amount' => 24.5, 'description' => 'Synthetic fee', 'fingerprint' => 'same', 'errors' => array(), 'overlaps' => array());
	$service = new BookingServiceDouble($db); $service->object = $member; $service->reader = $reader;
	return array($db, $service, $reader->row);
}
