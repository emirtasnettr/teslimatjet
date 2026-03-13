<?php
/**
 * Image Proxy with Cache Control
 * Query parametresi olan görseller için cache'i bypass eder
 */

// Güvenlik: Sadece public klasöründeki görsellere erişim
$allowedPath = isset($_GET['path']) ? $_GET['path'] : '';
$hasVersion = isset($_GET['v']) || isset($_GET['t']) || isset($_GET['nocache']);

if (empty($allowedPath)) {
    http_response_code(404);
    exit;
}

// Path traversal koruması
$allowedPath = str_replace(['../', '..\\'], '', $allowedPath);
$fullPath = __DIR__ . '/' . $allowedPath;

// Dosyanın public klasörü içinde olduğundan emin ol
$realPath = realpath($fullPath);
$publicPath = realpath(__DIR__);
if (!$realPath || strpos($realPath, $publicPath) !== 0) {
    http_response_code(403);
    exit;
}

if (!file_exists($realPath)) {
    http_response_code(404);
    exit;
}

// MIME type belirle
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $realPath);
finfo_close($finfo);

// Geçerli görsel tipleri
$allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];
if (!in_array($mimeType, $allowedTypes)) {
    http_response_code(403);
    exit;
}

// Query parametresi varsa cache'i bypass et
if ($hasVersion) {
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
} else {
    // Query parametresi yoksa normal cache
    header('Cache-Control: public, max-age=3600');
}

header('Content-Type: ' . $mimeType);
header('Content-Length: ' . filesize($realPath));

readfile($realPath);
exit;
