<?php
// 0.4.4: OpenVPN clients that are not running after create/activate are restarted; version on every tab
require_once(__DIR__ . '/_boot.php');
$after = function ($log, $fn, $later) {
	$a = $b = -1;
	foreach ($log as $i => $l) {
		if (strpos($l, $fn . '(') === 0) {
			$a = $i;
		}
		if (strpos($l, $later . '(') === 0 && $b < 0) {
			$b = $i;
		}
	}
	return $a > $b && $b >= 0;
};
// import: client not running afterwards → restarted at the end
vcm_test_two_tunnels(array('us_nyc.ovpn'));
$GLOBALS['vcm_call_log'] = array();
$t = vcm_tunnel('t1');
ob_start();
vcm_paths_execute(vcm_action_plan('disable', array('t1')), 'x');
$GLOBALS['vcm_call_log'] = array();
$r = vcm_paths_execute(vcm_action_plan('enable', array('t1')), 'x');
ob_end_clean();
$log = $GLOBALS['vcm_call_log'];
check(in_array('openvpn_restart_by_vpnid(["client","' . $t['ovpn_vpnid'] . '"])', $log, true), 'activate: client not running → restarted (log: ' . implode(' ', $log) . ')');
check($after($log, 'openvpn_restart_by_vpnid', 'filter_configure'), 'restart comes after all other reloads');
// deactivate: no restart
$GLOBALS['vcm_call_log'] = array();
ob_start();
vcm_paths_execute(vcm_action_plan('disable', array('t1')), 'x');
ob_end_clean();
check(!preg_grep('/^openvpn_restart_by_vpnid/', $GLOBALS['vcm_call_log']), 'deactivate: no restart');
// running client: no extra restart
putenv('OVPN_UP=1');
$GLOBALS['vcm_call_log'] = array();
ob_start();
vcm_paths_execute(vcm_action_plan('enable', array('t1')), 'x');
ob_end_clean();
check(!preg_grep('/^openvpn_restart_by_vpnid/', $GLOBALS['vcm_call_log']), 'running client: no extra restart');
putenv('OVPN_UP');
// import of a new client: restarted too
$F = __DIR__ . '/fixtures';
ob_start();
$b = vcm_batch_create('e1', array(array('name' => 'random.ovpn', 'content' => file_get_contents("$F/random.ovpn"))));
foreach ($b['rows'] as $i => $x) {
	$b['rows'][$i]['include'] = true;
}
$b['options']['vlans'] = array('lan');
vcm_batch_save($b);
$GLOBALS['vcm_call_log'] = array();
$res = vcm_batch_execute($b);
ob_end_clean();
check(!empty($res['ok']) && (bool)preg_grep('/^openvpn_restart_by_vpnid/', $GLOBALS['vcm_call_log']), 'import: new client restarted when not running');
// version on every tab
foreach (array('vpn_vcm_overview.php', 'vpn_vcm_import.php', 'vpn_vcm_providers.php', 'vpn_vcm_settings.php', 'vpn_vcm_natclean.php') as $pg) {
	$o = render_page($pg, array(), array(), $GLOBALS['config']);
	check(strpos($o, 'VPN Client Manager ' . VCM_VERSION) !== false, "version shown on $pg");
}
