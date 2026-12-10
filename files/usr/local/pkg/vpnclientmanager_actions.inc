<?php
/*
 * vpnclientmanager_actions.inc
 *
 * VPN Client Manager: actions on managed tunnels (enable, disable, delete,
 * restart), NAT coverage of interfaces and NAT cleanup. Plans are built
 * without writing; vcm_paths_execute() writes a plan with one write_config
 * and reloads.
 * Licensed under the Apache License, Version 2.0
 */

/*
 * Writes a plan and reloads. Plan fields (all optional):
 *   paths          config path => complete new value
 *   deletes        config paths to remove
 *   tunnels        tunnel records to store
 *   tunnels_delete tunnel ids to remove
 *   reload         wg, wg_down (names), ovpn, ovpn_delete (client arrays), if, if_down (keys)
 *   before_write   callable run after the config is set, before write_config
 * Returns array(ok, reload_errors).
 */
function vcm_paths_execute($plan, $msg) {
	/* taking down many tunnels can take longer than the web server waits: the
	   run must reach write_config and the reloads even when the browser has
	   given up (else the tunnels are down but still configured) */
	ignore_user_abort(true);
	set_time_limit(0);
	$rl = array_merge(array('wg' => array(), 'wg_down' => array(), 'ovpn' => array(), 'ovpn_delete' => array(),
		'if' => array(), 'if_down' => array()), $plan['reload'] ?? array());
	$err = array();
	/* interfaces to take down, with their config from before: they are taken
	   down after the save (on a box one of these steps hung before the save
	   and left the tunnels configured but down) */
	$oldif = array();
	foreach ($rl['if_down'] as $ifk) {
		$oldif[$ifk] = config_get_path("interfaces/{$ifk}", array());
	}
	$pre = vcm_soll_snapshot_all();
	foreach ($plan['paths'] ?? array() as $path => $value) {
		config_set_path($path, $value);
	}
	foreach ($plan['deletes'] ?? array() as $path) {
		config_del_path($path);
	}
	foreach ($plan['tunnels'] ?? array() as $t) {
		vcm_tunnel_save($t);
	}
	if (!empty($plan['tunnels_delete'])) {
		vcm_list_set('tunnels', array_values(array_filter(vcm_tunnels(), function ($t) use ($plan) {
			return !in_array($t['id'], $plan['tunnels_delete'], true);
		})));
	}
	/* what the package wrote becomes the target state; manual changes elsewhere stay marked */
	vcm_soll_update($pre, $plan['soll'] ?? array(), array_map(function ($t) {
		return (string)($t['id'] ?? '');
	}, $plan['tunnels'] ?? array()));
	if (isset($plan['before_write']) && is_callable($plan['before_write'])) {
		($plan['before_write'])();
	}
	write_config($msg);

	/* take down what went away or was switched off. OpenVPN clients first:
	   openvpn_delete ends the process and removes its device. Interfaces are
	   only taken down, not destroyed: destroying a tunnel device that OpenVPN
	   or WireGuard still holds hung in the kernel on a box (the WireGuard sync
	   below removes WireGuard interfaces itself). */
	foreach ($rl['ovpn_delete'] as $c) {
		vcm_reload_step($err, 'openvpn_delete', 'client', $c);
	}
	foreach ($rl['if_down'] as $ifk) {
		vcm_reload_step($err, 'interface_bring_down', $ifk, false, $oldif[$ifk]);
	}

	$wg = array_values(array_unique(array_merge($rl['wg'], $rl['wg_down'])));
	if ($wg) {
		vcm_reload_step($err, 'wg_resync');
		if (vcm_call('wg_is_service_running')) {
			vcm_reload_step($err, 'wg_tunnel_sync', $wg, true);
		} else {
			vcm_reload_step($err, 'wg_service_fpm_restart');
		}
	}
	foreach ($rl['ovpn'] as $c) {
		vcm_reload_step($err, 'openvpn_resync', 'client', $c);
	}
	foreach ($rl['if'] as $ifk) {
		vcm_reload_step($err, 'interface_configure', $ifk, false);
	}
	/* pfSense does the same when a monitor IP is changed on its gateway page */
	foreach ($rl['route_del'] ?? array() as $ip) {
		vcm_reload_step($err, 'route_del', $ip);
	}
	vcm_reload_step($err, 'setup_gateways_monitor');
	vcm_reload_step($err, 'system_routing_configure');
	vcm_reload_step($err, 'filter_configure');
	vcm_reload_step($err, 'services_unbound_configure', false);

	/* safety net: on the box a newly created client was sometimes not running
	   after openvpn_resync, while "Restart" (openvpn_restart_by_vpnid) worked;
	   start every switched-on client that does not run now the same way */
	$want = array();
	foreach ($rl['ovpn'] as $c) {
		if (is_array($c) && !isset($c['disable']) && ($c['vpnid'] ?? '') !== '') {
			$want[(string)$c['vpnid']] = true;
		}
	}
	if ($want) {
		$running = array();
		foreach ((array)vcm_call('openvpn_get_active_clients') as $a) {
			if (trim((string)($a['state'] ?? '')) !== '') {
				$running[(string)($a['vpnid'] ?? '')] = true;
			}
		}
		foreach (array_keys($want) as $id) {
			if (!isset($running[(string)$id])) {
				vcm_reload_step($err, 'openvpn_restart_by_vpnid', 'client', (string)$id);
			}
		}
	}
	return array('ok' => true, 'reload_errors' => $err);
}

/* ---------- actions on tunnels ---------- */

/*
 * Plan for enable|disable|delete of tunnels $tids. Blocked tunnels are left
 * out and named in 'blocked' (tid => reasons); 'switch' (tid => other tid)
 * offers to switch off the other active tunnel with the same WireGuard
 * address ($opts['switch'] = true does it). 'done' = tunnels in the plan.
 */
