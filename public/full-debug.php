<?php
/**
 * Kapsamlı Debug Script
 * Tüm sistem bileşenlerini kontrol eder
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Output buffering
ob_start();

$errors = [];
$warnings = [];
$success = [];

echo '<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistem Debug</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #1a1a2e; color: #fff; padding: 20px; margin: 0; }
        .container { max-width: 1000px; margin: 0 auto; }
        h1 { color: #1a1a1a; border-bottom: 2px solid #1a1a1a; padding-bottom: 10px; }
        h2 { color: #a0a0a0; margin-top: 30px; font-size: 16px; text-transform: uppercase; }
        .card { background: #16213e; border-radius: 12px; padding: 20px; margin: 15px 0; }
        .success { border-left: 4px solid #2ecc71; }
        .error { border-left: 4px solid #e74c3c; }
        .warning { border-left: 4px solid #f39c12; }
        .info { border-left: 4px solid #3498db; }
        .item { padding: 8px 0; border-bottom: 1px solid #2a2a4a; display: flex; align-items: center; gap: 10px; }
        .item:last-child { border-bottom: none; }
        .icon { font-size: 18px; }
        .label { flex: 1; }
        .value { color: #888; font-family: monospace; font-size: 13px; }
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: bold; }
        .badge-success { background: #2ecc71; color: #fff; }
        .badge-error { background: #e74c3c; color: #fff; }
        .badge-warning { background: #f39c12; color: #000; }
        pre { background: #0f0f1a; padding: 15px; border-radius: 8px; overflow-x: auto; font-size: 12px; }
        .btn { display: inline-block; padding: 12px 24px; background: #1a1a1a; color: #fff; text-decoration: none; border-radius: 8px; margin: 5px; }
        .btn:hover { background: #5a6fd6; }
        .btn-danger { background: #e74c3c; }
        .summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px; margin: 20px 0; }
        .summary-item { background: #16213e; padding: 20px; border-radius: 12px; text-align: center; }
        .summary-number { font-size: 32px; font-weight: bold; }
        .summary-label { color: #888; font-size: 14px; }
    </style>
</head>
<body>
<div class="container">
    <h1>Sistem Debug Paneli</h1>';

// ==================== 1. PHP BİLGİLERİ ====================
echo '<h2>1. PHP Ortamı</h2>';
echo '<div class="card info">';
echo '<div class="item"><span class="icon">-</span><span class="label">PHP Versiyonu</span><span class="value">' . phpversion() . '</span></div>';
echo '<div class="item"><span class="icon">-</span><span class="label">Server</span><span class="value">' . ($_SERVER['SERVER_SOFTWARE'] ?? 'Bilinmiyor') . '</span></div>';
echo '<div class="item"><span class="icon">-</span><span class="label">Document Root</span><span class="value">' . ($_SERVER['DOCUMENT_ROOT'] ?? 'Bilinmiyor') . '</span></div>';
echo '</div>';

// ==================== 2. CONFIG KONTROLÜ ====================
echo '<h2>2. Config Dosyaları</h2>';
echo '<div class="card">';

$configFile = dirname(__DIR__) . '/config/config.php';
$dbConfigFile = dirname(__DIR__) . '/config/database.production.php';

if (file_exists($configFile)) {
    echo '<div class="item"><span class="icon">OK</span><span class="label">config.php</span><span class="badge badge-success">Mevcut</span></div>';
    $success[] = 'config.php mevcut';
} else {
    echo '<div class="item"><span class="icon">X</span><span class="label">config.php</span><span class="badge badge-error">Yok</span></div>';
    $errors[] = 'config.php bulunamadı';
}

if (file_exists($dbConfigFile)) {
    echo '<div class="item"><span class="icon">OK</span><span class="label">database.production.php</span><span class="badge badge-success">Mevcut</span></div>';
    $success[] = 'database.production.php mevcut';
} else {
    echo '<div class="item"><span class="icon">X</span><span class="label">database.production.php</span><span class="badge badge-error">Yok</span></div>';
    $errors[] = 'database.production.php bulunamadı';
}

// Config'i yükle
try {
    require_once $configFile;
    echo '<div class="item"><span class="icon">OK</span><span class="label">Config Yükleme</span><span class="badge badge-success">Başarılı</span></div>';
    $success[] = 'Config yüklendi';
} catch (Exception $e) {
    echo '<div class="item"><span class="icon">X</span><span class="label">Config Yükleme</span><span class="value">' . $e->getMessage() . '</span></div>';
    $errors[] = 'Config yüklenemedi: ' . $e->getMessage();
}
echo '</div>';

// ==================== 3. VERİTABANI KONTROLÜ ====================
echo '<h2>3. Veritabanı</h2>';
echo '<div class="card">';

try {
    $db = Database::getInstance();
    $pdo = $db->getConnection();
    echo '<div class="item"><span class="icon">OK</span><span class="label">Veritabanı Bağlantısı</span><span class="badge badge-success">Başarılı</span></div>';
    $success[] = 'Veritabanı bağlantısı başarılı';
    
    // Tablo kontrolü
    $requiredTables = [
        'users', 'couriers', 'customers', 'deliveries', 'districts',
        'delivery_types', 'delivery_categories', 'vehicle_types',
        'customer_addresses', 'courier_earnings', 'delivery_status_history',
        'notifications', 'settings'
    ];
    
    $existingTables = [];
    $result = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    
    $missingTables = array_diff($requiredTables, $result);
    
    if (empty($missingTables)) {
        echo '<div class="item"><span class="icon">OK</span><span class="label">Tüm Tablolar</span><span class="badge badge-success">' . count($result) . ' tablo mevcut</span></div>';
        $success[] = 'Tüm tablolar mevcut';
    } else {
        echo '<div class="item"><span class="icon">X</span><span class="label">Eksik Tablolar</span><span class="value">' . implode(', ', $missingTables) . '</span></div>';
        $errors[] = 'Eksik tablolar: ' . implode(', ', $missingTables);
    }
    
    // Kritik kolon kontrolü
    $columnChecks = [
        'districts' => ['side'],
        'deliveries' => ['pickup_district'],
    ];
    
    foreach ($columnChecks as $table => $columns) {
        if (!in_array($table, $result)) continue;
        
        $tableColumns = $pdo->query("SHOW COLUMNS FROM {$table}")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($columns as $col) {
            if (!in_array($col, $tableColumns)) {
                echo '<div class="item"><span class="icon">X</span><span class="label">' . $table . '.' . $col . '</span><span class="badge badge-error">Kolon Yok</span></div>';
                $errors[] = "Eksik kolon: {$table}.{$col}";
            }
        }
    }
    
} catch (Exception $e) {
    echo '<div class="item"><span class="icon">X</span><span class="label">Veritabanı Hatası</span><span class="value">' . $e->getMessage() . '</span></div>';
    $errors[] = 'Veritabanı hatası: ' . $e->getMessage();
}
echo '</div>';

// ==================== 4. SESSION KONTROLÜ ====================
echo '<h2>4. Session</h2>';
echo '<div class="card">';

if (session_status() === PHP_SESSION_ACTIVE) {
    echo '<div class="item"><span class="icon">OK</span><span class="label">Session</span><span class="badge badge-success">Aktif</span></div>';
    
    $sessionVars = ['user_id', 'user_role', 'user_email', 'user_name'];
    foreach ($sessionVars as $var) {
        $value = $_SESSION[$var] ?? null;
        if ($value) {
            echo '<div class="item"><span class="icon">OK</span><span class="label">' . $var . '</span><span class="value">' . htmlspecialchars($value) . '</span></div>';
        } else {
            echo '<div class="item"><span class="icon">!</span><span class="label">' . $var . '</span><span class="badge badge-warning">Yok</span></div>';
            if ($var === 'user_role' && isset($_SESSION['user_id'])) {
                $warnings[] = 'Session\'da role bilgisi yok - çıkış yapıp tekrar giriş yapın';
            }
        }
    }
} else {
    echo '<div class="item"><span class="icon">!</span><span class="label">Session</span><span class="badge badge-warning">Aktif Değil</span></div>';
    $warnings[] = 'Session başlatılmamış';
}
echo '</div>';

// ==================== 5. DOSYA/KLASÖR KONTROLÜ ====================
echo '<h2>5. Kritik Dosyalar</h2>';
echo '<div class="card">';

$criticalFiles = [
    '/app/views/layouts/header.php' => 'Header',
    '/app/views/layouts/footer.php' => 'Footer',
    '/app/views/dashboard.php' => 'Dashboard View',
    '/app/views/login.php' => 'Login View',
    '/app/models/User.php' => 'User Model',
    '/app/models/Delivery.php' => 'Delivery Model',
    '/app/models/Courier.php' => 'Courier Model',
    '/app/models/Customer.php' => 'Customer Model',
    '/app/helpers/functions.php' => 'Helper Functions',
    '/public/assets/images/logo/appgorsel.png' => 'App Icon',
];

foreach ($criticalFiles as $file => $name) {
    $fullPath = dirname(__DIR__) . $file;
    if (file_exists($fullPath)) {
        echo '<div class="item"><span class="icon">OK</span><span class="label">' . $name . '</span><span class="value">' . $file . '</span></div>';
    } else {
        echo '<div class="item"><span class="icon">X</span><span class="label">' . $name . '</span><span class="value">' . $file . ' - DOSYA YOK</span></div>';
        $errors[] = "Eksik dosya: {$file}";
    }
}
echo '</div>';

// ==================== 6. VERİ SAYILARI ====================
echo '<h2>6. Veri Sayıları</h2>';
echo '<div class="summary">';

if (isset($db)) {
    try {
        $counts = [
            'Kullanıcı' => $db->fetchOne("SELECT COUNT(*) as c FROM users")['c'] ?? 0,
            'Kurye' => $db->fetchOne("SELECT COUNT(*) as c FROM couriers")['c'] ?? 0,
            'Müşteri' => $db->fetchOne("SELECT COUNT(*) as c FROM customers")['c'] ?? 0,
            'Teslimat' => $db->fetchOne("SELECT COUNT(*) as c FROM deliveries")['c'] ?? 0,
            'İlçe' => $db->fetchOne("SELECT COUNT(*) as c FROM districts")['c'] ?? 0,
        ];
        
        foreach ($counts as $label => $count) {
            $color = $count > 0 ? '#2ecc71' : '#f39c12';
            echo '<div class="summary-item"><div class="summary-number" style="color:' . $color . '">' . $count . '</div><div class="summary-label">' . $label . '</div></div>';
        }
    } catch (Exception $e) {
        echo '<div class="summary-item"><div class="summary-label">Veri sayıları alınamadı</div></div>';
    }
}
echo '</div>';

// ==================== 7. HEADER/FOOTER TEST ====================
echo '<h2>7. View Yükleme Testi</h2>';
echo '<div class="card">';

// Header test
echo '<div class="item"><span class="icon">~</span><span class="label">Header.php yükleniyor...</span>';
try {
    ob_start();
    $pageTitle = 'Debug Test';
    // Header'ı include etmeden önce kontrol
    $headerPath = dirname(__DIR__) . '/app/views/layouts/header.php';
    if (file_exists($headerPath)) {
        // Sadece syntax kontrolü
        $headerContent = file_get_contents($headerPath);
        if ($headerContent !== false) {
            echo '<span class="badge badge-success">Okunabilir</span></div>';
            $success[] = 'Header okunabilir';
        }
    }
    ob_end_clean();
} catch (Exception $e) {
    ob_end_clean();
    echo '<span class="value">Hata: ' . $e->getMessage() . '</span></div>';
    $errors[] = 'Header hatası: ' . $e->getMessage();
} catch (Error $e) {
    ob_end_clean();
    echo '<span class="value">PHP Error: ' . $e->getMessage() . '</span></div>';
    $errors[] = 'Header PHP hatası: ' . $e->getMessage();
}

echo '</div>';

// ==================== 8. DASHBOARD DIRECT TEST ====================
echo '<h2>8. Dashboard Direct Test</h2>';
echo '<div class="card">';

if (isset($_SESSION['user_role'])) {
    $role = $_SESSION['user_role'];
    echo '<div class="item"><span class="icon">U</span><span class="label">Role</span><span class="value">' . $role . '</span></div>';
    
    try {
        if ($role === 'admin') {
            // Admin queries
            $tests = [
                'Toplam Teslimat' => "SELECT COUNT(*) as c FROM deliveries",
                'Bekleyen' => "SELECT COUNT(*) as c FROM deliveries WHERE status = 'planned'",
                'Aktif Kuryeler' => "SELECT COUNT(*) as c FROM couriers WHERE is_active = 1",
                'Müşteriler' => "SELECT COUNT(*) as c FROM customers",
            ];
            
            foreach ($tests as $name => $sql) {
                $result = $db->fetchOne($sql);
                echo '<div class="item"><span class="icon">OK</span><span class="label">' . $name . '</span><span class="value">' . ($result['c'] ?? $result['count'] ?? 0) . '</span></div>';
            }
            $success[] = 'Admin dashboard sorguları başarılı';
            
        } elseif ($role === 'courier') {
            $courierModel = new Courier();
            $courier = $courierModel->findByUserId($_SESSION['user_id']);
            if ($courier) {
                echo '<div class="item"><span class="icon">OK</span><span class="label">Kurye Kaydı</span><span class="value">ID: ' . $courier['id'] . '</span></div>';
                $success[] = 'Kurye kaydı bulundu';
            } else {
                echo '<div class="item"><span class="icon">X</span><span class="label">Kurye Kaydı</span><span class="badge badge-error">Bulunamadı</span></div>';
                $errors[] = 'Kurye kaydı bulunamadı';
            }
        }
    } catch (Exception $e) {
        echo '<div class="item"><span class="icon">X</span><span class="label">Sorgu Hatası</span><span class="value">' . $e->getMessage() . '</span></div>';
        $errors[] = 'Dashboard sorgu hatası: ' . $e->getMessage();
    }
} else {
    echo '<div class="item"><span class="icon">!</span><span class="label">Giriş Yapılmamış</span><span class="badge badge-warning">Session boş</span></div>';
    $warnings[] = 'Giriş yapılmamış';
}
echo '</div>';

// ==================== ÖZET ====================
echo '<h2>Özet</h2>';
echo '<div class="summary">';
echo '<div class="summary-item" style="border-left:4px solid #2ecc71"><div class="summary-number" style="color:#2ecc71">' . count($success) . '</div><div class="summary-label">Başarılı</div></div>';
echo '<div class="summary-item" style="border-left:4px solid #f39c12"><div class="summary-number" style="color:#f39c12">' . count($warnings) . '</div><div class="summary-label">Uyarı</div></div>';
echo '<div class="summary-item" style="border-left:4px solid #e74c3c"><div class="summary-number" style="color:#e74c3c">' . count($errors) . '</div><div class="summary-label">Hata</div></div>';
echo '</div>';

if (!empty($errors)) {
    echo '<div class="card error"><h3>Hatalar</h3>';
    foreach ($errors as $err) {
        echo '<div class="item"><span class="icon">•</span><span class="label">' . $err . '</span></div>';
    }
    echo '</div>';
}

if (!empty($warnings)) {
    echo '<div class="card warning"><h3>Uyarılar</h3>';
    foreach ($warnings as $warn) {
        echo '<div class="item"><span class="icon">•</span><span class="label">' . $warn . '</span></div>';
    }
    echo '</div>';
}

// ==================== EYLEMLER ====================
echo '<h2>Eylemler</h2>';
echo '<div style="margin:20px 0;">';
echo '<a href="fix-database.php" class="btn">Veritabanını Düzelt</a>';
echo '<a href="setup-accounts.php" class="btn">Hesap Oluştur</a>';
echo '<a href="logout.php" class="btn btn-danger">Çıkış Yap</a>';
echo '<a href="login.php" class="btn">Giriş Yap</a>';
echo '<a href="dashboard.php" class="btn">Dashboard</a>';
echo '</div>';

echo '</div></body></html>';
