<?php
/*
 * vpnclientmanager_status.inc
 *
 * VPN Client Manager: reads the state of the managed tunnels (tunnel,
 * gateway, VLANs, key age). Read only; no config changes.
 * Licensed under the Apache License, Version 2.0
 */

/* State sources, read once per page view */
function vcm_status_context() {
	$ctx = array('gw' => array(), 'ovpn' => array(), 'wg' => null);
	$gs = vcm_call('return_gateways_status', true);
	foreach ((array)$gs as $k => $g) {
		$ctx['gw'][(string)($g['name'] ?? $k)] = $g;
	}
	foreach ((array)vcm_call('openvpn_get_active_clients') as $c) {
		$ctx['ovpn'][(string)($c['vpnid'] ?? '')] = $c;
	}
	if (function_exists('wg_get_status')) {
		$ctx['wg'] = (array)wg_get_status();
	}
	return $ctx;
}

/* dpinger status → online|down|loss|delay */
function vcm_gw_status_name($s) {
	$s = (string)$s;
	if ($s === 'none' || $s === 'online' || $s === '') {
		return 'online';
	}
	if ($s === 'down' || $s === 'force_down') {
		return 'down';
	}
	if (strpos($s, 'loss') !== false) {
		return 'loss';
	}
	if (strpos($s, 'delay') !== false) {
		return 'delay';
	}
	return 'unknown';
}

/* Interface keys of the tunnel's own outbound NAT rules (sources), in rule order */
function vcm_tunnel_nat_vlans($t) {
	$out = array();
	foreach ((array)config_get_path('nat/outbound/rule', array()) as $r) {
		if (is_array($r) && ($r['interface'] ?? '') === ($t['if_key'] ?? '') &&
		    vcm_marker_parse((string)($r['descr'] ?? '')) === $t['id']) {
			$n = (string)($r['source']['network'] ?? '');
			if ($n !== '' && !in_array($n, $out, true)) {
				$out[] = $n;
			}
		}
	}
	return $out;
}

/*
 * State of tunnel record $t:
 *   present, missing (interface|tunnel|client|gateway), enabled,
 *   tunnel (up|connecting|down|disabled|unknown), handshake (seconds or null),
 *   gw_status (online|down|loss|delay|unmonitored|unknown), delay, loss, monitor,
 *   vlans, key_age_days, key_expires_in (days or null)
 */
