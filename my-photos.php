<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>My Photos &amp; Privacy Controls</title>
  <link rel="stylesheet" href="assets/css/styles.css" />
</head>
<body>
  <header class="topbar">
    <div class="brand">📸 Visitor Photo Slideshow</div>
    <nav class="nav-links">
      <a class="nav-pill" href="index.php">Upload Photos</a>
      <a class="nav-pill" href="tv.php" target="_blank" rel="noopener">Smart TV Display</a>
      <a class="nav-pill active" href="my-photos.php">My Photos &amp; Privacy</a>
      <a class="nav-pill" href="admin.php">Host Console</a>
    </nav>
  </header>

  <main class="container wide">
    <section class="card">
      <h1>My Photos &amp; Consent Management</h1>
      <p class="subtitle">
        View your uploaded photos, remove individual pictures, or withdraw your consent to immediately erase all your photos from the display and server.
      </p>

      <div id="portalAlert" class="banner error hidden">
        <span id="portalAlertText"></span>
      </div>

      <form id="portalLookupForm" class="grid-2" style="align-items: end;">
        <div class="field" style="margin-bottom: 0;">
          <label for="portalEmail">Email Address</label>
          <input id="portalEmail" type="email" placeholder="you@example.com" required />
        </div>
        <div class="field" style="margin-bottom: 0;">
          <label for="portalCode">Visitor Code</label>
          <div class="row-actions">
            <input id="portalCode" type="text" placeholder="VIS-XXXXXX" required style="flex: 1;" />
            <button type="submit" class="btn">Load My Photos</button>
          </div>
        </div>
      </form>
    </section>

    <section id="portalContent" class="card hidden">
      <div class="banner" style="margin-bottom: 1.2rem;">
        <div>
          <strong id="portalVisitorHeader">Visitor</strong>
          <div id="portalVisitorSub" class="hint"></div>
        </div>
        <button type="button" id="revokeAllBtn" class="btn danger sm">
          Withdraw Consent &amp; Delete All
        </button>
      </div>

      <div id="myPhotoGrid" class="photo-cards"></div>
      <p id="noPhotosMsg" class="subtitle hidden" style="margin-top: 1rem;">You have no active photos stored.</p>
    </section>
  </main>

  <script src="assets/js/my_photos.js"></script>
</body>
</html>
