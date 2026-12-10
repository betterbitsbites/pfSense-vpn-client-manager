<?php
/*
 * vpn_vcm_overview.php
 *
 * VPN Client Manager: overview of all managed tunnels, grouped by entry,
 * type and location, with status and actions (restart, activate,
 * deactivate, delete), single or for the selected tunnels.
 * Licensed under the Apache License, Version 2.0
 */
##|+PRIV
##|*IDENT=page-vpn-vpnclientmanager
##|*NAME=VPN: VPN Client Manager
##|*DESCR=Allow access to the VPN Client Manager pages.
##|*MATCH=vpn_vcm_*
##|-PRIV

require_once('guiconfig.inc');
require_once('/usr/local/pkg/vpnclientmanager.inc');

$pgtitle = array(gettext('VPN'), vcm_t('VPN Client Manager'), vcm_t('Overview'));
$pglinks = array('', '@self', '@self');

$h = function ($s) {
	return htmlspecialchars((string)$s);
};
$actions_ok = array('enable', 'disable', 'delete', 'foreigngw', 'foreignnat');
$valid_ids = function ($list) {
	$out = array();
	foreach ((array)$list as $id) {
		if (is_string($id) && preg_match('/^t\d+$/', $id) && vcm_tunnel($id) !== null && !in_array($id, $out, true)) {
			$out[] = $id;
		}
	}
	return $out;
};

$messages = array();
$confirm = (is_string($_GET['confirm'] ?? null) && in_array($_GET['confirm'], $actions_ok, true)) ? $_GET['confirm'] : '';
$confirm_ids = $valid_ids(explode(',', is_string($_GET['ids'] ?? null) ? $_GET['ids'] : ''));
$switch = !empty($_GET['switch']);
$monitor_ids = $valid_ids(explode(',', is_string($_GET['monitor'] ?? null) ? $_GET['monitor'] : ''));
$vlan_ids = $valid_ids(explode(',', is_string($_GET['vlans'] ?? null) ? $_GET['vlans'] : ''));
$vlan_post = is_array($_POST['vlan_set'] ?? null) ? array_values(array_filter($_POST['vlan_set'], 'is_string')) : null;
$result = null;
$lan_all = vcm_lan_interfaces();
$cover = (is_string($_GET['cover'] ?? null) && isset($lan_all[$_GET['cover']])) ? $_GET['cover'] : '';

if (isset($_POST['exclude']) && is_string($_POST['exclude']) && isset($lan_all[$_POST['exclude']])) {
	vcm_excluded_ifs_set(array_merge(vcm_excluded_ifs(), array($_POST['exclude'])));
	write_config('VPN Client Manager: ' . vcm_t('%s excluded from the VPN NAT check', $lan_all[$_POST['exclude']]['descr']));
	$messages[] = array('success', vcm_t('%s is no longer checked. Undo under Settings.', $lan_all[$_POST['exclude']]['descr']));
} elseif ($cover !== '' && isset($_POST['execute_cover'])) {
	$plan = vcm_coverage_plan($cover, $valid_ids($_POST['cover_tids'] ?? array()));
	if ($plan['errors']) {
		$messages[] = array('warning', implode(' ', $plan['errors']));
	} else {
		$names = implode(', ', array_map(function ($t) {
			return $t['gw_name'];
		}, $plan['tunnels']));
		$msg = vcm_t('NAT rules for %1$s added to: %2$s', $lan_all[$cover]['descr'], $names);
		$r = vcm_paths_execute($plan, 'VPN Client Manager: ' . $msg);
		$messages[] = array('success', $msg);
		if ($r['reload_errors']) {
			$messages[] = array('warning', implode('; ', $r['reload_errors']));
		}
		$cover = '';
	}
}

