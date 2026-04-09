<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);
ob_start();

header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('UTC');
session_start();

function api_log(string $action, array $data): void {
  $msg = "API[{$action}] " . date('Y-m-d H:i:s') . " IP:" . getRealIP() . " SID:" . session_id() . " " . json_encode($data);
  error_log($msg);
}

function json_out(array $payload, int $code = 200): void {
  ob_end_clean();
  http_response_code($code);
  echo json_encode($payload, JSON_UNESCAPED_UNICODE);
  exit;
}

function fail(string $message, int $code = 400): void {
  json_out(['ok' => false, 'error' => $message], $code);
}

function read_input(): array {
  $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
  if (stripos($contentType, 'application/json') !== false) {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true);
    return is_array($data) ? $data : [];
  }
  return $_POST;
}

function getRealIP(): string {
  $ipkeys = [
    'HTTP_CLIENT_IP',
    'HTTP_X_FORWARDED_FOR',
    'HTTP_X_FORWARDED',
    'HTTP_X_CLUSTER_CLIENT_IP',
    'HTTP_FORWARDED_FOR',
    'HTTP_FORWARDED',
    'REMOTE_ADDR'
  ];
  foreach ($ipkeys as $key) {
    if (array_key_exists($key, $_SERVER)) {
      $ips = explode(',', $_SERVER[$key]);
      foreach ($ips as $ip) {
        $ip = trim($ip);
        // Prefer public IPs; accept any valid IP including private ranges
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
          return $ip; // public IP found — use it
        }
      }
    }
  }
  // Fall back to REMOTE_ADDR (may be private/NAT IP — still show it)
  $fallback = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
  return filter_var($fallback, FILTER_VALIDATE_IP) ? $fallback : '0.0.0.0';
}

