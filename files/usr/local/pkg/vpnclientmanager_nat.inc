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
function vcm_nat_source_cidr($source) {
	if (!is_array($source) || isset($source['any'])) {
		return 'any';
	}
	$n = (string)($source['network'] ?? ($source['address'] ?? ''));
	$subs = vcm_interface_subnets();
	if (isset($subs[$n])) {
		return $subs[$n];
	}
	if (filter_var($n, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
		return "$n/32";
	}
	return preg_match('#^\d+\.\d+\.\d+\.\d+/\d+$#', $n) ? $n : $n;
}

/* Can two rule sources match the same packet? Unknown values count as overlapping. */
function vcm_nat_sources_overlap($a, $b) {
	/* inverted sources match almost everything */
	if ((is_array($a) && isset($a['not'])) || (is_array($b) && isset($b['not']))) {
		return true;
	}
	$x = vcm_nat_source_cidr($a);
	$y = vcm_nat_source_cidr($b);
	if ($x === 'any' || $y === 'any' || $x === $y) {
		return true;
	}
	if (!preg_match('#^(\d+\.\d+\.\d+\.\d+)/(\d+)$#', $x, $m1) || !preg_match('#^(\d+\.\d+\.\d+\.\d+)/(\d+)$#', $y, $m2)) {
		return true;
	}
	$bits = min((int)$m1[2], (int)$m2[2]);
	$mask = ($bits === 0) ? 0 : ((0xFFFFFFFF << (32 - $bits)) & 0xFFFFFFFF);
	return (ip2long($m1[1]) & $mask) === (ip2long($m2[1]) & $mask);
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
			if (($r['interface'] ?? '') === $n['interface'] &&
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
 * Returns array(rules, held => original indexes whose place differs from
 * the plain sort).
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
			if (($rules[$i]['interface'] ?? '') === ($rules[$j]['interface'] ?? '') &&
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
	$plain = range(0, $n - 1);
	usort($plain, function ($a, $b) use ($key) {
		return ($key[$a] <=> $key[$b]) ?: ($a <=> $b);
	});
	$held = array();
	foreach ($done as $pos => $i) {
		if ($plain[$pos] !== $i) {
			$held[] = $i;
		}
	}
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
 * What the source of a rule could become: exact = interface whose subnet is
 * exactly the source network (host bits ignored), covered = interfaces whose
 * subnet lies inside it. Only for plain (not inverted) IPv4 networks.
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
		$x = vcm_cidr_parse($sub);
		if ($x === $net) {
			$res['exact'] = $k;
		} elseif ($x[1] >= $net[1] && (($x[0] & (($net[1] === 0) ? 0 : ((0xFFFFFFFF << (32 - $net[1])) & 0xFFFFFFFF))) === $net[0])) {
			$res['covered'][] = $k;
		}
	}
	if ($res['exact'] !== null) {
		$res['covered'] = array();
	}
	return $res;
}
