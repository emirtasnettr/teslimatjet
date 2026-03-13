<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Session
|--------------------------------------------------------------------------
*/
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| Proje Dizinleri
|--------------------------------------------------------------------------
*/
define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', ROOT_PATH . '/app');
define('PUBLIC_PATH', ROOT_PATH . '/public');
define('CONFIG_PATH', ROOT_PATH . '/config');

/*
|--------------------------------------------------------------------------
| Ortam & Hata Ayarları
|--------------------------------------------------------------------------
*/
$isProduction = isset($_SERVER['HTTP_HOST']) && (
    strpos($_SERVER['HTTP_HOST'], 'pointhub.com.tr') !== false ||
    strpos($_SERVER['HTTP_HOST'], 'qrgastro.com.tr') !== false ||
    strpos($_SERVER['HTTP_HOST'], 'webtasarlat.com') !== false
);

if ($isProduction) {
    error_reporting(0);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');

    if (!file_exists(ROOT_PATH . '/logs')) {
        @mkdir(ROOT_PATH . '/logs', 0755, true);
    }

    ini_set('error_log', ROOT_PATH . '/logs/php-errors.log');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
}

/*
|--------------------------------------------------------------------------
| Zaman Dilimi
|--------------------------------------------------------------------------
*/
date_default_timezone_set('Europe/Istanbul');

/*
|--------------------------------------------------------------------------
| BASE URL (PUBLIC KLASÖR UYUMLU – EN DOĞRU HAL)
|--------------------------------------------------------------------------
*/
if (isset($_SERVER['HTTP_HOST'])) {

    // Ngrok ve diğer proxy'ler için X-Forwarded-Proto kontrolü
    $protocol = 'http';
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        $protocol = 'https';
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') {
        $protocol = 'https';
    }

    $host = preg_replace('/^www\./', '', $_SERVER['HTTP_HOST']);

    /**
     * HTTP_HOST zaten portu içeriyor (localhost:8000 gibi)
     */
    define('BASE_URL', $protocol . '://' . $host);

} else {
    define('BASE_URL', 'http://localhost:8000');
}

/*
|--------------------------------------------------------------------------
| Upload & Invoice Paths
|--------------------------------------------------------------------------
*/
define('UPLOAD_PATH', PUBLIC_PATH . '/uploads');
define('INVOICE_PATH', UPLOAD_PATH . '/invoices');

/*
|--------------------------------------------------------------------------
| Gerekli Klasörler
|--------------------------------------------------------------------------
*/
if (!file_exists(UPLOAD_PATH)) {
    @mkdir(UPLOAD_PATH, 0755, true);
}
if (!file_exists(INVOICE_PATH)) {
    @mkdir(INVOICE_PATH, 0755, true);
}

/*
|--------------------------------------------------------------------------
| Helpers & Database
|--------------------------------------------------------------------------
*/
require_once APP_PATH . '/helpers/functions.php';
require_once APP_PATH . '/helpers/Database.php';

/*
|--------------------------------------------------------------------------
| Autoloader
|--------------------------------------------------------------------------
*/
spl_autoload_register(function ($class) {
    $paths = [
        APP_PATH . '/models/' . $class . '.php',
        APP_PATH . '/controllers/' . $class . '.php',
        APP_PATH . '/middleware/' . $class . '.php',
    ];

    foreach ($paths as $file) {
        if (file_exists($file)) {
            require_once $file;
            return;
        }
    }
});
