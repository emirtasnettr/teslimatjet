<?php
/**
 * Test Sayfası - Sistem Kontrolü
 */
require_once dirname(__DIR__) . '/config/config.php';

echo "<!DOCTYPE html><html><head><title>System Test</title></head><body>";
echo "<h1>Delivery System - Test Sayfası</h1>";
echo "<h2>System Info:</h2>";
echo "<ul>";
echo "<li>PHP Version: " . phpversion() . "</li>";
echo "<li>ROOT_PATH: " . ROOT_PATH . "</li>";
echo "<li>BASE_URL: " . BASE_URL . "</li>";
echo "<li>REQUEST_URI: " . $_SERVER['REQUEST_URI'] . "</li>";
echo "<li>Document Root: " . $_SERVER['DOCUMENT_ROOT'] . "</li>";
echo "</ul>";

echo "<h2>Database Test:</h2>";
try {
    $db = Database::getInstance();
    $result = $db->fetchOne("SELECT COUNT(*) as count FROM users");
    echo "<p style='color:green;'>Database bağlantısı başarılı! Users tablosunda " . $result['count'] . " kayıt var.</p>";
} catch (Exception $e) {
    echo "<p style='color:red;'>Database hatası: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<h2>File System Test:</h2>";
$testFiles = [
    dirname(__DIR__) . '/app/views/login.php',
    dirname(__DIR__) . '/app/views/dashboard.php',
    dirname(__DIR__) . '/config/config.php',
    dirname(__DIR__) . '/config/database.php'
];

foreach ($testFiles as $file) {
    $exists = file_exists($file);
    $color = $exists ? 'green' : 'red';
    $icon = $exists ? 'Evet' : 'Hayır';
    echo "<p style='color:$color;'>$icon " . htmlspecialchars($file) . "</p>";
}

echo "<h2>Links:</h2>";
echo "<ul>";
echo "<li><a href='" . url('login.php') . "'>Login Sayfası</a></li>";
echo "<li><a href='" . url('dashboard.php') . "'>Dashboard</a></li>";
echo "<li><a href='" . url('register.php') . "'>Register</a></li>";
echo "</ul>";

echo "</body></html>";
?>