function vcm_action_plan($action, $tids, $opts = array()) {
	$plan = array('errors' => array(), 'changes' => array(), 'paths' => array(), 'deletes' => array(), 'tunnels' => array(),
		'tunnels_delete' => array(), 'reload' => array('wg' => array(), 'wg_down' => array(), 'ovpn' => array(),
		'ovpn_delete' => array(), 'if' => array(), 'if_down' => array()), 'blocked' => array(), 'switch' => array(), 'done' => array());
	$st = array(
		'ifs' => (array)config_get_path('interfaces', array()),
		'wgt' => array_values((array)config_get_path('installedpackages/wireguard/tunnels/item', array())),
		'wgp' => array_values((array)config_get_path('installedpackages/wireguard/peers/item', array())),
		'ovc' => array_values((array)config_get_path('openvpn/openvpn-client', array())),
		'gws' => array_values((array)config_get_path('gateways/gateway_item', array())),
		'nat' => array_values((array)config_get_path('nat/outbound/rule', array())),
		'cert' => array_values((array)config_get_path('cert', array())),
		'ca' => array_values((array)config_get_path('ca', array())),
	);
	$orig = $st;
	$active_addr = array();

	foreach (array_values(array_unique($tids)) as $tid) {
		$t = vcm_tunnel((string)$tid);
		if ($t === null) {
			$plan['blocked'][(string)$tid] = array(vcm_t('Unknown tunnel.'));
			continue;
		}
		$why = array();
		$before = count($plan['changes']);
		if ($action === 'disable') {
			$why = array_merge(vcm_gateway_usage($t['gw_name']), vcm_monitor_usage(vcm_gateway_monitor_ip($t['gw_name'])));
			if (!$why) {
				vcm_tunnel_switch($plan, $st, $t, false);
			}
		} elseif ($action === 'enable') {
			$ow = vcm_owned($st, $t);
			if (!$ow['if']) {
				$why[] = vcm_t('The interface of this tunnel is missing or was changed outside the package.');
			} elseif ($ow['tun'] === null) {
				$why[] = ($t['type'] === 'wg') ? vcm_t('The WireGuard tunnel of this tunnel is missing or was changed outside the package.') :
					vcm_t('The OpenVPN client of this tunnel is missing or was changed outside the package.');
			} elseif ($ow['gw'] === null && vcm_list_index($st['gws'], 'name', $t['gw_name']) !== null) {
				$why[] = vcm_t('The gateway of this tunnel is missing or was changed outside the package.');
			} elseif ($t['type'] === 'wg') {
				$ip = explode('/', (string)($t['wg_address'] ?? ''))[0];
				$others = array();
				foreach ($st['ifs'] as $k => $i) {
					if ($k !== $t['if_key'] && isset($i['enable']) && $ip !== '' && (string)($i['ipaddr'] ?? '') === $ip) {
						$others[] = $k;
					}
				}
				if (isset($active_addr[$ip])) {
					$why[] = vcm_t('Another tunnel with address %s is switched on in the same action.', $ip);
				}
				foreach ($others as $k) {
					$o = vcm_tunnel_by_object('if', $k);
					if ($o === null) {
						$why[] = vcm_t('Address %1$s is used by interface %2$s, which is not managed by this package.', $ip, vcm_if_label($k));
						continue;
					}
					$plan['switch'][$t['id']] = $o['id'];
					if (empty($opts['switch'])) {
						$why[] = vcm_t('Tunnel %1$s with the same address %2$s is active. Switch: deactivate it and activate this one.', $o['gw_name'], $ip);
						continue;
					}
					foreach (vcm_gateway_usage($o['gw_name']) as $u) {
						$why[] = vcm_t('%1$s cannot be deactivated: %2$s', $o['gw_name'], $u);
					}
				}
				if (!$why) {
					foreach ($others as $k) {
						vcm_tunnel_switch($plan, $st, vcm_tunnel_by_object('if', $k), false);
					}
					$active_addr[$ip] = true;
				}
			}
			if (!$why) {
				if ($ow['gw'] === null) {
					vcm_gateway_restore($plan, $st, $t);
				}
				vcm_tunnel_switch($plan, $st, $t, true);
			}
		} elseif ($action === 'foreigngw') {
			/* gateways of other origin on the tunnel interface, e.g. left over from an interface deleted earlier */
			foreach (vcm_foreign_gateways($t) as $name) {
				$u = array_merge(vcm_gateway_usage($name), vcm_monitor_usage(vcm_gateway_monitor_ip($name)));
				foreach ($u as $x) {
					$why[] = vcm_t('Gateway %1$s: %2$s', $name, $x);
				}
				if (!$u) {
					$i = vcm_list_index($st['gws'], 'name', $name);
					if ($i !== null) {
						array_splice($st['gws'], $i, 1);
						$plan['changes'][] = array('kind' => 'gateway', 'action' => 'remove', 'label' => $name,
							'detail' => vcm_t('other gateway on interface %s', vcm_if_label($t['if_key'])));
					}
				}
			}
		} elseif ($action === 'foreignnat') {
			/* outbound NAT rules on the tunnel interface without this tunnel's marker,
			   e.g. made by hand or left over from an interface deleted earlier */
			foreach ($st['nat'] as $k => $r) {
				if (vcm_nat_foreign_on($r, $t)) {
					unset($st['nat'][$k]);
					$plan['changes'][] = array('kind' => 'nat_rule', 'action' => 'remove', 'label' => vcm_nat_rule_label($r, $k),
						'detail' => vcm_t('other rule on interface %s', vcm_if_label($t['if_key'])));
				}
			}
			$st['nat'] = array_values($st['nat']);
		} elseif ($action === 'delete') {
			$why = array_merge(vcm_gateway_usage($t['gw_name']), vcm_monitor_usage(vcm_gateway_monitor_ip($t['gw_name'])),
				vcm_interface_usage($t['if_key'], $t['id']));
			if (!$why) {
				vcm_tunnel_remove($plan, $st, $t);
			}
		}
		if ($why) {
			$plan['blocked'][$t['id']] = $why;
			array_splice($plan['changes'], $before);
		} elseif (count($plan['changes']) > $before) {
			$plan['done'][] = $t['id'];
		}
	}

	if (!$plan['done']) {
		$plan['errors'][] = $plan['blocked'] ? vcm_t('None of the selected tunnels can be changed.') : vcm_t('Nothing to change.');
		$plan['changes'] = array();
		return $plan;
	}
	/* changed lists become config paths */
	$map = array('wgt' => 'installedpackages/wireguard/tunnels/item', 'wgp' => 'installedpackages/wireguard/peers/item',
		'ovc' => 'openvpn/openvpn-client', 'gws' => 'gateways/gateway_item', 'nat' => 'nat/outbound/rule', 'cert' => 'cert', 'ca' => 'ca');
	foreach ($map as $k => $path) {
		if ($st[$k] !== $orig[$k]) {
			$plan['paths'][$path] = array_values($st[$k]);
		}
	}
	foreach ($st['ifs'] as $k => $i) {
		if (($orig['ifs'][$k] ?? null) !== $i) {
			$plan['paths']["interfaces/{$k}"] = $i;
		}
	}
	foreach (array_keys($orig['ifs']) as $k) {
		if (!isset($st['ifs'][$k])) {
			$plan['deletes'][] = "interfaces/{$k}";
		}
	}
	foreach ($plan['reload'] as $k => $v) {
		if ($k !== 'ovpn' && $k !== 'ovpn_delete') {
			$plan['reload'][$k] = array_values(array_unique($v));
		}
	}
	return $plan;
}

