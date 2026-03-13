<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::customer();

$customerModel = new Customer();
$customer = $customerModel->findByUserId($_SESSION['user_id']);
$deliveryModel = new Delivery();

$deliveryId = intval($_GET['id'] ?? 0);
$delivery = $deliveryModel->findById($deliveryId);

if (!$delivery || $delivery['customer_id'] != $customer['id']) {
    setFlash('error', 'Teslimat bulunamadı');
    redirect('customer/deliveries.php');
}

$statusHistory = $deliveryModel->getStatusHistory($deliveryId);

$pageTitle = 'Teslimat Detayı';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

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
                            <strong>Kişi:</strong> <?= e($delivery['pickup_contact_name']) ?><br>
                            <strong>Telefon:</strong> <?= e($delivery['pickup_contact_phone']) ?>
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
                            <strong>Telefon:</strong> <?= e($delivery['delivery_contact_phone']) ?>
                        </p>
                    </div>
                </div>
                
                <hr>
                
                <div class="row">
                    <div class="col-md-6">
                        <p><strong>Durum:</strong> <?= statusBadge($delivery['status']) ?></p>
                        <p><strong>Teslimat Ücreti:</strong> <?= formatMoney($delivery['delivery_fee']) ?></p>
                    </div>
                    <div class="col-md-6">
                        <p><strong>Oluşturulma:</strong> <?= formatDate($delivery['created_at']) ?></p>
                        <?php if ($delivery['estimated_delivery_time']): ?>
                            <p><strong>Tahmini Teslimat:</strong> <?= formatDate($delivery['estimated_delivery_time']) ?></p>
                        <?php endif; ?>
                        <?php if ($delivery['actual_delivery_time']): ?>
                            <p><strong>Teslim Edilme:</strong> <?= formatDate($delivery['actual_delivery_time']) ?></p>
                        <?php endif; ?>
                        <?php if ($delivery['courier_name']): ?>
                            <p><strong>Kurye:</strong> <?= e($delivery['courier_name']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-4">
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
                            <div class="mb-3">
                                <small class="text-muted"><?= formatDate($history['created_at']) ?></small>
                                <div><?= statusBadge($history['status']) ?></div>
                                <?php if ($history['updated_by_name']): ?>
                                    <small class="text-muted"><?= e($history['updated_by_name']) ?></small>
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
