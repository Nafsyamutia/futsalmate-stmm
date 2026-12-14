<?php
declare(strict_types=1);

/**
 * Loader file .env sederhana (zero external dependency) & validator kredensial aman.
 */
function load_env_file(string $path): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $cache = [];
    if (!is_file($path) || !is_readable($path)) {
        return $cache;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $pos = strpos($trimmed, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $pos));
        $val = trim(substr($trimmed, $pos + 1));
        if ((str_starts_with($val, '"') && str_ends_with($val, '"')) ||
            (str_starts_with($val, "'") && str_ends_with($val, "'"))) {
            $val = substr($val, 1, -1);
        }
        if ($key !== '') {
            $cache[$key] = $val;
        }
    }

    return $cache;
}

function env_get(string $key, string $default = ''): string
{
    $serverVal = $_SERVER[$key] ?? $_ENV[$key] ?? getenv($key);
    if (is_string($serverVal) && $serverVal !== '') {
        return $serverVal;
    }
    $envMap = load_env_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');
    if (isset($envMap[$key]) && $envMap[$key] !== '') {
        return $envMap[$key];
    }
    return $default;
}

function is_valid_api_secret(string $val): bool
{
    $v = trim($val);
    if ($v === '' || str_starts_with($v, 'YOUR_') || str_contains($v, 'PLACEHOLDER')) {
        return false;
    }
    return strlen($v) >= 16;
}
