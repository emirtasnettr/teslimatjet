<?php
/**
 * Delivery System - Production Configuration
 * pointhub.com.tr için hazırlandı
 */

// Session başlat
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Hata raporlama (Production için kapalı)
error_reporting(0);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', ROOT_PATH . '/logs/php-errors.log');

// Zaman dilimi
date_default_timezone_set('Europe/Istanbul');

// Proje kök dizini
define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', ROOT_PATH . '/app');
define('PUBLIC_PATH', ROOT_PATH . '/public');
define('CONFIG_PATH', ROOT_PATH . '/config');

// URL Base - pointhub.com.tr
define('BASE_URL', 'https://pointhub.com.tr');

// Dosya yükleme dizini
define('UPLOAD_PATH', ROOT_PATH . '/public/uploads');
define('INVOICE_PATH', UPLOAD_PATH . '/invoices');

// Klasörleri oluştur
if (!file_exists(UPLOAD_PATH)) {
    @mkdir(UPLOAD_PATH, 0755, true);
}
if (!file_exists(INVOICE_PATH)) {
    @mkdir(INVOICE_PATH, 0755, true);
}
if (!file_exists(ROOT_PATH . '/logs')) {
    @mkdir(ROOT_PATH . '/logs', 0755, true);
}

// Helper fonksiyonlarını yükle
require_once APP_PATH . '/helpers/functions.php';
require_once APP_PATH . '/helpers/Database.php';

// Autoloader
spl_autoload_register(function ($class) {
    $paths = [
        APP_PATH . '/models/' . $class . '.php',
        APP_PATH . '/controllers/' . $class . '.php',
        APP_PATH . '/middleware/' . $class . '.php',
    ];
    
    foreach ($paths as $path) {
        if (file_exists($path)) {
            require_once $path;
            break;
        }
    }
});
