<?php
require_once(__DIR__ . '/_boot.php');
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';
vcm_test_two_tunnels();
$gws = config_get_path('gateways/gateway_item');
foreach ($gws as $i => $g) {
	if ($g['name'] === 'GWV4_WVPN_FRA_PRIV') {
		unset($gws[$i]['monitor_disable']);
		$gws[$i]['monitor'] = '9.9.9.9';
	}
}
config_set_path('gateways/gateway_item', $gws);
$cfg = $GLOBALS['config'];
$env = array('OVPN_UP' => '1', 'WG_HANDSHAKE' => 'tun_wg0:' . (time() - 75), 'GW_STATUS' => 'GWV4_WVPN_FRA_PRIV:none:20.5:1.0');

// list
$o = render_page('vpn_vcm_overview.php', array(), array(), $cfg, $env);
check(!preg_match($bad, $o), 'overview renders');
check(preg_match('/Privado_Home.*OpenVPN.*GWV4_OVPN_NYC_PRIV.*WireGuard.*GWV4_WVPN_FRA_PRIV/s', $o) === 1, 'grouped: entry, type, tunnels');
check(strpos($o, 'New York') !== false && strpos($o, 'Frankfurt') !== false, 'locations shown');
check(strpos($o, 'handshake 1 min ago') !== false, 'wireguard handshake');
check(strpos($o, '20.5ms') !== false && strpos($o, 'not monitored') !== false, 'gateway latency and unmonitored warning');
check(strpos($o, 'LAN, IOT') !== false, 'vlans by name');
check(preg_match('/name="ids\[\]" value="t1"/', $o) === 1 && strpos($o, 'id="vcm-select-all"') !== false, 'selection boxes');
check(strpos($o, 'pw1') === false && strpos($o, 'PrivateKey') === false, 'no secrets');

// restart: no config write
$o = render_page('vpn_vcm_overview.php', array('act' => 'restart:t2'), array(), $cfg, $env);
check(strpos($o, 'WRITE_CONFIG') === false && strpos($o, 'INFO[success]') !== false, 'restart without config write');

// disable → confirmation
$o = render_page('vpn_vcm_overview.php', array('bulk' => 'disable', 'ids' => array('t1', 't2')), array(), $cfg, $env);
check(strpos($o, 'HEADER: Location: vpn_vcm_overview.php?confirm=disable&ids=t1,t2') !== false, 'bulk disable redirects to confirmation');
config_set_path('filter/rule', array(array('interface' => 'lan', 'gateway' => 'GWV4_WVPN_FRA_PRIV', 'descr' => 'LAN via FRA')));
$cfg2 = $GLOBALS['config'];
$o = render_page('vpn_vcm_overview.php', array(), array('confirm' => 'disable', 'ids' => 't1,t2'), $cfg2, $env);
check(!preg_match($bad, $o) && strpos($o, 'LAN via FRA') !== false && strpos($o, 'name="execute"') !== false, 'confirmation shows blocked tunnel and execute');
check(strpos($o, 'WRITE_CONFIG') === false, 'confirmation writes nothing');
$o = render_page('vpn_vcm_overview.php', array('execute' => '1'), array('confirm' => 'disable', 'ids' => 't1,t2'), $cfg2, $env);
check(substr_count($o, 'WRITE_CONFIG:') === 1 && preg_match('/job=([0-9a-f]{16})/', $o, $jm) === 1, 'execute writes once, redirects to the job');
$after = $GLOBALS['page_cfg'];
check(strpos(render_page('vpn_vcm_overview.php', array(), array('job' => $jm[1] ?? ''), $cfg2, $env), 'INFO[success]') !== false, 'job page shows the result');
check(!isset($after['interfaces']['opt4']['enable']) && isset($after['interfaces']['opt3']['enable']), 't2 disabled, blocked t1 untouched');

// delete only blocked → no execute button
$o = render_page('vpn_vcm_overview.php', array(), array('confirm' => 'delete', 'ids' => 't1'), $cfg2, $env);
check(strpos($o, 'name="execute"') === false && strpos($o, 'LAN via FRA') !== false, 'all blocked: no execute');

