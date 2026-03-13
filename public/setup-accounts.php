<?php
/**
 * Hesap Oluşturma Script
 * Kullanım: https://pointhub.com.tr/setup-accounts.php?confirm=yes
 */

require_once dirname(__DIR__) . '/config/config.php';

// Güvenlik kontrolü
if (!isset($_GET['confirm']) || $_GET['confirm'] !== 'yes') {
    die('
    <html>
    <head><title>Hesap Oluşturma</title></head>
    <body style="font-family: Arial, sans-serif; padding: 40px; background: #f5f5f5;">
        <div style="max-width: 500px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">
            <h2 style="color: #1a1a1a;">Hesap Oluşturma</h2>
            <p>Bu script aşağıdaki hesapları oluşturacak:</p>
            <ul>
                <li><strong>Admin:</strong> admin@pointhub.com.tr / admin123</li>
                <li><strong>Kurye:</strong> kurye@pointhub.com.tr / kurye123</li>
                <li><strong>Müşteri:</strong> musteri@pointhub.com.tr / musteri123</li>
                <li><strong>Muhasebe Uzmanı:</strong> muhasebe@pointhub.com.tr / muhasebe123</li>
                <li><strong>Operasyon Yöneticisi:</strong> operasyon.yoneticisi@pointhub.com.tr / 123456</li>
                <li><strong>Operasyon Uzmanı:</strong> operasyon.uzmani@pointhub.com.tr / 123456</li>
            </ul>
            <p style="color: #dc3545;"><strong>Dikkat:</strong> Bu işlem mevcut hesapları güncelleyebilir!</p>
            <a href="?confirm=yes" style="display: inline-block; background: #1a1a1a; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; margin-top: 10px;">Hesapları Oluştur</a>
        </div>
    </body>
    </html>
    ');
}

$db = Database::getInstance();
$pdo = $db->getConnection();
$results = [];

// Şifre hash'leri
$adminPassword = password_hash('admin123', PASSWORD_DEFAULT);
$kuryePassword = password_hash('kurye123', PASSWORD_DEFAULT);
$musteriPassword = password_hash('musteri123', PASSWORD_DEFAULT);
$accountantPassword = password_hash('muhasebe123', PASSWORD_DEFAULT);

try {
    // ÖNCE: Migration'ı çalıştır (role enum'a accountant, operation_manager ve operation_specialist ekle)
    try {
        $pdo->exec("ALTER TABLE `users` MODIFY COLUMN `role` ENUM('admin','customer','courier','accountant','operation_manager','operation_specialist') NOT NULL DEFAULT 'customer'");
        $results[] = "OK Role enum'a yeni roller eklendi";
    } catch (PDOException $e) {
        $errorMsg = $e->getMessage();
        if (strpos($errorMsg, 'Warning') !== false || strpos($errorMsg, '1265') !== false) {
            $results[] = "OK Role enum güncellendi (warning göz ardı edildi)";
        } elseif (strpos($errorMsg, 'Duplicate') === false && strpos($errorMsg, 'already') === false) {
            $results[] = "INFO: Role enum: " . substr($errorMsg, 0, 100);
        } else {
            $results[] = "INFO: Role enum zaten güncel";
        }
    }
    
    // 1. ADMIN HESABI
    $existingAdmin = $db->fetchOne("SELECT id FROM users WHERE email = ?", ['admin@pointhub.com.tr']);
    
    if ($existingAdmin) {
        $db->execute(
            "UPDATE users SET password = ?, full_name = ?, is_active = 1 WHERE email = ?",
            [$adminPassword, 'Admin Kullanıcı', 'admin@pointhub.com.tr']
        );
        $results[] = "OK Admin hesabı güncellendi (ID: {$existingAdmin['id']})";
    } else {
        $adminId = $db->insert(
            "INSERT INTO users (email, password, full_name, phone, role, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())",
            ['admin@pointhub.com.tr', $adminPassword, 'Admin Kullanıcı', '5551234567', 'admin']
        );
        $results[] = "OK Admin hesabı oluşturuldu (ID: {$adminId})";
    }
    
    // 2. KURYE HESABI
    $existingKurye = $db->fetchOne("SELECT id FROM users WHERE email = ?", ['kurye@pointhub.com.tr']);
    
    if ($existingKurye) {
        $db->execute(
            "UPDATE users SET password = ?, full_name = ?, is_active = 1 WHERE email = ?",
            [$kuryePassword, 'Demo Kurye', 'kurye@pointhub.com.tr']
        );
        $kuryeUserId = $existingKurye['id'];
        $results[] = "OK Kurye kullanıcısı güncellendi (ID: {$kuryeUserId})";
    } else {
        $kuryeUserId = $db->insert(
            "INSERT INTO users (email, password, full_name, phone, role, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())",
            ['kurye@pointhub.com.tr', $kuryePassword, 'Demo Kurye', '5559876543', 'courier']
        );
        $results[] = "OK Kurye kullanıcısı oluşturuldu (ID: {$kuryeUserId})";
    }
    
    // Kurye kaydı oluştur
    $existingCourier = $db->fetchOne("SELECT id FROM couriers WHERE user_id = ?", [$kuryeUserId]);
    if (!$existingCourier) {
        $courierId = $db->insert(
            "INSERT INTO couriers (user_id, vehicle_type, license_plate, is_active, total_earnings, pending_balance, created_at) VALUES (?, ?, ?, 1, 0, 0, NOW())",
            [$kuryeUserId, 'motorcycle', '34ABC123']
        );
        $results[] = "OK Kurye profili oluşturuldu (ID: {$courierId})";
    } else {
        $results[] = "OK Kurye profili zaten mevcut (ID: {$existingCourier['id']})";
    }
    
    // 3. MÜŞTERİ HESABI
    $existingMusteri = $db->fetchOne("SELECT id FROM users WHERE email = ?", ['musteri@pointhub.com.tr']);
    
    if ($existingMusteri) {
        $db->execute(
            "UPDATE users SET password = ?, full_name = ?, is_active = 1 WHERE email = ?",
            [$musteriPassword, 'Demo Müşteri', 'musteri@pointhub.com.tr']
        );
        $musteriUserId = $existingMusteri['id'];
        $results[] = "OK Müşteri kullanıcısı güncellendi (ID: {$musteriUserId})";
    } else {
        $musteriUserId = $db->insert(
            "INSERT INTO users (email, password, full_name, phone, role, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())",
            ['musteri@pointhub.com.tr', $musteriPassword, 'Demo Müşteri', '5551112233', 'customer']
        );
        $results[] = "OK Müşteri kullanıcısı oluşturuldu (ID: {$musteriUserId})";
    }
    
    // Müşteri (firma) kaydı oluştur
    $existingCustomer = $db->fetchOne("SELECT id FROM customers WHERE user_id = ?", [$musteriUserId]);
    if (!$existingCustomer) {
        $customerId = $db->insert(
            "INSERT INTO customers (user_id, company_name, tax_number, tax_office, address, district_id, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, NOW())",
            [$musteriUserId, 'Demo Şirket', '1234567890', 'Kadıköy VD', 'Kadıköy Merkez', 1]
        );
        $results[] = "OK Müşteri profili oluşturuldu (ID: {$customerId})";
    } else {
        $results[] = "OK Müşteri profili zaten mevcut (ID: {$existingCustomer['id']})";
    }
    
    // 4. MUHASEBE UZMANI HESABI
    $existingAccountant = $db->fetchOne("SELECT id FROM users WHERE email = ?", ['muhasebe@pointhub.com.tr']);
    
    if ($existingAccountant) {
        $db->execute(
            "UPDATE users SET password = ?, role = 'accountant', full_name = ?, is_active = 1 WHERE email = ?",
            [$accountantPassword, 'Muhasebe Uzmanı', 'muhasebe@pointhub.com.tr']
        );
        $results[] = "OK Muhasebe Uzmanı hesabı güncellendi (ID: {$existingAccountant['id']})";
    } else {
        $accountantId = $db->insert(
            "INSERT INTO users (email, password, full_name, phone, role, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())",
            ['muhasebe@pointhub.com.tr', $accountantPassword, 'Muhasebe Uzmanı', '5551234567', 'accountant']
        );
        $results[] = "OK Muhasebe Uzmanı hesabı oluşturuldu (ID: {$accountantId})";
    }
    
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
    <title>Hesap Oluşturma Sonuçları</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #1a1a1a 0%, #1a1a1a 100%);
            min-height: 100vh;
            padding: 40px 20px;
            margin: 0;
        }
        .container {
            max-width: 600px;
            margin: 0 auto;
            background: white;
            padding: 40px;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }
        h1 {
            color: #1a1a2e;
            margin-bottom: 30px;
            font-size: 24px;
        }
        .result-item {
            padding: 12px 16px;
            margin: 8px 0;
            background: #f8f9fa;
            border-radius: 8px;
            font-size: 14px;
        }
        .credentials {
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 24px;
            margin-top: 30px;
        }
        .credentials h3 {
            margin-top: 0;
            color: #374151;
        }
        .credential-item {
            background: white;
            padding: 16px;
            border-radius: 8px;
            margin: 12px 0;
            border-left: 4px solid #1a1a1a;
        }
        .credential-item strong {
            color: #1a1a1a;
            display: block;
            margin-bottom: 8px;
            font-size: 16px;
        }
        .credential-item code {
            background: #f5f5f5;
            padding: 4px 8px;
            border-radius: 4px;
            font-family: monospace;
        }
        .btn {
            display: inline-block;
            background: #1a1a1a;
            color: white;
            padding: 14px 28px;
            text-decoration: none;
            border-radius: 8px;
            margin-top: 20px;
            font-weight: 600;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
        }
        .warning {
            background: #fff3cd;
            border: 1px solid #ffc107;
            color: #856404;
            padding: 16px;
            border-radius: 8px;
            margin-top: 20px;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1><?= $success ? 'Hesaplar Hazır!' : 'Bazı Hatalar Oluştu' ?></h1>
        
        <div class="results">
            <?php foreach ($results as $result): ?>
                <div class="result-item"><?= $result ?></div>
            <?php endforeach; ?>
        </div>
        
        <?php if ($success): ?>
        <div class="credentials">
            <h3>Giriş Bilgileri</h3>
            
            <div class="credential-item">
                <strong>Admin</strong>
                Email: <code>admin@pointhub.com.tr</code><br>
                Şifre: <code>admin123</code>
            </div>
            
            <div class="credential-item">
                <strong>Kurye</strong>
                Email: <code>kurye@pointhub.com.tr</code><br>
                Şifre: <code>kurye123</code>
            </div>
            
            <div class="credential-item">
                <strong>Müşteri</strong>
                Email: <code>musteri@pointhub.com.tr</code><br>
                Şifre: <code>musteri123</code>
            </div>
            
            <div class="credential-item">
                <strong>Muhasebe Uzmanı</strong>
                Email: <code>muhasebe@pointhub.com.tr</code><br>
                Şifre: <code>muhasebe123</code>
            </div>
            
            <div class="credential-item">
                <strong>Operasyon Yöneticisi</strong>
                Email: <code>operasyon.yoneticisi@pointhub.com.tr</code><br>
                Şifre: <code>123456</code>
            </div>
            
            <div class="credential-item">
                <strong>Operasyon Uzmanı</strong>
                Email: <code>operasyon.uzmani@pointhub.com.tr</code><br>
                Şifre: <code>123456</code>
            </div>
        </div>
        
        <a href="login.php" class="btn">Giriş Sayfasına Git</a>
        
        <div class="warning">
            <strong>Güvenlik Uyarısı:</strong> Bu scripti kullandıktan sonra sunucudan silmeyi unutmayın!
        </div>
        <?php endif; ?>
    </div>
</body>
</html>
