<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::accountant();

$deliveryModel = new Delivery();
$db = Database::getInstance();

$deliveryId = intval($_GET['id'] ?? 0);
$delivery = $deliveryModel->findById($deliveryId);

if (!$delivery) {
    setFlash('error', 'Teslimat bulunamadı');
    redirect('accountant/pending-invoices.php');
}

// Müşteri bilgilerini getir
$customer = $db->fetchOne(
    "SELECT c.*, u.full_name as customer_name, u.email as customer_email
     FROM customers c
     LEFT JOIN users u ON c.user_id = u.id
     WHERE c.id = ?",
    [$delivery['customer_id']]
);

// Kurye bilgilerini getir
$courier = null;
if ($delivery['courier_id']) {
    $courier = $db->fetchOne(
        "SELECT cou.*, u.full_name as courier_name
         FROM couriers cou
         LEFT JOIN users u ON cou.user_id = u.id
         WHERE cou.id = ?",
        [$delivery['courier_id']]
    );
}

$statusHistory = $deliveryModel->getStatusHistory($deliveryId);

// Bu teslimat için fatura eklenip eklenmediğini kontrol et
$hasInvoice = $db->fetchOne(
    "SELECT id FROM invoice_deliveries WHERE delivery_id = ?",
    [$deliveryId]
);

$pageTitle = 'Teslimat Detayı';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="row mb-3">
    <div class="col-12 d-flex justify-content-between align-items-center">
        <a href="<?= url('accountant/pending-invoices.php') ?>" 
           class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left"></i> Geri Dön
        </a>
        <?php if ($delivery['status'] === 'delivered' && !$hasInvoice): ?>
            <a href="<?= url('accountant/create-invoice.php?delivery_ids=' . $deliveryId) ?>" 
               class="btn btn-primary">
                <i class="fas fa-file-invoice"></i> Fatura Ekle
            </a>
        <?php elseif ($hasInvoice): ?>
            <span class="badge bg-success">
                <i class="fas fa-check-circle"></i> Fatura Kesilmiş
            </span>
        <?php endif; ?>
    </div>
