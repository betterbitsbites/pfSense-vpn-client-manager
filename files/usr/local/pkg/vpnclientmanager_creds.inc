<?php
/*
 * vpnclientmanager_creds.inc
 *
 * VPN Client Manager: new credentials of an entry (OpenVPN user name and
 * password, shared WireGuard key) for all its tunnels. Builds a plan for
 * vcm_paths_execute(); new secrets travel between form and confirmation only
 * in a stash file (0600, removed after 24 h), never through the page.
 * Licensed under the Apache License, Version 2.0
 */

/* Kinds of credentials that $in changes against the stored entry: 'ovpn', 'wg' */
function vcm_creds_changed($old, $in) {
	$out = array();
	$user = (string)($in['ovpn_user'] ?? ($old['ovpn_user'] ?? ''));
	$pass = (string)($in['ovpn_pass'] ?? '');
	if ($user !== (string)($old['ovpn_user'] ?? '') || ($pass !== '' && $pass !== (string)($old['ovpn_pass'] ?? ''))) {
		$out[] = 'ovpn';
	}
	$key = trim((string)($in['wg_privkey'] ?? ''));
	$addr = vcm_creds_address((string)($in['wg_address'] ?? ''));
	if (($key !== '' && $key !== (string)($old['wg_privkey'] ?? '')) ||
	    ($addr !== '' && $addr !== (string)($old['wg_address'] ?? ''))) {
		$out[] = 'wg';
	}
	return $out;
}

/* Tunnel address as stored (IPv4/bits, /32 added); '' = none, null = invalid */
function vcm_creds_address($a) {
	$a = trim((string)$a);
	if ($a === '') {
		return '';
	}
	list($ip, $bits) = array_pad(explode('/', $a, 2), 2, '32');
	if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false || !ctype_digit($bits) || (int)$bits < 1 || (int)$bits > 32) {
		return null;
	}
	return $ip . '/' . (int)$bits;
}

/*
 * Plan for new credentials of entry $eid. $in: ovpn_user, ovpn_pass ('' =
 * keep), wg_privkey ('' = keep), wg_address (new tunnel address, '' = keep;
 * providers like Mullvad give every key its own address). OpenVPN clients of the entry get user name
 * and password; WireGuard tunnels that use the shared key of the entry get
 * the new key (tunnels with an own key stay, they are renewed by an import).
 * $extra: further entry fields saved with it (name, validity, warning).
 */
