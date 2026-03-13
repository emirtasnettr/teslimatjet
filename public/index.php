<?php
/**
 * Delivery System - Main Entry Point
 */

require_once dirname(__DIR__) . '/config/config.php';

// Basit routing
$request = $_SERVER['REQUEST_URI'];
$path = parse_url($request, PHP_URL_PATH);

// SCRIPT_NAME'den base path'i al (daha güvenilir)
$scriptDir = dirname($_SERVER['SCRIPT_NAME']);
if ($scriptDir === '/' || $scriptDir === '\\') {
    $scriptDir = '';
}

// Script dizinini path'ten çıkar
if ($scriptDir && strpos($path, $scriptDir) === 0) {
    $path = substr($path, strlen($scriptDir));
}

// Path'i temizle
$path = trim($path, '/');

// index.php'yi temizle
if ($path === 'index.php' || $path === '') {
    $path = '';
}

// Landing page için özel kontrol - her zaman erişilebilir olmalı
if ($path === 'landing.php') {
    require_once __DIR__ . '/landing.php';
    exit;
}

// Varsayılan sayfa - Ana sayfa için landing page'i göster
if (empty($path)) {
    // Giriş yapmış kullanıcılar dashboard'a, yapmamış kullanıcılar landing page'e
    if (isLoggedIn()) {
        header('Location: ' . url('dashboard.php'));
        exit;
    } else {
        // Landing page'i doğrudan göster (yönlendirme yerine)
        require_once __DIR__ . '/landing.php';
        exit;
    }
}

// Sayfa yükleme
$page = $path;

// Önce public klasöründeki wrapper dosyalarını kontrol et
$publicFile = __DIR__ . '/' . $page;
if (file_exists($publicFile) && is_file($publicFile)) {
    require_once $publicFile;
    exit;
}

// Sonra app/views klasöründeki dosyaları kontrol et
$pageFile = dirname(__DIR__) . '/app/views/' . $page;
if (file_exists($pageFile) && is_file($pageFile)) {
    require_once $pageFile;
} else {
    // 404 sayfası
    http_response_code(404);
    echo "<!DOCTYPE html><html><head><title>404 - Sayfa Bulunamadı</title></head><body>";
    echo "<h1>404 - Sayfa Bulunamadı</h1>";
    echo "<p>İstenen sayfa: " . htmlspecialchars($page) . "</p>";
    echo "<p><a href='" . url('login.php') . "'>Ana Sayfaya Dön</a></p>";
    if (isset($_GET['debug'])) { // Debug modu
        echo "<hr><small>Debug Info:<br>";
        echo "REQUEST_URI: " . htmlspecialchars($_SERVER['REQUEST_URI']) . "<br>";
        echo "BASE_URL: " . htmlspecialchars(BASE_URL) . "<br>";
        echo "Parsed Path: " . htmlspecialchars($path) . "<br>";
        echo "Page: " . htmlspecialchars($page) . "<br>";
        echo "Public File: " . htmlspecialchars($publicFile) . " (Exists: " . (file_exists($publicFile) ? 'Yes' : 'No') . ")<br>";
        echo "Page File: " . htmlspecialchars($pageFile) . " (Exists: " . (file_exists($pageFile) ? 'Yes' : 'No') . ")<br>";
        echo "SCRIPT_NAME: " . htmlspecialchars($_SERVER['SCRIPT_NAME']) . "<br>";
        echo "DOCUMENT_ROOT: " . htmlspecialchars($_SERVER['DOCUMENT_ROOT'] ?? 'N/A') . "</small>";
    }
    echo "</body></html>";
}
