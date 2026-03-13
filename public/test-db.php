<?php
/**
 * Veritabanı Bağlantı Testi
 */
require_once dirname(__DIR__) . '/config/config.php';

echo "<!DOCTYPE html><html><head><title>DB Test</title></head><body>";
echo "<h1>Veritabanı Bağlantı Testi</h1>";

try {
    $db = Database::getInstance();
    echo "<p style='color:green;'>Veritabanı bağlantısı başarılı</p>";
    
    // Users tablosunu kontrol et
    $users = $db->fetchAll("SELECT id, email, role, is_active FROM users LIMIT 10");
    echo "<h2>Kullanıcılar:</h2>";
    if (empty($users)) {
        echo "<p style='color:orange;'>Users tablosu boş</p>";
    } else {
        echo "<table border='1' cellpadding='5'>";
        echo "<tr><th>ID</th><th>Email</th><th>Role</th><th>Active</th></tr>";
        foreach ($users as $user) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($user['id']) . "</td>";
            echo "<td>" . htmlspecialchars($user['email']) . "</td>";
            echo "<td>" . htmlspecialchars($user['role']) . "</td>";
            echo "<td>" . ($user['is_active'] ? 'Yes' : 'No') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
    // Admin kullanıcısını özel kontrol
    $admin = $db->fetchOne("SELECT * FROM users WHERE email = ?", ['admin@delivery.com']);
    if ($admin) {
        echo "<h2>Admin Kullanıcısı:</h2>";
        echo "<p>Email: " . htmlspecialchars($admin['email']) . "</p>";
        echo "<p>Role: " . htmlspecialchars($admin['role']) . "</p>";
        echo "<p>Active: " . ($admin['is_active'] ? 'Yes' : 'No') . "</p>";
        echo "<p>Password Hash: " . substr($admin['password'], 0, 20) . "...</p>";
        
        // Şifre testi
        if (password_verify('admin123', $admin['password'])) {
            echo "<p style='color:green;'>Şifre 'admin123' ile doğrulama başarılı</p>";
        } else {
            echo "<p style='color:red;'>Şifre 'admin123' ile doğrulama başarısız</p>";
            echo "<p>Şifre hash'i güncellenmeli</p>";
        }
    } else {
        echo "<p style='color:red;'>Admin kullanıcısı bulunamadı</p>";
    }
    
} catch (Exception $e) {
    echo "<p style='color:red;'>Hata: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}

echo "<hr><a href='login.php'>Login Sayfasına Dön</a>";
echo "</body></html>";
?>
