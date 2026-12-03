<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(['detail' => 'Method not allowed.'], 405);
}

$body = read_json_body();
$visitor = $repo->lookupVisitor(
    isset($body['email']) ? (string)$body['email'] : null,
    isset($body['visitor_code']) ? (string)$body['visitor_code'] : null,
    isset($body['visitor_token']) ? (string)$body['visitor_token'] : null
);

if ($visitor === null) {
    json_response(['found' => false, 'visitor' => null]);
}

json_response(['found' => true, 'visitor' => $visitor]);
