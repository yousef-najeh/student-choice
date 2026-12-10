<?php

/**
 * Small global helpers used across controllers, resources, and views.
 */

/**
 * Read a config value with dot notation, e.g. config('nextstep.skills') loads
 * config/nextstep.php and returns its 'skills' key.
 */
function config(string $key, mixed $default = null): mixed
{
    static $loaded = [];

    $parts = explode('.', $key);
    $file = array_shift($parts);

    if (! array_key_exists($file, $loaded)) {
        $path = BASE_PATH . '/config/' . $file . '.php';
        $loaded[$file] = is_file($path) ? require $path : [];
    }

    $value = $loaded[$file];
    foreach ($parts as $part) {
        if (! is_array($value) || ! array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }

    return $value;
}

/**
 * Absolute URL for a path on this site, built from the current request's host
 * (falls back to APP_URL when running from the command line).
 */
function url(string $path = ''): string
{
    if (isset($_SERVER['HTTP_HOST'])) {
        $https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        $root = ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'];
    } else {
        $root = rtrim((string) config('app.url'), '/');
    }

    return $root . '/' . ltrim($path, '/');
}

/** "ليان أحمد" -> "ليان": what the public home page shows of a student's name. */
function first_name(string $name): string
{
    return preg_split('/\s+/u', trim($name))[0] ?? '';
}

/**
 * Database timestamp ("2026-10-29 12:00:00", stored in UTC) to the ISO-8601
 * form the API returns ("2026-10-29T12:00:00.000000Z").
 */
function iso_date(?string $value): ?string
{
    if ($value === null) {
        return null;
    }

    return gmdate('Y-m-d\TH:i:s.000000\Z', strtotime($value . ' UTC'));
}

/**
 * Prepare a raw database row for JSON output: timestamps become ISO-8601
 * (including in nested related rows, e.g. a campus's 'city') and any $hidden
 * columns are dropped from the top-level row.
 */
function serialize_row(?array $row, array $hidden = []): ?array
{
    if ($row === null) {
        return null;
    }

    foreach ($row as $key => $value) {
        if (is_array($value)) {
            $row[$key] = serialize_row($value);
        } elseif (in_array($key, ['created_at', 'updated_at', 'banned_at', 'email_verified_at'], true)) {
            $row[$key] = iso_date($value);
        }
    }

    return array_diff_key($row, array_flip($hidden));
}

/**
 * $map[$key], or null if $key is null or missing. For lookups by an optional
 * foreign key (e.g. a major's faculty_id); PHP 8.5 deprecates null as an array key.
 */
function pick(array $map, mixed $key): mixed
{
    return $key === null ? null : ($map[$key] ?? null);
}

function to_float(mixed $value): ?float
{
    return $value === null ? null : (float) $value;
}

/** A JSON-array column (careers, strengths, ...) as a PHP list; [] for null or bad data. */
function json_list(?string $value): array
{
    $list = $value === null ? null : json_decode($value, true);

    return is_array($list) ? array_values($list) : [];
}

/**
 * A desires-test result as sent by the browser, reduced to {desire code:
 * percent 0-100} for the codes in config/nextstep.php. Null if it isn't a
 * result at all (the test was skipped), so "skipped" and "0% everywhere" stay
 * different.
 */
function desire_percents(mixed $value): ?array
{
    return code_percents($value, array_column(config('nextstep.desires'), 'id'));
}

/** {code: percent 0-100} for the given known codes; null if $value has none of them. */
function code_percents(mixed $value, array $codes): ?array
{
    if (! is_array($value)) {
        return null;
    }

    $clean = [];
    foreach ($codes as $code) {
        if (is_numeric($value[$code] ?? null)) {
            $clean[$code] = max(0, min(100, (int) round((float) $value[$code])));
        }
    }

    return $clean ?: null;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