function vcm_creds_plan($eid, $in, $extra = array()) {
	$plan = array('errors' => array(), 'changes' => array(), 'paths' => array(),
		'reload' => array('ovpn' => array(), 'wg' => array(), 'if' => array()), 'tunnels' => array(), 'entry' => null, 'affected' => 0);
	$e = vcm_entry((string)$eid);
	if ($e === null) {
		$plan['errors'][] = vcm_t('Unknown entry.');
		return $plan;
	}
	$e = array_merge(vcm_entry_defaults(), $e);
	$user = trim((string)($in['ovpn_user'] ?? $e['ovpn_user']));
	$pass = (string)($in['ovpn_pass'] ?? '');
	$pass = ($pass === '') ? $e['ovpn_pass'] : $pass;
	$key = trim((string)($in['wg_privkey'] ?? ''));
	if ($key !== '' && !vcm_wg_key_valid($key)) {
		$plan['errors'][] = vcm_t('The new WireGuard key is not a valid private key.');
		return $plan;
	}
	$addr = vcm_creds_address((string)($in['wg_address'] ?? ''));
	if ($addr === null) {
		$plan['errors'][] = vcm_t('The new tunnel address must be an IPv4 address, optionally with /bits (e.g. 10.64.12.34/32).');
		return $plan;
	}
	$old_key = (string)$e['wg_privkey'];
	$new_key = ($key !== '' && $key !== $old_key) ? $key : '';
	$new_addr = ($addr !== '' && $addr !== (string)$e['wg_address']) ? $addr : '';
	$gws = config_get_path('gateways/gateway_item', array());
	$gws = is_array($gws) ? $gws : array();
	$gw_changed = false;
	$ovpn_new = ($user !== $e['ovpn_user'] || $pass !== $e['ovpn_pass']);

	$ch = function ($kind, $act, $name, $detail = '') use (&$plan) {
		$plan['changes'][] = array('kind' => $kind, 'action' => $act, 'label' => $name, 'detail' => $detail);
	};
	$clients = config_get_path('openvpn/openvpn-client', array());
	$clients = is_array($clients) ? $clients : array();
	$wgt = config_get_path('installedpackages/wireguard/tunnels/item', array());
	$wgt = is_array($wgt) ? $wgt : array();
	$cl_changed = $wg_changed = false;
	foreach (vcm_tunnels() as $t) {
		if (($t['entry'] ?? '') !== $e['id']) {
			continue;
		}
		if ($t['type'] === 'ovpn' && $ovpn_new) {
			foreach ($clients as $i => $c) {
				if (is_array($c) && (string)($c['vpnid'] ?? '') === (string)($t['ovpn_vpnid'] ?? '')) {
					$clients[$i]['auth_user'] = $user;
					$clients[$i]['auth_pass'] = $pass;
					$plan['reload']['ovpn'][] = $clients[$i];
					$cl_changed = true;
					$plan['affected']++;
					$ch('ovpn_client', 'update', (string)($c['description'] ?? $t['gw_name']), vcm_t('user name and password'));
				}
			}
		} elseif ($t['type'] === 'wg' && ($new_key !== '' || $new_addr !== '')) {
			foreach ($wgt as $i => $w) {
				if (!is_array($w) || ($w['name'] ?? '') !== ($t['wg_name'] ?? '')) {
					continue;
				}
				if ($old_key === '' || (string)($w['privatekey'] ?? '') !== $old_key) {
					$ch('wg_tunnel', 'keep', $w['name'], vcm_t('own key, renew it by importing new files'));
					continue;
				}
				$plan['affected']++;
				if ($new_key !== '') {
					$wgt[$i]['privatekey'] = $new_key;
					$wgt[$i]['publickey'] = vcm_wg_pubkey($new_key);
					$plan['reload']['wg'][] = $w['name'];
					$t['key_date'] = date('Y-m-d');
					$wg_changed = true;
					$ch('wg_tunnel', 'update', $w['name'], vcm_t('new private key (public key %s…)', substr($wgt[$i]['publickey'], 0, 8)));
				}
				if ($new_addr !== '') {
					list($ip, $bits) = explode('/', $new_addr);
					$if = config_get_path("interfaces/{$t['if_key']}", array());
					if (is_array($if) && $if) {
						$if['ipaddr'] = $ip;
						$if['subnet'] = $bits;
						$plan['paths']["interfaces/{$t['if_key']}"] = $if;
						$plan['reload']['if'][] = $t['if_key'];
						$ch('interface', 'update', (string)($if['descr'] ?? $t['if_key']), vcm_t('address %s', $new_addr));
					}
					foreach ($gws as $gi => $g) {
						if (is_array($g) && ($g['name'] ?? '') === $t['gw_name']) {
							$gws[$gi]['gateway'] = $ip;
							$gw_changed = true;
							$ch('gateway', 'update', $t['gw_name'], vcm_t('address %s', $ip));
						}
					}
					$t['wg_address'] = $new_addr;
				}
				$plan['tunnels'][] = $t;
			}
		}
	}
	if ($cl_changed) {
		$plan['paths']['openvpn/openvpn-client'] = $clients;
	}
	if ($wg_changed) {
		$plan['paths']['installedpackages/wireguard/tunnels/item'] = $wgt;
	}
	if ($gw_changed) {
		$plan['paths']['gateways/gateway_item'] = $gws;
	}
	$row = $e;
	foreach (vcm_entry_defaults() as $k => $v) {
		if (array_key_exists($k, $extra) && !in_array($k, array('id', 'provider', 'ovpn_user', 'ovpn_pass', 'wg_privkey', 'wg_address'), true)) {
			$row[$k] = trim((string)$extra[$k]);
		}
	}
	$row['ovpn_user'] = $user;
	$row['ovpn_pass'] = $pass;
	if ($new_key !== '') {
		$row['wg_privkey'] = $new_key;
	}
	if ($new_addr !== '') {
		$row['wg_address'] = $new_addr;
	}
	$plan['entry'] = $row;
	$what = array();
	if ($ovpn_new) {
		$what[] = vcm_t('OpenVPN user name and password');
	}
	if ($new_key !== '') {
		$what[] = vcm_t('shared WireGuard key');
	}
	if ($new_addr !== '') {
		$what[] = vcm_t('address %s', $new_addr);
	}
	if ($what) {
		$ch('entry', 'update', vcm_entry_name($e), implode(', ', $what));
	}
	$plan['before_write'] = function () use ($row) {
		$rows = vcm_list_get('entries');
		foreach ($rows as $i => $o) {
			if (($o['id'] ?? '') === $row['id']) {
				$rows[$i] = $row;
			}
		}
		vcm_list_set('entries', $rows);
	};
	return $plan;
}

/* ---------- stash for secrets between form and confirmation ---------- */

function vcm_stash_path($token) {
	return VCM_IMPORT_DIR . "/creds_{$token}.json";
}

function vcm_stash_save($data) {
	$token = bin2hex(random_bytes(8));
	if (!is_dir(VCM_IMPORT_DIR)) {
		@mkdir(VCM_IMPORT_DIR, 0700, true);
	}
	$old = umask(0077);
	file_put_contents(vcm_stash_path($token), json_encode(array('created' => time(), 'data' => $data)));
	umask($old);
	chmod(vcm_stash_path($token), 0600);
	return $token;
}

function vcm_stash_load($token) {
	if (!is_string($token) || !preg_match('/^[0-9a-f]{16}$/', $token) || !is_file(vcm_stash_path($token))) {
		return null;
	}
	$s = json_decode((string)file_get_contents(vcm_stash_path($token)), true);
	if (!is_array($s) || ($s['created'] ?? 0) < time() - VCM_IMPORT_TTL || !is_array($s['data'] ?? null)) {
		@unlink(vcm_stash_path($token));
		return null;
	}
	return $s['data'];
}

function vcm_stash_delete($token) {
	if (is_string($token) && preg_match('/^[0-9a-f]{16}$/', $token)) {
		@unlink(vcm_stash_path($token));
	}
}
