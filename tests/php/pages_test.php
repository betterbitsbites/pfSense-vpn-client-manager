<?php
require_once(__DIR__ . '/_boot.php');
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';

// pages_render
foreach (array('vpn_vcm_overview.php' => 'Overview', 'vpn_vcm_providers.php' => 'Providers', 'vpn_vcm_settings.php' => 'Settings') as $p => $tab) {
	$o = render_page($p);
	check(!preg_match($bad, $o), "$p renders without warnings");
	check(strpos($o, ">[$tab]<") !== false, "$p marks tab $tab");
}
$o = render_page('vpn_vcm_overview.php');
check(strpos($o, 'No managed tunnels yet') !== false, 'overview empty hint');

// settings_post_ok
$post = array_merge(vcm_settings_defaults(), array('save' => 'Save', 'naming_method' => 'prefix', 'name_prefix' => 'NET', 'update_interval' => 'daily', 'type_suffix' => 'yes'));
$o = render_page('vpn_vcm_settings.php', $post);
check(strpos($o, 'WRITE_CONFIG:') !== false && !preg_match($bad, $o), 'settings saved');
check(($page_cfg['installedpackages']['vpnclientmanager']['settings']['naming_method'] ?? '') === 'prefix', 'settings value stored');
check(($page_cfg['installedpackages']['vpnclientmanager']['settings']['type_suffix'] ?? '') === 'on', 'checkbox stored as on');

// settings_post_invalid
$o = render_page('vpn_vcm_settings.php', array_merge($post, array('naming_method' => 'foo', 'location_codes' => "FRA Frankfurt")));
check(strpos($o, 'ERRORS:') !== false && strpos($o, 'WRITE_CONFIG:') === false, 'invalid settings rejected');
check(strpos($o, 'FRA Frankfurt') !== false, 'invalid input kept in form');

// provider_post_and_entry
$o = render_page('vpn_vcm_providers.php', array('save_provider' => 'Save', 'name' => 'Privado', 'short' => '', 'pattern' => '', 'notes' => ''));
check(strpos($o, 'WRITE_CONFIG:') !== false, 'provider saved');
$cfg = $page_cfg;
check(($cfg['installedpackages']['vpnclientmanager']['providers']['item'][0]['short'] ?? '') === 'PRIV', 'short filled from known values');
$o = render_page('vpn_vcm_providers.php', array('save_provider' => 'Save', 'name' => 'OwnVPN', 'short' => ''), array(), $cfg);
check(strpos($o, 'ERRORS:') !== false, 'unknown provider without short rejected');
$o = render_page('vpn_vcm_providers.php', array('save_entry' => 'Save', 'provider' => 'p1', 'suffix' => 'Home', 'ovpn_user' => 'u', 'ovpn_pass' => 'secret', 'warn_mode' => 'off'), array(), $cfg);
check(strpos($o, 'WRITE_CONFIG:') !== false && !preg_match($bad, $o), 'entry saved');
$cfg = $page_cfg;
$o = render_page('vpn_vcm_overview.php', array(), array(), $cfg);
check(strpos($o, 'Privado_Home') !== false, 'overview lists entry');
$o = render_page('vpn_vcm_providers.php', array(), array(), $cfg);
check(strpos($o, 'Privado_Home') !== false && strpos($o, 'PRIV') !== false, 'providers page lists provider and entry');

// password_never_rendered
$o = render_page('vpn_vcm_providers.php', array(), array('act' => 'entry', 'id' => 'e1'), $cfg);
check(strpos($o, 'name="suffix"') !== false && strpos($o, 'secret') === false, 'password not rendered');
$o = render_page('vpn_vcm_providers.php', array(), array('act' => 'provider', 'id' => 'p1'), $cfg);
check(strpos($o, 'value="Privado"') !== false, 'provider edit form filled');

// delete_entry_blocked
$cfg2 = $cfg;
$cfg2['installedpackages']['vpnclientmanager']['tunnels'] = array('item' => array(array('id' => 't1', 'entry' => 'e1')));
$o = render_page('vpn_vcm_providers.php', array('delete_entry' => '1', 'id' => 'e1'), array(), $cfg2);
check(strpos($o, 'ERRORS:') !== false && strpos($o, 'WRITE_CONFIG:') === false, 'delete entry blocked while used');
$o = render_page('vpn_vcm_providers.php', array('delete_provider' => '1', 'id' => 'p1'), array(), $cfg);
check(strpos($o, 'ERRORS:') !== false && strpos($o, 'WRITE_CONFIG:') === false, 'delete provider blocked while entries');
$o = render_page('vpn_vcm_providers.php', array('delete_entry' => '1', 'id' => 'e1'), array(), $cfg);
check(strpos($o, 'WRITE_CONFIG:') !== false, 'delete unused entry');

// german
$o = render_page('vpn_vcm_settings.php', array(), array(), null, array('VCM_LANG' => 'de_DE'));
check(strpos($o, '[Einstellungen]') !== false && !preg_match($bad, $o), 'german settings page');

// after_save_shows_list (the real Form posts to the current URL, incl. ?act=...)
$o = render_page('vpn_vcm_providers.php', array('save_provider' => 'Save', 'name' => 'Mullvad', 'short' => ''), array('act' => 'provider'), $cfg);
check(strpos($o, 'WRITE_CONFIG:') !== false && strpos($o, 'Providers and entries') !== false && strpos($o, 'New provider') === false, 'list shown after saving a provider');
$o = render_page('vpn_vcm_providers.php', array('save_entry' => 'Save', 'provider' => 'p1', 'suffix' => 'Two', 'warn_mode' => 'off'), array('act' => 'entry', 'provider' => 'p1'), $cfg);
check(strpos($o, 'WRITE_CONFIG:') !== false && strpos($o, 'Providers and entries') !== false && strpos($o, 'New entry') === false, 'list shown after saving an entry');
// 0.3.3: save buttons coloured like pfSense's own buttons
$o = render_page('vpn_vcm_providers.php', array(), array('act' => 'entry', 'id' => 'e1'), $cfg);
check(preg_match('/<button class="btn [^"]*btn-primary[^"]*" name="save_entry"/', $o) === 1, 'save entry button is btn-primary');
$o = render_page('vpn_vcm_providers.php', array(), array('act' => 'provider', 'id' => 'p1'), $cfg);
check(preg_match('/<button class="btn [^"]*btn-primary[^"]*" name="save_provider"/', $o) === 1, 'save provider button is btn-primary');
