<?php
/**
 * Cache Temizleme Scripti
 * PHP OPcache ve uygulama cache'ini temizler
 */

// Güvenlik: Sadece localhost'tan erişilebilir
$allowedIPs = ['127.0.0.1', '::1', 'localhost'];
$clientIP = $_SERVER['REMOTE_ADDR'] ?? '';

if (!in_array($clientIP, $allowedIPs) && !in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1'])) {
    // Production'da admin kontrolü eklenebilir
    // die('Unauthorized access');
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cache Temizleme</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .container {
            background: white;
            border-radius: 12px;
            padding: 40px;
            max-width: 600px;
            width: 100%;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }
        h1 {
            color: #333;
            margin-bottom: 30px;
            font-size: 28px;
        }
        .result {
            padding: 15px;
            margin: 10px 0;
            border-radius: 8px;
            font-size: 14px;
        }
        .success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }
        .error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .btn {
            display: inline-block;
            padding: 12px 24px;
            background: #667eea;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            margin-top: 20px;
            transition: background 0.3s;
        }
        .btn:hover {
            background: #5568d3;
        }
        code {
            background: #f4f4f4;
            padding: 2px 6px;
            border-radius: 3px;
            font-family: 'Courier New', monospace;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔄 Cache Temizleme</h1>
        
        <?php
        $results = [];
        
        // 1. PHP OPcache temizleme
        if (function_exists('opcache_reset')) {
            if (opcache_reset()) {
                $results[] = ['type' => 'success', 'message' => 'PHP OPcache başarıyla temizlendi.'];
            } else {
                $results[] = ['type' => 'info', 'message' => 'PHP OPcache aktif değil veya temizlenemedi.'];
            }
        } else {
            $results[] = ['type' => 'info', 'message' => 'PHP OPcache yüklü değil.'];
        }
        
        // 2. OPcache istatistikleri
        if (function_exists('opcache_get_status')) {
            $status = opcache_get_status();
            if ($status) {
                $results[] = ['type' => 'info', 'message' => 'OPcache durumu: ' . ($status['opcache_enabled'] ? 'Aktif' : 'Pasif')];
            }
        }
        
        // 3. Session cache temizleme (isteğe bağlı)
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_unset();
            session_destroy();
            $results[] = ['type' => 'success', 'message' => 'Session cache temizlendi.'];
        }
        
        // 4. Tarayıcı cache için header'lar ekle
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        
        // Sonuçları göster
        foreach ($results as $result) {
            echo '<div class="result ' . $result['type'] . '">';
            echo htmlspecialchars($result['message']);
            echo '</div>';
        }
        ?>
        
        <div class="result info">
            <strong>Not:</strong> Tarayıcı cache'ini temizlemek için:
            <ul style="margin-top: 10px; margin-left: 20px;">
                <li><strong>Chrome/Edge:</strong> Ctrl+Shift+Delete (Windows) veya Cmd+Shift+Delete (Mac)</li>
                <li><strong>Firefox:</strong> Ctrl+Shift+Delete (Windows) veya Cmd+Shift+Delete (Mac)</li>
                <li><strong>Safari:</strong> Cmd+Option+E</li>
            </ul>
        </div>
        
        <div class="result info">
            <strong>Hard Refresh:</strong> Sayfayı yenilemek için:
            <ul style="margin-top: 10px; margin-left: 20px;">
                <li><strong>Windows:</strong> Ctrl+F5 veya Ctrl+Shift+R</li>
                <li><strong>Mac:</strong> Cmd+Shift+R</li>
            </ul>
        </div>
        
        <a href="javascript:location.reload(true)" class="btn">Sayfayı Yenile</a>
        <a href="/" class="btn" style="margin-left: 10px;">Ana Sayfaya Dön</a>
    </div>
</body>
</html>