function vcm_tunnel_status($t, $ctx) {
	$wg = (($t['type'] ?? '') === 'wg');
	$s = array('present' => true, 'missing' => array(), 'enabled' => false, 'tunnel' => 'unknown', 'handshake' => null,
		'gw_status' => 'unknown', 'delay' => '', 'loss' => '', 'monitor' => '', 'vlans' => array(),
		'key_age_days' => null, 'key_expires_in' => null, 'server' => '');

	$if = config_get_path("interfaces/{$t['if_key']}");
	if (!is_array($if)) {
		$s['missing'][] = 'interface';
	} else {
		$s['enabled'] = isset($if['enable']);
	}
	if ($wg) {
		$found = false;
		foreach ((array)config_get_path('installedpackages/wireguard/tunnels/item', array()) as $x) {
			$found = $found || (is_array($x) && ($x['name'] ?? '') === ($t['wg_name'] ?? ''));
		}
		if (!$found) {
			$s['missing'][] = 'tunnel';
		}
		foreach ((array)config_get_path('installedpackages/wireguard/peers/item', array()) as $x) {
			if (is_array($x) && ($x['tun'] ?? '') === ($t['wg_name'] ?? '') && ($x['endpoint'] ?? '') !== '') {
				$s['server'] = $x['endpoint'] . ((($x['port'] ?? '') !== '') ? ':' . $x['port'] : '');
				break;
			}
		}
	} else {
		$found = false;
		foreach ((array)config_get_path('openvpn/openvpn-client', array()) as $x) {
			if (is_array($x) && (string)($x['vpnid'] ?? '') === (string)($t['ovpn_vpnid'] ?? '')) {
				$found = true;
				$s['server'] = (string)($x['server_addr'] ?? '') . ((($x['server_port'] ?? '') !== '') ? ':' . $x['server_port'] : '');
			}
		}
		if (!$found) {
			$s['missing'][] = 'client';
		}
	}
	$gw = null;
	foreach ((array)config_get_path('gateways/gateway_item', array()) as $x) {
		if (is_array($x) && ($x['name'] ?? '') === ($t['gw_name'] ?? '')) {
			$gw = $x;
		}
	}
	if ($gw === null) {
		$s['missing'][] = 'gateway';
	}
	$s['present'] = !$s['missing'];

	/* tunnel */
	if (!$s['enabled']) {
		$s['tunnel'] = 'disabled';
	} elseif ($wg) {
		if ($ctx['wg'] !== null) {
			$w = $ctx['wg'][$t['wg_name']] ?? null;
			$s['tunnel'] = (is_array($w) && ($w['status'] ?? '') === 'up') ? 'up' : 'down';
			foreach ((array)($w['peers'] ?? array()) as $p) {
				$hs = (int)($p['latest_handshake'] ?? 0);
				if ($hs > 0) {
					$s['handshake'] = max(0, time() - $hs);
				}
			}
		}
	} else {
		$c = $ctx['ovpn'][(string)$t['ovpn_vpnid']] ?? null;
		$st = strtoupper(trim((string)($c['state'] ?? '')));
		$s['tunnel'] = ($st === 'CONNECTED') ? 'up' : (($st !== '') ? 'connecting' : 'down');
	}

	/* gateway */
	$s['monitor'] = ($gw !== null && !isset($gw['monitor_disable'])) ? (string)($gw['monitor'] ?? '') : '';
	if ($gw !== null && $s['monitor'] === '') {
		$s['gw_status'] = 'unmonitored';
	} elseif (isset($ctx['gw'][$t['gw_name']])) {
		$g = $ctx['gw'][$t['gw_name']];
		$s['gw_status'] = vcm_gw_status_name($g['status'] ?? '');
		$s['delay'] = (string)($g['delay'] ?? '');
		$s['loss'] = (string)($g['loss'] ?? '');
	}

	$s['vlans'] = vcm_tunnel_nat_vlans($t);

	/* key age */
	$kd = strtotime((string)($t['key_date'] ?? '') . ' 00:00:00');
	if ($kd !== false && ($t['key_date'] ?? '') !== '') {
		$s['key_age_days'] = (int)floor((strtotime(date('Y-m-d') . ' 00:00:00') - $kd) / 86400);
		$valid = (string)((vcm_entry($t['entry'] ?? '') ?? array())['key_validity_days'] ?? '');
		if (ctype_digit($valid) && (int)$valid > 0) {
			$s['key_expires_in'] = (int)$valid - $s['key_age_days'];
		}
	}
	return $s;
}

/*
 * Warning set at the entry of a tunnel (off by default): 'days' = the key is
 * at least warn_days old, 'date' = the expiry date is at most 14 days away
 * or past. Returns array(level => warning|danger, text) or null.
 */
function vcm_key_warning($t) {
	$e = vcm_entry((string)($t['entry'] ?? ''));
	if ($e === null) {
		return null;
	}
	$e = array_merge(vcm_entry_defaults(), $e);
	$today = strtotime(date('Y-m-d') . ' 00:00:00');
	if ($e['warn_mode'] === 'days' && ctype_digit((string)$e['warn_days']) && (string)($t['key_date'] ?? '') !== '') {
		$kd = strtotime($t['key_date'] . ' 00:00:00');
		$age = ($kd === false) ? null : (int)floor(($today - $kd) / 86400);
		if ($age !== null && $age >= (int)$e['warn_days']) {
			return array('level' => 'warning', 'text' => vcm_t('renew the key (%d days old)', $age));
		}
	} elseif ($e['warn_mode'] === 'date' && vcm_valid_date($e['expiry_date'])) {
		$left = (int)floor((strtotime($e['expiry_date'] . ' 00:00:00') - $today) / 86400);
		if ($left < 0) {
			return array('level' => 'danger', 'text' => vcm_t('expired on %s', $e['expiry_date']));
		}
		if ($left <= 14) {
			return array('level' => 'warning', 'text' => vcm_t('expires on %s', $e['expiry_date']));
		}
	}
	return null;
}
