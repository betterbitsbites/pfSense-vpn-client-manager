<?php
require_once(__DIR__ . '/_boot.php');
/* edit the VLANs of tunnels: own NAT rules are added and removed; a VLAN whose
   firewall rules still send traffic to the tunnel's gateway is not removed */
vcm_test_two_tunnels();
$t1 = vcm_tunnel('t1');

// add opt2, remove opt1
$p = vcm_vlan_plan(array('t1'), array('lan', 'opt2'));
check($p['errors'] === array() && $p['blocked'] === array(), 'plan ok');
$nat = $p['paths']['nat/outbound/rule'];
$mine = function ($nat, $tid) {
	$v = array();
	foreach ($nat as $r) {
		if (vcm_marker_parse((string)($r['descr'] ?? '')) === $tid) {
			$v[] = $r['source']['network'];
		}
	}
	sort($v);
	return $v;
};
check($mine($nat, 't1') === array('lan', 'lan', 'opt2', 'opt2'), 'opt2 added, opt1 removed (two rules each)');
check(count($mine($nat, 't2')) === 4, 'other tunnel untouched');
check(($p['tunnels'][0]['vlans'] ?? '') === 'lan,opt2', 'tunnel record');
$kinds = array_count_values(array_map(function ($c) { return $c['action']; }, $p['changes']));
check(($kinds['new'] ?? 0) === 2 && ($kinds['remove'] ?? 0) === 2, 'change list');

// nothing to do
check(vcm_vlan_plan(array('t1'), array('lan', 'opt1'))['errors'] !== array(), 'no change: error');
check(vcm_vlan_plan(array('t1'), array('nosuch'))['errors'] !== array(), 'unknown interface refused');

// a firewall rule on opt1 routes to the gateway: opt1 stays
config_set_path('filter/rule', array(array('interface' => 'opt1', 'gateway' => $t1['gw_name'], 'descr' => 'opt1 via VPN')));
$p = vcm_vlan_plan(array('t1', 't2'), array('lan'));
check(isset($p['blocked']['t1']) && strpos(implode(' ', $p['blocked']['t1']), 'opt1 via VPN') !== false, 't1 blocked by the rule');
check(!isset($p['blocked']['t2']) && count($mine($p['paths']['nat/outbound/rule'], 't2')) === 2, 't2 still changed');

// page: form, preview, execute
$cfg = $GLOBALS['config'];
$o = render_page('vpn_vcm_overview.php', array('act' => 'vlans:t2'), array(), $cfg);
check(strpos($o, 'HEADER: Location: vpn_vcm_overview.php?vlans=t2') !== false, 'row button opens the form');
$o = render_page('vpn_vcm_overview.php', array(), array('vlans' => 't2'), $cfg);
check(preg_match('/name="vlan_set\[\]" value="lan" checked/', $o) === 1 && preg_match('/name="vlan_set\[\]" value="opt2">/', $o) === 1, 'form pre-checked with the current VLANs');
$o = render_page('vpn_vcm_overview.php', array('execute_vlans' => '1', 'vlan_set' => array('lan', 'opt1', 'opt2')), array('vlans' => 't2'), $cfg);
check(substr_count($o, 'WRITE_CONFIG:') === 1 && strpos($o, 'INFO[success]') !== false, 'executed');
check(count($mine($GLOBALS['page_cfg']['nat']['outbound']['rule'], 't2')) === 6, 'opt2 added on the box');
$marks = 0;
foreach ($GLOBALS['page_cfg']['installedpackages']['vpnclientmanager']['tunnels']['item'] as $x) {
	$GLOBALS['config'] = $GLOBALS['page_cfg'];
	$marks += count(vcm_soll_diff($x));
}
check($marks === 0, 'no manual-change marks after the package changed the VLANs');