/* Which objects of tunnel $t exist and still belong to it (list indexes or null) */
function vcm_owned($st, $t) {
	$tid = $t['id'];
	$wg = ($t['type'] === 'wg');
	$realif = $wg ? (string)($t['wg_name'] ?? '') : 'ovpnc' . ($t['ovpn_vpnid'] ?? '');
	$o = array('if' => (isset($st['ifs'][$t['if_key']]) && ($st['ifs'][$t['if_key']]['if'] ?? '') === $realif), 'tun' => null, 'gw' => null);
	if ($wg) {
		$i = vcm_list_index($st['wgt'], 'name', $t['wg_name'] ?? '');
		$o['tun'] = ($i !== null && vcm_marker_parse((string)($st['wgt'][$i]['descr'] ?? '')) === $tid) ? $i : null;
	} else {
		$i = vcm_list_index($st['ovc'], 'vpnid', $t['ovpn_vpnid'] ?? '');
		$o['tun'] = ($i !== null && vcm_marker_parse((string)($st['ovc'][$i]['description'] ?? '')) === $tid) ? $i : null;
	}
	$i = vcm_list_index($st['gws'], 'name', $t['gw_name']);
	$o['gw'] = ($i !== null && vcm_marker_parse((string)($st['gws'][$i]['descr'] ?? '')) === $tid && ($st['gws'][$i]['interface'] ?? '') === $t['if_key']) ? $i : null;
	return $o;
}

/*
 * Plan to assign or change monitor IPs: $assign = tid => IP, '' = next free
 * IP of the monitoring pool. 'assign' holds the IPs that will be set.
 * Refused: invalid IPs, IPs of other gateways, the gateway's own address,
 * the same IP twice, and changing a monitor IP that rules use.
 */
function vcm_monitor_plan($assign) {
	$plan = array('errors' => array(), 'changes' => array(), 'paths' => array(), 'tunnels' => array(), 'reload' => array(),
		'assign' => array(), 'done' => array());
	$gws = array_values((array)config_get_path('gateways/gateway_item', array()));
	$usage = vcm_pool_usage();
	$st = array('ifs' => (array)config_get_path('interfaces', array()), 'gws' => $gws,
		'wgt' => array_values((array)config_get_path('installedpackages/wireguard/tunnels/item', array())),
		'ovc' => array_values((array)config_get_path('openvpn/openvpn-client', array())));
	$taken = array();
	foreach ($assign as $tid => $ip) {
		$ip = trim((string)$ip);
		$t = vcm_tunnel((string)$tid);
		if ($t === null) {
			$plan['errors'][] = vcm_t('Unknown tunnel.');
			continue;
		}
		$gi = vcm_owned($st, $t)['gw'];
		if ($gi === null) {
			$plan['errors'][] = vcm_t('%s: the gateway of this tunnel is missing or was changed outside the package.', $t['gw_name']);
			continue;
		}
		$g = $gws[$gi];
		if ($ip === '') {
			$free = vcm_pool_free(array_merge($taken, array_values($assign)));
			if (!$free) {
				$plan['errors'][] = vcm_t('%s: the monitoring pool has no free monitor IP.', $t['gw_name']);
				continue;
			}
			$ip = $free[0];
		}
		$old = vcm_gateway_monitor_ip($t['gw_name']);
		$err = vcm_gateway_errors((string)($g['gateway'] ?? ''), $ip);
		foreach ($usage[$ip] ?? array() as $u) {
			if ($u['gw'] !== $t['gw_name']) {
				$err[] = vcm_t('Monitor IP %1$s is used by gateway %2$s.', $ip, $u['gw']);
			}
		}
		if (in_array($ip, $taken, true)) {
			$err[] = vcm_t('Monitor IP %s is given twice.', $ip);
		}
		if ($old !== '' && $old !== $ip) {
			foreach (vcm_monitor_usage($old) as $u) {
				$err[] = vcm_t('%1$s: the old monitor IP cannot be changed: %2$s', $t['gw_name'], $u);
			}
		}
		if ($err) {
			foreach ($err as $e) {
				$plan['errors'][] = (strpos($e, $t['gw_name']) === 0) ? $e : $t['gw_name'] . ': ' . $e;
			}
			continue;
		}
		$taken[] = $ip;
		if ($old === $ip && !isset($g['monitor_disable']) && ($g['monitor'] ?? '') === $ip) {
			continue;
		}
		$g['monitor'] = $ip;
		unset($g['monitor_disable']);
		$gws[$gi] = $g;
		$t['monitor'] = $ip;
		$plan['tunnels'][] = $t;
		$plan['assign'][$t['id']] = $ip;
		if ($old !== '' && $old !== $ip && $old !== (string)($g['gateway'] ?? '')) {
			$plan['reload']['route_del'][] = $old;
		}
		$plan['done'][] = $t['id'];
		$plan['changes'][] = array('kind' => 'gateway', 'action' => 'update', 'label' => $t['gw_name'],
			'detail' => vcm_t('Monitor IP: %1$s → %2$s', ($old !== '') ? $old : vcm_t('not monitored'), $ip));
	}
	if ($plan['errors']) {
		$plan['changes'] = array();
		$plan['tunnels'] = array();
		$plan['assign'] = array();
		return $plan;
	}
	if (!$plan['done']) {
		$plan['errors'][] = vcm_t('Nothing to change.');
		return $plan;
	}
	$plan['paths']['gateways/gateway_item'] = $gws;
	return $plan;
}

