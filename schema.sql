-- MySQL schema for Moburst/AdPay with 150 real apps
-- Run: mysql -u root -p < schema.sql

SET NAMES utf8mb4;
SET sql_mode = 'STRICT_ALL_TABLES';

CREATE DATABASE IF NOT EXISTS adpay
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE adpay;

-- =========================
-- USERS
-- =========================
CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(50) NOT NULL,
  password VARCHAR(255) NOT NULL,
  withdraw_password VARCHAR(255) NOT NULL DEFAULT '',
  invitation_code VARCHAR(6) NOT NULL UNIQUE DEFAULT '',
  balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  ads_watched INT UNSIGNED NOT NULL DEFAULT 0,
  total_earned DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  referrals INT UNSIGNED NOT NULL DEFAULT 0,
  tier VARCHAR(50) NOT NULL DEFAULT 'Starter',
  joined DATE NOT NULL,
  status ENUM('active','suspended') NOT NULL DEFAULT 'active',
  role ENUM('user','admin') NOT NULL DEFAULT 'user',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =========================
-- ADS (apps) - 150 apps
-- =========================
CREATE TABLE ads (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  category VARCHAR(50) NOT NULL,
  value DECIMAL(12,2) NOT NULL,
  icon_emoji VARCHAR(16) NOT NULL DEFAULT '📱',
  icon_url VARCHAR(500) NULL,
  duration INT UNSIGNED NOT NULL DEFAULT 30,
  views INT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('active','paused') NOT NULL DEFAULT 'active',
  description TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =========================
-- TRANSACTIONS
-- =========================
CREATE TABLE transactions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  txn_code VARCHAR(20) NOT NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  type ENUM('earning','deposit','withdrawal') NOT NULL,
  amount_usd DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  original_currency VARCHAR(3) NULL,
  original_amount DECIMAL(12,2) NULL,
  method VARCHAR(120) NOT NULL,
  wallet_address VARCHAR(255) NULL,
  txn_datetime DATETIME NOT NULL,
  status ENUM('completed','pending','rejected') NOT NULL,
  `desc` TEXT NULL,
  INDEX idx_txn_user_datetime (user_id, txn_datetime),
  CONSTRAINT fk_txn_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =========================
-- AD VIEWS / HISTORY
-- =========================
CREATE TABLE ad_views (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  ad_id INT UNSIGNED NULL,
  view_day DATE NOT NULL,
  set_number TINYINT NOT NULL DEFAULT 1,
  app VARCHAR(160) NOT NULL,
  icon_emoji VARCHAR(16) NOT NULL DEFAULT '📱',
  icon_url VARCHAR(500) NULL,
  ad_title VARCHAR(200) NOT NULL,
  duration INT UNSIGNED NOT NULL,
  earned DECIMAL(12,2) NOT NULL,
  viewed_at DATETIME NOT NULL,
  status ENUM('completed','pending') NOT NULL DEFAULT 'completed',
  INDEX idx_adviews_user_viewed_at (user_id, viewed_at),
  UNIQUE KEY uq_adviews_daily (user_id, ad_id, view_day, set_number),
  CONSTRAINT fk_adviews_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_adviews_ad FOREIGN KEY (ad_id) REFERENCES ads(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =========================
-- NOTIFICATIONS
-- =========================
CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  icon VARCHAR(16) NOT NULL,
  title VARCHAR(200) NOT NULL,
  body TEXT NOT NULL,
  time_label VARCHAR(60) NOT NULL,
  unread TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  INDEX idx_notifications_user_unread (user_id, unread),
  CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =========================
-- IP LOGS
-- =========================
CREATE TABLE ip_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  user_id INT UNSIGNED NULL,
  user_name VARCHAR(120),
  action VARCHAR(50) NOT NULL,
  endpoint VARCHAR(100),
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ip_user_time (user_id, created_at),
  INDEX idx_ip_action_time (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =========================
-- COUNTERS
-- =========================
CREATE TABLE app_counters (
  name VARCHAR(50) NOT NULL PRIMARY KEY,
  value BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO app_counters (name, value) VALUES ('txn_seq', 7) ON DUPLICATE KEY UPDATE value = value;