<?php
/**
 * Operasyon Rolleri Kurulum Script
 * Kullanım: setup-operation-roles.php?confirm=yes
 */

require_once dirname(__DIR__) . '/config/config.php';

// Güvenlik kontrolü
if (!isset($_GET['confirm']) || $_GET['confirm'] !== 'yes') {
    die('
    <html>
    <head><title>Operasyon Rolleri Kurulum</title></head>
    <body style="font-family: Arial, sans-serif; padding: 40px; background: #f5f5f5;">
        <div style="max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">
            <h2 style="color: #1a1a1a;">Operasyon Rolleri Kurulum</h2>
            <p>Bu script şunları yapacak:</p>
            <ul>
                <li>Veritabanı migration\'ını çalıştıracak (operation_manager ve operation_specialist rolleri)</li>
                <li>Operasyon Yöneticisi test hesabı oluşturacak</li>
                <li>Operasyon Uzmanı test hesabı oluşturacak</li>
            </ul>
            <p style="color: #dc3545;"><strong>Dikkat:</strong> Migration işlemi veritabanı değişiklikleri yapar!</p>
            <a href="?confirm=yes" style="display: inline-block; background: #1a1a1a; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; margin-top: 10px;">Kurulumu Başlat</a>
        </div>
    </body>
    </html>
    ');
}

$db = Database::getInstance();
$pdo = $db->getConnection();
$results = [];
$errors = [];

try {
    // 1. Migration dosyasını oku ve çalıştır
    $migrationFile = dirname(__DIR__) . '/database/migrations/add_operation_roles.sql';
    
    if (!file_exists($migrationFile)) {
        throw new Exception("Migration dosyası bulunamadı: " . $migrationFile);
    }
    
    $migrationSQL = file_get_contents($migrationFile);
    
    // Yorumları temizle
    $migrationSQL = preg_replace('/--.*$/m', '', $migrationSQL);
    
    // SQL komutlarını ayır (; ile)
    $statements = array_filter(
        array_map('trim', explode(';', $migrationSQL)),
        function($stmt) {
            $stmt = trim($stmt);
            return !empty($stmt) && 
                   !preg_match('/^SET/i', $stmt) &&
                   !preg_match('/^USE/i', $stmt);
        }
    );
    
    foreach ($statements as $index => $statement) {
        $statement = trim($statement);
        if (empty($statement)) continue;
        
        $results[] = "🔄 Komut " . ($index + 1) . " çalıştırılıyor: " . substr($statement, 0, 100) . "...";
        
        try {
            $pdo->exec($statement);
            $results[] = "✓ SQL komutu başarıyla çalıştırıldı!";
        } catch (PDOException $e) {
            $errorMsg = $e->getMessage();
            $errorCode = $e->getCode();
            
            if (strpos($errorMsg, 'Duplicate column') !== false || 
                strpos($errorMsg, 'already exists') !== false ||
                strpos($errorMsg, '1060') !== false ||
                strpos($errorMsg, '1265') !== false) {
                $results[] = "⚠ Kolon zaten mevcut (bu normal): " . substr($statement, 0, 80);
            } else {
                $errors[] = "✗ Hata (Kod: $errorCode): " . $errorMsg;
                $errors[] = "✗ SQL: " . htmlspecialchars($statement);
            }
        }
    }
    
    // 2. Operasyon Yöneticisi test hesabı oluştur
    $operationManagerEmail = 'operasyon.yoneticisi@pointkurye.com';
    $operationManagerPassword = password_hash('123456', PASSWORD_DEFAULT);
    
    $existingManager = $db->fetchOne("SELECT id FROM users WHERE email = ?", [$operationManagerEmail]);
    
    if ($existingManager) {
        $db->execute(
            "UPDATE users SET password = ?, role = 'operation_manager', full_name = ?, is_active = 1 WHERE email = ?",
            [$operationManagerPassword, 'Operasyon Yöneticisi', $operationManagerEmail]
        );
        $results[] = "✓ Operasyon Yöneticisi hesabı güncellendi (ID: {$existingManager['id']})";
        $managerId = $existingManager['id'];
    } else {
        $managerId = $db->insert(
            "INSERT INTO users (email, password, role, full_name, phone, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())",
            [$operationManagerEmail, $operationManagerPassword, 'operation_manager', 'Operasyon Yöneticisi', '5551111111']
        );
        $results[] = "✓ Operasyon Yöneticisi hesabı oluşturuldu (ID: {$managerId})";
    }
    
    // 3. Operasyon Uzmanı test hesabı oluştur
    $operationSpecialistEmail = 'operasyon.uzmani@pointkurye.com';
    $operationSpecialistPassword = password_hash('123456', PASSWORD_DEFAULT);
    
    $existingSpecialist = $db->fetchOne("SELECT id FROM users WHERE email = ?", [$operationSpecialistEmail]);
    
    if ($existingSpecialist) {
        $db->execute(
            "UPDATE users SET password = ?, role = 'operation_specialist', full_name = ?, is_active = 1 WHERE email = ?",
            [$operationSpecialistPassword, 'Operasyon Uzmanı', $operationSpecialistEmail]
        );
        $results[] = "✓ Operasyon Uzmanı hesabı güncellendi (ID: {$existingSpecialist['id']})";
        $specialistId = $existingSpecialist['id'];
    } else {
        $specialistId = $db->insert(
            "INSERT INTO users (email, password, role, full_name, phone, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())",
            [$operationSpecialistEmail, $operationSpecialistPassword, 'operation_specialist', 'Operasyon Uzmanı', '5552222222']
        );
        $results[] = "✓ Operasyon Uzmanı hesabı oluşturuldu (ID: {$specialistId})";
    }
    
    // 4. Rol kontrolü
    $manager = $db->fetchOne("SELECT role FROM users WHERE id = ?", [$managerId]);
    if ($manager && $manager['role'] === 'operation_manager') {
        $results[] = "✓ Operasyon Yöneticisi rol kontrolü başarılı: " . $manager['role'];
    } else {
        $errors[] = "✗ Operasyon Yöneticisi rol kontrolü başarısız";
    }
    
    $specialist = $db->fetchOne("SELECT role FROM users WHERE id = ?", [$specialistId]);
    if ($specialist && $specialist['role'] === 'operation_specialist') {
        $results[] = "✓ Operasyon Uzmanı rol kontrolü başarılı: " . $specialist['role'];
    } else {
        $errors[] = "✗ Operasyon Uzmanı rol kontrolü başarısız";
    }
    
} catch (Exception $e) {
    $errors[] = "✗ Genel hata: " . $e->getMessage();
}

?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Operasyon Rolleri Migration - Sonuç</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            padding: 40px;
            background: #f5f5f5;
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        h2 {
            color: #1a1a1a;
            margin-bottom: 20px;
        }
        .result {
            padding: 10px;
            margin: 5px 0;
            border-radius: 5px;
        }
        .success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid #28a745;
        }
        .error {
            background: #f8d7da;
            color: #721c24;
            border-left: 4px solid #dc3545;
        }
        .warning {
            background: #fff3cd;
            color: #856404;
            border-left: 4px solid #ffc107;
        }
        .accounts-info {
            background: #e7f3ff;
            border-left: 4px solid #3498db;
            padding: 20px;
            border-radius: 8px;
            margin-top: 20px;
        }
        .accounts-info h3 {
            margin-top: 0;
            color: #1a1a1a;
        }
        .account-item {
            padding: 10px;
            margin: 8px 0;
            background: white;
            border-radius: 6px;
        }
        a {
            display: inline-block;
            margin-top: 20px;
            color: #1a1a1a;
            text-decoration: none;
            padding: 10px 20px;
            border: 1px solid #1a1a1a;
            border-radius: 5px;
        }
        a:hover {
            background: #1a1a1a;
            color: white;
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>Operasyon Rolleri Migration Sonuçları</h2>
        
        <?php if (!empty($results)): ?>
            <h3>Başarılı İşlemler:</h3>
            <?php foreach ($results as $result): ?>
                <div class="result success"><?= htmlspecialchars($result) ?></div>
            <?php endforeach; ?>
        <?php endif; ?>
        
        <?php if (!empty($errors)): ?>
            <h3>Hatalar:</h3>
            <?php foreach ($errors as $error): ?>
                <div class="result error"><?= htmlspecialchars($error) ?></div>
            <?php endforeach; ?>
        <?php endif; ?>
        
        <?php if (empty($errors) && !empty($results)): ?>
            <div class="accounts-info">
                <h3><i class="fas fa-user"></i> Test Hesapları</h3>
                <div class="account-item">
                    <strong>Operasyon Yöneticisi:</strong><br>
                    E-posta: <code>operasyon.yoneticisi@pointkurye.com</code><br>
                    Şifre: <code>123456</code>
                </div>
                <div class="account-item">
                    <strong>Operasyon Uzmanı:</strong><br>
                    E-posta: <code>operasyon.uzmani@pointkurye.com</code><br>
                    Şifre: <code>123456</code>
                </div>
            </div>
            
            <div class="result success" style="margin-top: 20px;">
                <strong>✓ Migration başarıyla tamamlandı!</strong>
            </div>
        <?php endif; ?>
        
        <a href="<?= url('login.php') ?>">Giriş Sayfasına Git</a>
    </div>
</body>
</html>