/* Switches tunnel $t (and its gateway and own NAT rules) on or off in state $st */
/*
 * Gateway of tunnel $t was removed outside the package: add it again as it was
 * last written (stored target state, so the monitor IP stays), or as the
 * import builds it. A WireGuard interface points to it again.
 */
function vcm_foreign_gateways($t) {
	$out = array();
	foreach ((array)config_get_path('gateways/gateway_item', array()) as $g) {
		if (is_array($g) && ($g['interface'] ?? '') === ($t['if_key'] ?? '') && ($g['name'] ?? '') !== $t['gw_name'] && ($g['name'] ?? '') !== '') {
			$out[] = (string)$g['name'];
		}
	}
	return $out;
}

/* Fingerprint of what a plan changes (shown changes and the config values it writes) */
function vcm_plan_hash($plan) {
	return sha1(json_encode(array($plan['changes'] ?? array(), $plan['paths'] ?? array(), $plan['deletes'] ?? array())));
}

/* Outbound NAT rule $r is on tunnel $t's interface but not marked as its own */
function vcm_nat_foreign_on($r, $t) {
	return is_array($r) && ($t['if_key'] ?? '') !== '' &&
		in_array($t['if_key'], explode(',', (string)($r['interface'] ?? '')), true) &&
		vcm_marker_parse((string)($r['descr'] ?? '')) !== ($t['id'] ?? '');
}

/* Outbound NAT rules on tunnel $t's interface that are not its own: index => label */
function vcm_foreign_nat($t) {
	$out = array();
	foreach (array_values((array)config_get_path('nat/outbound/rule', array())) as $i => $r) {
		if (vcm_nat_foreign_on($r, $t)) {
			$out[$i] = vcm_nat_rule_label($r, $i);
		}
	}
	return $out;
}

/* "descr" or "#N (source)" of outbound NAT rule $r at index $i */
function vcm_nat_rule_label($r, $i) {
	$d = trim((string)($r['descr'] ?? ''));
	if ($d !== '') {
		return $d;
	}
	$src = (string)($r['source']['network'] ?? '');
	if ($src !== '' && !preg_match('#[./:]#', $src)) {
		$src = vcm_if_label(preg_replace('/ip$/', '', $src));
	}
	return '#' . ($i + 1) . (($src !== '') ? ' (' . vcm_t('source %s', $src) . ')' : '');
}

function vcm_gateway_restore(&$plan, &$st, $t) {
	$sg = vcm_soll_get($t)['gateway'] ?? null;
	if (is_array($sg) && ($sg['name'] ?? '') === $t['gw_name']) {
		$g = array();
		foreach ($sg as $f => $v) {
			if ($v === null || $f === 'disabled') {
				continue;
			}
			if (in_array($f, vcm_soll_flags(), true)) {
				$g[$f] = '';
			} elseif ($v !== '') {
				$g[$f] = $v;
			}
		}
		$g['interface'] = $t['if_key'];
	} else {
		$ip = explode('/', (string)($t['wg_address'] ?? ''))[0];
		$g = vcm_build_gateway($t['type'], $t['if_key'], $t['gw_name'], $ip, '', vcm_marker($t['id']) . ' ' . (string)($t['descr'] ?? ''), true);
	}
	$st['gws'][] = $g;
	$plan['changes'][] = array('kind' => 'gateway', 'action' => 'new', 'label' => $t['gw_name'], 'detail' => vcm_t('missing, added again'));
	$ifk = $t['if_key'];
	if ($t['type'] === 'wg' && isset($st['ifs'][$ifk]) && (string)($st['ifs'][$ifk]['gateway'] ?? '') !== $t['gw_name']) {
		$st['ifs'][$ifk]['gateway'] = $t['gw_name'];
		$plan['changes'][] = array('kind' => 'interface', 'action' => 'update', 'label' => $st['ifs'][$ifk]['descr'] ?? $ifk,
			'detail' => vcm_t('upstream gateway %s', $t['gw_name']));
	}
}

