<?php
/**
 * Tüm verileri temizle ve her rol için 1 hesap oluştur
 * Kullanım: reset-data.php?confirm=yes
 */

require_once dirname(__DIR__) . '/config/config.php';

if (!isset($_GET['confirm']) || $_GET['confirm'] !== 'yes') {
    die('
    <html>
    <head><title>Veri Sıfırlama</title></head>
    <body style="font-family: Arial, sans-serif; padding: 40px; background: #f5f5f5;">
        <div style="max-width: 560px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">
            <h2 style="color: #1a1a1a;">Tüm Verileri Sıfırla</h2>
            <p>Bu işlem:</p>
            <ul>
                <li>Tüm kullanıcıları, teslimatları, bildirimleri ve ilgili verileri <strong>silecek</strong></li>
                <li>İlçe, teslimat tipi, ayarlar gibi referans veriler <strong>korunacak</strong></li>
                <li>Her rol için <strong>1 hesap</strong> oluşturulacak (Admin, Kurye, Müşteri, Muhasebe Uzmanı, Operasyon Yöneticisi, Operasyon Uzmanı)</li>
            </ul>
            <p style="color: #dc3545;"><strong>Dikkat:</strong> Bu işlem geri alınamaz!</p>
            <a href="?confirm=yes" style="display: inline-block; background: #1a1a1a; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; margin-top: 10px;">Sıfırla ve Hesapları Oluştur</a>
        </div>
    </body>
    </html>
    ');
}

$db = Database::getInstance();
$pdo = $db->getConnection();
$results = [];

// Tek şifre tüm hesaplar için
$password = '123456';
$passwordHash = password_hash($password, PASSWORD_DEFAULT);

$adminEmail = 'admin@pointkurye.com';
$courierEmail = 'kurye@pointkurye.com';
$customerEmail = 'musteri@pointkurye.com';
$accountantEmail = 'muhasebe@pointhub.com.tr';
$operationManagerEmail = 'operasyon.yoneticisi@pointkurye.com';
$operationSpecialistEmail = 'operasyon.uzmani@pointkurye.com';

try {
    // ÖNCE: Migration'ı çalıştır (role enum'a accountant, operation_manager ve operation_specialist ekle)
    // Bu işlem FOREIGN_KEY_CHECKS kapalıyken yapılmalı çünkü tablolar temizlenmeden önce yapılmalı
    try {
        $pdo->exec("ALTER TABLE `users` MODIFY COLUMN `role` ENUM('admin','customer','courier','accountant','operation_manager','operation_specialist') NOT NULL DEFAULT 'customer'");
        $results[] = "OK Role enum'a yeni roller eklendi";
    } catch (PDOException $e) {
        // Hata mesajını kontrol et - eğer zaten varsa sorun değil
        $errorMsg = $e->getMessage();
        if (strpos($errorMsg, 'Duplicate') === false && 
            strpos($errorMsg, 'already') === false &&
            strpos($errorMsg, 'Warning') === false) {
            $results[] = "INFO: Role enum: " . substr($errorMsg, 0, 100);
        } else {
            $results[] = "INFO: Role enum zaten güncel veya uyarı";
        }
    }
    
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

    $tablesToClear = [
        'invoice_deliveries',
        'invoices',
        'courier_earnings',
        'courier_bank_accounts',
        'delivery_status_history',
        'notifications',
        'deliveries',
        'credit_requests',
        'customer_addresses',
        'customers',
        'couriers',
        'users'
    ];

    foreach ($tablesToClear as $table) {
        try {
            $pdo->exec("TRUNCATE TABLE `$table`");
            $results[] = "OK $table temizlendi";
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'exist') !== false) {
                $results[] = "Atlandı: $table tablosu yok";
            } else {
                throw $e;
            }
        }
    }

    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    
    // Migration devamı: invoice_deliveries tablosunu oluştur
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `invoice_deliveries` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `invoice_id` int(11) NOT NULL,
            `delivery_id` int(11) NOT NULL,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unique_invoice_delivery` (`invoice_id`, `delivery_id`),
            KEY `invoice_id` (`invoice_id`),
            KEY `delivery_id` (`delivery_id`),
            CONSTRAINT `invoice_deliveries_ibfk_1` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
            CONSTRAINT `invoice_deliveries_ibfk_2` FOREIGN KEY (`delivery_id`) REFERENCES `deliveries` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $results[] = "OK invoice_deliveries tablosu oluşturuldu";
    } catch (PDOException $e) {
        $errorMsg = $e->getMessage();
        if (strpos($errorMsg, 'already exists') !== false) {
            $results[] = "INFO: invoice_deliveries tablosu zaten mevcut";
        } elseif (strpos($errorMsg, 'Warning') !== false || strpos($errorMsg, '1265') !== false) {
            $results[] = "OK invoice_deliveries tablosu oluşturuldu (warning göz ardı edildi)";
        } else {
            $results[] = "INFO: invoice_deliveries: " . substr($errorMsg, 0, 100);
        }
    }
    
    // invoices tablosuna total_amount ekle
    try {
        $pdo->exec("ALTER TABLE `invoices` ADD COLUMN `total_amount` DECIMAL(10,2) DEFAULT NULL AFTER `invoice_number`");
        $results[] = "OK invoices.total_amount alanı eklendi";
    } catch (PDOException $e) {
        $errorMsg = $e->getMessage();
        if (strpos($errorMsg, 'Duplicate column') !== false) {
            $results[] = "INFO: total_amount alanı zaten mevcut";
        } elseif (strpos($errorMsg, 'Warning') !== false || strpos($errorMsg, '1265') !== false) {
            $results[] = "OK total_amount alanı eklendi (warning göz ardı edildi)";
        } else {
            $results[] = "INFO: total_amount: " . substr($errorMsg, 0, 100);
        }
    }

    // 1. Admin
    $db->insert(
        "INSERT INTO users (email, password, full_name, phone, role, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())",
        [$adminEmail, $passwordHash, 'Admin', '5550000001', 'admin']
    );
    $results[] = "OK Admin hesabı oluşturuldu";

    // 2. Kurye (user + courier)
    $courierUserId = $db->insert(
        "INSERT INTO users (email, password, full_name, phone, role, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())",
        [$courierEmail, $passwordHash, 'Kurye', '5550000002', 'courier']
    );
    $db->insert(
        "INSERT INTO couriers (user_id, vehicle_type, license_plate, is_active, total_earnings, pending_balance, created_at) VALUES (?, ?, ?, 1, 0, 0, NOW())",
        [$courierUserId, 'motorcycle', '34PK0001']
    );
    $results[] = "OK Kurye hesabı oluşturuldu";

    // 3. Müşteri (user + customer)
    $customerUserId = $db->insert(
        "INSERT INTO users (email, password, full_name, phone, role, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())",
        [$customerEmail, $passwordHash, 'Müşteri', '5550000003', 'customer']
    );
    $customerId = $db->insert(
        "INSERT INTO customers (user_id, registration_type, company_name, tax_office, tax_number, authorized_person, authorized_phone, authorized_email, credit_enabled, credit_balance, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 0, NOW())",
        [$customerUserId, 'individual', null, null, null, 'Müşteri', '5550000003', $customerEmail]
    );
    $results[] = "OK Müşteri hesabı oluşturuldu";

    // 4. Muhasebe Uzmanı
    $accountantPasswordHash = password_hash('muhasebe123', PASSWORD_DEFAULT);
    $db->insert(
        "INSERT INTO users (email, password, full_name, phone, role, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())",
        [$accountantEmail, $accountantPasswordHash, 'Muhasebe Uzmanı', '5550000004', 'accountant']
    );
    $results[] = "OK Muhasebe Uzmanı hesabı oluşturuldu";

    // 5. Operasyon Yöneticisi
    $db->insert(
        "INSERT INTO users (email, password, full_name, phone, role, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())",
        [$operationManagerEmail, $passwordHash, 'Operasyon Yöneticisi', '5550000005', 'operation_manager']
    );
    $results[] = "OK Operasyon Yöneticisi hesabı oluşturuldu";

    // 6. Operasyon Uzmanı
    $db->insert(
        "INSERT INTO users (email, password, full_name, phone, role, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())",
        [$operationSpecialistEmail, $passwordHash, 'Operasyon Uzmanı', '5550000006', 'operation_specialist']
    );
    $results[] = "OK Operasyon Uzmanı hesabı oluşturuldu";

    $success = true;
} catch (Exception $e) {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    $results[] = "Hata: " . $e->getMessage();
    $success = false;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Veri Sıfırlama Sonuçları</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #1a1a1a; min-height: 100vh; padding: 40px 20px; margin: 0; }
        .container { max-width: 560px; margin: 0 auto; background: white; padding: 40px; border-radius: 16px; box-shadow: 0 20px 60px rgba(0,0,0,0.3); }
        h1 { color: #1a1a1a; margin-bottom: 24px; font-size: 22px; }
        .result-item { padding: 10px 14px; margin: 6px 0; background: #f8fafc; border-radius: 8px; font-size: 14px; }
        .credentials { background: #f1f5f9; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px; margin-top: 24px; }
        .credentials h3 { margin-top: 0; color: #374151; font-size: 16px; }
        .credential-item { background: white; padding: 14px 16px; border-radius: 8px; margin: 10px 0; border-left: 4px solid #1a1a1a; }
        .credential-item strong { color: #1a1a1a; display: block; margin-bottom: 6px; }
        .credential-item code { background: #f1f5f9; padding: 2px 6px; border-radius: 4px; font-size: 13px; }
        .btn { display: inline-block; background: #1a1a1a; color: white; padding: 14px 28px; text-decoration: none; border-radius: 8px; margin-top: 20px; font-weight: 600; }
        .btn:hover { opacity: 0.9; }
    </style>
</head>
<body>
    <div class="container">
        <h1><?= $success ? 'Veriler sıfırlandı, hesaplar hazır' : 'Hata oluştu' ?></h1>
        <?php foreach ($results as $r): ?>
            <div class="result-item"><?= htmlspecialchars($r) ?></div>
        <?php endforeach; ?>
        <?php if ($success): ?>
        <div class="credentials">
            <h3>Giriş bilgileri</h3>
            <div class="credential-item"><strong>Admin</strong> <code><?= htmlspecialchars($adminEmail) ?></code> / Şifre: <code>123456</code></div>
            <div class="credential-item"><strong>Kurye</strong> <code><?= htmlspecialchars($courierEmail) ?></code> / Şifre: <code>123456</code></div>
            <div class="credential-item"><strong>Müşteri</strong> <code><?= htmlspecialchars($customerEmail) ?></code> / Şifre: <code>123456</code></div>
            <div class="credential-item"><strong>Muhasebe Uzmanı</strong> <code><?= htmlspecialchars($accountantEmail) ?></code> / Şifre: <code>muhasebe123</code></div>
            <div class="credential-item"><strong>Operasyon Yöneticisi</strong> <code><?= htmlspecialchars($operationManagerEmail) ?></code> / Şifre: <code>123456</code></div>
            <div class="credential-item"><strong>Operasyon Uzmanı</strong> <code><?= htmlspecialchars($operationSpecialistEmail) ?></code> / Şifre: <code>123456</code></div>
        </div>
        <a href="login.php" class="btn">Giriş sayfasına git</a>
        <?php endif; ?>
    </div>
</body>
</html>
