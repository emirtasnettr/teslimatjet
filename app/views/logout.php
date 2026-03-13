<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../config/config.php';
}

AuthMiddleware::check();

$userModel = new User();
$userModel->logout();
