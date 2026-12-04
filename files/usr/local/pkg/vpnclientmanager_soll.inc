<?php
/*
 * vpnclientmanager_soll.inc
 *
 * VPN Client Manager: target state ("Soll") of the objects of a tunnel and
 * its comparison with the pfSense configuration ("Ist"). A snapshot is, per
 * part, a flat list field => normalized value (null = not there), built by
 * the same function from built objects (Soll) and from the config (Ist).
 * Secrets appear only as a hash.
 * Licensed under the Apache License, Version 2.0
 */

/* Fields that only count as there / not there */
function vcm_soll_flags() {
	return array('enable', 'disabled', 'disable', 'monitor_disable', 'force_down', 'action_disable', 'nonlocalgateway',
		'dpinger_dont_add_static_route', 'staticnatport', 'nonat');
}

/* Fields compared only as a hash */
function vcm_soll_secrets() {
	return array('privatekey', 'presharedkey', 'auth_pass', 'tls');
}

/* Compared fields per part (OpenVPN: what the package sets) */
function vcm_soll_fields() {
	return array(
		'wg_tunnel' => array('name', 'enabled', 'listenport', 'privatekey', 'mtu', 'mss', 'addresses', 'descr'),
		'peer' => array('enabled', 'tun', 'endpoint', 'port', 'persistentkeepalive', 'publickey', 'presharedkey', 'allowedips', 'descr'),
		'ovpn_client' => array('protocol', 'dev_mode', 'interface', 'ipaddr', 'local_port', 'server_addr', 'server_port', 'description',
			'mode', 'topology', 'caref', 'certref', 'crlref', 'digest', 'data_ciphers', 'data_ciphers_fallback', 'allow_compression',
			'compression', 'create_gw', 'route_no_pull', 'route_no_exec', 'exit_notify', 'verbosity_level', 'tls', 'tls_type',
			'tlsauth_keydir', 'remote_cert_tls', 'auth_user', 'auth_pass', 'custom_options', 'disable'),
		'interface' => array('if', 'descr', 'enable', 'ipaddr', 'subnet', 'gateway', 'mtu', 'mss', 'spoofmac'),
		'gateway' => array('interface', 'gateway', 'name', 'weight', 'ipprotocol', 'descr', 'monitor', 'monitor_disable', 'disabled',
			'latencylow', 'latencyhigh', 'losslow', 'losshigh', 'interval', 'loss_interval', 'time_period', 'alert_interval',
			'data_payload', 'action_disable', 'force_down', 'nonlocalgateway', 'dpinger_dont_add_static_route'),
	);
}

/* Normalized value of field $f of object $o (null = not there) */
function vcm_soll_value($o, $f) {
	if (in_array($f, vcm_soll_flags(), true)) {
		$v = $o[$f] ?? null;
		return ($v === null || $v === false || $v === 'no') ? null : '1';
	}
	$v = $o[$f] ?? '';
	if (in_array($f, array('addresses', 'allowedips'), true)) {
		$rows = array();
		foreach ((array)(is_array($v) ? ($v['row'] ?? array()) : array()) as $r) {
			if (is_array($r) && ($r['address'] ?? '') !== '') {
				$rows[] = $r['address'] . '/' . ($r['mask'] ?? '');
			}
		}
		sort($rows);
		return implode(',', $rows);
	}
	if (is_array($v)) {
		return json_encode($v);
	}
	$v = (string)$v;
	if ($f === 'custom_options') {
		return implode("\n", array_values(array_filter(array_map('trim', preg_split('/[;\r\n]+/', $v)), 'strlen')));
	}
	if ($v !== '' && in_array($f, vcm_soll_secrets(), true)) {
		return 'hash:' . substr(hash('sha256', $v), 0, 16);
	}
	return $v;
}

/* Normalized own NAT rule */
function vcm_soll_nat_rule($r) {
	$o = array();
	foreach (array('interface', 'protocol', 'ipprotocol', 'dstport', 'target', 'descr') as $f) {
		$o[$f] = (string)($r[$f] ?? '');
	}
	$o['source'] = (string)($r['source']['network'] ?? json_encode($r['source'] ?? ''));
	$dst = (array)($r['destination'] ?? array());
	ksort($dst);
	$o['destination'] = json_encode($dst);
	foreach (array('staticnatport', 'disabled', 'nonat') as $f) {
		$o[$f] = vcm_soll_value($r, $f);
	}
	return $o;
}

/*
 * Snapshot of tunnel $t from objects $objs = array(tunnel, peer, interface,
 * gateway => array|null, nat => list of own rules). A missing object gives
 * part => null.
 */
function vcm_soll_parts($t, $objs) {
	$def = vcm_soll_fields();
	$wg = (($t['type'] ?? '') === 'wg');
	$map = array('tunnel' => $wg ? 'wg_tunnel' : 'ovpn_client', 'interface' => 'interface', 'gateway' => 'gateway');
	if ($wg) {
		$map = array('tunnel' => 'wg_tunnel', 'peer' => 'peer', 'interface' => 'interface', 'gateway' => 'gateway');
	}
	$out = array();
	foreach ($map as $part => $kind) {
		$o = $objs[$part] ?? null;
		if (!is_array($o)) {
			$out[$part] = null;
			continue;
		}
		$out[$part] = array();
		foreach ($def[$kind] as $f) {
			$out[$part][$f] = vcm_soll_value($o, $f);
		}
	}
	$out['nat'] = array();
	foreach ((array)($objs['nat'] ?? array()) as $r) {
		$k = (string)($r['source']['network'] ?? '?') . '|' . ((($r['dstport'] ?? '') === '500') ? 'isakmp' : 'all');
		$key = $k;
		for ($n = 2; array_key_exists($key, $out['nat']); $n++) {
			$key = "{$k}#{$n}";
		}
		$out['nat'][$key] = json_encode(vcm_soll_nat_rule($r));
	}
	ksort($out['nat']);
	return $out;
}

