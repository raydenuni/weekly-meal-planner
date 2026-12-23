<?php

declare(strict_types=1);

// The app has no runtime packages, so the server doesn't need Composer.
spl_autoload_register(static function (string $class): void {
    $prefix = 'MealPlanner\\';
    $path = __DIR__ . '/' . strtr(substr($class, strlen($prefix)), '\\', '/') . '.php';
    if (str_starts_with($class, $prefix) && is_file($path)) {
        require $path;
    }
});
