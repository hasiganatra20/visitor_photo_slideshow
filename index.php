<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Visitor Check-In &amp; Photo Upload (PHP)</title>
  <link rel="stylesheet" href="assets/css/styles.css" />
</head>
<body>
  <header class="topbar">
    <div class="brand">📸 Visitor Photo Slideshow</div>
    <nav class="nav-links">
      <a class="nav-pill active" href="index.php">Upload Photos</a>
      <a class="nav-pill" href="tv.php" target="_blank" rel="noopener">Smart TV Display</a>
      <a class="nav-pill" href="my-photos.php">My Photos &amp; Privacy</a>
      <a class="nav-pill" href="admin.php">Host Console</a>
    </nav>
  </header>

  <main class="container">
    <section class="card">
      <h1>Share Your Visit</h1>
      <p class="subtitle">
        Enter your name and upload photos to see them play live on the Smart TV display.
        If you have visited before, your previous photos will also be featured!
      </p>

      <div id="returningBanner" class="banner hidden">
        <div>
          <strong id="returningTitle">Welcome back!</strong>
          <div id="returningSub" class="hint" style="margin-top: 2px;"></div>
        </div>
        <button type="button" id="switchVisitorBtn" class="btn secondary sm">Not you? Switch</button>
      </div>

      <div id="alertBox" class="banner error hidden">
        <span id="alertText"></span>
      </div>

      <form id="uploadForm" novalidate>
        <div class="grid-2">
          <div class="field">
            <label for="displayName">Your Name *</label>
            <input id="displayName" name="display_name" type="text" placeholder="e.g. Priya Sharma" maxlength="60" required />
            <span class="hint">Shown publicly beside your photo on the display.</span>
          </div>

          <div class="field">
            <label for="emailInput">Email Address *</label>
            <input id="emailInput" name="email" type="email" placeholder="e.g. priya@example.com" required />
            <span class="hint">Private — never shown on TV. Used to recognize returning visits &amp; manage your photos.</span>
          </div>
        </div>

        <div class="field">
          <label for="visitorCodeInput">Returning Visitor Code (optional)</label>
          <div class="row-actions">
            <input id="visitorCodeInput" name="visitor_code" type="text" placeholder="e.g. VIS-A1B2C3" style="flex: 1;" />
            <button type="button" id="lookupBtn" class="btn secondary">Check Previous Visits</button>
          </div>
          <span class="hint">Tip: Enter your email or Visitor Code and click "Check Previous Visits" if you're on a new device.</span>
        </div>

        <div class="field">
          <label>Select Photos *</label>
          <div id="dropzone" class="dropzone" tabindex="0">
            <p style="margin: 0 0 0.35rem; font-weight: 600;">Click to choose or drag &amp; drop photos here</p>
            <span id="limitsHint" class="hint">Allowed: JPEG, PNG, WebP • Max 5 MB each • Up to 5 photos</span>
            <input id="fileInput" type="file" accept="image/jpeg,image/png,image/webp" multiple class="hidden" />
          </div>
          <div id="previewGrid" class="preview-grid"></div>
        </div>

        <div class="consent-box">
          <input id="consentCheckbox" type="checkbox" required />
          <label for="consentCheckbox" style="font-weight: 400; margin: 0; cursor: pointer;">
            <strong>Public Display &amp; Privacy Consent (<span id="consentVersionLabel">v1.0</span>):</strong>
            I confirm these photos are appropriate for public display, I have permission from everyone pictured,
            and I consent to showing them with my display name on venue screens for up to
            <span id="retentionDaysLabel">7</span> days. EXIF/GPS location metadata is automatically stripped before saving,
            and I can delete my photos anytime at <a href="my-photos.php">My Photos &amp; Privacy</a>.
          </label>
        </div>

        <div class="row-actions">
          <button type="submit" id="submitBtn" class="btn">Upload &amp; Play on TV</button>
          <span id="uploadProgress" class="hint"></span>
        </div>
      </form>
    </section>

    <section id="resultCard" class="card hidden">
      <h2 id="resultHeading">Upload Complete!</h2>
      <p id="resultMessage" class="subtitle"></p>
      <div class="banner">
        <div>
          <strong>Your Returning Visitor Code: <span id="resultCode"></span></strong>
          <div class="hint">Save this code if you switch phones or want to manage/delete your photos later.</div>
        </div>
        <div class="row-actions">
          <a class="btn sm" href="tv.php" target="_blank" rel="noopener">Open TV Display</a>
          <a class="btn secondary sm" href="my-photos.php">Manage My Photos</a>
        </div>
      </div>
    </section>
  </main>

  <script src="assets/js/upload.js"></script>
</body>
</html>
