<?php
/**
 * Admin Kullanıcısı Oluşturma/Düzeltme
 */
require_once dirname(__DIR__) . '/config/config.php';

// Sadece geliştirme ortamında çalışsın
if (!isset($_GET['confirm']) || $_GET['confirm'] !== 'yes') {
    die("Bu sayfayı kullanmak için: create-admin.php?confirm=yes");
}

$db = Database::getInstance();
$messages = [];

try {
    // Admin şifresi: admin123
    $passwordHash = password_hash('admin123', PASSWORD_DEFAULT);
    
    // Mevcut admin kullanıcısını kontrol et
    $existingAdmin = $db->fetchOne("SELECT * FROM users WHERE email = ?", ['admin@delivery.com']);
    
    if ($existingAdmin) {
        // Şifreyi güncelle
        $db->execute(
            "UPDATE users SET password = ?, role = 'admin', is_active = 1 WHERE email = ?",
            [$passwordHash, 'admin@delivery.com']
        );
        $messages[] = "OK Admin kullanıcısı güncellendi";
    } else {
        // Yeni admin kullanıcısı oluştur
        $db->insert(
            "INSERT INTO users (email, password, role, full_name, phone, is_active) VALUES (?, ?, ?, ?, ?, ?)",
            ['admin@delivery.com', $passwordHash, 'admin', 'Operasyon Merkezi', '02121234567', 1]
        );
        $messages[] = "OK Admin kullanıcısı oluşturuldu";
    }
    
    // Kontrol et
    $admin = $db->fetchOne("SELECT * FROM users WHERE email = ?", ['admin@delivery.com']);
    if ($admin) {
        $messages[] = "OK Admin kullanıcısı doğrulandı";
        $messages[] = "E-posta: admin@delivery.com";
        $messages[] = "Şifre: admin123";
        $messages[] = "Role: " . $admin['role'];
        $messages[] = "Active: " . ($admin['is_active'] ? 'Yes' : 'No');
        
        // Şifre doğrulama testi
        if (password_verify('admin123', $admin['password'])) {
            $messages[] = "OK Şifre doğrulama başarılı";
        } else {
            $messages[] = "Hata: Şifre doğrulama başarısız - şifre hash'i kontrol edin";
        }
    } else {
        $messages[] = "Hata: Admin kullanıcısı oluşturulamadı";
    }
    
} catch (Exception $e) {
    $messages[] = "Hata: " . $e->getMessage();
    $messages[] = "Stack trace: " . $e->getTraceAsString();
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Admin Kullanıcısı Oluştur</title>
    <style>
        body { font-family: Arial; padding: 20px; background: #f5f5f5; }
        .container { max-width: 600px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; }
        .success { color: green; font-weight: bold; }
        .error { color: red; font-weight: bold; }
        .info { color: blue; }
        .warning { color: orange; }
        a { display: inline-block; margin-top: 20px; padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 4px; }
        a:hover { background: #0056b3; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Admin Kullanıcısı Oluştur/Düzelt</h1>
        <?php foreach ($messages as $msg): ?>
            <p class="<?= strpos($msg, 'OK ') === 0 ? 'success' : (strpos($msg, 'Hata:') !== false ? 'error' : 'info') ?>">
                <?= htmlspecialchars($msg) ?>
            </p>
        <?php endforeach; ?>
        
        <hr>
        <a href="login.php">Login Sayfasına Dön</a>
    </div>
</body>
</html>
