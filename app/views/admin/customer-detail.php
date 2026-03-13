<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::adminOrOperation();

$customerModel = new Customer();
$db = Database::getInstance();

$customerId = intval($_GET['id'] ?? 0);
$customer = $customerModel->findById($customerId);

if (!$customer) {
    setFlash('error', 'Müşteri bulunamadı');
    redirect('admin/customers.php');
}

$addresses = $db->fetchAll(
    "SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC",
    [$customerId]
);

$deliveries = $db->fetchAll(
    "SELECT * FROM deliveries WHERE customer_id = ? ORDER BY created_at DESC LIMIT 10",
    [$customerId]
);

$invoices = $db->fetchAll(
    "SELECT * FROM invoices WHERE customer_id = ? ORDER BY created_at DESC LIMIT 10",
    [$customerId]
);

$transactions = $db->fetchAll(
    "SELECT * FROM credit_transactions WHERE customer_id = ? ORDER BY created_at DESC LIMIT 10",
    [$customerId]
);

// İstatistikler
$totalDeliveries = $db->fetchOne("SELECT COUNT(*) as count FROM deliveries WHERE customer_id = ?", [$customerId])['count'];
$completedDeliveries = $db->fetchOne("SELECT COUNT(*) as count FROM deliveries WHERE customer_id = ? AND status = 'delivered'", [$customerId])['count'];
$totalSpent = $db->fetchOne("SELECT COALESCE(SUM(delivery_fee), 0) as total FROM deliveries WHERE customer_id = ? AND status = 'delivered'", [$customerId])['total'];

// Kayıt türleri
$registrationTypes = [
    'individual' => ['Bireysel', 'user'],
    'corporate' => ['Kurumsal', 'building'],
    'sole_proprietorship' => ['Şahıs İşletmesi', 'store'],
    'limited' => ['Limited Şirket', 'landmark'],
    'anonymous' => ['Anonim Şirket', 'city']
];
$regType = $registrationTypes[$customer['registration_type']] ?? [$customer['registration_type'], 'user'];

$pageTitle = 'Müşteri Detayı';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Customer Profile Header -->
<div class="customer-profile-header">
    <a href="<?= url('admin/customers.php') ?>" class="back-btn">
        <i class="fas fa-arrow-left"></i>
    </a>
    
    <div class="profile-main">
        <div class="profile-avatar">
            <?= strtoupper(substr($customer['full_name'], 0, 2)) ?>
        </div>
        <div class="profile-info">
            <h1><?= e($customer['full_name']) ?></h1>
            <div class="profile-meta">
                <span class="meta-item">
                    <i class="fas fa-envelope"></i> <?= e($customer['email']) ?>
                </span>
                <?php if ($customer['phone']): ?>
                <span class="meta-item">
                    <i class="fas fa-phone"></i> <?= e($customer['phone']) ?>
                </span>
                <?php endif; ?>
                <span class="meta-item type-badge">
                    <i class="fas fa-<?= $regType[1] ?>"></i> <?= $regType[0] ?>
                </span>
            </div>
        </div>
    </div>
    
    <div class="profile-credit">
        <div class="credit-status <?= $customer['credit_enabled'] ? 'active' : 'inactive' ?>">
            <i class="fas fa-<?= $customer['credit_enabled'] ? 'check-circle' : 'times-circle' ?>"></i>
            <?= $customer['credit_enabled'] ? 'Pul Aktif' : 'Pul Kapalı' ?>
        </div>
        <div class="credit-balance">
            <span class="label">Bakiye</span>
            <span class="amount"><?= formatMoney($customer['credit_balance']) ?></span>
        </div>
    </div>
</div>

<!-- Stats Cards -->
<div class="customer-stats-grid">
    <div class="cust-stat-card">
        <div class="stat-icon blue">
            <i class="fas fa-box"></i>
        </div>
        <div class="stat-content">
            <span class="stat-number"><?= $totalDeliveries ?></span>
            <span class="stat-label">Toplam Teslimat</span>
        </div>
    </div>
    <div class="cust-stat-card">
        <div class="stat-icon green">
            <i class="fas fa-check-circle"></i>
        </div>
        <div class="stat-content">
            <span class="stat-number"><?= $completedDeliveries ?></span>
            <span class="stat-label">Tamamlanan</span>
        </div>
    </div>
    <div class="cust-stat-card">
        <div class="stat-icon purple">
            <i class="fas fa-lira-sign"></i>
        </div>
        <div class="stat-content">
            <span class="stat-number"><?= formatMoney($totalSpent) ?></span>
            <span class="stat-label">Toplam Harcama</span>
        </div>
    </div>
    <div class="cust-stat-card">
        <div class="stat-icon orange">
            <i class="fas fa-map-marker-alt"></i>
        </div>
        <div class="stat-content">
            <span class="stat-number"><?= count($addresses) ?></span>
            <span class="stat-label">Kayıtlı Adres</span>
        </div>
    </div>
</div>

<?php if ($customer['company_name']): ?>
<!-- Company Info -->
<div class="company-info-card">
    <div class="company-header">
        <i class="fas fa-building"></i>
        <h3>Firma Bilgileri</h3>
    </div>
    <div class="company-details">
        <div class="detail-item">
            <span class="label">Firma Adı</span>
            <span class="value"><?= e($customer['company_name']) ?></span>
        </div>
        <?php if ($customer['tax_office']): ?>
        <div class="detail-item">
            <span class="label">Vergi Dairesi</span>
            <span class="value"><?= e($customer['tax_office']) ?></span>
        </div>
        <?php endif; ?>
        <?php if ($customer['tax_number']): ?>
        <div class="detail-item">
            <span class="label">Vergi No</span>
            <span class="value"><?= e($customer['tax_number']) ?></span>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Two Column Layout -->
