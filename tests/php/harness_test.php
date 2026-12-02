<?php
require_once(__DIR__ . '/_boot.php');
check(config_get_path('system/language') === 'en_US', 'stub config loaded');
config_set_path('a/b', 'x');
check(config_get_path('a/b') === 'x', 'set/get roundtrip');
config_del_path('a/b');
check(config_get_path('a/b', 'd') === 'd', 'del');
