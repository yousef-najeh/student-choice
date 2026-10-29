<?php

namespace App\Core;

/**
 * Thrown anywhere to stop the request with an HTTP error. App turns it into
 * {"message": ..., ...$extra} for API routes, or an error page otherwise.
 */
class HttpException extends \RuntimeException
{
    public function __construct(
        public readonly int $status,
        string $message = '',
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }
}
