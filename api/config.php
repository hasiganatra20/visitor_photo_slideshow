<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$runtime = $repo->getRuntimeSettings();
json_response([
    'max_file_size_mb' => $config['max_file_size_mb'],
    'max_files_per_upload' => $config['max_files_per_upload'],
    'allowed_mime_types' => $config['allowed_mime_types'],
    'slide_duration_seconds' => $runtime['slide_duration_seconds'],
    'auto_approve' => $runtime['auto_approve'],
    'photo_retention_days' => $config['photo_retention_days'],
    'consent_version' => $config['consent_version'],
]);
