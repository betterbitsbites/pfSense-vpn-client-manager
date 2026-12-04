<?php
require_once(__DIR__ . '/_boot.php');
/* Bootstrap labels are 75 % and bold: nearly unreadable in the tables. Every
   page of the package (they all call vcm_tabs) makes them larger. */
foreach (array('vpn_vcm_overview.php', 'vpn_vcm_import.php', 'vpn_vcm_pool.php', 'vpn_vcm_providers.php', 'vpn_vcm_settings.php', 'vpn_vcm_natclean.php') as $p) {
	$o = render_page($p, array(), array(), $GLOBALS['config']);
	check(preg_match('/<style>[^<]*\.label\s*\{[^}]*font-size:\s*90%/', $o) === 1, "$p: larger labels");
}
