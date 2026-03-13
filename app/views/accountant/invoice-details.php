<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::accountant();

header('Content-Type: application/json');

$db = Database::getInstance();
$invoiceId = intval($_GET['id'] ?? 0);

if (!$invoiceId) {
    echo json_encode(['success' => false, 'message' => 'Geçersiz fatura ID']);
    exit;
}

try {
    // Fatura bilgilerini getir
    $invoice = $db->fetchOne(
        "SELECT i.*,
                c.company_name as customer_company,
                u.full_name as customer_name
         FROM invoices i
         LEFT JOIN customers c ON i.customer_id = c.id
         LEFT JOIN users u ON c.user_id = u.id
         WHERE i.id = ?",
        [$invoiceId]
    );
    
    if (!$invoice) {
        echo json_encode(['success' => false, 'message' => 'Fatura bulunamadı']);
        exit;
    }
    
    // İlgili siparişleri getir
    $deliveries = $db->fetchAll(
        "SELECT d.id, d.delivery_district, d.delivery_fee, d.actual_delivery_time
         FROM deliveries d
         INNER JOIN invoice_deliveries id_rel ON d.id = id_rel.delivery_id
         WHERE id_rel.invoice_id = ?
         ORDER BY d.actual_delivery_time DESC",
        [$invoiceId]
    );
    
    // Formatla
    $invoice['total_amount'] = formatMoney($invoice['total_amount'] ?: 0);
    $invoice['created_at'] = formatDate($invoice['created_at']);
    $invoice['customer_name'] = e($invoice['customer_company'] ?: $invoice['customer_name']);
    
    foreach ($deliveries as &$delivery) {
        $delivery['delivery_fee'] = formatMoney($delivery['delivery_fee']);
        $delivery['actual_delivery_time'] = formatDate($delivery['actual_delivery_time'] ?: date('Y-m-d H:i:s'));
    }
    
    echo json_encode([
        'success' => true,
        'invoice' => $invoice,
        'deliveries' => $deliveries
    ]);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
