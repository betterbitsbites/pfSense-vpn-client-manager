<?php
require_once(__DIR__ . '/_boot.php');
/* a floating rule of ShaperClassGen names the tunnel interface among others */
vcm_test_two_tunnels();
$t2 = vcm_tunnel('t2');
config_set_path('filter/rule', array(array('descr' => 'SCG Gate GWV4_WAN_DVB+5 ILAN_qDefault', 'floating' => 'yes',
	'interface' => "wan,{$t2['if_key']}", 'gateway' => 'GW_WANDVB')));
$p = vcm_action_plan('delete', array('t2'));
check(isset($p['blocked']['t2']) && strpos(implode(' ', $p['blocked']['t2']), 'ShaperClassGen') !== false, 'existing interface: blocked, ShaperClassGen named');
// interface removed by hand: rules that still name it do not block
config_del_path("interfaces/{$t2['if_key']}");
$p = vcm_action_plan('delete', array('t2'));
check($p['blocked'] === array() && $p['done'] === array('t2'), 'interface already gone: rules naming it do not block');
