# AI Collaboration & Debugging Log (`AI_LOG.md`)

1. **Architecture & phpMyAdmin Schema Design:** Prompted for a PHP + MySQL schema directly importable via phpMyAdmin with InnoDB foreign keys and zero PII exposed to the TV display.
2. **AI Mistake #1 — Name-Only Returning Visitor Matching:** Initial draft matched returning visitors on `display_name` alone, which falsely merged two different guests with the same first name. Fixed by matching on `HMAC-SHA256(APP_SECRET, normalized_email)`, browser `visitor_token`, and `visitor_code` (`VIS-XXXXXX`).
3. **AI Mistake #2 — PHP Multi-File `$_FILES` & `php -S` SSE Blocking:**
   - Initial JS used `formData.append("files", file)` instead of `formData.append("files[]", file)`, causing PHP to only receive the last selected photo; fixed in `assets/js/upload.js` and normalized in `api/upload.php`.
   - Initial long-lived PHP SSE loop blocked single-threaded `php -S` and risked Apache worker exhaustion; replaced with a MySQL `slideshow_events` incremental log polled via `api/events.php?since=<id>`.
4. **AI Mistake #3 — Trusting `$_FILES['type']` & Retaining EXIF GPS:** Replaced client-declared MIME trust with magic-byte checks, `getimagesizefromstring()`, GD re-encoding (`imagejpeg`/`imagepng`/`imagewebp`) to strip GPS/EXIF metadata, and `uploads/.htaccess` script execution prevention.
5. **Concurrent Uploads & Fair Slideshow Queue:** Added InnoDB `SELECT ... FOR UPDATE` inside transactions and round-robin `interleave_slides_by_visitor()`.
6. **Consent Withdrawal & Host Moderation:** Built `my-photos.php` and `admin.php` with live `remove` / `settings` events synced to `tv.php`.
