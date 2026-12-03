# Test Plan & Verification Matrix (PHP + MySQL)

## 1. Automated CLI Test Suite (`tests/run_tests.php`)
Run unit tests with PHP CLI:
```bash
php tests/run_tests.php
```
Run full unit + live MySQL integration tests (after importing `database/visitor_slideshow.sql` in phpMyAdmin):
```bash
php tests/run_tests.php --with-db
```

---

## 2. Manual End-to-End Test Plan

| # | Scenario | Steps | Expected Result |
| :-: | :--- | :--- | :--- |
| 1 | **phpMyAdmin database import** | Open `http://localhost/phpmyadmin` -> Import `database/visitor_slideshow.sql`. | Database `visitor_slideshow` and 6 tables (`visitors`, `visits`, `photos`, `consent_logs`, `slideshow_events`, `app_settings`) created without errors. |
| 2 | **First-time visitor upload** | Open `index.php`, enter Name + Email, choose 2 photos, check Consent, submit. | Visitor Code (`VIS-XXXXXX`) shown; `tv.php` receives `enqueue` event and plays both photos for 8s each. |
| 3 | **Returning visitor (same or new device)** | Visit again with same Email or Visitor Code, upload 1 new photo. | Visit count increments (`Visit #2`), `tv.php` plays the new photo followed by previous photos tagged `Returning Memory`. |
| 4 | **Consent enforcement** | Submit `index.php` without checking the consent box. | Rejected cleanly with HTTP `400`. |
| 5 | **Invalid / oversized file** | Upload an `.svg`, renamed `.txt` file, or > 5 MB image. | Rejected with HTTP `415` or `413`. |
| 6 | **Concurrent multi-visitor uploads** | Upload from two browsers/phones at the same time. | InnoDB transactions + UUID filenames prevent collisions; `tv.php` interleaves slides fairly. |
| 7 | **Right to withdraw consent** | Open `my-photos.php` -> click *Withdraw Consent & Delete All*. | Files removed from `uploads/`, `consent_logs` records `revoked`, `tv.php` removes slides automatically. |
| 8 | **Host moderation** | Open `admin.php`, unlock with PIN (`1234`), adjust duration or hide a photo. | `tv.php` updates duration and playlist immediately. |
