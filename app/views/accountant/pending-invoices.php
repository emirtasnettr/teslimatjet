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

// Fatura eklenmemiş teslim edilmiş siparişleri getir
$totalResult = $db->fetchOne(
    "SELECT COUNT(*) as total
     FROM deliveries d
     LEFT JOIN customers c ON d.customer_id = c.id
     LEFT JOIN users u ON c.user_id = u.id
     LEFT JOIN invoice_deliveries id_rel ON d.id = id_rel.delivery_id
     WHERE d.status = 'delivered' 
     AND id_rel.id IS NULL"
)['total'];

$totalPages = ceil($totalResult / $perPage);

// Teslim edilmiş ve fatura eklenmemiş siparişleri getir
$deliveries = $db->fetchAll(
    "SELECT d.*,
            c.id as customer_id,
            c.company_name as customer_company,
            u.full_name as customer_name,
            u.email as customer_email,
            cou_u.full_name as courier_name
     FROM deliveries d
     LEFT JOIN customers c ON d.customer_id = c.id
     LEFT JOIN users u ON c.user_id = u.id
     LEFT JOIN couriers cou ON d.courier_id = cou.id
     LEFT JOIN users cou_u ON cou.user_id = cou_u.id
     LEFT JOIN invoice_deliveries id_rel ON d.id = id_rel.delivery_id
     WHERE d.status = 'delivered' 
     AND id_rel.id IS NULL
     ORDER BY d.customer_id, d.actual_delivery_time DESC
     LIMIT ? OFFSET ?",
    [$perPage, $offset]
);

// Müşteri bazında grupla ve istatistikleri hesapla
$groupedDeliveries = [];
foreach ($deliveries as $delivery) {
    $customerId = $delivery['customer_id'];
    if (!isset($groupedDeliveries[$customerId])) {
        // Bu müşterinin tüm siparişlerini say ve topla
        $customerStats = $db->fetchOne(
            "SELECT COUNT(*) as delivery_count, COALESCE(SUM(d.delivery_fee), 0) as total_amount
             FROM deliveries d
             LEFT JOIN invoice_deliveries id_rel ON d.id = id_rel.delivery_id
             WHERE d.customer_id = ? 
             AND d.status = 'delivered' 
             AND id_rel.id IS NULL",
            [$customerId]
        );
        
        $groupedDeliveries[$customerId] = [
            'customer' => [
                'id' => $customerId,
                'name' => $delivery['customer_name'],
                'company' => $delivery['customer_company'],
                'email' => $delivery['customer_email'],
                'total_amount' => $customerStats['total_amount'],
                'delivery_count' => $customerStats['delivery_count']
            ],
            'deliveries' => []
        ];
    }
    $groupedDeliveries[$customerId]['deliveries'][] = $delivery;
}

$pageTitle = 'Bekleyen Faturalar';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Page Header -->
<div class="admin-page-header">
    <div class="header-content">
        <div class="header-icon">
            <i class="fas fa-clock"></i>
        </div>
        <div class="header-text">
            <h1>Bekleyen Faturalar</h1>
            <p>Toplam <?= $totalResult ?> fatura bekleyen teslimat</p>
        </div>
    </div>
    <button type="button" class="btn-add-new" onclick="createInvoice()" id="createInvoiceBtn" disabled>
        <i class="fas fa-file-invoice"></i>
        <span>Fatura Ekle</span>
    </button>
</div>

<!-- Form (hidden) -->
<form id="invoiceForm" method="GET" action="<?= url('accountant/create-invoice.php') ?>" style="display: none;">
    <input type="hidden" id="delivery_ids" name="delivery_ids" value="">
</form>

