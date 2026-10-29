<?php

use App\Core\Env;

return [
    // Show error details in API/page responses. Keep false on a public server.
    'debug' => (bool) Env::get('APP_DEBUG', false),

    // Only used to build absolute URLs from the command line; web requests use
    // the request's own host.
    'url' => Env::get('APP_URL', 'http://localhost:8000'),
];
