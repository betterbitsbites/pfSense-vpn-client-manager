<?php
require_once(__DIR__ . '/_boot.php');
/* outbound NAT rules on a tunnel interface without the tunnel's marker block its deletion; they can be removed first */
vcm_test_two_tunnels();
$t1 = vcm_tunnel('t1');
$own = count(config_get_path('nat/outbound/rule', array()));
config_set_path('nat/outbound/rule', array_merge(config_get_path('nat/outbound/rule', array()), array(
	array('interface' => $t1['if_key'], 'source' => array('network' => 'lan'), 'destination' => array('any' => ''), 'descr' => ''),
	array('interface' => $t1['if_key'], 'source' => array('network' => '10.0.9.0/24'), 'destination' => array('any' => ''), 'descr' => 'Manual created rule - old'),
	array('interface' => 'wan', 'source' => array('network' => '10.0.9.0/24'), 'destination' => array('any' => ''), 'descr' => 'keep me'))));
check(count(vcm_foreign_nat($t1)) === 2 && vcm_foreign_nat(vcm_tunnel('t2')) === array(), 'two foreign rules on t1, none on t2');
check(strpos(implode(' ', vcm_foreign_nat($t1)), '#' . ($own + 1) . ' (source') === 0, 'rule without description is labelled with number and source');

$p = vcm_action_plan('delete', array('t1'));
check(isset($p['blocked']['t1']), 'delete blocked by the foreign rules');
$cfg = $GLOBALS['config'];
$o = render_page('vpn_vcm_overview.php', array(), array('confirm' => 'delete', 'ids' => 't1'), $cfg);
check(strpos($o, 'confirm=foreignnat&amp;ids=t1') !== false, 'blocked delete offers removing the NAT rules');

$p = vcm_action_plan('foreignnat', array('t1'));
check($p['done'] === array('t1') && count($p['changes']) === 2, 'plan removes two rules');
$descrs = array_column($p['paths']['nat/outbound/rule'], 'descr');
check(in_array('keep me', $descrs, true) && !in_array('Manual created rule - old', $descrs, true) && count($descrs) === $own + 1, 'own and other rules stay');
check(vcm_action_plan('foreignnat', array('t2'))['errors'] !== array(), 'nothing to do on t2');

$o = render_page('vpn_vcm_overview.php', array('execute' => '1'), array('confirm' => 'foreignnat', 'ids' => 't1'), $cfg);
check(substr_count($o, 'WRITE_CONFIG:') === 1 && count($GLOBALS['page_cfg']['nat']['outbound']['rule']) === $own + 1, 'executed');
$GLOBALS['config'] = $GLOBALS['page_cfg'];
check(!isset(vcm_action_plan('delete', array('t1'))['blocked']['t1']), 'delete no longer blocked');

/* monitor IP: rules with their own gateway do not block */
$GLOBALS['config'] = $cfg;
$mon = '1.1.1.7';
config_set_path('filter/rule', array(
	array('interface' => 'lan', 'gateway' => 'GW_WANDVB', 'destination' => array('address' => $mon), 'descr' => 'with gateway'),
	array('interface' => 'lan', 'destination' => array('address' => $mon), 'descr' => 'routing table')));
$u = implode(' ', vcm_monitor_usage($mon));
check(strpos($u, 'routing table') !== false && strpos($u, 'with gateway') === false, 'only the rule without its own gateway is named');
