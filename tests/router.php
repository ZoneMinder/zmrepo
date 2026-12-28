<?php
// For a local preview: php -S 127.0.0.1:8099 tests/router.php
$file = dirname(__DIR__) . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (PHP_SAPI === 'cli-server' && $file !== dirname(__DIR__) . '/' && is_file($file)) return false;
if (PHP_SAPI === 'cli-server') require dirname(__DIR__) . '/index.php';
