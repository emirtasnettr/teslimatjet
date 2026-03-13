<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../config/config.php';
}

AuthMiddleware::check();

$db = Database::getInstance();
$invoiceId = intval($_GET['id'] ?? 0);

$invoice = $db->fetchOne(
    "SELECT i.*, c.user_id 
     FROM invoices i
     JOIN customers c ON i.customer_id = c.id
     WHERE i.id = ?",
    [$invoiceId]
);

if (!$invoice) {
    http_response_code(404);
    die('Fatura bulunamadı');
}

// Müşteri kontrolü
if (hasRole('customer') && $invoice['user_id'] != $_SESSION['user_id']) {
    http_response_code(403);
    die('Bu faturaya erişim yetkiniz yok');
}

$filePath = dirname(__DIR__) . '/../' . $invoice['file_path'];

if (!file_exists($filePath)) {
    http_response_code(404);
    die('Dosya bulunamadı');
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $invoice['file_name'] . '"');
header('Content-Length: ' . filesize($filePath));

readfile($filePath);
exit;
