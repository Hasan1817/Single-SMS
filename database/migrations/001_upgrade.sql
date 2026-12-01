-- SMS MONSTER — 001 upgrade for existing installs. Idempotent / safely re-runnable.
-- Strategy: CREATE TABLE IF NOT EXISTS for new tables; column/index additions are
-- guarded by information_schema checks inside stored procedures, so running this
-- file twice does not error. Compatible with MySQL 8 / MariaDB 10.5+.
-- NOTE: login_key_fingerprint backfill cannot be done in SQL (needs the plain key);
-- AuthController backfills it automatically on each user's next successful login.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

DELIMITER //

DROP PROCEDURE IF EXISTS sm_add_column //
CREATE PROCEDURE sm_add_column(IN p_table VARCHAR(64), IN p_column VARCHAR(64), IN p_definition TEXT)
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table AND COLUMN_NAME = p_column) THEN
    SET @sql = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_column, '` ', p_definition);
    PREPARE stmt FROM @sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;
  END IF;
END //

DROP PROCEDURE IF EXISTS sm_add_index //
CREATE PROCEDURE sm_add_index(IN p_table VARCHAR(64), IN p_index VARCHAR(64), IN p_columns TEXT, IN p_unique TINYINT)
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table AND INDEX_NAME = p_index) THEN
    SET @sql = CONCAT('ALTER TABLE `', p_table, '` ADD ', IF(p_unique = 1, 'UNIQUE ', ''), 'KEY `', p_index, '` (', p_columns, ')');
    PREPARE stmt FROM @sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;
  END IF;
END //

DELIMITER ;

-- New tables (safe no-op if they already exist with the same shape)
CREATE TABLE IF NOT EXISTS provider_cdr (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider_id BIGINT UNSIGNED NOT NULL,
  provider_record_id VARCHAR(191) NULL DEFAULT NULL,
  phone_number VARCHAR(32) NULL DEFAULT NULL,
  sender_id VARCHAR(191) NULL DEFAULT NULL,
  message_body TEXT NULL DEFAULT NULL,
  received_at DATETIME NULL DEFAULT NULL,
  cdr_status VARCHAR(50) NULL DEFAULT NULL,
  raw_payload JSON NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_provider_cdr_record (provider_id, provider_record_id),
  KEY idx_provider_cdr_received (received_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip_address VARCHAR(45) NOT NULL,
  identifier VARCHAR(191) NOT NULL,
  identifier_type ENUM('user','agent','admin') NOT NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_login_attempts_ip_ident (ip_address, identifier, attempted_at),
  KEY idx_login_attempts_ident (identifier, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS key_reset_requests (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  status ENUM('pending','approved','rejected','completed') NOT NULL DEFAULT 'pending',
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processed_by_agent_id BIGINT UNSIGNED NULL DEFAULT NULL,
  processed_at DATETIME NULL DEFAULT NULL,
  note VARCHAR(255) NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_key_reset_user_status (user_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_versions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entity_type ENUM('user','operator') NOT NULL,
  entity_id BIGINT UNSIGNED NOT NULL,
  provider_rate DECIMAL(12,6) NULL DEFAULT NULL,
  agent_rate DECIMAL(12,6) NULL DEFAULT NULL,
  user_rate DECIMAL(12,6) NULL DEFAULT NULL,
  changed_by_role ENUM('admin','agent') NOT NULL,
  changed_by_id BIGINT UNSIGNED NOT NULL,
  effective_from DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_rate_versions_entity (entity_type, entity_id, effective_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Provider additions (PRD Part 13)
CALL sm_add_column('providers', 'website', "VARCHAR(255) NULL DEFAULT NULL AFTER company_name");
CALL sm_add_column('providers', 'contact_email', "VARCHAR(191) NULL DEFAULT NULL AFTER website");
CALL sm_add_column('providers', 'integration_type', "ENUM('REST_API','SMPP') NOT NULL DEFAULT 'REST_API'");
CALL sm_add_column('providers', 'connection_status', "ENUM('unknown','connected','error') NOT NULL DEFAULT 'unknown'");

-- Provider credentials additions (username / system ID / password-secret, PRD Part 13)
CALL sm_add_column('provider_credentials', 'username', "VARCHAR(191) NULL DEFAULT NULL");
CALL sm_add_column('provider_credentials', 'system_id', "VARCHAR(191) NULL DEFAULT NULL");
CALL sm_add_column('provider_credentials', 'password_encrypted', "TEXT NULL DEFAULT NULL");

-- Country addition (PRD Part 16)
CALL sm_add_column('countries', 'national_format', "VARCHAR(100) NULL DEFAULT NULL");

-- Users: indexed login-key fingerprint (backfilled on next successful login)
CALL sm_add_column('users', 'login_key_fingerprint', "CHAR(64) NULL DEFAULT NULL AFTER login_key_encrypted");
CALL sm_add_index('users', 'uq_users_login_fingerprint', 'login_key_fingerprint', 1);

-- Numbers: allow disabled/archived inventory states (PRD Part 17).
-- Widening an ENUM is safe to repeat; run only when the table exists.
SET @has_numbers = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'numbers');
SET @sql = IF(@has_numbers > 0,
  "ALTER TABLE `numbers` MODIFY COLUMN `status` ENUM('available','allocated','expired','released','disabled','archived') NOT NULL DEFAULT 'available'",
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

DROP PROCEDURE IF EXISTS sm_add_column;
DROP PROCEDURE IF EXISTS sm_add_index;
