<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_admin_pin($config);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = trim((string)($_GET['action'] ?? ''));

try {
    if ($method === 'GET') {
        json_response([
            'photos' => $repo->adminListPhotos(),
            'settings' => $repo->getRuntimeSettings(),
        ]);
    }

    if ($method === 'PATCH' && $action === 'photo') {
        $photoId = trim((string)($_GET['id'] ?? ''));
        $body = read_json_body();
        $status = (string)($body['status'] ?? '');
        $repo->adminSetPhotoStatus($photoId, $status);
        json_response(['updated' => true, 'photo_id' => $photoId, 'status' => $status]);
    }

    if ($method === 'PATCH' && $action === 'settings') {
        $body = read_json_body();
        $duration = isset($body['slide_duration_seconds']) ? (int)$body['slide_duration_seconds'] : null;
        $autoApprove = array_key_exists('auto_approve', $body) ? (bool)$body['auto_approve'] : null;
        $paused = array_key_exists('slideshow_paused', $body) ? (bool)$body['slideshow_paused'] : null;
        $updated = $repo->updateRuntimeSettings($duration, $autoApprove, $paused);
        json_response(['settings' => $updated]);
    }

    if ($method === 'POST' && $action === 'control') {
        $control = trim((string)($_POST['action'] ?? ''));
        if (!in_array($control, ['next', 'prev', 'refresh'], true)) {
            throw new ValidationException('Unsupported slideshow action.', 400);
        }
        $repo->emitEvent('control', ['action' => $control]);
        json_response(['status' => 'sent', 'action' => $control]);
    }

    json_response(['detail' => 'Unsupported admin route.'], 400);
} catch (ValidationException $ve) {
    json_response(['detail' => $ve->getMessage()], $ve->statusCode);
}
