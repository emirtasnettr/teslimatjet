<?php
/**
 * Muhasebe Uzmanı Rolü ve Migration Kurulum Script
 * Kullanım: setup-accountant.php?confirm=yes
 */

require_once dirname(__DIR__) . '/config/config.php';

// Güvenlik kontrolü
if (!isset($_GET['confirm']) || $_GET['confirm'] !== 'yes') {
    die('
    <html>
    <head><title>Muhasebe Uzmanı Kurulum</title></head>
    <body style="font-family: Arial, sans-serif; padding: 40px; background: #f5f5f5;">
        <div style="max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">
            <h2 style="color: #1a1a1a;">Muhasebe Uzmanı Kurulum</h2>
            <p>Bu script şunları yapacak:</p>
            <ul>
                <li>Veritabanı migration\'ını çalıştıracak (accountant rolü, invoice_deliveries tablosu)</li>
                <li>Muhasebe Uzmanı kullanıcısı oluşturacak</li>
            </ul>
            <p style="color: #dc3545;"><strong>Dikkat:</strong> Migration işlemi veritabanı değişiklikleri yapar!</p>
            <a href="?confirm=yes" style="display: inline-block; background: #1a1a1a; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; margin-top: 10px;">Kurulumu Başlat</a>
        </div>
    </body>
    </html>
    ');
}

$db = Database::getInstance();
$results = [];
$errors = [];

try {
    // 1. Migration dosyasını oku ve çalıştır
    $migrationFile = dirname(__DIR__) . '/database/migrations/add_accountant_role.sql';
    
    if (!file_exists($migrationFile)) {
        throw new Exception("Migration dosyası bulunamadı: " . $migrationFile);
    }
    
    $migrationSQL = file_get_contents($migrationFile);
    
    // SQL komutlarını ayır (; ile)
    $statements = array_filter(
        array_map('trim', explode(';', $migrationSQL)),
        function($stmt) {
            return !empty($stmt) && 
                   !preg_match('/^--/', $stmt) && 
                   !preg_match('/^SET/', $stmt) &&
                   !preg_match('/^USE/', $stmt);
        }
    );
    
    $executed = 0;
    $pdo = $db->getConnection();
    foreach ($statements as $statement) {
        if (empty(trim($statement))) continue;
        
        try {
            $pdo->exec($statement);
            $executed++;
            $results[] = "OK SQL komutu çalıştırıldı: " . substr($statement, 0, 50) . "...";
        } catch (PDOException $e) {
            $errorMsg = $e->getMessage();
            // Warning mesajları genellikle işlemin başarılı olduğunu gösterir
            if (strpos($errorMsg, 'Warning') !== false || strpos($errorMsg, '1265') !== false) {
                $executed++;
                $results[] = "OK SQL komutu çalıştırıldı (warning göz ardı edildi): " . substr($statement, 0, 50) . "...";
            } elseif (strpos($errorMsg, 'already exists') !== false || 
                strpos($errorMsg, 'Duplicate') !== false ||
                strpos($errorMsg, 'Duplicate column') !== false) {
                $results[] = "INFO: " . substr($errorMsg, 0, 100);
            } else {
                $errors[] = "Hata: " . $errorMsg;
            }
        }
    }
    
    $results[] = "OK Toplam $executed migration komutu çalıştırıldı";
    
    // 2. Muhasebe Uzmanı kullanıcısı oluştur
    $accountantPassword = password_hash('muhasebe123', PASSWORD_DEFAULT);
    $accountantEmail = 'muhasebe@pointhub.com.tr';
    
    $existingAccountant = $db->fetchOne("SELECT id FROM users WHERE email = ?", [$accountantEmail]);
    
    if ($existingAccountant) {
        // Mevcut kullanıcıyı güncelle
        $db->execute(
            "UPDATE users SET password = ?, role = 'accountant', full_name = ?, is_active = 1 WHERE email = ?",
            [$accountantPassword, 'Muhasebe Uzmanı', $accountantEmail]
        );
        $results[] = "OK Muhasebe Uzmanı hesabı güncellendi (ID: {$existingAccountant['id']})";
        $accountantId = $existingAccountant['id'];
    } else {
        // Yeni kullanıcı oluştur
        $accountantId = $db->insert(
            "INSERT INTO users (email, password, role, full_name, phone, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())",
            [$accountantEmail, $accountantPassword, 'accountant', 'Muhasebe Uzmanı', '5551234567']
        );
        $results[] = "OK Muhasebe Uzmanı hesabı oluşturuldu (ID: {$accountantId})";
    }
    
    // 3. Rol kontrolü
    $accountant = $db->fetchOne("SELECT role FROM users WHERE id = ?", [$accountantId]);
    if ($accountant && $accountant['role'] === 'accountant') {
        $results[] = "OK Rol kontrolü başarılı: " . $accountant['role'];
    } else {
        $errors[] = "Hata: Rol kontrolü başarısız";
    }
    
    // 4. Tablo kontrolü
    try {
        $tableCheck = $db->fetchOne("SELECT COUNT(*) as count FROM invoice_deliveries LIMIT 1");
        $results[] = "OK invoice_deliveries tablosu mevcut";
    } catch (Exception $e) {
        $errors[] = "Hata: invoice_deliveries tablosu kontrol edilemedi: " . $e->getMessage();
    }
    
    $success = empty($errors);
    
} catch (Exception $e) {
    $errors[] = "Kritik Hata: " . $e->getMessage();
    $success = false;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Muhasebe Uzmanı Kurulum Sonuçları</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #1a1a1a 0%, #1a1a1a 100%);
            min-height: 100vh;
            padding: 40px 20px;
            margin: 0;
        }
        .container {
            max-width: 700px;
            margin: 0 auto;
            background: white;
            padding: 40px;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }
        h1 {
            color: #1a1a1a;
            margin-bottom: 30px;
            font-size: 24px;
        }
        .result-item {
            padding: 12px 16px;
            margin: 8px 0;
            background: #f8f9fa;
            border-radius: 8px;
            font-size: 14px;
            border-left: 4px solid #28a745;
        }
        .result-item.info {
            border-left-color: #17a2b8;
        }
        .error-item {
            padding: 12px 16px;
            margin: 8px 0;
            background: #f8d7da;
            border-radius: 8px;
            font-size: 14px;
            border-left: 4px solid #dc3545;
            color: #721c24;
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
            box-shadow: 0 4px 12px rgba(26, 26, 26, 0.4);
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
        <h1><?= $success ? 'Kurulum Tamamlandı!' : 'Bazı Hatalar Oluştu' ?></h1>
        
        <div class="results">
            <?php foreach ($results as $result): ?>
                <div class="result-item <?= strpos($result, 'INFO') !== false ? 'info' : '' ?>"><?= htmlspecialchars($result) ?></div>
            <?php endforeach; ?>
            
            <?php if (!empty($errors)): ?>
                <?php foreach ($errors as $error): ?>
                    <div class="error-item"><?= htmlspecialchars($error) ?></div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        
        <?php if ($success): ?>
        <div class="credentials">
            <h3>Muhasebe Uzmanı Giriş Bilgileri</h3>
            
            <div class="credential-item">
                <strong>E-posta:</strong>
                <code>muhasebe@pointhub.com.tr</code>
            </div>
            
            <div class="credential-item">
                <strong>Şifre:</strong>
                <code>muhasebe123</code>
            </div>
            
            <div class="credential-item">
                <strong>Rol:</strong>
                <code>accountant</code>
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
