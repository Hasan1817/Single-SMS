-- SMS MONSTER - Single database file (the ONLY database file you need)
-- Import this ONE file and the database is ready. It works for BOTH cases:
--   1) Fresh install (empty database): creates all 26 tables and adds the
--      5 standard payment methods.
--   2) Existing / old install: adds any missing tables, columns and indexes
--      and KEEPS all your existing data. Nothing is deleted.
-- Safe to run more than once: running it again does not error and does not
-- duplicate data.
-- Contains NO demo numbers, NO fake OTP and NO default admin/password.
-- Create the first Super Admin manually - see README.md.
-- MySQL 8 / MariaDB 10.5+. Charset utf8mb4. Timestamps in UTC.
-- Money columns use DECIMAL(12,6). Never use FLOAT for money.
-- NOTE: login_key_fingerprint for old users is backfilled automatically on
-- each user's next successful login (it cannot be done in SQL).

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ============================================================
-- PART 1: All 26 tables (created only if they do not exist yet)
-- ============================================================

CREATE TABLE IF NOT EXISTS admins (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(191) NOT NULL,
  email VARCHAR(191) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  status ENUM('active','blocked') NOT NULL DEFAULT 'active',
  theme_preference ENUM('light','dark') NOT NULL DEFAULT 'light',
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
  min_user_withdrawal DECIMAL(12,6) NOT NULL DEFAULT 0.000000,
  status ENUM('active','blocked') NOT NULL DEFAULT 'active',
  theme_preference ENUM('light','dark') NOT NULL DEFAULT 'light',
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
  username VARCHAR(191) NULL DEFAULT NULL,
  password_hash VARCHAR(255) NULL DEFAULT NULL,
  telegram_username VARCHAR(191) NULL DEFAULT NULL,
  whatsapp_number VARCHAR(32) NULL DEFAULT NULL,
  login_key_hash VARCHAR(255) NOT NULL,
  login_key_encrypted TEXT NOT NULL,
  login_key_fingerprint CHAR(64) NULL DEFAULT NULL,
  otp_rate DECIMAL(12,6) NOT NULL DEFAULT 0.000000,
  status ENUM('active','blocked','deleted') NOT NULL DEFAULT 'active',
  theme_preference ENUM('light','dark') NOT NULL DEFAULT 'light',
  last_login_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_username (username),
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
  cli_range_id BIGINT UNSIGNED NULL DEFAULT NULL,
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
  cli_range_id BIGINT UNSIGNED NULL DEFAULT NULL,
  phone_number VARCHAR(32) NOT NULL,
  local_number VARCHAR(32) NOT NULL,
  status ENUM('available','allocated','used','expired','released','disabled','archived') NOT NULL DEFAULT 'available',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_numbers_phone (phone_number),
  KEY idx_numbers_alloc (country_id, operator_id, status, updated_at),
  KEY idx_numbers_range (cli_range_id, status),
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

-- CLI Ranges: number prefix ranges created by Super Admin per country.
-- agent_rate = amount the platform pays the Agent for each billable SMS
-- received on a number in this range, in the range's currency.
CREATE TABLE IF NOT EXISTS cli_ranges (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(191) NOT NULL,
  country_id BIGINT UNSIGNED NOT NULL,
  prefix VARCHAR(20) NOT NULL,
  currency_symbol VARCHAR(10) NOT NULL DEFAULT '$',
  agent_rate DECIMAL(12,6) NOT NULL DEFAULT 0.000000,
  status ENUM('active','disabled') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_ranges_country (country_id),
  KEY idx_ranges_prefix (prefix),
  KEY idx_ranges_status (status),
  CONSTRAINT fk_ranges_country FOREIGN KEY (country_id) REFERENCES countries(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per-Agent user rate for each CLI Range: what the Agent pays his own
-- Users for each billable SMS in that range (same currency as the range).
CREATE TABLE IF NOT EXISTS agent_range_rates (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  agent_id BIGINT UNSIGNED NOT NULL,
  cli_range_id BIGINT UNSIGNED NOT NULL,
  user_rate DECIMAL(12,6) NOT NULL DEFAULT 0.000000,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_agent_range (agent_id, cli_range_id),
  KEY idx_agent_range_rates_range (cli_range_id),
  CONSTRAINT fk_arr_agent FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_arr_range FOREIGN KEY (cli_range_id) REFERENCES cli_ranges(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Agent withdrawal requests to the platform (Super Admin approves/rejects).
CREATE TABLE IF NOT EXISTS agent_payment_requests (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  agent_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(12,6) NOT NULL,
  currency_symbol VARCHAR(10) NOT NULL DEFAULT '$',
  payment_method VARCHAR(191) NOT NULL,
  account_details VARCHAR(500) NOT NULL,
  payment_details TEXT NULL DEFAULT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  rejection_reason VARCHAR(255) NULL DEFAULT NULL,
  transaction_reference VARCHAR(191) NULL DEFAULT NULL,
  processed_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_agent_payreq_agent_status (agent_id, status),
  KEY idx_agent_payreq_status (status, id),
  CONSTRAINT fk_agent_payreq_agent FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE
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
  cli_range_id BIGINT UNSIGNED NULL DEFAULT NULL,
  currency_symbol VARCHAR(10) NULL DEFAULT NULL,
  billed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_billing_sms (sms_message_id),
  KEY idx_billing_agent_time (agent_id, billed_at),
  KEY idx_billing_user_time (user_id, billed_at),
  KEY idx_billing_operator (operator_id),
  KEY idx_billing_range (cli_range_id),
  CONSTRAINT fk_billing_sms FOREIGN KEY (sms_message_id) REFERENCES sms_messages(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_billing_provider FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_billing_operator FOREIGN KEY (operator_id) REFERENCES operators(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_billing_number FOREIGN KEY (number_id) REFERENCES numbers(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_billing_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_billing_agent FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_billing_range FOREIGN KEY (cli_range_id) REFERENCES cli_ranges(id) ON DELETE SET NULL ON UPDATE CASCADE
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
  method_type ENUM('mobile_wallet','crypto','bank','other') NOT NULL DEFAULT 'other',
  fields TEXT NULL DEFAULT NULL,
  status ENUM('active','disabled') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_payment_methods_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Agent's own saved payout accounts (e.g. his bKash number or crypto wallet),
-- set from his own account and reused for withdrawals.
CREATE TABLE IF NOT EXISTS agent_payment_accounts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  agent_id BIGINT UNSIGNED NOT NULL,
  payment_method_id BIGINT UNSIGNED NOT NULL,
  account_details TEXT NOT NULL,
  payment_details TEXT NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_apa_agent (agent_id),
  CONSTRAINT fk_apa_agent FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_apa_method FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Key/value system settings (e.g. minimum Agent withdrawal set by Admin).
CREATE TABLE IF NOT EXISTS system_settings (
  setting_key VARCHAR(191) PRIMARY KEY,
  setting_value VARCHAR(500) NULL DEFAULT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_payment_accounts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  payment_method_id BIGINT UNSIGNED NOT NULL,
  account_details TEXT NOT NULL,
  payment_details TEXT NULL DEFAULT NULL,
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
  payment_details TEXT NULL DEFAULT NULL,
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

-- ============================================================
-- PART 2: Upgrade additions for old installs
-- (guarded by information_schema checks, so they are safe no-ops
--  on a fresh install and safe to run more than once)
-- ============================================================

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

-- Users: username + password login (created by the Agent).
-- Old accounts keep logging in with their Login Key until the Agent sets
-- a username/password for them.
CALL sm_add_column('users', 'username', "VARCHAR(191) NULL DEFAULT NULL AFTER email");
CALL sm_add_column('users', 'password_hash', "VARCHAR(255) NULL DEFAULT NULL AFTER username");
CALL sm_add_index('users', 'uq_users_username', 'username', 1);

-- Numbers: allow disabled/archived inventory states (PRD Part 17).
-- Widening an ENUM is safe to repeat; run only when the table exists.
SET @has_numbers = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'numbers');
SET @sql = IF(@has_numbers > 0,
  "ALTER TABLE `numbers` MODIFY COLUMN `status` ENUM('available','allocated','used','expired','released','disabled','archived') NOT NULL DEFAULT 'available'",
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Per-account background theme preference (white 'light' default, 'dark' optional)
CALL sm_add_column('admins', 'theme_preference', "ENUM('light','dark') NOT NULL DEFAULT 'light'");
CALL sm_add_column('agents', 'theme_preference', "ENUM('light','dark') NOT NULL DEFAULT 'light'");
CALL sm_add_column('users', 'theme_preference', "ENUM('light','dark') NOT NULL DEFAULT 'light'");

-- CLI Range billing snapshot on each billing event (range + currency used)
CALL sm_add_column('billing_events', 'cli_range_id', "BIGINT UNSIGNED NULL DEFAULT NULL");
CALL sm_add_column('billing_events', 'currency_symbol', "VARCHAR(10) NULL DEFAULT NULL");
CALL sm_add_index('billing_events', 'idx_billing_range', 'cli_range_id', 0);

-- Numbers belong to a CLI Range (added by Admin under a range).
-- One-time use: a number taken by a user becomes 'used' after its
-- reservation ends and is never given to anyone again.
CALL sm_add_column('numbers', 'cli_range_id', "BIGINT UNSIGNED NULL DEFAULT NULL");
CALL sm_add_index('numbers', 'idx_numbers_range', 'cli_range_id, status', 0);
CALL sm_add_column('number_upload_batches', 'cli_range_id', "BIGINT UNSIGNED NULL DEFAULT NULL");

-- Users: allow soft-deleted accounts (Agent can delete his own users).
SET @has_users = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users');
SET @sql = IF(@has_users > 0,
  "ALTER TABLE `users` MODIFY COLUMN `status` ENUM('active','blocked','deleted') NOT NULL DEFAULT 'active'",
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Payment system: method types + custom fields, per-request payment
-- details, minimum withdrawal rules.
CALL sm_add_column('payment_methods', 'method_type', "ENUM('mobile_wallet','crypto','bank','other') NOT NULL DEFAULT 'other'");
CALL sm_add_column('payment_methods', 'fields', "TEXT NULL DEFAULT NULL");
CALL sm_add_column('user_payment_accounts', 'payment_details', "TEXT NULL DEFAULT NULL");
CALL sm_add_column('payment_requests', 'payment_details', "TEXT NULL DEFAULT NULL");
CALL sm_add_column('agent_payment_requests', 'payment_details', "TEXT NULL DEFAULT NULL");
CALL sm_add_column('agents', 'min_user_withdrawal', "DECIMAL(12,6) NOT NULL DEFAULT 0.000000");

DROP PROCEDURE IF EXISTS sm_add_column;
DROP PROCEDURE IF EXISTS sm_add_index;

-- ============================================================
-- PART 3: Standard payment methods (inserted once, never duplicated)
-- ============================================================

INSERT INTO payment_methods (name, status) VALUES
  ('Binance ID', 'active'),
  ('USDT TRC20', 'active'),
  ('bKash', 'active'),
  ('Nagad', 'active'),
  ('Bank Transfer', 'active')
ON DUPLICATE KEY UPDATE status = VALUES(status);

-- Give the standard methods their proper type so the right fields
-- (operator + mobile number, wallet address, bank details) appear.
UPDATE payment_methods SET method_type = 'crypto' WHERE name IN ('Binance ID', 'USDT TRC20') AND method_type = 'other';
UPDATE payment_methods SET method_type = 'mobile_wallet' WHERE name IN ('bKash', 'Nagad', 'Rocket') AND method_type = 'other';
UPDATE payment_methods SET method_type = 'bank' WHERE name = 'Bank Transfer' AND method_type = 'other';

INSERT INTO system_settings (setting_key, setting_value) VALUES
  ('min_agent_withdrawal', '0')
ON DUPLICATE KEY UPDATE setting_key = setting_key;
