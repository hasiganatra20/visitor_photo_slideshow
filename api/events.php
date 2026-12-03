<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$since = isset($_GET['since']) ? max(0, (int)$_GET['since']) : 0;
$events = $repo->getEventsSince($since);
$latestId = empty($events) ? $since : (int)end($events)['id'];

json_response([
    'events' => $events,
    'latest_event_id' => $latestId,
]);
