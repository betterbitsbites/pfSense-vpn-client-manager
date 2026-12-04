<?php
/*
 * vpnclientmanager_cron.php
 *
 * VPN Client Manager: run by cron. Fetches the monitoring pool lists; only
 * adds and marks IPs, never removes anything.
 * Licensed under the Apache License, Version 2.0
 */
require_once('config.inc');
require_once('functions.inc');
require_once('/usr/local/pkg/vpnclientmanager.inc');

foreach (vcm_pool_fetch() as $r) {
	log_error('VPN Client Manager: ' . $r['url'] . ': ' . ($r['ok'] ?
		"{$r['added']} new, {$r['marked']} no longer listed, {$r['unmarked']} back, {$r['skipped']} lines skipped" :
		'error: ' . $r['error']));
}
