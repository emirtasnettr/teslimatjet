<?php
/**
 * Admin klasörü için routing wrapper
 */
require_once dirname(__DIR__) . '/../config/config.php';

$request = $_SERVER['REQUEST_URI'];
$path = parse_url($request, PHP_URL_PATH);
$path = trim($path, '/');

// admin/ kısmını çıkar
if (strpos($path, 'admin/') === 0) {
    $path = substr($path, 6);
}

// SCRIPT_NAME'den dosya adını al (eğer direkt dosya çağrılıyorsa)
$scriptName = basename($_SERVER['SCRIPT_NAME']);
if ($scriptName !== 'index.php' && empty($path)) {
    $path = str_replace('.php', '', $scriptName);
}

// .php uzantısını temizle (eğer varsa)
$path = preg_replace('/\.php$/', '', $path);

// Eğer path boşsa veya sadece 'admin' ise, route-fees.php'ye yönlendir
if (empty($path) || $path === 'admin') {
    $path = 'route-fees';
}

$pageFile = dirname(__DIR__) . '/../app/views/admin/' . $path . '.php';

if (file_exists($pageFile)) {
    require_once $pageFile;
} else {
    http_response_code(404);
    echo "Sayfa bulunamadı: " . htmlspecialchars($path);
    echo "<br>Dosya yolu: " . htmlspecialchars($pageFile);
    error_log("Admin routing error: Requested path: " . $path . ", Full file path: " . $pageFile);
}