function vcm_tunnel_switch(&$plan, &$st, $t, $on) {
	$o = vcm_owned($st, $t);
	$act = $on ? 'enable' : 'disable';
	$ch = function ($kind, $label) use (&$plan, $act) {
		$plan['changes'][] = array('kind' => $kind, 'action' => $act, 'label' => $label, 'detail' => '');
	};
	$ifk = $t['if_key'];
	if ($o['if'] && isset($st['ifs'][$ifk]['enable']) !== $on) {
		if ($on) {
			$st['ifs'][$ifk]['enable'] = '';
			$plan['reload']['if'][] = $ifk;
		} else {
			unset($st['ifs'][$ifk]['enable']);
			$plan['reload']['if_down'][] = $ifk;
		}
		$ch('interface', $st['ifs'][$ifk]['descr'] ?? $ifk);
	}
	if ($o['tun'] !== null) {
		if ($t['type'] === 'wg') {
			/* the assigned tunnel stays enabled (the WireGuard package refuses to
			   save a disabled assigned tunnel); its peers are switched instead */
			$changed = false;
			if (($st['wgt'][$o['tun']]['enabled'] ?? 'yes') !== 'yes') {
				$st['wgt'][$o['tun']]['enabled'] = 'yes';
				$changed = true;
			}
			$want = $on ? 'yes' : 'no';
			foreach ($st['wgp'] as $k => $p) {
				if (($p['tun'] ?? '') === $t['wg_name'] && ($p['enabled'] ?? 'yes') !== $want) {
					$st['wgp'][$k]['enabled'] = $want;
					$changed = true;
				}
			}
			if ($changed) {
				$plan['reload'][$on ? 'wg' : 'wg_down'][] = $t['wg_name'];
				$ch('wg_peer', $t['wg_name']);
			}
		} elseif (isset($st['ovc'][$o['tun']]['disable']) === $on) {
			if ($on) {
				unset($st['ovc'][$o['tun']]['disable']);
			} else {
				$st['ovc'][$o['tun']]['disable'] = true;
			}
			$plan['reload']['ovpn'][] = $st['ovc'][$o['tun']];
			$ch('ovpn_client', $st['ovc'][$o['tun']]['server_addr'] ?? $t['ovpn_vpnid']);
		}
	}
	if ($o['gw'] !== null && isset($st['gws'][$o['gw']]['disabled']) === $on) {
		if ($on) {
			unset($st['gws'][$o['gw']]['disabled']);
		} else {
			$st['gws'][$o['gw']]['disabled'] = '';
		}
		$ch('gateway', $t['gw_name']);
	}
	foreach ($st['nat'] as $k => $r) {
		if (($r['interface'] ?? '') === $ifk && vcm_marker_parse((string)($r['descr'] ?? '')) === $t['id'] && isset($r['disabled']) === $on) {
			if ($on) {
				unset($st['nat'][$k]['disabled']);
			} else {
				$st['nat'][$k]['disabled'] = '';
			}
			$ch('nat_rule', (string)$r['descr']);
		}
	}
}

/* Removes all objects of tunnel $t that still belong to it from state $st */
function vcm_tunnel_remove(&$plan, &$st, $t) {
	$o = vcm_owned($st, $t);
	$tid = $t['id'];
	$ch = function ($kind, $action, $label, $detail = '') use (&$plan) {
		$plan['changes'][] = array('kind' => $kind, 'action' => $action, 'label' => $label, 'detail' => $detail);
	};
	$keep = vcm_t('changed outside the package, stays');
	foreach ($st['nat'] as $k => $r) {
		if (($r['interface'] ?? '') === $t['if_key'] && vcm_marker_parse((string)($r['descr'] ?? '')) === $tid) {
			unset($st['nat'][$k]);
			$ch('nat_rule', 'remove', (string)$r['descr']);
		}
	}
	$st['nat'] = array_values($st['nat']);
	if ($o['gw'] !== null) {
		array_splice($st['gws'], $o['gw'], 1);
		$ch('gateway', 'remove', $t['gw_name']);
	} elseif (vcm_list_index($st['gws'], 'name', $t['gw_name']) !== null) {
		$ch('gateway', 'keep', $t['gw_name'], $keep);
	}
	if ($o['if']) {
		$ch('interface', 'remove', $st['ifs'][$t['if_key']]['descr'] ?? $t['if_key'], $t['if_key']);
		unset($st['ifs'][$t['if_key']]);
		$plan['reload']['if_down'][] = $t['if_key'];
	} elseif (isset($st['ifs'][$t['if_key']])) {
		$ch('interface', 'keep', $st['ifs'][$t['if_key']]['descr'] ?? $t['if_key'], $keep);
	}
	if ($t['type'] === 'wg') {
		if ($o['tun'] !== null) {
			array_splice($st['wgt'], $o['tun'], 1);
			$st['wgp'] = array_values(array_filter($st['wgp'], function ($p) use ($t) {
				return ($p['tun'] ?? '') !== $t['wg_name'];
			}));
			$plan['reload']['wg_down'][] = $t['wg_name'];
			$ch('wg_tunnel', 'remove', $t['wg_name']);
		}
	} elseif ($o['tun'] !== null) {
		$c = $st['ovc'][$o['tun']];
		array_splice($st['ovc'], $o['tun'], 1);
		$plan['reload']['ovpn_delete'][] = $c;
		$ch('ovpn_client', 'remove', (string)($c['server_addr'] ?? ''), (string)($c['description'] ?? ''));
		/* own certificate, if no other client uses it */
		$cr = (string)($c['certref'] ?? '');
		$ci = ($cr !== '') ? vcm_list_index($st['cert'], 'refid', $cr) : null;
		if ($ci !== null && vcm_marker_parse((string)($st['cert'][$ci]['descr'] ?? '')) === $tid && vcm_list_index($st['ovc'], 'certref', $cr) === null) {
			$ch('cert', 'remove', (string)$st['cert'][$ci]['descr']);
			array_splice($st['cert'], $ci, 1);
		}
		/* CA created by the package, if nothing uses it any more */
		$ar = (string)($c['caref'] ?? '');
		$ai = ($ar !== '') ? vcm_list_index($st['ca'], 'refid', $ar) : null;
		if ($ai !== null && vcm_marker_parse((string)($st['ca'][$ai]['descr'] ?? '')) !== null &&
		    vcm_list_index($st['ovc'], 'caref', $ar) === null && vcm_list_index($st['cert'], 'caref', $ar) === null &&
		    vcm_list_index((array)config_get_path('openvpn/openvpn-server', array()), 'caref', $ar) === null) {
			$ch('ca', 'remove', (string)$st['ca'][$ai]['descr']);
			array_splice($st['ca'], $ai, 1);
		}
	}
	$plan['tunnels_delete'][] = $tid;
	$ch('tunnel', 'remove', $t['gw_name'], (string)($t['descr'] ?? ''));
}