function logIP(int $userId, string $userName, string $action, string $endpoint = ''): void {
  try {
    $ip = getRealIP();
    $stmt = pdo()->prepare('INSERT INTO ip_logs (ip, user_id, user_name, action, endpoint) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$ip, $userId, substr($userName, 0, 120), $action, $endpoint]);
    // Update last_ip on the user record for real-time display
    if ($userId > 0) {
      pdo()->prepare("UPDATE users SET last_ip=? WHERE id=?")->execute([$ip, $userId]);
    }
  } catch (PDOException $e) {
    // Silent if table missing
  }
}

/** Special app commission rate by tier (higher than regular) */
function special_commission_rate_for_tier(string $tier): float {
  switch ($tier) {
    case 'Regular':    return 0.04;
    case 'Pro Earner': return 0.05;
    case 'Premium':    return 0.06;
    case 'Starter':
    default:           return 0.03;
  }
}

$DB_HOST = getenv('DB_HOST') ?: 'localhost';
$DB_NAME = getenv('DB_NAME') ?: 'adpay';
$DB_USER = getenv('DB_USER') ?: 'root';
$DB_PASS = getenv('DB_PASS') ?: '';

function pdo(): PDO {
  static $pdo = null;
  if ($pdo instanceof PDO) return $pdo;

  global $DB_HOST, $DB_NAME, $DB_USER, $DB_PASS;
  try {
    $dsn = "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4";
    $pdo = new PDO($dsn, $DB_USER, $DB_PASS, [
      PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
  } catch (PDOException $e) {
    // Database might not exist yet, try without dbname
    $dsn = "mysql:host={$DB_HOST};charset=utf8mb4";
    $pdo = new PDO($dsn, $DB_USER, $DB_PASS, [
      PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    // Create database
    $pdo->exec("CREATE DATABASE IF NOT EXISTS {$DB_NAME} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE {$DB_NAME}");
  }
  return $pdo;
}

function generateInvitationCode(): string {
  $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
  do {
    $code = substr(str_shuffle($chars), 0, 6);
    $stmt = pdo()->prepare("SELECT id FROM users WHERE invitation_code = ?");
    $stmt->execute([$code]);
  } while ($stmt->fetch());
  return $code;
}

function require_login(): int {
  if (!isset($_SESSION['user_id'])) fail('Not authenticated', 401);
  $uid = (int)$_SESSION['user_id'];
  // Keep last_ip current on every authenticated request
  try {
    $ip = getRealIP();
    pdo()->prepare("UPDATE users SET last_ip=? WHERE id=?")->execute([$ip, $uid]);
  } catch (Throwable $e) {}
  return $uid;
}

function get_user_by_id(int $userId): ?array {
  $stmt = pdo()->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
  $stmt->execute([$userId]);
  $row = $stmt->fetch();
  return $row ?: null;
}

function require_admin(): void {
  $userId = require_login();
  $u = get_user_by_id($userId);
  if (!$u || ($u['role'] ?? '') !== 'admin') fail('Forbidden', 403);
  logIP($userId, $u['name'], 'admin', ($_GET['action'] ?? 'panel'));
}

function format_dt_short(DateTime $dt): string {
  return $dt->format('Y-m-d H:i');
}

function next_txn_code(PDO $pdo): string {
  $seqStmt = $pdo->prepare("INSERT INTO app_counters (name, value) VALUES ('txn_seq', 1) ON DUPLICATE KEY UPDATE value = LAST_INSERT_ID(value + 1)");
  $seqStmt->execute();
  $seq = $pdo->lastInsertId();
  if ($seq == 0) {
    $seqStmt = $pdo->prepare("SELECT value FROM app_counters WHERE name='txn_seq' FOR UPDATE");
    $seqStmt->execute();
    $row = $seqStmt->fetch();
    $seq = $row ? (int)$row['value'] + 1 : 1;
    $pdo->prepare("UPDATE app_counters SET value=? WHERE name='txn_seq'")->execute([$seq]);
  }
  return 'TXN' . str_pad((string)$seq, 3, '0', STR_PAD_LEFT);
}

function insert_notification(int $userId, string $icon, string $title, string $body, string $timeLabel = 'Just now'): void {
  $now  = new DateTime('now', new DateTimeZone('UTC'));
  $pdo = pdo();
  $stmt = $pdo->prepare("
    INSERT INTO notifications(user_id, icon, title, body, time_label, unread, created_at)
    VALUES(?, ?, ?, ?, ?, 1, ?)
  ");
  $stmt->execute([$userId, $icon, $title, $body, $timeLabel, $now->format('Y-m-d H:i:s')]);
}

/**
 * Adds catalog apps from ads_extra_seed.php (ids 11–110) when missing.
 * Safe to call on every request; also invoked when admin opens Manage Apps.
 */
function ensure_extra_ads_seeded(PDO $pdo): void {
  $extraPath = __DIR__ . DIRECTORY_SEPARATOR . 'ads_extra_seed.php';
  if (!is_file($extraPath)) {
    return;
  }
  $extraAds = require $extraPath;
  if (!is_array($extraAds) || $extraAds === []) {
    return;
  }
  // Build blocklist of permanently deleted IDs
  $deletedIds = [];
  try {
    $deletedIds = array_flip(array_map('intval',
      $pdo->query('SELECT ad_id FROM deleted_ads')->fetchAll(PDO::FETCH_COLUMN)
    ));
  } catch (Throwable $e) {}

  $chk   = $pdo->prepare('SELECT 1 FROM ads WHERE id = ? LIMIT 1');
  $insEx = $pdo->prepare('INSERT INTO ads(id, name, category, value, icon_emoji, icon_url, duration, views, status, description) VALUES(?,?,?,?,?,?,?,?,?,?)');
  foreach ($extraAds as $row) {
    if (!is_array($row) || count($row) < 10) {
      continue;
    }
    $rowId = (int)$row[0];
    if (isset($deletedIds[$rowId])) {
      continue; // permanently deleted by admin — never re-insert
    }
    try {
      $chk->execute([$rowId]);
      if ($chk->fetch()) {
        continue;
      }
      $insEx->execute($row);
    } catch (Throwable $e) {
      error_log('ensure_extra_ads_seeded id ' . $rowId . ': ' . $e->getMessage());
    }
  }
}

function create_tables_if_not_exist(): void {
  $pdo = pdo();
  
  // Users table
  $pdo->exec("CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    phone VARCHAR(50) NOT NULL,
    password VARCHAR(255) NOT NULL,
    withdraw_password VARCHAR(255) NOT NULL DEFAULT '',
    invitation_code VARCHAR(6) NOT NULL UNIQUE DEFAULT '',
    balance DECIMAL(12,2) NOT NULL DEFAULT 10.00,
    ads_watched INT UNSIGNED NOT NULL DEFAULT 0,
    total_earned DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    referrals INT UNSIGNED NOT NULL DEFAULT 0,
    tier VARCHAR(50) NOT NULL DEFAULT 'Starter',
    joined DATE NOT NULL,
    status ENUM('active','suspended') NOT NULL DEFAULT 'active',
    role ENUM('user','admin') NOT NULL DEFAULT 'user',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  
  // Ads table
  $pdo->exec("CREATE TABLE IF NOT EXISTS ads (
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
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  
  // Transactions table
  $pdo->exec("CREATE TABLE IF NOT EXISTS transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    txn_code VARCHAR(20) NOT NULL UNIQUE,
    user_id INT UNSIGNED NOT NULL,
    type ENUM('earning','deposit','withdrawal') NOT NULL,
    amount_usd DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    app_value DECIMAL(12,2) NULL,
    method VARCHAR(120) NOT NULL,
    wallet_address VARCHAR(255) NULL,
    txn_datetime DATETIME NOT NULL,
    status ENUM('completed','pending','rejected') NOT NULL,
    `desc` TEXT NULL,
    INDEX idx_txn_user_datetime (user_id, txn_datetime),
    INDEX idx_txn_code (txn_code)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  // Migration: add app_value column if not present
  try { $pdo->exec("ALTER TABLE transactions ADD COLUMN app_value DECIMAL(12,2) NULL AFTER amount_usd"); } catch (Throwable $e) { /* already exists */ }
  // Backfill: for pending earning rows where app_value is NULL, we can't recover the exact
  // app value, but we can mark them so the CASE fallback in pendingBalance queries works.
  // For completed rows with NULL app_value, leave as-is (not shown in pending calc).
  try {
    // If there are pending transactions with NULL app_value, set a flag so at least amount_usd is used
    // (amount_usd = commission, so this is a lower-bound — real fix is new uploads always set app_value)
    $pdo->exec("UPDATE transactions SET app_value = amount_usd WHERE type='earning' AND status='pending' AND app_value IS NULL");
  } catch (Throwable $e) { /* ignore */ }
  
  // Ad views table
  $pdo->exec("CREATE TABLE IF NOT EXISTS ad_views (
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
    UNIQUE KEY uq_adviews_daily (user_id, ad_id, view_day, set_number)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  // Notifications table (must exist before using transactions)
  $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    icon VARCHAR(16) NOT NULL,
    title VARCHAR(200) NOT NULL,
    body TEXT NOT NULL,
    time_label VARCHAR(60) NOT NULL,
    unread TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    INDEX idx_notifications_user_unread (user_id, unread)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  // App counters table (used by next_txn_code; must not be created inside txns)
  $pdo->exec("CREATE TABLE IF NOT EXISTS app_counters (
    name VARCHAR(50) NOT NULL PRIMARY KEY,
    value BIGINT UNSIGNED NOT NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  
  // IP Logs table
  $pdo->exec("CREATE TABLE IF NOT EXISTS ip_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    user_id INT UNSIGNED NULL,
    user_name VARCHAR(120),
    action VARCHAR(50) NOT NULL,
    endpoint VARCHAR(100),
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ip_user_time (user_id, created_at),
    INDEX idx_ip_action_time (action, created_at)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  // App Settings table
  $pdo->exec("CREATE TABLE IF NOT EXISTS app_settings (
    `key` VARCHAR(100) NOT NULL PRIMARY KEY,
    `value` TEXT NOT NULL DEFAULT ''
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  // Special Apps table (admin-defined apps for consecutive order injection)
  $pdo->exec("CREATE TABLE IF NOT EXISTS special_apps (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    icon_emoji VARCHAR(16) NOT NULL DEFAULT '⭐',
    icon_url VARCHAR(500) NULL,
    value DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  // User Consecutive Orders — supports dual special apps
  $pdo->exec("CREATE TABLE IF NOT EXISTS user_consecutive_orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL UNIQUE,
    special_app_id INT UNSIGNED NOT NULL,
    special_app_id2 INT UNSIGNED NULL,
    position INT UNSIGNED NOT NULL DEFAULT 1,
    set_number TINYINT NOT NULL DEFAULT 1,
    second_delivered TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_co_user (user_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  // Add second special app column if table already exists (migration)
  try {
    $pdo->exec("ALTER TABLE user_consecutive_orders ADD COLUMN special_app_id2 INT UNSIGNED NULL AFTER special_app_id");
  } catch (Throwable $e) { /* already exists */ }
  try {
    $pdo->exec("ALTER TABLE user_consecutive_orders ADD COLUMN second_delivered TINYINT(1) NOT NULL DEFAULT 0 AFTER set_number");
  } catch (Throwable $e) { /* already exists */ }

  // Add daily_profit column to users (reset at midnight per user timezone)
  try {
    $pdo->exec("ALTER TABLE users ADD COLUMN daily_profit DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER total_earned");
  } catch (Throwable $e) { /* already exists */ }

  // Add last_ip and today_uploads columns to users for real-time display
  try {
    $pdo->exec("ALTER TABLE users ADD COLUMN last_ip VARCHAR(45) NULL AFTER daily_profit");
  } catch (Throwable $e) { /* already exists */ }
  try {
    $pdo->exec("ALTER TABLE users ADD COLUMN today_uploads INT UNSIGNED NOT NULL DEFAULT 0 AFTER last_ip");
  } catch (Throwable $e) { /* already exists */ }

  // Persistent per-set upload counters — only reset by admin Reset Uploads, never by date
  try {
    $pdo->exec("ALTER TABLE users ADD COLUMN set1_uploads INT UNSIGNED NOT NULL DEFAULT 0 AFTER today_uploads");
  } catch (Throwable $e) { /* already exists */ }
  try {
    $pdo->exec("ALTER TABLE users ADD COLUMN set2_uploads INT UNSIGNED NOT NULL DEFAULT 0 AFTER set1_uploads");
  } catch (Throwable $e) { /* already exists */ }

  // Referral tracking — who referred this user
  try {
    $pdo->exec("ALTER TABLE users ADD COLUMN referred_by INT UNSIGNED NULL AFTER set2_uploads");
  } catch (Throwable $e) { /* already exists */ }

  // Credit score — starts at 100 for all users
  try {
    $pdo->exec("ALTER TABLE users ADD COLUMN credit_score TINYINT UNSIGNED NOT NULL DEFAULT 100 AFTER referred_by");
  } catch (Throwable $e) { /* already exists */ }
  // Backfill existing users who have NULL or 0
  try {
    $pdo->exec("UPDATE users SET credit_score = 100 WHERE credit_score IS NULL OR credit_score = 0");
  } catch (Throwable $e) { /* ignore */ }
  
  // Check if we need to seed default data
  $userCount = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
  
  if ($userCount === 0) {
    // Insert default admin user
    $adminCode = generateInvitationCode();
    $joined = gmdate('Y-m-d');
    $pdo->prepare("
      INSERT INTO users(id, name, email, phone, password, withdraw_password, invitation_code, balance, ads_watched, total_earned, referrals, tier, joined, status, role)
      VALUES(99, 'Admin', 'admin@adpay.com', '+1-800-000-0000', '12345678', '000000', ?, 1000, 0, 0, 0, 'Admin', ?, 'active', 'admin')
    ")->execute([$adminCode, $joined]);
    
    // Insert demo users with starting balance
    $demoUsers = [
      [1, 'Ashley Kim', 'ashley@example.com', '+1-512-345-6789', 'password', 'pin123', 'ASH001', 500.00, 0, 0, 0, 'Starter', '2025-01-15', 'active', 'user'],
      [2, 'Daniel Morris', 'daniel@example.com', '+1-312-456-7890', 'password', 'pin123', 'DAN002', 500.00, 0, 0, 0, 'Starter', '2025-02-20', 'active', 'user'],
      [3, 'Marcus Torres', 'marcus@example.com', '+1-213-678-9012', 'password', 'pin123', 'MAR004', 500.00, 0, 0, 0, 'Premium', '2024-12-10', 'active', 'user']
    ];
    
    $ins = $pdo->prepare("
      INSERT INTO users(id, name, email, phone, password, withdraw_password, invitation_code, balance, ads_watched, total_earned, referrals, tier, joined, status, role)
      VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
    ");
    foreach ($demoUsers as $u) {
      $ins->execute($u);
    }
  }
  
  // Seed ads if empty
  $adCount = (int)$pdo->query("SELECT COUNT(*) FROM ads")->fetchColumn();
  if ($adCount === 0) {
    $ads = [
      [1, 'TikTok', 'Social Media', 25.00, '🎵', 'https://cdn.simpleicons.org/tiktok/010101', 30, 0, 'active', 'Short-form video entertainment platform'],
      [2, 'Instagram', 'Social Media', 23.50, '📸', 'https://cdn.simpleicons.org/instagram/E4405F', 30, 0, 'active', 'Photo and video sharing social network'],
      [3, 'YouTube', 'Video', 28.00, '▶️', 'https://cdn.simpleicons.org/youtube/FF0000', 30, 0, 'active', 'Video sharing platform'],
      [4, 'Netflix', 'Video', 26.00, '🎬', 'https://cdn.simpleicons.org/netflix/E50914', 30, 0, 'active', 'Movies and TV shows streaming'],
      [5, 'Spotify', 'Music', 24.50, '🎵', 'https://cdn.simpleicons.org/spotify/1DB954', 30, 0, 'active', 'Music streaming platform'],
      [6, 'Amazon', 'Shopping', 27.00, '📦', 'https://cdn.simpleicons.org/amazon/FF9900', 30, 0, 'active', 'Online shopping marketplace'],
      [7, 'DoorDash', 'Food', 25.00, '🚪', 'https://cdn.simpleicons.org/doordash/FF3008', 30, 0, 'active', 'Food delivery service'],
      [8, 'Robinhood', 'Finance', 26.00, '🐓', 'https://cdn.simpleicons.org/robinhood/00C805', 30, 0, 'active', 'Commission-free investing'],
      [9, 'Duolingo', 'Education', 22.00, '🦉', 'https://cdn.simpleicons.org/duolingo/58CC71', 30, 0, 'active', 'Language learning platform'],
      [10, 'WhatsApp', 'Social Media', 24.00, '💬', 'https://cdn.simpleicons.org/whatsapp/25D366', 30, 0, 'active', 'Messaging app']
    ];
    
    $ins = $pdo->prepare("
      INSERT INTO ads(id, name, category, value, icon_emoji, icon_url, duration, views, status, description)
      VALUES(?,?,?,?,?,?,?,?,?,?)
    ");
    foreach ($ads as $ad) {
      $ins->execute($ad);
    }
  }

  // Track permanently-deleted ad IDs so the seeder never re-inserts them
  try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS deleted_ads (
      ad_id INT UNSIGNED NOT NULL PRIMARY KEY
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  } catch (Throwable $e) {}

  // Extended catalog: 100 additional apps (ids 11–110), values $19–$45, Simple Icons CDN
  ensure_extra_ads_seeded($pdo);
}

/** @return 'Starter'|'Regular'|'Pro Earner'|'Premium'|null */
function canonical_user_tier(?string $tier): ?string {
  $t = trim((string)($tier ?? ''));
  if ($t === '') {
    return null;
  }
  $lower = strtolower($t);
  $map = [
    'starter' => 'Starter',
    'regular' => 'Regular',
    'pro earner' => 'Pro Earner',
    'proearner' => 'Pro Earner',
    'premium' => 'Premium',
  ];
  if (isset($map[$lower])) {
    return $map[$lower];
  }
  foreach (['Starter', 'Regular', 'Pro Earner', 'Premium'] as $c) {
    if (strcasecmp($t, $c) === 0) {
      return $c;
    }
  }
  return null;
}

function normalize_user_tier(?string $tier): string {
  return canonical_user_tier($tier) ?? 'Starter';
}

function commission_rate_for_tier(string $tierCanonical): float {
  switch ($tierCanonical) {
    case 'Regular':
      return 0.015;
    case 'Pro Earner':
    case 'Premium':
      return 0.02;
    case 'Starter':
    default:
      return 0.01;
  }
}

function max_uploads_for_tier(string $tierCanonical): int {
  return $tierCanonical === 'Premium' ? 45 : 40;
}

function format_user_for_ui(array $u): array {
  return [
    'id'              => (int)$u['id'],
    'name'            => $u['name'],
    'email'           => $u['email'],
    'phone'           => $u['phone'] ?? '',
    'invitation_code' => $u['invitation_code'] ?? '',
    'withdraw_password' => $u['withdraw_password'] ?? '',
    'balance'         => (float)($u['balance'] ?? 0),
    'adsWatched'      => (int)($u['ads_watched'] ?? 0),
    'totalEarned'     => (float)($u['total_earned'] ?? 0),
    'dailyProfit'     => (float)($u['daily_profit'] ?? 0),
    'referrals'       => (int)($u['referrals'] ?? 0),
    'tier'            => normalize_user_tier($u['tier'] ?? 'Starter'),
    'joined'          => $u['joined'] ?? '',
    'status'          => $u['status'] ?? 'active',
    'role'            => $u['role'] ?? 'user',
    'lastIp'          => $u['last_ip'] ?? '',
    'todayUploads'    => (int)($u['today_uploads'] ?? 0),
    'set1Uploads'     => (int)($u['set1_uploads'] ?? 0),
    'set2Uploads'     => (int)($u['set2_uploads'] ?? 0),
    'creditScore'     => (int)($u['credit_score'] ?? 100),
  ];
}

/**
 * Compute today's profit directly from ad_views + referral transactions.
 * Uses the server's UTC date — immune to client-side timer failures.
 */
function get_today_profit(int $userId): float {
  $today = gmdate('Y-m-d');
  // Sum all completed ad_view earnings recorded today (UTC)
  $stmt = pdo()->prepare(
    "SELECT COALESCE(SUM(earned), 0) FROM ad_views
     WHERE user_id = ? AND view_day = ? AND status = 'completed'"
  );
  $stmt->execute([$userId, $today]);
  $adProfit = (float)$stmt->fetchColumn();

  // Also include referral bonuses credited today
  $stmt2 = pdo()->prepare(
    "SELECT COALESCE(SUM(amount_usd), 0) FROM transactions
     WHERE user_id = ? AND type = 'earning' AND method = 'Referral Bonus'
       AND status = 'completed' AND DATE(txn_datetime) = ?"
  );
  $stmt2->execute([$userId, $today]);
  $refProfit = (float)$stmt2->fetchColumn();

  return round($adProfit + $refProfit, 2);
}

function format_txn_for_ui(array $t): array {
  $dt = new DateTime($t['txn_datetime'], new DateTimeZone('UTC'));
  return [
    'id'       => $t['txn_code'],
    'userId'   => (int)$t['user_id'],
    'type'     => $t['type'],
    'amount'   => (float)$t['amount_usd'],
    'appValue' => isset($t['app_value']) && $t['app_value'] !== null ? (float)$t['app_value'] : null,
    'method'   => $t['method'],
    'date'     => format_dt_short($dt),
    'status'   => $t['status'],
    'desc'     => $t['desc'],
  ];
}

// Create tables and seed data
try {
  create_tables_if_not_exist();
} catch (Throwable $e) {
  error_log('create_tables_if_not_exist failed: ' . $e->getMessage());
}

$action = (string)($_GET['action'] ?? '');
$input  = read_input();

try {
  switch ($action) {

    case 'register': {
      $username = trim((string)($input['username'] ?? ''));
      $email = trim((string)($input['email'] ?? ''));
      $phone = trim((string)($input['phone'] ?? ''));
      $password = (string)($input['password'] ?? '');
      $confirm_password = (string)($input['confirm_password'] ?? '');
      $withdraw_password = (string)($input['withdraw_password'] ?? '');
      $confirm_withdraw_password = (string)($input['confirm_withdraw_password'] ?? '');

      if ($username === '' || $phone === '' || $password === '') {
        fail('Please fill in all required fields');
      }
      if (mb_strlen($password) < 4) {
        fail('Password must be at least 4 characters');
      }
      if ($password !== $confirm_password) {
        fail('Passwords do not match');
      }
      if ($withdraw_password !== $confirm_withdraw_password) {
        fail('Withdraw passwords do not match');
      }
      if (mb_strlen($withdraw_password) < 4) {
        fail('Withdraw password must be at least 4 characters');
      }
      if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fail('Valid email is required');
      }

      $stmt = pdo()->prepare("SELECT id FROM users WHERE name = ? OR email = ? OR phone = ? LIMIT 1");
      $stmt->execute([$username, $email, $phone]);
      if ($stmt->fetch()) {
        fail('Username, email, or phone already registered');
      }

      // Validate invitation/referral code if provided
      $ref_code = strtoupper(trim((string)($input['invitation_code'] ?? '')));
      $referrerId = null;
      if ($ref_code !== '') {
        $refStmt = pdo()->prepare("SELECT id FROM users WHERE invitation_code = ? AND role != 'admin' LIMIT 1");
        $refStmt->execute([$ref_code]);
        $refUser = $refStmt->fetch();
        if (!$refUser) {
          fail('Invalid invitation code. Please check and try again.');
        }
        $referrerId = (int)$refUser['id'];
      }

      $user_code = generateInvitationCode();
      $joined = gmdate('Y-m-d');
      
      $ins = pdo()->prepare("
        INSERT INTO users(name, email, phone, password, withdraw_password, invitation_code, 
        balance, ads_watched, total_earned, referrals, tier, joined, status, role, referred_by, credit_score)
        VALUES(?, ?, ?, ?, ?, ?, 10.00, 0, 0.00, 0, 'Starter', ?, 'active', 'user', ?, 100)
      ");
      $ins->execute([$username, $email, $phone, $password, $withdraw_password, $user_code, $joined, $referrerId]);

      $userId = (int)pdo()->lastInsertId();

      // Increment referrer's referral count
      if ($referrerId) {
        pdo()->prepare("UPDATE users SET referrals = referrals + 1 WHERE id = ?")->execute([$referrerId]);
        insert_notification($referrerId, '👥', 'New Referral!',
          "{$username} joined using your invitation code.", 'Just now');
      }

      logIP($userId, $username, 'register');
      $_SESSION['user_id'] = $userId;

      $u = get_user_by_id($userId);
      json_out(['ok' => true, 'user' => $u ? format_user_for_ui($u) : null]);
      break;
    }

    case 'login': {
      $usernameOrEmail = trim((string)($input['username'] ?? ''));
      $pass = (string)($input['password'] ?? '');
    
      if ($usernameOrEmail === '' || $pass === '') {
        fail('Please enter username and password');
      }

      // Admin login
      if ($usernameOrEmail === 'Admin' && $pass === '12345678') {
        $_SESSION['user_id'] = 99;
        $adminUser = get_user_by_id(99);
        if (!$adminUser) {
          $joined = gmdate('Y-m-d');
          $code = generateInvitationCode();
          pdo()->prepare("
            INSERT INTO users(id, name, email, phone, password, withdraw_password, invitation_code, balance, ads_watched, total_earned, referrals, tier, joined, status, role)
            VALUES(99, 'Admin', 'admin@adpay.com', '+1-800-000-0000', '12345678', '000000', ?, 1000, 0, 0, 0, 'Admin', ?, 'active', 'admin')
          ")->execute([$code, $joined]);
          $adminUser = get_user_by_id(99);
        }
        logIP(99, 'Admin', 'admin_login');
        json_out(['ok' => true, 'user' => format_user_for_ui($adminUser)]);
        return;
      }

      // Regular user login
      $stmt = pdo()->prepare("SELECT * FROM users WHERE name = ? OR email = ? OR phone = ? LIMIT 1");
      $stmt->execute([$usernameOrEmail, $usernameOrEmail, $usernameOrEmail]);
      $u = $stmt->fetch();
      
      if (!$u) {
        fail('Invalid username/email or password');
      }
      
      if ((string)$u['password'] !== $pass) {
        fail('Invalid username/email or password');
      }
      
      if ($u['status'] === 'suspended') {
        fail('Account suspended. Contact support.', 403);
      }

      $_SESSION['user_id'] = (int)$u['id'];
      logIP((int)$u['id'], $u['name'], 'login');

      json_out(['ok' => true, 'user' => format_user_for_ui($u)]);
      break;
    }

    case 'demo_login': {
      $type = (string)($input['type'] ?? 'user');
      if ($type === 'admin') {
        $_SESSION['user_id'] = 99;
        $adminUser = get_user_by_id(99);
        json_out(['ok' => true, 'user' => $adminUser ? format_user_for_ui($adminUser) : null]);
      } else {
        $stmt = pdo()->query("SELECT * FROM users WHERE role='user' AND status='active' ORDER BY id ASC LIMIT 1");
        $u = $stmt->fetch();
        if (!$u) fail('No demo user found', 404);
        $_SESSION['user_id'] = (int)$u['id'];
        logIP((int)$u['id'], $u['name'], 'demo_user_login');
        json_out(['ok' => true, 'user' => format_user_for_ui($u)]);
      }
      break;
    }

    case 'logout': {
      session_destroy();
      json_out(['ok' => true]);
      break;
    }

    case 'get_profile': {
      $userId = require_login();
      $u = get_user_by_id($userId);
      if (!$u) fail('User not found', 404);
      $userForUi = format_user_for_ui($u);
      $userForUi['dailyProfit'] = get_today_profit($userId);
      json_out(['ok' => true, 'user' => $userForUi]);
      break;
    }

    case 'get_dashboard': {
      $userId = require_login();
      $u = get_user_by_id($userId);
      if (!$u) fail('User not found', 404);

      $today = gmdate('Y-m-d');
      $currentSet = (int)($input['set'] ?? 1);
      if ($currentSet !== 1 && $currentSet !== 2) $currentSet = 1;
      
      $tier = normalize_user_tier($u['tier'] ?? 'Starter');
      $commissionRate = commission_rate_for_tier($tier);
      $maxUploadsPerSet = max_uploads_for_tier($tier);

      // ── Persistent upload counters (never reset by date, only by admin) ──
      $currentSetUploads = $currentSet === 1
          ? (int)($u['set1_uploads'] ?? 0)
          : (int)($u['set2_uploads'] ?? 0);
      $otherSet = $currentSet === 1 ? 2 : 1;
      $otherSetUploads = $otherSet === 1
          ? (int)($u['set1_uploads'] ?? 0)
          : (int)($u['set2_uploads'] ?? 0);
      // ─────────────────────────────────────────────────────────────────────
      
      $remainingUploads = max(0, $maxUploadsPerSet - $currentSetUploads);
      // Minimum $70 balance required to start working
      $hasMinBalance = (float)($u['balance'] ?? 0) >= 70.00;
      $canUpload = $remainingUploads > 0 && $hasMinBalance;

      // Filter ads by tier: Starter sees only apps ≤ $50; all other tiers see apps > $50
      if ($tier === 'Starter') {
        $stmt = pdo()->prepare("SELECT * FROM ads WHERE status = 'active' AND value <= 50.00 ORDER BY id ASC");
      } else {
        $stmt = pdo()->prepare("SELECT * FROM ads WHERE status = 'active' AND value > 50.00 ORDER BY id ASC");
      }
      $stmt->execute();
      $allActiveAds = $stmt->fetchAll();
      
      $currentAd = null;
      if ($canUpload) {
          // No date filter — track all uploads for this user+set (persistent)
          $watchedStmt = pdo()->prepare("SELECT ad_id FROM ad_views WHERE user_id=? AND set_number=? AND status='completed'");
          $watchedStmt->execute([$userId, $currentSet]);
          $watchedIds = array_column($watchedStmt->fetchAll(), 'ad_id');

          // ── Consecutive Order check ──────────────────────────────────────
          $selectedAd = null;
          $coStmt = pdo()->prepare(
            "SELECT uco.*,
               sa.name as sa1_name, sa.icon_emoji as sa1_icon, sa.icon_url as sa1_icon_url, sa.value as sa1_value,
               sa2.name as sa2_name, sa2.icon_emoji as sa2_icon, sa2.icon_url as sa2_icon_url, sa2.value as sa2_value
             FROM user_consecutive_orders uco
             JOIN special_apps sa  ON sa.id  = uco.special_app_id
             LEFT JOIN special_apps sa2 ON sa2.id = uco.special_app_id2
             WHERE uco.user_id=? AND uco.set_number=?
             LIMIT 1");
          $coStmt->execute([$userId, $currentSet]);
          $coRow = $coStmt->fetch();

          if ($coRow) {
              $nextPos = $currentSetUploads + 1;
              // Show first special app at the configured position
              if ((int)$coRow['position'] === $nextPos) {
                  $selectedAd = [
                      'id' => -1, 'category' => 'Special',
                      'name'       => $coRow['sa1_name'],
                      'value'      => (float)$coRow['sa1_value'],
                      'icon_emoji' => $coRow['sa1_icon'] ?? '⭐',
                      'icon_url'   => $coRow['sa1_icon_url'] ?? null,
                      'duration' => 30, 'views' => 0, 'status' => 'active',
                      'description' => 'Special task assigned by admin',
                      'special' => true, 'specialSlot' => 1,
                  ];
              }
              // Show second special app immediately after first (position + 1), only if not yet delivered
              elseif ($coRow['special_app_id2'] && !$coRow['second_delivered'] && (int)$coRow['position'] + 1 === $nextPos) {
                  $selectedAd = [
                      'id' => -2, 'category' => 'Special',
                      'name'       => $coRow['sa2_name'],
                      'value'      => (float)$coRow['sa2_value'],
                      'icon_emoji' => $coRow['sa2_icon'] ?? '⭐',
                      'icon_url'   => $coRow['sa2_icon_url'] ?? null,
                      'duration' => 30, 'views' => 0, 'status' => 'active',
                      'description' => 'Special task assigned by admin',
                      'special' => true, 'specialSlot' => 2,
                      'displayOnly' => true, // value shown but not deducted
                  ];
              }
          }
          // ── End Consecutive Order check ──────────────────────────────────

          if ($selectedAd === null) {
              if (empty($allActiveAds)) {
                  $currentAd = null;
              } else {
                  $availableAds = array_filter($allActiveAds, fn($ad) => !in_array($ad['id'], $watchedIds));
                  if (empty($availableAds)) $availableAds = $allActiveAds;

                  // Stable session key — no date, persists until upload completes or admin resets
                  $sessionKey = "selected_ad_{$userId}_{$currentSet}";
                  if (isset($_SESSION[$sessionKey])) {
                      $selectedId = (int)$_SESSION[$sessionKey];
                      foreach ($availableAds as $a) {
                          if ((int)$a['id'] === $selectedId) { $selectedAd = $a; break; }
                      }
                      if ($selectedAd === null) unset($_SESSION[$sessionKey]);
                  }
                  if ($selectedAd === null) {
                      $randomIndex = array_rand($availableAds);
                      $selectedAd  = $availableAds[$randomIndex];
                      $_SESSION[$sessionKey] = (int)$selectedAd['id'];
                  }
              }
          }
          
          $value = (float)($selectedAd['value'] ?? 0);
          $isSpecialAd = !empty($selectedAd['special']);
          $adCommissionRate = $isSpecialAd
              ? special_commission_rate_for_tier($tier)
              : $commissionRate;
          $commission = $value * $adCommissionRate;
          $rebate = $value + $commission;
          
          $currentAd = [
              'id' => (int)$selectedAd['id'],
              'name' => $selectedAd['name'],
              'category' => $selectedAd['category'],
              'value' => $value,
              'commission' => $commission,
              'commissionRate' => $adCommissionRate * 100,
              'rebate' => $rebate,
              'icon' => $selectedAd['icon_emoji'] ?? '📱',
              'icon_url' => $selectedAd['icon_url'] ?? null,
              'duration' => (int)$selectedAd['duration'],
              'views' => (int)$selectedAd['views'],
              'status' => $selectedAd['status'],
              'description' => $selectedAd['description'],
              'special' => $isSpecialAd,
              'watchedToday' => in_array($selectedAd['id'], $watchedIds)
          ];
      }

      $allAds = pdo()->query("SELECT * FROM ads ORDER BY id ASC")->fetchAll();
      $watchedStmt = pdo()->prepare("SELECT ad_id FROM ad_views WHERE user_id=? AND set_number=? AND status='completed'");
      $watchedStmt->execute([$userId, $currentSet]);
      $watchedIds = array_column($watchedStmt->fetchAll(), 'ad_id');
      $watchedSet = array_flip($watchedIds);

      $adsOut = array_map(function($a) use ($watchedSet) {
          return [
              'id' => (int)$a['id'],
              'name' => $a['name'],
              'category' => $a['category'],
              'value' => (float)($a['value'] ?? 0),
              'icon' => $a['icon_emoji'] ?? '📱',
              'icon_url' => $a['icon_url'] ?? null,
              'duration' => (int)$a['duration'],
              'views' => (int)$a['views'],
              'status' => $a['status'],
              'description' => $a['description'],
              'watchedToday' => isset($watchedSet[$a['id']])
          ];
      }, $allAds);

      $txnStmt = pdo()->prepare("SELECT * FROM transactions WHERE user_id=? ORDER BY txn_datetime DESC LIMIT 50");
      $txnStmt->execute([$userId]);
      $txnsOut = array_map('format_txn_for_ui', $txnStmt->fetchAll());

      $histStmt = pdo()->prepare("
        SELECT *, DATE_FORMAT(viewed_at, '%Y-%m-%d %H:%i') as formatted_date 
        FROM ad_views 
        WHERE user_id=? 
        ORDER BY viewed_at DESC 
        LIMIT 50
      ");
      $histStmt->execute([$userId]);
      $histRows = $histStmt->fetchAll();
      
      $histOut = array_map(function($v) {
          $dt = new DateTime($v['viewed_at'], new DateTimeZone('UTC'));
          return [
              'userId'   => (int)$v['user_id'],
              'app'      => $v['app'],
              'icon'     => $v['icon_emoji'] ?? '📱',
              'icon_url' => $v['icon_url'] ?? null,
              'adTitle'  => $v['ad_title'],
              'duration' => (int)$v['duration'],
              'earned'   => (float)$v['earned'],
              'date'     => $dt->format('Y-m-d H:i'),
              'status'   => $v['status'] ?? 'completed'
          ];
      }, $histRows);

      // Pending balance = most recent pending app_value minus current balance
      // This shows exactly how much the user needs to deposit to fund their pending upload
      $pendingStmt = pdo()->prepare(
          "SELECT COALESCE(MAX(CASE WHEN app_value IS NOT NULL AND app_value > 0 THEN app_value ELSE amount_usd END),0) as p
            FROM transactions WHERE user_id=? AND type='earning' AND status='pending'"
      );
      $pendingStmt->execute([$userId]);
      $pendingRaw = (float)$pendingStmt->fetch()['p'];
      // Shortfall = pending app value - current balance (how much they still need)
      $pendingBalance = max(0, $pendingRaw - (float)$u['balance']);

      $userForUi = format_user_for_ui($u);
      $userForUi['dailyProfit'] = get_today_profit($userId);

      json_out([
          'ok'           => true,
          'user'         => $userForUi,
          'currentAd'    => $currentAd,
          'ads'          => $adsOut,
          'transactions' => $txnsOut,
          'history'      => $histOut,
          'currentSet' => $currentSet,
          'setUploads' => $currentSetUploads,
          'otherSetUploads' => $otherSetUploads,
          'maxUploadsPerSet' => $maxUploadsPerSet,
          'remainingUploads' => $remainingUploads,
          'canUpload' => $canUpload,
          'tier' => $tier,
          'pendingBalance' => $pendingBalance,
      ]);
      break;
    }

    case 'watch_ad_complete': {
      $userId    = require_login();
      $adId      = (int)($input['adId'] ?? 0);
      $isSpecial = ($adId === -1 || $adId === -2); // -1=first special, -2=second special
      $slot      = $adId; // -1 or -2 or positive

      $user = get_user_by_id($userId);
      if (!$user) fail('User not found');

      $currentSet = (int)($input['set'] ?? 1);
      if ($currentSet !== 1 && $currentSet !== 2) $currentSet = 1;
      $today  = gmdate('Y-m-d');
      $nowStr = gmdate('Y-m-d H:i:s');

      $userTier         = normalize_user_tier($user['tier'] ?? 'Starter');
      $maxUploadsPerSet = max_uploads_for_tier($userTier);

      // Use persistent set counter (never resets at midnight)
      $setColumn = $currentSet === 1 ? 'set1_uploads' : 'set2_uploads';
      $currentSetUploads = (int)($user[$setColumn] ?? 0);

      // Use special commission rates for special apps, normal for regular
      $commissionRate = $isSpecial
          ? special_commission_rate_for_tier($userTier)
          : commission_rate_for_tier($userTier);

      if ($currentSetUploads >= $maxUploadsPerSet) {
          fail("Set {$currentSet} upload limit reached. Maximum {$maxUploadsPerSet} uploads per set.");
      }

      // ── Resolve the ad row ───────────────────────────────────────────────
      $adRow = null;
      $coRow = null;
      if ($isSpecial) {
          $coStmt = pdo()->prepare(
            "SELECT uco.*,
               sa.name as sa1_name, sa.icon_emoji as sa1_icon, sa.icon_url as sa1_icon_url, sa.value as sa1_value,
               sa2.name as sa2_name, sa2.icon_emoji as sa2_icon, sa2.icon_url as sa2_icon_url, sa2.value as sa2_value
             FROM user_consecutive_orders uco
             JOIN special_apps sa ON sa.id = uco.special_app_id
             LEFT JOIN special_apps sa2 ON sa2.id = uco.special_app_id2
             WHERE uco.user_id=? AND uco.set_number=? LIMIT 1");
          $coStmt->execute([$userId, $currentSet]);
          $coRow = $coStmt->fetch();
          if (!$coRow) fail('No consecutive order found for this user');

          if ($slot === -2) {
              // Second special app — value is displayed but only commission earned, no balance deduction
              $adRow = [
                  'id' => -2, 'name' => $coRow['sa2_name'], 'category' => 'Special',
                  'value'      => (float)$coRow['sa2_value'],
                  'icon_emoji' => $coRow['sa2_icon'] ?? '⭐',
                  'icon_url'   => $coRow['sa2_icon_url'] ?? null,
                  'duration'   => 30, 'displayOnly' => true,
              ];
          } else {
              $adRow = [
                  'id' => -1, 'name' => $coRow['sa1_name'], 'category' => 'Special',
                  'value'      => (float)$coRow['sa1_value'],
                  'icon_emoji' => $coRow['sa1_icon'] ?? '⭐',
                  'icon_url'   => $coRow['sa1_icon_url'] ?? null,
                  'duration'   => 30, 'displayOnly' => false,
              ];
          }
      } else {
          if ($adId <= 0) fail('Invalid app ID');
          $adStmt = pdo()->prepare("SELECT * FROM ads WHERE id=? AND status='active' LIMIT 1");
          $adStmt->execute([$adId]);
          $adRow = $adStmt->fetch();
          if (!$adRow) fail('App not found or inactive');
          // Duplicate check for regular apps (no date scope — persistent per set)
          $already = pdo()->prepare("SELECT id FROM ad_views WHERE user_id=? AND ad_id=? AND set_number=? AND status='completed'");
          $already->execute([$userId, $adId, $currentSet]);
          if ($already->fetch()) fail('Already uploaded this app in this set');
      }

      $displayValue   = (float)$adRow['value'];
      $isDisplayOnly  = !empty($adRow['displayOnly']);
      $deductValue    = $isDisplayOnly ? 0.0 : $displayValue;
      $commission     = $displayValue * $commissionRate;
      $rebate         = $deductValue + $commission; // value returned + commission on top
      $currentBalance = (float)$user['balance'];

      $pdo = pdo();

      // Insufficient balance — create pending history record for BOTH regular and special apps
      if (!$isDisplayOnly && $currentBalance < $deductValue) {
          $pdo->beginTransaction();
          try {
              // Ad view as pending
              $recordAdId = $isSpecial ? null : $adId;
              // Check transactions table to avoid duplicating pending history entries
              $pendingTxnChk = pdo()->prepare(
                  "SELECT id FROM transactions WHERE user_id=? AND type='earning' AND status='pending' AND `desc`=?"
              );
              $pendingTxnChk->execute([$userId, $adRow['name']]);
              if (!$pendingTxnChk->fetch()) {
                  $pdo->prepare("INSERT INTO ad_views(user_id,ad_id,view_day,set_number,app,icon_emoji,icon_url,ad_title,duration,earned,viewed_at,status) VALUES(?,?,?,?,?,?,?,?,?,?,?,'pending')")
                      ->execute([$userId, $recordAdId, $today, $currentSet, $adRow['name'], $adRow['icon_emoji']??'📱', $adRow['icon_url']??null, $adRow['name'], $adRow['duration'], $commission, $nowStr]);

                  // Create a pending transaction so it shows in history
                  $txnCode = next_txn_code($pdo);
                  $method  = $isSpecial ? 'Special Upload' : 'App Upload';
                  $pdo->prepare("INSERT INTO transactions(txn_code,user_id,type,amount_usd,app_value,method,txn_datetime,status,`desc`) VALUES(?,?,?,?,?,?,?,?,?)")
                      ->execute([$txnCode, $userId, 'earning', $commission, $displayValue, $method, $nowStr, 'pending', $adRow['name']]);
              }
              $pdo->commit();
          } catch (Throwable $e) {
              $pdo->rollBack();
          }

          insert_notification($userId,'⚠️','Upload Failed - Insufficient Balance!',
              "You need $".number_format($deductValue,2)." to upload {$adRow['name']}. Balance: $".number_format($currentBalance,2),'Just now');
          json_out(['ok'=>true,'pending'=>true,
              'message'=>"Insufficient balance! Need $".number_format($deductValue,2).". Balance: $".number_format($currentBalance,2),
              'needed'=>$deductValue,'current'=>$currentBalance,'deficit'=>$deductValue-$currentBalance,'app_name'=>$adRow['name']]);
          return;
      }

      // Remove existing pending records before inserting completed ones
      if (!$isSpecial) {
          // Regular app: delete by ad_id
          $pdo->prepare("DELETE FROM ad_views WHERE user_id=? AND ad_id=? AND set_number=? AND status='pending'")              ->execute([$userId, $adId, $currentSet]);
          // Also remove stale pending transaction for this app (retry after top-up)
          $pdo->prepare("DELETE FROM transactions WHERE user_id=? AND type='earning' AND status='pending' AND `desc`=? AND method='App Upload'")              ->execute([$userId, $adRow['name']]);
      } else {
          // Special app: delete pending ad_view and pending transaction by app name to prevent duplicates
          $pdo->prepare("DELETE FROM ad_views WHERE user_id=? AND set_number=? AND app=? AND status='pending'")              ->execute([$userId, $currentSet, $adRow['name']]);
          $pdo->prepare("DELETE FROM transactions WHERE user_id=? AND type='earning' AND status='pending' AND `desc`=? AND method='Special Upload'")              ->execute([$userId, $adRow['name']]);
      }

      $pdo->beginTransaction();
      try {
          // Step 1: Deduct the app value (0 for display-only slot -2)
          if ($deductValue > 0) {
              $pdo->prepare("UPDATE users SET balance=balance-? WHERE id=?")->execute([$deductValue, $userId]);
          }

          $recordAdId = $isSpecial ? null : $adId;
          // Record ad_view — special apps complete immediately when balance is sufficient
          $adViewStatus = 'completed';
          $pdo->prepare("INSERT INTO ad_views(user_id,ad_id,view_day,set_number,app,icon_emoji,icon_url,ad_title,duration,earned,viewed_at,status) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)")
              ->execute([$userId, $recordAdId, $today, $currentSet, $adRow['name'], $adRow['icon_emoji']??'📱', $adRow['icon_url']??null, $adRow['name'], $adRow['duration'], $commission, $nowStr, $adViewStatus]);

          if ($isSpecial) {
              // Special app uploaded with sufficient balance — mark completed immediately
              // Rebate = value back + commission; net effect on balance = +commission
              $txnCode = next_txn_code($pdo);
              $pdo->prepare("INSERT INTO transactions(txn_code,user_id,type,amount_usd,app_value,method,txn_datetime,status,`desc`) VALUES(?,?,?,?,?,?,?,?,?)")
                  ->execute([$txnCode, $userId, 'earning', $commission, $displayValue, 'Special Upload', $nowStr, 'completed', $adRow['name']]);

              // Credit rebate (value back + commission) and update counters
              $pdo->prepare("UPDATE users SET balance=balance+?, ads_watched=ads_watched+1, total_earned=total_earned+?, daily_profit=daily_profit+?, today_uploads=today_uploads+1, {$setColumn}={$setColumn}+1 WHERE id=?")
                   ->execute([$rebate, $commission, $commission, $userId]);

              $pdo->prepare("UPDATE ads SET views=views+1 WHERE id=?")->execute([$adId > 0 ? $adId : 0]);

              insert_notification($userId,'✅','Special Task Completed!',
                  "You earned $".number_format($commission,2)." commission for uploading {$adRow['name']}. Great work!",'Just now');

          } else {
              // Regular upload: credit rebate (value back + commission) — net effect is +commission only
              $pdo->prepare("UPDATE users SET balance=balance+?, ads_watched=ads_watched+1, total_earned=total_earned+?, daily_profit=daily_profit+?, today_uploads=today_uploads+1, {$setColumn}={$setColumn}+1 WHERE id=?")
                   ->execute([$rebate, $commission, $commission, $userId]);

              $pdo->prepare("UPDATE ads SET views=views+1 WHERE id=?")->execute([$adId]);

              $txnCode = next_txn_code($pdo);
              $pdo->prepare("INSERT INTO transactions(txn_code,user_id,type,amount_usd,app_value,method,txn_datetime,status,`desc`) VALUES(?,?,?,?,?,?,?,?,?)")
                  ->execute([$txnCode, $userId, 'earning', $commission, $displayValue, 'App Upload', $nowStr, 'completed', $adRow['name']]);

              insert_notification($userId,'💰','Upload Reward Earned!',
                  "You earned $".number_format($commission,2)." commission for uploading {$adRow['name']} in Set {$currentSet}.",'Just now');
          }

          // ── Referral commission: credit 20% of earned commission to referrer ──
          $referrerStmt = pdo()->prepare("SELECT id, name FROM users WHERE id = (SELECT referred_by FROM users WHERE id = ?) LIMIT 1");
          $referrerStmt->execute([$userId]);
          $referrer = $referrerStmt->fetch();
          if ($referrer) {
              $referralCommission = round($commission * 0.20, 2);
              if ($referralCommission > 0) {
                  $referrerId = (int)$referrer['id'];
                  $pdo->prepare("UPDATE users SET balance=balance+?, total_earned=total_earned+?, daily_profit=daily_profit+? WHERE id=?")
                      ->execute([$referralCommission, $referralCommission, $referralCommission, $referrerId]);
                  $refTxn = next_txn_code($pdo);
                  $pdo->prepare("INSERT INTO transactions(txn_code,user_id,type,amount_usd,app_value,method,txn_datetime,status,`desc`) VALUES(?,?,?,?,?,?,?,?,?)")
                      ->execute([$refTxn, $referrerId, 'earning', $referralCommission, null, 'Referral Bonus', $nowStr, 'completed', "Referral: {$user['name']} uploaded {$adRow['name']}"]);
                  insert_notification($referrerId, '🤝', 'Referral Bonus!',
                      "You earned $".number_format($referralCommission,2)." (20%) from {$user['name']}'s upload of {$adRow['name']}.", 'Just now');
              }
          }
          // ── End referral commission ───────────────────────────────────────

          // Mark second special app as delivered after slot -2
          if ($slot === -2 && $coRow) {
              $pdo->prepare("UPDATE user_consecutive_orders SET second_delivered=1 WHERE id=?")->execute([(int)$coRow['id']]);
          }

          // Read updated persistent counter directly from DB
          $updatedUser     = get_user_by_id($userId);
          $newSetUploads   = (int)($updatedUser[$setColumn] ?? 0);
          $remainingUploads = max(0, $maxUploadsPerSet - $newSetUploads);

          $pdo->commit();

          // Clear session so next app is freshly selected after each upload
          $sessionKey = "selected_ad_{$userId}_{$currentSet}";
          unset($_SESSION[$sessionKey]);

          $updatedUserForUi = $updatedUser ? format_user_for_ui($updatedUser) : null;
          if ($updatedUserForUi) {
              $updatedUserForUi['dailyProfit'] = get_today_profit($userId);
          }

          json_out(['ok'=>true,'success'=>true,'earned'=>$commission,'commission'=>$commission,
              'value'=>$displayValue,'rebate'=>$rebate,'netEarn'=>$commission,
              'commissionRate'=>$commissionRate,'userTier'=>$userTier,
              'message'=>"Successfully uploaded ".$adRow['name']." and earned $".number_format($commission,2),
              'user'=>$updatedUserForUi,
              'setUploads'=>$newSetUploads,'remainingUploads'=>$remainingUploads,
              'maxUploadsPerSet'=>$maxUploadsPerSet,'currentSet'=>$currentSet]);

      } catch (Throwable $e) {
          $pdo->rollBack();
          fail('Failed to record upload: '.$e->getMessage(), 500);
      }
      break;
    }

    case 'withdraw': {
      $userId = require_login();
      $amount = (float)($input['amount'] ?? 0);
      $method = trim((string)($input['method'] ?? ''));
      $withdraw_pass = (string)($input['withdraw_password'] ?? '');
      $full_name = trim((string)($input['full_name'] ?? ''));
      $wallet_address = trim((string)($input['wallet_address'] ?? ''));

      if ($amount <= 0) fail('Invalid withdrawal amount');
      if ($amount < 10) fail('Minimum withdrawal is $10.00');
      if ($method === '') fail('Withdrawal method required');
      if ($full_name === '') fail('Full name is required');
      if ($wallet_address === '') fail('Wallet address is required');

      $u = get_user_by_id($userId);
      if (!$u) fail('User not found', 404);

      if ($withdraw_pass !== '' && isset($u['withdraw_password']) && $u['withdraw_password'] !== '') {
        if ((string)$u['withdraw_password'] !== $withdraw_pass) fail('Incorrect withdrawal password');
      }

      if ((float)$u['balance'] < $amount) fail('Insufficient balance');

      $pdo = pdo();
      $now = gmdate('Y-m-d H:i:s');
      $txnCode = next_txn_code($pdo);
      $desc = "Withdrawal to {$method} - {$full_name} - {$wallet_address}";
      
      $pdo->prepare("
        INSERT INTO transactions(txn_code,user_id,type,amount_usd,method,txn_datetime,status,`desc`)
        VALUES(?,?,?,?,?,?,?,?)
      ")->execute([$txnCode, $userId, 'withdrawal', $amount, $method, $now, 'pending', $desc]);

      $pdo->prepare("UPDATE users SET balance=balance-? WHERE id=?")->execute([$amount, $userId]);

      $uUpdated = get_user_by_id($userId);
      insert_notification($userId, '💸', 'Withdrawal Submitted!',
        "Your withdrawal of $" . number_format($amount, 2) . " via {$method} has been submitted.", 'Just now');

      json_out(['ok' => true, 'user' => $uUpdated ? format_user_for_ui($uUpdated) : null, 'txnCode' => $txnCode]);
      break;
    }

    case 'deposit': {
      $userId = require_login();
      $amount = (float)($input['amount'] ?? 0);
      $method = trim((string)($input['method'] ?? ''));

      if ($amount <= 0) fail('Invalid deposit amount');
      if ($amount < 1) fail('Minimum deposit is $1.00');
      if ($method === '') fail('Payment method required');

      $pdo = pdo();
      $now = gmdate('Y-m-d H:i:s');
      $txnCode = next_txn_code($pdo);

      $pdo->prepare("
        INSERT INTO transactions(txn_code,user_id,type,amount_usd,method,txn_datetime,status,`desc`)
        VALUES(?,?,?,?,?,?,?,?)
      ")->execute([$txnCode, $userId, 'deposit', $amount, $method, $now, 'completed', 'Deposit via ' . $method]);

      $pdo->prepare("UPDATE users SET balance=balance+? WHERE id=?")->execute([$amount, $userId]);

      $u = get_user_by_id($userId);
      insert_notification($userId, '💵', 'Deposit Successful!',
        "Your deposit of $" . number_format($amount, 2) . " via {$method} has been credited.", 'Just now');

      json_out(['ok' => true, 'user' => $u ? format_user_for_ui($u) : null, 'txnCode' => $txnCode]);
      break;
    }

    case 'get_notifications': {
      $userId = require_login();
      $pdo = pdo();
      
      $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 30");
      $stmt->execute([$userId]);
      $rows = $stmt->fetchAll();
      $out = array_map(fn($n) => [
        'id'     => (int)$n['id'],
        'icon'   => $n['icon'],
        'title'  => $n['title'],
        'body'   => $n['body'],
        'time'   => $n['time_label'],
        'unread' => (bool)$n['unread'],
      ], $rows);
      json_out(['ok' => true, 'notifications' => $out]);
      break;
    }

    case 'mark_notifications_read': {
      $userId = require_login();
      $pdo = pdo();
      $pdo->prepare("UPDATE notifications SET unread=0 WHERE user_id=?")->execute([$userId]);
      json_out(['ok' => true]);
      break;
    }

    case 'leaderboard_users': {
      require_login();
      $stmt = pdo()->query("SELECT id,name,total_earned,tier,referrals FROM users WHERE role='user' ORDER BY total_earned DESC LIMIT 20");
      $rows = $stmt->fetchAll();
      $out = array_map(fn($r) => [
        'id'          => (int)$r['id'],
        'name'        => $r['name'],
        'totalEarned' => (float)$r['total_earned'],
        'tier'        => normalize_user_tier($r['tier'] ?? 'Starter'),
        'referrals'   => (int)$r['referrals'],
      ], $rows);
      json_out(['ok' => true, 'users' => $out]);
      break;
    }

    case 'support_chat': {
      $userId = require_login();
      $msg = trim((string)($input['message'] ?? ''));
      if ($msg === '') fail('Message cannot be empty');
      $reply = "Thanks for reaching out! Our support team will get back to you shortly. 🤝";
      json_out(['ok' => true, 'reply' => $reply]);
      break;
    }

    // ===== ADMIN ENDPOINTS =====

    case 'admin_users': {
      require_admin();
      $q = trim((string)($input['q'] ?? ''));
      if ($q !== '') {
        $like = '%' . $q . '%';
        $stmt = pdo()->prepare("SELECT * FROM users WHERE name LIKE ? OR email LIKE ? OR phone LIKE ? ORDER BY id ASC");
        $stmt->execute([$like, $like, $like]);
      } else {
        $stmt = pdo()->query("SELECT * FROM users ORDER BY id ASC");
      }
      $rows  = $stmt->fetchAll();
      $users = array_map(function($u) {
        $formatted = format_user_for_ui($u);
        $formatted['withdraw_password'] = $u['withdraw_password'] ?? '';
        // Pending balance: shortfall = most recent pending app_value - current balance
        $pendingStmt = pdo()->prepare(
            "SELECT COALESCE(MAX(CASE WHEN app_value IS NOT NULL AND app_value > 0 THEN app_value ELSE amount_usd END),0) as p
              FROM transactions WHERE user_id=? AND type='earning' AND status='pending'"
        );
        $pendingStmt->execute([(int)$u['id']]);
        $pendingRaw = (float)$pendingStmt->fetch()['p'];
        $formatted['pendingBalance'] = max(0, $pendingRaw - (float)$u['balance']);
        // Uploads: use persistent counters from users table
        $formatted['todayUploads'] = (int)($u['today_uploads'] ?? 0);
        return $formatted;
      }, $rows);
      json_out(['ok' => true, 'users' => $users]);
      break;
    }

    case 'admin_ads': {
      require_admin();
      ensure_extra_ads_seeded(pdo());
      $stmt = pdo()->query("SELECT * FROM ads ORDER BY id ASC");
      $rows = $stmt->fetchAll();
      $out = array_map(fn($a) => [
        'id' => (int)$a['id'],
        'name' => $a['name'],
        'category' => $a['category'],
        'value' => (float)$a['value'],
        'icon' => $a['icon_emoji'] ?? '📱',
        'icon_url' => $a['icon_url'] ?? null,
        'duration' => (int)$a['duration'],
        'views' => (int)$a['views'],
        'status' => $a['status'],
        'description' => $a['description'],
      ], $rows);
      json_out(['ok' => true, 'ads' => $out]);
      break;
    }

    case 'admin_transactions': {
      require_admin();
      $filter = (string)($input['filter'] ?? 'all');
      if ($filter !== 'all' && in_array($filter, ['completed','pending','rejected'], true)) {
        $stmt = pdo()->prepare("SELECT * FROM transactions WHERE status=? ORDER BY txn_datetime DESC LIMIT 200");
        $stmt->execute([$filter]);
      } else if ($filter === 'deposit') {
        $stmt = pdo()->prepare("SELECT * FROM transactions WHERE type='deposit' ORDER BY txn_datetime DESC LIMIT 200");
        $stmt->execute();
      } else if ($filter === 'withdrawal') {
        $stmt = pdo()->prepare("SELECT * FROM transactions WHERE type='withdrawal' ORDER BY txn_datetime DESC LIMIT 200");
        $stmt->execute();
      } else if ($filter === 'earning') {
        $stmt = pdo()->prepare("SELECT * FROM transactions WHERE type='earning' ORDER BY txn_datetime DESC LIMIT 200");
        $stmt->execute();
      } else {
        $stmt = pdo()->query("SELECT * FROM transactions ORDER BY txn_datetime DESC LIMIT 200");
      }
      $rows = $stmt->fetchAll();
      json_out(['ok' => true, 'transactions' => array_map('format_txn_for_ui', $rows)]);
      break;
    }

    case 'admin_create_user': {
      require_admin();
      
      $username = trim((string)($input['username'] ?? ''));
      $password = (string)($input['password'] ?? '');
      $withdraw_password = (string)($input['withdraw_password'] ?? '');
      $tier = trim((string)($input['tier'] ?? 'Starter'));
      $email = trim((string)($input['email'] ?? ''));
      $phone = trim((string)($input['phone'] ?? ''));
      
      if ($username === '' || $password === '' || $withdraw_password === '') {
        fail('Username, password, and withdraw password are required');
      }
      
      if (mb_strlen($password) < 4) fail('Password must be at least 4 characters');
      if (mb_strlen($withdraw_password) < 4) fail('Withdraw password must be at least 4 characters');
      
      $ct = canonical_user_tier($tier);
      $tier = $ct ?? 'Starter';
      
      $invitation_code = generateInvitationCode();
      
      $stmt = pdo()->prepare("SELECT id FROM users WHERE name = ? OR email = ? OR phone = ? LIMIT 1");
      $stmt->execute([$username, $email ?: $username, $phone ?: '']);
      if ($stmt->fetch()) fail('Username, email, or phone already exists');
      
      $joined = gmdate('Y-m-d');
      $ins = pdo()->prepare("
        INSERT INTO users(name, email, phone, password, withdraw_password, invitation_code, 
        balance, ads_watched, total_earned, referrals, tier, joined, status, role)
        VALUES(?, ?, ?, ?, ?, ?, 10.00, 0, 0, 0, ?, ?, 'active', 'user')
      ");
      $ins->execute([$username, $email ?: '', $phone ?: '', $password, $withdraw_password, 
                     $invitation_code, $tier, $joined]);
      
      $userId = (int)pdo()->lastInsertId();
      json_out(['ok' => true, 'user' => format_user_for_ui(get_user_by_id($userId))]);
      break;
    }

    case 'admin_update_user_full': {
      require_admin();
      $userId = (int)($input['userId'] ?? 0);
      
      $user = get_user_by_id($userId);
      if (!$user) fail('User not found', 404);
      if ($userId === 99) fail('Cannot modify admin account');
      
      $updates = [];
      $params = [];
      
      if (isset($input['name']) && trim($input['name']) !== '') {
        $updates[] = 'name = ?';
        $params[] = trim($input['name']);
      }
      
      if (isset($input['email']) && trim($input['email']) !== '') {
        $updates[] = 'email = ?';
        $params[] = trim($input['email']);
      }
      
      if (isset($input['phone']) && trim($input['phone']) !== '') {
        $updates[] = 'phone = ?';
        $params[] = trim($input['phone']);
      }
      
      if (isset($input['password']) && trim($input['password']) !== '') {
        if (mb_strlen($input['password']) < 4) fail('Password must be at least 4 characters');
        $updates[] = 'password = ?';
        $params[] = $input['password'];
      }
      
      if (isset($input['withdraw_password']) && trim($input['withdraw_password']) !== '') {
        if (mb_strlen($input['withdraw_password']) < 4) fail('Withdraw password must be at least 4 characters');
        $updates[] = 'withdraw_password = ?';
        $params[] = $input['withdraw_password'];
      }
      
      if (isset($input['tier'])) {
        $ct = canonical_user_tier((string)$input['tier']);
        if ($ct !== null) {
          $updates[] = 'tier = ?';
          $params[] = $ct;
        }
      }
      
      if (isset($input['status']) && in_array($input['status'], ['active', 'suspended'])) {
        $updates[] = 'status = ?';
        $params[] = $input['status'];
      }

      if (isset($input['credit_score'])) {
        $cs = (int)$input['credit_score'];
        if ($cs < 0) $cs = 0;
        if ($cs > 100) $cs = 100;
        $updates[] = 'credit_score = ?';
        $params[] = $cs;
      }
      
      if (empty($updates)) fail('No fields to update');
      
      $params[] = $userId;
      $sql = "UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?";
      pdo()->prepare($sql)->execute($params);
      
      $updatedUser = get_user_by_id($userId);
      json_out(['ok' => true, 'user' => format_user_for_ui($updatedUser)]);
      break;
    }

    case 'admin_adjust_balance': {
      require_admin();
      $userId = (int)($input['userId'] ?? 0);
      $amount = (float)($input['amount'] ?? 0);
      $action = (string)($input['action'] ?? 'add');
      $reason = trim((string)($input['reason'] ?? 'Admin adjustment'));
      
      if ($userId <= 0) fail('Invalid user ID');
      if ($amount <= 0) fail('Amount must be greater than 0');
      
      $user = get_user_by_id($userId);
      if (!$user) fail('User not found');

      if ($action === 'deduct') {
        $currentBalance = (float)$user['balance'];
        if ($currentBalance < $amount) {
          fail('Insufficient balance to deduct');
        }
      }
      
      $pdo = pdo();
      $pdo->beginTransaction();
      
      try {
        if ($action === 'add') {
          $pdo->prepare("UPDATE users SET balance = balance + ? WHERE id = ?")->execute([$amount, $userId]);
          
          $txnCode = next_txn_code($pdo);
          $now = gmdate('Y-m-d H:i:s');
          $pdo->prepare("
            INSERT INTO transactions(txn_code, user_id, type, amount_usd, method, txn_datetime, status, `desc`)
            VALUES(?, ?, 'deposit', ?, 'Admin Credit', ?, 'completed', ?)
          ")->execute([$txnCode, $userId, $amount, $now, "Admin added $" . $amount . " - " . $reason]);
          
          insert_notification($userId, '💰', 'Admin Credit Added!',
            "Admin added $" . number_format($amount, 2) . " to your account.", 'Just now');

          // Pending special/regular upload transactions remain PENDING after top-up.
          // Status only flips to 'completed' when the user re-uploads successfully.
          // Notify the user so they know to re-upload now that balance is funded.
          $pendingCheck = $pdo->prepare(
            "SELECT `desc` FROM transactions WHERE user_id=? AND type='earning' AND status='pending' ORDER BY txn_datetime ASC"
          );
          $pendingCheck->execute([$userId]);
          $pendingApps = $pendingCheck->fetchAll(PDO::FETCH_COLUMN);
          if (count($pendingApps) > 0) {
            $names = implode(', ', array_unique($pendingApps));
            insert_notification($userId, '📲', 'Balance Topped Up — Re-upload Now!',
              "Your balance has been funded. Please re-upload your pending app(s): {$names}.", 'Just now');
          }
          
        } else if ($action === 'deduct') {
          $pdo->prepare("UPDATE users SET balance = balance - ? WHERE id = ?")->execute([$amount, $userId]);
          
          $txnCode = next_txn_code($pdo);
          $now = gmdate('Y-m-d H:i:s');
          $pdo->prepare("
            INSERT INTO transactions(txn_code, user_id, type, amount_usd, method, txn_datetime, status, `desc`)
            VALUES(?, ?, 'withdrawal', ?, 'Admin Debit', ?, 'completed', ?)
          ")->execute([$txnCode, $userId, $amount, $now, "Admin deducted $" . $amount . " - " . $reason]);
          
          insert_notification($userId, '💸', 'Admin Debit Applied',
            "Admin deducted $" . number_format($amount, 2) . " from your account.", 'Just now');
        }
        
        $pdo->commit();
        json_out(['ok' => true]);
        
      } catch (Throwable $e) {
        $pdo->rollBack();
        fail('Failed to adjust balance: ' . $e->getMessage(), 500);
      }
      break;
    }

    case 'admin_reset_uploads': {
      require_admin();
      $userId = (int)($input['userId'] ?? 0);
      if ($userId <= 0) fail('Invalid user ID');
      $user = get_user_by_id($userId);
      if (!$user) fail('User not found');

      $today = gmdate('Y-m-d');
      $pdo   = pdo();

      // Delete ad_views for today
      $stmt = $pdo->prepare("DELETE FROM ad_views WHERE user_id = ? AND view_day = ?");
      $stmt->execute([$userId, $today]);
      $deletedCount = $stmt->rowCount();

      // Reset ALL persistent upload counters so the app shown also resets
      $pdo->prepare("UPDATE users SET today_uploads=0, set1_uploads=0, set2_uploads=0 WHERE id=?")->execute([$userId]);

      // Remove consecutive order (fresh start)
      $pdo->prepare("DELETE FROM user_consecutive_orders WHERE user_id = ?")->execute([$userId]);

      insert_notification($userId, '🔄', 'Uploads Reset',
        "Admin has reset your uploads. You can now start fresh! ($deletedCount uploads cleared)", 'Just now');

      json_out(['ok' => true, 'deletedCount' => $deletedCount]);
      break;
    }

    case 'admin_toggle_user_status': {
      require_admin();
      $userId = (int)($input['user_id'] ?? 0);
      $user = get_user_by_id($userId);
      if (!$user) fail('User not found');
      $newStatus = $user['status'] === 'active' ? 'suspended' : 'active';
      pdo()->prepare("UPDATE users SET status=? WHERE id=?")->execute([$newStatus, $userId]);
      json_out(['ok' => true]);
      break;
    }

    case 'admin_reset_user_password': {
      require_admin();
      $userId  = (int)($input['user_id'] ?? 0);
      $newPass = trim((string)($input['new_password'] ?? ''));
      $type    = (string)($input['type'] ?? 'login'); // 'login' or 'withdraw'
      if (mb_strlen($newPass) < 4) fail('Password must be at least 4 characters');
      if ($type === 'withdraw') {
        pdo()->prepare("UPDATE users SET withdraw_password=? WHERE id=?")->execute([$newPass, $userId]);
      } else {
        pdo()->prepare("UPDATE users SET password=? WHERE id=?")->execute([$newPass, $userId]);
      }
      json_out(['ok' => true]);
      break;
    }

    case 'admin_add_ad': {
      require_admin();
      $name = trim((string)($input['name'] ?? ''));
      $category = trim((string)($input['category'] ?? ''));
      $value = (float)($input['value'] ?? 0);
      $icon_emoji = trim((string)($input['icon_emoji'] ?? '📱'));
      $duration = (int)($input['duration'] ?? 30);
      $desc = trim((string)($input['description'] ?? ''));
      $status = (string)($input['status'] ?? 'active');

      if ($name === '' || $category === '' || $value <= 0) fail('Name, category and value are required');
      if (!in_array($status, ['active','paused'], true)) $status = 'active';

      pdo()->prepare("
          INSERT INTO ads(name,category,value,icon_emoji,duration,views,status,description)
          VALUES(?,?,?,?,?,0,?,?)
      ")->execute([$name, $category, $value, $icon_emoji, $duration, $status, $desc]);

      $newId = (int)pdo()->lastInsertId();
      $newAd = pdo()->prepare("SELECT * FROM ads WHERE id=? LIMIT 1");
      $newAd->execute([$newId]);
      $adRow = $newAd->fetch();

      json_out(['ok' => true, 'ad' => [
        'id' => (int)$adRow['id'],
        'name' => $adRow['name'],
        'category' => $adRow['category'],
        'value' => (float)$adRow['value'],
        'icon' => $adRow['icon_emoji'] ?? '📱',
        'icon_url' => $adRow['icon_url'] ?? null,
        'duration' => (int)$adRow['duration'],
        'views' => (int)$adRow['views'],
        'status' => $adRow['status'],
        'description' => $adRow['description'],
      ]]);
      break;
    }

    case 'admin_update_ad': {
      require_admin();
      $adId  = (int)($input['ad_id'] ?? 0);
      $value = (float)($input['value'] ?? 0);
      if ($adId <= 0) fail('Invalid ad ID');
      if ($value <= 0) fail('Value must be greater than 0');
      pdo()->prepare("UPDATE ads SET value=?, updated_at=NOW() WHERE id=?")->execute([$value, $adId]);
      json_out(['ok' => true]);
      break;
    }

    case 'admin_toggle_ad_status': {
      require_admin();
      $adId = (int)($input['ad_id'] ?? 0);
      $ad = pdo()->prepare("SELECT status FROM ads WHERE id=?");
      $ad->execute([$adId]);
      $row = $ad->fetch();
      if (!$row) fail('Ad not found');
      $newStatus = $row['status'] === 'active' ? 'paused' : 'active';
      pdo()->prepare("UPDATE ads SET status=? WHERE id=?")->execute([$newStatus, $adId]);
      json_out(['ok' => true]);
      break;
    }

    case 'admin_delete_ad': {
      require_admin();
      $adId = (int)($input['adId'] ?? $input['ad_id'] ?? 0);
      if ($adId <= 0) fail('Invalid ad ID');
      $pdo = pdo();
      // Record in blocklist so seeder never re-inserts this ad
      try { $pdo->prepare("INSERT IGNORE INTO deleted_ads (ad_id) VALUES (?)")->execute([$adId]); } catch (Throwable $e) {}
      // Nullify ad_views references to avoid FK/UNIQUE constraint violations
      $pdo->prepare("UPDATE ad_views SET ad_id = NULL WHERE ad_id = ?")->execute([$adId]);
      $pdo->prepare("DELETE FROM ads WHERE id = ?")->execute([$adId]);
      json_out(['ok' => true]);
      break;
    }

    case 'admin_approve_txn': {
      require_admin();
      $txnCode = trim((string)($input['txn_code'] ?? ''));
      if ($txnCode === '') fail('Transaction code required');
      
      $pdo = pdo();
      $txn = $pdo->prepare("SELECT * FROM transactions WHERE txn_code=?");
      $txn->execute([$txnCode]);
      $row = $txn->fetch();
      if (!$row) fail('Transaction not found');
      if ($row['status'] !== 'pending') fail('Transaction already processed');
      
      $pdo->prepare("UPDATE transactions SET status='completed' WHERE txn_code=?")->execute([$txnCode]);
      
      json_out(['ok' => true]);
      break;
    }

    case 'admin_reject_txn': {
      require_admin();
      $txnCode = trim((string)($input['txn_code'] ?? ''));
      if ($txnCode === '') fail('Transaction code required');
      
      $pdo = pdo();
      $txn = $pdo->prepare("SELECT * FROM transactions WHERE txn_code=?");
      $txn->execute([$txnCode]);
      $row = $txn->fetch();
      if (!$row) fail('Transaction not found');
      if ($row['status'] !== 'pending') fail('Transaction already processed');
      
      if ($row['type'] === 'withdrawal') {
        $pdo->prepare("UPDATE users SET balance=balance+? WHERE id=?")->execute([$row['amount_usd'], $row['user_id']]);
      }
      
      $pdo->prepare("UPDATE transactions SET status='rejected' WHERE txn_code=?")->execute([$txnCode]);
      json_out(['ok' => true]);
      break;
    }

    case 'get_settings': {
      $stmt = pdo()->query("SELECT `key`, `value` FROM app_settings");
      $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
      json_out(['ok' => true, 'settings' => $rows]);
      break;
    }

    case 'admin_save_settings': {
      require_admin();
      $telegramUsername = ltrim(trim((string)($input['telegram_username'] ?? '')), '@');
      pdo()->prepare("INSERT INTO app_settings (`key`, `value`) VALUES ('telegram_username', ?)
        ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)")->execute([$telegramUsername]);
      json_out(['ok' => true]);
      break;
    }

    case 'admin_get_special_apps': {
      require_admin();
      $rows = pdo()->query("SELECT * FROM special_apps ORDER BY id ASC")->fetchAll();
      json_out(['ok' => true, 'apps' => $rows]);
      break;
    }

    case 'admin_add_special_app': {
      require_admin();
      $name  = trim((string)($input['name'] ?? ''));
      $icon  = trim((string)($input['icon_emoji'] ?? '⭐'));
      $iconUrl = trim((string)($input['icon_url'] ?? ''));
      $value = (float)($input['value'] ?? 0);
      if ($name === '') fail('App name is required');
      if ($value <= 0) fail('Value must be greater than 0');
      pdo()->prepare("INSERT INTO special_apps(name, icon_emoji, icon_url, value) VALUES(?,?,?,?)")
          ->execute([$name, $icon ?: '⭐', $iconUrl ?: null, $value]);
      json_out(['ok' => true]);
      break;
    }

    case 'admin_update_special_app': {
      require_admin();
      $id    = (int)($input['id'] ?? 0);
      $value = (float)($input['value'] ?? 0);
      if ($id <= 0)    fail('Invalid app ID');
      if ($value <= 0) fail('Value must be greater than 0');
      pdo()->prepare("UPDATE special_apps SET value=? WHERE id=?")->execute([$value, $id]);
      json_out(['ok' => true]);
      break;
    }

    case 'admin_seed_special_apps': {
      require_admin();
      // Only seed if table is empty
      $count = (int)pdo()->query("SELECT COUNT(*) FROM special_apps")->fetchColumn();
      if ($count > 0) { json_out(['ok' => true, 'seeded' => 0]); break; }
      $apps = [
        ['Apple','⭐','https://cdn.simpleicons.org/apple/999999',180.00],
        ['Google','⭐','https://cdn.simpleicons.org/google/4285F4',200.00],
        ['Microsoft','⭐','https://cdn.simpleicons.org/microsoft/00A4EF',250.00],
        ['Amazon','⭐','https://cdn.simpleicons.org/amazon/FF9900',300.00],
        ['Meta','⭐','https://cdn.simpleicons.org/meta/0082FB',350.00],
        ['Netflix','⭐','https://cdn.simpleicons.org/netflix/E50914',400.00],
        ['Tesla','⭐','https://cdn.simpleicons.org/tesla/CC0000',500.00],
        ['Samsung','⭐','https://cdn.simpleicons.org/samsung/1428A0',550.00],
        ['Nvidia','⭐','https://cdn.simpleicons.org/nvidia/76B900',600.00],
        ['Alibaba','⭐','https://cdn.simpleicons.org/alibaba/FF6A00',650.00],
        ['Tencent','⭐','https://cdn.simpleicons.org/tencentqq/1DAAFA',700.00],
        ['ByteDance','⭐','https://cdn.simpleicons.org/tiktok/000000',750.00],
        ['Uber','⭐','https://cdn.simpleicons.org/uber/000000',800.00],
        ['Airbnb','⭐','https://cdn.simpleicons.org/airbnb/FF5A5F',850.00],
        ['Shopify','⭐','https://cdn.simpleicons.org/shopify/7AB55C',900.00],
        ['Spotify','⭐','https://cdn.simpleicons.org/spotify/1DB954',950.00],
        ['Twitter','⭐','https://cdn.simpleicons.org/x/000000',1000.00],
        ['LinkedIn','⭐','https://cdn.simpleicons.org/linkedin/0A66C2',1100.00],
        ['Snapchat','⭐','https://cdn.simpleicons.org/snapchat/FFFC00',1200.00],
        ['Pinterest','⭐','https://cdn.simpleicons.org/pinterest/BD081C',1300.00],
        ['Reddit','⭐','https://cdn.simpleicons.org/reddit/FF4500',1400.00],
        ['Discord','⭐','https://cdn.simpleicons.org/discord/5865F2',1500.00],
        ['Zoom','⭐','https://cdn.simpleicons.org/zoom/2D8CFF',1600.00],
        ['Slack','⭐','https://cdn.simpleicons.org/slack/4A154B',1700.00],
        ['Dropbox','⭐','https://cdn.simpleicons.org/dropbox/0061FF',1800.00],
        ['Stripe','⭐','https://cdn.simpleicons.org/stripe/635BFF',1900.00],
        ['Coinbase','⭐','https://cdn.simpleicons.org/coinbase/0052FF',2000.00],
        ['Binance','⭐','https://cdn.simpleicons.org/binance/F0B90B',2200.00],
        ['PayPal','⭐','https://cdn.simpleicons.org/paypal/00457C',2500.00],
        ['Square','⭐','https://cdn.simpleicons.org/square/000000',2700.00],
        ['Robinhood','⭐','https://cdn.simpleicons.org/robinhood/00C805',3000.00],
        ['DoorDash','⭐','https://cdn.simpleicons.org/doordash/FF3008',3200.00],
        ['Instacart','⭐','https://cdn.simpleicons.org/instacart/43B02A',3500.00],
        ['Lyft','⭐','https://cdn.simpleicons.org/lyft/FF00BF',3800.00],
        ['Grubhub','⭐','https://cdn.simpleicons.org/grubhub/F63440',4000.00],
        ['Twitch','⭐','https://cdn.simpleicons.org/twitch/9146FF',4500.00],
        ['Epic Games','⭐','https://cdn.simpleicons.org/epicgames/313131',5000.00],
        ['Steam','⭐','https://cdn.simpleicons.org/steam/000000',5500.00],
        ['Roblox','⭐','https://cdn.simpleicons.org/roblox/E20338',6000.00],
        ['OpenAI','⭐','https://cdn.simpleicons.org/openai/412991',6500.00],
        ['Anthropic','⭐','https://cdn.simpleicons.org/anthropic/191919',7000.00],
        ['SpaceX','⭐','https://cdn.simpleicons.org/spacex/000000',7500.00],
        ['Palantir','⭐','https://cdn.simpleicons.org/palantir/101113',8000.00],
        ['Salesforce','⭐','https://cdn.simpleicons.org/salesforce/00A1E0',8500.00],
        ['Oracle','⭐','https://cdn.simpleicons.org/oracle/F80000',9000.00],
        ['SAP','⭐','https://cdn.simpleicons.org/sap/0FAAFF',9500.00],
        ['Adobe','⭐','https://cdn.simpleicons.org/adobe/FF0000',10000.00],
        ['Visa','⭐','https://cdn.simpleicons.org/visa/1A1F71',12000.00],
        ['Mastercard','⭐','https://cdn.simpleicons.org/mastercard/EB001B',15000.00],
        ['JPMorgan','⭐','https://cdn.simpleicons.org/jpmorgan/003087',20000.00],
      ];
      $ins = pdo()->prepare("INSERT INTO special_apps(name,icon_emoji,icon_url,value) VALUES(?,?,?,?)");
      foreach ($apps as $a) {
        $ins->execute([$a[0], $a[1], $a[2], $a[3]]);
      }
      json_out(['ok' => true, 'seeded' => count($apps)]);
      break;
    }

    case 'admin_delete_special_app': {
      require_admin();
      $id = (int)($input['id'] ?? 0);
      if ($id <= 0) fail('Invalid ID');
      // Remove any orders referencing this app first
      pdo()->prepare("DELETE FROM user_consecutive_orders WHERE special_app_id = ?")->execute([$id]);
      pdo()->prepare("DELETE FROM special_apps WHERE id = ?")->execute([$id]);
      json_out(['ok' => true]);
      break;
    }

    case 'admin_set_consecutive_order': {
      require_admin();
      $userId        = (int)($input['user_id'] ?? 0);
      $specialAppId  = (int)($input['special_app_id'] ?? 0);
      $specialAppId2 = (int)($input['special_app_id2'] ?? 0);
      $position      = (int)($input['position'] ?? 1);
      $setNumber     = (int)($input['set_number'] ?? 1);
      if ($userId <= 0)       fail('Invalid user ID');
      if ($specialAppId <= 0) fail('Select at least one special app');
      if ($position < 1)      fail('Position must be at least 1');
      if ($setNumber !== 1 && $setNumber !== 2) $setNumber = 1;
      if (!get_user_by_id($userId)) fail('User not found');
      $app2 = $specialAppId2 > 0 ? $specialAppId2 : null;
      pdo()->prepare("INSERT INTO user_consecutive_orders(user_id,special_app_id,special_app_id2,position,set_number,second_delivered)
          VALUES(?,?,?,?,?,0)
          ON DUPLICATE KEY UPDATE special_app_id=VALUES(special_app_id),special_app_id2=VALUES(special_app_id2),
          position=VALUES(position),set_number=VALUES(set_number),second_delivered=0")
          ->execute([$userId,$specialAppId,$app2,$position,$setNumber]);
      json_out(['ok' => true]);
      break;
    }

    case 'reset_daily_profit': {
      // Called client-side at midnight (user's local time).
      // daily_profit is now computed live from ad_views, so this is a no-op
      // kept for backward compatibility. The DB column is no longer the source of truth.
      $userId = require_login();
      pdo()->prepare("UPDATE users SET daily_profit=0.00, today_uploads=0 WHERE id=?")->execute([$userId]);
      json_out(['ok' => true]);
      break;
    }

    case 'admin_clear_consecutive_order': {
      require_admin();
      $userId = (int)($input['user_id'] ?? 0);
      if ($userId <= 0) fail('Invalid user ID');
      pdo()->prepare("DELETE FROM user_consecutive_orders WHERE user_id = ?")->execute([$userId]);
      json_out(['ok' => true]);
      break;
    }

    case 'admin_ip_logs': {
      require_admin();
      $stmt = pdo()->query("SELECT * FROM ip_logs ORDER BY created_at DESC LIMIT 100");
      $rows = $stmt->fetchAll();
      json_out(['ok' => true, 'logs' => $rows]);
      break;
    }

    case 'admin_seed_extra_apps': {
      require_admin();
      // Only seed if fewer than 110 apps exist
      $count = (int)pdo()->query("SELECT COUNT(*) FROM ads")->fetchColumn();
      if ($count >= 110) { json_out(['ok' => true, 'seeded' => 0]); break; }
      $extra = [
        ['WhatsApp','Social','https://cdn.simpleicons.org/whatsapp/25D366',20.00],
        ['Instagram','Social Media','https://cdn.simpleicons.org/instagram/E4405F',20.26],
        ['TikTok','Social Media','https://cdn.simpleicons.org/tiktok/000000',20.53],
        ['Snapchat','Social Media','https://cdn.simpleicons.org/snapchat/FFFC00',20.79],
        ['Twitter','Social Media','https://cdn.simpleicons.org/x/000000',21.05],
        ['BeReal','Social Media','https://cdn.simpleicons.org/bereal/000000',21.32],
        ['Clubhouse','Social Media','https://cdn.simpleicons.org/clubhouse/F3E8D0',21.58],
        ['Tumblr','Social Media','https://cdn.simpleicons.org/tumblr/35465C',21.84],
        ['MeWe','Social Media','https://cdn.simpleicons.org/mewe/FF0077',22.11],
        ['Vero','Social Media','https://cdn.simpleicons.org/vero/1B2C4B',22.37],
        ['Google Photos','Cloud','https://cdn.simpleicons.org/googlephotos/4285F4',22.63],
        ['iCloud','Cloud','https://cdn.simpleicons.org/icloud/3693F3',22.89],
        ['Box','Cloud','https://cdn.simpleicons.org/box/0061D5',23.16],
        ['pCloud','Cloud','https://cdn.simpleicons.org/pcloud/1DACE9',23.42],
        ['Mega','Cloud','https://cdn.simpleicons.org/mega/D9272E',23.68],
        ['WeTransfer','Cloud','https://cdn.simpleicons.org/wetransfer/000000',23.95],
        ['Sync','Cloud','https://cdn.simpleicons.org/syncthing/0891D1',24.21],
        ['Tresorit','Cloud','https://cdn.simpleicons.org/tresorit/5F259F',24.47],
        ['Internxt','Cloud','https://cdn.simpleicons.org/internxt/0BFFC6',24.74],
        ['Filen','Cloud','https://cdn.simpleicons.org/filen/4B5563',25.00],
        ['Spotify','Music','https://cdn.simpleicons.org/spotify/1DB954',25.26],
        ['SoundCloud','Music','https://cdn.simpleicons.org/soundcloud/FF5500',25.53],
        ['Apple Music','Music','https://cdn.simpleicons.org/applemusic/FA243C',25.79],
        ['Tidal','Music','https://cdn.simpleicons.org/tidal/000000',26.05],
        ['Deezer','Music','https://cdn.simpleicons.org/deezer/FEAA2D',26.32],
        ['Pandora','Music','https://cdn.simpleicons.org/pandora/224099',26.58],
        ['iHeartRadio','Music','https://cdn.simpleicons.org/iheartradio/C6002B',26.84],
        ['Audiomack','Music','https://cdn.simpleicons.org/audiomack/FFA500',27.11],
        ['Mixcloud','Music','https://cdn.simpleicons.org/mixcloud/52AAD8',27.37],
        ['Bandcamp','Music','https://cdn.simpleicons.org/bandcamp/1DA0C3',27.63],
        ['YouTube','Video','https://cdn.simpleicons.org/youtube/FF0000',27.89],
        ['Netflix','Video','https://cdn.simpleicons.org/netflix/E50914',28.16],
        ['Disney+','Video','https://cdn.simpleicons.org/disneyplus/113CCF',28.42],
        ['HBO Max','Video','https://cdn.simpleicons.org/hbomax/000000',28.68],
        ['Hulu','Video','https://cdn.simpleicons.org/hulu/1CE783',28.95],
        ['Peacock','Video','https://cdn.simpleicons.org/peacock/000000',29.21],
        ['Paramount+','Video','https://cdn.simpleicons.org/paramountplus/0064FF',29.47],
        ['Apple TV+','Video','https://cdn.simpleicons.org/appletv/000000',29.74],
        ['Crunchyroll','Video','https://cdn.simpleicons.org/crunchyroll/F47521',30.00],
        ['Plex','Video','https://cdn.simpleicons.org/plex/E5A00D',30.26],
        ['Duolingo','Education','https://cdn.simpleicons.org/duolingo/58CC71',30.53],
        ['Khan Academy','Education','https://cdn.simpleicons.org/khanacademy/14BF96',30.79],
        ['Coursera','Education','https://cdn.simpleicons.org/coursera/0056D2',31.05],
        ['Udemy','Education','https://cdn.simpleicons.org/udemy/A435F0',31.32],
        ['Skillshare','Education','https://cdn.simpleicons.org/skillshare/00FF88',31.58],
        ['Codecademy','Education','https://cdn.simpleicons.org/codecademy/1F4056',31.84],
        ['edX','Education','https://cdn.simpleicons.org/edx/02262B',32.11],
        ['Brilliant','Education','https://cdn.simpleicons.org/brilliant/FF6B35',32.37],
        ['Chegg','Education','https://cdn.simpleicons.org/chegg/F58220',32.63],
        ['Quizlet','Education','https://cdn.simpleicons.org/quizlet/4257B2',32.89],
        ['Notion','Productivity','https://cdn.simpleicons.org/notion/000000',33.16],
        ['Trello','Productivity','https://cdn.simpleicons.org/trello/0052CC',33.42],
        ['Asana','Productivity','https://cdn.simpleicons.org/asana/F06A6A',33.68],
        ['Monday.com','Productivity','https://cdn.simpleicons.org/mondaydotcom/FF3D57',33.95],
        ['ClickUp','Productivity','https://cdn.simpleicons.org/clickup/7B68EE',34.21],
        ['Todoist','Productivity','https://cdn.simpleicons.org/todoist/DB4035',34.47],
        ['Evernote','Productivity','https://cdn.simpleicons.org/evernote/00C853',34.74],
        ['Bear','Productivity','https://cdn.simpleicons.org/bear/FDA737',35.00],
        ['Obsidian','Productivity','https://cdn.simpleicons.org/obsidian/7C3AED',35.26],
        ['Roam Research','Productivity','https://cdn.simpleicons.org/roamresearch/343A40',35.53],
        ['Venmo','Finance','https://cdn.simpleicons.org/venmo/008CFF',35.79],
        ['Cash App','Finance','https://cdn.simpleicons.org/cashapp/00C244',36.05],
        ['Revolut','Finance','https://cdn.simpleicons.org/revolut/0075EB',36.32],
        ['Wise','Finance','https://cdn.simpleicons.org/wise/00B9FF',36.58],
        ['Monzo','Finance','https://cdn.simpleicons.org/monzo/FF3464',36.84],
        ['N26','Finance','https://cdn.simpleicons.org/n26/47D7AC',37.11],
        ['Chime','Finance','https://cdn.simpleicons.org/chime/1EC677',37.37],
        ['Robinhood','Finance','https://cdn.simpleicons.org/robinhood/00C805',37.63],
        ['Webull','Finance','https://cdn.simpleicons.org/webull/1DACD6',37.89],
        ['Acorns','Finance','https://cdn.simpleicons.org/acorns/84BC43',38.16],
        ['Calm','Productivity','https://cdn.simpleicons.org/calm/4A90E2',38.42],
        ['Headspace','Productivity','https://cdn.simpleicons.org/headspace/F47D31',38.68],
        ['Peloton','Productivity','https://cdn.simpleicons.org/peloton/FF0000',38.95],
        ['MyFitnessPal','Productivity','https://cdn.simpleicons.org/myfitnesspal/0066CC',39.21],
        ['Strava','Productivity','https://cdn.simpleicons.org/strava/FC4C02',39.47],
        ['Nike Run Club','Productivity','https://cdn.simpleicons.org/nike/111111',39.74],
        ['Garmin Connect','Productivity','https://cdn.simpleicons.org/garmin/007CC3',40.00],
        ['Whoop','Productivity','https://cdn.simpleicons.org/whoop/000000',40.26],
        ['Oura','Productivity','https://cdn.simpleicons.org/oura/000000',40.53],
        ['Noom','Productivity','https://cdn.simpleicons.org/noom/4CAF50',40.79],
        ['DoorDash','Food','https://cdn.simpleicons.org/doordash/FF3008',41.05],
        ['Uber Eats','Food','https://cdn.simpleicons.org/ubereats/06C167',41.32],
        ['Instacart','Food','https://cdn.simpleicons.org/instacart/43B02A',41.58],
        ['Deliveroo','Food','https://cdn.simpleicons.org/deliveroo/00CCBC',41.84],
        ['Rappi','Food','https://cdn.simpleicons.org/rappi/FF441F',42.11],
        ['Zomato','Food','https://cdn.simpleicons.org/zomato/E23744',42.37],
        ['OpenTable','Food','https://cdn.simpleicons.org/opentable/DA3743',42.63],
        ['Yelp','Food','https://cdn.simpleicons.org/yelp/FF1A1A',42.89],
        ['Airbnb','Travel','https://cdn.simpleicons.org/airbnb/FF5A5F',43.16],
        ['Booking.com','Travel','https://cdn.simpleicons.org/bookingdotcom/003580',43.42],
        ['Expedia','Travel','https://cdn.simpleicons.org/expedia/00355F',43.68],
        ['Kayak','Travel','https://cdn.simpleicons.org/kayak/FF690A',43.95],
        ['Hopper','Travel','https://cdn.simpleicons.org/hopper/6B3FA0',44.21],
        ['TripAdvisor','Travel','https://cdn.simpleicons.org/tripadvisor/00AF87',44.47],
        ['Google Maps','Travel','https://cdn.simpleicons.org/googlemaps/4285F4',44.74],
        ['Waze','Travel','https://cdn.simpleicons.org/waze/05C8F7',45.00],
        ['Lyft','Travel','https://cdn.simpleicons.org/lyft/FF00BF',20.00],
        ['Grab','Travel','https://cdn.simpleicons.org/grab/00B14F',20.00],
      ];
      $ins = pdo()->prepare("INSERT INTO ads(name,category,value,icon_emoji,icon_url,duration,views,status,description) VALUES(?,?,?,?,?,30,0,'active',?)");
      $seeded = 0;
      foreach ($extra as $a) {
        try {
          $ins->execute([$a[0],$a[1],$a[3],'📱',$a[2],$a[0].' — '.($a[1]).' app']);
          $seeded++;
        } catch (Throwable $e) { /* skip duplicates */ }
      }
      json_out(['ok' => true, 'seeded' => $seeded]);
      break;
    }

    default:
      fail('Unknown action', 404);
  }

} catch (Throwable $e) {
  json_out(['ok' => false, 'error' => $e->getMessage()], 500);
}
?>