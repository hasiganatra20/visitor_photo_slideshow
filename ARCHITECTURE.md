# System Architecture (PHP + MySQL / phpMyAdmin)

## 1. Tech Stack & Rationale
- **PHP 8.1+ (No Composer required):** Runs directly in XAMPP, WAMP, Laragon, or `php -S` with standard `pdo_mysql` and `gd` extensions.
- **MySQL / MariaDB (InnoDB):** Direct phpMyAdmin import (`database/visitor_slideshow.sql`) with ACID row-level locking (`SELECT ... FOR UPDATE`) for concurrent uploads.
- **GD Image Pipeline:** Validates genuine image headers, normalizes smartphone EXIF orientation, and strips GPS/device EXIF tags before saving.
- **Event-Log TV Sync:** `slideshow_events` table polled every `1.5s` by `tv.php` gives instant Smart TV updates without blocking PHP processes.

---

## 2. System Flow Diagram

```mermaid
flowchart LR
    Visitor["Visitor Browser (index.php)"] -->|"Multipart Upload + Consent"| UploadAPI["api/upload.php"]
    UploadAPI -->|"Magic Bytes + GD EXIF Strip"| Security["includes/security.php"]
    Security -->|"Atomic UUID Write"| Uploads[("uploads/ (.htaccess blocked)")]
    UploadAPI -->|"InnoDB Transaction"| MySQL[("MySQL: visitor_slideshow")]
    MySQL -->|"enqueue / remove / settings"| EventsAPI["api/events.php"]
    EventsAPI -->|"1.5s Incremental Sync"| TV["Smart TV Display (tv.php)"]
    TV -->|"GET api/photo.php?file=..."| Uploads
    Visitor -->|"Manage / Revoke (my-photos.php)"| MyPhotosAPI["api/my_photos.php"]
    Host["Host Console (admin.php)"] -->|"PIN Protected"| AdminAPI["api/admin.php"]
```

---

## 3. MySQL Relational Data Model (`database/visitor_slideshow.sql`)

```mermaid
erDiagram
    VISITORS ||--o{ VISITS : makes
    VISITORS ||--o{ PHOTOS : owns
    VISITORS ||--o{ CONSENT_LOGS : records
    VISITS ||--o{ PHOTOS : groups

    VISITORS {
        CHAR_36 id PK
        VARCHAR_60 display_name
        CHAR_64 email_hash UK
        VARCHAR_120 email_hint
        VARCHAR_16 visitor_code UK
        VARCHAR_86 visitor_token UK
        INT visit_count
        DATETIME created_at
        DATETIME last_visit_at
    }

    VISITS {
        CHAR_36 id PK
        CHAR_36 visitor_id FK
        INT visit_number
        DATETIME created_at
    }

    PHOTOS {
        CHAR_36 id PK
        CHAR_36 visitor_id FK
        CHAR_36 visit_id FK
        VARCHAR_80 stored_filename UK
        VARCHAR_120 original_filename
        VARCHAR_40 mime_type
        INT size_bytes
        INT width
        INT height
        ENUM status
        INT play_count
        DATETIME expires_at
        DATETIME created_at
    }

    CONSENT_LOGS {
        CHAR_36 id PK
        CHAR_36 visitor_id FK
        VARCHAR_20 consent_version
        ENUM action
        CHAR_64 ip_hash
        VARCHAR_200 user_agent
        DATETIME created_at
    }

    SLIDESHOW_EVENTS {
        BIGINT id PK
        ENUM event_type
        JSON payload_json
        DATETIME created_at
    }

    APP_SETTINGS {
        VARCHAR_64 setting_key PK
        VARCHAR_255 setting_value
        DATETIME updated_at
    }
```
