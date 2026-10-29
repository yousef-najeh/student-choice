<?php

/**
 * Front controller: every request that isn't a real file under public/ ends
 * up here (via .htaccess on Apache, or as the router script for PHP's
 * built-in server: php -S localhost:8000 -t public public/index.php).
 */

// Built-in server: let it serve existing static files (css, js, photos) itself.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
    if (is_file($file) && realpath($file) !== __FILE__) {
        return false;
    }
}

require dirname(__DIR__) . '/src/bootstrap.php';

App\Core\App::handle();
