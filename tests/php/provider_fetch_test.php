<?php
require_once(__DIR__ . '/_boot.php');
$tmp = sys_get_temp_dir() . '/vcm_pv_' . getmypid();
$doc = json_decode(file_get_contents($W . '/vpnclientmanager_providers.json'), true);
foreach ($doc['providers'] as $i => $p) {
	if ($p['id'] === 'privado') {
		$doc['providers'][$i]['key_validity_days'] = 30;
		$doc['providers'][$i]['confidence'] = 'official';
	}
}
$doc['providers'][] = array('id' => 'newvpn', 'names' => array('NewVPN'), 'short' => 'NEWV', 'endpoint_domains' => array('newvpn.test'),
	'key_validity_days' => null, 'expiry_date_in_config' => false, 'note' => '', 'confidence' => 'community', 'sources' => array());
file_put_contents("$tmp.ok", json_encode($doc));
file_put_contents("$tmp.bad", '<html>error page</html>');
ob_start();

// no URL
$r = vcm_provider_values_fetch();
check(!$r['ok'] && $r['error'] !== '', 'no URL: error');

// valid list
config_set_path('installedpackages/vpnclientmanager/settings/provider_values_url', 'https://example.test/pv.json');
putenv("HTTP_FILE_pvjson=$tmp.ok");
$r = vcm_provider_values_fetch();
check($r['ok'] && $r['count'] === count($doc['providers']), 'fetched');
check(vcm_provider_value_find('Privado')['key_validity_days'] === 30 && vcm_provider_value_find('Privado')['confidence'] === 'official', 'downloaded value replaces the built-in one');
check((vcm_provider_value_find('NewVPN')['short'] ?? '') === 'NEWV', 'new provider from the list');
check((vcm_provider_value_find('Mullvad')['short'] ?? '') !== '', 'built-in providers stay');
check(strpos(vcm_provider_values_status(), (string)count($doc['providers'])) !== false, 'status names the count');

// invalid list keeps the last good one
putenv("HTTP_FILE_pvjson=$tmp.bad");
$r = vcm_provider_values_fetch();
check(!$r['ok'] && vcm_provider_value_find('Privado')['key_validity_days'] === 30, 'error page: last list stays');
check(strpos(vcm_provider_values_status(), $r['error']) !== false, 'status shows the error');
putenv('HTTP_FILE_pvjson');
putenv('HTTP_FAIL_pvjson=HTTP 500');
$r = vcm_provider_values_fetch();
check(!$r['ok'] && $r['error'] === 'HTTP 500' && vcm_provider_value_find('NewVPN') !== null, 'download error: last list stays');
putenv('HTTP_FAIL_pvjson');

// cron also for provider values alone
$GLOBALS['vcm_call_log'] = array();
vcm_pool_cron_sync(false);
$c = json_decode(substr(end($GLOBALS['vcm_call_log']), strlen('install_cron_job('), -1), true);
check($c[1] === true, 'cron on with only a provider values URL');
config_set_path('installedpackages/vpnclientmanager/settings/provider_values_url', '');
vcm_pool_cron_sync(false);
$c = json_decode(substr(end($GLOBALS['vcm_call_log']), strlen('install_cron_job('), -1), true);
check($c[1] === false, 'cron off without URL and lists');
ob_end_clean();

// settings page: fetch button and status
config_set_path('installedpackages/vpnclientmanager/settings/provider_values_url', 'https://example.test/pv.json');
$o = render_page('vpn_vcm_settings.php', array('fetch_provider_values' => '1'), array(), $GLOBALS['config'], array('HTTP_FILE_pvjson' => "$tmp.ok"));
check(strpos($o, 'INFO[success]') !== false && ($GLOBALS['page_cfg']['installedpackages']['vpnclientmanager']['provider_values_dl'] ?? '') !== '', 'page: fetched and stored');
$o = render_page('vpn_vcm_settings.php', array(), array(), $GLOBALS['config']);
check(strpos($o, 'name="fetch_provider_values"') !== false, 'page: fetch button');
@unlink("$tmp.ok");
@unlink("$tmp.bad");