if (isset($_POST['act']) || isset($_POST['bulk'])) {
	if (isset($_POST['act']) && is_string($_POST['act']) && strpos($_POST['act'], ':') !== false) {
		list($act, $one) = explode(':', $_POST['act'], 2);
		$ids = $valid_ids(array($one));
	} else {
		$act = is_string($_POST['bulk']) ? $_POST['bulk'] : '';
		$ids = $valid_ids($_POST['ids'] ?? array());
	}
	if (!$ids) {
		$messages[] = array('warning', vcm_t('No tunnel selected.'));
	} elseif ($act === 'restart') {
		$r = vcm_restart($ids);
		if ($r['restarted']) {
			$messages[] = array('success', vcm_t('Restarted: %s', implode(', ', array_map(function ($id) {
				return vcm_tunnel($id)['gw_name'];
			}, $r['restarted']))));
		}
		foreach ($r['errors'] as $e) {
			$messages[] = array('warning', $e);
		}
	} elseif ($act === 'monitor') {
		pfSenseHeader('vpn_vcm_overview.php?monitor=' . implode(',', $ids));
		exit;
	} elseif ($act === 'vlans') {
		pfSenseHeader('vpn_vcm_overview.php?vlans=' . implode(',', $ids));
		exit;
	} elseif (in_array($act, $actions_ok, true)) {
		pfSenseHeader('vpn_vcm_overview.php?confirm=' . $act . '&ids=' . implode(',', $ids));
		exit;
	}
} elseif ($vlan_ids && isset($_POST['execute_vlans'])) {
	$plan = vcm_vlan_plan($vlan_ids, $vlan_post ?? array());
	if ($plan['errors']) {
		foreach ($plan['errors'] as $e) {
			$messages[] = array('danger', $e);
		}
	} else {
		$list = implode(', ', array_map(function ($id) {
			return vcm_tunnel($id)['gw_name'];
		}, $plan['done']));
		$result = vcm_paths_execute($plan, 'VPN Client Manager: ' . vcm_t('VLANs changed: %s', $list));
		$messages[] = array('success', vcm_t('VLANs changed: %s', $list));
		foreach ($plan['blocked'] as $id => $why) {
			$messages[] = array('warning', vcm_t('%1$s was left out: %2$s', vcm_tunnel($id)['gw_name'] ?? $id, implode('; ', $why)));
		}
		if ($result['reload_errors']) {
			$messages[] = array('warning', vcm_t('The configuration was saved, but these parts could not be reloaded. Check them or reboot:') . ' ' . implode('; ', $result['reload_errors']));
		}
		$vlan_ids = array();
	}
} elseif ($monitor_ids && isset($_POST['execute_monitor'])) {
	$assign = array();
	foreach ($monitor_ids as $id) {
		/* a typed IP wins over the choice from the pool list */
		$v = $_POST['mon'][$id] ?? '';
		$o = $_POST['mon_other'][$id] ?? '';
		$o = is_string($o) ? trim($o) : '';
		$assign[$id] = ($o !== '') ? $o : (is_string($v) ? trim($v) : '');
	}
	$plan = vcm_monitor_plan($assign);
	if ($plan['errors']) {
		foreach ($plan['errors'] as $e) {
			$messages[] = array('danger', $e);
		}
	} else {
		$list = implode(', ', array_map(function ($id) use ($plan) {
			return vcm_tunnel($id)['gw_name'] . ' → ' . $plan['assign'][$id];
		}, $plan['done']));
		$result = vcm_paths_execute($plan, 'VPN Client Manager: ' . vcm_t('Monitor IP set: %s', $list));
		$messages[] = array('success', vcm_t('Monitor IP set: %s', $list));
		if ($result['reload_errors']) {
			$messages[] = array('warning', vcm_t('The configuration was saved, but these parts could not be reloaded. Check them or reboot:') . ' ' . implode('; ', $result['reload_errors']));
		}
		$monitor_ids = array();
	}
} elseif ($confirm !== '' && isset($_POST['execute'])) {
	$plan = vcm_action_plan($confirm, $confirm_ids, array('switch' => $switch));
	/* run only what was shown: the configuration may have changed since the preview */
	if (!$plan['errors'] && is_string($_POST['plan_hash'] ?? null) && !hash_equals(vcm_plan_hash($plan), $_POST['plan_hash'])) {
		$messages[] = array('danger', vcm_t('The preview is out of date: the configuration changed since it was shown. Check the new preview and run it again.'));
	} elseif (!$plan['errors']) {
		$names = array_map(function ($id) {
			return vcm_tunnel($id)['gw_name'];
		}, $plan['done']);
		$list = implode(', ', $names);
		$labels = array('enable' => vcm_t('Activated: %s', $list), 'disable' => vcm_t('Deactivated: %s', $list), 'delete' => vcm_t('Deleted: %s', $list),
			'foreigngw' => vcm_t('Other gateways removed from: %s', $list), 'foreignnat' => vcm_t('Other outbound NAT rules removed from: %s', $list));
		/* answer the browser first: the reloads of many tunnels take longer than the web server waits */
		$job = vcm_job_start();
		vcm_job_detach('vpn_vcm_overview.php?job=' . $job);
		$result = vcm_paths_execute($plan, 'VPN Client Manager: ' . $labels[$confirm]);
		$messages[] = array('success', $labels[$confirm]);
		foreach ($plan['blocked'] as $id => $why) {
			$messages[] = array('warning', vcm_t('%1$s was left out: %2$s', vcm_tunnel($id)['gw_name'] ?? $id, implode('; ', $why)));
		}
		if ($result['reload_errors']) {
			$messages[] = array('warning', vcm_t('The configuration was saved, but these parts could not be reloaded. Check them or reboot:') . ' ' . implode('; ', $result['reload_errors']));
		}
		vcm_job_finish($job, $messages);
		exit;
	}
}

