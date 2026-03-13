<?php
/**
 * Header Debug Script
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "<pre>";
echo "Header Debug\n";
echo "===============\n\n";

try {
    echo "1. Config yükleniyor...\n";
    require_once dirname(__DIR__) . '/config/config.php';
    echo "   OK Config OK\n\n";
    
    echo "2. Değişkenler set ediliyor...\n";
    $pageTitle = 'Test Sayfa';
    $db = Database::getInstance();
    echo "   OK OK\n\n";
    
    echo "3. Header include ediliyor...\n";
    echo "</pre>";
    
    // Header'ı include et
    require_once dirname(__DIR__) . '/app/views/layouts/header.php';
    
    echo "<div style='padding:20px;background:#d4edda;margin:20px;border-radius:8px;'>";
    echo "<h3>Header başarıyla yüklendi!</h3>";
    echo "<p>Dashboard'a gidebilirsiniz: <a href='dashboard.php'>Dashboard</a></p>";
    echo "</div>";
    
    // Footer'ı da test et
    echo "<pre style='margin:20px;'>";
    echo "\n4. Footer include ediliyor...\n";
    echo "</pre>";
    
    require_once dirname(__DIR__) . '/app/views/layouts/footer.php';
    
} catch (Exception $e) {
    echo "\nHATA: " . $e->getMessage() . "\n";
    echo "Dosya: " . $e->getFile() . "\n";
    echo "Satır: " . $e->getLine() . "\n";
    echo "\nStack trace:\n" . $e->getTraceAsString() . "\n";
    echo "</pre>";
} catch (Error $e) {
    echo "\nPHP ERROR: " . $e->getMessage() . "\n";
    echo "Dosya: " . $e->getFile() . "\n";
    echo "Satır: " . $e->getLine() . "\n";
    echo "\nStack trace:\n" . $e->getTraceAsString() . "\n";
    echo "</pre>";
}