<!-- Deliveries List -->
<div class="admin-content-card">
    <?php if (empty($groupedDeliveries)): ?>
        <div class="empty-state">
            <i class="fas fa-check-circle"></i>
            <h3>Tüm siparişler için fatura kesilmiş</h3>
            <p>Fatura bekleyen teslimat bulunmuyor.</p>
        </div>
    <?php else: ?>
        <div class="pending-invoices-container">
            <?php foreach ($groupedDeliveries as $customerId => $group): ?>
                <div class="customer-invoice-group">
                    <div class="group-header">
                        <div class="group-customer-info">
                            <div class="customer-name-row">
                                <h3><?= e($group['customer']['company'] ?: $group['customer']['name']) ?></h3>
                                <span class="customer-badge"><?= $group['customer']['delivery_count'] ?> sipariş</span>
                            </div>
                            <p class="customer-email"><?= e($group['customer']['email']) ?></p>
                            <p class="customer-total">
                                <strong>Toplam Tutar:</strong> <?= formatMoney($group['customer']['total_amount']) ?>
                            </p>
                        </div>
                        <div class="group-actions">
                            <label class="select-all-checkbox">
                                <input type="checkbox" class="customer-select-all" data-customer-id="<?= $customerId ?>">
                                <span>Tümünü Seç</span>
                            </label>
                        </div>
                    </div>
                    
                    <div class="deliveries-table-wrapper">
                        <table class="pending-deliveries-table">
                            <thead>
                                <tr>
                                    <th width="40px">
                                        <input type="checkbox" class="select-all-main">
                                    </th>
                                    <th width="80px">Sipariş #</th>
                                    <th width="140px">Teslim Tarihi</th>
                                    <th width="120px">Alış İlçe</th>
                                    <th width="120px">Varış İlçe</th>
                                    <th width="100px">Ücret</th>
                                    <th width="130px">Kurye</th>
                                    <th width="100px" class="text-center">İşlem</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($group['deliveries'] as $delivery): ?>
                                    <tr>
                                        <td class="checkbox-cell">
                                            <input type="checkbox" 
                                                   class="delivery-checkbox" 
                                                   name="selected_deliveries[]" 
                                                   value="<?= $delivery['id'] ?>"
                                                   data-customer-id="<?= $customerId ?>"
                                                   data-amount="<?= $delivery['delivery_fee'] ?>">
                                        </td>
                                        <td class="delivery-id-cell">
                                            <strong>#<?= $delivery['id'] ?></strong>
                                        </td>
                                        <td class="date-cell">
                                            <?= formatDate($delivery['actual_delivery_time'] ?: $delivery['created_at'], 'd.m.Y H:i') ?>
                                        </td>
                                        <td class="district-cell">
                                            <span class="district-badge"><?= e($delivery['pickup_district'] ?: '-') ?></span>
                                        </td>
                                        <td class="district-cell">
                                            <span class="district-badge"><?= e($delivery['delivery_district']) ?></span>
                                        </td>
                                        <td class="amount-cell">
                                            <strong><?= formatMoney($delivery['delivery_fee']) ?></strong>
                                        </td>
                                        <td class="courier-cell">
                                            <?php if ($delivery['courier_name']): ?>
                                                <span class="courier-name"><?= e($delivery['courier_name']) ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="action-cell">
                                            <a href="<?= url('accountant/delivery-detail.php?id=' . $delivery['id']) ?>" 
                                               class="btn-detail" 
                                               target="_blank"
                                               title="Detay Görüntüle">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <nav aria-label="Sayfa navigasyonu" class="mt-4">
                <ul class="pagination justify-content-center">
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $page - 1 ?>">
                                <i class="fas fa-chevron-left"></i> Önceki
                            </a>
                        </li>
                    <?php endif; ?>
                    
                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                            <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    
                    <?php if ($page < $totalPages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $page + 1 ?>">
                                Sonraki <i class="fas fa-chevron-right"></i>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
let selectedDeliveries = new Set();
let selectedCustomers = new Set();

// Checkbox değişikliklerini dinle
document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.delivery-checkbox');
    const selectAllMain = document.querySelector('.select-all-main');
    const customerSelectAlls = document.querySelectorAll('.customer-select-all');
    const createInvoiceBtn = document.getElementById('createInvoiceBtn');
    
    // Ana "Tümünü Seç" checkbox
    if (selectAllMain) {
        selectAllMain.addEventListener('change', function() {
            checkboxes.forEach(cb => {
                cb.checked = this.checked;
                if (this.checked) {
                    selectedDeliveries.add(cb.value);
                    selectedCustomers.add(cb.dataset.customerId);
                } else {
                    selectedDeliveries.delete(cb.value);
                    selectedCustomers.clear();
                }
            });
            updateCustomerSelectAlls();
            updateCreateButton();
        });
    }
    
    // Müşteri bazında "Tümünü Seç"
    customerSelectAlls.forEach(selectAll => {
        selectAll.addEventListener('change', function() {
            const customerId = this.dataset.customerId;
            const customerCheckboxes = document.querySelectorAll(`.delivery-checkbox[data-customer-id="${customerId}"]`);
            
            customerCheckboxes.forEach(cb => {
                cb.checked = this.checked;
                if (this.checked) {
                    selectedDeliveries.add(cb.value);
                    selectedCustomers.add(customerId);
                } else {
                    customerCheckboxes.forEach(c => {
                        selectedDeliveries.delete(c.value);
                    });
                    selectedCustomers.delete(customerId);
                }
            });
            updateCreateButton();
        });
    });
    
    // Tekil checkbox değişiklikleri
    checkboxes.forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            if (this.checked) {
                selectedDeliveries.add(this.value);
                selectedCustomers.add(this.dataset.customerId);
            } else {
                selectedDeliveries.delete(this.value);
                // Bu müşterinin başka seçili siparişi var mı kontrol et
                const customerId = this.dataset.customerId;
                const customerCheckboxes = Array.from(document.querySelectorAll(`.delivery-checkbox[data-customer-id="${customerId}"]`));
                const hasSelected = customerCheckboxes.some(cb => cb.checked);
                if (!hasSelected) {
                    selectedCustomers.delete(customerId);
                }
            }
            updateCustomerSelectAlls();
            updateCreateButton();
        });
    });
    
    function updateCustomerSelectAlls() {
        customerSelectAlls.forEach(selectAll => {
            const customerId = selectAll.dataset.customerId;
            const customerCheckboxes = Array.from(document.querySelectorAll(`.delivery-checkbox[data-customer-id="${customerId}"]`));
            const allChecked = customerCheckboxes.length > 0 && customerCheckboxes.every(cb => cb.checked);
            selectAll.checked = allChecked;
        });
        
        if (selectAllMain) {
            const allCheckboxes = Array.from(checkboxes);
            selectAllMain.checked = allCheckboxes.length > 0 && allCheckboxes.every(cb => cb.checked);
        }
    }
    
    function updateCreateButton() {
        if (selectedDeliveries.size > 0) {
            createInvoiceBtn.disabled = false;
            createInvoiceBtn.innerHTML = `<i class="fas fa-file-invoice"></i><span>Fatura Ekle (${selectedDeliveries.size})</span>`;
        } else {
            createInvoiceBtn.disabled = true;
            createInvoiceBtn.innerHTML = '<i class="fas fa-file-invoice"></i><span>Fatura Ekle</span>';
        }
    }
});

