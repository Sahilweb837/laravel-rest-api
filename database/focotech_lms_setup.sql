-- ============================================================
-- Focotech LMS - Full Database Setup
-- Database: focotech_lms
-- Generated: 2026-11-25
-- ============================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET foreign_key_checks = 0;
SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';

-- ------------------------------------------------------------
-- 1. Create & select database
-- ------------------------------------------------------------
CREATE DATABASE IF NOT EXISTS `focotech_lms`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `focotech_lms`;

-- ============================================================
-- TABLES (drop in reverse FK order first)
-- ============================================================

DROP TABLE IF EXISTS `campaign_recipients`;
DROP TABLE IF EXISTS `campaigns`;
DROP TABLE IF EXISTS `campaign_channels`;
DROP TABLE IF EXISTS `office_clients`;
DROP TABLE IF EXISTS `office_expenses`;
DROP TABLE IF EXISTS `employee_salaries`;
DROP TABLE IF EXISTS `employee_leaves`;
DROP TABLE IF EXISTS `employee_attendances`;
DROP TABLE IF EXISTS `employee_tasks`;
DROP TABLE IF EXISTS `employee_profiles`;
DROP TABLE IF EXISTS `crm_backups`;
DROP TABLE IF EXISTS `crm_leads`;
DROP TABLE IF EXISTS `audit_logs`;
DROP TABLE IF EXISTS `support_ticket_replies`;
DROP TABLE IF EXISTS `support_tickets`;
DROP TABLE IF EXISTS `app_notifications`;
DROP TABLE IF EXISTS `messages`;
DROP TABLE IF EXISTS `announcements`;
DROP TABLE IF EXISTS `settings`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `coupons`;
DROP TABLE IF EXISTS `subscriptions`;
DROP TABLE IF EXISTS `subscription_plans`;
DROP TABLE IF EXISTS `certificates`;
DROP TABLE IF EXISTS `exam_attempts`;
DROP TABLE IF EXISTS `exam_questions`;
DROP TABLE IF EXISTS `exams`;
DROP TABLE IF EXISTS `question_bank`;
DROP TABLE IF EXISTS `assignment_submissions`;
DROP TABLE IF EXISTS `assignments`;
DROP TABLE IF EXISTS `attendances`;
DROP TABLE IF EXISTS `live_classes`;
DROP TABLE IF EXISTS `lesson_progress`;
DROP TABLE IF EXISTS `enrollments`;
DROP TABLE IF EXISTS `batches`;
DROP TABLE IF EXISTS `study_materials`;
DROP TABLE IF EXISTS `course_reviews`;
DROP TABLE IF EXISTS `lessons`;
DROP TABLE IF EXISTS `course_modules`;
DROP TABLE IF EXISTS `courses`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `role_permissions`;
DROP TABLE IF EXISTS `permissions`;
DROP TABLE IF EXISTS `roles`;
DROP TABLE IF EXISTS `personal_access_tokens`;
DROP TABLE IF EXISTS `sessions`;
DROP TABLE IF EXISTS `password_reset_tokens`;
DROP TABLE IF EXISTS `cache`;
DROP TABLE IF EXISTS `cache_locks`;
DROP TABLE IF EXISTS `jobs`;
DROP TABLE IF EXISTS `job_batches`;
DROP TABLE IF EXISTS `failed_jobs`;
DROP TABLE IF EXISTS `migrations`;
DROP TABLE IF EXISTS `users`;

