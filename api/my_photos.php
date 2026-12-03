<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {
    $body = read_json_body();
    $portal = $repo->getVisitorPortal(
        isset($body['visitor_token']) ? (string)$body['visitor_token'] : null,
        isset($body['email']) ? (string)$body['email'] : null,
        isset($body['visitor_code']) ? (string)$body['visitor_code'] : null
    );
    if ($portal === null) {
        json_response([
            'detail' => 'No matching visitor session found. Provide your active device session or email + Visitor Code.',
        ], 404);
    }
    json_response($portal);
}

if ($method === 'DELETE') {
    $token = get_header_value('X-Visitor-Token');
    if ($token === null) {
        json_response(['detail' => 'Missing visitor token.'], 401);
    }
    $photoId = trim((string)($_GET['id'] ?? ''));
    if ($photoId === '' || !$repo->deleteVisitorPhoto($photoId, $token)) {
        json_response(['detail' => 'Photo not found for this visitor.'], 404);
    }
    json_response(['deleted' => true, 'photo_id' => $photoId]);
}

json_response(['detail' => 'Method not allowed.'], 405);