/* result of an action run after the answer (see vcm_job_detach) */
$job_running = false;
if (is_string($_GET['job'] ?? null) && ($j = vcm_job_load($_GET['job'])) !== null) {
	if (!empty($j['done'])) {
		$messages = array_merge($messages, $j['messages']);
		vcm_job_delete($_GET['job']);
	} elseif (($j['created'] ?? 0) > time() - 900) {
		$job_running = true;
		$messages[] = array('info', vcm_t('The changes are being applied.') . ' ' . vcm_t('This page reloads until they are done.') .
			(isset($j['step']) ? ' ' . vcm_t('Running: %1$s (for %2$d s)', $j['step'], time() - (int)$j['step_since']) : ''));
	}
}

include('head.inc');
if ($job_running) {
	print('<meta http-equiv="refresh" content="3">');
}
vcm_tabs('overview');
foreach ($messages as $m) {
	print_info_box($h($m[1]), $m[0], false);
}
/* while a job runs, no status of the tunnels: reading it may wait for the running step */
if ($job_running) {
	include('foot.inc');
	exit;
}

/* ---------- VLANs of tunnels ---------- */

if ($vlan_ids) {
	$lan = vcm_lan_interfaces();
	if ($vlan_post === null) {
		/* pre-checked: the VLANs the selected tunnels have now */
		$vlan_post = array();
		foreach ($vlan_ids as $id) {
			$vlan_post = array_merge($vlan_post, vcm_tunnel_nat_vlans(vcm_tunnel($id)));
		}
		$vlan_post = array_values(array_unique($vlan_post));
	}
	$plan = vcm_vlan_plan($vlan_ids, $vlan_post);
	$url = 'vpn_vcm_overview.php?vlans=' . implode(',', $vlan_ids);
?>
<form method="post" action="<?=$h($url)?>">
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=$h(vcm_t('VLANs of %s', implode(', ', array_map(function ($id) {
		return vcm_tunnel($id)['gw_name'];
	}, $vlan_ids))))?></h2></div>
	<div class="panel-body">
		<p><?=vcm_t('Traffic of the checked interfaces may leave through the tunnel (own outbound NAT rules). With several tunnels selected, all of them get exactly these.')?></p>
<?php foreach ($lan as $k => $l): ?>
		<div class="checkbox"><label><input type="checkbox" name="vlan_set[]" value="<?=$h($k)?>"<?=in_array($k, $vlan_post, true) ? ' checked' : ''?>> <?=$h($l['descr'] . ' (' . $l['subnet'] . ')')?></label></div>
<?php endforeach; ?>
<?php if (!$plan['errors']): ?>
		<?=vcm_changes_table($plan['changes'])?>
<?php endif; ?>
<?php foreach ($plan['blocked'] as $id => $why): ?>
		<p><span class="label label-warning"><?=$h(vcm_tunnel($id)['gw_name'])?></span> <?=$h(implode('; ', $why))?></p>
<?php endforeach; ?>
		<p class="help-block"><?=vcm_t('Your firewall rules decide which traffic uses the tunnel; these NAT rules only let it out.')?></p>
	</div>
</div>
<nav class="action-buttons">
	<button type="submit" name="refresh_vlans" value="1" class="btn btn-primary"><i class="fa-solid fa-arrows-rotate icon-embed-btn"></i><?=vcm_t('Update preview')?></button>
	<button type="submit" name="execute_vlans" value="1" class="btn btn-success"<?=$plan['errors'] ? ' disabled' : ''?>><i class="fa-solid fa-check icon-embed-btn"></i><?=vcm_t('Execute')?></button>
	<a href="vpn_vcm_overview.php" class="btn btn-default"><i class="fa-solid fa-arrow-left icon-embed-btn"></i><?=vcm_t('Back to the overview')?></a>
</nav>
</form>
<?php
	include('foot.inc');
	exit;
}

/* ---------- monitor IPs ---------- */

