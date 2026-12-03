<?php
/**
 * Shared HTTP, UUID, time, and slideshow interleaving helpers.
 */

declare(strict_types=1);

function json_response(array $data, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function generate_uuid_v4(): string
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function utc_now_mysql(?int $offsetSeconds = 0): string
{
    return gmdate('Y-m-d H:i:s', time() + ($offsetSeconds ?? 0));
}

function get_client_ip(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

function get_header_value(string $headerName): ?string
{
    $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $headerName));
    if (isset($_SERVER[$serverKey]) && trim((string)$_SERVER[$serverKey]) !== '') {
        return trim((string)$_SERVER[$serverKey]);
    }
    if (function_exists('getallheaders')) {
        $headers = getallheaders();
        foreach ($headers as $k => $v) {
            if (strcasecmp((string)$k, $headerName) === 0 && trim((string)$v) !== '') {
                return trim((string)$v);
            }
        }
    }
    return null;
}

/**
 * Fair-share round-robin interleaving across visitors.
 * Prevents one visitor uploading 5 photos from starving another concurrent uploader.
 */
function interleave_slides_by_visitor(array $slides): array
{
    if (count($slides) <= 1) {
        return array_values($slides);
    }

    $buckets = [];
    $order = [];
    foreach ($slides as $slide) {
        $vid = (string)$slide['visitor_id'];
        if (!isset($buckets[$vid])) {
            $buckets[$vid] = [];
            $order[] = $vid;
        }
        $buckets[$vid][] = $slide;
    }

    $result = [];
    while (!empty($order)) {
        $nextOrder = [];
        foreach ($order as $vid) {
            if (!empty($buckets[$vid])) {
                $result[] = array_shift($buckets[$vid]);
            }
            if (!empty($buckets[$vid])) {
                $nextOrder[] = $vid;
            }
        }
        $order = $nextOrder;
    }

    return $result;
}
