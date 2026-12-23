<?php

declare(strict_types=1);

// PHP's built-in server, used locally and in tests, sends every request here.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

ini_set('display_errors', '0');
ini_set('log_errors', '1');
header_remove('X-Powered-By');

require __DIR__ . '/../src/autoload.php';

(new MealPlanner\App())->handle(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
