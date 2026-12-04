<?php
/*
 * vpnclientmanager_nat.inc
 *
 * VPN Client Manager: outbound NAT rules of the tunnels, their sort order
 * (shared with "Tidy up NAT") and where new rules are inserted.
 * Outbound NAT has no separators in pfSense (its insert function passes none).
 * Licensed under the Apache License, Version 2.0
 */

/* Interface keys in pfSense's order (wan, lan, opt1, ...) */
function vcm_interface_order() {
	return array_keys((array)config_get_path('interfaces', array()));
}

/* Static IPv4 subnets of the interfaces: key => "a.b.c.d/n" */
function vcm_interface_subnets() {
	$out = array();
	foreach ((array)config_get_path('interfaces', array()) as $k => $i) {
		$ip = (string)($i['ipaddr'] ?? '');
		$bits = (int)($i['subnet'] ?? 0);
		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $bits >= 1 && $bits <= 32) {
			$mask = (0xFFFFFFFF << (32 - $bits)) & 0xFFFFFFFF;
			$out[$k] = long2ip(ip2long($ip) & $mask) . '/' . $bits;
		}
	}
	return $out;
}

/* The two rules pfSense creates automatically, for source "<src_if> subnets" to $vpn_if */
function vcm_nat_rules_for($src_if, $vpn_if, $marker, $label) {
	$base = array('interface' => $vpn_if, 'source' => array('network' => $src_if), 'destination' => array('any' => ''), 'ipprotocol' => 'inet');
	return array(
		$base + array('dstport' => '500', 'target' => "{$vpn_if}ip", 'staticnatport' => '', 'descr' => "{$marker} ISAKMP {$label}"),
		$base + array('target' => "{$vpn_if}ip", 'descr' => "{$marker} {$label}"),
	);
}

/* Interface key of a rule source: the key itself, or the interface with exactly this subnet */
function vcm_nat_source_if($source) {
	if (!is_array($source) || isset($source['any']) || ($source['network'] ?? '') === 'any') {
		return 'any';
	}
	$n = (string)($source['network'] ?? ($source['address'] ?? ''));
	$order = vcm_interface_order();
	if (in_array($n, $order, true)) {
		return $n;
	}
	$k = array_search($n, vcm_interface_subnets(), true);
	return ($k === false) ? '' : $k;
}

/* Sort key: [source interface index (any 998, other 999), 0 ISAKMP/static port | 1 general, target index (wan 0)] */
function vcm_nat_sort_key($rule, $order) {
	$src = vcm_nat_source_if($rule['source'] ?? null);
	if ($src === 'any') {
		$si = 998;
	} else {
		$si = ($src === '') ? 999 : array_search($src, $order, true);
	}
	$isakmp = isset($rule['staticnatport']) || (string)($rule['dstport'] ?? '') === '500';
	$t = (string)($rule['interface'] ?? '');
	$ti = ($t === 'wan') ? 0 : ((($p = array_search($t, $order, true)) === false) ? 999 : $p);
	return array($si, $isakmp ? 0 : 1, $ti);
}

/* "a.b.c.d/n" of a source, 'any', or '' if unknown */

/* Can two rule sources match the same packet? Unknown values count as overlapping. */
/* Virtual IP subnets on interface $ifk: list of IPv4 CIDRs, null if one is not IPv4 */
function vcm_interface_vip_subnets($ifk) {
	$out = array();
	foreach ((array)config_get_path('virtualip/vip', array()) as $v) {
		if (($v['interface'] ?? '') !== $ifk) {
			continue;
		}
		$c = vcm_cidr_parse(($v['subnet'] ?? '') . '/' . ($v['subnet_bits'] ?? '32'));
		if ($c === null) {
			return null;
		}
		$out[] = long2ip($c[0]) . '/' . $c[1];
	}
	return $out;
}

/*
 * Networks a NAT source can match: list of IPv4 CIDRs, or 'any' when unknown
 * (any, inverted, alias, interface address, IPv6, interface without static
 * subnet). An interface source includes the subnets of its virtual IPs.
 */
