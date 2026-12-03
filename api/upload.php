<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(['detail' => 'Method not allowed.'], 405);
}

try {
    $consentRaw = strtolower(trim((string)($_POST['consent_accepted'] ?? '')));
    if (!in_array($consentRaw, ['true', '1', 'on', 'yes'], true)) {
        throw new ValidationException('You must agree to the public display & privacy consent before uploading.', 400);
    }

    $cleanName = sanitize_display_name((string)($_POST['display_name'] ?? ''));
    $cleanEmail = normalize_email((string)($_POST['email'] ?? ''));
    $visitorToken = isset($_POST['visitor_token']) ? trim((string)$_POST['visitor_token']) : null;
    $visitorCode = isset($_POST['visitor_code']) ? trim((string)$_POST['visitor_code']) : null;

    if (empty($_FILES['files'])) {
        throw new ValidationException('Please select at least 1 photo to upload.', 400);
    }

    // Normalize PHP $_FILES array whether 1 or multiple files were uploaded
    $rawFiles = $_FILES['files'];
    $normalizedFiles = [];
    if (is_array($rawFiles['name'])) {
        $count = count($rawFiles['name']);
        for ($i = 0; $i < $count; $i++) {
            $normalizedFiles[] = [
                'name' => $rawFiles['name'][$i] ?? 'photo',
                'type' => $rawFiles['type'][$i] ?? '',
                'tmp_name' => $rawFiles['tmp_name'][$i] ?? '',
                'error' => (int)($rawFiles['error'][$i] ?? UPLOAD_ERR_NO_FILE),
                'size' => (int)($rawFiles['size'][$i] ?? 0),
            ];
        }
    } else {
        $normalizedFiles[] = [
            'name' => $rawFiles['name'] ?? 'photo',
            'type' => $rawFiles['type'] ?? '',
            'tmp_name' => $rawFiles['tmp_name'] ?? '',
            'error' => (int)($rawFiles['error'] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int)($rawFiles['size'] ?? 0),
        ];
    }

    if (count($normalizedFiles) === 0) {
        throw new ValidationException('Please select at least 1 photo to upload.', 400);
    }
    if (count($normalizedFiles) > $config['max_files_per_upload']) {
        throw new ValidationException(
            'You can upload at most ' . $config['max_files_per_upload'] . ' photos at a time.',
            400
        );
    }

    $maxBytes = (int)$config['max_file_size_mb'] * 1024 * 1024;
    $sanitizedImages = [];

    foreach ($normalizedFiles as $file) {
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            throw new ValidationException(
                "File '" . sanitize_filename($file['name']) . "' exceeds the upload size limit.",
                413
            );
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new ValidationException("Failed to receive uploaded file '" . sanitize_filename($file['name']) . "'.", 400);
        }
        if ($file['size'] > $maxBytes) {
            throw new ValidationException(
                "File '" . sanitize_filename($file['name']) . "' exceeds the {$config['max_file_size_mb']} MB upload limit.",
                413
            );
        }

        $bytes = file_get_contents($file['tmp_name']);
        if ($bytes === false) {
            throw new ValidationException('Unable to read uploaded file.', 400);
        }

        $sanitizedImages[] = validate_and_sanitize_image(
            $bytes,
            $file['type'],
            $file['name'],
            $maxBytes,
            (int)$config['max_image_dimension'],
            (int)$config['tv_render_max_dimension'],
            $config['allowed_mime_types']
        );
    }

    $writtenPaths = [];
    $savedRecords = [];
    try {
        foreach ($sanitizedImages as $img) {
            $storedFilename = bin2hex(random_bytes(16)) . $img['extension'];
            $targetPath = $config['upload_dir'] . DIRECTORY_SEPARATOR . $storedFilename;
            $tmpPath = $targetPath . '.tmp';

            if (file_put_contents($tmpPath, $img['content']) === false || !rename($tmpPath, $targetPath)) {
                @unlink($tmpPath);
                throw new RuntimeException('Failed to write sanitized photo to disk.');
            }
            $writtenPaths[] = $targetPath;
            $savedRecords[] = [
                'stored_filename' => $storedFilename,
                'original_filename' => $img['safe_original_name'],
                'mime_type' => $img['mime_type'],
                'size_bytes' => strlen($img['content']),
                'width' => $img['width'],
                'height' => $img['height'],
            ];
        }

        $result = $repo->recordVisitAndPhotos(
            $cleanName,
            $cleanEmail,
            $visitorToken,
            $visitorCode,
            $savedRecords,
            get_client_ip(),
            (string)($_SERVER['HTTP_USER_AGENT'] ?? '')
        );
    } catch (Throwable $e) {
        foreach ($writtenPaths as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        throw $e;
    }

    if ($result['moderation_status'] === 'approved') {
        $prevCount = count($result['previous_photos_queued']);
        $newCount = count($result['uploaded_photos']);
        $msg = ($result['is_returning'] && $prevCount > 0)
            ? "Welcome back, {$cleanName} (Visit #{$result['visit_number']})! Your {$newCount} new photo(s) and {$prevCount} previous photo(s) are now playing on the display."
            : "Thank you, {$cleanName}! Your {$newCount} photo(s) are now playing on the display.";
    } else {
        $newCount = count($result['uploaded_photos']);
        $msg = "Thank you, {$cleanName}! Your {$newCount} photo(s) were received and are awaiting host approval before display.";
    }

    $result['message'] = $msg;
    json_response($result, 200);
} catch (ValidationException $ve) {
    json_response(['detail' => $ve->getMessage()], $ve->statusCode);
} catch (Throwable $e) {
    $logDir = $config['base_dir'] . DIRECTORY_SEPARATOR . 'logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    @file_put_contents(
        $logDir . DIRECTORY_SEPARATOR . 'app_error.log',
        '[' . gmdate('c') . '] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . PHP_EOL,
        FILE_APPEND
    );
    json_response([
        'detail' => 'Server error while processing upload: ' . $e->getMessage(),
    ], 500);
}
