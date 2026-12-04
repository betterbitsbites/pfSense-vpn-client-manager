<?php
// env: OVPN_UP=1
require_once(__DIR__ . '/_boot.php');
putenv('WG_HANDSHAKE=tun_wg0:' . (time() - 30));
putenv('GW_STATUS=GWV4_WVPN_FRA_PRIV:none:12.3:0.0');
$res = vcm_test_two_tunnels(array('de-fra.conf', 'us_nyc.ovpn'), '');
check($res['ok'] && $res['tunnels'] === array('t1', 't2'), 'setup: two tunnels');
// monitor only for t1
$gws = config_get_path('gateways/gateway_item');
foreach ($gws as $i => $g) {
	if ($g['name'] === 'GWV4_WVPN_FRA_PRIV') {
		unset($gws[$i]['monitor_disable']);
		$gws[$i]['monitor'] = '9.9.9.9';
	}
}
config_set_path('gateways/gateway_item', $gws);
vcm_tunnel_save(array_merge(vcm_tunnel('t1'), array('monitor' => '9.9.9.9')));

$ctx = vcm_status_context();
$s1 = vcm_tunnel_status(vcm_tunnel('t1'), $ctx);
check($s1['present'] && $s1['missing'] === array() && $s1['enabled'], 't1 present and enabled');
check($s1['tunnel'] === 'up' && $s1['handshake'] >= 25 && $s1['handshake'] <= 40, 'wireguard up with handshake');
check($s1['gw_status'] === 'online' && $s1['delay'] === '12.3ms' && $s1['loss'] === '0.0%' && $s1['monitor'] === '9.9.9.9', 'gateway online with delay');
check($s1['vlans'] === array('lan', 'opt1'), 'vlans from own NAT rules');
$s2 = vcm_tunnel_status(vcm_tunnel('t2'), $ctx);
check($s2['tunnel'] === 'up' && $s2['handshake'] === null, 'openvpn connected');
check($s2['gw_status'] === 'unmonitored' && $s2['monitor'] === '', 'not monitored');

// key age: imported 280 days ago, validity 300
vcm_tunnel_save(array_merge(vcm_tunnel('t1'), array('key_date' => date('Y-m-d', time() - 280 * 86400))));
$s1 = vcm_tunnel_status(vcm_tunnel('t1'), $ctx);
check($s1['key_age_days'] === 280 && $s1['key_expires_in'] === 20, 'key age and expiry');
check(vcm_tunnel_status(vcm_tunnel('t2'), $ctx)['key_age_days'] === 0, 'fresh key');

// gateway down / unknown
putenv('GW_STATUS=GWV4_WVPN_FRA_PRIV:down:0:100');
check(vcm_tunnel_status(vcm_tunnel('t1'), vcm_status_context())['gw_status'] === 'down', 'gateway down');
putenv('GW_STATUS=');
check(vcm_tunnel_status(vcm_tunnel('t1'), vcm_status_context())['gw_status'] === 'unknown', 'gateway without dpinger: unknown');

// disabled interface → tunnel disabled
config_del_path('interfaces/opt4/enable');
$s2 = vcm_tunnel_status(vcm_tunnel('t2'), vcm_status_context());
check(!$s2['enabled'] && $s2['tunnel'] === 'disabled', 'disabled tunnel');

// missing objects
config_del_path('interfaces/opt3');
$s1 = vcm_tunnel_status(vcm_tunnel('t1'), vcm_status_context());
check(!$s1['present'] && $s1['missing'] === array('interface') && !$s1['enabled'], 'missing interface');
config_set_path('openvpn/openvpn-client', array());
check(in_array('client', vcm_tunnel_status(vcm_tunnel('t2'), vcm_status_context())['missing'], true), 'missing client');