if ($monitor_ids) {
	/* show the IPs that will be set: typed ones after a refusal, else distinct free pool IPs */
	$free = vcm_pool_free();
	$descr = array();
	foreach (vcm_pool() as $r) {
		$descr[$r['ip']] = $r['descr'];
	}
	$prefill = array();
	$other = array();
	foreach ($monitor_ids as $id) {
		$typed = $_POST['mon'][$id] ?? null;
		$typed_other = $_POST['mon_other'][$id] ?? '';
		$other[$id] = is_string($typed_other) ? trim($typed_other) : '';
		if (is_string($typed)) {
			$prefill[$id] = trim($typed);
			/* a typed value that is not a free pool IP goes back into the other-IP field */
			if ($prefill[$id] !== '' && !in_array($prefill[$id], $free, true)) {
				$other[$id] = ($other[$id] !== '') ? $other[$id] : $prefill[$id];
				$prefill[$id] = '';
			}
		} else {
			$next = vcm_pool_free(array_values($prefill));
			$prefill[$id] = $next[0] ?? '';
		}
	}
?>
<form method="post" action="<?=$h('vpn_vcm_overview.php?monitor=' . implode(',', $monitor_ids))?>">
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Assign monitor IPs')?></h2></div>
	<div class="panel-body table-responsive">
		<table class="table table-condensed">
			<thead><tr><th><?=vcm_t('Gateway')?></th><th><?=vcm_t('Current monitor IP')?></th><th><?=vcm_t('New monitor IP')?></th></tr></thead>
			<tbody>
<?php foreach ($monitor_ids as $id):
	$t = vcm_tunnel($id);
	$cur = vcm_gateway_monitor_ip($t['gw_name']); ?>
				<tr>
					<td><?=$h($t['gw_name'])?></td>
					<td><?=($cur !== '') ? $h($cur) : '<span class="label label-warning">' . vcm_t('not monitored') . '</span>'?></td>
					<td>
						<select class="form-control input-sm" style="max-width: 24em; display: inline-block" name="mon[<?=$h($id)?>]">
							<option value=""<?=($prefill[$id] === '') ? ' selected' : ''?>><?=$h(vcm_t('next free pool IP'))?></option>
<?php foreach ($free as $ip): ?>
							<option value="<?=$h($ip)?>"<?=($prefill[$id] === $ip) ? ' selected' : ''?>><?=$h($ip . (($descr[$ip] ?? '') !== '' ? ' – ' . $descr[$ip] : ''))?></option>
<?php endforeach; ?>
						</select>
						<input class="form-control input-sm" style="max-width: 12em; display: inline-block" name="mon_other[<?=$h($id)?>]" value="<?=$h($other[$id])?>" placeholder="<?=$h(vcm_t('or another IP'))?>">
					</td>
				</tr>
<?php endforeach; ?>
			</tbody>
		</table>
		<p class="help-block"><?=$h(vcm_t('Choose a free IP of the monitoring pool (%d free) or type another IP; a typed IP wins.', count($free)))?>
			<?=vcm_t('pfSense routes the monitor IP through this gateway.')?></p>
	</div>
</div>
<nav class="action-buttons">
	<button type="submit" name="execute_monitor" value="1" class="btn btn-success"><i class="fa-solid fa-check icon-embed-btn"></i><?=vcm_t('Execute')?></button>
	<a href="vpn_vcm_overview.php" class="btn btn-default"><i class="fa-solid fa-arrow-left icon-embed-btn"></i><?=vcm_t('Back to the overview')?></a>
</nav>
</form>
<?php
	include('foot.inc');
	exit;
}

/* ---------- confirmation ---------- */

if ($confirm !== '' && $confirm_ids) {
	$plan = vcm_action_plan($confirm, $confirm_ids, array('switch' => $switch));
	$titles = array('enable' => vcm_t('Confirm: activate tunnels'), 'disable' => vcm_t('Confirm: deactivate tunnels'), 'delete' => vcm_t('Confirm: delete tunnels'),
		'foreigngw' => vcm_t('Confirm: remove other gateways from tunnel interfaces'),
		'foreignnat' => vcm_t('Confirm: remove other outbound NAT rules from tunnel interfaces'));
	$url = 'vpn_vcm_overview.php?confirm=' . $confirm . '&ids=' . implode(',', $confirm_ids) . ($switch ? '&switch=1' : '');
	if ($plan['blocked']) {
		$li = '';
		foreach ($plan['blocked'] as $id => $why) {
			$t = vcm_tunnel($id);
			$li .= '<li><strong>' . $h($t['gw_name'] ?? $id) . '</strong><ul><li>' . implode('</li><li>', array_map($h, $why)) . '</li></ul>';
			if (isset($plan['switch'][$id]) && !$switch) {
				$li .= '<a class="btn btn-xs btn-warning" href="' . $h('vpn_vcm_overview.php?confirm=' . $confirm . '&ids=' . implode(',', $confirm_ids) . '&switch=1') . '">' . vcm_t('Switch') . '</a>';
			}
			if ($confirm === 'delete' && $t !== null && vcm_foreign_nat($t)) {
				$li .= '<p>' . $h(vcm_t('Outbound NAT rules on the tunnel interface that do not belong to this tunnel (made by hand or left over from an interface deleted earlier) can be removed first:')) .
					' <a class="btn btn-xs btn-danger" href="' . $h('vpn_vcm_overview.php?confirm=foreignnat&ids=' . $id) . '">' . vcm_t('Remove these NAT rules') . '</a></p>';
			}
			$li .= '</li>';
		}
		print_info_box(vcm_t('These tunnels are left out because they are still in use or cannot be changed:') . '<ul>' . $li . '</ul>', 'warning', false);
	}
	if (!$plan['errors']) {
?>
<form method="post" action="<?=$h($url)?>">
<input type="hidden" name="plan_hash" value="<?=$h(vcm_plan_hash($plan))?>">
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=$h($titles[$confirm])?></h2></div>
	<div class="panel-body table-responsive">
		<?=vcm_changes_table($plan['changes'])?>
		<p class="help-block"><?=vcm_t('Everything is saved in one step and then reloaded. Make a backup first (Diagnostics > Backup & Restore) if you are unsure.')?></p>
	</div>
</div>
<nav class="action-buttons">
	<button type="submit" name="execute" value="1" class="btn <?=($confirm === 'delete') ? 'btn-danger' : 'btn-success'?>"><i class="fa-solid fa-check icon-embed-btn"></i><?=vcm_t('Execute')?></button>
	<a href="vpn_vcm_overview.php" class="btn btn-default"><i class="fa-solid fa-arrow-left icon-embed-btn"></i><?=vcm_t('Back to the overview')?></a>
</nav>
</form>
<?php
	} else {
		print_info_box($h(implode(' ', $plan['errors'])), 'info', false);
		print('<a href="vpn_vcm_overview.php" class="btn btn-default">' . vcm_t('Back to the overview') . '</a>');
	}
	include('foot.inc');
	exit;
}