/* Restarts tunnels without changing the config. Returns array(restarted, errors). */
function vcm_restart($tids) {
	$res = array('restarted' => array(), 'errors' => array());
	foreach ($tids as $tid) {
		$t = vcm_tunnel((string)$tid);
		if ($t === null) {
			continue;
		}
		if (!isset(((array)config_get_path("interfaces/{$t['if_key']}", array()))['enable'])) {
			$res['errors'][] = vcm_t('%s is deactivated and was not restarted.', $t['gw_name']);
			continue;
		}
		$err = array();
		if ($t['type'] === 'wg') {
			$cmds = array();
			vcm_reload_step($err, 'wg_ifconfig_if_updown', $t['wg_name'], false, $cmds);
			vcm_reload_step($err, 'wg_tunnel_sync', array($t['wg_name']), false);
			vcm_reload_step($err, 'interface_configure', $t['if_key'], false);
		} else {
			vcm_reload_step($err, 'openvpn_restart_by_vpnid', 'client', $t['ovpn_vpnid']);
		}
		if ($err) {
			$res['errors'] = array_merge($res['errors'], $err);
		} else {
			$res['restarted'][] = $t['id'];
		}
	}
	return $res;
}

/* ---------- display helpers ---------- */

/* HTML table of a plan's change list; $import = creation context ("disable" = created disabled) */
function vcm_changes_table($changes, $import = false) {
	$h = 'htmlspecialchars';
	$kinds = array('nat_mode' => vcm_t('Outbound NAT'), 'default_gw' => vcm_t('Routing'), 'wg_tunnel' => vcm_t('WireGuard tunnel'),
		'wg_peer' => vcm_t('WireGuard peer'), 'ovpn_client' => vcm_t('OpenVPN client'), 'ca' => vcm_t('Certificate authority'),
		'cert' => vcm_t('Certificate'), 'interface' => vcm_t('Interface'), 'gateway' => vcm_t('Gateway'),
		'nat_rule' => vcm_t('Outbound NAT rule'), 'tunnel' => vcm_t('Tunnel'), 'entry' => vcm_t('Entry'));
	$actions = array('new' => vcm_t('new'), 'update' => vcm_t('change'), 'remove' => vcm_t('remove'),
		'disable' => $import ? vcm_t('created disabled') : vcm_t('deactivate'), 'enable' => vcm_t('activate'),
		'set' => vcm_t('change'), 'keep' => vcm_t('stays'), 'move' => vcm_t('move'));
	$o = '<table class="table table-striped table-condensed"><thead><tr><th>' . vcm_t('Object') . '</th><th>' . vcm_t('Action') .
		'</th><th>' . vcm_t('Name') . '</th><th>' . vcm_t('Details') . '</th></tr></thead><tbody>';
	foreach ($changes as $c) {
		$warn = in_array($c['action'], array('remove', 'disable', 'set', 'keep'), true);
		/* a label, not a coloured row: those are unreadable in the dark theme */
		$a = $h($actions[$c['action']] ?? $c['action']);
		$o .= '<tr><td>' . $h($kinds[$c['kind']] ?? $c['kind']) . '</td><td>' .
			($warn ? '<span class="label label-warning">' . $a . '</span>' : $a) . '</td><td>' . $h((string)$c['label']) . '</td><td>' . $h((string)$c['detail']) . '</td></tr>';
	}
	return $o . '</tbody></table>';
}

/* "N s/min/h/days ago" */
function vcm_ago($sec) {
	$sec = (int)$sec;
	if ($sec < 60) {
		return vcm_t('%d s ago', $sec);
	}
	if ($sec < 5400) {
		return vcm_t('%d min ago', (int)round($sec / 60));
	}
	if ($sec < 172800) {
		return vcm_t('%d h ago', (int)round($sec / 3600));
	}
	return vcm_t('%d days ago', (int)round($sec / 86400));
}

/* ---------- NAT coverage of internal interfaces ---------- */

/* Active tunnels (interface enabled) with the interfaces their own NAT rules cover */
function vcm_coverage_tunnels() {
	$out = array();
	foreach (vcm_tunnels() as $t) {
		if (isset(((array)config_get_path("interfaces/{$t['if_key']}", array()))['enable'])) {
			$out[$t['id']] = array('t' => $t, 'vlans' => vcm_tunnel_nat_vlans($t));
		}
	}
	return $out;
}

/*
 * Internal interfaces (as offered by the import, minus the deliberately
 * excluded ones) without NAT rules to any active tunnel (uncovered), or
 * missing on some tunnels of an entry while another interface is on all of
 * them (partial: ifk => missing tunnel ids).
 */
function vcm_coverage() {
	$res = array('uncovered' => array(), 'partial' => array());
	$tun = vcm_coverage_tunnels();
	if (!$tun) {
		return $res;
	}
	$ex = vcm_excluded_ifs();
	$by_entry = array();
	foreach ($tun as $id => $x) {
		$by_entry[$x['t']['entry'] ?? ''][$id] = $x['vlans'];
	}
	foreach (array_keys(vcm_lan_interfaces()) as $ifk) {
		if (in_array($ifk, $ex, true)) {
			continue;
		}
		$any = false;
		foreach ($tun as $x) {
			$any = $any || in_array($ifk, $x['vlans'], true);
		}
		if (!$any) {
			$res['uncovered'][] = $ifk;
			continue;
		}
		foreach ($by_entry as $list) {
			/* interfaces every tunnel of the entry has */
			$full = array_values($list)[0];
			foreach ($list as $v) {
				$full = array_intersect($full, $v);
			}
			$missing = array_keys(array_filter($list, function ($v) use ($ifk) {
				return !in_array($ifk, $v, true);
			}));
			if ($missing && count($missing) < count($list) && array_diff($full, array($ifk))) {
				$res['partial'][$ifk] = array_values(array_unique(array_merge($res['partial'][$ifk] ?? array(), $missing)));
			}
		}
	}
	return $res;
}

/* Tunnels to preselect for covering $ifk: those with the most other interfaces, not yet covering it */
function vcm_coverage_preselect($ifk) {
	$tun = vcm_coverage_tunnels();
	$count = array();
	foreach ($tun as $id => $x) {
		$count[$id] = count(array_diff($x['vlans'], array($ifk)));
	}
	if (!$count) {
		return array();
	}
	$max = max($count);
	return array_values(array_filter(array_keys($count), function ($id) use ($count, $max, $tun, $ifk) {
		return $count[$id] === $max && !in_array($ifk, $tun[$id]['vlans'], true);
	}));
}

