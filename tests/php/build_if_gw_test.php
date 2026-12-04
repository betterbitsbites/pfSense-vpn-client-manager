<?php
// env: DEFAULT_GW=GW_WANDVB
require_once(__DIR__ . '/_boot.php');
// if_wg_static32 / if_ovpn_none
$i = vcm_build_interface('wg', 'tun_wg1', 'I_WVPN_FRA_PRIV', '10.64.0.2/32', 'GWV4_WVPN_FRA_PRIV', true);
check($i === array('descr' => 'I_WVPN_FRA_PRIV', 'if' => 'tun_wg1', 'enable' => '', 'ipaddr' => '10.64.0.2', 'subnet' => '32', 'gateway' => 'GWV4_WVPN_FRA_PRIV'), 'wg interface static /32');
$i = vcm_build_interface('ovpn', 'ovpnc3', 'I_OVPN_NYC_PRIV', '', 'GWV4_OVPN_NYC_PRIV', false);
check($i === array('descr' => 'I_OVPN_NYC_PRIV', 'if' => 'ovpnc3'), 'ovpn interface without ip, disabled');
// gw_wg_own_ip / gw_ovpn_dynamic / monitor
$g = vcm_build_gateway('wg', 'opt5', 'GWV4_WVPN_FRA_PRIV', '10.64.0.2', '9.9.9.9', '[VCM:t1] de_fra', true);
check($g['interface'] === 'opt5' && $g['gateway'] === '10.64.0.2' && $g['name'] === 'GWV4_WVPN_FRA_PRIV' && $g['weight'] === '1' && $g['ipprotocol'] === 'inet', 'wg gateway own ip');
check($g['monitor'] === '9.9.9.9' && !isset($g['monitor_disable']) && $g['descr'] === '[VCM:t1] de_fra' && !isset($g['disabled']), 'monitor set');
$g = vcm_build_gateway('ovpn', 'opt6', 'GWV4_OVPN_NYC_PRIV', '', '', 'x', false);
check($g['gateway'] === 'dynamic' && isset($g['monitor_disable']) && !isset($g['monitor']) && isset($g['disabled']), 'ovpn dynamic, monitoring off, disabled');
check(vcm_gateway_errors('10.64.0.2', '10.64.0.2') !== array() && vcm_gateway_errors('10.64.0.2', '9.9.9.9') === array() && vcm_gateway_errors('', 'x.y') !== array(), 'monitor errors');
// name_errors
check(vcm_name_errors('GWV4_WVPN_FRA_PRIV', 'gw') === array(), 'valid name');
check(vcm_name_errors(str_repeat('A', 26), 'if_ovpn') !== array() && vcm_name_errors(str_repeat('A', 25), 'if_ovpn') === array(), 'ovpn interface max 25');
check(vcm_name_errors(str_repeat('A', 32), 'gw') !== array() && vcm_name_errors('A-B', 'if') !== array() && vcm_name_errors('', 'gw') !== array(), 'length, chars, empty');
check(vcm_name_errors('any', 'if') !== array() && vcm_name_errors('LAN', 'gw') !== array(), 'reserved words and interface names');
// default gateway proposal
config_set_path('gateways/gateway_item', array(array('name' => 'GW_WANDVB', 'interface' => 'wan', 'gateway' => 'dynamic')));
config_set_path('gateways/defaultgw4', '');
check(vcm_default_gw_proposal() === array('current' => 'GW_WANDVB'), 'proposal when automatic');
config_set_path('gateways/defaultgw4', 'GW_WANDVB');
check(vcm_default_gw_proposal() === null, 'no proposal when set');
config_set_path('gateways/defaultgw4', '-');
check(vcm_default_gw_proposal() === null, 'no proposal when none');
