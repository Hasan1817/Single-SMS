-- SMS MONSTER - Single database file (the ONLY database file you need)
-- SQLite edition: you never import this file by hand and there is no
-- separate database setup. The system creates its own database file
-- (storage/database.sqlite) and runs this schema automatically the
-- first time it starts. Every statement is safe to run again: existing
-- tables and data are kept, nothing is deleted or duplicated.
-- Contains NO demo numbers, NO fake OTP and NO default admin/password.
-- The first Super Admin is created on the first-run setup page.
-- Timestamps are UTC text ('YYYY-MM-DD HH:MM:SS'). Money columns use
-- NUMERIC and the application rounds money to 6 decimal places.

CREATE TABLE IF NOT EXISTS admins (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  email TEXT NOT NULL,
  username TEXT NULL DEFAULT NULL,
  password_hash TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','blocked')),
  theme_preference TEXT NOT NULL DEFAULT 'light' CHECK (theme_preference IN ('light','dark')),
  last_login_at TEXT NULL DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (email)
);

CREATE TABLE IF NOT EXISTS agents (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  email TEXT NOT NULL,
  password_hash TEXT NOT NULL,
  telegram_username TEXT NULL DEFAULT NULL,
  whatsapp_number TEXT NULL DEFAULT NULL,
  min_user_withdrawal NUMERIC NOT NULL DEFAULT 0,
  is_deleted INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','blocked')),
  theme_preference TEXT NOT NULL DEFAULT 'light' CHECK (theme_preference IN ('light','dark')),
  last_login_at TEXT NULL DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (email)
);
CREATE INDEX IF NOT EXISTS idx_agents_status ON agents (status);

CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  agent_id INTEGER NOT NULL REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  name TEXT NOT NULL,
  email TEXT NOT NULL,
  username TEXT NULL DEFAULT NULL,
  password_hash TEXT NULL DEFAULT NULL,
  telegram_username TEXT NULL DEFAULT NULL,
  whatsapp_number TEXT NULL DEFAULT NULL,
  login_key_hash TEXT NOT NULL,
  login_key_encrypted TEXT NOT NULL,
  login_key_fingerprint TEXT NULL DEFAULT NULL,
  otp_rate NUMERIC NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','blocked','deleted')),
  theme_preference TEXT NOT NULL DEFAULT 'light' CHECK (theme_preference IN ('light','dark')),
  last_login_at TEXT NULL DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (email),
  UNIQUE (username),
  UNIQUE (login_key_fingerprint)
);
CREATE INDEX IF NOT EXISTS idx_users_agent ON users (agent_id);
CREATE INDEX IF NOT EXISTS idx_users_status ON users (status);

