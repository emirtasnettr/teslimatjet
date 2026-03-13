<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::customer();

$customerModel = new Customer();
$customer = $customerModel->findByUserId($_SESSION['user_id']);
$db = Database::getInstance();

// Faturalar (yeniden eskiye) - teslimat bilgileriyle birlikte
$invoices = $db->fetchAll(
    "SELECT i.*, COUNT(id_rel.delivery_id) as delivery_count
     FROM invoices i
     LEFT JOIN invoice_deliveries id_rel ON i.id = id_rel.invoice_id
     WHERE i.customer_id = ?
     GROUP BY i.id
     ORDER BY i.created_at DESC",
    [$customer['id']]
);

// Her fatura için teslimat bilgilerini getir
$invoiceDeliveries = [];
foreach ($invoices as $invoice) {
    $deliveries = $db->fetchAll(
        "SELECT d.id, d.delivery_district, d.delivery_fee, d.actual_delivery_time, d.created_at
         FROM deliveries d
         INNER JOIN invoice_deliveries id_rel ON d.id = id_rel.delivery_id
         WHERE id_rel.invoice_id = ?
         ORDER BY d.actual_delivery_time DESC, d.created_at DESC",
        [$invoice['id']]
    );
    $invoiceDeliveries[$invoice['id']] = $deliveries;
}

// İstatistikler
$totalInvoices = count($invoices);

// Mevcut ayları topla (filtre için)
$availableMonths = [];
foreach ($invoices as $invoice) {
    $monthKey = date('Y-m', strtotime($invoice['created_at']));
    if (!isset($availableMonths[$monthKey])) {
        $availableMonths[$monthKey] = $monthKey;
    }
}

// Türkçe ay isimleri
$turkishMonths = [
    '01' => 'Ocak', '02' => 'Şubat', '03' => 'Mart', '04' => 'Nisan',
    '05' => 'Mayıs', '06' => 'Haziran', '07' => 'Temmuz', '08' => 'Ağustos',
    '09' => 'Eylül', '10' => 'Ekim', '11' => 'Kasım', '12' => 'Aralık'
];

$pageTitle = 'Faturalarım';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Page Header -->
<div class="customer-dashboard-header">
    <div class="dashboard-welcome">
        <div class="welcome-icon">
            <i class="fas fa-file-invoice-dollar"></i>
        </div>
        <div class="welcome-text">
            <h1>Faturalarım</h1>
            <p>Tüm faturalarınızı görüntüleyin ve indirin</p>
        </div>
    </div>
</div>

<!-- Invoices Section -->
<div class="invoices-section">
    <?php if (empty($invoices)): ?>
        <div class="empty-invoices">
            <div class="empty-icon">
                <i class="fas fa-file-invoice"></i>
            </div>
            <h3>Henüz faturanız yok</h3>
            <p>Faturalarınız yüklendiğinde burada görünecek</p>
        </div>
    <?php else: ?>
        <!-- Filter Bar -->
        <div class="invoices-filter-bar">
            <div class="filter-info">
                <i class="fas fa-file-alt"></i>
                <span><strong id="visibleCount"><?= $totalInvoices ?></strong> fatura</span>
            </div>
            <div class="filter-select-wrapper">
                <i class="fas fa-filter"></i>
                <select id="monthFilter" class="filter-select" onchange="filterInvoices()">
                    <option value="all">Tüm Dönemler</option>
                    <?php foreach ($availableMonths as $monthKey): 
                        $year = substr($monthKey, 0, 4);
                        $month = substr($monthKey, 5, 2);
                        $monthName = $turkishMonths[$month] . ' ' . $year;
                    ?>
                        <option value="<?= $monthKey ?>"><?= $monthName ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        
        <!-- Invoices Grid -->
        <div class="invoices-grid" id="invoicesGrid">
            <?php foreach ($invoices as $invoice): 
                $invoiceMonth = date('Y-m', strtotime($invoice['created_at']));
            ?>
                <div class="invoice-card-item" data-month="<?= $invoiceMonth ?>">
                    <div class="invoice-card-icon">
                        <i class="fas fa-file-pdf"></i>
                    </div>
                    <div class="invoice-card-content">
                        <h4><?= e($invoice['invoice_number']) ?></h4>
                        <p class="invoice-filename"><?= e($invoice['file_name']) ?></p>
                        <p class="invoice-date">
                            <i class="fas fa-clock"></i>
                            <?= formatDate($invoice['created_at']) ?>
                        </p>
                        <?php if (!empty($invoiceDeliveries[$invoice['id']])): ?>
                            <div class="invoice-deliveries-info">
                                <p class="delivery-count">
                                    <i class="fas fa-box"></i>
                                    <strong><?= count($invoiceDeliveries[$invoice['id']]) ?> teslimat</strong>
                                    <?php if ($invoice['total_amount']): ?>
                                        • Toplam: <?= formatMoney($invoice['total_amount']) ?>
                                    <?php endif; ?>
                                </p>
                                <div class="deliveries-list">
                                    <?php foreach ($invoiceDeliveries[$invoice['id']] as $delivery): ?>
                                        <div class="delivery-item">
                                            <span class="delivery-id">#<?= $delivery['id'] ?></span>
                                            <span class="delivery-district"><?= e($delivery['delivery_district']) ?></span>
                                            <span class="delivery-fee"><?= formatMoney($delivery['delivery_fee']) ?></span>
                                            <?php if ($delivery['actual_delivery_time']): ?>
                                                <span class="delivery-date"><?= formatDate($delivery['actual_delivery_time'], 'd.m.Y') ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="invoice-card-actions">
                        <a href="<?= url('download-invoice.php?id=' . $invoice['id']) ?>" 
                           class="btn-download-invoice" target="_blank">
                            <i class="fas fa-download"></i>
                            <span>İndir</span>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<style>
.invoice-deliveries-info {
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px solid #e2e8f0;
}

.delivery-count {
    font-size: 0.8125rem;
    color: #475569;
    margin: 0 0 8px 0;
    display: flex;
    align-items: center;
    gap: 6px;
}

.delivery-count strong {
    color: #1a1a1a;
    font-weight: 600;
}

.deliveries-list {
    display: flex;
    flex-direction: column;
    gap: 6px;
    margin-top: 8px;
}

.delivery-item {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 6px 10px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    font-size: 0.75rem;
    flex-wrap: wrap;
}

.delivery-id {
    font-weight: 600;
    color: #1a1a1a;
    min-width: 50px;
}

.delivery-district {
    color: #64748b;
    flex: 1;
    min-width: 80px;
}

.delivery-fee {
    font-weight: 600;
    color: #1a1a1a;
    min-width: 70px;
    text-align: right;
}

.delivery-date {
    color: #94a3b8;
    font-size: 0.7rem;
    min-width: 70px;
    text-align: right;
}

@media (max-width: 768px) {
    .delivery-item {
        flex-direction: column;
        align-items: flex-start;
        gap: 4px;
    }
    
    .delivery-fee,
    .delivery-date {
        text-align: left;
    }
}
</style>

<script>
function filterInvoices() {
    const filter = document.getElementById('monthFilter').value;
    const cards = document.querySelectorAll('.invoice-card-item');
    let visibleCount = 0;
    
    cards.forEach(card => {
        const month = card.getAttribute('data-month');
        if (filter === 'all' || month === filter) {
            card.style.display = 'flex';
            visibleCount++;
        } else {
            card.style.display = 'none';
        }
    });
    
    document.getElementById('visibleCount').textContent = visibleCount;
}
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