function vcm_nat_source_cidrs($source) {
	if (!is_array($source) || isset($source['any']) || isset($source['not'])) {
		return 'any';
	}
	$n = (string)($source['network'] ?? ($source['address'] ?? ''));
	$subs = vcm_interface_subnets();
	if (isset($subs[$n])) {
		$vips = vcm_interface_vip_subnets($n);
		return ($vips === null) ? 'any' : array_merge(array($subs[$n]), $vips);
	}
	if (filter_var($n, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
		$n .= '/32';
	}
	return (vcm_cidr_parse($n) === null) ? 'any' : array($n);
}

function vcm_nat_sources_overlap($a, $b) {
	$x = vcm_nat_source_cidrs($a);
	$y = vcm_nat_source_cidrs($b);
	if ($x === 'any' || $y === 'any') {
		return true;
	}
	foreach ($x as $cx) {
		foreach ($y as $cy) {
			$p = vcm_cidr_parse($cx);
			$q = vcm_cidr_parse($cy);
			$bits = min($p[1], $q[1]);
			$mask = ($bits === 0) ? 0 : ((0xFFFFFFFF << (32 - $bits)) & 0xFFFFFFFF);
			if (($p[0] & $mask) === ($q[0] & $mask)) {
				return true;
			}
		}
	}
	return false;
}

/* Interfaces a NAT target can stand for: itself, the members of a group, ovpn interfaces for "openvpn" */
function vcm_nat_target_set($t) {
	$t = (string)$t;
	$set = array($t);
	foreach ((array)config_get_path('ifgroups/ifgroupentry', array()) as $g) {
		if (($g['ifname'] ?? '') === $t) {
			$set = array_merge($set, preg_split('/[\s,]+/', (string)($g['members'] ?? ''), -1, PREG_SPLIT_NO_EMPTY));
		}
	}
	if ($t === 'openvpn') {
		foreach ((array)config_get_path('interfaces', array()) as $k => $i) {
			if (strpos((string)($i['if'] ?? ''), 'ovpn') === 0) {
				$set[] = $k;
			}
		}
	}
	return $set;
}

/* Two NAT targets can apply to the same packets (same interface, or through a group) */
function vcm_nat_targets_overlap($a, $b) {
	return (bool)array_intersect(vcm_nat_target_set($a), vcm_nat_target_set($b));
}

/*
 * Inserts new rules one by one: each goes after the last rule whose sort key
 * is not greater, but never before a rule with the same target interface
 * whose source overlaps (first match wins there). Existing rules keep their order.
 */
function vcm_nat_insert($rules, $new, $order) {
	$rules = array_values($rules);
	foreach ($new as $n) {
		$key = vcm_nat_sort_key($n, $order);
		$pos = 0;
		foreach ($rules as $i => $r) {
			if (vcm_nat_sort_key($r, $order) <= $key) {
				$pos = $i + 1;
			}
		}
		foreach ($rules as $i => $r) {
			if (vcm_nat_targets_overlap($r['interface'] ?? '', $n['interface']) &&
			    vcm_nat_sources_overlap($r['source'] ?? null, $n['source'])) {
				$pos = max($pos, $i + 1);
			}
		}
		array_splice($rules, $pos, 0, array($n));
	}
	return $rules;
}

/* 'hybrid' if outbound NAT is automatic (or unset) and has to be switched; else null */
function vcm_nat_mode_change() {
	$m = (string)config_get_path('nat/outbound/mode', '');
	return ($m === '' || $m === 'automatic') ? 'hybrid' : null;
}

/* Error text if outbound NAT is disabled (tunnels would not work), else '' */
function vcm_nat_mode_error() {
	return ((string)config_get_path('nat/outbound/mode', '') === 'disabled')
		? vcm_t('Outbound NAT is disabled (Firewall > NAT > Outbound). Switch it to hybrid or manual first.') : '';
}

/*
 * Sorts all outbound NAT rules by vcm_nat_sort_key without changing what they
 * do: a rule stays behind every earlier rule with the same target interface
 * whose source overlaps (first match wins per interface). Kahn's algorithm,
 * taking the free rule with the smallest key (ties: original position).
 * Returns array(rules, held => original indexes of rules kept behind an
 * earlier rule that would otherwise come after them).
 */
function vcm_nat_sort_all($rules, $order) {
	$rules = array_values($rules);
	$n = count($rules);
	$key = array();
	$in = array_fill(0, $n, 0);
	$succ = array_fill(0, $n, array());
	for ($i = 0; $i < $n; $i++) {
		$key[$i] = vcm_nat_sort_key($rules[$i], $order);
		for ($j = $i + 1; $j < $n; $j++) {
			if (vcm_nat_targets_overlap($rules[$i]['interface'] ?? '', $rules[$j]['interface'] ?? '') &&
			    vcm_nat_sources_overlap($rules[$i]['source'] ?? null, $rules[$j]['source'] ?? null)) {
				$succ[$i][] = $j;
				$in[$j]++;
			}
		}
	}
	$done = array();
	$free = array();
	for ($i = 0; $i < $n; $i++) {
		if ($in[$i] === 0) {
			$free[] = $i;
		}
	}
	while ($free) {
		usort($free, function ($a, $b) use ($key) {
			return ($key[$a] <=> $key[$b]) ?: ($a <=> $b);
		});
		$i = array_shift($free);
		$done[] = $i;
		foreach ($succ[$i] as $j) {
			if (--$in[$j] === 0) {
				$free[] = $j;
			}
		}
	}
	/* kept back: a rule that has to stay behind an earlier rule with a larger key */
	$held = array();
	for ($i = 0; $i < $n; $i++) {
		foreach ($succ[$i] as $j) {
			if ($key[$i] > $key[$j]) {
				$held[$j] = $j;
			}
		}
	}
	$held = array_values($held);
	sort($held);
	return array('rules' => array_map(function ($i) use ($rules) {
		return $rules[$i];
	}, $done), 'held' => $held);
}

/* "a.b.c.d/n" → array(network long, bits) or null */
function vcm_cidr_parse($c) {
	if (!preg_match('#^(\d+\.\d+\.\d+\.\d+)/(\d+)$#', (string)$c, $m) || ip2long($m[1]) === false || (int)$m[2] > 32) {
		return null;
	}
	$bits = (int)$m[2];
	$mask = ($bits === 0) ? 0 : ((0xFFFFFFFF << (32 - $bits)) & 0xFFFFFFFF);
	return array(ip2long($m[1]) & $mask, $bits);
}

/*
 * What the source of a rule could become: exact = enabled interface without
 * virtual IPs whose subnet is exactly the source network (host bits ignored;
 * converted without asking), covered = other enabled interfaces whose subnet
 * lies inside it or equals it (offered as a choice: "<if> subnets" would also
 * match their virtual IP subnets). Only for plain (not inverted) IPv4 networks.
 */
function vcm_nat_source_options($rule) {
	$res = array('exact' => null, 'covered' => array(), 'cidr' => '');
	$src = $rule['source'] ?? null;
	if (!is_array($src) || isset($src['not'])) {
		return $res;
	}
	$net = vcm_cidr_parse($src['network'] ?? '');
	if ($net === null) {
		return $res;
	}
	$res['cidr'] = long2ip($net[0]) . '/' . $net[1];
	foreach (vcm_interface_subnets() as $k => $sub) {
		if (!isset(config_get_path("interfaces/{$k}", array())['enable'])) {
			continue;
		}
		$x = vcm_cidr_parse($sub);
		if ($x === $net && vcm_interface_vip_subnets($k) === array()) {
			$res['exact'] = $k;
		} elseif ($x === $net) {
			$res['covered'][] = $k;
		} elseif ($x[1] >= $net[1] && (($x[0] & (($net[1] === 0) ? 0 : ((0xFFFFFFFF << (32 - $net[1])) & 0xFFFFFFFF))) === $net[0])) {
			$res['covered'][] = $k;
		}
	}
	if ($res['exact'] !== null) {
		$res['covered'] = array();
	}
	return $res;
}
