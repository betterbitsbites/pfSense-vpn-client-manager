<?php
/* Runs one page like a web request (used by render_page). */
$_POST = json_decode(getenv('POST'), true) ?: array();
$_GET = json_decode(getenv('GET'), true) ?: array();
$_FILES = json_decode(getenv('FILES') ?: '[]', true) ?: array();
$_REQUEST = array_merge($_GET, $_POST);
$_SERVER['REQUEST_METHOD'] = ($_POST || $_FILES) ? 'POST' : 'GET';
$_SERVER['SCRIPT_NAME'] = '/' . basename(getenv('PAGE'));
set_include_path(getenv('VCM_W') . PATH_SEPARATOR . get_include_path());
include(getenv('PAGE'));
