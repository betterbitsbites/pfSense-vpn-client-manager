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
function vcm_gateway_usage($name) {
	$out = array();
	$groups = vcm_gateway_groups_of($name);
	foreach ($groups as $g) {
		$out[] = vcm_t('Gateway group "%s"', $g);
	}
	foreach ((array)config_get_path('filter/rule', array()) as $i => $r) {
		$gw = (string)($r['gateway'] ?? '');
		if ($gw === $name) {
			$out[] = vcm_rule_label($r, $i);
		} elseif ($gw !== '' && in_array($gw, $groups, true)) {
			$out[] = vcm_rule_label($r, $i) . ' ' . vcm_t('(through gateway group "%s")', $gw);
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
function vcm_interface_usage($ifk, $tid) {
	$out = array();
	foreach ((array)config_get_path('filter/rule', array()) as $i => $r) {
		if (in_array($ifk, explode(',', (string)($r['interface'] ?? '')), true)) {
			$out[] = vcm_rule_label($r, $i);
		}
	}
	foreach ((array)config_get_path('nat/rule', array()) as $i => $r) {
		if (($r['interface'] ?? '') === $ifk) {
			$out[] = vcm_t('Port forward "%s"', trim((string)($r['descr'] ?? '')) ?: '#' . ($i + 1));
		}
	}
	foreach ((array)config_get_path('nat/onetoone', array()) as $i => $r) {
		if (($r['interface'] ?? '') === $ifk) {
			$out[] = vcm_t('1:1 NAT "%s"', trim((string)($r['descr'] ?? '')) ?: '#' . ($i + 1));
		}
	}
	foreach ((array)config_get_path('nat/outbound/rule', array()) as $i => $r) {
		if (($r['interface'] ?? '') === $ifk && vcm_marker_parse((string)($r['descr'] ?? '')) !== $tid) {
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
	return $out;
}