/* ---------- add an interface to tunnels ---------- */

if ($cover !== '') {
	$sel = isset($_GET['tids']) ? $valid_ids(explode(',', (string)$_GET['tids'])) : vcm_coverage_preselect($cover);
	if (isset($_POST['refresh_cover'])) {
		$sel = $valid_ids($_POST['cover_tids'] ?? array());
	}
	$tun = vcm_coverage_tunnels();
	$plan = vcm_coverage_plan($cover, $sel);
	$url = 'vpn_vcm_overview.php?cover=' . $cover;
?>
<form method="post" action="<?=$h($url)?>">
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=$h(vcm_t('Add %s to tunnels', $lan_all[$cover]['descr']))?></h2></div>
	<div class="panel-body">
<?php foreach ($tun as $id => $x):
	$has = in_array($cover, $x['vlans'], true); ?>
		<div class="checkbox"><label><input type="checkbox" name="cover_tids[]" value="<?=$h($id)?>"<?=in_array($id, $sel, true) ? ' checked' : ''?><?=$has ? ' disabled' : ''?>>
			<?=$h($x['t']['gw_name'])?> <small>(<?=$h(implode(', ', array_map(function ($k) use ($lan_all) {
				return $lan_all[$k]['descr'] ?? $k;
			}, $x['vlans'])))?>)</small><?=$has ? ' – ' . vcm_t('already has it') : ''?></label></div>
<?php endforeach; ?>
		<p class="help-block"><?=vcm_t('Preselected are the tunnels that have the most other interfaces. Existing rules are not changed.')?></p>
<?php if (!$plan['errors']): ?>
		<?=vcm_changes_table($plan['changes'])?>
<?php else: ?>
		<p class="text-warning"><?=$h(implode(' ', $plan['errors']))?></p>
<?php endif; ?>
	</div>
</div>
<nav class="action-buttons">
	<button type="submit" name="refresh_cover" value="1" class="btn btn-primary"><i class="fa-solid fa-arrows-rotate icon-embed-btn"></i><?=vcm_t('Update preview')?></button>
	<button type="submit" name="execute_cover" value="1" class="btn btn-success"><i class="fa-solid fa-check icon-embed-btn"></i><?=vcm_t('Execute')?></button>
	<a href="vpn_vcm_overview.php" class="btn btn-default"><i class="fa-solid fa-arrow-left icon-embed-btn"></i><?=vcm_t('Back to the overview')?></a>
</nav>
</form>
<?php
	include('foot.inc');
	exit;
}

/* ---------- list ---------- */

$tunnels = vcm_tunnels();
if (!$tunnels) {
	print_info_box(vcm_t('No managed tunnels yet. Import VPN files to get started.'), 'info', false);
}
$ctx = $tunnels ? vcm_status_context() : array();
$lan = $lan_all;

