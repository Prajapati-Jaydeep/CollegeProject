<?php

declare(strict_types=1);

$debugHost = parse_url('http://' . (string) ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
$debugHost = is_string($debugHost) ? strtolower(trim($debugHost, '[]')) : '';
$isLocalDebug = in_array($debugHost, ['localhost', '127.0.0.1', '::1'], true)
    && in_array((string) ($_SERVER['REMOTE_ADDR'] ?? ''), ['127.0.0.1', '::1'], true);

if ($isLocalDebug) {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
}
