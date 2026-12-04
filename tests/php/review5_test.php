<?php
require_once(__DIR__ . '/_boot.php');
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';

// I1: install re-creates the cron job (upgrade = deinstall + install)
config_set_path(VCM_CFG . '/settings', array_merge(vcm_settings_defaults(), array('update_interval' => 'daily')));
vcm_list_set('pool_urls', array(array('id' => 'u1', 'url' => 'https://example.org/l1')));
$GLOBALS['vcm_call_log'] = array();
ob_start();
vcm_install();
ob_end_clean();
$cl = array_values(preg_grep('/^install_cron_job/', $GLOBALS['vcm_call_log']));
check($cl && json_decode(substr(end($cl), strlen('install_cron_job('), -1), true)[1] === true, 'I1: install sets up the cron job');

// I2: list removed and added again, or IP still in another list → unmarked, usable
$pool = array(vcm_pool_row(array('ip' => '9.9.9.9', 'source' => 'u1', 'missing_since' => '2026-12-01')));
$m = vcm_pool_merge($pool, array('items' => array(array('ip' => '9.9.9.9', 'descr' => ''))), 'u2', '2026-12-04');
check($m['pool'][0]['missing_since'] === '' && $m['pool'][0]['source'] === 'u2', 'I2: marked IP listed by another source is taken over');
$pool = array(vcm_pool_row(array('ip' => '9.9.9.8', 'source' => 'u1')));
$m = vcm_pool_merge($pool, array('items' => array(array('ip' => '9.9.9.8', 'descr' => ''))), 'u2', '2026-12-04');
check($m['pool'][0]['source'] === 'u1', 'I2: unmarked IP of another source stays with it');
$m = vcm_pool_merge(array(vcm_pool_row(array('ip' => '9.9.9.7', 'source' => 'manual', 'missing_since' => ''))),
	array('items' => array(array('ip' => '9.9.9.7', 'descr' => ''))), 'u2', '2026-12-04');
check($m['pool'][0]['source'] === 'manual', 'I2: manual IP stays manual');

// I3: control characters and invalid UTF-8 never reach the config
$p = vcm_pool_parse_list("5.6.7.8 # a\x01b\x1bc\xff\n");
check($p['items'][0]['descr'] === 'abc', 'I3: control characters stripped (got ' . json_encode($p['items'][0]['descr']) . ')');
check(vcm_pool_url_save(array('url' => 'https://example.org/x', 'descr' => "L\x07ist"))['errors'] === array() &&
	array_slice(vcm_list_get('pool_urls'), -1)[0]['descr'] === 'List', 'I3: URL description cleaned');

// I4: at most VCM_POOL_LIST_MAX IPs per list, rest reported as skipped
$lines = '';
for ($i = 0; $i < VCM_POOL_LIST_MAX + 10; $i++) {
	$lines .= '10.' . intdiv($i, 250) . '.' . ($i % 250) . ".1\n";
}
$p = vcm_pool_parse_list($lines);
check(count($p['items']) === VCM_POOL_LIST_MAX && $p['skipped'] === 10, 'I4: list capped, rest skipped');

// I5: IPs with a warning (DNS server) are never handed out
config_set_path('system/dnsserver', array('1.1.1.1'));
vcm_pool_set(array(array('ip' => '1.1.1.1'), array('ip' => '9.9.9.9')));
check(vcm_pool_free() === array('9.9.9.9'), 'I5: DNS server not free');

// I6: changing a monitor IP deletes the old host route
vcm_test_two_tunnels(array('de-fra.conf'), '9.9.9.2');
vcm_pool_set(array(array('ip' => '9.9.9.2'), array('ip' => '9.9.9.3')));
$p = vcm_monitor_plan(array('t1' => '9.9.9.3'));
$GLOBALS['vcm_call_log'] = array();
ob_start();
vcm_paths_execute($p, 'x');
ob_end_clean();
check(in_array('route_del(["9.9.9.2"])', $GLOBALS['vcm_call_log'], true), 'I6: old monitor route deleted');

