-- SMS MONSTER — Full MySQL 8 schema (PRD Part 20 + login_attempts, key_reset_requests)
-- All timestamps stored in UTC. Money columns use DECIMAL(12,6). Never use FLOAT for money.
-- Charset utf8mb4 / utf8mb4_unicode_ci. Run on an empty database for fresh installs.
-- For existing installs use database/migrations/001_upgrade.sql instead.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS admins (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(191) NOT NULL,
  email VARCHAR(191) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  status ENUM('active','blocked') NOT NULL DEFAULT 'active',
  last_login_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_admins_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS agents (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(191) NOT NULL,
  email VARCHAR(191) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  telegram_username VARCHAR(191) NULL DEFAULT NULL,
  whatsapp_number VARCHAR(32) NULL DEFAULT NULL,
  status ENUM('active','blocked') NOT NULL DEFAULT 'active',
  last_login_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_agents_email (email),
  KEY idx_agents_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  agent_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(191) NOT NULL,
  email VARCHAR(191) NOT NULL,
  telegram_username VARCHAR(191) NULL DEFAULT NULL,
  whatsapp_number VARCHAR(32) NULL DEFAULT NULL,
  login_key_hash VARCHAR(255) NOT NULL,
  login_key_encrypted TEXT NOT NULL,
  login_key_fingerprint CHAR(64) NULL DEFAULT NULL,
  otp_rate DECIMAL(12,6) NOT NULL DEFAULT 0.000000,
  status ENUM('active','blocked') NOT NULL DEFAULT 'active',
  last_login_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_login_fingerprint (login_key_fingerprint),
  KEY idx_users_agent (agent_id),
  KEY idx_users_status (status),
  CONSTRAINT fk_users_agent FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS providers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(191) NOT NULL,
  company_name VARCHAR(191) NULL DEFAULT NULL,
  website VARCHAR(255) NULL DEFAULT NULL,
  contact_email VARCHAR(191) NULL DEFAULT NULL,
  api_base_url VARCHAR(255) NOT NULL,
  integration_type ENUM('REST_API','SMPP') NOT NULL DEFAULT 'REST_API',
  connection_status ENUM('unknown','connected','error') NOT NULL DEFAULT 'unknown',
  status ENUM('active','disabled') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_providers_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS provider_credentials (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider_id BIGINT UNSIGNED NOT NULL,
  api_key_encrypted TEXT NULL DEFAULT NULL,
  username VARCHAR(191) NULL DEFAULT NULL,
  system_id VARCHAR(191) NULL DEFAULT NULL,
  password_encrypted TEXT NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_provider_credentials_provider (provider_id),
  CONSTRAINT fk_provider_credentials_provider FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS countries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(191) NOT NULL,
  iso_code VARCHAR(10) NOT NULL,
  calling_code VARCHAR(10) NOT NULL,
  national_format VARCHAR(100) NULL DEFAULT NULL,
  status ENUM('active','disabled') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_countries_name (name),
  UNIQUE KEY uq_countries_iso (iso_code),
  KEY idx_countries_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS operators (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  country_id BIGINT UNSIGNED NOT NULL,
  provider_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(191) NOT NULL,
  provider_rate DECIMAL(12,6) NOT NULL DEFAULT 0.000000,
  agent_rate DECIMAL(12,6) NOT NULL DEFAULT 0.000000,
  status ENUM('active','disabled') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_operators_country_provider_name (country_id, provider_id, name),
  KEY idx_operators_country (country_id),
  KEY idx_operators_provider (provider_id),
  KEY idx_operators_status (status),
  CONSTRAINT fk_operators_country FOREIGN KEY (country_id) REFERENCES countries(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_operators_provider FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE RESTRICT ON UPDATE CASCADE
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

CREATE TABLE IF NOT EXISTS number_upload_batches (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id BIGINT UNSIGNED NOT NULL,
  country_id BIGINT UNSIGNED NOT NULL,
  operator_id BIGINT UNSIGNED NOT NULL,
  file_name VARCHAR(255) NOT NULL,
  total_lines INT UNSIGNED NOT NULL DEFAULT 0,
  imported_count INT UNSIGNED NOT NULL DEFAULT 0,
  duplicate_count INT UNSIGNED NOT NULL DEFAULT 0,
  invalid_count INT UNSIGNED NOT NULL DEFAULT 0,
  failed_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_batches_operator (operator_id),
  CONSTRAINT fk_batches_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_batches_country FOREIGN KEY (country_id) REFERENCES countries(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_batches_operator FOREIGN KEY (operator_id) REFERENCES operators(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS numbers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider_id BIGINT UNSIGNED NOT NULL,
  country_id BIGINT UNSIGNED NOT NULL,
  operator_id BIGINT UNSIGNED NOT NULL,
  batch_id BIGINT UNSIGNED NULL DEFAULT NULL,
  phone_number VARCHAR(32) NOT NULL,
  local_number VARCHAR(32) NOT NULL,
  status ENUM('available','allocated','expired','released','disabled','archived') NOT NULL DEFAULT 'available',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_numbers_phone (phone_number),
  KEY idx_numbers_alloc (country_id, operator_id, status, updated_at),
  KEY idx_numbers_provider (provider_id),
  KEY idx_numbers_batch (batch_id),
  CONSTRAINT fk_numbers_provider FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_numbers_country FOREIGN KEY (country_id) REFERENCES countries(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_numbers_operator FOREIGN KEY (operator_id) REFERENCES operators(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_numbers_batch FOREIGN KEY (batch_id) REFERENCES number_upload_batches(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS number_allocations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  number_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  agent_id BIGINT UNSIGNED NOT NULL,
  number_format ENUM('national','remove_plus') NOT NULL DEFAULT 'national',
  allocated_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  released_at DATETIME NULL DEFAULT NULL,
  status ENUM('active','expired','released') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_alloc_user (user_id, id),
  KEY idx_alloc_number_period (number_id, allocated_at, expires_at),
  KEY idx_alloc_active_expiry (status, expires_at),
  CONSTRAINT fk_alloc_number FOREIGN KEY (number_id) REFERENCES numbers(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_alloc_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_alloc_agent FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sms_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  provider_id BIGINT UNSIGNED NOT NULL,
  provider_message_id VARCHAR(191) NULL DEFAULT NULL,
  message_hash CHAR(64) NOT NULL,
  number_id BIGINT UNSIGNED NULL DEFAULT NULL,
  allocation_id BIGINT UNSIGNED NULL DEFAULT NULL,
  user_id BIGINT UNSIGNED NULL DEFAULT NULL,
  agent_id BIGINT UNSIGNED NULL DEFAULT NULL,
  country_id BIGINT UNSIGNED NULL DEFAULT NULL,
  operator_id BIGINT UNSIGNED NULL DEFAULT NULL,
  phone_number VARCHAR(32) NOT NULL,
  sender_id VARCHAR(191) NULL DEFAULT NULL,
  message_body TEXT NOT NULL,
  extracted_otp VARCHAR(16) NULL DEFAULT NULL,
  received_at DATETIME NOT NULL,
  attribution_status ENUM('matched','quarantined','unmatched') NOT NULL DEFAULT 'unmatched',
  is_billed TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sms_message_hash (message_hash),
  KEY idx_sms_alloc_received (allocation_id, received_at),
  KEY idx_sms_received (received_at),
  KEY idx_sms_country_received (country_id, received_at),
  KEY idx_sms_user (user_id),
  KEY idx_sms_attribution (attribution_status, is_billed),
  CONSTRAINT fk_sms_provider FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_sms_number FOREIGN KEY (number_id) REFERENCES numbers(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_sms_alloc FOREIGN KEY (allocation_id) REFERENCES number_allocations(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_sms_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_sms_agent FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_sms_country FOREIGN KEY (country_id) REFERENCES countries(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_sms_operator FOREIGN KEY (operator_id) REFERENCES operators(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  KEY idx_provider_cdr_received (received_at),
  CONSTRAINT fk_provider_cdr_provider FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS billing_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sms_message_id BIGINT UNSIGNED NOT NULL,
  provider_id BIGINT UNSIGNED NOT NULL,
  operator_id BIGINT UNSIGNED NOT NULL,
  number_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  agent_id BIGINT UNSIGNED NOT NULL,
  provider_rate DECIMAL(12,6) NOT NULL,
  agent_rate DECIMAL(12,6) NOT NULL,
  user_rate DECIMAL(12,6) NOT NULL,
  platform_margin DECIMAL(12,6) NOT NULL,
  agent_margin DECIMAL(12,6) NOT NULL,
  billed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_billing_sms (sms_message_id),
  KEY idx_billing_agent_time (agent_id, billed_at),
  KEY idx_billing_user_time (user_id, billed_at),
  KEY idx_billing_operator (operator_id),
  CONSTRAINT fk_billing_sms FOREIGN KEY (sms_message_id) REFERENCES sms_messages(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_billing_provider FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_billing_operator FOREIGN KEY (operator_id) REFERENCES operators(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_billing_number FOREIGN KEY (number_id) REFERENCES numbers(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_billing_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_billing_agent FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS financial_ledger (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_type ENUM('platform','agent','user') NOT NULL,
  account_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  entry_type ENUM('credit','debit') NOT NULL,
  amount DECIMAL(12,6) NOT NULL,
  reference_type VARCHAR(50) NOT NULL,
  reference_id BIGINT UNSIGNED NOT NULL,
  description VARCHAR(255) NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ledger_account (account_type, account_id, created_at),
  KEY idx_ledger_reference (reference_type, reference_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_balances (
  user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  total_earned DECIMAL(12,6) NOT NULL DEFAULT 0.000000,
  available_balance DECIMAL(12,6) NOT NULL DEFAULT 0.000000,
  pending_withdrawal DECIMAL(12,6) NOT NULL DEFAULT 0.000000,
  total_paid DECIMAL(12,6) NOT NULL DEFAULT 0.000000,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_balances_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_methods (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(191) NOT NULL,
  status ENUM('active','disabled') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_payment_methods_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_payment_accounts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  payment_method_id BIGINT UNSIGNED NOT NULL,
  account_details TEXT NOT NULL,
  is_verified TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_upa_user (user_id),
  CONSTRAINT fk_upa_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_upa_method FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_requests (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  agent_id BIGINT UNSIGNED NOT NULL,
  payment_account_id BIGINT UNSIGNED NOT NULL,
  billing_period VARCHAR(50) NOT NULL,
  total_sms INT UNSIGNED NOT NULL DEFAULT 0,
  amount DECIMAL(12,6) NOT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  rejection_reason VARCHAR(255) NULL DEFAULT NULL,
  processed_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_payreq_agent_status (agent_id, status),
  KEY idx_payreq_user (user_id, id),
  CONSTRAINT fk_payreq_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_payreq_agent FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_payreq_account FOREIGN KEY (payment_account_id) REFERENCES user_payment_accounts(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_transactions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payment_request_id BIGINT UNSIGNED NOT NULL,
  agent_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(12,6) NOT NULL,
  transaction_reference VARCHAR(191) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_paytx_request (payment_request_id),
  CONSTRAINT fk_paytx_request FOREIGN KEY (payment_request_id) REFERENCES payment_requests(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_paytx_agent FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_paytx_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoices (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_number VARCHAR(50) NOT NULL,
  payment_request_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  agent_id BIGINT UNSIGNED NOT NULL,
  billing_period VARCHAR(50) NOT NULL,
  total_billable_sms INT UNSIGNED NOT NULL DEFAULT 0,
  total_amount DECIMAL(12,6) NOT NULL,
  file_path VARCHAR(255) NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_invoices_number (invoice_number),
  UNIQUE KEY uq_invoices_request (payment_request_id),
  KEY idx_invoices_user (user_id),
  CONSTRAINT fk_invoices_request FOREIGN KEY (payment_request_id) REFERENCES payment_requests(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_invoices_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_invoices_agent FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  recipient_role ENUM('admin','agent','user') NOT NULL,
  recipient_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(191) NOT NULL,
  message TEXT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notif_recipient (recipient_role, recipient_id, is_read, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_role VARCHAR(20) NOT NULL,
  actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  action VARCHAR(100) NOT NULL,
  ip_address VARCHAR(45) NOT NULL DEFAULT '0.0.0.0',
  details TEXT NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_actor (actor_role, actor_id, created_at),
  KEY idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_otps (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  email VARCHAR(191) NOT NULL,
  otp_hash VARCHAR(255) NOT NULL,
  purpose VARCHAR(50) NOT NULL DEFAULT 'bank_update',
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_email_otps_user (user_id, purpose, used_at, expires_at),
  CONSTRAINT fk_email_otps_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE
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
  KEY idx_key_reset_user_status (user_id, status),
  CONSTRAINT fk_key_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_key_reset_agent FOREIGN KEY (processed_by_agent_id) REFERENCES agents(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
