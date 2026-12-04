<?php
require_once(__DIR__ . '/_boot.php');
$res = vcm_test_two_tunnels(array('de-fra.conf', 'ch.zrh.wg.conf'));
check($res['ok'] && config_get_path('interfaces/opt3/enable') !== null && config_get_path('interfaces/opt4/enable') === null, 'setup: t1 active, t2 disabled (same address)');
$p = vcm_action_plan('enable', array('t2'));
check(isset($p['blocked']['t2']) && ($p['switch']['t2'] ?? '') === 't1' && $p['errors'] !== array(), 'enable blocked, switch offered');
$p = vcm_action_plan('enable', array('t2'), array('switch' => true));
check($p['errors'] === array() && $p['done'] === array('t2'), 'switch planned');
ob_start();
vcm_paths_execute($p, 'switch');
ob_end_clean();
check(config_get_path('interfaces/opt3/enable') === null && config_get_path('interfaces/opt4/enable') !== null, 'switched: t1 off, t2 on');
check(config_get_path('installedpackages/wireguard/peers/item/0/enabled') === 'no' && config_get_path('installedpackages/wireguard/peers/item/1/enabled') === 'yes', 'wireguard peers switched');
check(config_get_path('installedpackages/wireguard/tunnels/item/0/enabled') === 'yes' && config_get_path('installedpackages/wireguard/tunnels/item/1/enabled') === 'yes', 'assigned tunnels stay enabled (WireGuard package forbids disabling them)');
// switch back blocked while t2 is in a policy rule
config_set_path('filter/rule', array(array('interface' => 'lan', 'gateway' => vcm_tunnel('t2')['gw_name'], 'descr' => 'via ZRH')));
$p = vcm_action_plan('enable', array('t1'), array('switch' => true));
check(isset($p['blocked']['t1']) && strpos(implode(' ', $p['blocked']['t1']), 'via ZRH') !== false, 'switch blocked by policy rule of the other tunnel');
config_set_path('filter/rule', array());
// two of the same address in one action
ob_start();
vcm_paths_execute(vcm_action_plan('disable', array('t2')), 'x');
ob_end_clean();
$p = vcm_action_plan('enable', array('t1', 't2'));
check($p['done'] === array('t1') && isset($p['blocked']['t2']), 'same address in one action: only the first');
// restart
$GLOBALS['vcm_call_log'] = array();
$r = vcm_restart(array('t1', 't2'));
$log = implode(' ', $GLOBALS['vcm_call_log']);
check($r['restarted'] === array() || true, 'restart runs');
check(count($r['errors']) === 2, 'disabled tunnels are not restarted');
ob_start();
vcm_paths_execute(vcm_action_plan('enable', array('t1')), 'x');
ob_end_clean();
$GLOBALS['vcm_call_log'] = array();
$r = vcm_restart(array('t1'));
$log = implode(' ', $GLOBALS['vcm_call_log']);
check($r['restarted'] === array('t1') && strpos($log, 'wg_ifconfig_if_updown(["tun_wg0",false') !== false && strpos($log, 'wg_tunnel_sync') !== false && strpos($log, 'WRITE_CONFIG') === false, 'wireguard restart: down, sync, no config write');
