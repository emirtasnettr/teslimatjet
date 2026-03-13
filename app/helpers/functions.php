<?php
/**
 * Helper Functions
 */

/**
 * Güvenli çıktı (XSS koruması)
 */
function e($string) {
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}

/**
 * URL oluştur
 */
function url($path = '') {
    if (!defined('BASE_URL')) {
        return '/' . ltrim($path, '/');
    }
    return BASE_URL . ($path ? '/' . ltrim($path, '/') : '');
}

/**
 * Cache-busting ile URL oluştur (görseller için)
 */
function urlWithCache($path) {
    if (empty($path)) return '';
    $fullPath = (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__)) . '/public/' . $path;
    if (file_exists($fullPath)) {
        $timestamp = filemtime($fullPath);
        // Dosya boyutu ve timestamp'i birleştirerek daha güvenilir cache-busting
        $filesize = filesize($fullPath);
        $cacheKey = md5($timestamp . $filesize . $path);
        // image.php proxy kullanarak cache'i tam kontrol et
        return url('image.php') . '?path=' . urlencode($path) . '&v=' . substr($cacheKey, 0, 8) . '&t=' . $timestamp;
    }
    return url($path) . '?nocache=' . time();
}

/**
 * Yönlendirme
 */
function redirect($path) {
    $redirectUrl = url($path);
    if (!headers_sent()) {
        header('Location: ' . $redirectUrl);
    }
    exit;
}

/**
 * CSRF Token oluştur
 */
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * CSRF Token doğrula
 */
function verify_csrf_token($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Kullanıcı giriş kontrolü
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

/**
 * Rol kontrolü
 */
function hasRole($role) {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
}

/**
 * Kullanıcı bilgilerini al
 */
function currentUser() {
    if (!isLoggedIn()) {
        return null;
    }
    
    $db = Database::getInstance();
    return $db->fetchOne(
        "SELECT * FROM users WHERE id = ?",
        [$_SESSION['user_id']]
    );
}

/**
 * Flash mesaj ayarla
 */
function setFlash($type, $message) {
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

/**
 * Flash mesaj al ve temizle
 */
function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Tarih formatla
 */
function formatDate($date, $format = 'd.m.Y H:i') {
    if (empty($date)) return '-';
    return date($format, strtotime($date));
}

/**
 * Para formatı
 */
function formatMoney($amount) {
    return number_format($amount, 2, ',', '.') . ' ₺';
}

/**
 * Durum etiketi
 */
function statusBadge($status) {
    $badges = [
        'pending' => '<span class="badge bg-warning">Onay Bekliyor</span>',
        'planned' => '<span class="badge bg-secondary">Atama Bekliyor</span>',
        'assigned' => '<span class="badge bg-info">Kuryeye Atandı</span>',
        'on_way_pickup' => '<span class="badge bg-warning">Göndericiye Gidiyorum</span>',
        'on_way_delivery' => '<span class="badge bg-primary">Alıcıya Gidiyorum</span>',
        'delivered' => '<span class="badge bg-success">Teslim Edildi</span>',
        'cancelled' => '<span class="badge bg-danger">İptal Edildi</span>',
    ];
    
    return $badges[$status] ?? '<span class="badge bg-secondary">' . e($status) . '</span>';
}

/**
 * Dosya yükleme
 */
function uploadFile($file, $directory, $allowedTypes = ['pdf', 'jpg', 'jpeg', 'png']) {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Dosya yükleme hatası'];
    }
    
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, $allowedTypes)) {
        return ['success' => false, 'message' => 'Geçersiz dosya türü'];
    }
    
    $fileName = uniqid() . '_' . time() . '.' . $extension;
    $filePath = $directory . '/' . $fileName;
    
    if (!move_uploaded_file($file['tmp_name'], $filePath)) {
        return ['success' => false, 'message' => 'Dosya kaydedilemedi'];
    }
    
    return ['success' => true, 'file_path' => $filePath, 'file_name' => $fileName];
}

/**
 * Güvenli şifre hash
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

/**
 * Şifre doğrula
 */
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

