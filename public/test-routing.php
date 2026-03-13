<?php
/**
 * Routing Test - Debug için
 */
echo "<!DOCTYPE html><html><head><title>Routing Test</title></head><body>";
echo "<h1>Routing Debug Bilgileri</h1>";

echo "<h2>Server Bilgileri:</h2>";
echo "<pre>";
echo "REQUEST_URI: " . ($_SERVER['REQUEST_URI'] ?? 'N/A') . "\n";
echo "SCRIPT_NAME: " . ($_SERVER['SCRIPT_NAME'] ?? 'N/A') . "\n";
echo "SCRIPT_FILENAME: " . ($_SERVER['SCRIPT_FILENAME'] ?? 'N/A') . "\n";
echo "DOCUMENT_ROOT: " . ($_SERVER['DOCUMENT_ROOT'] ?? 'N/A') . "\n";
echo "HTTP_HOST: " . ($_SERVER['HTTP_HOST'] ?? 'N/A') . "\n";
echo "SERVER_NAME: " . ($_SERVER['SERVER_NAME'] ?? 'N/A') . "\n";
echo "</pre>";

echo "<h2>Path Analizi:</h2>";
$request = $_SERVER['REQUEST_URI'];
$path = parse_url($request, PHP_URL_PATH);
$scriptDir = dirname($_SERVER['SCRIPT_NAME']);

echo "<pre>";
echo "REQUEST_URI: " . htmlspecialchars($request) . "\n";
echo "Parsed Path: " . htmlspecialchars($path) . "\n";
echo "SCRIPT_NAME: " . htmlspecialchars($_SERVER['SCRIPT_NAME']) . "\n";
echo "Script Dir: " . htmlspecialchars($scriptDir) . "\n";
echo "</pre>";

echo "<h2>Dosya Kontrolleri:</h2>";
echo "<pre>";
$baseDir = dirname(__DIR__);
echo "Base Dir: " . htmlspecialchars($baseDir) . "\n";
echo "Public Dir: " . htmlspecialchars(__DIR__) . "\n";
echo "Config Exists: " . (file_exists($baseDir . '/config/config.php') ? 'Yes' : 'No') . "\n";
echo "Login.php Exists: " . (file_exists(__DIR__ . '/login.php') ? 'Yes' : 'No') . "\n";
echo "Dashboard View Exists: " . (file_exists($baseDir . '/app/views/dashboard.php') ? 'Yes' : 'No') . "\n";
echo "</pre>";

echo "<h2>Test Linkler:</h2>";
echo "<ul>";
echo "<li><a href='login.php'>login.php</a></li>";
echo "<li><a href='dashboard.php'>dashboard.php</a></li>";
echo "<li><a href='index.php'>index.php</a></li>";
echo "<li><a href='index.php?debug=1'>index.php?debug=1</a></li>";
echo "</ul>";

echo "</body></html>";
