<?php
// Backward compatibility wrapper for SelcomClient
require_once dirname(__DIR__) . '/config.php';
$selcomClientFile = dirname(__DIR__) . '/v1/src/Services/SelcomClient.php';
if (file_exists($selcomClientFile)) {
    require_once $selcomClientFile;
}
