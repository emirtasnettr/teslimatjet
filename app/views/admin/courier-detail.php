<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::adminOrOperation();

$courierModel = new Courier();
$db = Database::getInstance();

$courierId = intval($_GET['id'] ?? 0);
$courier = $courierModel->findById($courierId);

if (!$courier) {
    setFlash('error', 'Kurye bulunamadı');
    redirect('admin/couriers.php');
}

$deliveries = $db->fetchAll(
    "SELECT * FROM deliveries WHERE courier_id = ? ORDER BY created_at DESC LIMIT 20",
    [$courierId]
);

$earnings = $db->fetchAll(
    "SELECT ce.*, d.id as delivery_id, d.delivery_district 
     FROM courier_earnings ce
     JOIN deliveries d ON ce.delivery_id = d.id
     WHERE ce.courier_id = ?
     ORDER BY ce.created_at DESC LIMIT 20",
    [$courierId]
);

// Ödeme geçmişi
$payments = $db->fetchAll(
    "SELECT cp.*, creator.full_name as created_by_name
     FROM courier_payments cp
     LEFT JOIN users creator ON cp.created_by = creator.id
     WHERE cp.courier_id = ?
     ORDER BY cp.payment_date DESC, cp.created_at DESC LIMIT 10",
    [$courierId]
);

$totalPaid = $db->fetchOne(
    "SELECT COALESCE(SUM(amount), 0) as total FROM courier_payments WHERE courier_id = ?",
    [$courierId]
)['total'];

$bankAccounts = $courierModel->getBankAccounts($courierId);

$pageTitle = 'Kurye Detayı';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">Kurye Detayı: <?= e($courier['full_name']) ?></h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <p><strong>E-posta:</strong> <?= e($courier['email']) ?></p>
                        <p><strong>Telefon:</strong> <?= e($courier['phone'] ?? '-') ?></p>
                        <p><strong>TC Kimlik:</strong> <?= e($courier['identity_number'] ?? '-') ?></p>
                        <p><strong>Araç Türü:</strong> <?= e($courier['vehicle_type'] ?? '-') ?></p>
                        <p><strong>Plaka:</strong> <?= e($courier['license_plate'] ?? '-') ?></p>
                    </div>
                    <div class="col-md-6">
                        <p><strong>Toplam Kazanç:</strong> <?= formatMoney($courier['total_earnings']) ?></p>
                        <p><strong>Bekleyen Ödeme:</strong> <span class="text-warning fw-bold"><?= formatMoney($courier['pending_balance']) ?></span></p>
                        <p><strong>Toplam Ödenen:</strong> <span class="text-success fw-bold"><?= formatMoney($totalPaid) ?></span></p>
                        <div class="mt-3">
                            <a href="<?= url('admin/courier-payments.php?courier_id=' . $courierId) ?>" class="btn btn-primary btn-sm">
                                <i class="fas fa-money-check-alt"></i> Ödeme Ekle
                            </a>
                            <a href="<?= url('admin/couriers.php') ?>" class="btn btn-secondary btn-sm">
                                <i class="fas fa-arrow-left"></i> Geri
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0">Son Teslimatlar</h6>
            </div>
            <div class="card-body">
                <?php if (empty($deliveries)): ?>
                    <p class="text-muted">Henüz teslimat yok</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>İlçe</th>
                                    <th>Durum</th>
                                    <th>Kazanç</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($deliveries as $delivery): ?>
                                    <tr>
                                        <td>
                                            <a href="<?= url('admin/delivery-detail.php?id=' . $delivery['id']) ?>">
                                                #<?= $delivery['id'] ?>
                                            </a>
                                        </td>
                                        <td><?= e($delivery['delivery_district']) ?></td>
                                        <td><?= statusBadge($delivery['status']) ?></td>
                                        <td><?= formatMoney($delivery['courier_earnings'] ?? 0) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <div class="col-md-6">
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0">Kazanç Detayları</h6>
            </div>
            <div class="card-body">
                <?php if (empty($earnings)): ?>
                    <p class="text-muted">Henüz kazanç yok</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Teslimat</th>
                                    <th>İlçe</th>
                                    <th>Kazanç</th>
                                    <th>Durum</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($earnings as $earning): ?>
                                    <tr>
                                        <td>#<?= $earning['delivery_id'] ?></td>
                                        <td><?= e($earning['delivery_district']) ?></td>
                                        <td><?= formatMoney($earning['amount']) ?></td>
                                        <td>
                                            <?php if ($earning['status'] === 'paid'): ?>
                                                <span class="badge bg-success">Ödendi</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning">Bekliyor</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Ödeme Geçmişi -->
<div class="row mt-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0">Ödeme Geçmişi</h6>
                <a href="<?= url('admin/courier-payments.php?courier_id=' . $courierId) ?>" class="btn btn-sm btn-primary">
                    <i class="fas fa-plus"></i> Yeni Ödeme
                </a>
            </div>
            <div class="card-body">
                <?php if (empty($payments)): ?>
                    <p class="text-muted mb-0">Henüz ödeme kaydı yok</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Tarih</th>
                                    <th>Tutar</th>
                                    <th>Dekont</th>
                                    <th>Notlar</th>
                                    <th>Oluşturan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($payments as $payment): ?>
                                    <tr>
                                        <td><?= formatDate($payment['payment_date'], 'd.m.Y') ?></td>
                                        <td class="fw-bold text-success"><?= formatMoney($payment['amount']) ?></td>
                                        <td>
                                            <?php if ($payment['receipt_path']): ?>
                                                <a href="<?= url($payment['receipt_path']) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                                                    <i class="fas fa-file-pdf"></i> Görüntüle
                                                </a>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($payment['notes']): ?>
                                                <span class="text-muted" title="<?= e($payment['notes']) ?>">
                                                    <?= mb_substr($payment['notes'], 0, 30) . (mb_strlen($payment['notes']) > 30 ? '...' : '') ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= e($payment['created_by_name']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if (count($payments) >= 10): ?>
                        <div class="mt-3 text-center">
                            <a href="<?= url('admin/courier-payments.php?courier_id=' . $courierId) ?>" class="btn btn-sm btn-outline-primary">
                                Tüm Ödemeleri Görüntüle
                            </a>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($bankAccounts)): ?>
<div class="row mt-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0">Banka Hesapları</h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <?php foreach ($bankAccounts as $account): ?>
                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-body">
                                    <?php if ($account['is_default']): ?>
                                        <span class="badge bg-primary">Varsayılan</span>
                                    <?php endif; ?>
                                    <h6><?= e($account['bank_name']) ?></h6>
                                    <p class="mb-1">
                                        <strong>IBAN:</strong> <?= e($account['iban']) ?><br>
                                        <strong>Hesap Sahibi:</strong> <?= e($account['account_holder']) ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
