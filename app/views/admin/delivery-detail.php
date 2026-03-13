<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::adminOrOperation();

$deliveryModel = new Delivery();
$courierModel = new Courier();

$deliveryId = intval($_GET['id'] ?? 0);
$delivery = $deliveryModel->findById($deliveryId);

if (!$delivery) {
    setFlash('error', 'Teslimat bulunamadı');
    redirect('admin/deliveries.php');
}

$statusHistory = $deliveryModel->getStatusHistory($deliveryId);
$couriers = $courierModel->getAll();

// Kurye atama veya durum güncelleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        // Teslim edilmiş kontrolü
        if ($delivery['status'] === 'delivered') {
            setFlash('error', 'Teslim edilmiş siparişlerde değişiklik yapılamaz');
        } else {
            if ($_POST['action'] === 'assign') {
                $courierId = intval($_POST['courier_id']);
                $earnings = floatval($_POST['earnings']);
                try {
                    $deliveryModel->assignCourier($deliveryId, $courierId, $earnings);
                    setFlash('success', 'Kurye atandı');
                } catch (Exception $e) {
                    setFlash('error', $e->getMessage());
                }
            } elseif ($_POST['action'] === 'unassign') {
                try {
                    $deliveryModel->unassignCourier($deliveryId);
                    setFlash('success', 'Kurye geri alındı');
                } catch (Exception $e) {
                    setFlash('error', $e->getMessage());
                }
            } elseif ($_POST['action'] === 'update_status') {
                $status = $_POST['status'];
                try {
                    $deliveryModel->updateStatus($deliveryId, $status, $_SESSION['user_id']);
                    setFlash('success', 'Durum güncellendi');
                } catch (Exception $e) {
                    setFlash('error', $e->getMessage());
                }
            }
        }
    }
    redirect('admin/delivery-detail.php?id=' . $deliveryId);
}

$pageTitle = 'Teslimat Detayı';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="row mb-3">
    <div class="col-12">
        <a href="<?= $_SERVER['HTTP_REFERER'] ?? url('admin/deliveries.php') ?>" 
           class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left"></i> Geri
        </a>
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
                
                <div class="row mb-3">
                    <div class="col-md-6">
                        <p><strong>Müşteri:</strong> <?= e($delivery['customer_name']) ?></p>
                        <p><strong>Durum:</strong> <?= statusBadge($delivery['status']) ?></p>
                        <p><strong>Teslimat Ücreti:</strong> <?= formatMoney($delivery['delivery_fee']) ?></p>
                    </div>
                    <div class="col-md-6">
                        <p><strong>Kurye:</strong> <?= $delivery['courier_name'] ? e($delivery['courier_name']) : '-' ?></p>
                        <?php if ($delivery['courier_earnings']): ?>
                            <p><strong>Kurye Kazancı:</strong> <?= formatMoney($delivery['courier_earnings']) ?></p>
                        <?php endif; ?>
                        <p><strong>Oluşturulma:</strong> <?= formatDate($delivery['created_at']) ?></p>
                    </div>
                </div>
                
                <hr>
                
                <?php if ($delivery['status'] === 'delivered'): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> <strong>Teslim Edildi</strong> - Bu siparişte değişiklik yapılamaz.
                    </div>
                <?php else: ?>
                    <h6>Kurye İşlemleri</h6>
                    <?php if ($delivery['courier_id']): ?>
                        <form method="POST" class="mb-2">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="action" value="unassign">
                            <button type="submit" class="btn btn-danger" onclick="return confirm('Kuryeyi geri almak istediğinize emin misiniz?')">
                                <i class="fas fa-times"></i> Kuryeyi Geri Al
                            </button>
                        </form>
                    <?php else: ?>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="action" value="assign">
                            <div class="row">
                                <div class="col-md-6">
                                    <select class="form-select mb-2" name="courier_id" required>
                                        <option value="">Kurye Seçiniz...</option>
                                        <?php foreach ($couriers as $courier): ?>
                                            <option value="<?= $courier['id'] ?>"><?= e($courier['full_name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <input type="number" class="form-control mb-2" name="earnings" 
                                           step="0.01" min="0" placeholder="Kazanç" required
                                           value="<?= $delivery['delivery_fee'] * 0.7 ?>">
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-primary w-100">Ata</button>
                                </div>
                            </div>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
                
                <?php if ($delivery['status'] !== 'delivered'): ?>
                    <hr>
                    
                    <h6>Durum Güncelle</h6>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="update_status">
                        <div class="row">
                            <div class="col-md-8">
                                <select class="form-select" name="status">
                                    <option value="planned" <?= $delivery['status'] === 'planned' ? 'selected' : '' ?>>Planlandı</option>
                                    <option value="assigned" <?= $delivery['status'] === 'assigned' ? 'selected' : '' ?>>Atandı</option>
                                    <option value="on_way_pickup" <?= $delivery['status'] === 'on_way_pickup' ? 'selected' : '' ?>>Göndericiye Gidiyorum</option>
                                    <option value="on_way_delivery" <?= $delivery['status'] === 'on_way_delivery' ? 'selected' : '' ?>>Alıcıya Gidiyorum</option>
                                    <option value="delivered" <?= $delivery['status'] === 'delivered' ? 'selected' : '' ?>>Teslim Edildi</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-primary w-100">Güncelle</button>
                            </div>
                        </div>
                    </form>
                <?php endif; ?>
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