/* interfaces without (complete) NAT rules to the VPN tunnels */
$cov = vcm_coverage();
if ($cov['uncovered'] || $cov['partial']) {
	$btns = function ($ifk) use ($h) {
		return ' <a class="btn btn-xs btn-success" href="vpn_vcm_overview.php?cover=' . $h($ifk) . '">' . vcm_t('Add to tunnels') . '</a>' .
			' <form method="post" action="vpn_vcm_overview.php" style="display: inline"><button type="submit" class="btn btn-xs btn-default" name="exclude" value="' .
			$h($ifk) . '">' . vcm_t('Exclude deliberately') . '</button></form>';
	};
	$li = '';
	foreach ($cov['uncovered'] as $ifk) {
		$li .= '<li><strong>' . $h($lan[$ifk]['descr']) . '</strong> (' . $h($lan[$ifk]['subnet']) . '): ' .
			$h(vcm_t('no outbound NAT rule to any VPN tunnel – its traffic cannot use them.')) . $btns($ifk) . '</li>';
	}
	foreach ($cov['partial'] as $ifk => $missing) {
		$li .= '<li><strong>' . $h($lan[$ifk]['descr']) . '</strong>: ' . $h(vcm_t('missing on %s', implode(', ', array_map(function ($id) {
			return vcm_tunnel($id)['gw_name'] ?? $id;
		}, $missing)))) . $btns($ifk) . '</li>';
	}
	print_info_box(vcm_t('Interfaces not covered by the VPN tunnels:') . '<ul>' . $li . '</ul>', $cov['uncovered'] ? 'warning' : 'info', false);
}

/* other gateways on tunnel interfaces (left over from an interface deleted earlier) */
$li = '';
foreach (vcm_tunnels() as $t) {
	$fg = vcm_foreign_gateways($t);
	if ($fg) {
		$li .= '<li><strong>' . $h(vcm_if_label($t['if_key'])) . '</strong>: ' . $h(implode(', ', $fg)) .
			' <a class="btn btn-xs btn-danger" href="' . $h('vpn_vcm_overview.php?confirm=foreigngw&ids=' . $t['id']) . '">' . vcm_t('Remove') . '</a></li>';
	}
}
if ($li !== '') {
	print_info_box(vcm_t('Other gateways on tunnel interfaces (probably left over from an interface deleted earlier; removed only after a confirmation and only when nothing uses them):') .
		'<ul>' . $li . '</ul>', 'warning', false);
}

/* entry → type → tunnels sorted by country, city, gateway name */
$groups = array();
foreach ($tunnels as $t) {
	$groups[$t['entry'] ?? ''][$t['type'] ?? ''][] = $t;
}
$entries = vcm_entries();
uasort($entries, function ($a, $b) {
	return strcasecmp(vcm_entry_name($a), vcm_entry_name($b));
});
$types = array('ovpn' => 'OpenVPN', 'wg' => 'WireGuard');

/* labels instead of coloured text: readable in the light and the dark theme */
$badge = function ($cls, $text) use ($h) {
	$cls = ($cls === 'muted') ? 'default' : $cls;
	return '<span class="label label-' . $cls . '">' . $h($text) . '</span>';
};
?>
<?php if ($tunnels): ?>
<form method="post" action="vpn_vcm_overview.php">
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Managed tunnels')?></h2></div>
	<div class="panel-body table-responsive">
		<table class="table table-hover table-condensed">
			<thead><tr>
				<th><input type="checkbox" id="vcm-select-all" title="<?=vcm_t('Select all / none')?>"></th>
				<th><?=vcm_t('Gateway')?></th><th><?=vcm_t('Location')?></th><th><?=vcm_t('Tunnel')?></th>
				<th><?=vcm_t('Gateway status')?></th><th><?=vcm_t('Monitoring')?></th><th><?=vcm_t('VLANs')?></th>
				<th><?=vcm_t('Key')?></th><th><?=vcm_t('Actions')?></th>
			</tr></thead>
			<tbody>
<?php foreach ($entries as $e):
	$eid = $e['id'];
	if (empty($groups[$eid])) {
		continue;
	} ?>
				<tr><th colspan="9" style="font-size: 1.1em; padding-top: 1em;"><?=$h(vcm_entry_name($e))?></th></tr>
<?php	foreach ($types as $ty => $tyname):
		if (empty($groups[$eid][$ty])) {
			continue;
		}
		$list = $groups[$eid][$ty];
		usort($list, function ($a, $b) {
			return strcmp(($a['country'] ?? '') . '|' . ($a['city'] ?? '') . '|' . $a['gw_name'], ($b['country'] ?? '') . '|' . ($b['city'] ?? '') . '|' . $b['gw_name']);
		}); ?>
				<tr><td></td><th colspan="8" style="font-size: 110%;"><?=$h($tyname)?></th></tr>
