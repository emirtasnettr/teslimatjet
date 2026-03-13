<?php
/**
 * Veritabanı Kurulum Yardımcısı
 */
require_once dirname(__DIR__) . '/config/config.php';

// Sadece geliştirme ortamında çalışsın
if (!isset($_GET['confirm']) || $_GET['confirm'] !== 'yes') {
    die("Bu sayfayı kullanmak için: db-setup.php?confirm=yes");
}

$db = Database::getInstance();
$messages = [];

try {
    // Schema dosyasını oku
    $schemaFile = dirname(__DIR__) . '/database/schema.sql';
    
    if (!file_exists($schemaFile)) {
        throw new Exception("Schema dosyası bulunamadı: " . $schemaFile);
    }
    
    $schema = file_get_contents($schemaFile);
    
    // SQL komutlarını ayır (; ile)
    $statements = array_filter(
        array_map('trim', explode(';', $schema)),
        function($stmt) {
            return !empty($stmt) && 
                   !preg_match('/^--/', $stmt) && 
                   !preg_match('/^SET/', $stmt) &&
                   !preg_match('/^USE/', $stmt);
        }
    );
    
    $executed = 0;
    $errors = [];
    
    foreach ($statements as $statement) {
        if (empty(trim($statement))) continue;
        
        try {
            $db->execute($statement);
            $executed++;
        } catch (Exception $e) {
            // Tablo zaten varsa sorun değil
            if (strpos($e->getMessage(), 'already exists') === false && 
                strpos($e->getMessage(), 'Duplicate') === false) {
                $errors[] = $e->getMessage();
            }
        }
    }
    
    $messages[] = "OK $executed SQL komutu çalıştırıldı";
    
    if (!empty($errors)) {
        $messages[] = "Uyarı: Bazı hatalar: " . implode(', ', array_slice($errors, 0, 3));
    }
    
    // Admin kullanıcısını kontrol et
    $admin = $db->fetchOne("SELECT * FROM users WHERE email = 'admin@delivery.com'");
    if ($admin) {
        $messages[] = "OK Admin kullanıcısı mevcut";
    } else {
        $messages[] = "Uyarı: Admin kullanıcısı bulunamadı - schema.sql'de olmalı";
    }
    
    // Tabloları kontrol et
    $tables = ['users', 'customers', 'couriers', 'deliveries', 'districts'];
    foreach ($tables as $table) {
        $result = $db->fetchOne("SHOW TABLES LIKE '$table'");
        if ($result) {
            $count = $db->fetchOne("SELECT COUNT(*) as count FROM $table");
            $messages[] = "OK Tablo '$table' mevcut ({$count['count']} kayıt)";
        } else {
            $messages[] = "Hata: Tablo '$table' bulunamadı";
        }
    }
    
} catch (Exception $e) {
    $messages[] = "Hata: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Veritabanı Kurulum</title>
    <style>
        body { font-family: Arial; padding: 20px; }
        .success { color: green; }
        .error { color: red; }
        .warning { color: orange; }
    </style>
</head>
<body>
    <h1>Veritabanı Kurulum Kontrolü</h1>
    <?php foreach ($messages as $msg): ?>
        <p><?= htmlspecialchars($msg) ?></p>
    <?php endforeach; ?>
    
    <hr>
    <p><a href="login.php">Login Sayfasına Dön</a></p>
    <p><strong>Not:</strong> Eğer tablolar yoksa, phpMyAdmin'den schema.sql dosyasını import edin.</p>
</body>
</html>
