<?php

// Router script for PHP's built-in web server (see docker-compose.yml).
// Existing files inside /public are served directly, everything else
// is handled by Symfony's front controller.

$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$file = realpath(__DIR__.$path);

if (false !== $file && str_starts_with($file, __DIR__) && is_file($file)) {
    return false;
}

require __DIR__.'/index.php';
