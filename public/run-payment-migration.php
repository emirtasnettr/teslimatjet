<?php
/**
 * Payment Method Migration Runner
 * Kullanım: run-payment-migration.php?confirm=yes
 */

require_once dirname(__DIR__) . '/config/config.php';

// Güvenlik kontrolü
if (!isset($_GET['confirm']) || $_GET['confirm'] !== 'yes') {
    die('
    <html>
    <head><title>Payment Method Migration</title></head>
    <body style="font-family: Arial, sans-serif; padding: 40px; background: #f5f5f5;">
        <div style="max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">
            <h2 style="color: #1a1a1a;">Payment Method Migration</h2>
            <p>Bu script şunları yapacak:</p>
            <ul>
                <li>deliveries tablosuna payment_method kolonu ekleyecek</li>
                <li>customers tablosuna debt_enabled kolonu ekleyecek</li>
            </ul>
            <p style="color: #dc3545;"><strong>Dikkat:</strong> Migration işlemi veritabanı değişiklikleri yapar!</p>
            <a href="?confirm=yes" style="display: inline-block; background: #1a1a1a; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; margin-top: 10px;">Migration\'ı Çalıştır</a>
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
    // Migration dosyasını oku
    $migrationFile = dirname(__DIR__) . '/database/migrations/add_payment_method.sql';
    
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
    
    $results[] = "📋 Toplam " . count($statements) . " SQL komutu bulundu.";
    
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
            
            // Eğer kolon zaten varsa veya benzer bir uyarı ise, devam et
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
    
    // Kontrol: payment_method kolonunun varlığını kontrol et
    $results[] = "🔍 payment_method kolonu kontrol ediliyor...";
    try {
        $checkColumn = $pdo->query("SHOW COLUMNS FROM deliveries LIKE 'payment_method'");
        $row = $checkColumn->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $results[] = "✓ payment_method kolonu mevcut! Tip: " . ($row['Type'] ?? 'bilinmiyor');
        } else {
            // Alternatif kontrol: DESCRIBE kullan
            $describe = $pdo->query("DESCRIBE deliveries");
            $columns = $describe->fetchAll(PDO::FETCH_COLUMN);
            if (in_array('payment_method', $columns)) {
                $results[] = "✓ payment_method kolonu mevcut!";
            } else {
                $errors[] = "✗ payment_method kolonu bulunamadı! Mevcut kolonlar: " . implode(', ', array_slice($columns, 0, 10));
            }
        }
    } catch (PDOException $e) {
        $errors[] = "✗ Kolon kontrolü başarısız: " . $e->getMessage();
    }
    
    // Kontrol: debt_enabled kolonunun varlığını kontrol et
    $results[] = "🔍 debt_enabled kolonu kontrol ediliyor...";
    try {
        $checkColumn = $pdo->query("SHOW COLUMNS FROM customers LIKE 'debt_enabled'");
        $row = $checkColumn->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $results[] = "✓ debt_enabled kolonu mevcut! Tip: " . ($row['Type'] ?? 'bilinmiyor');
        } else {
            // Alternatif kontrol: DESCRIBE kullan
            $describe = $pdo->query("DESCRIBE customers");
            $columns = $describe->fetchAll(PDO::FETCH_COLUMN);
            if (in_array('debt_enabled', $columns)) {
                $results[] = "✓ debt_enabled kolonu mevcut!";
            } else {
                $errors[] = "✗ debt_enabled kolonu bulunamadı! Mevcut kolonlar: " . implode(', ', array_slice($columns, 0, 10));
            }
        }
    } catch (PDOException $e) {
        $errors[] = "✗ Kolon kontrolü başarısız: " . $e->getMessage();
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
    <title>Payment Method Migration - Sonuç</title>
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
        <h2>Payment Method Migration Sonuçları</h2>
        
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
            <div class="result success" style="margin-top: 20px;">
                <strong>✓ Migration başarıyla tamamlandı!</strong>
            </div>
        <?php endif; ?>
        
        <a href="<?= url('dashboard.php') ?>">Ana Sayfaya Dön</a>
    </div>
</body>
</html>
