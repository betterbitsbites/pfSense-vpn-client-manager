<?php
/*
 * vpnclientmanager_leak.inc
 *
 * VPN Client Manager: leak check v1. Checks per VPN VLAN whether traffic can
 * leave unprotected over WAN when its tunnel is down, and explains why.
 * Reads the configuration only, changes nothing. IPv4 only.
 * Every check has a fixed id, so that a later version can offer a repair per
 * check.
 * Licensed under the Apache License, Version 2.0
 */

/* Names of the gateways of the package's tunnels */
function vcm_leak_tunnel_gateways() {
	$out = array();
	foreach (vcm_tunnels() as $t) {
		if (($t['gw_name'] ?? '') !== '') {
			$out[] = $t['gw_name'];
		}
	}
	/* VPN gateways not made by the package: gateways on OpenVPN client or WireGuard interfaces */
	$ifs = (array)config_get_path('interfaces', array());
	foreach ((array)config_get_path('gateways/gateway_item', array()) as $g) {
		$dev = (string)($ifs[$g['interface'] ?? '']['if'] ?? '');
		if (is_array($g) && preg_match('/^(ovpnc\d+|tun_wg\d+|wg\d+)$/', $dev) && ($g['name'] ?? '') !== '') {
			$out[] = (string)$g['name'];
		}
	}
	return array_values(array_unique($out));
}

/* Does gateway (or gateway group) $gw send traffic to a tunnel of the package? */
function vcm_leak_vpn_gateway($gw) {
	$gw = (string)$gw;
	if ($gw === '') {
		return false;
	}
	$vpn = vcm_leak_tunnel_gateways();
	if (in_array($gw, $vpn, true)) {
		return true;
	}
	foreach ((array)config_get_path('gateways/gateway_group', array()) as $g) {
		if (($g['name'] ?? '') !== $gw) {
			continue;
		}
		foreach ((array)($g['item'] ?? array()) as $item) {
			if (in_array(explode('|', (string)$item)[0], $vpn, true)) {
				return true;
			}
		}
	}
	return false;
}

/* Non-VPN members of gateway group $gw (a failover target when the tunnel is down); [] for a plain gateway */
function vcm_leak_group_fallback($gw) {
	$vpn = vcm_leak_tunnel_gateways();
	$out = array();
	foreach ((array)config_get_path('gateways/gateway_group', array()) as $g) {
		if (($g['name'] ?? '') !== (string)$gw) {
			continue;
		}
		foreach ((array)($g['item'] ?? array()) as $item) {
			$m = explode('|', (string)$item)[0];
			if ($m !== '' && !in_array($m, $vpn, true)) {
				$out[] = $m;
			}
		}
	}
	return array_values(array_unique($out));
}

/*
 * Enabled interface keys with an upstream IPv4 gateway that are not VPN or
 * other tunnels: dynamic address, a gateway set on the interface, or the
 * interface of the IPv4 default gateway (or a member of the default group).
 * A gateway only for a static route does not make an interface a WAN.
 */
function vcm_leak_wans() {
	$tun_ifs = array();
	foreach (vcm_tunnels() as $t) {
		$tun_ifs[] = (string)($t['if_key'] ?? '');
	}
	$def = (string)config_get_path('gateways/defaultgw4', '');
	$defs = array($def);
	foreach ((array)config_get_path('gateways/gateway_group', array()) as $g) {
		if (($g['name'] ?? '') === $def) {
			foreach ((array)($g['item'] ?? array()) as $item) {
				$defs[] = explode('|', (string)$item)[0];
			}
		}
	}
	$gw_ifs = array();
	foreach ((array)config_get_path('gateways/gateway_item', array()) as $g) {
		if (is_array($g) && ($g['ipprotocol'] ?? 'inet') !== 'inet6' && in_array((string)($g['name'] ?? ''), $defs, true)) {
			$gw_ifs[] = (string)($g['interface'] ?? '');
		}
	}
	$out = array();
	foreach ((array)config_get_path('interfaces', array()) as $k => $i) {
		if (!is_array($i) || !isset($i['enable']) || in_array($k, $tun_ifs, true) ||
		    preg_match('/^(ovpn[cs]\d+|tun_wg\d+|wg\d+|ipsec\d+|gif\d+|gre\d+)$/', (string)($i['if'] ?? ''))) {
			continue;
		}
		$dyn = in_array((string)($i['ipaddr'] ?? ''), array('dhcp', 'pppoe', 'pptp', 'l2tp', 'ppp'), true);
		if ($dyn || (string)($i['gateway'] ?? '') !== '' || in_array($k, $gw_ifs, true)) {
			$out[] = $k;
		}
	}
	return $out;
}

