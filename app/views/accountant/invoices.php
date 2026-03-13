<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::accountant();

$db = Database::getInstance();

// Sayfalama parametreleri
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = 25;
$offset = ($page - 1) * $perPage;

// Toplam fatura sayısı
$totalResult = $db->fetchOne(
    "SELECT COUNT(*) as total FROM invoices"
)['total'];

$totalPages = ceil($totalResult / $perPage);

// Faturaları getir (müşteri bilgileriyle birlikte)
$invoices = $db->fetchAll(
    "SELECT i.*,
            c.company_name as customer_company,
            u.full_name as customer_name,
            u.email as customer_email,
            COUNT(id_rel.delivery_id) as delivery_count
     FROM invoices i
     LEFT JOIN customers c ON i.customer_id = c.id
     LEFT JOIN users u ON c.user_id = u.id
     LEFT JOIN invoice_deliveries id_rel ON i.id = id_rel.invoice_id
     GROUP BY i.id
     ORDER BY i.created_at DESC
     LIMIT ? OFFSET ?",
    [$perPage, $offset]
);

$pageTitle = 'Kesilen Faturalar';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Page Header -->
<div class="admin-page-header">
    <div class="header-content">
        <div class="header-icon">
            <i class="fas fa-file-invoice"></i>
        </div>
        <div class="header-text">
            <h1>Kesilen Faturalar</h1>
            <p>Toplam <?= $totalResult ?> fatura</p>
        </div>
    </div>
    <a href="<?= url('accountant/pending-invoices.php') ?>" class="btn-add-new">
        <i class="fas fa-plus"></i>
        <span>Yeni Fatura</span>
    </a>
</div>