/* Plan: NAT rules (ISAKMP + general) from interface $ifk to the tunnels $tids */
function vcm_coverage_plan($ifk, $tids) {
	$plan = array('errors' => array(), 'changes' => array(), 'paths' => array(), 'tunnels' => array(), 'reload' => array());
	$lan = vcm_lan_interfaces();
	if (!isset($lan[$ifk])) {
		$plan['errors'][] = vcm_t('Unknown or unsuitable interface.');
		return $plan;
	}
	$tun = vcm_coverage_tunnels();
	$nat = array_values((array)config_get_path('nat/outbound/rule', array()));
	$new = array();
	foreach (array_unique($tids) as $tid) {
		if (!isset($tun[$tid]) || in_array($ifk, $tun[$tid]['vlans'], true)) {
			continue;
		}
		$t = $tun[$tid]['t'];
		foreach (vcm_nat_rules_for($ifk, $t['if_key'], vcm_marker($t['id']), $lan[$ifk]['descr']) as $r) {
			$new[] = $r;
			$plan['changes'][] = array('kind' => 'nat_rule', 'action' => 'new', 'label' => $lan[$ifk]['descr'] . ' → ' . vcm_if_label($t['if_key']), 'detail' => $r['descr']);
		}
		$v = array_values(array_filter(explode(',', (string)($t['vlans'] ?? ''))));
		$v[] = $ifk;
		$t['vlans'] = implode(',', array_unique($v));
		$plan['tunnels'][] = $t;
	}
	if (!$new) {
		$plan['errors'][] = vcm_t('Choose at least one active tunnel that does not have this interface yet.');
		return $plan;
	}
	$plan['paths']['nat/outbound/rule'] = vcm_nat_insert($nat, $new, vcm_interface_order());
	return $plan;
}

/* ---------- NAT cleanup ---------- */

/*
 * Plan for "Tidy up NAT": sources that are exactly an interface subnet become
 * "<interface> subnets"; for wider networks $choices[index] decides
 * (keep | if:<key> | split, default keep); then all rules are sorted without
 * changing their behaviour. Returns the plan plus before, after, held
 * (indexes into after), options (index => source options of rules with a choice).
 */
function vcm_natclean_plan($choices) {
	$plan = array('errors' => array(), 'changes' => array(), 'paths' => array(), 'reload' => array(),
		'before' => array(), 'after' => array(), 'held' => array(), 'options' => array(), 'converted' => 0);
	$rules = array_values((array)config_get_path('nat/outbound/rule', array()));
	$plan['before'] = $rules;
	$work = array();
	foreach ($rules as $i => $r) {
		/* helper fields for the preview (vcm_*), removed before writing */
		$r['vcm_from'] = $i;
		$r['vcm_old_source'] = $r['source'] ?? null;
		$o = vcm_nat_source_options($r);
		if ($o['exact'] !== null) {
			$r['source'] = array('network' => $o['exact']);
			$r['ipprotocol'] = (string)($r['ipprotocol'] ?? '') ?: 'inet';
			$r['vcm_changed'] = true;
			$plan['converted']++;
			$work[] = $r;
			continue;
		}
		if ($o['covered']) {
			$plan['options'][$i] = $o;
			$c = is_string($choices[$i] ?? null) ? $choices[$i] : 'keep';
			if ($c === 'split') {
				foreach ($o['covered'] as $k) {
					$x = $r;
					$x['source'] = array('network' => $k);
					$x['ipprotocol'] = (string)($x['ipprotocol'] ?? '') ?: 'inet';
					$x['vcm_changed'] = true;
					$work[] = $x;
				}
				$plan['converted']++;
				continue;
			}
			if (strpos($c, 'if:') === 0) {
				$k = substr($c, 3);
				if (!in_array($k, $o['covered'], true)) {
					$plan['errors'][] = vcm_t('Rule %d: invalid choice.', $i + 1);
					continue;
				}
				$r['source'] = array('network' => $k);
				$r['ipprotocol'] = (string)($r['ipprotocol'] ?? '') ?: 'inet';
				$r['vcm_changed'] = true;
				$plan['converted']++;
			}
		}
		$work[] = $r;
	}
	if ($plan['errors']) {
		return $plan;
	}
	foreach ($work as $wi => $r) {
		$work[$wi]['vcm_w'] = $wi;
	}
	$s = vcm_nat_sort_all($work, vcm_interface_order());
	$after = $s['rules'];
	$plan['held'] = array();
	foreach ($after as $pos => $r) {
		if (in_array($r['vcm_w'], $s['held'], true)) {
			$plan['held'][] = $pos;
		}
	}
	$plan['after'] = $after;
	$clean = array_map(function ($r) {
		foreach (array_keys($r) as $k) {
			if (strpos((string)$k, 'vcm_') === 0) {
				unset($r[$k]);
			}
		}
		return $r;
	}, $after);
	if ($clean === $rules) {
		$plan['errors'][] = vcm_t('The outbound NAT rules are already in order.');
		return $plan;
	}
	$moved = 0;
	foreach ($clean as $i => $r) {
		$moved += (($rules[$i] ?? null) !== $r) ? 1 : 0;
	}
	$plan['changes'][] = array('kind' => 'nat_rule', 'action' => 'move', 'label' => vcm_t('%d of %d rules change place or source', $moved, count($clean)), 'detail' => '');
	$plan['paths']['nat/outbound/rule'] = $clean;
	return $plan;
}

/* ---------- long runs after the answer to the browser ---------- */

/*
 * Taking down and reloading many tunnels can take longer than the web server
 * waits for an answer. A job answers the browser at once with a redirect
 * (vcm_job_detach) and does the work afterwards in the same PHP process; the
 * page shows the result from the job file (VCM_IMPORT_DIR/job_<token>.json).
 */
function vcm_job_path($tok) {
	return VCM_IMPORT_DIR . "/job_{$tok}.json";
}

