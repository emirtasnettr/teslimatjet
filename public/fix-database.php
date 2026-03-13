<?php
/**
 * Veritabanı Düzeltme Script
 * Eksik tabloları ve kolonları ekler
 */

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once dirname(__DIR__) . '/config/config.php';

if (!isset($_GET['confirm']) || $_GET['confirm'] !== 'yes') {
    die('
    <html>
    <head><title>Veritabanı Düzeltme</title></head>
    <body style="font-family: Arial, sans-serif; padding: 40px; background: #f5f5f5;">
        <div style="max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">
            <h2 style="color: #1a1a1a;">Veritabanı Düzeltme</h2>
            <p>Bu script eksik tabloları ve kolonları ekleyecek:</p>
            <ul>
                <li>delivery_types tablosu</li>
                <li>delivery_categories tablosu</li>
                <li>vehicle_types tablosu</li>
                <li>notifications tablosu</li>
                <li>settings tablosu</li>
                <li>districts.side kolonu</li>
            </ul>
            <a href="?confirm=yes" style="display: inline-block; background: #1a1a1a; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; margin-top: 10px;">Düzeltmeleri Uygula</a>
        </div>
    </body>
    </html>
    ');
}

$db = Database::getInstance();
$pdo = $db->getConnection();
$results = [];

try {
    // 1. delivery_types tablosu
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `delivery_types` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `name` varchar(100) NOT NULL,
          `slug` varchar(100) NOT NULL,
          `description` text DEFAULT NULL,
          `icon` varchar(50) DEFAULT 'fa-box',
          `color` varchar(20) DEFAULT '#1a1a1a',
          `estimated_minutes` int(11) DEFAULT 60,
          `base_price` decimal(10,2) DEFAULT 0.00,
          `is_active` tinyint(1) NOT NULL DEFAULT 1,
          `sort_order` int(11) DEFAULT 0,
          `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `slug` (`slug`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $results[] = "OK delivery_types tablosu oluşturuldu";
    
    // extra_fee kolonu yoksa ekle (Teslimat Tipleri ek ücret düzenlemesi için)
    try {
        $pdo->exec("ALTER TABLE delivery_types ADD COLUMN extra_fee DECIMAL(10,2) DEFAULT 0.00 AFTER base_price");
        $results[] = "OK delivery_types.extra_fee kolonu eklendi";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate column') === false) {
            throw $e;
        }
    }
    
    // Varsayılan veriler
    $typeCount = $pdo->query("SELECT COUNT(*) FROM delivery_types")->fetchColumn();
    if ($typeCount == 0) {
        $pdo->exec("
            INSERT INTO delivery_types (name, slug, icon, color, estimated_minutes, base_price, sort_order) VALUES
            ('Standart Teslimat', 'standard', 'fa-box', '#3498db', 120, 50.00, 1),
            ('Express Teslimat', 'express', 'fa-bolt', '#e74c3c', 60, 100.00, 2),
            ('Aynı Gün Teslimat', 'same-day', 'fa-clock', '#f39c12', 240, 75.00, 3),
            ('Planlı Teslimat', 'scheduled', 'fa-calendar', '#9b59b6', 480, 45.00, 4)
        ");
        $results[] = "OK delivery_types varsayılan veriler eklendi";
    }
    
    // 2. delivery_categories tablosu
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `delivery_categories` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `name` varchar(100) NOT NULL,
          `slug` varchar(100) NOT NULL,
          `description` text DEFAULT NULL,
          `icon` varchar(50) DEFAULT 'fa-cube',
          `color` varchar(20) DEFAULT '#1a1a1a',
          `is_active` tinyint(1) NOT NULL DEFAULT 1,
          `sort_order` int(11) DEFAULT 0,
          `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `slug` (`slug`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $results[] = "OK delivery_categories tablosu oluşturuldu";
    
    // Varsayılan veriler
    $catCount = $pdo->query("SELECT COUNT(*) FROM delivery_categories")->fetchColumn();
    if ($catCount == 0) {
        $pdo->exec("
            INSERT INTO delivery_categories (name, slug, icon, color, sort_order) VALUES
            ('Yemek', 'food', 'fa-utensils', '#e74c3c', 1),
            ('Döküman', 'document', 'fa-file-alt', '#3498db', 2),
            ('Paket', 'package', 'fa-box', '#f39c12', 3),
            ('Elektronik', 'electronics', 'fa-laptop', '#9b59b6', 4),
            ('Giyim', 'clothing', 'fa-tshirt', '#1abc9c', 5),
            ('Diğer', 'other', 'fa-cube', '#95a5a6', 6)
        ");
        $results[] = "OK delivery_categories varsayılan veriler eklendi";
    }
    
    // 3. vehicle_types tablosu
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `vehicle_types` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `name` varchar(100) NOT NULL,
          `slug` varchar(100) NOT NULL,
          `description` text DEFAULT NULL,
          `icon` varchar(50) DEFAULT 'fa-car',
          `color` varchar(20) DEFAULT '#1a1a1a',
          `max_weight` decimal(10,2) DEFAULT NULL,
          `price_multiplier` decimal(5,2) DEFAULT 1.00,
          `is_active` tinyint(1) NOT NULL DEFAULT 1,
          `sort_order` int(11) DEFAULT 0,
          `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `slug` (`slug`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $results[] = "OK vehicle_types tablosu oluşturuldu";
    
    // Varsayılan veriler
    $vehCount = $pdo->query("SELECT COUNT(*) FROM vehicle_types")->fetchColumn();
    if ($vehCount == 0) {
        $pdo->exec("
            INSERT INTO vehicle_types (name, slug, icon, color, max_weight, price_multiplier, sort_order) VALUES
            ('Motorsiklet', 'motorcycle', 'fa-motorcycle', '#e74c3c', 20.00, 1.00, 1),
            ('Otomobil', 'car', 'fa-car', '#3498db', 100.00, 1.50, 2),
            ('Minivan', 'minivan', 'fa-shuttle-van', '#f39c12', 300.00, 2.00, 3),
            ('Kamyonet', 'pickup', 'fa-truck-pickup', '#9b59b6', 1000.00, 3.00, 4)
        ");
        $results[] = "OK vehicle_types varsayılan veriler eklendi";
    }
    
    // 4. notifications tablosu
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `notifications` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `user_id` int(11) NOT NULL,
          `title` varchar(255) NOT NULL,
          `message` text NOT NULL,
          `type` varchar(50) DEFAULT 'info',
          `link` varchar(500) DEFAULT NULL,
          `is_read` tinyint(1) NOT NULL DEFAULT 0,
          `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `user_id` (`user_id`),
          KEY `is_read` (`is_read`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $results[] = "OK notifications tablosu oluşturuldu";
    
    // 5. settings tablosu
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `settings` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `setting_key` varchar(100) NOT NULL,
          `setting_value` text DEFAULT NULL,
          `setting_group` varchar(50) DEFAULT 'general',
          `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `setting_key` (`setting_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $results[] = "OK settings tablosu oluşturuldu";
    
    // Varsayılan ayarlar
    $setCount = $pdo->query("SELECT COUNT(*) FROM settings")->fetchColumn();
    if ($setCount == 0) {
        $pdo->exec("
            INSERT INTO settings (setting_key, setting_value, setting_group) VALUES
            ('site_name', 'Point Kurye', 'general'),
            ('site_email', 'info@pointhub.com.tr', 'general'),
            ('site_phone', '+90 555 123 4567', 'general'),
            ('default_courier_commission', '70', 'delivery'),
            ('min_delivery_fee', '30', 'delivery'),
            ('currency', 'TRY', 'general')
        ");
        $results[] = "OK settings varsayılan veriler eklendi";
    }
    
    // 6. delivery_fees tablosu
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `delivery_fees` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `district_id` int(11) NOT NULL,
          `fee_amount` decimal(10,2) NOT NULL DEFAULT 50.00,
          `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `district_id` (`district_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $results[] = "OK delivery_fees tablosu oluşturuldu";
    
    // 7. districts.is_active kolonu
    $columns = $pdo->query("SHOW COLUMNS FROM districts LIKE 'is_active'")->fetchAll();
    if (empty($columns)) {
        $pdo->exec("ALTER TABLE districts ADD COLUMN `is_active` tinyint(1) NOT NULL DEFAULT 1 AFTER `name`");
        $results[] = "OK districts.is_active kolonu eklendi";
    }
    
    // 8. districts.side kolonu
    $columns = $pdo->query("SHOW COLUMNS FROM districts LIKE 'side'")->fetchAll();
    if (empty($columns)) {
        $pdo->exec("ALTER TABLE districts ADD COLUMN `side` ENUM('european', 'asian') DEFAULT 'european' AFTER `is_active`");
        $results[] = "OK districts.side kolonu eklendi";
        
        // İstanbul ilçelerini güncelle
        $pdo->exec("
            UPDATE districts SET side = 'asian' WHERE name IN (
                'Adalar', 'Ataşehir', 'Beykoz', 'Çekmeköy', 'Kadıköy', 'Kartal', 
                'Maltepe', 'Pendik', 'Sancaktepe', 'Sultanbeyli', 'Şile', 'Tuzla', 
                'Ümraniye', 'Üsküdar'
            )
        ");
        $pdo->exec("
            UPDATE districts SET side = 'european' WHERE side IS NULL OR side = ''
        ");
        $results[] = "OK İlçe yakası bilgileri güncellendi";
    } else {
        $results[] = "OK districts.side kolonu zaten mevcut";
    }
    
    // 9. deliveries.pickup_district kolonu
    $columns = $pdo->query("SHOW COLUMNS FROM deliveries LIKE 'pickup_district'")->fetchAll();
    if (empty($columns)) {
        $pdo->exec("ALTER TABLE deliveries ADD COLUMN `pickup_district` varchar(100) DEFAULT NULL AFTER `pickup_contact_phone`");
        $results[] = "OK deliveries.pickup_district kolonu eklendi";
    } else {
        $results[] = "OK deliveries.pickup_district kolonu zaten mevcut";
    }
    
    // 7. Session'daki role sorununu kontrol et
    $results[] = "Session Düzeltme:";
    $results[] = "OK Eğer giriş yaptıktan sonra role sorunu yaşıyorsanız, çıkış yapıp tekrar giriş yapın.";
    
    $success = true;
    
} catch (Exception $e) {
    $results[] = "Hata: " . $e->getMessage();
    $success = false;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Veritabanı Düzeltme Sonuçları</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: linear-gradient(135deg, #1a1a1a 0%, #1a1a1a 100%); min-height: 100vh; padding: 40px 20px; margin: 0; }
        .container { max-width: 700px; margin: 0 auto; background: white; padding: 40px; border-radius: 16px; box-shadow: 0 20px 60px rgba(0,0,0,0.3); }
        h1 { color: #1a1a2e; margin-bottom: 30px; }
        .result-item { padding: 12px 16px; margin: 8px 0; background: #f8f9fa; border-radius: 8px; font-size: 14px; }
        .btn { display: inline-block; background: #1a1a1a; color: white; padding: 14px 28px; text-decoration: none; border-radius: 8px; margin: 10px 10px 10px 0; font-weight: 600; }
        .btn:hover { opacity: 0.9; }
        .btn-secondary { background: #6c757d; }
    </style>
</head>
<body>
    <div class="container">
        <h1><?= $success ? 'Veritabanı Düzeltildi!' : 'Bazı Hatalar Oluştu' ?></h1>
        
        <?php foreach ($results as $result): ?>
            <?php if ($result): ?>
                <div class="result-item"><?= $result ?></div>
            <?php endif; ?>
        <?php endforeach; ?>
        
        <div style="margin-top: 30px;">
            <a href="logout.php" class="btn btn-secondary">Çıkış Yap</a>
            <a href="login.php" class="btn">Giriş Yap</a>
            <a href="debug.php" class="btn btn-secondary">Tekrar Kontrol Et</a>
        </div>
    </div>
</body>
</html>
