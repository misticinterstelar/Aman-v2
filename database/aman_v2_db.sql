-- ============================================================================
-- BASE DE DONNÉES : aman_v2_db — Plateforme Citoyenne AMAN Maroc V2 (MySQL)
-- Importable directement dans phpMyAdmin (XAMPP) ou créée automatiquement
-- par config.php au premier lancement.
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `aman_v2_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `aman_v2_db`;

CREATE TABLE IF NOT EXISTS `cities` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(100) NOT NULL UNIQUE,
    `region` VARCHAR(120) DEFAULT NULL,
    `latitude` DOUBLE NOT NULL,
    `longitude` DOUBLE NOT NULL,
    `default_zoom` INT DEFAULT 13,
    `is_active` INT DEFAULT 1
);

CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL,
    `slug` VARCHAR(120) NOT NULL UNIQUE,
    `group` VARCHAR(40) NOT NULL,
    `icon` VARCHAR(60) NOT NULL,
    `color` VARCHAR(20) NOT NULL,
    `description` VARCHAR(255) DEFAULT NULL,
    `is_sensitive` INT DEFAULT 0,
    `is_active` INT DEFAULT 1,
    `sort_order` INT DEFAULT 0
);

CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `phone` VARCHAR(40) DEFAULT NULL,
    `password` VARCHAR(255) NOT NULL,
    `role` VARCHAR(30) DEFAULT 'citizen',
    `status` VARCHAR(30) DEFAULT 'active',
    `is_premium` INT DEFAULT 0,
    `photo_quota_limit` INT DEFAULT NULL,
    `preferred_city_id` INT DEFAULT 1,
    `report_updates` INT DEFAULT 1,
    `local_alerts` INT DEFAULT 1,
    `weather_alerts` INT DEFAULT 1,
    `earthquake_alerts` INT DEFAULT 1,
    `share_location` INT DEFAULT 1,
    `anonymous_by_default` INT DEFAULT 0,
    `created_at` VARCHAR(30) NOT NULL
);

CREATE TABLE IF NOT EXISTS `incident_reports` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `reference` VARCHAR(40) NOT NULL,
    `user_id` INT DEFAULT NULL,
    `category_id` INT NOT NULL,
    `city_id` INT NOT NULL,
    `title` VARCHAR(180) NOT NULL,
    `description` TEXT NOT NULL,
    `occurred_at` VARCHAR(30) DEFAULT NULL,
    `latitude` DOUBLE NOT NULL,
    `longitude` DOUBLE NOT NULL,
    `public_latitude` DOUBLE NOT NULL,
    `public_longitude` DOUBLE NOT NULL,
    `address` VARCHAR(255) DEFAULT NULL,
    `status` VARCHAR(30) DEFAULT 'pending',
    `is_anonymous` INT DEFAULT 0,
    `is_demo` INT DEFAULT 0,
    `confirmations_count` INT DEFAULT 1,
    `flags_count` INT DEFAULT 0,
    `ai_score` INT DEFAULT NULL,
    `ai_decision` VARCHAR(30) DEFAULT NULL,
    `ai_summary` TEXT DEFAULT NULL,
    `ai_checked_at` VARCHAR(30) DEFAULT NULL,
    `verified_at` VARCHAR(30) DEFAULT NULL,
    `in_progress_at` VARCHAR(30) DEFAULT NULL,
    `resolved_at` VARCHAR(30) DEFAULT NULL,
    `rejected_at` VARCHAR(30) DEFAULT NULL,
    `reviewed_by` INT DEFAULT NULL,
    `created_at` VARCHAR(30) NOT NULL,
    `updated_at` VARCHAR(30) NOT NULL
);

CREATE TABLE IF NOT EXISTS `incident_media` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `incident_report_id` INT NOT NULL,
    `user_id` INT DEFAULT NULL,
    `path` VARCHAR(255) NOT NULL,
    `thumb_path` VARCHAR(255) NOT NULL,
    `width` INT DEFAULT 1200,
    `height` INT DEFAULT 800,
    `moderation_status` VARCHAR(30) DEFAULT 'approved',
    `created_at` VARCHAR(30) NOT NULL
);

CREATE TABLE IF NOT EXISTS `incident_status_histories` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `incident_report_id` INT NOT NULL,
    `from_status` VARCHAR(30) DEFAULT NULL,
    `to_status` VARCHAR(30) NOT NULL,
    `comment` TEXT DEFAULT NULL,
    `is_public_comment` INT DEFAULT 1,
    `changed_by` INT DEFAULT NULL,
    `created_at` VARCHAR(30) NOT NULL
);

CREATE TABLE IF NOT EXISTS `incident_confirmations` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `incident_report_id` INT NOT NULL,
    `user_id` INT DEFAULT NULL,
    `latitude` DOUBLE NOT NULL,
    `longitude` DOUBLE NOT NULL,
    `distance_meters` INT DEFAULT 25,
    `created_at` VARCHAR(30) NOT NULL
);

CREATE TABLE IF NOT EXISTS `report_flags` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `incident_report_id` INT NOT NULL,
    `user_id` INT DEFAULT NULL,
    `reason` VARCHAR(60) NOT NULL,
    `details` TEXT DEFAULT NULL,
    `status` VARCHAR(30) DEFAULT 'open',
    `reviewed_by` INT DEFAULT NULL,
    `reviewed_at` VARCHAR(30) DEFAULT NULL,
    `created_at` VARCHAR(30) NOT NULL
);

CREATE TABLE IF NOT EXISTS `emergency_contacts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(140) NOT NULL,
    `phone` VARCHAR(30) NOT NULL,
    `description` VARCHAR(255) DEFAULT NULL,
    `icon` VARCHAR(50) DEFAULT 'phone',
    `is_verified` INT DEFAULT 1,
    `is_active` INT DEFAULT 1,
    `sort_order` INT DEFAULT 0
);

CREATE TABLE IF NOT EXISTS `broadcast_alerts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(180) NOT NULL,
    `message` TEXT NOT NULL,
    `severity` VARCHAR(30) DEFAULT 'vigilance',
    `city_id` INT DEFAULT NULL,
    `category_id` INT DEFAULT NULL,
    `status` VARCHAR(30) DEFAULT 'published',
    `recipients_count` INT DEFAULT 32,
    `author_id` INT DEFAULT 1,
    `published_at` VARCHAR(30) NOT NULL,
    `expires_at` VARCHAR(30) DEFAULT NULL
);

CREATE TABLE IF NOT EXISTS `notifications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `title` VARCHAR(180) NOT NULL,
    `message` TEXT NOT NULL,
    `icon` VARCHAR(50) DEFAULT 'bell',
    `tone` VARCHAR(30) DEFAULT 'info',
    `url` VARCHAR(255) DEFAULT NULL,
    `source` VARCHAR(60) DEFAULT 'AMAN Maroc',
    `is_important` INT DEFAULT 0,
    `read_at` VARCHAR(30) DEFAULT NULL,
    `created_at` VARCHAR(30) NOT NULL
);

CREATE TABLE IF NOT EXISTS `settings` (
    `key` VARCHAR(100) PRIMARY KEY,
    `value` TEXT DEFAULT NULL
);

CREATE TABLE IF NOT EXISTS `activity_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT DEFAULT NULL,
    `action` VARCHAR(80) NOT NULL,
    `description` TEXT NOT NULL,
    `ip_address` VARCHAR(60) DEFAULT '127.0.0.1',
    `created_at` VARCHAR(30) NOT NULL
);
