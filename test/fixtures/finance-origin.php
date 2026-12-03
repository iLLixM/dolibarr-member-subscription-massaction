<?php
/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Materialize another valid file-session capability on its own confirmation key. */
function f107OtherFinanceCheckpoint(array $confirmed, $id, $actor, $profile, MsmDatabaseContext $context = null)
{
	$key = bin2hex(random_bytes(16));
	$confirmed['profile']['profile'] = $profile;
	$confirmed['profile']['family'] = $profile === 'CoreGuarded' ? 'mysql' : 'postgresql';
	session_start();
	$_SESSION['msm_previews'][$key] = $confirmed;
	$checkpoint = new MsmFileBookingCheckpoint($key);
	$_SESSION['msm_previews'][$key] = msmConsumeConfirmation($confirmed,
		array('action'=>'book','revision'=>(string) $confirmed['revision']));
	session_write_close();
	$checkpoint->requireProcessing($id,$confirmed['profile'],$actor,$confirmed['rows'][$id],$confirmed['options'],$context);
	return $checkpoint;
}
