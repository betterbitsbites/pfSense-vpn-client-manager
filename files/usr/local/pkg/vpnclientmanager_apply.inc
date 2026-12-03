<?php
/*
 * vpnclientmanager_apply.inc
 *
 * VPN Client Manager: plans and executes the creation of tunnels
 * (config changes, then pfSense's reload functions).
 * Licensed under the Apache License, Version 2.0
 */

/* pfSense parts used for reloading; loaded only where present (not in tests) */
foreach (array('/etc/inc/openvpn.inc', '/etc/inc/interfaces.inc', '/etc/inc/gwlb.inc', '/etc/inc/filter.inc',
	'/etc/inc/services.inc', '/usr/local/pkg/wireguard/includes/wg.inc', '/usr/local/pkg/wireguard/includes/wg_service.inc') as $__f) {
	if (is_readable($__f)) {
		require_once($__f);
	}
}
unset($__f);

/*
 * Calls a pfSense function if it exists. A missing function is noted in
 * $GLOBALS['vcm_call_log'] as "missing <fn>" and null is returned.
 */
function vcm_call($fn, ...$args) {
	if (!function_exists($fn)) {
		$GLOBALS['vcm_call_log'][] = "missing {$fn}";
		return null;
	}
	return $fn(...$args);
}

/* ---------- plan of a batch ---------- */

/* Interface keys whose static IPv4 address is $ip and that are enabled */
function vcm_active_address_users($ip) {
	$out = array();
	foreach ((array)config_get_path('interfaces', array()) as $k => $i) {
		if (isset($i['enable']) && (string)($i['ipaddr'] ?? '') === $ip) {
			$out[] = $k;
		}
	}
	return $out;
}

/* WireGuard package installed (its functions are loaded) */
function vcm_wg_available() {
	return function_exists('wg_resync') && function_exists('wg_tunnel_sync');
}

/* Index of the config item in list $list whose field $f equals $v, or null */
function vcm_list_index($list, $f, $v) {
	foreach ($list as $i => $o) {
		if (is_array($o) && (string)($o[$f] ?? '') === (string)$v) {
			return $i;
		}
	}
	return null;
}

/*
 * Reasons why tunnel $t (update) may not be touched: its objects were changed
 * outside the package and may now belong to something else.
 */
function vcm_tunnel_ownership_errors($t, $wgt, $ovc, $gws) {
	$err = array();
	$tid = $t['id'];
	$foreign = function ($what) use (&$err, $t) {
		$err[] = vcm_t('%1$s: %2$s no longer belongs to this tunnel (changed outside the package). Import the file as a new tunnel instead.', $t['gw_name'], $what);
	};
	$wg = ($t['type'] === 'wg');
	$realif = $wg ? (string)($t['wg_name'] ?? '') : 'ovpnc' . ($t['ovpn_vpnid'] ?? '');
	$if = config_get_path("interfaces/{$t['if_key']}");
	if (is_array($if) && ($if['if'] ?? '') !== $realif) {
		$foreign(vcm_t('interface %s', $t['if_key']));
	}
	if ($wg) {
		$i = vcm_list_index($wgt, 'name', $t['wg_name'] ?? '');
		if ($i !== null && vcm_marker_parse((string)($wgt[$i]['descr'] ?? '')) !== $tid) {
			$foreign(vcm_t('WireGuard tunnel %s', $t['wg_name']));
		}
	} else {
		$i = vcm_list_index($ovc, 'vpnid', $t['ovpn_vpnid'] ?? '');
		if ($i !== null && vcm_marker_parse((string)($ovc[$i]['description'] ?? '')) !== $tid) {
			$foreign(vcm_t('OpenVPN client %s', $t['ovpn_vpnid']));
		}
	}
	$i = vcm_list_index($gws, 'name', $t['gw_name']);
	if ($i !== null && (vcm_marker_parse((string)($gws[$i]['descr'] ?? '')) !== $tid || ($gws[$i]['interface'] ?? '') !== $t['if_key'])) {
		$foreign(vcm_t('gateway %s', $t['gw_name']));
	}
	return $err;
}

/* Interface descriptions in use (upper case) */
function vcm_interface_descrs() {
	$out = array();
	foreach ((array)config_get_path('interfaces', array()) as $k => $i) {
		$out[strtoupper((string)($i['descr'] ?? $k))] = $k;
	}
	return $out;
}

