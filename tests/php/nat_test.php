<?php
require_once(__DIR__ . '/_boot.php');
// stub interfaces: wan, lan 10.0.10.0/24, opt1 10.0.20.0/24, opt2 10.0.30.0/24; add VPN opt5, opt6
config_set_path('interfaces/opt5', array('descr' => 'I_WVPN_FRA_PRIV', 'if' => 'tun_wg0'));
config_set_path('interfaces/opt6', array('descr' => 'I_WVPN_AMS_PRIV', 'if' => 'tun_wg1'));
$order = vcm_interface_order();
check($order === array('wan', 'lan', 'opt1', 'opt2', 'opt5', 'opt6'), 'interface order');

// rules_like_automatic
list($isa, $gen) = vcm_nat_rules_for('opt1', 'opt5', '[VCM:t1]', 'IOT');
check($isa === array('interface' => 'opt5', 'source' => array('network' => 'opt1'), 'destination' => array('any' => ''),
	'ipprotocol' => 'inet', 'dstport' => '500', 'target' => 'opt5ip', 'staticnatport' => '', 'descr' => '[VCM:t1] ISAKMP IOT'), 'isakmp rule');
check($gen === array('interface' => 'opt5', 'source' => array('network' => 'opt1'), 'destination' => array('any' => ''),
	'ipprotocol' => 'inet', 'target' => 'opt5ip', 'descr' => '[VCM:t1] IOT'), 'general rule');

// sort_key_order
check(vcm_nat_sort_key($isa, $order) === array(2, 0, 4), 'sort key isakmp');
check(vcm_nat_sort_key($gen, $order) === array(2, 1, 4), 'sort key general');
$wanrule = array('interface' => 'wan', 'source' => array('network' => '10.0.20.0/24'), 'target' => 'wanip');
check(vcm_nat_sort_key($wanrule, $order) === array(2, 1, 0), 'subnet maps to interface, wan first');
check(vcm_nat_sort_key(array('interface' => 'wan', 'source' => array('network' => '192.168.0.0/23')), $order)[0] === 999, 'unknown source last');

$ids = function ($rules) { return array_map(function ($r) { return $r['descr']; }, $rules); };
// insert_into_empty
$r = vcm_nat_insert(array(), array($isa, $gen), $order);
check($ids($r) === array('[VCM:t1] ISAKMP IOT', '[VCM:t1] IOT'), 'insert into empty');
// insert_between_sources
$mk = function ($src, $if, $d, $isakmp = false) {
	$x = array('interface' => $if, 'source' => array('network' => $src), 'destination' => array('any' => ''), 'target' => "{$if}ip", 'descr' => $d);
	if ($isakmp) { $x['dstport'] = '500'; $x['staticnatport'] = ''; }
	return $x;
};
$rules = array($mk('lan', 'wan', 'lan-wan-isa', true), $mk('lan', 'wan', 'lan-wan'), $mk('opt2', 'wan', 'g-wan-isa', true), $mk('opt2', 'wan', 'g-wan'));
$r = vcm_nat_insert($rules, array($isa, $gen), $order);
check($ids($r) === array('lan-wan-isa', 'lan-wan', '[VCM:t1] ISAKMP IOT', '[VCM:t1] IOT', 'g-wan-isa', 'g-wan'), 'insert between sources');
// insert_isakmp_before_general
$rules = array($mk('opt1', 'wan', 'iot-wan-isa', true), $mk('opt1', 'wan', 'iot-wan'));
$r = vcm_nat_insert($rules, array($isa, $gen), $order);
check($ids($r) === array('iot-wan-isa', '[VCM:t1] ISAKMP IOT', 'iot-wan', '[VCM:t1] IOT'), 'isakmp block before general block');
// insert_keeps_foreign_order (unsorted foreign rules stay as they are)
$rules = array($mk('opt2', 'wan', 'g-wan'), $mk('lan', 'wan', 'lan-wan'));
$r = vcm_nat_insert($rules, array($gen), $order);
check(array_slice($ids($r), 0, 1) === array('g-wan') && in_array('lan-wan', $ids($r), true) && array_search('g-wan', $ids($r)) < array_search('lan-wan', $ids($r)), 'foreign order kept');
// insert_not_before_overlapping_same_target
$rules = array($mk('lan', 'wan', 'lan-wan'), $mk('opt2', 'wan', 'g-wan'));
$any = array('interface' => 'opt5', 'source' => array('any' => ''), 'destination' => array('any' => ''), 'target' => 'opt5ip', 'descr' => 'user-any-vpn');
$rules[] = $any;
$r = vcm_nat_insert($rules, array($gen), $order);
check(array_search('user-any-vpn', $ids($r)) < array_search('[VCM:t1] IOT', $ids($r)), 'not before overlapping rule with same target');
// two new tunnels, two vlans each
list($i2, $g2) = vcm_nat_rules_for('lan', 'opt6', '[VCM:t2]', 'LAN');
$r = vcm_nat_insert(array(), array($isa, $gen, $i2, $g2), $order);
check($ids($r) === array('[VCM:t2] ISAKMP LAN', '[VCM:t2] LAN', '[VCM:t1] ISAKMP IOT', '[VCM:t1] IOT'), 'several new rules sorted');

// overlap
check(vcm_nat_sources_overlap(array('any' => ''), array('network' => 'lan')) && vcm_nat_sources_overlap(array('network' => 'lan'), array('network' => '10.0.0.0/16')) && !vcm_nat_sources_overlap(array('network' => 'lan'), array('network' => 'opt1')), 'source overlap');

// mode
config_set_path('nat/outbound/mode', 'automatic');
check(vcm_nat_mode_change() === 'hybrid', 'automatic -> hybrid');
config_del_path('nat/outbound/mode');
check(vcm_nat_mode_change() === 'hybrid', 'empty -> hybrid');
config_set_path('nat/outbound/mode', 'advanced');
check(vcm_nat_mode_change() === null && vcm_nat_mode_error() === '', 'advanced kept');
config_set_path('nat/outbound/mode', 'disabled');
check(vcm_nat_mode_change() === null && vcm_nat_mode_error() !== '', 'disabled is an error');
