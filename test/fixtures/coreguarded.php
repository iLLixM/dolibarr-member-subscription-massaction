<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../../class/coreguardedtransaction.class.php';
class CgFixtureDB
{
	public $type = 'mysqli'; public $transaction_opened = 0;
	public $handle; public $commands = array(); public $mode = 'NO_CHAIN';
	public $autocommit = '1'; public $setFail = false; public $onSet;
	public $beginFail = false; public $commitFail = false; public $rollbackFail = false;
	public $readFail = false; public $connectionId = '1451'; public $ack = 1;
	public $active = false; public $foreign = false; public $endResult;
	public function __construct() { $this->handle = (object) array('id'=>'1451'); }
	public function query($sql)
	{
		$this->commands[] = $sql;
		if (stripos($sql,'performance_schema') !== false) { throw new RuntimeException('Forbidden performance schema'); }
		if (strpos($sql,'SET TRANSACTION ISOLATION LEVEL') === 0) {
			if ($this->onSet) { $fn=$this->onSet; $fn($this); }
			if ($this->foreign) { throw new RuntimeException('MySQL 1568',1568); }
			if ($this->setFail) { return false; }
			return true;
		}
		if ($this->readFail) { return false; }
		if (strpos($sql,'SELECT CONNECTION_ID() AS cid') === 0) {
			return (object) array('rows'=>array((object) array('cid'=>$this->connectionId,'ac'=>$this->autocommit,'completion'=>$this->mode)));
		}
		if ($sql === 'SELECT @@SESSION.completion_type AS completion') {
			return (object) array('rows'=>array((object) array('completion'=>$this->mode)));
		}
		throw new LogicException('Unexpected SQL '.$sql);
	}
	public function fetch_object($res) { return array_shift($res->rows); }
	public function free($res) {}
	public function begin()
	{
		$this->commands[]='Core BEGIN';
		if ($this->beginFail) { return false; }
		if ($this->transaction_opened === 0) { $this->active=true; }
		$this->transaction_opened++; return 1;
	}
	public function commit()
	{
		$this->commands[]='Core COMMIT';
		if ($this->commitFail) { return false; }
		$this->transaction_opened--;
		if ($this->transaction_opened === 0) { $this->active=false; }
		if ($this->mode === 'RELEASE' && $this->transaction_opened === 0) { $this->handle->id = '0'; }
		return $this->ack;
	}
	public function rollback()
	{
		$this->commands[]='Core ROLLBACK';
		$this->transaction_opened=0; $this->active=false;
		return !$this->rollbackFail ? 1 : 0;
	}
}
class CgFixtureAdapter extends MsmCoreGuardedTransaction
{
	protected function nativeHandle() { return $this->fixture()->handle; }
	protected function nativeThread($handle) { return (string) $handle->id; }
	private $fixtureDb;
	public function __construct($db) { $this->fixtureDb = $db; parent::__construct($db); }
	private function fixture() { return $this->fixtureDb; }
}