function vcm_job_write($tok, $data) {
	if (!is_dir(VCM_IMPORT_DIR)) {
		@mkdir(VCM_IMPORT_DIR, 0700, true);
	}
	$old = umask(0077);
	file_put_contents(vcm_job_path($tok) . '.tmp', json_encode($data));
	umask($old);
	rename(vcm_job_path($tok) . '.tmp', vcm_job_path($tok));
}

/* starts a job; reload steps of this run show up in it (vcm_job_step) */
function vcm_job_start() {
	$tok = bin2hex(random_bytes(8));
	vcm_job_write($tok, array('created' => time(), 'done' => false, 'messages' => array()));
	$GLOBALS['vcm_job'] = $tok;
	return $tok;
}

function vcm_job_finish($tok, $messages, $extra = array()) {
	vcm_job_write($tok, array_merge($extra, array('created' => time(), 'done' => true, 'messages' => $messages)));
	$GLOBALS['vcm_job'] = null;
}

/* the running step of the current job, shown while it waits (only names and
   plain values: client arrays hold passwords and keys) */
function vcm_job_step($fn, $args) {
	$tok = $GLOBALS['vcm_job'] ?? null;
	if (!is_string($tok) || ($j = vcm_job_load($tok)) === null || !empty($j['done'])) {
		return;
	}
	$a = array();
	foreach ($args as $x) {
		$a[] = is_scalar($x) ? var_export($x, true) : '…';
	}
	$j['step'] = $fn . '(' . implode(', ', $a) . ')';
	$j['step_since'] = time();
	vcm_job_write($tok, $j);
}

function vcm_job_load($tok) {
	if (!is_string($tok) || !preg_match('/^[0-9a-f]{16}$/', $tok) || !is_file(vcm_job_path($tok))) {
		return null;
	}
	$j = json_decode((string)file_get_contents(vcm_job_path($tok)), true);
	return is_array($j) ? $j : null;
}

function vcm_job_delete($tok) {
	if (is_string($tok) && preg_match('/^[0-9a-f]{16}$/', $tok)) {
		@unlink(vcm_job_path($tok));
	}
}

/* Sends the redirect, ends the answer to the browser and keeps running */
function vcm_job_detach($url) {
	ignore_user_abort(true);
	set_time_limit(0);
	pfSenseHeader($url);
	if (session_status() === PHP_SESSION_ACTIVE) {
		session_write_close();
	}
	if (function_exists('fastcgi_finish_request')) {
		fastcgi_finish_request();
	}
}

/* ---------- VLANs of tunnels ---------- */

/*
 * Plan to set the VLANs (LAN-side interfaces with own outbound NAT rules) of
 * tunnels $tids to exactly $vlans. Missing NAT rules are added like pfSense's
 * automatic ones, own rules of other VLANs removed. A VLAN whose firewall
 * rules still send traffic to the tunnel's gateway (directly or through a
 * gateway group) is not removed: the tunnel is left out with the reasons.
 */
function vcm_vlan_plan($tids, $vlans) {
	$plan = array('errors' => array(), 'changes' => array(), 'paths' => array(), 'tunnels' => array(), 'reload' => array(),
		'blocked' => array(), 'done' => array());
	$lan = vcm_lan_interfaces();
	$vlans = array_values(array_unique(array_filter((array)$vlans, 'is_string')));
	foreach ($vlans as $v) {
		if (!isset($lan[$v])) {
			$plan['errors'][] = vcm_t('Unknown or unsuitable interface.');
			return $plan;
		}
	}
	$nat = array_values((array)config_get_path('nat/outbound/rule', array()));
	$new = array();
	foreach (array_unique((array)$tids) as $tid) {
		$t = vcm_tunnel((string)$tid);
		if ($t === null) {
			continue;
		}
		$have = vcm_tunnel_nat_vlans($t);
		$add = array_values(array_diff($vlans, $have));
		$del = array_values(array_diff($have, $vlans));
		$groups = vcm_gateway_groups_of($t['gw_name']);
		$why = array();
		foreach ($del as $v) {
			foreach ((array)config_get_path('filter/rule', array()) as $i => $r) {
				$gw = (string)($r['gateway'] ?? '');
				if (is_array($r) && in_array($v, explode(',', (string)($r['interface'] ?? '')), true) &&
				    ($gw === $t['gw_name'] || ($gw !== '' && in_array($gw, $groups, true)))) {
					$why[] = vcm_t('%1$s stays: %2$s sends its traffic to this gateway', $lan[$v]['descr'] ?? $v, vcm_rule_label($r, $i));
				}
			}
		}
		if ($why) {
			$plan['blocked'][$t['id']] = $why;
			continue;
		}
		if (!$add && !$del) {
			continue;
		}
		foreach ($add as $v) {
			foreach (vcm_nat_rules_for($v, $t['if_key'], vcm_marker($t['id']), $lan[$v]['descr']) as $r) {
				$new[] = $r;
				$plan['changes'][] = array('kind' => 'nat_rule', 'action' => 'new', 'label' => $lan[$v]['descr'] . ' → ' . vcm_if_label($t['if_key']), 'detail' => $r['descr']);
			}
		}
		foreach ($nat as $k => $r) {
			if (is_array($r) && ($r['interface'] ?? '') === $t['if_key'] && vcm_marker_parse((string)($r['descr'] ?? '')) === $t['id'] &&
			    in_array((string)($r['source']['network'] ?? ''), $del, true)) {
				$plan['changes'][] = array('kind' => 'nat_rule', 'action' => 'remove', 'label' => (string)$r['descr'], 'detail' => '');
				unset($nat[$k]);
			}
		}
		$t['vlans'] = implode(',', $vlans);
		$plan['tunnels'][] = $t;
		$plan['done'][] = $t['id'];
	}
	if (!$plan['done']) {
		$plan['errors'][] = $plan['blocked'] ? vcm_t('None of the selected tunnels can be changed.') : vcm_t('Nothing to change.');
		return $plan;
	}
	$plan['paths']['nat/outbound/rule'] = $new ? vcm_nat_insert(array_values($nat), $new, vcm_interface_order()) : array_values($nat);
	return $plan;
}