/*
|--------------------------------------------------------------------------
| OneSignal Push Notification Functions
|--------------------------------------------------------------------------
*/

define('ONESIGNAL_APP_ID', 'd1075346-04d6-417d-998f-b73a5f7b3326');
define('ONESIGNAL_REST_API_KEY', 'os_v2_app_2edvgrqe2zax3gmpw45f66ztezp374dlsvhuwfurceh62nxt6vs4ffg46bknc5wlifaqs5kfaepvarqn7zbsiftkqe5vsevmwow72ti');

// Bildirim URL'leri için site adresi (production'da değiştirin)
define('ONESIGNAL_SITE_URL', 'https://aviana-auroral-pamala.ngrok-free.dev');

/**
 * Bildirimler için URL oluştur
 */
function notificationUrl($path = '') {
    $baseUrl = defined('ONESIGNAL_SITE_URL') ? ONESIGNAL_SITE_URL : BASE_URL;
    return $baseUrl . ($path ? '/' . ltrim($path, '/') : '');
}

/**
 * Tüm kullanıcılara push bildirim gönder
 */
function sendPushNotification($title, $message, $url = null) {
    $content = [
        'app_id' => ONESIGNAL_APP_ID,
        'included_segments' => ['All'],
        'headings' => ['tr' => $title, 'en' => $title],
        'contents' => ['tr' => $message, 'en' => $message],
    ];
    
    if ($url) {
        $content['url'] = $url;
    }
    
    return sendOneSignalRequest($content);
}

/**
 * Belirli kullanıcıya push bildirim gönder (external_id ile)
 */
function sendPushToUser($userId, $title, $message, $url = null) {
    $content = [
        'app_id' => ONESIGNAL_APP_ID,
        'include_aliases' => ['external_id' => [(string)$userId]],
        'target_channel' => 'push',
        'headings' => ['tr' => $title, 'en' => $title],
        'contents' => ['tr' => $message, 'en' => $message],
    ];
    
    if ($url) {
        $content['url'] = $url;
    }
    
    return sendOneSignalRequest($content);
}

/**
 * Birden fazla kullanıcıya push bildirim gönder
 */
function sendPushToUsers($userIds, $title, $message, $url = null) {
    $externalIds = array_map('strval', $userIds);
    
    $content = [
        'app_id' => ONESIGNAL_APP_ID,
        'include_aliases' => ['external_id' => $externalIds],
        'target_channel' => 'push',
        'headings' => ['tr' => $title, 'en' => $title],
        'contents' => ['tr' => $message, 'en' => $message],
    ];
    
    if ($url) {
        $content['url'] = $url;
    }
    
    return sendOneSignalRequest($content);
}

/**
 * Belirli role sahip kullanıcılara bildirim gönder (courier, customer, admin)
 */
function sendPushToRole($role, $title, $message, $url = null) {
    $db = Database::getInstance();
    $users = $db->fetchAll("SELECT id FROM users WHERE role = ? AND is_active = 1", [$role]);
    
    if (empty($users)) {
        return ['success' => false, 'message' => 'Bu rolde aktif kullanıcı yok'];
    }
    
    $userIds = array_column($users, 'id');
    return sendPushToUsers($userIds, $title, $message, $url);
}

/**
 * OneSignal API'ye istek gönder
 */
function sendOneSignalRequest($content) {
    $ch = curl_init();
    
    curl_setopt_array($ch, [
        CURLOPT_URL => 'https://onesignal.com/api/v1/notifications',
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json; charset=utf-8',
            'Authorization: Basic ' . ONESIGNAL_REST_API_KEY,
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($content),
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($error) {
        return ['success' => false, 'message' => 'cURL Error: ' . $error];
    }
    
    $result = json_decode($response, true);
    
    if ($httpCode >= 200 && $httpCode < 300) {
        return ['success' => true, 'data' => $result];
    }
    
    return ['success' => false, 'message' => $result['errors'][0] ?? 'Bilinmeyen hata', 'data' => $result];
}
