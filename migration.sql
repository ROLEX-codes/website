-- Moburst Admin Fixes Migration SQL
-- Run: mysql -u root -p adpay < migration.sql

USE adpay;

-- 1. Add wallet_address column to transactions (if not exists)
ALTER TABLE transactions 
ADD COLUMN IF NOT EXISTS wallet_address VARCHAR(255) NULL AFTER method,
ADD INDEX IF NOT EXISTS idx_wallet (wallet_address);

-- 2. Migrate legacy wallet addresses from desc field (Withdrawals only)
UPDATE transactions 
SET wallet_address = TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(`desc`, ' - ', -1), ' - ', -1))
WHERE wallet_address IS NULL 
  AND type = 'withdrawal' 
  AND `desc` LIKE '% - % - %'
  AND LENGTH(TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(`desc`, ' - ', -1), ' - ', -1))) > 5;

-- Verify migration
SELECT 
  txn_code, 
  method, 
  wallet_address, 
  `desc` 
FROM transactions 
WHERE type = 'withdrawal' 
LIMIT 10;

-- Optional: Add index for faster queries
CREATE INDEX IF NOT EXISTS idx_txn_wallet_user ON transactions (type, wallet_address, user_id);

-- Migration complete! Check TODO.md for testing steps.

-- Test reset uploads query (manual, replace USER_ID):
-- DELETE FROM ad_views WHERE user_id = USER_ID AND view_day = CURDATE();
-- SELECT COUNT(*) FROM ad_views WHERE user_id = USER_ID AND view_day = CURDATE();
