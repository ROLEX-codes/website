<?php
// setup_db.php - Run this once to create the database and tables

$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'adpay';

echo "Setting up Moburst Database...\n\n";

try {
    // Connect without database
    $pdo = new PDO("mysql:host={$DB_HOST}", $DB_USER, $DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Check connection
    echo "✅ Connected to MySQL server\n";
    
    // Create database
    $pdo->exec("CREATE DATABASE IF NOT EXISTS {$DB_NAME} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "✅ Database '{$DB_NAME}' created successfully\n";
    
    // Use the database
    $pdo->exec("USE {$DB_NAME}");
    
    // Read and execute schema.sql
    if (file_exists(__DIR__ . '/schema.sql')) {
        $schema = file_get_contents(__DIR__ . '/schema.sql');
        $pdo->exec($schema);
        echo "✅ Tables created successfully\n";
    } else {
        echo "⚠️ schema.sql not found. Please run the schema manually.\n";
    }
    
    // Seed demo data if needed
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM users");
    $userCount = $stmt->fetch()['count'];
    
    if ($userCount == 0) {
        // Insert demo admin
        $pdo->exec("INSERT INTO users (id, name, email, phone, password, withdraw_password, invitation_code, balance, ads_watched, total_earned, referrals, tier, joined, status, role) 
                   VALUES (99, 'Admin', 'admin@adpay.com', '+1-800-000-0000', '12345678', '000000', 'ADMIN6', 0, 0, 0, 0, 'Admin', CURDATE(), 'active', 'admin')");
        
        // Insert demo users
        $pdo->exec("INSERT INTO users (name, email, phone, password, withdraw_password, invitation_code, balance, tier, joined, status, role) VALUES
                   ('Ashley Kim', 'ashley@example.com', '+1-512-345-6789', 'password', 'pin123', 'ASH001', 47.20, 'Starter', CURDATE(), 'active', 'user'),
                   ('Daniel Morris', 'daniel@example.com', '+1-312-456-7890', 'password', 'pin123', 'DAN002', 22.80, 'Starter', CURDATE(), 'active', 'user'),
                   ('Marcus Torres', 'marcus@example.com', '+1-213-678-9012', 'password', 'pin123', 'MAR004', 98.40, 'Premium', CURDATE(), 'active', 'user')");
        
        echo "✅ Demo data seeded\n";
    }
    
    echo "\n🎉 Database setup complete!\n";
    echo "You can now login with:\n";
    echo "  - Admin: Admin / 12345678\n";
    echo "  - Demo User: Ashley Kim / password\n\n";
    
} catch (PDOException $e) {
    die("❌ Error: " . $e->getMessage() . "\n");
}
?>