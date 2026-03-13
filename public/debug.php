<?php
/**
 * Debug Script - Hata Tespiti
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "<h2>Debug - Hata Tespiti</h2>";
echo "<pre style='background:#f5f5f5;padding:20px;border-radius:8px;'>";

// 1. Config yükleme
echo "1. Config yükleniyor...\n";
try {
    require_once dirname(__DIR__) . '/config/config.php';
    echo "   OK Config yüklendi\n\n";
} catch (Exception $e) {
    echo "   HATA: Config hatası: " . $e->getMessage() . "\n\n";
    exit;
}

// 2. Veritabanı bağlantısı
echo "2. Veritabanı bağlantısı test ediliyor...\n";
try {
    $db = Database::getInstance();
    echo "   OK Veritabanı bağlantısı başarılı\n\n";
} catch (Exception $e) {
    echo "   HATA: Veritabanı hatası: " . $e->getMessage() . "\n\n";
    exit;
}

// 3. Tabloları kontrol et
echo "3. Tablolar kontrol ediliyor...\n";
$requiredTables = [
    'users', 'couriers', 'customers', 'deliveries', 'districts',
    'delivery_types', 'delivery_categories', 'vehicle_types',
    'customer_addresses', 'courier_earnings', 'delivery_status_history',
    'notifications', 'settings'
];

$existingTables = [];
$result = $db->fetchAll("SHOW TABLES");
foreach ($result as $row) {
    $existingTables[] = array_values($row)[0];
}

foreach ($requiredTables as $table) {
    if (in_array($table, $existingTables)) {
        echo "   OK {$table}\n";
    } else {
        echo "   HATA: {$table} - TABLO YOK!\n";
    }
}

// 4. Kritik kolonları kontrol et
echo "\n4. Kritik kolonlar kontrol ediliyor...\n";

$columnChecks = [
    'districts' => ['id', 'name', 'side'],
    'deliveries' => ['id', 'customer_id', 'courier_id', 'status', 'pickup_district', 'delivery_district'],
    'users' => ['id', 'email', 'password', 'role', 'is_active'],
    'couriers' => ['id', 'user_id', 'vehicle_type', 'is_active', 'total_earnings'],
];

foreach ($columnChecks as $table => $columns) {
    if (!in_array($table, $existingTables)) {
        echo "   UYARI: {$table} tablosu yok, kolon kontrolü atlanıyor\n";
        continue;
    }
    
    $tableColumns = $db->fetchAll("SHOW COLUMNS FROM {$table}");
    $existingColumns = array_column($tableColumns, 'Field');
    
    foreach ($columns as $col) {
        if (in_array($col, $existingColumns)) {
            echo "   OK {$table}.{$col}\n";
        } else {
            echo "   HATA: {$table}.{$col} - KOLON YOK!\n";
        }
    }
}

// 5. Session kontrolü
echo "\n5. Session kontrolü...\n";
if (session_status() === PHP_SESSION_ACTIVE) {
    echo "   OK Session aktif\n";
    echo "   User ID: " . ($_SESSION['user_id'] ?? 'Yok') . "\n";
    echo "   Role: " . ($_SESSION['role'] ?? 'Yok') . "\n";
} else {
    echo "   UYARI: Session başlatılmamış\n";
}

// 6. Kullanıcı sayıları
echo "\n6. Kayıt sayıları...\n";
try {
    $userCount = $db->fetchOne("SELECT COUNT(*) as c FROM users")['c'];
    $courierCount = $db->fetchOne("SELECT COUNT(*) as c FROM couriers")['c'];
    $customerCount = $db->fetchOne("SELECT COUNT(*) as c FROM customers")['c'];
    $deliveryCount = $db->fetchOne("SELECT COUNT(*) as c FROM deliveries")['c'];
    $districtCount = $db->fetchOne("SELECT COUNT(*) as c FROM districts")['c'];
    
    echo "   Kullanıcılar: {$userCount}\n";
    echo "   Kuryeler: {$courierCount}\n";
    echo "   Müşteriler: {$customerCount}\n";
    echo "   Teslimatlar: {$deliveryCount}\n";
    echo "   İlçeler: {$districtCount}\n";
} catch (Exception $e) {
    echo "   HATA: Hata: " . $e->getMessage() . "\n";
}

echo "\n</pre>";

echo "<h3>Hızlı Linkler</h3>";
echo "<a href='setup-accounts.php' style='margin-right:10px;'>Hesap Oluştur</a>";
echo "<a href='login.php' style='margin-right:10px;'>Giriş Yap</a>";
echo "<a href='/' style='margin-right:10px;'>Ana Sayfa</a>";
