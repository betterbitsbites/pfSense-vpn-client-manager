<?php
/*
 * vpnclientmanager_guard.inc
 *
 * VPN Client Manager: where gateways and interfaces are still in use
 * (protection before disabling and deleting).
 * Licensed under the Apache License, Version 2.0
 */

/* Readable name of an interface key */
function vcm_if_label($ifk) {
	$d = (string)config_get_path("interfaces/{$ifk}/descr", '');
	return ($d !== '') ? $d : strtoupper((string)$ifk);
}

/* Readable name of a firewall rule */
function vcm_rule_label($r, $i) {
	$ifs = implode(', ', array_map('vcm_if_label', array_filter(explode(',', (string)($r['interface'] ?? '')))));
	$d = trim((string)($r['descr'] ?? ''));
	return vcm_t('Firewall rule "%1$s" on %2$s', ($d !== '') ? $d : '#' . ($i + 1), ($ifs !== '') ? $ifs : '?');
}

/* Names of the gateway groups that contain gateway $name */
function vcm_gateway_groups_of($name) {
	$out = array();
	foreach ((array)config_get_path('gateways/gateway_group', array()) as $g) {
		foreach ((array)($g['item'] ?? array()) as $item) {
			if (explode('|', (string)$item)[0] === $name) {
				$out[] = (string)($g['name'] ?? '');
			}
		}
	}
	return array_values(array_unique($out));
}

/*
 * Places where gateway $name is still used: policy rules (also through a
 * gateway group), gateway groups, static routes, DNS server gateways and the
 * default gateway. Empty = may be disabled or deleted.
 */
/* Rule made by the ShaperClassGen package (limiters per gateway), as that package recognises its rules */
function vcm_rule_is_scg($r) {
	if (($r['scg'] ?? '') === 'yes') {
		return true;
	}
	$d = (string)($r['descr'] ?? '');
	foreach (array('SCG:', 'SCG Pipe ', 'SCG Gate ') as $p) {
		if (strpos($d, $p) === 0) {
			return true;
		}
	}
	return false;
}

function vcm_gateway_usage($name) {
	$out = array();
	$groups = vcm_gateway_groups_of($name);
	foreach ($groups as $g) {
		$out[] = vcm_t('Gateway group "%s"', $g);
	}
	foreach ((array)config_get_path('filter/rule', array()) as $i => $r) {
		$gw = (string)($r['gateway'] ?? '');
		$scg = vcm_rule_is_scg($r) ? ' – ' . vcm_t('made by ShaperClassGen: first remove the limiters of this gateway there (Firewall > Shaper Class Generator)') : '';
		if ($gw === $name) {
			$out[] = vcm_rule_label($r, $i) . $scg;
		} elseif ($gw !== '' && in_array($gw, $groups, true)) {
			$out[] = vcm_rule_label($r, $i) . ' ' . vcm_t('(through gateway group "%s")', $gw) . $scg;
		}
	}
	foreach ((array)config_get_path('staticroutes/route', array()) as $r) {
		if (($r['gateway'] ?? '') === $name) {
			$out[] = vcm_t('Static route %s', (string)($r['network'] ?? '?'));
		}
	}
	foreach (array_values((array)config_get_path('system/dnsserver', array())) as $i => $dns) {
		if ((string)config_get_path('system/dns' . ($i + 1) . 'gw', '') === $name) {
			$out[] = vcm_t('DNS server %s', (string)$dns);
		}
	}
	if ((string)config_get_path('gateways/defaultgw4', '') === $name) {
		$out[] = vcm_t('Default gateway IPv4 (System > Routing)');
	}
	return $out;
}

/*
 * Places where interface $ifk is still used besides tunnel $tid's own NAT
 * rules: firewall rules (also floating), port forwards, 1:1 NAT, other
 * outbound NAT rules, interface groups, traffic shaper queues, bridges.
 * pfSense would delete the firewall rules of a removed interface silently.
 */
/* Rule $r is on interface $ifk or uses it as source/destination ("<if> subnets" or "<if> address") */
function vcm_rule_uses_if($r, $ifk) {
	if (in_array($ifk, explode(',', (string)($r['interface'] ?? '')), true)) {
		return true;
	}
	foreach (array('source', 'destination') as $side) {
		$n = (string)($r[$side]['network'] ?? '');
		if ($n === $ifk || $n === "{$ifk}ip") {
			return true;
		}
	}
	return false;
}

