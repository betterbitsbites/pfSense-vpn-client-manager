<?php
require_once(__DIR__ . '/_boot.php');
/* interface and OpenVPN client removed by hand in pfSense: deleting the tunnel
   removes what is left (gateway, own NAT rules, the record) */
vcm_test_two_tunnels();
$t2 = vcm_tunnel('t2');
config_del_path("interfaces/{$t2['if_key']}");
config_set_path('openvpn/openvpn-client', array());
$p = vcm_action_plan('delete', array('t2'));
check($p['errors'] === array() && $p['blocked'] === array() && $p['done'] === array('t2'), 'delete allowed');
ob_start();
vcm_paths_execute($p, 'x');
ob_end_clean();
$left = 0;
foreach ((array)config_get_path('nat/outbound/rule', array()) as $r) {
	$left += (vcm_marker_parse((string)($r['descr'] ?? '')) === 't2') ? 1 : 0;
}
$gw = array_filter((array)config_get_path('gateways/gateway_item', array()), function ($g) use ($t2) { return $g['name'] === $t2['gw_name']; });
check(vcm_tunnel('t2') === null && $left === 0 && $gw === array(), 'record, NAT rules and gateway gone');
check(strpos(implode(' ', $GLOBALS['vcm_call_log']), 'openvpn_delete') === false && strpos(implode(' ', $GLOBALS['vcm_call_log']), 'interface_bring_down') === false, 'nothing taken down that is gone');
