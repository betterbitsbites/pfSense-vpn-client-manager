<?php
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';
ob_start();
vcm_provider_save(array('name' => 'Privado', 'short' => 'PRIV'));
vcm_entry_save(array('provider' => 'p1', 'suffix' => 'Home'));
vcm_provider_save(array('name' => 'Surfshark', 'short' => 'SURF'));
vcm_entry_save(array('provider' => 'p2', 'suffix' => 'Main'));
ob_end_clean();
$entry = vcm_entry('e1');
$prov = vcm_provider('p1');
$set = vcm_settings();
$wgfile = array('name' => 'de-fra.conf', 'type' => 'wg', 'parsed' => vcm_parse_wg(file_get_contents("$F/de-fra.conf")));
$ovfile = array('name' => 'us_nyc.ovpn', 'type' => 'ovpn', 'parsed' => vcm_parse_ovpn(file_get_contents("$F/us_nyc.ovpn")));
$row = array('n' => 1, 'country' => 'DE', 'city_code' => 'FRA');

// row_names_default
$n = vcm_row_names($row, $wgfile, $entry, $prov, $set);
check($n['gw_name'] === 'GWV4_WVPN_FRA_PRIV' && $n['if_name'] === 'I_WVPN_FRA_PRIV', 'wg names by schema');
check($n['descr'] === 'de_fra', 'descr from file name');
$n = vcm_row_names(array('n' => 1, 'country' => 'DE', 'city_code' => ''), $ovfile, $entry, $prov, $set);
check($n['gw_name'] === 'GWV4_OVPN_DE_PRIV', 'ovpn with country only');
$n = vcm_row_names(array('n' => 1, 'country' => '', 'city_code' => ''), $wgfile, $entry, $prov, $set);
check($n['gw_name'] === 'GWV4_WVPN_XX_PRIV', 'unknown location XX');
$n = vcm_row_names(array('n' => 3, 'country' => 'DE', 'city_code' => 'FRA'), $wgfile, $entry, $prov, array_merge($set, array('naming_method' => 'prefix', 'type_suffix' => 'on')));
check($n['descr'] === 'VPN_03_WG', 'descr prefix + number + suffix');
$n = vcm_row_names($row, $wgfile, $entry, $prov, array_merge($set, array('naming_method' => 'endpoint')));
check($n['descr'] === 'de_fra_example_vpn_test', 'descr from endpoint');
$n = vcm_row_names($row, $ovfile, $entry, $prov, array_merge($set, array('naming_method' => 'endpoint')));
check($n['descr'] === 'us_nyc_1_example_vpn_test', 'descr from first remote');

// names_unique_*
$r = array('include' => true, 'dup_action' => 'update', 'dup_tunnel' => '', 'manual_names' => false, 'errors' => array(),
	'gw_name' => 'GWV4_WVPN_FRA_PRIV', 'if_name' => 'I_WVPN_FRA_PRIV');
$u = vcm_rows_make_unique(array($r), array('gw' => array('gwv4_wvpn_fra_priv'), 'if' => array()));
check($u[0]['gw_name'] === 'GWV4_WVPN_FRA_PRIV2' && $u[0]['if_name'] === 'I_WVPN_FRA_PRIV', 'unique against config');
$u = vcm_rows_make_unique(array($r, $r), array('gw' => array(), 'if' => array()));
check($u[0]['gw_name'] === 'GWV4_WVPN_FRA_PRIV' && $u[1]['gw_name'] === 'GWV4_WVPN_FRA_PRIV2' && $u[1]['if_name'] === 'I_WVPN_FRA_PRIV2', 'unique in batch');
$skip = array_merge($r, array('include' => false));
$u = vcm_rows_make_unique(array($skip, $r), array('gw' => array(), 'if' => array()));
check($u[1]['gw_name'] === 'GWV4_WVPN_FRA_PRIV', 'excluded rows do not take names');
$man = array_merge($r, array('manual_names' => true));
$u = vcm_rows_make_unique(array($r, $man), array('gw' => array(), 'if' => array()));
check($u[1]['gw_name'] === 'GWV4_WVPN_FRA_PRIV' && count($u[1]['errors']) === 2, 'manual conflict is an error, not renamed');
$u = vcm_rows_make_unique(array($man), array('gw' => array(), 'if' => array()));
check($u[0]['errors'] === array(), 'manual without conflict ok');

