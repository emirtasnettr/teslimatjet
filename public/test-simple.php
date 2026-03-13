<?php
/**
 * Basit Test Sayfası - Hata Ayıklama
 */

// Hata gösterimi açık
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<!DOCTYPE html><html><head><title>Simple Test</title></head><body>";
echo "<h1>Basit Test Sayfası</h1>";

echo "<h2>1. PHP Çalışıyor mu?</h2>";
echo "<p style='color:green;'>Evet! PHP Version: " . phpversion() . "</p>";

echo "<h2>2. Dosya Yolları:</h2>";
$rootPath = dirname(__DIR__);
echo "<p>Root Path: " . htmlspecialchars($rootPath) . "</p>";
echo "<p>Config Path: " . htmlspecialchars($rootPath . '/config/config.php') . "</p>";
echo "<p>Config Exists: " . (file_exists($rootPath . '/config/config.php') ? 'Evet' : 'Hayır') . "</p>";

echo "<h2>3. Config Dosyasını Yükleme:</h2>";
try {
    require_once $rootPath . '/config/config.php';
    echo "<p style='color:green;'>Config dosyası yüklendi</p>";
    echo "<p>ROOT_PATH: " . (defined('ROOT_PATH') ? ROOT_PATH : 'Tanımlı değil') . "</p>";
} catch (Exception $e) {
    echo "<p style='color:red;'>Config hatası: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}

echo "<h2>4. Database Helper:</h2>";
try {
    if (file_exists($rootPath . '/app/helpers/Database.php')) {
        require_once $rootPath . '/app/helpers/Database.php';
        echo "<p style='color:green;'>Database.php yüklendi</p>";
    } else {
        echo "<p style='color:red;'>Database.php bulunamadı</p>";
    }
} catch (Exception $e) {
    echo "<p style='color:red;'>Database.php hatası: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<h2>5. Database Bağlantısı:</h2>";
try {
    if (class_exists('Database')) {
        $db = Database::getInstance();
        echo "<p style='color:green;'>Database instance oluşturuldu</p>";
        
        // Basit sorgu testi
        $result = $db->fetchOne("SELECT 1 as test");
        echo "<p style='color:green;'>Database sorgusu başarılı</p>";
    } else {
        echo "<p style='color:red;'>Database class bulunamadı</p>";
    }
} catch (Exception $e) {
    echo "<p style='color:red;'>Database bağlantı hatası: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}

echo "<h2>6. Server Bilgileri:</h2>";
echo "<ul>";
echo "<li>REQUEST_URI: " . htmlspecialchars($_SERVER['REQUEST_URI'] ?? 'N/A') . "</li>";
echo "<li>DOCUMENT_ROOT: " . htmlspecialchars($_SERVER['DOCUMENT_ROOT'] ?? 'N/A') . "</li>";
echo "<li>SCRIPT_NAME: " . htmlspecialchars($_SERVER['SCRIPT_NAME'] ?? 'N/A') . "</li>";
echo "</ul>";

echo "</body></html>";
?>