/* pfSense uses the gateway of a rule (and skips it when the gateway is down) only for pass rules */
function vcm_leak_is_pass($r) {
	return in_array((string)($r['type'] ?? ''), array('', 'pass'), true);
}

/* Does address field $b of a block rule match at least what field $p of a pass rule matches? */
function vcm_leak_addr_covers($b, $p) {
	$b = is_array($b) ? $b : array('any' => '');
	$p = is_array($p) ? $p : array('any' => '');
	$bp = (string)($b['port'] ?? '');
	if ($bp !== '' && $bp !== (string)($p['port'] ?? '')) {
		return false;
	}
	if (vcm_leak_is_any(array_diff_key($b, array('port' => 1)))) {
		return true;
	}
	$val = function ($f) {
		return array(isset($f['any']) ? 'any' : (string)($f['network'] ?? ($f['address'] ?? '')), isset($f['not']));
	};
	return $val($b) === $val($p);
}

/* Interfaces a rule interface list stands for (groups resolved); null = any */
function vcm_leak_if_set($list) {
	$out = array();
	foreach (explode(',', (string)$list) as $i) {
		if ($i === 'any') {
			return null;
		}
		if ($i !== '') {
			$out = array_merge($out, vcm_nat_target_set($i));
		}
	}
	return array_values(array_unique($out));
}

/* Does block rule $b (later in the rule list) catch at least the traffic of pass rule $p? */
function vcm_leak_block_covers($b, $p) {
	if (!is_array($b) || isset($b['disabled']) || !in_array((string)($b['type'] ?? ''), array('block', 'reject'), true) ||
	    (string)($b['sched'] ?? '') !== '' || isset($b['nottagged'])) {
		return false;
	}
	$fl = !empty($p['floating']);
	if (!empty($b['floating']) !== $fl) {
		return false;
	}
	if ($fl) {
		if (isset($b['quick']) !== isset($p['quick'])) {
			return false;
		}
		$bd = (string)($b['direction'] ?? '');
		if (!in_array($bd, array('', 'any'), true) && $bd !== (string)($p['direction'] ?? '')) {
			return false;
		}
		$bi = vcm_leak_if_set($b['interface'] ?? '');
		$pi = vcm_leak_if_set($p['interface'] ?? '');
		if ($bi !== null && ($pi === null || array_diff($pi, $bi))) {
			return false;
		}
	} elseif ((string)($b['interface'] ?? '') !== (string)($p['interface'] ?? '')) {
		return false;
	}
	$v = function ($x) {
		$x = (string)$x;
		return ($x === '') ? 'inet' : $x;
	};
	if ($v($b['ipprotocol'] ?? '') !== 'inet46' && $v($b['ipprotocol'] ?? '') !== $v($p['ipprotocol'] ?? '')) {
		return false;
	}
	$bp = (string)($b['protocol'] ?? '');
	$pp = (string)($p['protocol'] ?? '');
	if (!in_array($bp, array('', 'any'), true) && $bp !== $pp && !($bp === 'tcp/udp' && in_array($pp, array('tcp', 'udp'), true))) {
		return false;
	}
	if ((string)($b['tagged'] ?? '') !== '' && (string)($b['tagged'] ?? '') !== (string)($p['tagged'] ?? '')) {
		return false;
	}
	return vcm_leak_addr_covers($b['source'] ?? null, $p['source'] ?? null) &&
		vcm_leak_addr_covers($b['destination'] ?? null, $p['destination'] ?? null);
}

/*
 * Protection of VPN pass rule number $idx when its tunnel is down (the rule is
 * then left out): a later block rule in the same place that catches its
 * traffic (kill switch), or its tag blocked out on every WAN. Text or null.
 */
function vcm_leak_rule_protection($idx, $wans) {
	$rules = (array)config_get_path('filter/rule', array());
	$p = $rules[$idx];
	foreach ($rules as $i => $b) {
		if ($i > $idx && vcm_leak_block_covers($b, $p)) {
			return vcm_t('kill switch %s', vcm_rule_label($b, $i));
		}
	}
	$tag = (string)($p['tag'] ?? '');
	if ($tag !== '' && $wans) {
		foreach ($wans as $w) {
			if (!vcm_leak_tag_blocked($tag, $w)) {
				return null;
			}
		}
		return vcm_t('tag "%s" blocked on WAN', $tag);
	}
	return null;
}

