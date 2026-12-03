# Visitor Photo Slideshow (PHP + MySQL / phpMyAdmin)

An interactive PHP & MySQL web application where visitors check in with their name and photos, and uploaded photos play immediately on a Smart TV or computer display. Returning visitors are recognized across devices so both their new photos and previous visit memories play together, with full consent auditing, EXIF/GPS stripping, and concurrent upload safety.

---

## Live Demo / Deployment
- **Deployed Link:** *Local XAMPP / WAMP / Laragon / PHP server setup (add deployed URL here if hosted).*

---

## Tech Stack
- **Backend:** PHP 8.1+ (PDO MySQL, GD extension, zero Composer dependencies)
- **Database:** MySQL / MariaDB (InnoDB, `utf8mb4_unicode_ci`, direct phpMyAdmin import via `database/visitor_slideshow.sql`)
- **Real-Time Smart TV Sync:** Event table (`slideshow_events`) polled every `1.5s` (works reliably on both single-threaded `php -S` and Apache/XAMPP without worker blocking)
- **Frontend:** HTML5, CSS3, Modular Vanilla JavaScript (`fetch` + `XMLHttpRequest` progress)

---

## Setup & Run Instructions (XAMPP / WAMP / Laragon + phpMyAdmin)

### Step 1: Import the Database in phpMyAdmin
1. Start **Apache** and **MySQL** in XAMPP (or WAMP/Laragon).
2. Open **phpMyAdmin** at `http://localhost/phpmyadmin`.
3. Click the **Import** tab at the top.
4. Click **Choose File** and select:
   ```
   database/visitor_slideshow.sql
   ```
5. Click **Import** (or **Go**). This creates the `visitor_slideshow` database, all 6 tables, foreign keys, indexes, and default settings.

### Step 2: Configure `.env` (Database Connection)
1. Copy `.env.example` to `.env`:
   ```powershell
   copy .env.example .env
   ```
2. Check your MySQL credentials in `.env` (XAMPP defaults are already pre-filled):
   ```ini
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=visitor_slideshow
   DB_USER=root
   DB_PASS=
   APP_SECRET=replace-with-random-secret
   ADMIN_PIN=1234
   ```

### Step 3: Place Project in Web Root & Run
- **Option A (XAMPP / WAMP):**
  Copy this folder into `C:\xampp\htdocs\visitor-photo-slideshow-php\` and open:
  - **Visitor Upload:** `http://localhost/visitor-photo-slideshow-php/index.php`
  - **Smart TV Display:** `http://localhost/visitor-photo-slideshow-php/tv.php`
  - **My Photos & Privacy:** `http://localhost/visitor-photo-slideshow-php/my-photos.php`
  - **Host Admin Console:** `http://localhost/visitor-photo-slideshow-php/admin.php` (default PIN: `1234`)

- **Option B (PHP Built-in Server):**
  ```powershell
  php -S 0.0.0.0:8000
  ```
  Then open `http://localhost:8000/index.php` and `http://localhost:8000/tv.php`.

### Step 4: Run Tests
```powershell
php tests/run_tests.php
php tests/run_tests.php --with-db
```
