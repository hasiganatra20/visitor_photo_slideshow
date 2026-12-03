<?php
/**
 * Shared API bootstrap: loads config, database PDO, security, and repository.
 */

declare(strict_types=1);

$config = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'helpers.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'security.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'repository.php';

if (!is_dir($config['upload_dir'])) {
    @mkdir($config['upload_dir'], 0755, true);
}

$pdo = get_pdo($config);
$repo = new SlideRepository($pdo, $config);

function require_admin_pin(array $config): void
{
    $pin = get_header_value('X-Admin-Pin') ?? '';
    if ($pin === '' || !hash_equals((string)$config['admin_pin'], $pin)) {
        json_response(['detail' => 'Invalid or missing admin PIN.'], 401);
    }
}