/* Active filter rules on interface $ifk (not floating) that use a VPN gateway */
function vcm_leak_vpn_rules($ifk) {
	$out = array();
	foreach ((array)config_get_path('filter/rule', array()) as $i => $r) {
		if (!is_array($r) || isset($r['disabled']) || !empty($r['floating'])) {
			continue;
		}
		if (in_array($ifk, explode(',', (string)($r['interface'] ?? '')), true) && vcm_leak_is_pass($r) && vcm_leak_vpn_gateway($r['gateway'] ?? '')) {
			$out[$i] = $r;
		}
	}
	return $out;
}

/* VPN VLANs: sources of the tunnels' own NAT rules and interfaces with rules to a VPN gateway */
function vcm_leak_vlans() {
	$out = array();
	foreach (vcm_tunnels() as $t) {
		foreach (vcm_tunnel_nat_vlans($t) as $v) {
			$out[$v] = true;
		}
	}
	foreach ((array)config_get_path('filter/rule', array()) as $r) {
		if (is_array($r) && !isset($r['disabled']) && empty($r['floating']) && vcm_leak_is_pass($r) && vcm_leak_vpn_gateway($r['gateway'] ?? '')) {
			foreach (explode(',', (string)($r['interface'] ?? '')) as $k) {
				if ($k !== '') {
					$out[$k] = true;
				}
			}
		}
	}
	$order = vcm_interface_order();
	$keys = array_keys($out);
	usort($keys, function ($a, $b) use ($order) {
		$x = array_search($a, $order, true);
		$y = array_search($b, $order, true);
		return (($x === false) ? 999 : $x) <=> (($y === false) ? 999 : $y);
	});
	return $keys;
}

/*
 * Does traffic from $vlan get outbound NAT on $wan? null = no, else the
 * reason. First matching manual rule wins (hybrid, manual); in hybrid mode
 * pfSense's automatic rules apply when none matches.
 */
function vcm_leak_nat_on_wan($vlan, $wan) {
	$mode = (string)config_get_path('nat/outbound/mode', '');
	if ($mode === 'disabled') {
		return null;
	}
	if ($mode === '' || $mode === 'automatic') {
		return vcm_t('outbound NAT is automatic: pfSense translates every local network on %s', vcm_if_label($wan));
	}
	$src = array('network' => $vlan);
	foreach ((array)config_get_path('nat/outbound/rule', array()) as $i => $r) {
		if (!is_array($r) || isset($r['disabled']) || !in_array($wan, vcm_nat_target_set($r['interface'] ?? ''), true) ||
		    !vcm_nat_sources_overlap($r['source'] ?? null, $src)) {
			continue;
		}
		if (isset($r['nonat'])) {
			if (vcm_leak_nonat_covers($r, $vlan)) {
				return null;
			}
			/* only part of the traffic is exempt: later rules still decide for the rest */
			continue;
		}
		$d = trim((string)($r['descr'] ?? ''));
		return vcm_t('outbound NAT rule "%1$s" on %2$s', ($d !== '') ? $d : '#' . ($i + 1), vcm_if_label($wan));
	}
	return ($mode === 'hybrid') ? vcm_t('outbound NAT is hybrid: the automatic rules of pfSense translate this network on %s', vcm_if_label($wan)) : null;
}

/* Is an address/network field "any" (not inverted)? */
function vcm_leak_is_any($f) {
	return !is_array($f) || (!isset($f['not']) && (isset($f['any']) || ($f['network'] ?? '') === 'any' ||
		(($f['network'] ?? '') === '' && ($f['address'] ?? '') === '')));
}

/* Does "Do not NAT" rule $r exempt all IPv4 traffic of network $vlan? */
function vcm_leak_nonat_covers($r, $vlan) {
	$src = $r['source'] ?? null;
	if (is_array($src) && isset($src['not'])) {
		return false;
	}
	if (!vcm_leak_is_any($r['destination'] ?? null) || !in_array((string)($r['protocol'] ?? ''), array('', 'any'), true) ||
	    (string)($r['dstport'] ?? '') !== '' || (string)($r['sourceport'] ?? '') !== '' ||
	    !in_array((string)($r['ipprotocol'] ?? ''), array('', 'inet', 'inet46'), true)) {
		return false;
	}
	return vcm_leak_src_covers($src, $vlan);
}

