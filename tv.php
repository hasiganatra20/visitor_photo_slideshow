<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Visitor Slideshow — Smart TV Display</title>
  <link rel="stylesheet" href="assets/css/styles.css" />
</head>
<body class="tv-body">
  <main class="tv-stage" id="tvStage">
    <div id="tvAmbientBg" class="tv-ambient-bg"></div>

    <div class="tv-status-pill" id="tvStatusPill">
      <span class="dot" id="tvDot"></span>
      <span id="tvStatusText">Live • Press F for Fullscreen</span>
    </div>

    <div id="tvEmpty" class="tv-empty">
      <h1>Welcome! Share Your Moment</h1>
      <p class="subtitle" style="font-size: 1.15rem;">
        No photos in the slideshow yet. Open <strong id="tvJoinUrl">index.php</strong> on your phone
        or kiosk browser to upload a photo — it will appear here immediately!
      </p>
    </div>

    <img id="tvPhoto" class="tv-photo hidden" alt="Visitor slideshow photo" />

    <div id="tvOverlayBottom" class="tv-overlay-bottom hidden">
      <div class="tv-caption">
        <p id="tvVisitorName" class="tv-visitor-name">Visitor</p>
        <div class="tv-meta">
          <span id="tvBadge" class="tv-tag new">Just Uploaded</span>
          <span id="tvVisitText">Visit #1</span>
        </div>
      </div>

      <div class="tv-join-pill">
        <span>Join the slideshow</span>
        <strong id="tvCornerUrl">index.php</strong>
      </div>
    </div>

    <div class="tv-progress-track">
      <div id="tvProgressBar" class="tv-progress-bar"></div>
    </div>
  </main>

  <script src="assets/js/tv.js"></script>
</body>
</html>
