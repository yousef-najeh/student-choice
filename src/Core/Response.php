<?php

namespace App\Core;

/**
 * What a controller hands back. Controllers may also just return an array,
 * which the router sends as a 200 JSON response.
 */
final class Response
{
    public function __construct(
        private readonly string $body,
        private readonly int $status = 200,
        private readonly array $headers = [],
    ) {
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $body = $status === 204 ? '' : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return new self($body, $status, ['Content-Type' => 'application/json']);
    }

    public static function noContent(): self
    {
        return self::json(null, 204);
    }

    /** Render views/{$name}.php with $vars available as local variables. */
    public static function view(string $name, array $vars = [], int $status = 200): self
    {
        $render = function (string $__file, array $__vars): string {
            extract($__vars);
            ob_start();
            require $__file;

            return ob_get_clean();
        };

        return new self($render(BASE_PATH . "/views/{$name}.php", $vars), $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function redirect(string $to): self
    {
        return new self('', 302, ['Location' => $to]);
    }

    public function withHeaders(array $headers): self
    {
        return new self($this->body, $this->status, $headers + $this->headers);
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header("$name: $value");
        }
        echo $this->body;
    }
}