<!-- Invoices List -->
<div class="admin-content-card">
    <?php if (empty($invoices)): ?>
        <div class="empty-state">
            <i class="fas fa-file-invoice"></i>
            <h3>Henüz fatura kesilmemiş</h3>
            <p>Fatura kesmek için yukarıdaki <strong>"Yeni Fatura"</strong> butonunu kullanın.</p>
        </div>
    <?php else: ?>
        <div class="deliveries-table-wrapper">
            <table class="deliveries-list-table">
                <thead>
                    <tr>
                        <th width="12%">Fatura No</th>
                        <th width="20%">Müşteri</th>
                        <th width="10%">Sipariş Sayısı</th>
                        <th width="12%">Tutar</th>
                        <th width="15%">Tarih</th>
                        <th width="15%">Yükleyen</th>
                        <th width="16%">İşlem</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($invoices as $invoice): 
                        $uploadedBy = $db->fetchOne(
                            "SELECT full_name FROM users WHERE id = ?",
                            [$invoice['uploaded_by']]
                        );
                    ?>
                        <tr>
                            <td>
                                <strong><?= e($invoice['invoice_number']) ?></strong>
                            </td>
                            <td>
                                <div>
                                    <strong><?= e($invoice['customer_company'] ?: $invoice['customer_name']) ?></strong>
                                    <br>
                                    <small class="text-muted"><?= e($invoice['customer_email']) ?></small>
                                </div>
                            </td>
                            <td>
                                <span class="badge bg-secondary"><?= $invoice['delivery_count'] ?></span>
                            </td>
                            <td>
                                <strong><?= formatMoney($invoice['total_amount'] ?: 0) ?></strong>
                            </td>
                            <td><?= formatDate($invoice['created_at']) ?></td>
                            <td><?= e($uploadedBy['full_name'] ?? '-') ?></td>
                            <td>
                                <div class="action-buttons">
                                    <a href="<?= url('download-invoice.php?id=' . $invoice['id']) ?>" 
                                       class="action-btn detail-btn" 
                                       target="_blank"
                                       title="İndir">
                                        <i class="fas fa-download"></i> İndir
                                    </a>
                                    <button type="button" 
                                            class="action-btn view-btn" 
                                            onclick="viewInvoiceDetails(<?= $invoice['id'] ?>)"
                                            title="Detay">
                                        <i class="fas fa-eye"></i> Detay
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <nav aria-label="Sayfa navigasyonu" class="mt-4">
                <ul class="pagination justify-content-center">
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $page - 1 ?>">Önceki</a>
                        </li>
                    <?php endif; ?>
                    
                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                            <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    
                    <?php if ($page < $totalPages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $page + 1 ?>">Sonraki</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Invoice Details Modal -->
<div class="modal fade" id="invoiceDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Fatura Detayları</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="invoiceDetailsContent">
                <div class="text-center">
                    <div class="spinner-border" role="status">
                        <span class="visually-hidden">Yükleniyor...</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function viewInvoiceDetails(invoiceId) {
    const modal = new bootstrap.Modal(document.getElementById('invoiceDetailsModal'));
    const content = document.getElementById('invoiceDetailsContent');
    
    content.innerHTML = '<div class="text-center"><div class="spinner-border" role="status"><span class="visually-hidden">Yükleniyor...</span></div></div>';
    modal.show();
    
    fetch(`<?= url('accountant/invoice-details.php') ?>?id=${invoiceId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                let html = `
                    <div class="invoice-details">
                        <div class="detail-section">
                            <h6>Fatura Bilgileri</h6>
                            <div class="detail-row">
                                <span class="label">Fatura No:</span>
                                <span class="value">${data.invoice.invoice_number}</span>
                            </div>
                            <div class="detail-row">
                                <span class="label">Müşteri:</span>
                                <span class="value">${data.invoice.customer_name}</span>
                            </div>
                            <div class="detail-row">
                                <span class="label">Tutar:</span>
                                <span class="value">${data.invoice.total_amount}</span>
                            </div>
                            <div class="detail-row">
                                <span class="label">Tarih:</span>
                                <span class="value">${data.invoice.created_at}</span>
                            </div>
                        </div>
                        <div class="detail-section">
                            <h6>İlgili Siparişler (${data.deliveries.length})</h6>
                            <div class="deliveries-list">
                `;
                
                data.deliveries.forEach(delivery => {
                    html += `
                        <div class="delivery-item">
                            <span>#${delivery.id}</span>
                            <span>${delivery.delivery_district}</span>
                            <span>${delivery.delivery_fee}</span>
                            <a href="<?= url('admin/delivery-detail.php?id=') ?>${delivery.id}" target="_blank" class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-eye"></i>
                            </a>
                        </div>
                    `;
                });
                
                html += `
                            </div>
                        </div>
                    </div>
                `;
                
                content.innerHTML = html;
            } else {
                content.innerHTML = '<div class="alert alert-danger">' + data.message + '</div>';
            }
        })
        .catch(error => {
            content.innerHTML = '<div class="alert alert-danger">Detaylar yüklenirken bir hata oluştu.</div>';
        });
}
</script>

<style>
.action-buttons {
    display: flex;
    gap: 8px;
}

.view-btn {
    background: #1a1a1a;
    color: #ffffff;
    border: none;
    padding: 6px 12px;
    border-radius: 6px;
    font-size: 0.875rem;
    cursor: pointer;
    transition: background 0.2s;
}

.view-btn:hover {
    background: #2d2d2d;
}

.invoice-details {
    padding: 10px 0;
}

.detail-section {
    margin-bottom: 25px;
}

.detail-section h6 {
    font-weight: 600;
    margin-bottom: 15px;
    color: #1a1a1a;
    padding-bottom: 10px;
    border-bottom: 1px solid #e2e8f0;
}

.detail-row {
    display: flex;
    justify-content: space-between;
    padding: 8px 0;
    border-bottom: 1px solid #f1f5f9;
}

.detail-row .label {
    font-weight: 500;
    color: #64748b;
}

.detail-row .value {
    font-weight: 600;
    color: #1a1a1a;
}

.deliveries-list {
    max-height: 300px;
    overflow-y: auto;
}

.delivery-item {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 10px;
    background: #f8fafc;
    border-radius: 6px;
    margin-bottom: 8px;
}

.delivery-item span {
    flex: 1;
    font-size: 0.875rem;
}
</style>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
