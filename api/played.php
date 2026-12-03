<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(['detail' => 'Method not allowed.'], 405);
}

$photoId = trim((string)($_GET['id'] ?? ''));
if ($photoId !== '') {
    $repo->incrementPlayCount($photoId);
}
json_response(['status' => 'ok']);