-- ============================================================
-- users
-- ============================================================
CREATE TABLE `users` (
  `id`                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`               VARCHAR(255)    NOT NULL,
  `email`              VARCHAR(255)    NOT NULL,
  `email_verified_at`  TIMESTAMP       NULL DEFAULT NULL,
  `password`           VARCHAR(255)    NOT NULL,
  `remember_token`     VARCHAR(100)    NULL DEFAULT NULL,
  `role`               VARCHAR(32)     NOT NULL DEFAULT 'student',
  `phone`              VARCHAR(32)     NULL DEFAULT NULL,
  `avatar_url`         VARCHAR(255)    NULL DEFAULT NULL,
  `headline`           VARCHAR(255)    NULL DEFAULT NULL,
  `bio`                TEXT            NULL DEFAULT NULL,
  `status`             VARCHAR(32)     NOT NULL DEFAULT 'active',
  `streak_days`        INT UNSIGNED    NOT NULL DEFAULT 0,
  `points`             INT UNSIGNED    NOT NULL DEFAULT 0,
  `goals_in_month`     INT UNSIGNED    NOT NULL DEFAULT 0,
  `last_active_at`     TIMESTAMP       NULL DEFAULT NULL,
  `deleted_at`         TIMESTAMP       NULL DEFAULT NULL,
  `created_at`         TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`         TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  KEY `users_role_index` (`role`),
  KEY `users_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- password_reset_tokens
-- ============================================================
CREATE TABLE `password_reset_tokens` (
  `email`      VARCHAR(255) NOT NULL,
  `token`      VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP    NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- sessions
-- ============================================================
CREATE TABLE `sessions` (
  `id`            VARCHAR(255) NOT NULL,
  `user_id`       BIGINT UNSIGNED NULL DEFAULT NULL,
  `ip_address`    VARCHAR(45)  NULL DEFAULT NULL,
  `user_agent`    TEXT         NULL DEFAULT NULL,
  `payload`       LONGTEXT     NOT NULL,
  `last_activity` INT          NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- cache
-- ============================================================
CREATE TABLE `cache` (
  `key`        VARCHAR(255) NOT NULL,
  `value`      MEDIUMTEXT   NOT NULL,
  `expiration` INT          NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cache_locks` (
  `key`        VARCHAR(255) NOT NULL,
  `owner`      VARCHAR(255) NOT NULL,
  `expiration` INT          NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- jobs
-- ============================================================
CREATE TABLE `jobs` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `queue`        VARCHAR(255)    NOT NULL,
  `payload`      LONGTEXT        NOT NULL,
  `attempts`     TINYINT UNSIGNED NOT NULL,
  `reserved_at`  INT UNSIGNED    NULL DEFAULT NULL,
  `available_at` INT UNSIGNED    NOT NULL,
  `created_at`   INT UNSIGNED    NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `job_batches` (
  `id`             VARCHAR(255) NOT NULL,
  `name`           VARCHAR(255) NOT NULL,
  `total_jobs`     INT          NOT NULL,
  `pending_jobs`   INT          NOT NULL,
  `failed_jobs`    INT          NOT NULL,
  `failed_job_ids` LONGTEXT     NOT NULL,
  `options`        MEDIUMTEXT   NULL DEFAULT NULL,
  `cancelled_at`   INT          NULL DEFAULT NULL,
  `created_at`     INT          NOT NULL,
  `finished_at`    INT          NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `failed_jobs` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid`       VARCHAR(255)    NOT NULL,
  `connection` TEXT            NOT NULL,
  `queue`      TEXT            NOT NULL,
  `payload`    LONGTEXT        NOT NULL,
  `exception`  LONGTEXT        NOT NULL,
  `failed_at`  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- personal_access_tokens (Sanctum)
-- ============================================================
CREATE TABLE `personal_access_tokens` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tokenable_type` VARCHAR(255)    NOT NULL,
  `tokenable_id`   BIGINT UNSIGNED NOT NULL,
  `name`           TEXT            NOT NULL,
  `token`          VARCHAR(64)     NOT NULL,
  `abilities`      TEXT            NULL DEFAULT NULL,
  `last_used_at`   TIMESTAMP       NULL DEFAULT NULL,
  `expires_at`     TIMESTAMP       NULL DEFAULT NULL,
  `created_at`     TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`     TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`, `tokenable_id`),
  KEY `personal_access_tokens_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- roles / permissions / role_permissions
-- ============================================================
CREATE TABLE `roles` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(80)     NOT NULL,
  `slug`        VARCHAR(64)     NOT NULL,
  `description` VARCHAR(255)    NULL DEFAULT NULL,
  `is_system`   TINYINT(1)      NOT NULL DEFAULT 1,
  `created_at`  TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`  TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `permissions` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(120)    NOT NULL,
  `slug`        VARCHAR(100)    NOT NULL,
  `module`      VARCHAR(64)     NOT NULL,
  `description` VARCHAR(255)    NULL DEFAULT NULL,
  `created_at`  TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`  TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_slug_unique` (`slug`),
  KEY `permissions_module_index` (`module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `role_permissions` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id`       BIGINT UNSIGNED NOT NULL,
  `permission_id` BIGINT UNSIGNED NOT NULL,
  `created_at`    TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`    TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `role_permissions_role_id_permission_id_unique` (`role_id`, `permission_id`),
  CONSTRAINT `role_permissions_role_id_foreign`       FOREIGN KEY (`role_id`)       REFERENCES `roles`       (`id`) ON DELETE CASCADE,
  CONSTRAINT `role_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- categories
-- ============================================================
CREATE TABLE `categories` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `parent_id`   BIGINT UNSIGNED NULL DEFAULT NULL,
  `name`        VARCHAR(120)    NOT NULL,
  `slug`        VARCHAR(140)    NOT NULL,
  `description` TEXT            NULL DEFAULT NULL,
  `icon`        VARCHAR(64)     NULL DEFAULT NULL,
  `color`       VARCHAR(32)     NOT NULL DEFAULT '#FF6A2B',
  `is_active`   TINYINT(1)      NOT NULL DEFAULT 1,
  `sort_order`  INT UNSIGNED    NOT NULL DEFAULT 0,
  `created_at`  TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`  TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `categories_slug_unique` (`slug`),
  KEY `categories_is_active_index` (`is_active`),
  CONSTRAINT `categories_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- courses
-- ============================================================
CREATE TABLE `courses` (
  `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id`       BIGINT UNSIGNED NULL DEFAULT NULL,
  `instructor_id`     BIGINT UNSIGNED NOT NULL,
  `title`             VARCHAR(200)    NOT NULL,
  `slug`              VARCHAR(220)    NOT NULL,
  `subtitle`          VARCHAR(255)    NULL DEFAULT NULL,
  `description`       LONGTEXT        NULL DEFAULT NULL,
  `thumbnail_url`     VARCHAR(255)    NULL DEFAULT NULL,
  `preview_video_url` VARCHAR(255)    NULL DEFAULT NULL,
  `level`             VARCHAR(32)     NOT NULL DEFAULT 'beginner',
  `language`          VARCHAR(40)     NOT NULL DEFAULT 'English',
  `price`             DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
  `discount_price`    DECIMAL(10,2)   NULL DEFAULT NULL,
  `duration_minutes`  INT UNSIGNED    NOT NULL DEFAULT 0,
  `is_featured`       TINYINT(1)      NOT NULL DEFAULT 0,
  `status`            VARCHAR(32)     NOT NULL DEFAULT 'draft',
  `rating_avg`        DECIMAL(3,2)    NOT NULL DEFAULT 0.00,
  `rating_count`      INT UNSIGNED    NOT NULL DEFAULT 0,
  `published_at`      TIMESTAMP       NULL DEFAULT NULL,
  `created_at`        TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`        TIMESTAMP       NULL DEFAULT NULL,
  `deleted_at`        TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `courses_slug_unique` (`slug`),
  KEY `courses_level_index` (`level`),
  KEY `courses_is_featured_index` (`is_featured`),
  KEY `courses_status_index` (`status`),
  CONSTRAINT `courses_category_id_foreign`   FOREIGN KEY (`category_id`)   REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `courses_instructor_id_foreign` FOREIGN KEY (`instructor_id`) REFERENCES `users`      (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- course_modules
-- ============================================================
CREATE TABLE `course_modules` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `course_id`    BIGINT UNSIGNED NOT NULL,
  `title`        VARCHAR(200)    NOT NULL,
  `description`  TEXT            NULL DEFAULT NULL,
  `sort_order`   INT UNSIGNED    NOT NULL DEFAULT 0,
  `is_published` TINYINT(1)      NOT NULL DEFAULT 1,
  `created_at`   TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`   TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `course_modules_course_id_foreign` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- lessons
-- ============================================================
CREATE TABLE `lessons` (
  `id`                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `course_id`              BIGINT UNSIGNED NOT NULL,
  `module_id`              BIGINT UNSIGNED NOT NULL,
  `title`                  VARCHAR(200)    NOT NULL,
  `slug`                   VARCHAR(220)    NOT NULL,
  `type`                   VARCHAR(32)     NOT NULL DEFAULT 'video',
  `video_url`              VARCHAR(255)    NULL DEFAULT NULL,
  `video_duration_seconds` INT UNSIGNED    NOT NULL DEFAULT 0,
  `content`                LONGTEXT        NULL DEFAULT NULL,
  `attachment_url`         VARCHAR(255)    NULL DEFAULT NULL,
  `is_free_preview`        TINYINT(1)      NOT NULL DEFAULT 0,
  `is_published`           TINYINT(1)      NOT NULL DEFAULT 1,
  `sort_order`             INT UNSIGNED    NOT NULL DEFAULT 0,
  `created_at`             TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`             TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `lessons_type_index` (`type`),
  KEY `lessons_course_id_module_id_sort_order_index` (`course_id`, `module_id`, `sort_order`),
  CONSTRAINT `lessons_course_id_foreign`  FOREIGN KEY (`course_id`) REFERENCES `courses`        (`id`) ON DELETE CASCADE,
  CONSTRAINT `lessons_module_id_foreign`  FOREIGN KEY (`module_id`) REFERENCES `course_modules` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- study_materials
-- ============================================================
CREATE TABLE `study_materials` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `course_id`      BIGINT UNSIGNED NOT NULL,
  `lesson_id`      BIGINT UNSIGNED NULL DEFAULT NULL,
  `uploaded_by`    BIGINT UNSIGNED NOT NULL,
  `title`          VARCHAR(200)    NOT NULL,
  `description`    TEXT            NULL DEFAULT NULL,
  `file_path`      VARCHAR(255)    NOT NULL,
  `file_name`      VARCHAR(255)    NOT NULL,
  `file_type`      VARCHAR(64)     NULL DEFAULT NULL,
  `file_size`      BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `download_count` INT UNSIGNED    NOT NULL DEFAULT 0,
  `is_public`      TINYINT(1)      NOT NULL DEFAULT 0,
  `created_at`     TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`     TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `study_materials_course_id_foreign`   FOREIGN KEY (`course_id`)   REFERENCES `courses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `study_materials_lesson_id_foreign`   FOREIGN KEY (`lesson_id`)   REFERENCES `lessons` (`id`) ON DELETE SET NULL,
  CONSTRAINT `study_materials_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users`   (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- course_reviews
-- ============================================================
CREATE TABLE `course_reviews` (
  `id`          BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `course_id`   BIGINT UNSIGNED  NOT NULL,
  `user_id`     BIGINT UNSIGNED  NOT NULL,
  `rating`      TINYINT UNSIGNED NOT NULL,
  `review_text` TEXT             NULL DEFAULT NULL,
  `is_approved` TINYINT(1)       NOT NULL DEFAULT 1,
  `created_at`  TIMESTAMP        NULL DEFAULT NULL,
  `updated_at`  TIMESTAMP        NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `course_reviews_course_id_user_id_unique` (`course_id`, `user_id`),
  CONSTRAINT `course_reviews_course_id_foreign` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `course_reviews_user_id_foreign`   FOREIGN KEY (`user_id`)   REFERENCES `users`   (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- batches
-- ============================================================
CREATE TABLE `batches` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `course_id`        BIGINT UNSIGNED NOT NULL,
  `instructor_id`    BIGINT UNSIGNED NOT NULL,
  `name`             VARCHAR(160)    NOT NULL,
  `code`             VARCHAR(40)     NOT NULL,
  `start_date`       DATE            NOT NULL,
  `end_date`         DATE            NULL DEFAULT NULL,
  `schedule_summary` VARCHAR(255)    NULL DEFAULT NULL,
  `max_students`     INT UNSIGNED    NOT NULL DEFAULT 50,
  `status`           VARCHAR(32)     NOT NULL DEFAULT 'upcoming',
  `created_at`       TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`       TIMESTAMP       NULL DEFAULT NULL,
  `deleted_at`       TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `batches_code_unique` (`code`),
  KEY `batches_status_index` (`status`),
  CONSTRAINT `batches_course_id_foreign`     FOREIGN KEY (`course_id`)     REFERENCES `courses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `batches_instructor_id_foreign` FOREIGN KEY (`instructor_id`) REFERENCES `users`   (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- enrollments
-- ============================================================
CREATE TABLE `enrollments` (
  `id`                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`                 BIGINT UNSIGNED NOT NULL,
  `course_id`               BIGINT UNSIGNED NOT NULL,
  `batch_id`                BIGINT UNSIGNED NULL DEFAULT NULL,
  `enrolled_by`             BIGINT UNSIGNED NULL DEFAULT NULL,
  `status`                  VARCHAR(32)     NOT NULL DEFAULT 'active',
  `progress_percent`        DECIMAL(5,2)    NOT NULL DEFAULT 0.00,
  `completed_lessons_count` INT UNSIGNED    NOT NULL DEFAULT 0,
  `total_watch_seconds`     BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `enrolled_at`             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at`            TIMESTAMP       NULL DEFAULT NULL,
  `expires_at`              TIMESTAMP       NULL DEFAULT NULL,
  `created_at`              TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`              TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `enrollments_user_id_course_id_unique` (`user_id`, `course_id`),
  KEY `enrollments_status_index` (`status`),
  CONSTRAINT `enrollments_user_id_foreign`     FOREIGN KEY (`user_id`)     REFERENCES `users`    (`id`) ON DELETE CASCADE,
  CONSTRAINT `enrollments_course_id_foreign`   FOREIGN KEY (`course_id`)   REFERENCES `courses`  (`id`) ON DELETE CASCADE,
  CONSTRAINT `enrollments_batch_id_foreign`    FOREIGN KEY (`batch_id`)    REFERENCES `batches`  (`id`) ON DELETE SET NULL,
  CONSTRAINT `enrollments_enrolled_by_foreign` FOREIGN KEY (`enrolled_by`) REFERENCES `users`    (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- lesson_progress
-- ============================================================
CREATE TABLE `lesson_progress` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `enrollment_id`   BIGINT UNSIGNED NOT NULL,
  `user_id`         BIGINT UNSIGNED NOT NULL,
  `lesson_id`       BIGINT UNSIGNED NOT NULL,
  `watched_seconds` INT UNSIGNED    NOT NULL DEFAULT 0,
  `is_completed`    TINYINT(1)      NOT NULL DEFAULT 0,
  `last_watched_at` TIMESTAMP       NULL DEFAULT NULL,
  `created_at`      TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`      TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `lesson_progress_user_id_lesson_id_unique` (`user_id`, `lesson_id`),
  CONSTRAINT `lesson_progress_enrollment_id_foreign` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `lesson_progress_user_id_foreign`       FOREIGN KEY (`user_id`)       REFERENCES `users`       (`id`) ON DELETE CASCADE,
  CONSTRAINT `lesson_progress_lesson_id_foreign`     FOREIGN KEY (`lesson_id`)     REFERENCES `lessons`     (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- live_classes
-- ============================================================
CREATE TABLE `live_classes` (
  `id`                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `course_id`                BIGINT UNSIGNED NOT NULL,
  `batch_id`                 BIGINT UNSIGNED NULL DEFAULT NULL,
  `instructor_id`            BIGINT UNSIGNED NOT NULL,
  `created_by`               BIGINT UNSIGNED NOT NULL,
  `title`                    VARCHAR(200)    NOT NULL,
  `description`              TEXT            NULL DEFAULT NULL,
  `provider`                 VARCHAR(32)     NOT NULL DEFAULT 'jitsi',
  `meeting_id`               VARCHAR(120)    NULL DEFAULT NULL,
  `meeting_url`              TEXT            NOT NULL,
  `host_url`                 TEXT            NULL DEFAULT NULL,
  `passcode`                 VARCHAR(40)     NULL DEFAULT NULL,
  `scheduled_at`             TIMESTAMP       NOT NULL,
  `duration_minutes`         INT UNSIGNED    NOT NULL DEFAULT 60,
  `ends_at`                  TIMESTAMP       NULL DEFAULT NULL,
  `status`                   VARCHAR(32)     NOT NULL DEFAULT 'scheduled',
  `cancel_reason`            VARCHAR(255)    NULL DEFAULT NULL,
  `reminder_sent_at`         TIMESTAMP       NULL DEFAULT NULL,
  `recording_url`            VARCHAR(255)    NULL DEFAULT NULL,
  `recording_duration_seconds` INT UNSIGNED  NULL DEFAULT NULL,
  `rescheduled_from_id`      BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at`               TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`               TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `live_classes_provider_index` (`provider`),
  KEY `live_classes_scheduled_at_index` (`scheduled_at`),
  KEY `live_classes_status_index` (`status`),
  CONSTRAINT `live_classes_course_id_foreign`           FOREIGN KEY (`course_id`)           REFERENCES `courses`      (`id`) ON DELETE CASCADE,
  CONSTRAINT `live_classes_batch_id_foreign`            FOREIGN KEY (`batch_id`)            REFERENCES `batches`      (`id`) ON DELETE SET NULL,
  CONSTRAINT `live_classes_instructor_id_foreign`       FOREIGN KEY (`instructor_id`)       REFERENCES `users`        (`id`) ON DELETE RESTRICT,
  CONSTRAINT `live_classes_created_by_foreign`          FOREIGN KEY (`created_by`)          REFERENCES `users`        (`id`) ON DELETE RESTRICT,
  CONSTRAINT `live_classes_rescheduled_from_id_foreign` FOREIGN KEY (`rescheduled_from_id`) REFERENCES `live_classes` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- attendances
-- ============================================================
CREATE TABLE `attendances` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `live_class_id`   BIGINT UNSIGNED NULL DEFAULT NULL,
  `course_id`       BIGINT UNSIGNED NOT NULL,
  `batch_id`        BIGINT UNSIGNED NULL DEFAULT NULL,
  `student_id`      BIGINT UNSIGNED NOT NULL,
  `marked_by`       BIGINT UNSIGNED NULL DEFAULT NULL,
  `attendance_date` DATE            NOT NULL,
  `status`          VARCHAR(32)     NOT NULL DEFAULT 'present',
  `joined_at`       TIMESTAMP       NULL DEFAULT NULL,
  `left_at`         TIMESTAMP       NULL DEFAULT NULL,
  `duration_minutes` INT UNSIGNED   NOT NULL DEFAULT 0,
  `notes`           TEXT            NULL DEFAULT NULL,
  `created_at`      TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`      TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `attendances_attendance_date_index` (`attendance_date`),
  KEY `attendances_status_index` (`status`),
  KEY `attendances_course_id_student_id_attendance_date_index` (`course_id`, `student_id`, `attendance_date`),
  CONSTRAINT `attendances_live_class_id_foreign` FOREIGN KEY (`live_class_id`) REFERENCES `live_classes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `attendances_course_id_foreign`     FOREIGN KEY (`course_id`)     REFERENCES `courses`      (`id`) ON DELETE CASCADE,
  CONSTRAINT `attendances_batch_id_foreign`      FOREIGN KEY (`batch_id`)      REFERENCES `batches`      (`id`) ON DELETE SET NULL,
  CONSTRAINT `attendances_student_id_foreign`    FOREIGN KEY (`student_id`)    REFERENCES `users`        (`id`) ON DELETE CASCADE,
  CONSTRAINT `attendances_marked_by_foreign`     FOREIGN KEY (`marked_by`)     REFERENCES `users`        (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- assignments
-- ============================================================
CREATE TABLE `assignments` (
  `id`                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `course_id`            BIGINT UNSIGNED NOT NULL,
  `batch_id`             BIGINT UNSIGNED NULL DEFAULT NULL,
  `lesson_id`            BIGINT UNSIGNED NULL DEFAULT NULL,
  `instructor_id`        BIGINT UNSIGNED NOT NULL,
  `title`                VARCHAR(200)    NOT NULL,
  `description`          TEXT            NULL DEFAULT NULL,
  `instructions`         LONGTEXT        NULL DEFAULT NULL,
  `attachment_url`       VARCHAR(255)    NULL DEFAULT NULL,
  `max_score`            DECIMAL(8,2)    NOT NULL DEFAULT 100.00,
  `passing_score`        DECIMAL(8,2)    NOT NULL DEFAULT 50.00,
  `due_at`               TIMESTAMP       NULL DEFAULT NULL,
  `allow_late_submission` TINYINT(1)     NOT NULL DEFAULT 1,
  `status`               VARCHAR(32)     NOT NULL DEFAULT 'published',
  `created_at`           TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`           TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `assignments_due_at_index` (`due_at`),
  KEY `assignments_status_index` (`status`),
  CONSTRAINT `assignments_course_id_foreign`     FOREIGN KEY (`course_id`)     REFERENCES `courses`  (`id`) ON DELETE CASCADE,
  CONSTRAINT `assignments_batch_id_foreign`      FOREIGN KEY (`batch_id`)      REFERENCES `batches`  (`id`) ON DELETE SET NULL,
  CONSTRAINT `assignments_lesson_id_foreign`     FOREIGN KEY (`lesson_id`)     REFERENCES `lessons`  (`id`) ON DELETE SET NULL,
  CONSTRAINT `assignments_instructor_id_foreign` FOREIGN KEY (`instructor_id`) REFERENCES `users`    (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- assignment_submissions
-- ============================================================
CREATE TABLE `assignment_submissions` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `assignment_id`   BIGINT UNSIGNED NOT NULL,
  `student_id`      BIGINT UNSIGNED NOT NULL,
  `submission_text` LONGTEXT        NULL DEFAULT NULL,
  `file_path`       VARCHAR(255)    NULL DEFAULT NULL,
  `file_name`       VARCHAR(255)    NULL DEFAULT NULL,
  `submitted_at`    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `is_late`         TINYINT(1)      NOT NULL DEFAULT 0,
  `score`           DECIMAL(8,2)    NULL DEFAULT NULL,
  `feedback`        TEXT            NULL DEFAULT NULL,
  `graded_by`       BIGINT UNSIGNED NULL DEFAULT NULL,
  `graded_at`       TIMESTAMP       NULL DEFAULT NULL,
  `status`          VARCHAR(32)     NOT NULL DEFAULT 'submitted',
  `created_at`      TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`      TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `assignment_submissions_assignment_id_student_id_unique` (`assignment_id`, `student_id`),
  KEY `assignment_submissions_status_index` (`status`),
  CONSTRAINT `assignment_submissions_assignment_id_foreign` FOREIGN KEY (`assignment_id`) REFERENCES `assignments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `assignment_submissions_student_id_foreign`   FOREIGN KEY (`student_id`)    REFERENCES `users`       (`id`) ON DELETE CASCADE,
  CONSTRAINT `assignment_submissions_graded_by_foreign`    FOREIGN KEY (`graded_by`)     REFERENCES `users`       (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- question_bank
-- ============================================================
CREATE TABLE `question_bank` (
  `id`                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `course_id`            BIGINT UNSIGNED NULL DEFAULT NULL,
  `category_id`          BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_by`           BIGINT UNSIGNED NOT NULL,
  `type`                 VARCHAR(32)     NOT NULL DEFAULT 'mcq',
  `difficulty`           VARCHAR(32)     NOT NULL DEFAULT 'medium',
  `question_text`        LONGTEXT        NOT NULL,
  `options_json`         JSON            NULL DEFAULT NULL,
  `correct_answer_json`  JSON            NULL DEFAULT NULL,
  `explanation`          TEXT            NULL DEFAULT NULL,
  `marks`                DECIMAL(6,2)    NOT NULL DEFAULT 1.00,
  `tags_json`            JSON            NULL DEFAULT NULL,
  `is_active`            TINYINT(1)      NOT NULL DEFAULT 1,
  `created_at`           TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`           TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `question_bank_type_index` (`type`),
  KEY `question_bank_difficulty_index` (`difficulty`),
  KEY `question_bank_is_active_index` (`is_active`),
  CONSTRAINT `question_bank_course_id_foreign`   FOREIGN KEY (`course_id`)   REFERENCES `courses`    (`id`) ON DELETE SET NULL,
  CONSTRAINT `question_bank_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `question_bank_created_by_foreign`  FOREIGN KEY (`created_by`)  REFERENCES `users`      (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- exams
-- ============================================================
CREATE TABLE `exams` (
  `id`                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `course_id`                BIGINT UNSIGNED NOT NULL,
  `batch_id`                 BIGINT UNSIGNED NULL DEFAULT NULL,
  `instructor_id`            BIGINT UNSIGNED NOT NULL,
  `title`                    VARCHAR(200)    NOT NULL,
  `description`              TEXT            NULL DEFAULT NULL,
  `instructions`             LONGTEXT        NULL DEFAULT NULL,
  `duration_minutes`         INT UNSIGNED    NOT NULL DEFAULT 60,
  `total_marks`              DECIMAL(8,2)    NOT NULL DEFAULT 100.00,
  `passing_marks`            DECIMAL(8,2)    NOT NULL DEFAULT 50.00,
  `max_attempts`             INT UNSIGNED    NOT NULL DEFAULT 1,
  `shuffle_questions`        TINYINT(1)      NOT NULL DEFAULT 0,
  `show_results_immediately` TINYINT(1)      NOT NULL DEFAULT 1,
  `starts_at`                TIMESTAMP       NULL DEFAULT NULL,
  `ends_at`                  TIMESTAMP       NULL DEFAULT NULL,
  `status`                   VARCHAR(32)     NOT NULL DEFAULT 'draft',
  `created_at`               TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`               TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `exams_status_index` (`status`),
  CONSTRAINT `exams_course_id_foreign`     FOREIGN KEY (`course_id`)     REFERENCES `courses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `exams_batch_id_foreign`      FOREIGN KEY (`batch_id`)      REFERENCES `batches` (`id`) ON DELETE SET NULL,
  CONSTRAINT `exams_instructor_id_foreign` FOREIGN KEY (`instructor_id`) REFERENCES `users`   (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- exam_questions (pivot)
-- ============================================================
CREATE TABLE `exam_questions` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `exam_id`     BIGINT UNSIGNED NOT NULL,
  `question_id` BIGINT UNSIGNED NOT NULL,
  `marks`       DECIMAL(6,2)    NOT NULL DEFAULT 1.00,
  `sort_order`  INT UNSIGNED    NOT NULL DEFAULT 0,
  `created_at`  TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`  TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `exam_questions_exam_id_question_id_unique` (`exam_id`, `question_id`),
  CONSTRAINT `exam_questions_exam_id_foreign`     FOREIGN KEY (`exam_id`)     REFERENCES `exams`        (`id`) ON DELETE CASCADE,
  CONSTRAINT `exam_questions_question_id_foreign` FOREIGN KEY (`question_id`) REFERENCES `question_bank` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- exam_attempts
-- ============================================================
CREATE TABLE `exam_attempts` (
  `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `exam_id`           BIGINT UNSIGNED NOT NULL,
  `student_id`        BIGINT UNSIGNED NOT NULL,
  `attempt_number`    INT UNSIGNED    NOT NULL DEFAULT 1,
  `started_at`        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `submitted_at`      TIMESTAMP       NULL DEFAULT NULL,
  `time_spent_seconds` INT UNSIGNED   NOT NULL DEFAULT 0,
  `answers_json`      JSON            NULL DEFAULT NULL,
  `obtained_marks`    DECIMAL(8,2)    NOT NULL DEFAULT 0.00,
  `total_marks`       DECIMAL(8,2)    NOT NULL DEFAULT 0.00,
  `percentage`        DECIMAL(5,2)    NOT NULL DEFAULT 0.00,
  `grade`             VARCHAR(16)     NULL DEFAULT NULL,
  `is_passed`         TINYINT(1)      NOT NULL DEFAULT 0,
  `status`            VARCHAR(32)     NOT NULL DEFAULT 'in_progress',
  `graded_by`         BIGINT UNSIGNED NULL DEFAULT NULL,
  `remarks`           TEXT            NULL DEFAULT NULL,
  `created_at`        TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`        TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `exam_attempts_status_index` (`status`),
  KEY `exam_attempts_exam_id_student_id_index` (`exam_id`, `student_id`),
  CONSTRAINT `exam_attempts_exam_id_foreign`    FOREIGN KEY (`exam_id`)    REFERENCES `exams` (`id`) ON DELETE CASCADE,
  CONSTRAINT `exam_attempts_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `exam_attempts_graded_by_foreign`  FOREIGN KEY (`graded_by`)  REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- certificates
-- ============================================================
CREATE TABLE `certificates` (
  `id`                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`            BIGINT UNSIGNED NOT NULL,
  `course_id`          BIGINT UNSIGNED NOT NULL,
  `enrollment_id`      BIGINT UNSIGNED NULL DEFAULT NULL,
  `issued_by`          BIGINT UNSIGNED NULL DEFAULT NULL,
  `certificate_number` VARCHAR(64)     NOT NULL,
  `verification_code`  VARCHAR(64)     NOT NULL,
  `title`              VARCHAR(200)    NOT NULL,
  `grade`              VARCHAR(24)     NULL DEFAULT NULL,
  `score_percent`      DECIMAL(5,2)    NULL DEFAULT NULL,
  `issued_at`          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at`         TIMESTAMP       NULL DEFAULT NULL,
  `status`             VARCHAR(32)     NOT NULL DEFAULT 'issued',
  `revoked_reason`     VARCHAR(255)    NULL DEFAULT NULL,
  `metadata_json`      JSON            NULL DEFAULT NULL,
  `created_at`         TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`         TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `certificates_certificate_number_unique` (`certificate_number`),
  UNIQUE KEY `certificates_verification_code_unique` (`verification_code`),
  KEY `certificates_status_index` (`status`),
  CONSTRAINT `certificates_user_id_foreign`       FOREIGN KEY (`user_id`)       REFERENCES `users`       (`id`) ON DELETE CASCADE,
  CONSTRAINT `certificates_course_id_foreign`     FOREIGN KEY (`course_id`)     REFERENCES `courses`     (`id`) ON DELETE CASCADE,
  CONSTRAINT `certificates_enrollment_id_foreign` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificates_issued_by_foreign`     FOREIGN KEY (`issued_by`)     REFERENCES `users`       (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- subscription_plans
-- ============================================================
CREATE TABLE `subscription_plans` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(120)    NOT NULL,
  `slug`          VARCHAR(140)    NOT NULL,
  `description`   TEXT            NULL DEFAULT NULL,
  `price`         DECIMAL(10,2)   NOT NULL,
  `billing_cycle` VARCHAR(32)     NOT NULL DEFAULT 'monthly',
  `features_json` JSON            NULL DEFAULT NULL,
  `trial_days`    INT UNSIGNED    NOT NULL DEFAULT 0,
  `is_active`     TINYINT(1)      NOT NULL DEFAULT 1,
  `is_popular`    TINYINT(1)      NOT NULL DEFAULT 0,
  `created_at`    TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`    TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `subscription_plans_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- subscriptions
-- ============================================================
CREATE TABLE `subscriptions` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`      BIGINT UNSIGNED NOT NULL,
  `plan_id`      BIGINT UNSIGNED NOT NULL,
  `status`       VARCHAR(32)     NOT NULL DEFAULT 'active',
  `starts_at`    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ends_at`      TIMESTAMP       NULL DEFAULT NULL,
  `cancelled_at` TIMESTAMP       NULL DEFAULT NULL,
  `auto_renew`   TINYINT(1)      NOT NULL DEFAULT 1,
  `created_at`   TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`   TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `subscriptions_status_index` (`status`),
  CONSTRAINT `subscriptions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users`              (`id`) ON DELETE CASCADE,
  CONSTRAINT `subscriptions_plan_id_foreign` FOREIGN KEY (`plan_id`) REFERENCES `subscription_plans` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- coupons
-- ============================================================
CREATE TABLE `coupons` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`                VARCHAR(48)     NOT NULL,
  `description`         VARCHAR(255)    NULL DEFAULT NULL,
  `discount_type`       VARCHAR(24)     NOT NULL DEFAULT 'percentage',
  `discount_value`      DECIMAL(10,2)   NOT NULL,
  `min_purchase_amount` DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
  `max_discount_amount` DECIMAL(10,2)   NULL DEFAULT NULL,
  `usage_limit`         INT UNSIGNED    NULL DEFAULT NULL,
  `used_count`          INT UNSIGNED    NOT NULL DEFAULT 0,
  `course_id`           BIGINT UNSIGNED NULL DEFAULT NULL,
  `starts_at`           TIMESTAMP       NULL DEFAULT NULL,
  `expires_at`          TIMESTAMP       NULL DEFAULT NULL,
  `is_active`           TINYINT(1)      NOT NULL DEFAULT 1,
  `created_at`          TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`          TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `coupons_code_unique` (`code`),
  KEY `coupons_is_active_index` (`is_active`),
  CONSTRAINT `coupons_course_id_foreign` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- payments
-- ============================================================
CREATE TABLE `payments` (
  `id`                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`                BIGINT UNSIGNED NOT NULL,
  `course_id`              BIGINT UNSIGNED NULL DEFAULT NULL,
  `subscription_id`        BIGINT UNSIGNED NULL DEFAULT NULL,
  `coupon_id`              BIGINT UNSIGNED NULL DEFAULT NULL,
  `invoice_number`         VARCHAR(64)     NOT NULL,
  `transaction_reference`  VARCHAR(120)    NULL DEFAULT NULL,
  `payment_method`         VARCHAR(32)     NOT NULL DEFAULT 'card',
  `subtotal_amount`        DECIMAL(10,2)   NOT NULL,
  `discount_amount`        DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
  `tax_amount`             DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
  `total_amount`           DECIMAL(10,2)   NOT NULL,
  `currency`               VARCHAR(8)      NOT NULL DEFAULT 'USD',
  `status`                 VARCHAR(32)     NOT NULL DEFAULT 'pending',
  `paid_at`                TIMESTAMP       NULL DEFAULT NULL,
  `refunded_at`            TIMESTAMP       NULL DEFAULT NULL,
  `metadata_json`          JSON            NULL DEFAULT NULL,
  `created_at`             TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`             TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payments_invoice_number_unique` (`invoice_number`),
  KEY `payments_transaction_reference_index` (`transaction_reference`),
  KEY `payments_status_index` (`status`),
  CONSTRAINT `payments_user_id_foreign`         FOREIGN KEY (`user_id`)         REFERENCES `users`              (`id`) ON DELETE CASCADE,
  CONSTRAINT `payments_course_id_foreign`       FOREIGN KEY (`course_id`)       REFERENCES `courses`            (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_subscription_id_foreign` FOREIGN KEY (`subscription_id`) REFERENCES `subscriptions`      (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_coupon_id_foreign`       FOREIGN KEY (`coupon_id`)       REFERENCES `coupons`            (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- announcements
-- ============================================================
CREATE TABLE `announcements` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `author_id`    BIGINT UNSIGNED NOT NULL,
  `course_id`    BIGINT UNSIGNED NULL DEFAULT NULL,
  `batch_id`     BIGINT UNSIGNED NULL DEFAULT NULL,
  `target_role`  VARCHAR(32)     NOT NULL DEFAULT 'all',
  `title`        VARCHAR(200)    NOT NULL,
  `content`      LONGTEXT        NOT NULL,
  `priority`     VARCHAR(24)     NOT NULL DEFAULT 'normal',
  `is_pinned`    TINYINT(1)      NOT NULL DEFAULT 0,
  `published_at` TIMESTAMP       NULL DEFAULT NULL,
  `expires_at`   TIMESTAMP       NULL DEFAULT NULL,
  `created_at`   TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`   TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `announcements_target_role_index` (`target_role`),
  CONSTRAINT `announcements_author_id_foreign` FOREIGN KEY (`author_id`) REFERENCES `users`   (`id`) ON DELETE CASCADE,
  CONSTRAINT `announcements_course_id_foreign` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `announcements_batch_id_foreign`  FOREIGN KEY (`batch_id`)  REFERENCES `batches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- messages
-- ============================================================
CREATE TABLE `messages` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sender_id`      BIGINT UNSIGNED NOT NULL,
  `recipient_id`   BIGINT UNSIGNED NOT NULL,
  `course_id`      BIGINT UNSIGNED NULL DEFAULT NULL,
  `parent_id`      BIGINT UNSIGNED NULL DEFAULT NULL,
  `subject`        VARCHAR(200)    NULL DEFAULT NULL,
  `body`           LONGTEXT        NOT NULL,
  `attachment_url` VARCHAR(255)    NULL DEFAULT NULL,
  `read_at`        TIMESTAMP       NULL DEFAULT NULL,
  `created_at`     TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`     TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `messages_read_at_index` (`read_at`),
  KEY `messages_recipient_id_read_at_index` (`recipient_id`, `read_at`),
  CONSTRAINT `messages_sender_id_foreign`    FOREIGN KEY (`sender_id`)    REFERENCES `users`    (`id`) ON DELETE CASCADE,
  CONSTRAINT `messages_recipient_id_foreign` FOREIGN KEY (`recipient_id`) REFERENCES `users`    (`id`) ON DELETE CASCADE,
  CONSTRAINT `messages_course_id_foreign`    FOREIGN KEY (`course_id`)    REFERENCES `courses`  (`id`) ON DELETE SET NULL,
  CONSTRAINT `messages_parent_id_foreign`    FOREIGN KEY (`parent_id`)    REFERENCES `messages` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- app_notifications
-- ============================================================
CREATE TABLE `app_notifications` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    BIGINT UNSIGNED NOT NULL,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `type`       VARCHAR(64)     NOT NULL DEFAULT 'system',
  `title`      VARCHAR(200)    NOT NULL,
  `message`    TEXT            NOT NULL,
  `action_url` VARCHAR(255)    NULL DEFAULT NULL,
  `data_json`  JSON            NULL DEFAULT NULL,
  `read_at`    TIMESTAMP       NULL DEFAULT NULL,
  `created_at` TIMESTAMP       NULL DEFAULT NULL,
  `updated_at` TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `app_notifications_type_index` (`type`),
  KEY `app_notifications_read_at_index` (`read_at`),
  KEY `app_notifications_user_id_read_at_index` (`user_id`, `read_at`),
  CONSTRAINT `app_notifications_user_id_foreign`    FOREIGN KEY (`user_id`)    REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `app_notifications_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- support_tickets
-- ============================================================
CREATE TABLE `support_tickets` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`        BIGINT UNSIGNED NOT NULL,
  `assigned_to`    BIGINT UNSIGNED NULL DEFAULT NULL,
  `ticket_number`  VARCHAR(40)     NOT NULL,
  `subject`        VARCHAR(200)    NOT NULL,
  `category`       VARCHAR(64)     NOT NULL DEFAULT 'general',
  `priority`       VARCHAR(24)     NOT NULL DEFAULT 'medium',
  `status`         VARCHAR(32)     NOT NULL DEFAULT 'open',
  `resolved_at`    TIMESTAMP       NULL DEFAULT NULL,
  `created_at`     TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`     TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `support_tickets_ticket_number_unique` (`ticket_number`),
  KEY `support_tickets_priority_index` (`priority`),
  KEY `support_tickets_status_index` (`status`),
  CONSTRAINT `support_tickets_user_id_foreign`     FOREIGN KEY (`user_id`)     REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `support_tickets_assigned_to_foreign` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- support_ticket_replies
-- ============================================================
CREATE TABLE `support_ticket_replies` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ticket_id`        BIGINT UNSIGNED NOT NULL,
  `user_id`          BIGINT UNSIGNED NOT NULL,
  `message`          LONGTEXT        NOT NULL,
  `attachment_url`   VARCHAR(255)    NULL DEFAULT NULL,
  `is_internal_note` TINYINT(1)      NOT NULL DEFAULT 0,
  `created_at`       TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`       TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `support_ticket_replies_ticket_id_foreign` FOREIGN KEY (`ticket_id`) REFERENCES `support_tickets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `support_ticket_replies_user_id_foreign`   FOREIGN KEY (`user_id`)   REFERENCES `users`           (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- settings
-- ============================================================
CREATE TABLE `settings` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `group`      VARCHAR(64)     NOT NULL DEFAULT 'general',
  `key`        VARCHAR(120)    NOT NULL,
  `value`      TEXT            NULL DEFAULT NULL,
  `type`       VARCHAR(24)     NOT NULL DEFAULT 'string',
  `is_public`  TINYINT(1)      NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP       NULL DEFAULT NULL,
  `updated_at` TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `settings_key_unique` (`key`),
  KEY `settings_group_index` (`group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- audit_logs
-- ============================================================
CREATE TABLE `audit_logs` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`         BIGINT UNSIGNED NULL DEFAULT NULL,
  `action`          VARCHAR(100)    NOT NULL,
  `auditable_type`  VARCHAR(120)    NULL DEFAULT NULL,
  `auditable_id`    BIGINT UNSIGNED NULL DEFAULT NULL,
  `description`     VARCHAR(255)    NOT NULL,
  `old_values_json` JSON            NULL DEFAULT NULL,
  `new_values_json` JSON            NULL DEFAULT NULL,
  `ip_address`      VARCHAR(45)     NULL DEFAULT NULL,
  `user_agent`      TEXT            NULL DEFAULT NULL,
  `created_at`      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `audit_logs_action_index` (`action`),
  KEY `audit_logs_auditable_type_index` (`auditable_type`),
  KEY `audit_logs_auditable_id_index` (`auditable_id`),
  KEY `audit_logs_created_at_index` (`created_at`),
  CONSTRAINT `audit_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- crm_leads
-- ============================================================
CREATE TABLE `crm_leads` (
  `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`              VARCHAR(160)    NOT NULL,
  `phone`             VARCHAR(40)     NULL DEFAULT NULL,
  `email`             VARCHAR(180)    NULL DEFAULT NULL,
  `city`              VARCHAR(100)    NULL DEFAULT NULL,
  `course_interest`   VARCHAR(200)    NULL DEFAULT NULL,
  `course_id`         BIGINT UNSIGNED NULL DEFAULT NULL,
  `source`            VARCHAR(64)     NOT NULL DEFAULT 'manual',
  `status`            VARCHAR(32)     NOT NULL DEFAULT 'new',
  `assigned_to`       BIGINT UNSIGNED NULL DEFAULT NULL,
  `assigned_name`     VARCHAR(120)    NULL DEFAULT NULL,
  `call_count`        INT UNSIGNED    NOT NULL DEFAULT 0,
  `last_called_at`    TIMESTAMP       NULL DEFAULT NULL,
  `next_follow_up_at` TIMESTAMP       NULL DEFAULT NULL,
  `notes`             TEXT            NULL DEFAULT NULL,
  `call_logs_json`    JSON            NULL DEFAULT NULL,
  `converted_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `converted_at`      TIMESTAMP       NULL DEFAULT NULL,
  `created_by`        BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at`        TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`        TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `crm_leads_phone_index` (`phone`),
  KEY `crm_leads_email_index` (`email`),
  KEY `crm_leads_source_index` (`source`),
  KEY `crm_leads_status_index` (`status`),
  KEY `crm_leads_assigned_name_index` (`assigned_name`),
  KEY `crm_leads_next_follow_up_at_index` (`next_follow_up_at`),
  CONSTRAINT `crm_leads_course_id_foreign`         FOREIGN KEY (`course_id`)         REFERENCES `courses` (`id`) ON DELETE SET NULL,
  CONSTRAINT `crm_leads_assigned_to_foreign`       FOREIGN KEY (`assigned_to`)       REFERENCES `users`   (`id`) ON DELETE SET NULL,
  CONSTRAINT `crm_leads_converted_user_id_foreign` FOREIGN KEY (`converted_user_id`) REFERENCES `users`   (`id`) ON DELETE SET NULL,
  CONSTRAINT `crm_leads_created_by_foreign`        FOREIGN KEY (`created_by`)        REFERENCES `users`   (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- crm_backups (30-day SQL & deleted lead backups)
-- ============================================================
CREATE TABLE `crm_backups` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `backup_type`     VARCHAR(32)     NOT NULL DEFAULT 'sql_snapshot',
  `label`           VARCHAR(200)    NOT NULL,
  `file_path`       VARCHAR(255)    NULL DEFAULT NULL,
  `record_count`    INT UNSIGNED    NOT NULL DEFAULT 0,
  `file_size_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `payload_json`    JSON            NULL DEFAULT NULL,
  `sql_content`     LONGTEXT        NULL DEFAULT NULL,
  `created_by`      BIGINT UNSIGNED NULL DEFAULT NULL,
  `expires_at`      TIMESTAMP       NOT NULL,
  `created_at`      TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`      TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `crm_backups_backup_type_index` (`backup_type`),
  KEY `crm_backups_expires_at_index` (`expires_at`),
  CONSTRAINT `crm_backups_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- employee_profiles, tasks, attendances, leaves, salaries, office_expenses, office_clients
-- ============================================================
CREATE TABLE `employee_profiles` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`             BIGINT UNSIGNED NOT NULL,
  `employee_code`       VARCHAR(32)     NOT NULL,
  `department`          VARCHAR(80)     NOT NULL DEFAULT 'Operations',
  `designation`         VARCHAR(100)    NOT NULL DEFAULT 'Executive',
  `monthly_salary`      DECIMAL(12,2)   NOT NULL DEFAULT 0.00,
  `monthly_leave_quota` TINYINT UNSIGNED NOT NULL DEFAULT 2,
  `joining_date`        DATE            NULL DEFAULT NULL,
  `bank_account`        VARCHAR(120)    NULL DEFAULT NULL,
  `notes`               TEXT            NULL DEFAULT NULL,
  `created_at`          TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`          TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `employee_profiles_user_id_unique` (`user_id`),
  UNIQUE KEY `employee_profiles_employee_code_unique` (`employee_code`),
  KEY `employee_profiles_department_index` (`department`),
  CONSTRAINT `employee_profiles_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `employee_tasks` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id`      BIGINT UNSIGNED NOT NULL,
  `assigned_by`      BIGINT UNSIGNED NULL DEFAULT NULL,
  `title`            VARCHAR(200)    NOT NULL,
  `description`      TEXT            NULL DEFAULT NULL,
  `client_name`      VARCHAR(160)    NULL DEFAULT NULL,
  `priority`         VARCHAR(24)     NOT NULL DEFAULT 'medium',
  `status`           VARCHAR(32)     NOT NULL DEFAULT 'pending',
  `progress_percent` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `due_date`         DATE            NULL DEFAULT NULL,
  `work_note`        TEXT            NULL DEFAULT NULL,
  `completed_at`     TIMESTAMP       NULL DEFAULT NULL,
  `created_at`       TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`       TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `employee_tasks_priority_index` (`priority`),
  KEY `employee_tasks_status_index` (`status`),
  KEY `employee_tasks_due_date_index` (`due_date`),
  CONSTRAINT `employee_tasks_employee_id_foreign` FOREIGN KEY (`employee_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `employee_tasks_assigned_by_foreign` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `employee_attendances` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id`     BIGINT UNSIGNED NOT NULL,
  `attendance_date` DATE            NOT NULL,
  `status`          VARCHAR(24)     NOT NULL DEFAULT 'present',
  `check_in_at`     VARCHAR(16)     NULL DEFAULT NULL,
  `check_out_at`    VARCHAR(16)     NULL DEFAULT NULL,
  `work_hours`      DECIMAL(5,2)    NOT NULL DEFAULT 0.00,
  `note`            VARCHAR(255)    NULL DEFAULT NULL,
  `marked_by`       BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at`      TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`      TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `employee_attendances_employee_id_attendance_date_unique` (`employee_id`, `attendance_date`),
  KEY `employee_attendances_attendance_date_index` (`attendance_date`),
  KEY `employee_attendances_status_index` (`status`),
  CONSTRAINT `employee_attendances_employee_id_foreign` FOREIGN KEY (`employee_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `employee_attendances_marked_by_foreign` FOREIGN KEY (`marked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `employee_leaves` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `leave_month` VARCHAR(7)      NOT NULL,
  `leave_type`  VARCHAR(32)     NOT NULL DEFAULT 'casual',
  `from_date`   DATE            NOT NULL,
  `to_date`     DATE            NOT NULL,
  `total_days`  DECIMAL(4,1)    NOT NULL DEFAULT 1.0,
  `reason`      TEXT            NOT NULL,
  `status`      VARCHAR(24)     NOT NULL DEFAULT 'pending',
  `reviewed_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `review_note` VARCHAR(255)    NULL DEFAULT NULL,
  `reviewed_at` TIMESTAMP       NULL DEFAULT NULL,
  `created_at`  TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`  TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `employee_leaves_leave_month_index` (`leave_month`),
  KEY `employee_leaves_status_index` (`status`),
  CONSTRAINT `employee_leaves_employee_id_foreign` FOREIGN KEY (`employee_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `employee_leaves_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `employee_salaries` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id`    BIGINT UNSIGNED NOT NULL,
  `salary_month`   VARCHAR(7)      NOT NULL,
  `base_salary`    DECIMAL(12,2)   NOT NULL DEFAULT 0.00,
  `bonus`          DECIMAL(12,2)   NOT NULL DEFAULT 0.00,
  `deductions`     DECIMAL(12,2)   NOT NULL DEFAULT 0.00,
  `net_salary`     DECIMAL(12,2)   NOT NULL DEFAULT 0.00,
  `status`         VARCHAR(24)     NOT NULL DEFAULT 'pending',
  `payment_method` VARCHAR(32)     NOT NULL DEFAULT 'bank_transfer',
  `paid_at`        TIMESTAMP       NULL DEFAULT NULL,
  `notes`          VARCHAR(255)    NULL DEFAULT NULL,
  `processed_by`   BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at`     TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`     TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `employee_salaries_employee_id_salary_month_unique` (`employee_id`, `salary_month`),
  KEY `employee_salaries_salary_month_index` (`salary_month`),
  KEY `employee_salaries_status_index` (`status`),
  CONSTRAINT `employee_salaries_employee_id_foreign` FOREIGN KEY (`employee_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `employee_salaries_processed_by_foreign` FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `office_expenses` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title`        VARCHAR(200)    NOT NULL,
  `category`     VARCHAR(64)     NOT NULL DEFAULT 'other',
  `vendor_name`  VARCHAR(160)    NULL DEFAULT NULL,
  `amount`       DECIMAL(12,2)   NOT NULL,
  `expense_date` DATE            NOT NULL,
  `payment_mode` VARCHAR(32)     NOT NULL DEFAULT 'upi',
  `status`       VARCHAR(24)     NOT NULL DEFAULT 'paid',
  `reference_no` VARCHAR(100)    NULL DEFAULT NULL,
  `notes`        TEXT            NULL DEFAULT NULL,
  `recorded_by`  BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at`   TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`   TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `office_expenses_category_index` (`category`),
  KEY `office_expenses_expense_date_index` (`expense_date`),
  KEY `office_expenses_status_index` (`status`),
  CONSTRAINT `office_expenses_recorded_by_foreign` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `office_clients` (
  `id`                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `company_name`         VARCHAR(180)    NOT NULL,
  `contact_name`         VARCHAR(140)    NOT NULL,
  `phone`                VARCHAR(40)     NULL DEFAULT NULL,
  `email`                VARCHAR(180)    NULL DEFAULT NULL,
  `service_type`         VARCHAR(120)    NOT NULL DEFAULT 'Web & Software',
  `assigned_employee_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `project_value`        DECIMAL(12,2)   NOT NULL DEFAULT 0.00,
  `paid_amount`          DECIMAL(12,2)   NOT NULL DEFAULT 0.00,
  `status`               VARCHAR(32)     NOT NULL DEFAULT 'active',
  `next_followup_date`   DATE            NULL DEFAULT NULL,
  `notes`                TEXT            NULL DEFAULT NULL,
  `created_at`           TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`           TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `office_clients_phone_index` (`phone`),
  KEY `office_clients_status_index` (`status`),
  KEY `office_clients_next_followup_date_index` (`next_followup_date`),
  CONSTRAINT `office_clients_assigned_employee_id_foreign` FOREIGN KEY (`assigned_employee_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- campaign_channels, campaigns, campaign_recipients
-- ============================================================
CREATE TABLE `campaign_channels` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `channel`     VARCHAR(24)     NOT NULL,
  `provider`    VARCHAR(40)     NOT NULL,
  `is_active`   TINYINT(1)      NOT NULL DEFAULT 0,
  `config_json` JSON            NULL DEFAULT NULL,
  `updated_by`  BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at`  TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`  TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `campaign_channels_channel_provider_unique` (`channel`, `provider`),
  KEY `campaign_channels_is_active_index` (`is_active`),
  CONSTRAINT `campaign_channels_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `campaigns` (
  `id`                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`                  VARCHAR(200)    NOT NULL,
  `channel`               VARCHAR(24)     NOT NULL DEFAULT 'email',
  `audience`              VARCHAR(32)     NOT NULL DEFAULT 'crm_all',
  `audience_filter`       VARCHAR(100)    NULL DEFAULT NULL,
  `custom_recipients`     TEXT            NULL DEFAULT NULL,
  `subject`               VARCHAR(240)    NULL DEFAULT NULL,
  `body`                  TEXT            NOT NULL,
  `image_path`            VARCHAR(255)    NULL DEFAULT NULL,
  `image_url`             VARCHAR(255)    NULL DEFAULT NULL,
  `brochure_path`         VARCHAR(255)    NULL DEFAULT NULL,
  `brochure_url`          VARCHAR(255)    NULL DEFAULT NULL,
  `status`                VARCHAR(24)     NOT NULL DEFAULT 'draft',
  `trigger_type`          VARCHAR(40)     NOT NULL DEFAULT 'manual',
  `is_automation_enabled` TINYINT(1)      NOT NULL DEFAULT 0,
  `scheduled_at`          TIMESTAMP       NULL DEFAULT NULL,
  `sent_at`               TIMESTAMP       NULL DEFAULT NULL,
  `total_recipients`      INT UNSIGNED    NOT NULL DEFAULT 0,
  `sent_count`            INT UNSIGNED    NOT NULL DEFAULT 0,
  `failed_count`          INT UNSIGNED    NOT NULL DEFAULT 0,
  `created_by`            BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at`            TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`            TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `campaigns_channel_index` (`channel`),
  KEY `campaigns_status_index` (`status`),
  KEY `campaigns_trigger_type_index` (`trigger_type`),
  KEY `campaigns_is_automation_enabled_index` (`is_automation_enabled`),
  CONSTRAINT `campaigns_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `campaign_recipients` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `campaign_id`    BIGINT UNSIGNED NOT NULL,
  `recipient_name` VARCHAR(160)    NOT NULL,
  `email`          VARCHAR(180)    NULL DEFAULT NULL,
  `phone`          VARCHAR(40)     NULL DEFAULT NULL,
  `channel`        VARCHAR(24)     NOT NULL,
  `status`         VARCHAR(24)     NOT NULL DEFAULT 'pending',
  `error_message`  TEXT            NULL DEFAULT NULL,
  `wa_link`        TEXT            NULL DEFAULT NULL,
  `sent_at`        TIMESTAMP       NULL DEFAULT NULL,
  `created_at`     TIMESTAMP       NULL DEFAULT NULL,
  `updated_at`     TIMESTAMP       NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `campaign_recipients_channel_index` (`channel`),
  KEY `campaign_recipients_status_index` (`status`),
  CONSTRAINT `campaign_recipients_campaign_id_foreign` FOREIGN KEY (`campaign_id`) REFERENCES `campaigns` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- migrations tracking table
-- ============================================================
CREATE TABLE `migrations` (
  `id`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `migration` VARCHAR(255) NOT NULL,
  `batch`     INT          NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SEED DATA
-- ============================================================

-- Roles
INSERT INTO `roles` (`name`, `slug`, `description`, `is_system`, `created_at`, `updated_at`) VALUES
('Super Admin', 'super_admin', 'Full system access',   1, NOW(), NOW()),
('Admin',       'admin',       'Platform administrator',1, NOW(), NOW()),
('Employee',    'employee',    'Internal staff portal', 1, NOW(), NOW()),
('Instructor',  'instructor',  'Course instructor',     1, NOW(), NOW()),
('Student',     'student',     'Enrolled student',      1, NOW(), NOW());

-- Permissions
INSERT INTO `permissions` (`name`, `slug`, `module`, `description`, `created_at`, `updated_at`) VALUES
('View Dashboard',      'dashboard.view',       'dashboard',    NULL, NOW(), NOW()),
('Manage Users',        'users.manage',         'users',        NULL, NOW(), NOW()),
('Manage Courses',      'courses.manage',        'courses',      NULL, NOW(), NOW()),
('Manage Batches',      'batches.manage',        'batches',      NULL, NOW(), NOW()),
('Manage Exams',        'exams.manage',          'exams',        NULL, NOW(), NOW()),
('Manage Assignments',  'assignments.manage',    'assignments',  NULL, NOW(), NOW()),
('Manage Payments',     'payments.manage',       'payments',     NULL, NOW(), NOW()),
('Manage Certificates', 'certificates.manage',  'certificates', NULL, NOW(), NOW()),
('View Reports',        'reports.view',          'reports',      NULL, NOW(), NOW()),
('Manage Settings',     'settings.manage',       'settings',     NULL, NOW(), NOW()),
('Manage Live Classes', 'live_classes.manage',   'live_classes', NULL, NOW(), NOW()),
('Manage Announcements','announcements.manage',  'announcements',NULL, NOW(), NOW()),
('Manage Tickets',      'tickets.manage',        'tickets',      NULL, NOW(), NOW());

-- Give admin role all permissions
INSERT INTO `role_permissions` (`role_id`, `permission_id`, `created_at`, `updated_at`)
SELECT 2, id, NOW(), NOW() FROM `permissions`;

-- Give instructor limited permissions
INSERT INTO `role_permissions` (`role_id`, `permission_id`, `created_at`, `updated_at`)
SELECT 3, id, NOW(), NOW() FROM `permissions`
WHERE `slug` IN ('dashboard.view','courses.manage','batches.manage','exams.manage','assignments.manage','live_classes.manage');

-- Netcoder Super Admin user (password: 123)
INSERT INTO `users` (`name`, `email`, `email_verified_at`, `password`, `role`, `phone`, `status`, `created_at`, `updated_at`) VALUES
('Netcoder Super Admin', 'superadmin@netcoder.in', NOW(),
 '$2y$12$6f36N7J5RO4uZ5xrDJbUWeAcLeUMI0zN.OAGBGPlR1fvxNadhQ97a',
 'super_admin', NULL, 'active', NOW(), NOW());

-- Netcoder Admin user (username: admin or admin@netcoder.in, password: 123)
INSERT INTO `users` (`name`, `email`, `email_verified_at`, `password`, `role`, `phone`, `status`, `created_at`, `updated_at`) VALUES
('Netcoder Admin', 'admin@netcoder.in', NOW(),
 '$2y$12$6f36N7J5RO4uZ5xrDJbUWeAcLeUMI0zN.OAGBGPlR1fvxNadhQ97a',
 'admin', NULL, 'active', NOW(), NOW());

-- Demo Instructor (password: 123)
INSERT INTO `users` (`name`, `email`, `email_verified_at`, `password`, `role`, `phone`, `headline`, `status`, `created_at`, `updated_at`) VALUES
('John Instructor', 'instructor@netcoder.in', NOW(),
 '$2y$12$6f36N7J5RO4uZ5xrDJbUWeAcLeUMI0zN.OAGBGPlR1fvxNadhQ97a',
 'instructor', NULL, 'Senior Developer & Trainer', 'active', NOW(), NOW());

-- Demo Student (password: 123)
INSERT INTO `users` (`name`, `email`, `email_verified_at`, `password`, `role`, `phone`, `status`, `created_at`, `updated_at`) VALUES
('Jane Student', 'student@netcoder.in', NOW(),
 '$2y$12$6f36N7J5RO4uZ5xrDJbUWeAcLeUMI0zN.OAGBGPlR1fvxNadhQ97a',
 'student', NULL, 'active', NOW(), NOW());

-- Demo category
INSERT INTO `categories` (`name`, `slug`, `description`, `color`, `is_active`, `sort_order`, `created_at`, `updated_at`) VALUES
('Web Development',   'web-development',   'Full-stack web courses', '#FF6A2B', 1, 1, NOW(), NOW()),
('Mobile Development','mobile-development','iOS & Android courses',  '#4A90E2', 1, 2, NOW(), NOW()),
('Data Science',      'data-science',      'AI, ML and Data courses','#7ED321', 1, 3, NOW(), NOW());

-- Demo course
INSERT INTO `courses` (`category_id`,`instructor_id`,`title`,`slug`,`subtitle`,`description`,`level`,`price`,`status`,`published_at`,`created_at`,`updated_at`) VALUES
(1, 3, 'Laravel 11 Mastery', 'laravel-11-mastery',
 'Build real-world APIs with Laravel 11',
 'A complete course covering Laravel 11 features, REST API design, Sanctum authentication and more.',
 'beginner', 49.99, 'published', NOW(), NOW(), NOW());

-- Default settings
INSERT INTO `settings` (`group`, `key`, `value`, `type`, `is_public`, `created_at`, `updated_at`) VALUES
('general',  'site_name',          'Netcoder LMS',          'string',  1, NOW(), NOW()),
('general',  'site_tagline',       'Learn. Grow. Succeed.', 'string',  1, NOW(), NOW()),
('general',  'contact_email',      'info@netcoder.in',      'string',  1, NOW(), NOW()),
('billing',  'currency',           'USD',                   'string',  1, NOW(), NOW()),
('billing',  'tax_percent',        '0',                     'integer', 0, NOW(), NOW()),
('billing',  'payment_gateway',    'manual',                'string',  0, NOW(), NOW());

-- Mark all migrations as run
INSERT INTO `migrations` (`migration`, `batch`) VALUES
('0001_01_01_000000_create_users_table',                                            1),
('0001_01_01_000001_create_cache_table',                                             1),
('0001_01_01_000002_create_jobs_table',                                              1),
('2026_01_01_000001_add_lms_fields_and_rbac_tables',                                 1),
('2026_01_01_000002_create_catalog_and_course_tables',                               1),
('2026_01_01_000003_create_batches_and_enrollments_tables',                          1),
('2026_01_01_000004_create_live_classes_and_attendance_tables',                      1),
('2026_01_01_000005_create_assignments_and_exams_tables',                            1),
('2026_01_01_000006_create_certificates_and_billing_tables',                         1),
('2026_01_01_000007_create_communication_settings_and_audit_tables',                 1),
('2026_11_25_070154_create_personal_access_tokens_table',                            1),
('2026_11_27_000008_create_crm_leads_table',                                         1),
('2026_11_27_000009_create_crm_backups_table',                                       1),
('2026_11_27_000010_create_office_and_employee_tables',                              1),
('2026_11_27_000011_create_netcoder_campaigns_tables',                                1);

-- Demo Employee (password: 123)
INSERT INTO `users` (`name`, `email`, `email_verified_at`, `password`, `role`, `phone`, `headline`, `status`, `created_at`, `updated_at`) VALUES
('Rohan Verma', 'employee@netcoder.in', NOW(),
 '$2y$12$6f36N7J5RO4uZ5xrDJbUWeAcLeUMI0zN.OAGBGPlR1fvxNadhQ97a',
 'employee', '+91-9876501122', 'Software Engineer · Development', 'active', NOW(), NOW());

SET foreign_key_checks = 1;

-- ============================================================
-- Done! Import complete.
-- Default credentials (change after first login):
--   admin / admin@netcoder.in       / 123
--   superadmin@netcoder.in          / 123
--   employee@netcoder.in            / 123
--   instructor@netcoder.in          / 123
--   student@netcoder.in             / 123
-- ============================================================
