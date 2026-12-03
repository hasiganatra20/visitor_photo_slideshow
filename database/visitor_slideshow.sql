-- ============================================================================
-- Visitor Photo Slideshow - MySQL / MariaDB Schema (phpMyAdmin Direct Import)
-- ============================================================================
-- How to import in phpMyAdmin:
--   1. Open http://localhost/phpmyadmin
--   2. Click the "Import" tab at the top
--   3. Choose this file: database/visitor_slideshow.sql
--   4. Click "Import" (Go)
-- ============================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

CREATE DATABASE IF NOT EXISTS `visitor_slideshow`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `visitor_slideshow`;

-- ----------------------------------------------------------------------------
-- 1. Visitors table: identifies returning visitors without exposing PII on TV
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `visitors` (
  `id` CHAR(36) NOT NULL,
  `display_name` VARCHAR(60) NOT NULL,
  `email_hash` CHAR(64) NOT NULL,
  `email_hint` VARCHAR(120) NOT NULL,
  `visitor_code` VARCHAR(16) NOT NULL,
  `visitor_token` VARCHAR(86) NOT NULL,
  `visit_count` INT UNSIGNED NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  `last_visit_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_visitors_email_hash` (`email_hash`),
  UNIQUE KEY `uq_visitors_code` (`visitor_code`),
  UNIQUE KEY `uq_visitors_token` (`visitor_token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Visits table: tracks each check-in / upload batch per visitor
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `visits` (
  `id` CHAR(36) NOT NULL,
  `visitor_id` CHAR(36) NOT NULL,
  `visit_number` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_visits_visitor` (`visitor_id`, `visit_number`),
  CONSTRAINT `fk_visits_visitor`
    FOREIGN KEY (`visitor_id`) REFERENCES `visitors` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Photos table: sanitized photo files & moderation lifecycle
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `photos` (
  `id` CHAR(36) NOT NULL,
  `visitor_id` CHAR(36) NOT NULL,
  `visit_id` CHAR(36) NOT NULL,
  `stored_filename` VARCHAR(80) NOT NULL,
  `original_filename` VARCHAR(120) NOT NULL,
  `mime_type` VARCHAR(40) NOT NULL,
  `size_bytes` INT UNSIGNED NOT NULL,
  `width` INT UNSIGNED NOT NULL,
  `height` INT UNSIGNED NOT NULL,
  `status` ENUM('approved', 'pending', 'hidden', 'deleted') NOT NULL DEFAULT 'approved',
  `play_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_played_at` DATETIME NULL DEFAULT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_photos_stored_filename` (`stored_filename`),
  KEY `idx_photos_visitor_status` (`visitor_id`, `status`, `created_at`),
  KEY `idx_photos_status_created` (`status`, `created_at`),
  KEY `idx_photos_expires_at` (`expires_at`),
  CONSTRAINT `fk_photos_visitor`
    FOREIGN KEY (`visitor_id`) REFERENCES `visitors` (`id`)
    ON DELETE CASCADE,
  CONSTRAINT `fk_photos_visit`
    FOREIGN KEY (`visit_id`) REFERENCES `visits` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Consent audit log: records explicit informed consent grant & withdrawal
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `consent_logs` (
  `id` CHAR(36) NOT NULL,
  `visitor_id` CHAR(36) NOT NULL,
  `consent_version` VARCHAR(20) NOT NULL,
  `action` ENUM('granted', 'revoked') NOT NULL,
  `ip_hash` CHAR(64) NOT NULL,
  `user_agent` VARCHAR(200) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_consent_visitor` (`visitor_id`, `created_at`),
  CONSTRAINT `fk_consent_visitor`
    FOREIGN KEY (`visitor_id`) REFERENCES `visitors` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Slideshow events table: real-time event queue for Smart TV displays
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `slideshow_events` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_type` ENUM('enqueue', 'remove', 'settings', 'control') NOT NULL,
  `payload_json` LONGTEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_events_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Runtime application settings
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `app_settings` (
  `setting_key` VARCHAR(64) NOT NULL,
  `setting_value` VARCHAR(255) NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `app_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES
  ('slide_duration_seconds', '8', UTC_TIMESTAMP()),
  ('auto_approve', 'true', UTC_TIMESTAMP()),
  ('slideshow_paused', 'false', UTC_TIMESTAMP())
ON DUPLICATE KEY UPDATE `setting_key` = VALUES(`setting_key`);
