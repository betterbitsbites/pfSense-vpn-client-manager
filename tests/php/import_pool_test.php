<?php
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';
ob_start();
vcm_provider_save(array('name' => 'Privado', 'short' => 'PRIV'));
vcm_entry_save(array('provider' => 'p1', 'suffix' => 'Home', 'last_vlans' => 'lan', 'ovpn_user' => 'u', 'ovpn_pass' => 'p'));
ob_end_clean();
config_set_path('gateways/gateway_item', array(array('name' => 'GW_X', 'interface' => 'opt1', 'gateway' => '10.9.0.1', 'monitor' => '9.9.9.1')));
$up = function ($names) use ($F) {
	return array_map(function ($n) use ($F) {
		return array('name' => $n, 'content' => file_get_contents("$F/$n"));
	}, $names);
};

// no pool: as before, no question
$b = vcm_batch_create('e1', $up(array('de-fra.conf', 'us_nyc.ovpn')));
check(array_column($b['rows'], 'monitor') === array('', ''), 'no pool: no monitor');
foreach ($b['rows'] as $i => $r) {
	$b['rows'][$i]['include'] = true;
}
$b['options']['vlans'] = array('lan');
check(!preg_grep('/monitor IP/i', vcm_batch_errors($b)), 'no pool: no question');

// pool with one used and two free IPs, three servers
vcm_pool_set(array(array('ip' => '9.9.9.1'), array('ip' => '9.9.9.2'), array('ip' => '9.9.9.3', 'ping' => 'fail'), array('ip' => '9.9.9.4')));
$b = vcm_batch_create('e1', $up(array('de-fra.conf', 'us_nyc.ovpn', 'ch.zrh.wg.conf')));
check(array_column($b['rows'], 'monitor') === array('9.9.9.2', '9.9.9.4', ''), 'free IPs handed out in pool order, never twice, used and silent skipped (got ' . json_encode(array_column($b['rows'], 'monitor')) . ')');
foreach ($b['rows'] as $i => $r) {
	$b['rows'][$i]['include'] = true;
}
$b['options']['vlans'] = array('lan');
check((bool)preg_grep('/no free monitor IP/', vcm_batch_errors($b)), 'pool short: create blocked until a choice is made');
$b = vcm_batch_apply_post($b, array('no_monitor_shown' => '1', 'no_monitor' => 'create'));
check(!empty($b['options']['no_monitor_ok']) && !preg_grep('/no free monitor IP/', vcm_batch_errors($b)), 'choice "without monitoring" lifts the block');
$b = vcm_batch_apply_post($b, array('no_monitor_shown' => '1', 'no_monitor' => 'stop'));
check(empty($b['options']['no_monitor_ok']), 'choice "stop" blocks again');

// page shows the choice
ob_start();
vcm_batch_save($b);
ob_end_clean();
$o = render_page('vpn_vcm_import.php', array(), array('batch' => $b['id']), $GLOBALS['config']);
check(!preg_match($bad, $o) && strpos($o, 'name="no_monitor"') !== false && strpos($o, '9.9.9.2') !== false, 'preview offers the choice and shows pool IPs');

// update keeps its monitor IP
vcm_test_two_tunnels(array('de-fra.conf'), '9.9.9.7');
$b = vcm_batch_create('e1', $up(array('de-fra.conf')));
check($b['rows'][0]['dup_tunnel'] !== '' && $b['rows'][0]['monitor'] === '9.9.9.7', 'update keeps its monitor IP');
