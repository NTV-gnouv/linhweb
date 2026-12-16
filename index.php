<?php
declare(strict_types=1);
if (PHP_SAPI === 'cli-server') {
    $path = rawurldecode((string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'));
    $file = __DIR__ . $path;
    if ($path !== '/' && is_file($file) && !str_ends_with(strtolower($file), '.php') && !str_starts_with($path, '/app/') && !str_starts_with($path, '/database/')) {
        return false;
    }
}
require __DIR__ . '/app/run.php';
