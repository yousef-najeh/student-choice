<?php

/**
 * Shared startup for both the web front controller (public/index.php) and the
 * command-line scripts in bin/. Registers the class autoloader, loads .env and
 * the helper functions, and pins PHP to UTC so every timestamp written to the
 * database is UTC.
 */

define('BASE_PATH', dirname(__DIR__));

// App\Foo\Bar -> src/Foo/Bar.php
spl_autoload_register(function (string $class): void {
    if (strncmp($class, 'App\\', 4) !== 0) {
        return;
    }

    $file = BASE_PATH . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require BASE_PATH . '/src/helpers.php';

App\Core\Env::load(BASE_PATH . '/.env');

date_default_timezone_set('UTC');

// Never print PHP warnings into a response: they'd corrupt the JSON and the
// generated /js/data.js. They go to the error log instead, which for
// `php -S` is the terminal running the server.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (config('app.debug')) {
    error_reporting(E_ALL);
}
