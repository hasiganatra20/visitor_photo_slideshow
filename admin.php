<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Host Moderation &amp; Slideshow Console</title>
  <link rel="stylesheet" href="assets/css/styles.css" />
</head>
<body>
  <header class="topbar">
    <div class="brand">📸 Visitor Photo Slideshow</div>
    <nav class="nav-links">
      <a class="nav-pill" href="index.php">Upload Photos</a>
      <a class="nav-pill" href="tv.php" target="_blank" rel="noopener">Smart TV Display</a>
      <a class="nav-pill" href="my-photos.php">My Photos &amp; Privacy</a>
      <a class="nav-pill active" href="admin.php">Host Console</a>
    </nav>
  </header>

  <main class="container wide">
    <section class="card" id="adminAuthCard">
      <h1>Host Moderation &amp; TV Controls</h1>
      <p class="subtitle">Enter the Host Admin PIN (default in <code>.env.example</code>: <code>1234</code>) to manage slideshow timing and moderate visitor photos.</p>
      <div id="adminAlert" class="banner error hidden"><span id="adminAlertText"></span></div>
      <form id="adminLoginForm" class="row-actions">
        <input id="adminPinInput" type="password" placeholder="Enter Admin PIN" style="max-width: 260px;" required />
        <button type="submit" class="btn">Unlock Console</button>
      </form>
    </section>

    <section id="adminDashboard" class="hidden">
      <div class="card">
        <h2>Smart TV Playback Settings</h2>
        <div class="grid-2" style="align-items: end;">
          <div class="field" style="margin-bottom: 0;">
            <label for="durationInput">Slide Duration (seconds, 3–60)</label>
            <input id="durationInput" type="number" min="3" max="60" value="8" />
          </div>
          <div class="row-actions">
            <label style="display: flex; align-items: center; gap: 0.45rem; margin: 0;">
              <input id="autoApproveCheck" type="checkbox" checked />
              Auto-approve new uploads
            </label>
            <button type="button" id="saveSettingsBtn" class="btn sm">Save Settings</button>
          </div>
        </div>
        <div class="row-actions" style="margin-top: 1rem;">
          <button type="button" id="togglePauseBtn" class="btn secondary sm">⏸ Pause Slideshow</button>
          <button type="button" id="prevSlideBtn" class="btn secondary sm">⏮ Prev Slide</button>
          <button type="button" id="nextSlideBtn" class="btn secondary sm">Next Slide ⏭</button>
          <button type="button" id="refreshTvBtn" class="btn secondary sm">🔄 Reload TV Playlist</button>
          <button type="button" id="refreshAdminBtn" class="btn secondary sm">Refresh List</button>
        </div>
      </div>

      <div class="card">
        <h2>Uploaded Photos (<span id="adminPhotoCount">0</span>)</h2>
        <div id="adminPhotoGrid" class="photo-cards"></div>
      </div>
    </section>
  </main>

  <script src="assets/js/admin.js"></script>
</body>
</html>