</div>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">Teslimat #<?= $delivery['id'] ?></h5>
            </div>
            <div class="card-body">
                <div class="row mb-3">
                    <div class="col-md-6">
                        <h6>Alım Bilgileri</h6>
                        <p class="mb-1">
                            <strong>Adres:</strong><br>
                            <?= e($delivery['pickup_address_manual'] ?: 'Kayıtlı Adres') ?>
                        </p>
                        <p class="mb-1">
                            <strong>İlçe:</strong> <?= e($delivery['pickup_district'] ?: '-') ?><br>
                            <strong>Kişi:</strong> <?= e($delivery['pickup_contact_name']) ?><br>
                            <strong>Telefon:</strong> <a href="tel:<?= e($delivery['pickup_contact_phone']) ?>"><?= e($delivery['pickup_contact_phone']) ?></a>
                        </p>
                    </div>
                    <div class="col-md-6">
                        <h6>Teslimat Bilgileri</h6>
                        <p class="mb-1">
                            <strong>Adres:</strong><br>
                            <?= e($delivery['delivery_address_manual'] ?: 'Kayıtlı Adres') ?>
                        </p>
                        <p class="mb-1">
                            <strong>İlçe:</strong> <?= e($delivery['delivery_district']) ?><br>
                            <strong>Kişi:</strong> <?= e($delivery['delivery_contact_name']) ?><br>
                            <strong>Telefon:</strong> <a href="tel:<?= e($delivery['delivery_contact_phone']) ?>"><?= e($delivery['delivery_contact_phone']) ?></a>
                        </p>
                    </div>
                </div>
                
                <hr>
                
                <div class="row mb-3">
                    <div class="col-md-6">
                        <p><strong>Müşteri:</strong> <?= e($customer['company_name'] ?: $customer['customer_name']) ?></p>
                        <p><strong>E-posta:</strong> <?= e($customer['customer_email']) ?></p>
                        <p><strong>Durum:</strong> <?= statusBadge($delivery['status']) ?></p>
                        <p><strong>Teslimat Ücreti:</strong> <?= formatMoney($delivery['delivery_fee']) ?></p>
                        <?php if (!empty($delivery['payment_method'])): ?>
                            <p><strong>Ödeme Yöntemi:</strong> 
                                <?php
                                $paymentMethods = [
                                    'transfer' => 'Havale/EFT',
                                    'card' => 'Kredi Kartı/Banka Kartı',
                                    'debt' => 'Cari Borç',
                                    'credit' => 'Pul Bakiyesi'
                                ];
                                echo $paymentMethods[$delivery['payment_method']] ?? $delivery['payment_method'];
                                ?>
                            </p>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-6">
                        <?php if ($courier): ?>
                            <p><strong>Kurye:</strong> <?= e($courier['courier_name']) ?></p>
                            <?php if ($delivery['courier_earnings']): ?>
                                <p><strong>Kurye Kazancı:</strong> <?= formatMoney($delivery['courier_earnings']) ?></p>
                            <?php endif; ?>
                        <?php else: ?>
                            <p><strong>Kurye:</strong> <span class="text-muted">Atanmamış</span></p>
                        <?php endif; ?>
                        <p><strong>Oluşturulma:</strong> <?= formatDate($delivery['created_at']) ?></p>
                        <?php if ($delivery['actual_delivery_time']): ?>
                            <p><strong>Teslim Tarihi:</strong> <?= formatDate($delivery['actual_delivery_time']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                
                <?php if ($delivery['status'] === 'delivered'): ?>
                    <?php if ($hasInvoice): ?>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i> <strong>Fatura Kesilmiş</strong> - Bu sipariş için fatura oluşturulmuş.
                        </div>
                    <?php else: ?>
                        <div class="alert alert-warning">
                            <i class="fas fa-clock"></i> <strong>Teslim Edildi</strong> - Bu sipariş fatura kesilmeyi bekliyor.
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <div class="col-md-4">
        <?php if ($delivery['status'] === 'delivered' && !$hasInvoice): ?>
            <div class="card mb-3">
                <div class="card-header bg-primary text-white">
                    <h6 class="mb-0"><i class="fas fa-file-invoice"></i> Fatura İşlemleri</h6>
                </div>
                <div class="card-body">
                    <p class="mb-3">Bu teslimat için fatura oluşturabilirsiniz.</p>
                    <a href="<?= url('accountant/create-invoice.php?delivery_ids=' . $deliveryId) ?>" 
                       class="btn btn-primary w-100">
                        <i class="fas fa-file-invoice"></i> Fatura Ekle
                    </a>
                </div>
            </div>
        <?php elseif ($hasInvoice): ?>
            <div class="card mb-3">
                <div class="card-header bg-success text-white">
                    <h6 class="mb-0"><i class="fas fa-check-circle"></i> Fatura Durumu</h6>
                </div>
                <div class="card-body">
                    <p class="mb-0 text-success">
                        <i class="fas fa-check"></i> Bu teslimat için fatura kesilmiş.
                    </p>
                </div>
            </div>
        <?php endif; ?>
        
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0">Durum Geçmişi</h6>
            </div>
            <div class="card-body">
                <?php if (empty($statusHistory)): ?>
                    <p class="text-muted">Henüz durum güncellemesi yok</p>
                <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($statusHistory as $history): ?>
                            <div class="mb-3 pb-3 border-bottom">
                                <small class="text-muted d-block"><?= formatDate($history['created_at'], 'd.m.Y H:i') ?></small>
                                <div class="mt-1"><?= statusBadge($history['status']) ?></div>
                                <?php if ($history['updated_by_name']): ?>
                                    <small class="text-muted d-block mt-1"><?= e($history['updated_by_name']) ?></small>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
