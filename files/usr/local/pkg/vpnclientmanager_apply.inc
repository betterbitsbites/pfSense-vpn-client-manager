<?php
/*
 * vpnclientmanager_apply.inc
 *
 * VPN Client Manager: plans and executes the creation of tunnels
 * (config changes, then pfSense's reload functions).
 * Licensed under the Apache License, Version 2.0
 */

/* pfSense parts used for reloading; loaded only where present (not in tests) */
foreach (array('/etc/inc/openvpn.inc', '/etc/inc/interfaces.inc', '/etc/inc/gwlb.inc', '/etc/inc/filter.inc',
	'/etc/inc/services.inc', '/usr/local/pkg/wireguard/includes/wg.inc', '/usr/local/pkg/wireguard/includes/wg_service.inc') as $__f) {
	if (is_readable($__f)) {
		require_once($__f);
	}
}
unset($__f);

/*
 * Calls a pfSense function if it exists. A missing function is noted in
 * $GLOBALS['vcm_call_log'] as "missing <fn>" and null is returned.
 */
function vcm_call($fn, ...$args) {
	if (!function_exists($fn)) {
		$GLOBALS['vcm_call_log'][] = "missing {$fn}";
		return null;
	}
	return $fn(...$args);
}
