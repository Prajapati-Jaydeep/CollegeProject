-- CQ2 central platform database
-- This database contains platform metadata only. It must never contain tenant
-- student, faculty, attendance, result, question or file data.

CREATE DATABASE IF NOT EXISTS `cq2_platform`
CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE `cq2_platform`;

CREATE TABLE IF NOT EXISTS `platform_users` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(254) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('PLATFORM_SUPER_ADMIN') NOT NULL,
  `status` ENUM('ACTIVE','SUSPENDED') NOT NULL DEFAULT 'ACTIVE',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `colleges` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `college_uuid` CHAR(36) NOT NULL UNIQUE,
  `college_code` VARCHAR(30) NOT NULL UNIQUE,
  `college_name` VARCHAR(200) NOT NULL,
  `institution_type` VARCHAR(30) NOT NULL,
  `institution_short_name` VARCHAR(80) NULL,
  `institution_display_name` VARCHAR(200) NULL,
  `tagline` VARCHAR(180) NULL,
  `official_email` VARCHAR(254) NOT NULL,
  `phone` VARCHAR(30) NULL,
  `website` VARCHAR(255) NULL,
  `established_year` SMALLINT UNSIGNED NULL,
  `country` VARCHAR(100) NULL,
  `state` VARCHAR(100) NULL,
  `city` VARCHAR(100) NULL,
  `address` TEXT NULL,
  `postal_code` VARCHAR(20) NULL,
  `accreditation_id` VARCHAR(100) NULL,
  `logo_path` VARCHAR(255) NULL,
  `primary_color` CHAR(7) NOT NULL DEFAULT '#2E69FF',
  `secondary_color` CHAR(7) NOT NULL DEFAULT '#1F2937',
  `cover_path` VARCHAR(255) NULL,
  `brand_settings` JSON NULL,
  `registration_status` ENUM('PENDING_APPROVAL','MORE_INFORMATION','APPROVED','REJECTED','PROVISIONING_FAILED') NOT NULL DEFAULT 'PENDING_APPROVAL',
  `activation_status` ENUM('INACTIVE','ACTIVE','SUSPENDED') NOT NULL DEFAULT 'INACTIVE',
  `registration_reference` VARCHAR(40) NOT NULL UNIQUE,
  `rejection_reason` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `approved_at` TIMESTAMP NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `college_admin_applications` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `college_id` BIGINT UNSIGNED NOT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `designation` VARCHAR(100) NULL,
  `employee_id` VARCHAR(100) NULL,
  `official_email` VARCHAR(254) NOT NULL,
  `phone` VARCHAR(30) NULL,
  `password_hash` VARCHAR(255) NULL,
  `verification_token_hash` CHAR(64) NULL,
  `verification_expires_at` TIMESTAMP NULL,
  `verification_status` ENUM('PENDING','VERIFIED','ACTIVE','EXPIRED') NOT NULL DEFAULT 'PENDING',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_college_head_email` (`college_id`,`official_email`),
  CONSTRAINT `fk_application_college`
    FOREIGN KEY (`college_id`) REFERENCES `colleges` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tenant_database_registry` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `college_id` BIGINT UNSIGNED NOT NULL UNIQUE,
  `database_name` VARCHAR(64) NOT NULL UNIQUE,
  `database_host` VARCHAR(255) NOT NULL,
  `database_port` SMALLINT UNSIGNED NOT NULL DEFAULT 3306,
  `encrypted_credentials` TEXT NULL,
  `provisioning_status` ENUM('NOT_STARTED','PROVISIONING','SUCCESS','FAILED','MANUAL_REQUIRED') NOT NULL DEFAULT 'NOT_STARTED',
  `provisioning_error` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `verified_at` TIMESTAMP NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_registry_college`
    FOREIGN KEY (`college_id`) REFERENCES `colleges` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tenant_admin_accounts` (
  `email` VARCHAR(254) NOT NULL,
  `college_id` BIGINT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`email`,`college_id`),
  KEY `idx_tenant_admin_college` (`college_id`),
  CONSTRAINT `fk_tenant_admin_college`
    FOREIGN KEY (`college_id`) REFERENCES `colleges` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `platform_audit_logs` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `platform_user_id` BIGINT UNSIGNED NULL,
  `college_id` BIGINT UNSIGNED NULL,
  `action` VARCHAR(100) NOT NULL,
  `details` TEXT NULL,
  `ip_address` VARCHAR(45) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_audit_college` (`college_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `college_domains` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `college_id` BIGINT UNSIGNED NOT NULL,
  `domain` VARCHAR(253) NOT NULL,
  `verification_status` ENUM('PENDING','VERIFIED','FAILED') NOT NULL DEFAULT 'PENDING',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_college_domain` (`college_id`,`domain`),
  CONSTRAINT `fk_domain_college`
    FOREIGN KEY (`college_id`) REFERENCES `colleges` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
