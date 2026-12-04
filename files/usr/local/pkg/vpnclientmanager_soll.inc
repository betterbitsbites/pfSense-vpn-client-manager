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
		'dpinger_dont_add_static_route', 'staticnatport', 'nonat', 'remote_cert_tls');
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
		return vcm_soll_custom_options($v);
	}
	if ($f === 'exit_notify' && $v === 'none') {
		return ''; /* the GUI leaves it out for TCP */
	}
	if ($f === 'tls' && $v !== '') {
		/* the GUI re-encodes the key from a textarea (CRLF): compare the key lines */
		$d = base64_decode($v, true);
		if ($d !== false) {
			$v = implode("\n", array_values(array_filter(array_map('trim', preg_split('/\r?\n|\r/', $d)), 'strlen')));
		}
	}
	if ($v !== '' && in_array($f, vcm_soll_secrets(), true)) {
		return 'hash:' . substr(hash('sha256', $v), 0, 16);
	}
	return $v;
}

/* Custom options one per line; inline key blocks (<tls-crypt-v2> …) only as a hash */
function vcm_soll_custom_options($v) {
	$lines = array_values(array_filter(array_map('trim', preg_split('/[;\r\n]+/', $v)), 'strlen'));
	$out = array();
	$blk = null;
	$buf = array();
	foreach ($lines as $l) {
		if ($blk === null && preg_match('/^<(tls-crypt-v2|tls-crypt|tls-auth|secret|key|cert|ca|pkcs12)>$/i', $l, $m)) {
			$blk = strtolower($m[1]);
			$buf = array();
		} elseif ($blk !== null && strtolower($l) === "</{$blk}>") {
			$out[] = "<{$blk}>hash:" . substr(hash('sha256', implode("\n", $buf)), 0, 16) . "</{$blk}>";
			$blk = null;
		} elseif ($blk !== null) {
			$buf[] = $l;
		} else {
			$out[] = $l;
		}
	}
	if ($blk !== null) {
		$out[] = "<{$blk}>hash:" . substr(hash('sha256', implode("\n", $buf)), 0, 16);
	}
	return implode("\n", $out);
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

/* On/off fields: the package switches them (actions), an update keeps the current state */
function vcm_soll_state() {
	return array('wg_tunnel' => array(), 'peer' => array('enabled'), 'ovpn_client' => array('disable'),
		'interface' => array('enable'), 'gateway' => array('disabled'));
}

/* Fields the builders set or leave out on purpose (absent in a built object = not there) */
function vcm_soll_owned() {
	return array(
		'wg_tunnel' => array(), 'peer' => array(),
		'ovpn_client' => array('disable', 'tls', 'tls_type', 'tlsauth_keydir', 'remote_cert_tls', 'auth_user', 'auth_pass'),
		'interface' => array('enable', 'ipaddr', 'subnet', 'gateway'),
		'gateway' => array('monitor', 'monitor_disable', 'disabled'),
	);
}

/*
 * Object to write and new target state of one part on an update or create.
 * $S = built object (the scheme), $O = object in the config (null = new),
 * $sp = stored target state of the part, $manual = manually changed fields,
 * $keep = keep them. Fields the package does not compare stay as they are.
 * Returns array(object, target state of the part).
 */
function vcm_soll_merge($kind, $S, $O, $sp, $manual, $keep) {
	$fields = vcm_soll_fields()[$kind];
	$owned = vcm_soll_owned()[$kind];
	$W = is_array($O) ? $O : array();
	$soll = array();
	$restore = function ($f, $v) use (&$W) {
		if ($v === null) {
			unset($W[$f]);
		} elseif (in_array($f, vcm_soll_flags(), true)) {
			$W[$f] = '';
		} elseif (strpos((string)$v, 'hash:') !== 0) {
			$W[$f] = $v;
		}
	};
	foreach ($fields as $f) {
		/* on/off: the builder takes the current state; a manual switch stays marked */
		if (in_array($f, vcm_soll_state()[$kind], true)) {
			$soll[$f] = (is_array($sp) && array_key_exists($f, $sp)) ? $sp[$f] : vcm_soll_value($S, $f);
			if (in_array($f, $manual, true)) {
				if (!$keep) {
					$restore($f, $soll[$f]);
				}
			} elseif (array_key_exists($f, $S)) {
				$W[$f] = $S[$f];
			} else {
				unset($W[$f]);
			}
			continue;
		}
		$own = array_key_exists($f, $S) || in_array($f, $owned, true);
		$soll[$f] = $own ? vcm_soll_value($S, $f) :
			((is_array($sp) && array_key_exists($f, $sp)) ? $sp[$f] : vcm_soll_value($W, $f));
		if ($keep && in_array($f, $manual, true)) {
			continue;
		}
		if (array_key_exists($f, $S)) {
			$W[$f] = $S[$f];
		} elseif ($own) {
			unset($W[$f]);
		} elseif (in_array($f, $manual, true)) {
			$restore($f, $soll[$f]); /* back to the stored target state */
		}
	}
	foreach ($S as $f => $v) {
		if (!in_array($f, $fields, true)) {
			$W[$f] = $v;
		}
	}
	return array($W, $soll);
}

/* Target state of a list of own NAT rules */
function vcm_soll_nat_parts($rules) {
	return vcm_soll_parts(array('type' => ''), array('nat' => $rules))['nat'];
}

/* ---------- display ---------- */

function vcm_soll_part_names() {
	return array('tunnel' => vcm_t('Tunnel'), 'peer' => vcm_t('WireGuard peer'), 'interface' => vcm_t('Interface'),
		'gateway' => vcm_t('Gateway'), 'nat' => vcm_t('Outbound NAT rules'));
}

/* Field name for display; NAT rules as "<interface> (ISAKMP|general)" */
function vcm_soll_field_label($part, $f) {
	if ($f === '*') {
		return vcm_t('whole object');
	}
	if ($part === 'nat') {
		$p = explode('|', explode('#', $f)[0]);
		return vcm_if_label($p[0]) . ' (' . ((($p[1] ?? '') === 'isakmp') ? 'ISAKMP' : vcm_t('general')) . ')';
	}
	return $f;
}

/*
 * Value for display: secrets never, missing objects and rules in words.
 * $ist = the value is the current one (then $soll is the package's value).
 */
function vcm_soll_show($part, $f, $v, $ist = false, $soll = null) {
	if ($f === '*') {
		return $ist ? vcm_t('missing') : vcm_t('present');
	}
	if ($v === null) {
		return ($part === 'nat') ? vcm_t('missing') : '–';
	}
	if (in_array($f, vcm_soll_secrets(), true) || strpos((string)$v, 'hash:') === 0) {
		return $ist ? vcm_t('(changed)') : vcm_t('(set)');
	}
	if ($part === 'nat') {
		return ($ist && $soll !== null) ? vcm_t('changed') : vcm_t('present');
	}
	if (in_array($f, vcm_soll_flags(), true)) {
		return vcm_t('yes');
	}
	return ($v === '') ? '–' : (string)$v;
}