function createInvoice() {
    const selected = Array.from(selectedDeliveries);
    if (selected.length === 0) {
        alert('Lütfen en az bir sipariş seçin');
        return;
    }
    
    // Müşteri kontrolü - farklı müşterilerden sipariş seçilmişse uyar
    if (selectedCustomers.size > 1) {
        if (!confirm('Farklı müşterilere ait siparişler seçildi. Toplu fatura sadece aynı müşterinin siparişleri için kesilebilir. Devam etmek istiyor musunuz?')) {
            return;
        }
    }
    
    document.getElementById('delivery_ids').value = selected.join(',');
    document.getElementById('invoiceForm').submit();
}
</script>

<style>
.pending-invoices-container {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.customer-invoice-group {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(0,0,0,0.05);
}

.group-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    padding: 20px 24px;
    background: linear-gradient(135deg, #f8fafc 0%, #ffffff 100%);
    border-bottom: 2px solid #e2e8f0;
}

.group-customer-info {
    flex: 1;
}

.customer-name-row {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 8px;
}

.group-customer-info h3 {
    margin: 0;
    font-size: 1.25rem;
    font-weight: 600;
    color: #1a1a1a;
}

.customer-badge {
    background: #1a1a1a;
    color: #ffffff;
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 0.75rem;
    font-weight: 600;
}

.customer-email {
    margin: 4px 0;
    font-size: 0.875rem;
    color: #64748b;
}

.customer-total {
    margin: 8px 0 0 0;
    font-size: 0.9375rem;
    color: #1a1a1a;
}

.customer-total strong {
    color: #64748b;
    font-weight: 500;
}

.group-actions {
    display: flex;
    align-items: center;
}

.select-all-checkbox {
    display: flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
    font-size: 0.875rem;
    font-weight: 500;
    color: #1a1a1a;
    padding: 8px 12px;
    border-radius: 6px;
    transition: background 0.2s;
}

.select-all-checkbox:hover {
    background: rgba(26, 26, 26, 0.05);
}

.select-all-checkbox input[type="checkbox"] {
    width: 18px;
    height: 18px;
    cursor: pointer;
    accent-color: #1a1a1a;
}

.deliveries-table-wrapper {
    overflow-x: auto;
}

.pending-deliveries-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.875rem;
}

