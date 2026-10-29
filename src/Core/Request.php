<?php

namespace App\Core;

/**
 * The current HTTP request: method, path, query string, body (JSON or form),
 * uploaded files, and, once Middleware::authenticate has run, the user and
 * token behind it.
 *
 * Input is cleaned the way the frontend expects: strings are trimmed (except
 * passwords) and empty strings become null, so an empty form field means
 * "no value".
 */
final class Request
{
    private const UNTRIMMED = ['password', 'password_confirmation'];

    public ?array $user = null;

    public ?array $token = null;

    private function __construct(
        public readonly string $method,
        public readonly string $path,
        private readonly array $query,
        private readonly array $body,
        private readonly array $files,
        private readonly array $headers,
    ) {
    }

    public static function capture(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        $path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
        $path = '/' . trim($path, '/');

        $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
        if (str_contains($contentType, 'json')) {
            $body = json_decode(file_get_contents('php://input') ?: '', true);
            $body = is_array($body) ? $body : [];
        } elseif ($method === 'POST') {
            $body = $_POST;
        } else {
            parse_str(file_get_contents('php://input') ?: '', $body);
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = $value;
            }
        }
        // Apache hides Authorization unless public/.htaccess copies it into one of these.
        $headers['authorization'] ??= $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;

        return new self($method, $path, self::clean($_GET), self::clean($body), $_FILES, $headers);
    }

    /** Query string merged with the body, body winning on conflicts. */
    public function all(): array
    {
        return array_replace($this->query, $this->body);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->query) ? $this->query[$key] : $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->all());
    }

    public function filled(string $key): bool
    {
        $value = $this->input($key);

        return $value !== null && $value !== [] && $value !== '';
    }

    /** One entry from $_FILES, or null if nothing was sent under that name. */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;

        return is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? $file : null;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function bearerToken(): ?string
    {
        $header = (string) $this->header('authorization');

        return stripos($header, 'Bearer ') === 0 ? trim(substr($header, 7)) : null;
    }

    public function isUpdate(): bool
    {
        return $this->method === 'PUT' || $this->method === 'PATCH';
    }

    /**
     * For admin create/update forms that share rules: fields are 'required' on
     * create (POST) but only validated when sent on update (PUT/PATCH).
     */
    public function requiredOnCreate(): string
    {
        return $this->isUpdate() ? 'sometimes' : 'required';
    }

    public function isApi(): bool
    {
        return $this->path === '/api' || str_starts_with($this->path, '/api/');
    }

    private static function clean(array $input): array
    {
        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $input[$key] = self::clean($value);
            } elseif (is_string($value)) {
                if (! in_array($key, self::UNTRIMMED, true)) {
                    $value = trim($value);
                }
                $input[$key] = $value === '' ? null : $value;
            }
        }

        return $input;
    }
}
