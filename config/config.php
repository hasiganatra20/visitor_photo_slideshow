<?php
/**
 * Application configuration loader (.env + safe defaults).
 */

declare(strict_types=1);

function load_env_file(string $envPath): void
{
    if (!is_file($envPath) || !is_readable($envPath)) {
        return;
    }
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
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
        if ($key !== '' && getenv($key) === false) {
            putenv("$key=$val");
            $_ENV[$key] = $val;
        }
    }
}

function env_str(string $key, string $default): string
{
    $val = getenv($key);
    return ($val === false) ? $default : (string)$val;
}

function env_int(string $key, int $default): int
{
    $val = getenv($key);
    return ($val === false || !is_numeric($val)) ? $default : (int)$val;
}

function env_bool(string $key, bool $default): bool
{
    $val = getenv($key);
    if ($val === false) {
        return $default;
    }
    return in_array(strtolower(trim((string)$val)), ['1', 'true', 'yes', 'on'], true);
}

$baseDir = dirname(__DIR__);
load_env_file($baseDir . DIRECTORY_SEPARATOR . '.env');

return [
    'base_dir' => $baseDir,
    'upload_dir' => $baseDir . DIRECTORY_SEPARATOR . 'uploads',
    'db' => [
        'host' => env_str('DB_HOST', '127.0.0.1'),
        'port' => env_int('DB_PORT', 3306),
        'name' => env_str('DB_NAME', 'visitor_slideshow'),
        'user' => env_str('DB_USER', 'root'),
        'pass' => env_str('DB_PASS', ''),
        'charset' => 'utf8mb4',
    ],
    'app_secret' => env_str('APP_SECRET', 'dev-insecure-secret-change-in-env'),
    'admin_pin' => env_str('ADMIN_PIN', '1234'),
    'max_file_size_mb' => env_int('MAX_FILE_SIZE_MB', 5),
    'max_files_per_upload' => env_int('MAX_FILES_PER_UPLOAD', 5),
    'max_image_dimension' => env_int('MAX_IMAGE_DIMENSION', 6000),
    'tv_render_max_dimension' => env_int('TV_RENDER_MAX_DIMENSION', 2560),
    'allowed_mime_types' => ['image/jpeg', 'image/png', 'image/webp'],
    'slide_duration_seconds' => env_int('SLIDE_DURATION_SECONDS', 8),
    'returning_history_limit' => env_int('RETURNING_HISTORY_LIMIT', 5),
    'auto_approve' => env_bool('AUTO_APPROVE', true),
    'photo_retention_days' => env_int('PHOTO_RETENTION_DAYS', 7),
    'consent_version' => env_str('CONSENT_VERSION', 'v1.0'),
];
