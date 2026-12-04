<?php
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';
/* Privado "Scramble" (and other XOR-patch obfuscation) needs a patched
   OpenVPN; pfSense's OpenVPN does not know the directive. */
$base = file_get_contents("$F/us_nyc.ovpn");
foreach (array('scramble obfuscate s3cr3t', 'scramble xormask x', 'scramble reverse') as $line) {
	$p = vcm_parse_ovpn($base . "\n" . $line . "\n");
	check(!$p['ok'] && strpos(implode(' ', $p['errors']), 'Scramble') !== false && strpos(implode(' ', $p['errors']), 's3cr3t') === false, "rejected: $line");
}
check(vcm_parse_ovpn($base)['ok'], 'normal file still fine');
ob_start();
vcm_provider_save(array('name' => 'Privado', 'short' => 'PRIV'));
vcm_entry_save(array('provider' => 'p1', 'suffix' => 'Home', 'ovpn_user' => 'u', 'ovpn_pass' => 'p'));
ob_end_clean();
$b = vcm_batch_create('e1', array(array('name' => 'zrh-scramble.ovpn', 'content' => $base . "\nscramble obfuscate s3cr3t\n")));
check($b['files'][0]['status'] === 'rejected' && $b['rows'] === array() && strpos($b['files'][0]['reason'], 'without Scramble') !== false, 'file rejected in the import with the hint');
