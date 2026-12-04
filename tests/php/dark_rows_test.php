<?php
require_once(__DIR__ . '/_boot.php');
/* Bootstrap row colours (warning, info, danger, success) give light rows with
   light text in the pfSense dark theme: use labels instead. */
$root = __DIR__ . '/../../files';
$hits = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
	if (preg_match('/\.(php|inc)$/', $f->getFilename())) {
		foreach (file($f->getPathname()) as $n => $line) {
			if (preg_match('/class=\\\\?"(warning|info|danger|success|active)"/', $line) || preg_match('/<tr[^>]*text-muted/', $line)) {
				$hits[] = basename($f->getPathname()) . ':' . ($n + 1);
			}
		}
	}
}
check($hits === array(), 'no coloured or muted table rows (grey text on the grey hover background): ' . implode(', ', $hits));
$o = vcm_changes_table(array(array('kind' => 'tunnel', 'action' => 'disable', 'label' => 'GW', 'detail' => 'why'),
	array('kind' => 'gateway', 'action' => 'new', 'label' => 'GW2', 'detail' => '')), true);
check(strpos($o, 'label label-warning') !== false && substr_count($o, 'label-warning') === 1, 'warning actions as a label');
