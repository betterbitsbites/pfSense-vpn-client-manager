<?php
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';
$P = 'vpn_vcm_pool.php';

$o = render_page($P);
check(!preg_match($bad, $o), 'empty pool renders');
check(preg_match('/>Providers<.*>\[Monitoring pool\]<.*>Settings</s', $o) === 1, 'tab between providers and settings');
check(strpos($o, 'name="add_ips"') !== false && strpos($o, 'name="url"') !== false, 'forms to add IPs and lists');

// add by hand with ping
$o = render_page($P, array('add' => '1', 'add_ips' => "9.9.9.1 # a\n9.9.9.2\nnonsense", 'descr' => 'mine'), array(), null, array('PING_OK' => '9.9.9.1'));
$cfg = $GLOBALS['page_cfg'];
$ips = array_column($cfg['installedpackages']['vpnclientmanager']['monitorpool']['item'] ?? array(), 'ip');
check($ips === array('9.9.9.1') && substr_count($o, 'WRITE_CONFIG:') === 1, 'answering IP added, one write');
check(strpos($o, '9.9.9.2') !== false && strpos($o, 'nonsense') !== false && strpos($o, 'INFO[warning]') !== false, 'not answering and invalid named');
$o = render_page($P, array('add' => '1', 'add_ips' => '9.9.9.2', 'descr' => '', 'force' => 'yes'), array(), $cfg, array('PING_OK' => ''));
$cfg = $GLOBALS['page_cfg'];
check(count($cfg['installedpackages']['vpnclientmanager']['monitorpool']['item']) === 2, 'force adds the silent IP');

// table: usage, labels, escaping, outside-pool usage
$cfg['installedpackages']['vpnclientmanager']['monitorpool']['item'][] = array('ip' => '9.9.9.3', 'descr' => '<script>x</script>', 'source' => 'u1', 'missing_since' => '2026-12-01');
$cfg['gateways']['gateway_item'] = array(
	array('name' => 'GW_FOREIGN', 'interface' => 'opt1', 'gateway' => '10.9.0.1', 'monitor' => '9.9.9.1'),
	array('name' => 'GW_OTHER', 'interface' => 'opt2', 'gateway' => '10.8.0.1', 'monitor' => '8.8.4.4'),
);
$o = render_page($P, array(), array(), $cfg);
check(!preg_match($bad, $o) && strpos($o, '<script>x') === false && strpos($o, '&lt;script&gt;') !== false, 'descriptions escaped');
check(preg_match('/9\.9\.9\.1.*GW_FOREIGN/s', $o) === 1, 'IP shows the gateway using it');
check(strpos($o, 'no longer in the source') !== false && strpos($o, 'no answer') !== false, 'labels for vanished and silent IPs');
check(preg_match('/8\.8\.4\.4.*GW_OTHER/s', $o) === 1, 'monitor IPs outside the pool listed');

// remove: used IP kept
$o = render_page($P, array('sel' => array('9.9.9.1', '9.9.9.2'), 'remove' => '1'), array(), $cfg);
$ips = array_column($GLOBALS['page_cfg']['installedpackages']['vpnclientmanager']['monitorpool']['item'], 'ip');
check(in_array('9.9.9.1', $ips, true) && !in_array('9.9.9.2', $ips, true) && strpos($o, 'GW_FOREIGN') !== false, 'remove keeps used IP and names the gateway');

// ping selected
$o = render_page($P, array('sel' => array('9.9.9.3'), 'ping' => '1'), array(), $cfg, array('PING_OK' => '9.9.9.3'));
$row = array_column($GLOBALS['page_cfg']['installedpackages']['vpnclientmanager']['monitorpool']['item'], null, 'ip')['9.9.9.3'];
check($row['ping'] === 'ok' && substr_count($o, 'WRITE_CONFIG:') === 1, 'ping check stored');

// lists: add, fetch, delete
$o = render_page($P, array('url_add' => '1', 'url' => 'https://example.org/l1', 'url_descr' => 'L1'), array(), $cfg);
$cfg = $GLOBALS['page_cfg'];
check(count($cfg['installedpackages']['vpnclientmanager']['pool_urls']['item']) === 1, 'list URL added');
$o = render_page($P, array('fetch' => 'all'), array(), $cfg, array('HTTP_FILE_l1' => "$F/pool_list1.txt"));
check(strpos($o, '2 new') !== false && strpos($o, 'bad line') !== false, 'fetch report shown with skipped example');
$cfg = $GLOBALS['page_cfg'];
$o = render_page($P, array('url_delete' => 'u1'), array(), $cfg);
check(empty($GLOBALS['page_cfg']['installedpackages']['vpnclientmanager']['pool_urls']), 'list URL deleted');
$o = render_page($P, array(), array(), $cfg, array('VCM_LANG' => 'de_DE'));
check(!preg_match($bad, $o) && strpos($o, 'Monitoring-Pool') !== false, 'german page');