/* Objects of tunnel $t as they are in the config (found by name/number, not by marker) */
function vcm_soll_objects($t) {
	$find = function ($path, $f, $v) {
		if ((string)$v === '') {
			return null;
		}
		foreach ((array)config_get_path($path, array()) as $o) {
			if (is_array($o) && (string)($o[$f] ?? '') === (string)$v) {
				return $o;
			}
		}
		return null;
	};
	$o = array();
	if (($t['type'] ?? '') === 'wg') {
		$o['tunnel'] = $find('installedpackages/wireguard/tunnels/item', 'name', $t['wg_name'] ?? '');
		$o['peer'] = $find('installedpackages/wireguard/peers/item', 'tun', $t['wg_name'] ?? '');
	} else {
		$o['tunnel'] = $find('openvpn/openvpn-client', 'vpnid', $t['ovpn_vpnid'] ?? '');
	}
	$if = config_get_path('interfaces/' . ($t['if_key'] ?? ''), null);
	$o['interface'] = (($t['if_key'] ?? '') !== '' && is_array($if)) ? $if : null;
	$o['gateway'] = $find('gateways/gateway_item', 'name', $t['gw_name'] ?? '');
	$o['nat'] = array();
	foreach ((array)config_get_path('nat/outbound/rule', array()) as $r) {
		if (is_array($r) && vcm_marker_parse((string)($r['descr'] ?? '')) === ($t['id'] ?? '')) {
			$o['nat'][] = $r;
		}
	}
	return $o;
}

function vcm_soll_actual($t) {
	return vcm_soll_parts($t, vcm_soll_objects($t));
}

function vcm_soll_encode($parts) {
	return base64_encode(json_encode($parts));
}

/* Stored snapshot of $t, or null (none yet) */
function vcm_soll_get($t) {
	$s = (string)($t['soll'] ?? '');
	if ($s === '') {
		return null;
	}
	$d = json_decode((string)base64_decode($s), true);
	return is_array($d) ? $d : null;
}

/*
 * Differences between the stored snapshot of $t and the config:
 * part => list of array(field, soll, ist); field '*' = object missing.
 */
function vcm_soll_diff($t) {
	$soll = vcm_soll_get($t);
	if ($soll === null) {
		return array();
	}
	$ist = vcm_soll_actual($t);
	$out = array();
	foreach ($soll as $part => $fields) {
		if (!is_array($fields)) {
			continue;
		}
		if (!array_key_exists($part, $ist) || ($ist[$part] === null && $part !== 'nat')) {
			$out[$part] = array(array('*', null, null));
			continue;
		}
		$d = array();
		foreach (array_unique(array_merge(array_keys($fields), array_keys($ist[$part]))) as $f) {
			$a = $fields[$f] ?? null;
			$b = $ist[$part][$f] ?? null;
			if ($a !== $b) {
				$d[] = array((string)$f, $a, $b);
			}
		}
		if ($d) {
			$out[$part] = $d;
		}
	}
	return $out;
}

/*
 * Takes into the snapshot of every tunnel what a package write changed:
 * $pre = tid => snapshot before, read again now. $explicit = tid => full
 * snapshot (import); $written = tids the package wrote that may have no
 * snapshot yet (they take the state after the write). Manual changes in
 * other fields stay visible.
 */
function vcm_soll_update($pre, $explicit, $written = array()) {
	foreach (vcm_tunnels() as $t) {
		$tid = (string)($t['id'] ?? '');
		$old = (string)($t['soll'] ?? '');
		if (isset($explicit[$tid])) {
			$t['soll'] = vcm_soll_encode($explicit[$tid]);
		} else {
			$soll = vcm_soll_get($t);
			if ($soll === null && in_array($tid, $written, true)) {
				/* written by the package without an own target state: what is there now */
				$t['soll'] = vcm_soll_encode(vcm_soll_actual($t));
				vcm_tunnel_save($t);
				continue;
			}
			if ($soll === null || !isset($pre[$tid])) {
				continue;
			}
			$post = vcm_soll_actual($t);
			foreach ($post as $part => $fields) {
				if ($fields === null) {
					continue;
				}
				if (!is_array($pre[$tid][$part] ?? null) || !is_array($soll[$part] ?? null)) {
					$soll[$part] = $fields;
					continue;
				}
				foreach (array_unique(array_merge(array_keys($fields), array_keys($pre[$tid][$part]))) as $f) {
					$a = $pre[$tid][$part][$f] ?? null;
					$b = $fields[$f] ?? null;
					if ($a !== $b) {
						if ($b === null && $part === 'nat') {
							unset($soll[$part][$f]);
						} else {
							$soll[$part][$f] = $b;
						}
					}
				}
			}
			$t['soll'] = vcm_soll_encode($soll);
		}
		if ($t['soll'] !== $old) {
			vcm_tunnel_save($t);
		}
	}
}

/* Snapshots of all tunnels before a package write */
function vcm_soll_snapshot_all() {
	$pre = array();
	foreach (vcm_tunnels() as $t) {
		$pre[(string)$t['id']] = vcm_soll_actual($t);
	}
	return $pre;
}

/* Tunnels without a snapshot (created before 0.6) take the current state; returns how many */
function vcm_soll_baseline() {
	$n = 0;
	foreach (vcm_tunnels() as $t) {
		if (vcm_soll_get($t) === null) {
			$t['soll'] = vcm_soll_encode(vcm_soll_actual($t));
			vcm_tunnel_save($t);
			$n++;
		}
	}
	return $n;
}