/*
 * Everything that creating the batch would do, without writing:
 *   errors   – reasons not to execute
 *   changes  – list of array(kind, action new|update|remove|disable|set, label, detail) for the confirmation page
 *   paths    – config path => complete new value
 *   tunnels  – tunnel records to store (ids t<N> already assigned)
 *   entry    – entry fields to store
 *   reload   – array(wg => names, ovpn => client arrays, if => keys)
 */
function vcm_batch_plan($b) {
	$plan = array('errors' => vcm_batch_errors($b), 'changes' => array(), 'paths' => array(), 'tunnels' => array(),
		'entry' => array(), 'reload' => array('wg' => array(), 'ovpn' => array(), 'if' => array()));
	if ($plan['errors']) {
		return $plan;
	}
	$ch = function ($kind, $action, $label, $detail = '') use (&$plan) {
		$plan['changes'][] = array('kind' => $kind, 'action' => $action, 'label' => $label, 'detail' => $detail);
	};
	$entry = vcm_batch_entry($b);
	$prov = vcm_provider($entry['provider']) ?? array('name' => '');
	$lan = vcm_lan_interfaces();
	$order = vcm_interface_order();

	$wgt = array_values((array)config_get_path('installedpackages/wireguard/tunnels/item', array()));
	$wgp = array_values((array)config_get_path('installedpackages/wireguard/peers/item', array()));
	$ovc = array_values((array)config_get_path('openvpn/openvpn-client', array()));
	$cas = array_values((array)config_get_path('ca', array()));
	$certs = array_values((array)config_get_path('cert', array()));
	$gws = array_values((array)config_get_path('gateways/gateway_item', array()));
	$nat = array_values((array)config_get_path('nat/outbound/rule', array()));
	$touched = array();

	if (($m = vcm_nat_mode_change()) !== null) {
		$plan['paths']['nat/outbound/mode'] = $m;
		$ch('nat_mode', 'set', vcm_t('Outbound NAT mode'), vcm_t('automatic → hybrid'));
	}
	if (!empty($b['options']['set_default_gw']) && ($dg = vcm_default_gw_proposal()) !== null) {
		$plan['paths']['gateways/defaultgw4'] = $dg['current'];
		$ch('default_gw', 'set', vcm_t('Default gateway IPv4'), vcm_t('automatic → %s', $dg['current']));
	}

	/* rows to create or update */
	$rows = array();
	foreach ($b['rows'] as $r) {
		if (!empty($r['include']) && $r['dup_action'] !== 'skip') {
			$r['upd'] = ($r['dup_action'] === 'update' && $r['dup_tunnel'] !== '') ? vcm_tunnel($r['dup_tunnel']) : null;
			$rows[] = $r;
		}
	}
	$nwg = $novpn = $nif = 0;
	foreach ($rows as $r) {
		if ($r['upd'] === null) {
			$nif++;
			($b['files'][$r['file']]['type'] === 'wg') ? $nwg++ : $novpn++;
		}
	}
	$alloc = vcm_alloc_names($nwg, $novpn, $nif);
	$ports = vcm_wg_listenports();
	$tnum = (int)config_get_path(VCM_CFG . '/counters/t', 0);
	$active_addr = array();
	$if_descrs = vcm_interface_descrs();

	/* the box may have changed since the preview was saved */
	foreach ($rows as $r) {
		if ($r['upd'] !== null) {
			$plan['errors'] = array_merge($plan['errors'], vcm_tunnel_ownership_errors($r['upd'], $wgt, $ovc, $gws));
			continue;
		}
		if (vcm_list_index($gws, 'name', $r['gw_name']) !== null) {
			$plan['errors'][] = vcm_t('Gateway name %s is already in use. Go back to the preview and choose another name.', $r['gw_name']);
		}
		if (isset($if_descrs[strtoupper($r['if_name'])])) {
			$plan['errors'][] = vcm_t('Interface name %s is already in use. Go back to the preview and choose another name.', $r['if_name']);
		}
	}
	if ($plan['errors']) {
		return $plan;
	}

	foreach ($rows as $r) {
		$f = $b['files'][$r['file']];
		$p = $f['parsed'];
		$wg = ($f['type'] === 'wg');
		$u = $r['upd'];
		$t = $u ?? array('id' => 't' . (++$tnum), 'entry' => $b['entry'], 'type' => $f['type'],
			'gw_name' => $r['gw_name'], 'if_key' => array_shift($alloc['if']), 'imported' => date('Y-m-d'));
		$t['filename'] = $f['name'];
		foreach (array('country', 'city_code', 'city', 'descr') as $k) {
			$t[$k] = $r[$k];
		}
		$t['monitor'] = (string)($r['monitor'] ?? '');
		$t['key_date'] = date('Y-m-d');
		$marker = vcm_marker($t['id']);
		$descr = "{$marker} {$r['descr']}";
		$vlans = ($b['options']['vlan_mode'] === 'per_tunnel') ? $r['vlans'] : $b['options']['vlans'];
		$label = $u ? $t['gw_name'] : $r['gw_name'];
		$act = $u ? 'update' : 'new';

		/* one active tunnel per WireGuard address */
		$enabled = true;
		$why = '';
		if ($wg) {
			$ip = explode('/', (string)$p['address'])[0];
			$users = array_diff(vcm_active_address_users($ip), $u ? array($u['if_key']) : array());
			if ($u) {
				$enabled = isset(((array)config_get_path("interfaces/{$u['if_key']}", array()))['enable']);
			} elseif ($users || isset($active_addr[$ip])) {
				$enabled = false;
				$why = vcm_t('Address %s is already used by an active tunnel; only one can be active. For parallel use create a separate key per server at the provider.', $ip);
			}
			if ($enabled) {
				$active_addr[$ip] = true;
			}
		}

		if ($wg) {
			$name = $u ? $u['wg_name'] : array_shift($alloc['wg']);
			$ti = vcm_list_index($wgt, 'name', $name);
			$port = ($ti !== null) ? (int)$wgt[$ti]['listenport'] : vcm_next_wg_port($ports);
			$ports[] = $port;
			$tun = vcm_build_wg_tunnel($p, $name, $descr, $enabled, $port);
			if ($ti !== null) {
				$tun['enabled'] = $wgt[$ti]['enabled'] ?? 'yes';
				$wgt[$ti] = $tun;
			} else {
				$wgt[] = $tun;
			}
			$peer = vcm_build_wg_peer($p, $name, $descr);
			$pi = $u ? vcm_list_index($wgp, 'tun', $name) : null;
			if ($pi !== null) {
				$wgp[$pi] = $peer;
			} else {
				$wgp[] = $peer;
			}
			$touched['wg'] = true;
			$t['wg_name'] = $name;
			$t['wg_pubkey'] = $p['peer']['public_key'];
			$t['wg_address'] = $p['address'];
			$ch('wg_tunnel', $act, $name, $r['descr']);
			$ch('wg_peer', $act, $p['peer']['endpoint_host'] . ':' . $p['peer']['endpoint_port'], substr($p['peer']['public_key'], 0, 8) . '…');
			$plan['reload']['wg'][] = $name;
			$realif = $name;
		} else {
			$vpnid = $u ? $u['ovpn_vpnid'] : array_shift($alloc['vpnid']);
			$ca = vcm_ca_find_or_build($p['ca'], "{$marker} {$prov['name']} CA", $cas);
			if ($ca['new']) {
				$cas[] = $ca['new'];
				$touched['ca'] = true;
				$ch('ca', 'new', $ca['new']['descr']);
			}
			$certref = '';
			if (($p['cert'] ?? '') !== '') {
				$ce = vcm_cert_find_or_build($p['cert'], $p['key'], $ca['refid'], "{$marker} {$r['descr']}", $certs);
				$certref = $ce['refid'];
				if ($ce['new']) {
					$certs[] = $ce['new'];
					$touched['cert'] = true;
					$ch('cert', 'new', $ce['new']['descr']);
				}
			}
			$ci = vcm_list_index($ovc, 'vpnid', $vpnid);
			$client = vcm_build_ovpn_client($p, $entry, $vpnid, $ca['refid'], $certref, $descr, $enabled);
			if ($ci !== null) {
				unset($client['disable']);
				if (!empty($ovc[$ci]['disable'])) {
					$client['disable'] = true;
				}
				$ovc[$ci] = $client;
			} else {
				$ovc[] = $client;
			}
			$touched['ovpn'] = true;
			$t['ovpn_vpnid'] = $vpnid;
			$t['caref'] = $ca['new'] ? $ca['refid'] : ($t['caref'] ?? '');
			$ch('ovpn_client', $act, "{$p['remotes'][0]['host']}:{$p['remotes'][0]['port']}", $r['descr']);
			$plan['reload']['ovpn'][] = $client;
			$realif = "ovpnc{$vpnid}";
		}

		/* interface and gateway */
		$ifk = $t['if_key'];
		$if_old = (array)config_get_path("interfaces/{$ifk}", array());
		$if_name = $u ? ($if_old['descr'] ?? $r['if_name']) : $r['if_name'];
		$ip = $wg ? explode('/', (string)$p['address'])[0] : '';
		$iface = vcm_build_interface($f['type'], $realif, $if_name, $wg ? $p['address'] : '', $label, $u ? isset($if_old['enable']) : $enabled);
		$plan['paths']["interfaces/{$ifk}"] = $u ? array_merge($if_old, $iface) : $iface;
		$plan['reload']['if'][] = $ifk;
		$ch('interface', $act, $if_name, $ifk);
		$gi = vcm_list_index($gws, 'name', $label);
		$gw_enabled = ($u && $gi !== null) ? !isset($gws[$gi]['disabled']) : $enabled;
		$gw = vcm_build_gateway($f['type'], $ifk, $label, $ip, $t['monitor'], $descr, $gw_enabled);
		if ($u && $gi !== null) {
			/* keep the user's tuning (thresholds, weight, …); own fields are set anew */
			$old = $gws[$gi];
			unset($old['monitor'], $old['monitor_disable'], $old['disabled']);
			$gws[$gi] = array_merge($old, $gw);
		} else {
			$gws[] = $gw;
		}
		$touched['gw'] = true;
		$ch('gateway', $act, $label, ($t['monitor'] !== '') ? vcm_t('monitor %s', $t['monitor']) : vcm_t('not monitored'));

		/* NAT: own rules of dropped VLANs out, rules of new VLANs in */
		$old_vlans = $u ? array_filter(explode(',', (string)($u['vlans'] ?? ''))) : array();
		$vpn_if = $ifk;
		foreach (array_diff($old_vlans, $vlans) as $v) {
			foreach ($nat as $k => $rule) {
				if (($rule['interface'] ?? '') === $vpn_if && ($rule['source']['network'] ?? '') === $v &&
				    vcm_marker_parse((string)($rule['descr'] ?? '')) === $t['id']) {
					unset($nat[$k]);
					$ch('nat_rule', 'remove', ($lan[$v]['descr'] ?? $v) . ' → ' . $if_name, $rule['descr']);
				}
			}
			$nat = array_values($nat);
		}
		$new_rules = array();
		foreach (array_diff($vlans, $old_vlans) as $v) {
			foreach (vcm_nat_rules_for($v, $vpn_if, $marker, $lan[$v]['descr'] ?? $v) as $rule) {
				if (!$enabled && !$u) {
					$rule['disabled'] = '';
				}
				$new_rules[] = $rule;
				$ch('nat_rule', 'new', ($lan[$v]['descr'] ?? $v) . ' → ' . $if_name, $rule['descr']);
			}
		}
		if ($new_rules || array_diff($old_vlans, $vlans)) {
			$nat = vcm_nat_insert($nat, $new_rules, array_unique(array_merge($order, array($ifk))));
			$touched['nat'] = true;
		}
		$t['vlans'] = implode(',', $vlans);
		if (!$enabled && $why !== '') {
			$ch('tunnel', 'disable', $label, $why);
		}
		$plan['tunnels'][] = $t;
	}

	if (!empty($touched['wg'])) {
		$plan['paths']['installedpackages/wireguard/tunnels/item'] = $wgt;
		$plan['paths']['installedpackages/wireguard/peers/item'] = $wgp;
	}
	if (!empty($touched['ovpn'])) {
		$plan['paths']['openvpn/openvpn-client'] = $ovc;
	}
	if (!empty($touched['ca'])) {
		$plan['paths']['ca'] = $cas;
	}
	if (!empty($touched['cert'])) {
		$plan['paths']['cert'] = $certs;
	}
	if (!empty($touched['gw'])) {
		$plan['paths']['gateways/gateway_item'] = $gws;
	}
	if (!empty($touched['nat'])) {
		$plan['paths']['nat/outbound/rule'] = $nat;
	}

	/* entry: last choice, validity, shared WireGuard key */
	$plan['entry'] = array('id' => $entry['id'], 'last_vlans_mode' => $b['options']['vlan_mode'],
		'last_vlans' => ($b['options']['vlan_mode'] === 'same') ? implode(',', $b['options']['vlans']) : '',
		'key_validity_days' => (string)$b['options']['key_validity_days']);
	foreach (array('ovpn_user', 'ovpn_pass') as $k) {
		if (($b['options'][$k] ?? '') !== '') {
			$plan['entry'][$k] = $b['options'][$k];
		}
	}
	if (!empty($b['options']['shared_wg'])) {
		foreach ($rows as $r) {
			if ($b['files'][$r['file']]['type'] === 'wg') {
				$plan['entry']['wg_privkey'] = $b['files'][$r['file']]['parsed']['private_key'];
				$plan['entry']['wg_address'] = $b['options']['shared_wg']['address'];
				break;
			}
		}
	}
	$ch('entry', 'update', vcm_entry_name($entry), vcm_t('last VLAN choice, key validity') . (isset($plan['entry']['wg_privkey']) ? ', ' . vcm_t('shared WireGuard key') : ''));
	return $plan;
}

