<?php
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';

// URLs
$r = vcm_pool_url_save(array('url' => 'ftp://x/list', 'descr' => ''));
check($r['errors'] !== array(), 'only http/https URLs');
$r = vcm_pool_url_save(array('url' => 'https://example.org/l1', 'descr' => 'List one'));
check($r['errors'] === array() && $r['id'] === 'u1', 'URL saved with id');
vcm_pool_url_save(array('url' => 'https://example.org/l2', 'descr' => ''));
check(count(vcm_pool_urls()) === 2, 'two URLs');
check(vcm_pool_url_save(array('url' => 'https://example.org/l1', 'descr' => ''))['errors'] !== array(), 'duplicate URL refused');

// fetch: one good, one failing
putenv("HTTP_FILE_l1=$F/pool_list1.txt");
putenv('HTTP_FAIL_l2=timeout');
config_set_path('gateways/gateway_item', array(array('name' => 'GW_X', 'interface' => 'opt1', 'gateway' => '10.9.0.1', 'monitor' => '9.9.9.41')));
ob_start();
$rep = vcm_pool_fetch();
$o = ob_get_clean();
$by = array_column($rep, null, 'id');
check($by['u1']['ok'] && $by['u1']['added'] === 2 && $by['u1']['skipped'] === 1 && $by['u1']['examples'] === array('bad line'), 'list 1 fetched, skipped line reported');
check(!$by['u2']['ok'] && $by['u2']['error'] === 'timeout', 'list 2: error reported');
check(substr_count($o, 'WRITE_CONFIG:') === 1, 'one write_config for the fetch');
$pool = array_column(vcm_pool(), null, 'ip');
check(isset($pool['9.9.9.41']) && $pool['9.9.9.41']['source'] === 'u1' && $pool['9.9.9.41']['descr'] === 'a', 'IPs in the pool with source and description');
$u1 = array_column(vcm_pool_urls(), null, 'id')['u1'];
check($u1['last_fetch'] !== '' && strpos($u1['last_result'], '2') !== false, 'last result stored at the URL');

// IP vanishes from the source while a gateway uses it: marked, gateway untouched
$tmpl = sys_get_temp_dir() . '/vcm_pool_list2_' . getmypid() . '.txt';
file_put_contents($tmpl, "9.9.9.42\n");
putenv("HTTP_FILE_l1=$tmpl");
ob_start();
vcm_pool_fetch('u1');
ob_end_clean();
$pool = array_column(vcm_pool(), null, 'ip');
check($pool['9.9.9.41']['missing_since'] !== '' && config_get_path('gateways/gateway_item/0/monitor') === '9.9.9.41', 'vanished IP marked, gateway unchanged');

// an error page with no valid IP must not mark the whole list missing
putenv("HTTP_FILE_l1=$F/pool_html.txt");
ob_start();
$rep = vcm_pool_fetch('u1');
ob_end_clean();
check(!$rep[0]['ok'] && array_column(vcm_pool(), null, 'ip')['9.9.9.42']['missing_since'] === '', 'list without a valid IP: error, nothing marked');

// failing fetch: pool unchanged, error stored at the URL
$before = vcm_pool();
putenv('HTTP_FAIL_l1=down');
ob_start();
vcm_pool_fetch('u1');
ob_end_clean();
check(vcm_pool() === $before && strpos(array_column(vcm_pool_urls(), null, 'id')['u1']['last_result'], 'down') !== false, 'fetch error: pool unchanged, error stored');

// deleting a URL keeps its IPs, marked
ob_start();
vcm_pool_url_delete('u1');
ob_end_clean();
$pool = array_column(vcm_pool(), null, 'ip');
check(isset($pool['9.9.9.42']) && $pool['9.9.9.42']['missing_since'] !== '' && count(vcm_pool_urls()) === 1, 'URL deleted, its IPs kept and marked');

// cron
$GLOBALS['vcm_call_log'] = array();
config_set_path(VCM_CFG . '/settings/update_interval', 'weekly');
vcm_pool_cron_sync(false);
$c = json_decode(substr(end($GLOBALS['vcm_call_log']), strlen('install_cron_job('), -1), true);
check($c[1] === true && $c[2] === '17' && $c[3] === '3' && $c[6] === '0' && strpos($c[0], 'vpnclientmanager_cron.php') !== false, 'weekly cron on Sunday 03:17');
config_set_path(VCM_CFG . '/settings/update_interval', 'monthly');
vcm_pool_cron_sync(false);
$c = json_decode(substr(end($GLOBALS['vcm_call_log']), strlen('install_cron_job('), -1), true);
check($c[4] === '1' && $c[6] === '*', 'monthly on the 1st');
config_set_path(VCM_CFG . '/settings/update_interval', 'off');
vcm_pool_cron_sync(false);
$c = json_decode(substr(end($GLOBALS['vcm_call_log']), strlen('install_cron_job('), -1), true);
check($c[1] === false, 'off: cron removed');
config_set_path(VCM_CFG . '/settings/update_interval', 'daily');
vcm_pool_url_delete('u2');
vcm_pool_cron_sync(false);
$c = json_decode(substr(end($GLOBALS['vcm_call_log']), strlen('install_cron_job('), -1), true);
check($c[1] === false, 'no URLs: no cron');
vcm_pool_url_save(array('url' => 'https://example.org/l3', 'descr' => ''));
$c = json_decode(substr(end($GLOBALS['vcm_call_log']), strlen('install_cron_job('), -1), true);
check($c[1] === true && $c[3] === '3' && $c[6] === '*', 'saving a URL installs the daily cron');
ob_start();
vcm_deinstall();
ob_end_clean();
$cl = array_values(preg_grep('/^install_cron_job/', $GLOBALS['vcm_call_log']));
$c = json_decode(substr(end($cl), strlen('install_cron_job('), -1), true);
check($c[1] === false, 'deinstall removes the cron');
// cron script loads and runs without GUI
check(is_readable(__DIR__ . '/../../files/usr/local/pkg/vpnclientmanager_cron.php'), 'cron script exists');