function vcm_interface_usage($ifk, $tid) {
	$out = array();
	/* an interface that is gone already (removed by hand) is not removed by
	   the package, so rules that still name it do not block */
	if (!is_array(config_get_path("interfaces/{$ifk}"))) {
		return $out;
	}
	foreach ((array)config_get_path('filter/rule', array()) as $i => $r) {
		if (vcm_rule_uses_if($r, $ifk)) {
			$out[] = vcm_rule_label($r, $i) . (vcm_rule_is_scg($r) ?
				' – ' . vcm_t('made by ShaperClassGen: first take this interface out of its rules there (Firewall > Shaper Class Generator)') : '');
		}
	}
	foreach ((array)config_get_path('nat/rule', array()) as $i => $r) {
		if (vcm_rule_uses_if($r, $ifk)) {
			$out[] = vcm_t('Port forward "%s"', trim((string)($r['descr'] ?? '')) ?: '#' . ($i + 1));
		}
	}
	foreach ((array)config_get_path('nat/onetoone', array()) as $i => $r) {
		if (vcm_rule_uses_if($r, $ifk)) {
			$out[] = vcm_t('1:1 NAT "%s"', trim((string)($r['descr'] ?? '')) ?: '#' . ($i + 1));
		}
	}
	foreach ((array)config_get_path('nat/outbound/rule', array()) as $i => $r) {
		if (vcm_rule_uses_if($r, $ifk) && vcm_marker_parse((string)($r['descr'] ?? '')) !== $tid) {
			$out[] = vcm_t('Outbound NAT rule "%s"', trim((string)($r['descr'] ?? '')) ?: '#' . ($i + 1));
		}
	}
	foreach ((array)config_get_path('ifgroups/ifgroupentry', array()) as $g) {
		if (in_array($ifk, preg_split('/[\s,]+/', (string)($g['members'] ?? '')), true)) {
			$out[] = vcm_t('Interface group "%s"', (string)($g['ifname'] ?? ''));
		}
	}
	foreach ((array)config_get_path('shaper/queue', array()) as $q) {
		if (($q['interface'] ?? '') === $ifk) {
			$out[] = vcm_t('Traffic shaper queue "%s"', (string)($q['name'] ?? ''));
		}
	}
	foreach ((array)config_get_path('bridges/bridged', array()) as $b) {
		if (in_array($ifk, explode(',', (string)($b['members'] ?? '')), true)) {
			$out[] = vcm_t('Bridge %s', (string)($b['bridgeif'] ?? ''));
		}
	}
	$lists = array(
		'unbound/active_interface' => vcm_t('DNS Resolver: network interfaces'),
		'unbound/outgoing_interface' => vcm_t('DNS Resolver: outgoing network interfaces'),
		'dnsmasq/interface' => vcm_t('DNS Forwarder: interfaces'),
	);
	foreach ($lists as $path => $label) {
		if (in_array($ifk, explode(',', (string)config_get_path($path, '')), true)) {
			$out[] = $label;
		}
	}
	foreach ((array)config_get_path('virtualip/vip', array()) as $v) {
		if (($v['interface'] ?? '') === $ifk) {
			$out[] = vcm_t('Virtual IP %s', (string)($v['subnet'] ?? ''));
		}
	}
	foreach (array('openvpn/openvpn-server', 'openvpn/openvpn-client') as $path) {
		foreach ((array)config_get_path($path, array()) as $s) {
			if (($s['interface'] ?? '') === $ifk) {
				$out[] = ($path === 'openvpn/openvpn-server') ? vcm_t('OpenVPN server "%s"', (string)($s['description'] ?? '')) : vcm_t('OpenVPN client "%s"', (string)($s['description'] ?? ''));
			}
		}
	}
	foreach ((array)config_get_path('ipsec/phase1', array()) as $p) {
		if (($p['interface'] ?? '') === $ifk) {
			$out[] = vcm_t('IPsec tunnel "%s"', (string)($p['descr'] ?? ''));
		}
	}
	return $out;
}

/* Host aliases whose addresses contain $ip (also through nested aliases) */
function vcm_aliases_with_ip($ip) {
	$aliases = array();
	foreach ((array)config_get_path('aliases/alias', array()) as $a) {
		if (is_array($a) && in_array($a['type'] ?? '', array('host', 'network'), true)) {
			$aliases[(string)($a['name'] ?? '')] = preg_split('/\s+/', trim((string)($a['address'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
		}
	}
	$hit = array();
	do {
		$n = count($hit);
		foreach ($aliases as $name => $addrs) {
			if (isset($hit[$name])) {
				continue;
			}
			foreach ($addrs as $x) {
				if ($x === $ip || $x === "{$ip}/32" || isset($hit[$x])) {
					$hit[$name] = true;
					break;
				}
			}
		}
	} while (count($hit) > $n);
	return array_keys($hit);
}

/*
 * Where monitor IP $ip is used besides the gateway: firewall and port
 * forward rules with it as source or destination, directly or through a host
 * alias. pfSense routes a monitor IP through its gateway, so such rules
 * change behaviour when the monitor IP goes away or changes. Firewall rules
 * with their own gateway (policy routing) do not use that route and are
 * left out.
 */
function vcm_monitor_usage($ip) {
	$out = array();
	if (!filter_var($ip, FILTER_VALIDATE_IP)) {
		return $out;
	}
	$names = array_merge(array($ip, "{$ip}/32"), vcm_aliases_with_ip($ip));
	$uses = function ($r) use ($names) {
		foreach (array('source', 'destination') as $sd) {
			$a = (string)($r[$sd]['address'] ?? '');
			if ($a !== '' && in_array($a, $names, true)) {
				return true;
			}
		}
		return false;
	};
	foreach ((array)config_get_path('filter/rule', array()) as $i => $r) {
		/* a rule with its own gateway (policy routing) ignores the monitor route */
		if (is_array($r) && trim((string)($r['gateway'] ?? '')) === '' && $uses($r)) {
			$out[] = vcm_rule_label($r, $i) . ' ' . vcm_t('(monitor IP %s)', $ip);
		}
	}
	foreach ((array)config_get_path('nat/rule', array()) as $i => $r) {
		if (is_array($r) && $uses($r)) {
			$out[] = vcm_t('Port forward "%s"', trim((string)($r['descr'] ?? '')) ?: '#' . ($i + 1)) . ' ' . vcm_t('(monitor IP %s)', $ip);
		}
	}
	return $out;
}

/* Effective monitor IP of gateway $name ('' = not monitored or unknown) */
function vcm_gateway_monitor_ip($name) {
	foreach ((array)config_get_path('gateways/gateway_item', array()) as $g) {
		if (is_array($g) && ($g['name'] ?? '') === $name) {
			if (isset($g['monitor_disable'])) {
				return '';
			}
			foreach (array('monitor', 'gateway') as $f) {
				if (filter_var($g[$f] ?? '', FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
					return (string)$g[$f];
				}
			}
		}
	}
	return '';
}
