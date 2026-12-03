<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(['detail' => 'Method not allowed.'], 405);
}

$token = get_header_value('X-Visitor-Token');
if ($token === null) {
    json_response(['detail' => 'Missing visitor token.'], 401);
}

try {
    $removedIds = $repo->revokeVisitorConsent(
        $token,
        get_client_ip(),
        (string)($_SERVER['HTTP_USER_AGENT'] ?? '')
    );
    json_response([
        'revoked' => true,
        'removed_photo_count' => count($removedIds),
        'removed_photo_ids' => $removedIds,
    ]);
} catch (ValidationException $ve) {
    json_response(['detail' => $ve->getMessage()], $ve->statusCode);
}