<div class="customer-detail-grid">
    <!-- Addresses -->
    <div class="detail-card">
        <div class="detail-card-header">
            <div class="header-icon orange">
                <i class="fas fa-map-marked-alt"></i>
            </div>
            <h3>Kayıtlı Adresler</h3>
            <span class="count-badge"><?= count($addresses) ?></span>
        </div>
        <div class="detail-card-body">
            <?php if (empty($addresses)): ?>
                <div class="empty-state-mini">
                    <i class="fas fa-map-marker-alt"></i>
                    <p>Kayıtlı adres yok</p>
                </div>
            <?php else: ?>
                <div class="addresses-list">
                    <?php foreach ($addresses as $address): ?>
                        <div class="address-item <?= $address['is_default'] ? 'default' : '' ?>">
                            <div class="address-icon">
                                <i class="fas fa-<?= $address['is_default'] ? 'star' : 'map-pin' ?>"></i>
                            </div>
                            <div class="address-content">
                                <div class="address-title">
                                    <?= e($address['title']) ?>
                                    <?php if ($address['is_default']): ?>
                                        <span class="default-badge">Varsayılan</span>
                                    <?php endif; ?>
                                </div>
                                <div class="address-text"><?= e($address['address_line1']) ?></div>
                                <div class="address-district"><?= e($address['district']) ?> / İstanbul</div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Recent Deliveries -->
    <div class="detail-card">
        <div class="detail-card-header">
            <div class="header-icon blue">
                <i class="fas fa-truck"></i>
            </div>
            <h3>Son Teslimatlar</h3>
            <a href="<?= url('admin/deliveries.php?customer_id=' . $customerId) ?>" class="view-all">Tümü</a>
        </div>
        <div class="detail-card-body">
            <?php if (empty($deliveries)): ?>
                <div class="empty-state-mini">
                    <i class="fas fa-box"></i>
                    <p>Teslimat yok</p>
                </div>
            <?php else: ?>
                <div class="deliveries-list">
                    <?php foreach ($deliveries as $delivery): ?>
                        <a href="<?= url('admin/delivery-detail.php?id=' . $delivery['id']) ?>" class="delivery-item">
                            <div class="delivery-id">#<?= $delivery['id'] ?></div>
                            <div class="delivery-info">
                                <span class="delivery-district"><?= e($delivery['delivery_district']) ?></span>
                                <span class="delivery-date"><?= formatDate($delivery['created_at']) ?></span>
                            </div>
                            <?= statusBadge($delivery['status']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Second Row -->
<div class="customer-detail-grid">
    <!-- Invoices -->
    <div class="detail-card">
        <div class="detail-card-header">
            <div class="header-icon red">
                <i class="fas fa-file-invoice"></i>
            </div>
            <h3>Faturalar</h3>
            <span class="count-badge"><?= count($invoices) ?></span>
        </div>
        <div class="detail-card-body">
            <?php if (empty($invoices)): ?>
                <div class="empty-state-mini">
                    <i class="fas fa-file-invoice"></i>
                    <p>Fatura yok</p>
                </div>
            <?php else: ?>
                <div class="invoices-list">
                    <?php foreach ($invoices as $invoice): ?>
                        <a href="<?= url('download-invoice.php?id=' . $invoice['id']) ?>" target="_blank" class="invoice-item">
                            <div class="invoice-icon">
                                <i class="fas fa-file-pdf"></i>
                            </div>
                            <div class="invoice-info">
                                <span class="invoice-number"><?= e($invoice['invoice_number']) ?></span>
                                <span class="invoice-date"><?= formatDate($invoice['created_at']) ?></span>
                            </div>
                            <div class="invoice-download">
                                <i class="fas fa-download"></i>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Credit Transactions -->
    <div class="detail-card">
        <div class="detail-card-header">
            <div class="header-icon green">
                <i class="fas fa-history"></i>
            </div>
            <h3>Pul İşlemleri</h3>
        </div>
        <div class="detail-card-body">
            <?php if (empty($transactions)): ?>
                <div class="empty-state-mini">
                    <i class="fas fa-receipt"></i>
                    <p>İşlem geçmişi yok</p>
                </div>
            <?php else: ?>
                <div class="transactions-list-detail">
                    <?php foreach ($transactions as $transaction): 
                        $isPositive = in_array($transaction['transaction_type'], ['deposit', 'package_bonus']);
                        $types = [
                            'deposit' => ['Yatırma', 'arrow-down'],
                            'withdrawal' => ['Çekme', 'arrow-up'],
                            'package_bonus' => ['Paket Bonusu', 'gift'],
                            'delivery_payment' => ['Teslimat Ödemesi', 'truck']
                        ];
                        $type = $types[$transaction['transaction_type']] ?? [$transaction['transaction_type'], 'exchange-alt'];
                    ?>
                        <div class="transaction-item-detail">
                            <div class="trans-icon <?= $isPositive ? 'positive' : 'negative' ?>">
                                <i class="fas fa-<?= $type[1] ?>"></i>
                            </div>
                            <div class="trans-info">
                                <span class="trans-type"><?= $type[0] ?></span>
                                <span class="trans-date"><?= formatDate($transaction['created_at']) ?></span>
                            </div>
                            <div class="trans-amount <?= $isPositive ? 'positive' : 'negative' ?>">
                                <?= $isPositive ? '+' : '-' ?><?= formatMoney($transaction['amount']) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
