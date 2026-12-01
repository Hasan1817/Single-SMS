-- SMS MONSTER — production seed (minimal). Safe to run more than once.
-- Contains NO demo numbers, NO fake OTP, and NO default admin account/password.
-- Create the first Super Admin manually — see database/seeders/README.md.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

INSERT INTO payment_methods (name, status) VALUES
  ('Binance ID', 'active'),
  ('USDT TRC20', 'active'),
  ('bKash', 'active'),
  ('Nagad', 'active'),
  ('Bank Transfer', 'active')
ON DUPLICATE KEY UPDATE status = VALUES(status);