<?php		foreach ($list as $t):
			$s = vcm_tunnel_status($t, $ctx);
			$tun = array('up' => $badge('success', vcm_t('up')), 'connecting' => $badge('warning', vcm_t('connecting')),
				'down' => $badge('danger', vcm_t('down')), 'disabled' => $badge('muted', vcm_t('deactivated')), 'unknown' => $badge('muted', vcm_t('unknown')))[$s['tunnel']];
			if ($s['handshake'] !== null) {
				$tun .= '<br><small>' . $h(vcm_t('handshake %s', vcm_ago($s['handshake']))) . '</small>';
			}
			if (!$s['present']) {
				$tun .= '<br>' . $badge('danger', vcm_t('missing: %s', implode(', ', array_map(function ($m) {
					return array('interface' => vcm_t('interface'), 'tunnel' => vcm_t('tunnel'), 'client' => vcm_t('client'), 'gateway' => vcm_t('gateway'))[$m] ?? $m;
				}, $s['missing']))));
			}
			$gwst = array('online' => $badge('success', vcm_t('online')), 'down' => $badge('danger', vcm_t('down')),
				'loss' => $badge('warning', vcm_t('packet loss')), 'delay' => $badge('warning', vcm_t('high latency')),
				/* pfSense reports an unmonitored gateway as online; only say so when the tunnel is up */
				'unmonitored' => ($s['tunnel'] === 'up') ? $badge('success', vcm_t('online (not monitored)')) : $badge('muted', vcm_t('not monitored')), 'unknown' => $badge('muted', vcm_t('unknown')))[$s['gw_status']];
			if ($s['delay'] !== '') {
				$gwst .= '<br><small>' . $h($s['delay'] . ' / ' . $s['loss']) . '</small>';
			}
			$mon = ($s['monitor'] !== '') ? $h($s['monitor']) : $badge('warning', vcm_t('not monitored'));
			$vl = implode(', ', array_map(function ($k) use ($lan) {
				return $lan[$k]['descr'] ?? vcm_if_label($k);
			}, $s['vlans']));
			$key = '';
			if ($s['key_age_days'] !== null) {
				$key = $h(vcm_t('%d days old', $s['key_age_days']));
				if ($s['key_expires_in'] !== null && $s['key_expires_in'] < 0) {
					$key .= '<br>' . $badge('danger', vcm_t('expired'));
				} elseif ($s['key_expires_in'] !== null && $s['key_expires_in'] <= 14) {
					$key .= '<br>' . $badge('warning', vcm_t('expires in %d days', $s['key_expires_in']));
				}
			}
			/* warning set at the entry (renew after X days / expiry date) */
			if (($kw = vcm_key_warning($t)) !== null) {
				$key .= (($key !== '') ? '<br>' : '') . $badge($kw['level'], $kw['text']);
			}
			/* traffic light: green = used (gateway group, rule, route, DNS, default gateway) and on,
			   yellow = on but unused, red = off */
			$used = vcm_gateway_usage($t['gw_name']);
			$lc = !$s['enabled'] ? 'red' : ($used ? 'green' : 'yellow');
			$ltip = $used ? vcm_t('Used by: %s', implode('; ', $used)) : vcm_t('Not used by any gateway group, rule, route or DNS server.');
			$light = '<i class="fa-solid fa-circle vcm-light-' . $lc . '" style="color: ' .
				array('green' => '#5cb85c', 'yellow' => '#f0ad4e', 'red' => '#d9534f')[$lc] . '; margin-right: 0.4em;" title="' . $h($ltip) . '"></i>';
			/* objects changed outside the package (concept: detection of manual changes) */
			$manual = '';
			$diff = vcm_soll_diff($t);
			if ($diff) {
				$pn = vcm_soll_part_names();
				$manual = '<br>' . $badge('warning', vcm_t('manually changed')) . '<br><small>' . $h(implode('; ', array_map(function ($part, $d) use ($pn) {
					return ($pn[$part] ?? $part) . ': ' . implode(', ', array_map(function ($x) use ($part) {
						return vcm_soll_field_label($part, $x[0]);
					}, $d));
				}, array_keys($diff), $diff))) . '</small>';
			}
			$id = $h($t['id']); ?>
				<tr>
					<td><input type="checkbox" class="vcm-sel" name="ids[]" value="<?=$id?>"></td>
					<td><?=$light?><strong><?=$h($t['gw_name'])?></strong><br><small><?=$h($t['descr'] ?? '')?></small><?=($s['server'] !== '') ? '<br><small>' . $h($s['server']) . '</small>' : ''?><?=$manual?></td>
					<td><?=$h(trim(($t['city'] ?? '') . (($t['country'] ?? '') !== '' ? ' (' . $t['country'] . ')' : '')))?></td>
					<td><?=$tun?></td>
					<td><?=$gwst?></td>
					<td><?=$mon?></td>
					<td><?=$h($vl)?></td>
					<td><?=$key?></td>
					<td style="white-space: nowrap">
						<button type="submit" class="btn btn-xs btn-default" name="act" value="monitor:<?=$id?>" title="<?=vcm_t('Monitor IP')?>"><i class="fa-solid fa-heart-pulse"></i></button>
						<button type="submit" class="btn btn-xs btn-default" name="act" value="vlans:<?=$id?>" title="<?=vcm_t('VLANs')?>"><i class="fa-solid fa-network-wired"></i></button>
						<button type="submit" class="btn btn-xs btn-default" name="act" value="restart:<?=$id?>" title="<?=vcm_t('Restart')?>"><i class="fa-solid fa-arrows-rotate"></i></button>