/* ---------- execute ---------- */

/* Sets fields of an entry without write_config (part of a larger change) */
function vcm_entry_set_fields($id, $fields) {
	$rows = vcm_list_get('entries');
	foreach ($rows as $i => $e) {
		if (($e['id'] ?? '') === $id) {
			foreach ($fields as $k => $v) {
				if ($k !== 'id') {
					$rows[$i][$k] = (string)$v;
				}
			}
		}
	}
	vcm_list_set('entries', $rows);
}

/* Runs one reload step; an exception or missing function becomes a reload error */
function vcm_reload_step(&$errors, $fn, ...$args) {
	$before = count($GLOBALS['vcm_call_log'] ?? array());
	try {
		vcm_call($fn, ...$args);
	} catch (Throwable $ex) {
		$errors[] = "{$fn}: " . $ex->getMessage();
		return;
	}
	$log = $GLOBALS['vcm_call_log'] ?? array();
	if (count($log) > $before && end($log) === "missing {$fn}") {
		$errors[] = vcm_t('%s is not available on this system.', $fn);
	}
}

/*
 * Creates/updates everything of a batch: plans again (the box may have changed),
 * writes all config paths with one write_config, then reloads.
 * Returns array(ok, errors, tunnels => ids, reload_errors).
 */
function vcm_batch_execute($b) {
	$plan = vcm_batch_plan($b);
	$res = array('ok' => false, 'errors' => $plan['errors'], 'tunnels' => array(), 'reload_errors' => array(), 'changes' => count($plan['changes']));
	if ($plan['errors']) {
		return $res;
	}
	foreach ($plan['paths'] as $path => $value) {
		config_set_path($path, $value);
	}
	$max = (int)config_get_path(VCM_CFG . '/counters/t', 0);
	foreach ($plan['tunnels'] as $t) {
		vcm_tunnel_save($t);
		$res['tunnels'][] = $t['id'];
		$max = max($max, (int)substr($t['id'], 1));
	}
	config_set_path(VCM_CFG . '/counters/t', (string)$max);
	vcm_entry_set_fields($plan['entry']['id'], $plan['entry']);
	write_config(vcm_t('VPN Client Manager: %d tunnels created or updated', count($plan['tunnels'])));
	vcm_batch_delete($b['id']);
	$res['ok'] = true;

	$err = &$res['reload_errors'];
	if ($plan['reload']['wg']) {
		vcm_reload_step($err, 'wg_resync');
		if (vcm_call('wg_is_service_running')) {
			vcm_reload_step($err, 'wg_tunnel_sync', $plan['reload']['wg'], true);
		} else {
			vcm_reload_step($err, 'wg_service_fpm_restart');
		}
	}
	foreach ($plan['reload']['ovpn'] as $c) {
		vcm_reload_step($err, 'openvpn_resync', 'client', $c);
	}
	foreach ($plan['reload']['if'] as $ifk) {
		vcm_reload_step($err, 'interface_configure', $ifk, false);
	}
	vcm_reload_step($err, 'setup_gateways_monitor');
	vcm_reload_step($err, 'system_routing_configure');
	vcm_reload_step($err, 'filter_configure');
	vcm_reload_step($err, 'services_unbound_configure', false);
	return $res;
}
