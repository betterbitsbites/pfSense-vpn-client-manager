<?php
/*
 * vpnclientmanager_cron.php
 *
 * VPN Client Manager: run by cron. Fetches the monitoring pool lists (only
 * adds and marks IPs, never removes anything) and the provider values.
 * Licensed under the Apache License, Version 2.0
 */
require_once('config.inc');
require_once('functions.inc');
require_once('/usr/local/pkg/vpnclientmanager.inc');

/* import batches and stashed credentials older than 24 h (private keys, passwords) */
if (function_exists('vcm_batch_cleanup')) {
	vcm_batch_cleanup();
}

foreach (vcm_pool_fetch() as $r) {
	log_error('VPN Client Manager: ' . $r['url'] . ': ' . ($r['ok'] ?
		"{$r['added']} new, {$r['marked']} no longer listed, {$r['unmarked']} back, {$r['skipped']} lines skipped" :
		'error: ' . $r['error']));
}

if (trim((string)vcm_settings()['provider_values_url']) !== '') {
	$r = vcm_provider_values_fetch();
	log_error('VPN Client Manager: provider values: ' . ($r['ok'] ? "{$r['count']} providers" : 'error: ' . $r['error']));
}
