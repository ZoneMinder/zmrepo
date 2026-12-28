<?php
/** What this repository offers, as JSON, for other pages to use. */
require __DIR__ . '/lib/packages.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: max-age=300');
echo json_encode(scan_repository(getenv('ZMREPO_ROOT') ?: __DIR__),
  JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