// names_unique_update_keeps_own
config_set_path('gateways/gateway_item', array(array('name' => 'GWV4_WVPN_FRA_PRIV', 'interface' => 'opt5')));
config_set_path('interfaces/opt5', array('descr' => 'I_WVPN_FRA_PRIV', 'if' => 'tun_wg0'));
vcm_list_set('tunnels', array(array('id' => 't1', 'entry' => 'e1', 'filename' => 'de-fra.conf', 'gw_name' => 'GWV4_WVPN_FRA_PRIV', 'if_key' => 'opt5')));
$taken = vcm_taken_names();
check(in_array('GWV4_WVPN_FRA_PRIV', $taken['gw'], true) && in_array('I_WVPN_FRA_PRIV', $taken['if'], true) && in_array('LAN', $taken['if'], true), 'taken names from config');
$u = vcm_rows_make_unique(array(array_merge($r, array('dup_tunnel' => 't1', 'dup_action' => 'update'))), $taken);
check($u[0]['gw_name'] === 'GWV4_WVPN_FRA_PRIV' && $u[0]['if_name'] === 'I_WVPN_FRA_PRIV', 'update keeps own names');
$u = vcm_rows_make_unique(array(array_merge($r, array('dup_tunnel' => 't1', 'dup_action' => 'new'))), $taken);
check($u[0]['gw_name'] === 'GWV4_WVPN_FRA_PRIV2', 'new copy gets new name');

// duplicate
check(vcm_find_duplicate('DE-FRA.conf', 'e1') === 't1', 'duplicate by file name, case-insensitive');
check(vcm_find_duplicate('de-fra.conf', 'e2') === '', 'duplicate only in same entry');

// lan_interfaces
$lan = vcm_lan_interfaces();
check(array_keys($lan) === array('lan', 'opt1', 'opt2'), 'lan interfaces: no WAN, no VPN');
check($lan['lan']['subnet'] === '10.0.10.0/24' && $lan['opt1']['descr'] === 'IOT', 'lan subnet and descr');

// key_validity
$k = vcm_key_validity_default(vcm_entry('e2'), vcm_provider_value_find('Surfshark'));
check($k['value'] === '7' && $k['source'] === 'known' && $k['warning'] !== '', 'known short validity with warning');
$k = vcm_key_validity_default(array_merge(vcm_entry('e2'), array('key_validity_days' => '30')), array('key_validity_days' => 365, 'names' => array('Proton')));
check($k['value'] === '30' && $k['source'] === 'entry' && $k['hint'] !== '' && $k['warning'] === '', 'entry value differs from known: hint');
$k = vcm_key_validity_default($entry, null);
check($k['value'] === '' && $k['source'] === '' && $k['hint'] === '' && $k['warning'] === '', 'nothing known');
$k = vcm_key_validity_default($entry, array('key_validity_days' => 0, 'names' => array('hide.me')));
check($k['value'] === '0' && $k['warning'] !== '', 'per connection warns');

// vlan_default
$v = vcm_vlan_default(array_merge($entry, array('last_vlans' => 'lan,opt9', 'last_vlans_mode' => 'same')), $lan);
check($v['mode'] === 'same' && $v['vlans'] === array('lan') && $v['dropped'] === array('opt9'), 'vlan default drops missing');
$v = vcm_vlan_default(array_merge($entry, array('last_vlans' => 'lan', 'last_vlans_mode' => 'per_tunnel')), $lan);
check($v['mode'] === 'per_tunnel' && $v['vlans'] === array(), 'per tunnel: nothing preselected');

// shared_key
$p1 = vcm_parse_wg(file_get_contents("$F/de-fra.conf"));
$p2 = vcm_parse_wg(str_replace('de-fra', 'nl-ams', file_get_contents("$F/de-fra.conf")));
check(vcm_shared_wg_key(array($p1, $p2)) === array('address' => '10.64.0.2/32'), 'shared key detected');
$p3 = $p2; $p3['private_key'] = base64_encode(str_repeat('b', 32));
check(vcm_shared_wg_key(array($p1, $p3)) === null, 'different keys');
check(vcm_shared_wg_key(array($p1)) === null, 'single file is not shared');