/* Does source $src (not inverted) match every address of network $vlan? */
function vcm_leak_src_covers($src, $vlan) {
	if (is_array($src) && (isset($src['not']) || (string)($src['port'] ?? '') !== '')) {
		return false;
	}
	if (vcm_leak_is_any($src) || (string)($src['network'] ?? '') === $vlan) {
		return true;
	}
	$have = vcm_nat_source_cidrs($src);
	$need = vcm_nat_source_cidrs(array('network' => $vlan));
	if ($have === 'any' || $need === 'any') {
		return false;
	}
	foreach ($need as $n) {
		$q = vcm_cidr_parse($n);
		$in = false;
		foreach ($have as $hc) {
			$p = vcm_cidr_parse($hc);
			$mask = ($p[1] === 0) ? 0 : ((0xFFFFFFFF << (32 - $p[1])) & 0xFFFFFFFF);
			if ($p[1] <= $q[1] && ($p[0] & $mask) === ($q[0] & $mask)) {
				$in = true;
			}
		}
		if (!$in) {
			return false;
		}
	}
	return true;
}

/* Is there an active floating block/reject rule for all IPv4 packets tagged $tag going out on $wan? */
function vcm_leak_tag_blocked($tag, $wan) {
	foreach ((array)config_get_path('filter/rule', array()) as $r) {
		if (is_array($r) && !isset($r['disabled']) && !empty($r['floating']) &&
		    in_array((string)($r['type'] ?? ''), array('block', 'reject'), true) &&
		    in_array((string)($r['direction'] ?? ''), array('', 'any', 'out'), true) &&
		    (string)($r['tagged'] ?? '') === $tag && !isset($r['nottagged']) &&
		    in_array((string)($r['ipprotocol'] ?? ''), array('', 'inet', 'inet46'), true) &&
		    in_array((string)($r['protocol'] ?? ''), array('', 'any'), true) &&
		    vcm_leak_is_any($r['source'] ?? null) && vcm_leak_is_any($r['destination'] ?? null) &&
		    (string)($r['sched'] ?? '') === '') {
			foreach (explode(',', (string)($r['interface'] ?? '')) as $i) {
				if ($i !== '' && in_array($wan, vcm_nat_target_set($i), true)) {
					return true;
				}
			}
		}
	}
	return false;
}

function vcm_leak_check($id, $level, $text, $fix = '') {
	return array('id' => $id, 'level' => $level, 'text' => $text, 'fix' => $fix);
}

/*
 * The report: wans => [ifk], global => [check], vlans => [ifk => array(label,
 * level, checks => [check])]; check = array(id, level ok|warn|bad, text, fix).
 */
