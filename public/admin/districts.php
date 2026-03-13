<?php
/**
 * İlçeler sayfası kaldırıldı - Mesafe Ücretleri sayfasına yönlendiriliyor
 */
require_once dirname(__DIR__) . '/../config/config.php';
header('Location: ' . url('admin/route-fees.php'));
exit;
