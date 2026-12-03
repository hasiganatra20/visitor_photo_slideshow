<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$repo->cleanupExpiredPhotos();
$slides = $repo->getActiveSlides();
$runtime = $repo->getRuntimeSettings();
$latestEventId = $repo->getLatestEventId();

json_response([
    'slides' => $slides,
    'slide_duration_seconds' => $runtime['slide_duration_seconds'],
    'slideshow_paused' => $runtime['slideshow_paused'],
    'total_slides' => count($slides),
    'latest_event_id' => $latestEventId,
    'generated_at' => utc_now_mysql(),
]);
