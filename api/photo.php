<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$file = (string)($_GET['file'] ?? '');
if ($file === '' || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $file)) {
    http_response_code(400);
    exit('Invalid photo reference.');
}

$target = $config['upload_dir'] . DIRECTORY_SEPARATOR . $file;
if (!is_file($target)) {
    http_response_code(404);
    exit('Photo not found.');
}

$mime = match (pathinfo($file, PATHINFO_EXTENSION)) {
    'png' => 'image/png',
    'webp' => 'image/webp',
    default => 'image/jpeg',
};

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($target));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=3600');
readfile($target);
exit;
