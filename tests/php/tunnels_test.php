<?php
require_once(__DIR__ . '/_boot.php');
// tunnel_save_assigns_id
$id = vcm_tunnel_save(array('entry' => 'e1', 'type' => 'wg', 'gw_name' => 'GW_A', 'if_key' => 'opt5', 'wg_name' => 'tun_wg0'));
check($id === 't1' && vcm_tunnel('t1')['gw_name'] === 'GW_A', 'tunnel save assigns id');
$id2 = vcm_tunnel_save(array('entry' => 'e1', 'type' => 'ovpn', 'gw_name' => 'GW_B', 'if_key' => 'opt6', 'ovpn_vpnid' => '3'));
check($id2 === 't2', 'second id');
// tunnel_save_updates
$t = vcm_tunnel('t1');
$t['monitor'] = '9.9.9.9';
check(vcm_tunnel_save($t) === 't1' && vcm_tunnel('t1')['monitor'] === '9.9.9.9' && count(vcm_tunnels()) === 2, 'tunnel save updates');
check(vcm_tunnel('t9') === null, 'unknown tunnel');
// tunnel_by_object
check(vcm_tunnel_by_object('gw', 'gw_b')['id'] === 't2', 'by gateway name, case-insensitive');
check(vcm_tunnel_by_object('if', 'opt5')['id'] === 't1', 'by interface');
check(vcm_tunnel_by_object('wg', 'tun_wg0')['id'] === 't1', 'by wg name');
check(vcm_tunnel_by_object('vpnid', '3')['id'] === 't2', 'by vpnid');
check(vcm_tunnel_by_object('gw', 'nope') === null, 'by object: none');
// call_logs
$GLOBALS['vcm_call_log'] = array();
$r = vcm_call('vcm_test_missing_fn', 1);
check($r === null && $GLOBALS['vcm_call_log'] === array('missing vcm_test_missing_fn'), 'missing function logged');
vcm_call('filter_configure');
check(end($GLOBALS['vcm_call_log']) === 'filter_configure([])', 'stub call logged');
