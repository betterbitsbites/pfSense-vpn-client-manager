<?php
/*
 * vpnclientmanager_actions.inc
 *
 * VPN Client Manager: actions on managed tunnels (enable, disable, delete,
 * restart), NAT coverage of interfaces and NAT cleanup. Plans are built
 * without writing; vcm_paths_execute() writes a plan with one write_config
 * and reloads.
 * Licensed under the Apache License, Version 2.0
 */

/*
 * Writes a plan and reloads. Plan fields (all optional):
 *   paths          config path => complete new value
 *   deletes        config paths to remove
 *   tunnels        tunnel records to store
 *   tunnels_delete tunnel ids to remove
 *   reload         wg, wg_down (names), ovpn, ovpn_delete (client arrays), if, if_down (keys)
 *   before_write   callable run after the config is set, before write_config
 * Returns array(ok, reload_errors).
 */
function vcm_paths_execute($plan, $msg) {
	$rl = array_merge(array('wg' => array(), 'wg_down' => array(), 'ovpn' => array(), 'ovpn_delete' => array(),
		'if' => array(), 'if_down' => array()), $plan['reload'] ?? array());
	$err = array();
	/* take down what goes away or is switched off, while its config still exists */
	foreach ($rl['if_down'] as $ifk) {
		vcm_reload_step($err, 'interface_bring_down', $ifk, true);
	}
	foreach ($rl['ovpn_delete'] as $c) {
		vcm_reload_step($err, 'openvpn_delete', 'client', $c);
	}
	foreach ($plan['paths'] ?? array() as $path => $value) {
		config_set_path($path, $value);
	}
	foreach ($plan['deletes'] ?? array() as $path) {
		config_del_path($path);
	}
	foreach ($plan['tunnels'] ?? array() as $t) {
		vcm_tunnel_save($t);
	}
	if (!empty($plan['tunnels_delete'])) {
		vcm_list_set('tunnels', array_values(array_filter(vcm_tunnels(), function ($t) use ($plan) {
			return !in_array($t['id'], $plan['tunnels_delete'], true);
		})));
	}
	if (isset($plan['before_write']) && is_callable($plan['before_write'])) {
		($plan['before_write'])();
	}
	write_config($msg);

	$wg = array_values(array_unique(array_merge($rl['wg'], $rl['wg_down'])));
	if ($wg) {
		vcm_reload_step($err, 'wg_resync');
		if (vcm_call('wg_is_service_running')) {
			vcm_reload_step($err, 'wg_tunnel_sync', $wg, true);
		} else {
			vcm_reload_step($err, 'wg_service_fpm_restart');
		}
	}
	foreach ($rl['ovpn'] as $c) {
		vcm_reload_step($err, 'openvpn_resync', 'client', $c);
	}
	foreach ($rl['if'] as $ifk) {
		vcm_reload_step($err, 'interface_configure', $ifk, false);
	}
	vcm_reload_step($err, 'setup_gateways_monitor');
	vcm_reload_step($err, 'system_routing_configure');
	vcm_reload_step($err, 'filter_configure');
	vcm_reload_step($err, 'services_unbound_configure', false);
	return array('ok' => true, 'reload_errors' => $err);
}
