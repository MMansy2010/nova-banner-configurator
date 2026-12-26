-- ============================================================================
-- NOVA Banner Configurator - InfinityFree Hosting Database Schema
-- Engine: MySQL / MariaDB (InnoDB, utf8mb4)
-- Note: Select your existing database (e.g. if0_43615980_nova_banner) in
--       phpMyAdmin BEFORE importing this file. CREATE DATABASE and USE are
--       intentionally omitted for shared hosting compatibility.
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Global Configurator Settings (dimension limits, upload rules, currency)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` VARCHAR(255) NOT NULL,
    `setting_type` ENUM('string', 'int', 'float', 'bool', 'json') NOT NULL DEFAULT 'string',
    `description` VARCHAR(255) NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_settings_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Banner Materials (priced per square meter)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `materials` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `slug` VARCHAR(120) NOT NULL,
    `description` TEXT NULL DEFAULT NULL,
    `price_per_sqm` DECIMAL(10, 2) NOT NULL,
    `min_price` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_materials_slug` (`slug`),
    KEY `idx_materials_active_sort` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Finishing Options (flat fee, per linear meter, or per square meter)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `finishing_options` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `code` VARCHAR(80) NOT NULL,
    `description` TEXT NULL DEFAULT NULL,
    `pricing_type` ENUM('flat', 'per_linear_m', 'per_sqm') NOT NULL DEFAULT 'flat',
    `price_value` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_finishing_code` (`code`),
    KEY `idx_finishing_active_sort` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Orders (with historical pricing snapshots & external integration ref)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `orders` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_number` VARCHAR(40) NOT NULL,
    `external_order_ref` VARCHAR(100) NULL DEFAULT NULL,
    `customer_name` VARCHAR(150) NOT NULL,
    `customer_email` VARCHAR(190) NOT NULL,
    `customer_phone` VARCHAR(40) NOT NULL,
    `width_inches` DECIMAL(10, 2) NOT NULL,
    `height_inches` DECIMAL(10, 2) NOT NULL,
    `width_meters` DECIMAL(10, 4) NOT NULL,
    `height_meters` DECIMAL(10, 4) NOT NULL,
    `area_sqm` DECIMAL(10, 4) NOT NULL,
    `perimeter_m` DECIMAL(10, 4) NOT NULL,
    `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
    `material_id` INT UNSIGNED NOT NULL,
    `material_name_snapshot` VARCHAR(120) NOT NULL,
    `material_rate_sqm_snapshot` DECIMAL(10, 2) NOT NULL,
    `unit_material_price` DECIMAL(10, 2) NOT NULL,
    `unit_finishing_price` DECIMAL(10, 2) NOT NULL,
    `unit_price` DECIMAL(10, 2) NOT NULL,
    `total_price` DECIMAL(10, 2) NOT NULL,
    `currency_code` VARCHAR(10) NOT NULL DEFAULT 'USD',
    `notes` TEXT NULL DEFAULT NULL,
    `status` ENUM('pending', 'confirmed', 'in_production', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_orders_number` (`order_number`),
    KEY `idx_orders_external_ref` (`external_order_ref`),
    KEY `idx_orders_email` (`customer_email`),
    KEY `idx_orders_status` (`status`),
    KEY `idx_orders_created_at` (`created_at`),
    CONSTRAINT `fk_orders_material`
        FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Order Finishing Options (junction + historical fee snapshots)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `order_finishing_options` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_id` INT UNSIGNED NOT NULL,
    `finishing_option_id` INT UNSIGNED NOT NULL,
    `option_name_snapshot` VARCHAR(120) NOT NULL,
    `pricing_type_snapshot` ENUM('flat', 'per_linear_m', 'per_sqm') NOT NULL,
    `price_value_snapshot` DECIMAL(10, 2) NOT NULL,
    `unit_calculated_fee` DECIMAL(10, 2) NOT NULL,
    `total_calculated_fee` DECIMAL(10, 2) NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_ofo_order_id` (`order_id`),
    CONSTRAINT `fk_ofo_order`
        FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_ofo_finishing`
        FOREIGN KEY (`finishing_option_id`) REFERENCES `finishing_options` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Order Uploaded Files (stored outside public webroot)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `order_files` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_id` INT UNSIGNED NOT NULL,
    `original_name` VARCHAR(255) NOT NULL,
    `stored_name` VARCHAR(255) NOT NULL,
    `mime_type` VARCHAR(120) NOT NULL,
    `file_size` BIGINT UNSIGNED NOT NULL,
    `storage_path` VARCHAR(500) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_order_files_order_id` (`order_id`),
    CONSTRAINT `fk_order_files_order`
        FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Order Idempotency Keys (durable duplicate-submission & concurrency guard)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `order_idempotency` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `idempotency_key` VARCHAR(128) NOT NULL,
    `payload_hash` CHAR(64) NOT NULL,
    `order_id` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('processing', 'completed') NOT NULL DEFAULT 'processing',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_idempotency_key` (`idempotency_key`),
    KEY `idx_idem_order_id` (`order_id`),
    CONSTRAINT `fk_idem_order`
        FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Admin Users (populated separately, never plaintext seed)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(80) NOT NULL,
    `email` VARCHAR(190) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_login_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_admin_username` (`username`),
    UNIQUE KEY `uk_admin_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