.pending-deliveries-table thead {
    background: #f8fafc;
}

.pending-deliveries-table thead th {
    padding: 14px 12px;
    text-align: left;
    font-weight: 600;
    font-size: 0.8125rem;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: 2px solid #e2e8f0;
    white-space: nowrap;
}

.pending-deliveries-table thead th.text-center {
    text-align: center;
}

.pending-deliveries-table tbody td {
    padding: 14px 12px;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
}

.pending-deliveries-table tbody tr:hover {
    background: #f8fafc;
}

.pending-deliveries-table tbody tr:last-child td {
    border-bottom: none;
}

.checkbox-cell {
    text-align: center;
}

.delivery-checkbox {
    width: 18px;
    height: 18px;
    cursor: pointer;
    accent-color: #1a1a1a;
}

.delivery-id-cell {
    font-weight: 600;
    color: #1a1a1a;
}

.date-cell {
    color: #64748b;
    white-space: nowrap;
}

.district-badge {
    display: inline-block;
    padding: 4px 10px;
    background: #f1f5f9;
    color: #475569;
    border-radius: 6px;
    font-size: 0.8125rem;
    font-weight: 500;
}

.amount-cell {
    font-weight: 600;
    color: #1a1a1a;
    white-space: nowrap;
}

.courier-name {
    color: #475569;
    font-weight: 500;
}

.action-cell {
    text-align: center;
}

.btn-detail {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    background: #1a1a1a;
    color: #ffffff;
    border-radius: 8px;
    text-decoration: none;
    transition: all 0.2s;
    font-size: 0.875rem;
}

.btn-detail:hover {
    background: #2d2d2d;
    color: #ffffff;
    transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(26, 26, 26, 0.2);
}

.btn-add-new {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 24px;
    background: #1a1a1a;
    color: #ffffff;
    border: none;
    border-radius: 8px;
    font-size: 0.9375rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
    text-decoration: none;
}

.btn-add-new:hover:not(:disabled) {
    background: #2d2d2d;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(26, 26, 26, 0.3);
}

.btn-add-new:disabled {
    opacity: 0.5;
    cursor: not-allowed;
    background: #94a3b8;
}

.pagination {
    margin-top: 30px;
}

.pagination .page-link {
    color: #1a1a1a;
    border-color: #e2e8f0;
    padding: 8px 14px;
    transition: all 0.2s;
}

.pagination .page-link:hover {
    background-color: #f8fafc;
    border-color: #1a1a1a;
    color: #1a1a1a;
}

.pagination .page-item.active .page-link {
    background-color: #1a1a1a;
    border-color: #1a1a1a;
    color: #ffffff;
}

@media (max-width: 768px) {
    .group-header {
        flex-direction: column;
        gap: 16px;
    }
    
    .customer-name-row {
        flex-wrap: wrap;
    }
    
    .pending-deliveries-table {
        font-size: 0.8125rem;
    }
    
    .pending-deliveries-table thead th,
    .pending-deliveries-table tbody td {
        padding: 10px 8px;
    }
}
</style>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