function vcm_leak_report() {
	$rank = array('ok' => 0, 'warn' => 1, 'bad' => 2);
	$wans = vcm_leak_wans();
	$global = array();
	if (!$wans) {
		$global[] = vcm_leak_check('no_wan', 'warn', vcm_t('No WAN interface found (an interface with an upstream gateway that is not a VPN tunnel). The NAT and blocking checks are skipped.'));
	}
	$skip = config_get_path('system/skip_rules_gw_down') !== null;
	$skip_check = $skip ?
		vcm_leak_check('skip_rules', 'ok', vcm_t('"Skip rules when gateway is down" is set: a rule whose tunnel is down is left out instead of sending its traffic without gateway.')) :
		vcm_leak_check('skip_rules', 'bad', vcm_t('"Skip rules when gateway is down" is not set: when a tunnel is down, its rules apply without gateway and the traffic takes the default route (WAN).'),
			vcm_t('System > Advanced > Miscellaneous: check "Skip rules when gateway is down".'));
	$vlans = array();
	foreach (vcm_leak_vlans() as $v) {
		$checks = array($skip_check);
		$rules = vcm_leak_vpn_rules($v);
		$fb = array();
		foreach ($rules as $r) {
			foreach (vcm_leak_group_fallback($r['gateway'] ?? '') as $m) {
				$fb[] = vcm_t('gateway group "%1$s" falls back to %2$s', (string)$r['gateway'], $m);
			}
		}
		/* protection per VPN rule: a kill switch after it on the network, or its tag blocked on every WAN */
		$miss = array();
		$kills = array();
		foreach ($rules as $i => $r) {
			$k = vcm_leak_rule_protection($i, $wans);
			if ($k !== null) {
				$kills[] = $k;
			} else {
				$miss[] = vcm_t('%s has no block rule after it and no tag blocked on WAN', vcm_rule_label($r, $i));
			}
		}
		$miss = array_values(array_unique($miss));
		$protected = $rules && !$miss;
		if ($wans) {
			$nat = array();
			foreach ($wans as $w) {
				$why = vcm_leak_nat_on_wan($v, $w);
				if ($why !== null) {
					$nat[] = $why;
				}
			}
			if (!$nat) {
				$checks[] = vcm_leak_check('nat_wan', 'ok', vcm_t('No outbound NAT on WAN for this network.'));
			} elseif ($skip && $protected && !$fb) {
				$checks[] = vcm_leak_check('nat_wan', 'ok', vcm_t('Outbound NAT on WAN would translate this network (%s), but the blocking below stops its traffic before it reaches WAN.', implode('; ', $nat)));
			} else {
				$checks[] = vcm_leak_check('nat_wan', 'bad', vcm_t('Traffic of this network is translated on WAN: %s.', implode('; ', $nat)),
					vcm_t('Firewall > NAT > Outbound: use manual mode without a WAN rule for this network, or put a "Do not NAT" rule for it on WAN first.'));
			}
		}
		if (!$rules) {
			$checks[] = vcm_leak_check('policy', 'warn', vcm_t('No active firewall rule on this network sends traffic to a VPN gateway: its traffic does not use a tunnel.'),
				vcm_t('Firewall > Rules: set a VPN gateway or gateway group in the rules of this network.'));
		} else {
			$checks[] = vcm_leak_check('policy', 'ok', vcm_t('%d firewall rule(s) send traffic of this network to a VPN gateway.', count($rules)));
			if ($fb) {
				$checks[] = vcm_leak_check('policy_fallback', 'bad', vcm_t('When the tunnels are down, traffic is sent without VPN: %s.', implode('; ', array_unique($fb))),
					vcm_t('System > Routing > Gateway Groups: keep only VPN gateways in groups used by VPN rules.'));
			}
			if ($miss) {
				$checks[] = vcm_leak_check('tag_block', 'warn', vcm_t('Not every VPN rule is protected when its tunnel is down: %s.', implode('; ', $miss)),
					vcm_t('Add a block rule for this network after the VPN rules (kill switch), or set a tag in the VPN rules and add a floating block rule on WAN, direction out, matching "Tagged" with this tag.'));
			} else {
				$checks[] = vcm_leak_check('tag_block', 'ok', $kills ?
					vcm_t('When a tunnel is down, its traffic is blocked: %s.', implode('; ', array_unique($kills))) :
					vcm_t('When a tunnel is down, its traffic is blocked.'));
			}
		}
		$v6 = (string)config_get_path("interfaces/{$v}/ipaddrv6", '');
		if ($v6 !== '' && $v6 !== 'none') {
			$checks[] = vcm_leak_check('ipv6', 'warn', vcm_t('This network has IPv6: IPv6 does not go through the tunnels (IPv4 only).'),
				vcm_t('Switch IPv6 off on this network or block its IPv6 traffic to WAN.'));
		}
		$level = 'ok';
		foreach ($checks as $c) {
			if ($rank[$c['level']] > $rank[$level]) {
				$level = $c['level'];
			}
		}
		$vlans[$v] = array('label' => vcm_if_label($v), 'level' => $level, 'checks' => $checks);
	}
	/* every pass rule with a VPN gateway, on interface tabs and floating */
	$list = array();
	foreach ((array)config_get_path('filter/rule', array()) as $i => $r) {
		if (!is_array($r) || isset($r['disabled']) || !vcm_leak_is_pass($r) || !vcm_leak_vpn_gateway($r['gateway'] ?? '')) {
			continue;
		}
		$label = vcm_rule_label($r, $i) . (!empty($r['floating']) ? ' (' . vcm_t('floating') . ')' : '');
		$fb = vcm_leak_group_fallback($r['gateway'] ?? '');
		$prot = vcm_leak_rule_protection($i, $wans);
		if (!$skip) {
			$list[] = array('label' => $label, 'level' => 'bad', 'text' => vcm_t('"Skip rules when gateway is down" is not set: when the tunnel is down, the rule applies without gateway.'));
		} elseif ($fb) {
			$list[] = array('label' => $label, 'level' => 'bad', 'text' => vcm_t('Gateway group "%1$s" falls back to %2$s when the tunnels are down.', (string)$r['gateway'], implode(', ', $fb)));
		} elseif ($prot === null) {
			$list[] = array('label' => $label, 'level' => 'bad', 'text' => vcm_t('No protection when the tunnel is down: the rule is left out and its traffic falls through to later rules (usually out over WAN). Add a block rule with the same match after it (kill switch), or block its tag on WAN.'));
		} else {
			$list[] = array('label' => $label, 'level' => 'ok', 'text' => vcm_t('Protected when the tunnel is down: %s.', $prot));
		}
	}
	return array('wans' => $wans, 'global' => $global, 'vlans' => $vlans, 'rules' => $list);
}