<?php if ($s['enabled']): ?>
						<button type="submit" class="btn btn-xs btn-warning" name="act" value="disable:<?=$id?>" title="<?=vcm_t('Deactivate')?>"><i class="fa-solid fa-ban"></i></button>
<?php else: ?>
						<button type="submit" class="btn btn-xs btn-success" name="act" value="enable:<?=$id?>" title="<?=vcm_t('Activate')?>"><i class="fa-solid fa-check"></i></button>
<?php endif; ?>
						<button type="submit" class="btn btn-xs btn-danger" name="act" value="delete:<?=$id?>" title="<?=vcm_t('Delete')?>"><i class="fa-solid fa-trash-can"></i></button>
					</td>
				</tr>
<?php		endforeach;
	endforeach;
endforeach; ?>
			</tbody>
		</table>
	</div>
</div>
<p class="help-block"><i class="fa-solid fa-circle" style="color: #5cb85c"></i> <?=vcm_t('green: used and on')?> &nbsp;
	<i class="fa-solid fa-circle" style="color: #f0ad4e"></i> <?=vcm_t('yellow: on, but not used')?> &nbsp;
	<i class="fa-solid fa-circle" style="color: #d9534f"></i> <?=vcm_t('red: off')?> &nbsp; <?=vcm_t('(mouse over the dot: where it is used)')?></p>
<nav class="action-buttons">
	<span class="help-inline"><?=vcm_t('Selected tunnels:')?></span>
	<button type="submit" name="bulk" value="monitor" class="btn btn-sm btn-default"><i class="fa-solid fa-heart-pulse icon-embed-btn"></i><?=vcm_t('Monitor IP')?></button>
	<button type="submit" name="bulk" value="vlans" class="btn btn-sm btn-default"><i class="fa-solid fa-network-wired icon-embed-btn"></i><?=vcm_t('VLANs')?></button>
	<button type="submit" name="bulk" value="restart" class="btn btn-sm btn-default"><i class="fa-solid fa-arrows-rotate icon-embed-btn"></i><?=vcm_t('Restart')?></button>
	<button type="submit" name="bulk" value="enable" class="btn btn-sm btn-success"><i class="fa-solid fa-check icon-embed-btn"></i><?=vcm_t('Activate')?></button>
	<button type="submit" name="bulk" value="disable" class="btn btn-sm btn-warning"><i class="fa-solid fa-ban icon-embed-btn"></i><?=vcm_t('Deactivate')?></button>
	<button type="submit" name="bulk" value="delete" class="btn btn-sm btn-danger"><i class="fa-solid fa-trash-can icon-embed-btn"></i><?=vcm_t('Delete')?></button>
	<a href="vpn_vcm_natclean.php" class="btn btn-sm btn-default"><i class="fa-solid fa-arrow-down-wide-short icon-embed-btn"></i><?=vcm_t('Tidy up NAT')?></a>
</nav>
</form>
<script>
//<![CDATA[
(function () {
	var all = document.getElementById('vcm-select-all');
	if (all) {
		all.addEventListener('change', function () {
			document.querySelectorAll('.vcm-sel').forEach(function (c) { c.checked = all.checked; });
		});
	}
})();
//]]>
</script>
<?php endif; ?>

<?php if (!$tunnels): ?>
<nav class="action-buttons"><a href="vpn_vcm_natclean.php" class="btn btn-sm btn-default"><i class="fa-solid fa-arrow-down-wide-short icon-embed-btn"></i><?=vcm_t('Tidy up NAT')?></a></nav>
<?php endif; ?>
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Entries')?></h2></div>
	<div class="panel-body table-responsive">
		<table class="table table-striped table-hover table-condensed">
			<thead><tr><th><?=vcm_t('Entry')?></th><th><?=vcm_t('Provider')?></th><th><?=vcm_t('Tunnels')?></th></tr></thead>
			<tbody>
<?php foreach ($entries as $e):
	$p = vcm_provider($e['provider']);
	$n = 0;
	foreach ($groups[$e['id']] ?? array() as $l) {
		$n += count($l);
	} ?>
				<tr>
					<td><?=$h(vcm_entry_name($e))?></td>
					<td><?=$h($p['name'] ?? '?')?></td>
					<td><?=(int)$n?></td>
				</tr>
<?php endforeach; ?>
<?php if (!$entries): ?>
				<tr><td colspan="3"><?=vcm_t('No entries yet.')?> <a href="vpn_vcm_providers.php"><?=vcm_t('Add a provider and an entry')?></a></td></tr>
<?php endif; ?>
			</tbody>
		</table>
	</div>
</div>
<?php
include('foot.inc');