CREATE TABLE IF NOT EXISTS providers (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  company_name TEXT NULL DEFAULT NULL,
  website TEXT NULL DEFAULT NULL,
  contact_email TEXT NULL DEFAULT NULL,
  api_base_url TEXT NOT NULL,
  integration_type TEXT NOT NULL DEFAULT 'REST_API' CHECK (integration_type IN ('REST_API','SMPP')),
  connection_status TEXT NOT NULL DEFAULT 'unknown' CHECK (connection_status IN ('unknown','connected','error')),
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','disabled')),
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_providers_status ON providers (status);

CREATE TABLE IF NOT EXISTS provider_credentials (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  provider_id INTEGER NOT NULL REFERENCES providers(id) ON DELETE CASCADE ON UPDATE CASCADE,
  api_key_encrypted TEXT NULL DEFAULT NULL,
  username TEXT NULL DEFAULT NULL,
  system_id TEXT NULL DEFAULT NULL,
  password_encrypted TEXT NULL DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (provider_id)
);

CREATE TABLE IF NOT EXISTS countries (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  iso_code TEXT NOT NULL,
  calling_code TEXT NOT NULL,
  national_format TEXT NULL DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','disabled')),
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (name),
  UNIQUE (iso_code)
);
CREATE INDEX IF NOT EXISTS idx_countries_status ON countries (status);

CREATE TABLE IF NOT EXISTS operators (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  country_id INTEGER NOT NULL REFERENCES countries(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  provider_id INTEGER NOT NULL REFERENCES providers(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  name TEXT NOT NULL,
  provider_rate NUMERIC NOT NULL DEFAULT 0,
  agent_rate NUMERIC NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','disabled')),
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (country_id, provider_id, name)
);
CREATE INDEX IF NOT EXISTS idx_operators_country ON operators (country_id);
CREATE INDEX IF NOT EXISTS idx_operators_provider ON operators (provider_id);
CREATE INDEX IF NOT EXISTS idx_operators_status ON operators (status);

CREATE TABLE IF NOT EXISTS rate_versions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  entity_type TEXT NOT NULL CHECK (entity_type IN ('user','operator')),
  entity_id INTEGER NOT NULL,
  provider_rate NUMERIC NULL DEFAULT NULL,
  agent_rate NUMERIC NULL DEFAULT NULL,
  user_rate NUMERIC NULL DEFAULT NULL,
  changed_by_role TEXT NOT NULL CHECK (changed_by_role IN ('admin','agent')),
  changed_by_id INTEGER NOT NULL,
  effective_from TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_rate_versions_entity ON rate_versions (entity_type, entity_id, effective_from);

CREATE TABLE IF NOT EXISTS number_upload_batches (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  admin_id INTEGER NOT NULL REFERENCES admins(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  country_id INTEGER NOT NULL REFERENCES countries(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  operator_id INTEGER NOT NULL REFERENCES operators(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  cli_range_id INTEGER NULL DEFAULT NULL,
  file_name TEXT NOT NULL,
  total_lines INTEGER NOT NULL DEFAULT 0,
  imported_count INTEGER NOT NULL DEFAULT 0,
  duplicate_count INTEGER NOT NULL DEFAULT 0,
  invalid_count INTEGER NOT NULL DEFAULT 0,
  failed_count INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_batches_operator ON number_upload_batches (operator_id);

CREATE TABLE IF NOT EXISTS numbers (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  provider_id INTEGER NOT NULL REFERENCES providers(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  country_id INTEGER NOT NULL REFERENCES countries(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  operator_id INTEGER NOT NULL REFERENCES operators(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  batch_id INTEGER NULL DEFAULT NULL REFERENCES number_upload_batches(id) ON DELETE SET NULL ON UPDATE CASCADE,
  cli_range_id INTEGER NULL DEFAULT NULL,
  phone_number TEXT NOT NULL,
  local_number TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'available' CHECK (status IN ('available','allocated','used','expired','released','disabled','archived')),
  last_used_at TEXT NULL DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (phone_number)
);
CREATE INDEX IF NOT EXISTS idx_numbers_alloc ON numbers (country_id, operator_id, status, updated_at);
CREATE INDEX IF NOT EXISTS idx_numbers_range ON numbers (cli_range_id, status);
CREATE INDEX IF NOT EXISTS idx_numbers_provider ON numbers (provider_id);
CREATE INDEX IF NOT EXISTS idx_numbers_batch ON numbers (batch_id);

CREATE TABLE IF NOT EXISTS number_allocations (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  number_id INTEGER NOT NULL REFERENCES numbers(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  agent_id INTEGER NOT NULL REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  number_format TEXT NOT NULL DEFAULT 'national' CHECK (number_format IN ('national','remove_plus')),
  allocated_at TEXT NOT NULL,
  expires_at TEXT NOT NULL,
  released_at TEXT NULL DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','expired','released')),
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_alloc_user ON number_allocations (user_id, id);
CREATE INDEX IF NOT EXISTS idx_alloc_number_period ON number_allocations (number_id, allocated_at, expires_at);
CREATE INDEX IF NOT EXISTS idx_alloc_active_expiry ON number_allocations (status, expires_at);

CREATE TABLE IF NOT EXISTS sms_messages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  smpp_account_id INTEGER NULL DEFAULT NULL,
  provider_id INTEGER NOT NULL REFERENCES providers(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  provider_message_id TEXT NULL DEFAULT NULL,
  message_hash TEXT NOT NULL,
  number_id INTEGER NULL DEFAULT NULL REFERENCES numbers(id) ON DELETE SET NULL ON UPDATE CASCADE,
  allocation_id INTEGER NULL DEFAULT NULL REFERENCES number_allocations(id) ON DELETE SET NULL ON UPDATE CASCADE,
  user_id INTEGER NULL DEFAULT NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  agent_id INTEGER NULL DEFAULT NULL REFERENCES agents(id) ON DELETE SET NULL ON UPDATE CASCADE,
  country_id INTEGER NULL DEFAULT NULL REFERENCES countries(id) ON DELETE SET NULL ON UPDATE CASCADE,
  operator_id INTEGER NULL DEFAULT NULL REFERENCES operators(id) ON DELETE SET NULL ON UPDATE CASCADE,
  phone_number TEXT NOT NULL,
  sender_id TEXT NULL DEFAULT NULL,
  message_body TEXT NOT NULL,
  extracted_otp TEXT NULL DEFAULT NULL,
  received_at TEXT NOT NULL,
  attribution_status TEXT NOT NULL DEFAULT 'unmatched' CHECK (attribution_status IN ('matched','quarantined','unmatched')),
  is_billed INTEGER NOT NULL DEFAULT 0,
  -- Danger SMS: received on a number no user had collected (or an unknown
  -- number). Shown only in the Admin Danger section; when the number is
  -- ours, danger_amount (the full provider rate) is credited to the
  -- Admin/platform balance only — no Agent or User share.
  is_danger INTEGER NOT NULL DEFAULT 0,
  danger_amount NUMERIC NULL DEFAULT NULL,
  danger_currency TEXT NULL DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (message_hash)
);
CREATE INDEX IF NOT EXISTS idx_sms_danger ON sms_messages (is_danger, id);
CREATE INDEX IF NOT EXISTS idx_sms_alloc_received ON sms_messages (allocation_id, received_at);
CREATE INDEX IF NOT EXISTS idx_sms_received ON sms_messages (received_at);
CREATE INDEX IF NOT EXISTS idx_sms_country_received ON sms_messages (country_id, received_at);
CREATE INDEX IF NOT EXISTS idx_sms_user ON sms_messages (user_id);
CREATE INDEX IF NOT EXISTS idx_sms_attribution ON sms_messages (attribution_status, is_billed);

CREATE TABLE IF NOT EXISTS provider_cdr (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  provider_id INTEGER NOT NULL REFERENCES providers(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  provider_record_id TEXT NULL DEFAULT NULL,
  phone_number TEXT NULL DEFAULT NULL,
  sender_id TEXT NULL DEFAULT NULL,
  message_body TEXT NULL DEFAULT NULL,
  received_at TEXT NULL DEFAULT NULL,
  cdr_status TEXT NULL DEFAULT NULL,
  raw_payload TEXT NULL DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (provider_id, provider_record_id)
);
CREATE INDEX IF NOT EXISTS idx_provider_cdr_received ON provider_cdr (received_at);

-- CLI Ranges: number prefix ranges created by Super Admin per country.
-- agent_rate = amount the platform pays the Agent for each billable SMS
-- received on a number in this range, in the range's currency.
CREATE TABLE IF NOT EXISTS cli_ranges (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  country_id INTEGER NOT NULL REFERENCES countries(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  prefix TEXT NOT NULL,
  currency_symbol TEXT NOT NULL DEFAULT '$',
  agent_rate NUMERIC NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','disabled')),
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_ranges_country ON cli_ranges (country_id);
CREATE INDEX IF NOT EXISTS idx_ranges_prefix ON cli_ranges (prefix);
CREATE INDEX IF NOT EXISTS idx_ranges_status ON cli_ranges (status);

-- Per-Agent user rate for each CLI Range: what the Agent pays his own
-- Users for each billable SMS in that range (same currency as the range).
CREATE TABLE IF NOT EXISTS agent_range_rates (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  agent_id INTEGER NOT NULL REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  cli_range_id INTEGER NOT NULL REFERENCES cli_ranges(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  user_rate NUMERIC NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (agent_id, cli_range_id)
);
CREATE INDEX IF NOT EXISTS idx_agent_range_rates_range ON agent_range_rates (cli_range_id);

-- Agent withdrawal requests to the platform (Super Admin approves/rejects).
CREATE TABLE IF NOT EXISTS agent_payment_requests (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  agent_id INTEGER NOT NULL REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  amount NUMERIC NOT NULL,
  currency_symbol TEXT NOT NULL DEFAULT '$',
  payment_method TEXT NOT NULL,
  account_details TEXT NOT NULL,
  payment_details TEXT NULL DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','rejected')),
  rejection_reason TEXT NULL DEFAULT NULL,
  transaction_reference TEXT NULL DEFAULT NULL,
  processed_at TEXT NULL DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_agent_payreq_agent_status ON agent_payment_requests (agent_id, status);
CREATE INDEX IF NOT EXISTS idx_agent_payreq_status ON agent_payment_requests (status, id);

CREATE TABLE IF NOT EXISTS billing_events (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  sms_message_id INTEGER NOT NULL REFERENCES sms_messages(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  provider_id INTEGER NOT NULL REFERENCES providers(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  operator_id INTEGER NOT NULL REFERENCES operators(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  number_id INTEGER NOT NULL REFERENCES numbers(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  agent_id INTEGER NOT NULL REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  provider_rate NUMERIC NOT NULL,
  agent_rate NUMERIC NOT NULL,
  user_rate NUMERIC NOT NULL,
  platform_margin NUMERIC NOT NULL,
  agent_margin NUMERIC NOT NULL,
  cli_range_id INTEGER NULL DEFAULT NULL REFERENCES cli_ranges(id) ON DELETE SET NULL ON UPDATE CASCADE,
  currency_symbol TEXT NULL DEFAULT NULL,
  billed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (sms_message_id)
);
CREATE INDEX IF NOT EXISTS idx_billing_agent_time ON billing_events (agent_id, billed_at);
CREATE INDEX IF NOT EXISTS idx_billing_user_time ON billing_events (user_id, billed_at);
CREATE INDEX IF NOT EXISTS idx_billing_operator ON billing_events (operator_id);
CREATE INDEX IF NOT EXISTS idx_billing_range ON billing_events (cli_range_id);

CREATE TABLE IF NOT EXISTS financial_ledger (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_type TEXT NOT NULL CHECK (account_type IN ('platform','agent','user')),
  account_id INTEGER NOT NULL DEFAULT 0,
  entry_type TEXT NOT NULL CHECK (entry_type IN ('credit','debit')),
  amount NUMERIC NOT NULL,
  reference_type TEXT NOT NULL,
  reference_id INTEGER NOT NULL,
  description TEXT NULL DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_ledger_account ON financial_ledger (account_type, account_id, created_at);
CREATE INDEX IF NOT EXISTS idx_ledger_reference ON financial_ledger (reference_type, reference_id);

CREATE TABLE IF NOT EXISTS user_balances (
  user_id INTEGER NOT NULL PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  total_earned NUMERIC NOT NULL DEFAULT 0,
  available_balance NUMERIC NOT NULL DEFAULT 0,
  pending_withdrawal NUMERIC NOT NULL DEFAULT 0,
  total_paid NUMERIC NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS payment_methods (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  method_type TEXT NOT NULL DEFAULT 'other' CHECK (method_type IN ('mobile_wallet','crypto','bank','other')),
  fields TEXT NULL DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','disabled')),
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (name)
);

-- Agent's own saved payout accounts (e.g. his bKash number or crypto wallet),
-- set from his own account and reused for withdrawals.
CREATE TABLE IF NOT EXISTS agent_payment_accounts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  agent_id INTEGER NOT NULL REFERENCES agents(id) ON DELETE CASCADE ON UPDATE CASCADE,
  payment_method_id INTEGER NOT NULL REFERENCES payment_methods(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  account_details TEXT NOT NULL,
  payment_details TEXT NULL DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_apa_agent ON agent_payment_accounts (agent_id);

-- Key/value system settings (e.g. minimum Agent withdrawal set by Admin).
CREATE TABLE IF NOT EXISTS system_settings (
  setting_key TEXT PRIMARY KEY,
  setting_value TEXT NULL DEFAULT NULL,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS user_payment_accounts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  payment_method_id INTEGER NOT NULL REFERENCES payment_methods(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  account_details TEXT NOT NULL,
  payment_details TEXT NULL DEFAULT NULL,
  is_verified INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_upa_user ON user_payment_accounts (user_id);

CREATE TABLE IF NOT EXISTS payment_requests (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  agent_id INTEGER NOT NULL REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  payment_account_id INTEGER NOT NULL REFERENCES user_payment_accounts(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  payment_details TEXT NULL DEFAULT NULL,
  billing_period TEXT NOT NULL,
  total_sms INTEGER NOT NULL DEFAULT 0,
  amount NUMERIC NOT NULL,
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','rejected')),
  rejection_reason TEXT NULL DEFAULT NULL,
  processed_at TEXT NULL DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_payreq_agent_status ON payment_requests (agent_id, status);
CREATE INDEX IF NOT EXISTS idx_payreq_user ON payment_requests (user_id, id);

CREATE TABLE IF NOT EXISTS payment_transactions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  payment_request_id INTEGER NOT NULL REFERENCES payment_requests(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  agent_id INTEGER NOT NULL REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  amount NUMERIC NOT NULL,
  transaction_reference TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_paytx_request ON payment_transactions (payment_request_id);

CREATE TABLE IF NOT EXISTS invoices (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  invoice_number TEXT NOT NULL,
  payment_request_id INTEGER NOT NULL REFERENCES payment_requests(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  agent_id INTEGER NOT NULL REFERENCES agents(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  billing_period TEXT NOT NULL,
  total_billable_sms INTEGER NOT NULL DEFAULT 0,
  total_amount NUMERIC NOT NULL,
  file_path TEXT NULL DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (invoice_number),
  UNIQUE (payment_request_id)
);
CREATE INDEX IF NOT EXISTS idx_invoices_user ON invoices (user_id);

CREATE TABLE IF NOT EXISTS notifications (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  recipient_role TEXT NOT NULL CHECK (recipient_role IN ('admin','agent','user')),
  recipient_id INTEGER NOT NULL,
  title TEXT NOT NULL,
  message TEXT NOT NULL,
  is_read INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_notif_recipient ON notifications (recipient_role, recipient_id, is_read, id);

CREATE TABLE IF NOT EXISTS audit_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  actor_role TEXT NOT NULL,
  actor_id INTEGER NOT NULL DEFAULT 0,
  action TEXT NOT NULL,
  ip_address TEXT NOT NULL DEFAULT '0.0.0.0',
  details TEXT NULL DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_audit_actor ON audit_logs (actor_role, actor_id, created_at);
CREATE INDEX IF NOT EXISTS idx_audit_created ON audit_logs (created_at);

CREATE TABLE IF NOT EXISTS email_otps (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  email TEXT NOT NULL,
  otp_hash TEXT NOT NULL,
  purpose TEXT NOT NULL DEFAULT 'bank_update',
  expires_at TEXT NOT NULL,
  used_at TEXT NULL DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_email_otps_user ON email_otps (user_id, purpose, used_at, expires_at);

CREATE TABLE IF NOT EXISTS login_attempts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ip_address TEXT NOT NULL,
  identifier TEXT NOT NULL,
  identifier_type TEXT NOT NULL CHECK (identifier_type IN ('user','agent','admin')),
  success INTEGER NOT NULL DEFAULT 0,
  attempted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_login_attempts_ip_ident ON login_attempts (ip_address, identifier, attempted_at);
CREATE INDEX IF NOT EXISTS idx_login_attempts_ident ON login_attempts (identifier, attempted_at);

CREATE TABLE IF NOT EXISTS key_reset_requests (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','rejected','completed')),
  requested_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processed_by_agent_id INTEGER NULL DEFAULT NULL REFERENCES agents(id) ON DELETE SET NULL ON UPDATE CASCADE,
  processed_at TEXT NULL DEFAULT NULL,
  note TEXT NULL DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_key_reset_user_status ON key_reset_requests (user_id, status);

-- Standard payment methods with their proper type, so the right fields
-- (operator + mobile number, wallet address, bank details) appear.
-- INSERT OR IGNORE: inserted once, never duplicated, and an Admin's
-- later changes (disable, custom fields) are never overwritten.
INSERT OR IGNORE INTO payment_methods (name, method_type, status) VALUES
  ('Binance ID', 'crypto', 'active'),
  ('USDT TRC20', 'crypto', 'active'),
  ('bKash', 'mobile_wallet', 'active'),
  ('Nagad', 'mobile_wallet', 'active'),
  ('Bank Transfer', 'bank', 'active');

-- SMPP connection accounts: the Super Admin creates a System ID
-- (username) + password here and gives the connection information to
-- the other company. The company binds to this system's SMPP server
-- (smpp/smpp_server.php) and forwards SMS received on the allocated
-- numbers; each SMS then enters the normal pipeline automatically
-- (user account / billing / Danger / Live Terminal).
CREATE TABLE IF NOT EXISTS smpp_accounts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  provider_id INTEGER NOT NULL REFERENCES providers(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  company_name TEXT NULL DEFAULT NULL,
  label TEXT NOT NULL,
  system_id TEXT NOT NULL,
  password_hash TEXT NOT NULL,
  password_encrypted TEXT NOT NULL,
  allowed_ip TEXT NULL DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','disabled')),
  last_bind_at TEXT NULL DEFAULT NULL,
  last_seen_at TEXT NULL DEFAULT NULL,
  total_messages INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (system_id)
);
CREATE INDEX IF NOT EXISTS idx_smpp_accounts_provider ON smpp_accounts (provider_id);
CREATE INDEX IF NOT EXISTS idx_smpp_accounts_status ON smpp_accounts (status);

-- One row per SMPP bind session (who connected, from where, how many
-- SMS they forwarded). Written by the SMPP server program.
CREATE TABLE IF NOT EXISTS smpp_connection_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  smpp_account_id INTEGER NULL DEFAULT NULL REFERENCES smpp_accounts(id) ON DELETE SET NULL ON UPDATE CASCADE,
  system_id TEXT NULL DEFAULT NULL,
  ip_address TEXT NOT NULL,
  bind_type TEXT NULL DEFAULT NULL,
  messages_received INTEGER NOT NULL DEFAULT 0,
  connected_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  disconnected_at TEXT NULL DEFAULT NULL
);
CREATE INDEX IF NOT EXISTS idx_smpp_logs_account ON smpp_connection_logs (smpp_account_id, id);

INSERT OR IGNORE INTO system_settings (setting_key, setting_value) VALUES
  ('min_agent_withdrawal', '0'),
  ('smpp_host', ''),
  ('smpp_port', '2775'),
  ('site_logo', ''),
  ('site_favicon', ''),
  ('site_name', '');

CREATE TABLE IF NOT EXISTS smpp_range_rates (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  smpp_account_id INTEGER NOT NULL REFERENCES smpp_accounts(id) ON DELETE CASCADE,
  cli_range_id INTEGER NOT NULL REFERENCES cli_ranges(id) ON DELETE CASCADE,
  rate NUMERIC NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (smpp_account_id, cli_range_id)
);

CREATE INDEX IF NOT EXISTS idx_numbers_range_reuse ON numbers (cli_range_id, status, last_used_at);
CREATE INDEX IF NOT EXISTS idx_numbers_country_reuse ON numbers (country_id, status, last_used_at);
CREATE INDEX IF NOT EXISTS idx_sms_user_id ON sms_messages (user_id, id);
CREATE INDEX IF NOT EXISTS idx_sms_terminal ON sms_messages (attribution_status, received_at, id);
