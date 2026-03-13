<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::courier();

$courierModel = new Courier();
$courier = $courierModel->findByUserId($_SESSION['user_id']);
$deliveryModel = new Delivery();

$deliveryId = intval($_GET['id'] ?? 0);
$delivery = $deliveryModel->findById($deliveryId);

if (!$delivery || $delivery['courier_id'] != $courier['id']) {
    setFlash('error', 'Teslimat bulunamadı');
    redirect('courier/deliveries.php');
}

$statusHistory = $deliveryModel->getStatusHistory($deliveryId);

// Durum güncelleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        if ($_POST['action'] === 'update_status') {
            try {
                $status = $_POST['status'];
                $deliveryModel->updateStatus($deliveryId, $status, $_SESSION['user_id']);
                setFlash('success', 'Durum güncellendi');
            } catch (Exception $e) {
                setFlash('error', $e->getMessage());
            }
        }
    }
    redirect('courier/delivery-detail.php?id=' . $deliveryId);
}

$statusInfoMap = [
    'assigned' => ['text' => 'Atandı', 'color' => '#3498db', 'icon' => 'fa-clock', 'next' => 'on_way_pickup', 'nextText' => 'Yola Çıktım'],
    'on_way_pickup' => ['text' => 'Alıma Gidiliyor', 'color' => '#f39c12', 'icon' => 'fa-route', 'next' => 'on_way_delivery', 'nextText' => 'Aldım, Teslimata'],
    'on_way_delivery' => ['text' => 'Teslimata Gidiliyor', 'color' => '#9b59b6', 'icon' => 'fa-truck', 'next' => 'delivered', 'nextText' => 'Teslim Ettim'],
    'delivered' => ['text' => 'Teslim Edildi', 'color' => '#2ecc71', 'icon' => 'fa-check-circle', 'next' => '', 'nextText' => ''],
];
$statusInfo = $statusInfoMap[$delivery['status']] ?? ['text' => 'Bekliyor', 'color' => '#95a5a6', 'icon' => 'fa-hourglass', 'next' => '', 'nextText' => ''];

$pageTitle = 'Teslimat Detayı';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="courier-app-page">
    <!-- Mobil Header -->
    <div class="mobile-page-header detail-header" style="--status-color: <?= $statusInfo['color'] ?>">
        <a href="<?= url('courier/deliveries.php') ?>" class="back-btn">
            <i class="fas fa-arrow-left"></i>
        </a>
        <div class="page-header-center">
            <span class="header-id">#<?= $delivery['id'] ?></span>
            <span class="header-status">
                <i class="fas <?= $statusInfo['icon'] ?>"></i>
                <?= $statusInfo['text'] ?>
            </span>
        </div>
        <div class="header-earning">
            <?= formatMoney($delivery['courier_earnings'] ?? 0) ?>
        </div>
    </div>

    <!-- Durum Kartı -->
    <?php if ($delivery['status'] !== 'delivered' && $statusInfo['next']): ?>
    <div class="status-action-card">
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="update_status">
            <input type="hidden" name="status" value="<?= $statusInfo['next'] ?>">
            <button type="submit" class="btn-status-action" style="--btn-color: <?= $statusInfo['color'] ?>">
                <i class="fas fa-check-circle"></i>
                <span><?= $statusInfo['nextText'] ?></span>
            </button>
        </form>
    </div>
    <?php elseif ($delivery['status'] === 'delivered'): ?>
    <div class="delivered-banner">
        <div class="delivered-icon">
            <i class="fas fa-check-circle"></i>
        </div>
        <div class="delivered-text">
            <span class="delivered-title">Teslim Edildi</span>
            <span class="delivered-time"><?= formatDate($delivery['actual_delivery_time'], 'd.m.Y H:i') ?></span>
        </div>
    </div>
    <?php endif; ?>

    <!-- Alım Bilgileri -->
    <div class="detail-section">
        <div class="section-icon pickup">
            <i class="fas fa-store"></i>
        </div>
        <div class="section-content">
            <span class="section-label">Alım Noktası</span>
            <h3 class="section-name"><?= e($delivery['pickup_contact_name']) ?></h3>
            <p class="section-address"><?= e($delivery['pickup_address_manual'] ?: 'Kayıtlı Adres') ?></p>
            <a href="tel:<?= e($delivery['pickup_contact_phone']) ?>" class="section-phone">
                <i class="fas fa-phone"></i>
                <?= e($delivery['pickup_contact_phone']) ?>
            </a>
        </div>
    </div>

    <!-- Rota Çizgisi -->
    <div class="route-line-vertical">
        <div class="route-dots"></div>
    </div>

    <!-- Teslimat Bilgileri -->
    <div class="detail-section">
        <div class="section-icon delivery">
            <i class="fas fa-map-marker-alt"></i>
        </div>
        <div class="section-content">
            <span class="section-label">Teslimat Noktası</span>
            <span class="section-district"><?= e($delivery['delivery_district']) ?></span>
            <h3 class="section-name"><?= e($delivery['delivery_contact_name']) ?></h3>
            <p class="section-address"><?= e($delivery['delivery_address_manual'] ?: 'Kayıtlı Adres') ?></p>
            <a href="tel:<?= e($delivery['delivery_contact_phone']) ?>" class="section-phone">
                <i class="fas fa-phone"></i>
                <?= e($delivery['delivery_contact_phone']) ?>
            </a>
        </div>
    </div>

    <!-- Teslimat Detayları -->
    <div class="detail-info-card">
        <div class="info-row">
            <div class="info-item">
                <span class="info-label">Kazanç</span>
                <span class="info-value earning"><?= formatMoney($delivery['courier_earnings'] ?? 0) ?></span>
            </div>
            <div class="info-item">
                <span class="info-label">Teslimat Ücreti</span>
                <span class="info-value"><?= formatMoney($delivery['delivery_fee']) ?></span>
            </div>
        </div>
        <div class="info-divider"></div>
        <div class="info-row">
            <div class="info-item">
                <span class="info-label">Oluşturulma</span>
                <span class="info-value"><?= formatDate($delivery['created_at'], 'd.m.Y H:i') ?></span>
            </div>
            <?php if ($delivery['estimated_delivery_time']): ?>
            <div class="info-item">
                <span class="info-label">Tahmini Teslimat</span>
                <span class="info-value"><?= formatDate($delivery['estimated_delivery_time'], 'd.m.Y H:i') ?></span>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($delivery['notes']): ?>
    <!-- Notlar -->
    <div class="notes-card">
        <div class="notes-header">
            <i class="fas fa-sticky-note"></i>
            <span>Notlar</span>
        </div>
        <p class="notes-text"><?= nl2br(e($delivery['notes'])) ?></p>
    </div>
    <?php endif; ?>

    <!-- Durum Geçmişi -->
    <?php if (!empty($statusHistory)): ?>
    <div class="history-card">
        <div class="history-header">
            <i class="fas fa-history"></i>
            <span>Durum Geçmişi</span>
        </div>
        <div class="history-timeline">
            <?php foreach ($statusHistory as $index => $history): 
                $historyStatusMap = [
                    'planned' => ['text' => 'Planlandı', 'color' => '#95a5a6'],
                    'assigned' => ['text' => 'Atandı', 'color' => '#3498db'],
                    'on_way_pickup' => ['text' => 'Alıma Gidiliyor', 'color' => '#f39c12'],
                    'on_way_delivery' => ['text' => 'Teslimata Gidiliyor', 'color' => '#9b59b6'],
                    'delivered' => ['text' => 'Teslim Edildi', 'color' => '#2ecc71'],
                ];
                $historyStatus = $historyStatusMap[$history['status']] ?? ['text' => $history['status'], 'color' => '#95a5a6'];
            ?>
            <div class="timeline-item <?= $index === 0 ? 'current' : '' ?>">
                <div class="timeline-marker" style="background: <?= $historyStatus['color'] ?>"></div>
                <div class="timeline-content">
                    <span class="timeline-status"><?= $historyStatus['text'] ?></span>
                    <span class="timeline-time"><?= formatDate($history['created_at'], 'd.m.Y H:i') ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<style>
/* =============================================
   KURYE TESLİMAT DETAY - MOBİL TASARIM
   ============================================= */

.courier-app-page {
    padding: 0;
    min-height: 100vh;
    background: #f5f6fa;
    overflow-x: hidden;
    padding-bottom: 100px;
    width: 100%;
    box-sizing: border-box;
}

/* Detay Header */
.mobile-page-header.detail-header {
    background: linear-gradient(135deg, #2d2d2d 0%, #1a1a1a 100%);
    padding: 20px 30px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    width: 100vw;
    position: relative;
    left: 50%;
    right: 50%;
    margin-left: -50vw;
    margin-right: -50vw;
    margin-top: 0;
    margin-bottom: 20px;
    color: white;
    box-sizing: border-box;
}

.back-btn {
    width: 40px;
    height: 40px;
    min-width: 40px;
    background: rgba(255,255,255,0.2);
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    text-decoration: none;
    font-size: 16px;
    flex-shrink: 0;
}

.page-header-center {
    flex: 1;
    text-align: center;
    padding: 0 10px;
    min-width: 0;
}

.header-id {
    display: block;
    font-size: 18px;
    font-weight: 700;
}

.header-status {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 11px;
    background: rgba(255,255,255,0.2);
    padding: 4px 10px;
    border-radius: 12px;
    margin-top: 4px;
    white-space: nowrap;
}

.header-earning {
    font-size: 16px;
    font-weight: 700;
    color: #2ecc71;
    background: white;
    padding: 6px 12px;
    border-radius: 12px;
    flex-shrink: 0;
    white-space: nowrap;
}

/* Durum Aksiyon Kartı */
.status-action-card {
    margin-bottom: 20px;
}

.btn-status-action {
    width: 100%;
    padding: 18px 24px;
    background: linear-gradient(135deg, var(--btn-color) 0%, color-mix(in srgb, var(--btn-color) 80%, black) 100%);
    color: white;
    border: none;
    border-radius: 16px;
    font-size: 17px;
    font-weight: 600;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    box-shadow: 0 4px 15px color-mix(in srgb, var(--btn-color) 40%, transparent);
}

.btn-status-action:active {
    transform: scale(0.98);
}

/* Teslim Edildi Banner */
.delivered-banner {
    display: flex;
    align-items: center;
    gap: 16px;
    background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
    padding: 20px;
    border-radius: 16px;
    margin-bottom: 20px;
}

.delivered-icon {
    width: 50px;
    height: 50px;
    background: #475569;
    color: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
}

.delivered-title {
    display: block;
    font-size: 18px;
    font-weight: 700;
    color: #374151;
}

.delivered-time {
    font-size: 13px;
    color: #64748b;
}

/* Detay Bölümleri */
.detail-section {
    background: white;
    border-radius: 16px;
    padding: 20px;
    display: flex;
    gap: 16px;
    margin-bottom: 0;
}

.section-icon {
    width: 50px;
    height: 50px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    flex-shrink: 0;
}

.section-icon.pickup {
    background: #f1f5f9;
    color: #475569;
}

.section-icon.delivery {
    background: #e2e8f0;
    color: #64748b;
}

.section-content {
    flex: 1;
}

.section-label {
    display: block;
    font-size: 11px;
    color: #6c757d;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 4px;
}

.section-district {
    display: inline-block;
    background: #f8f9fa;
    padding: 4px 10px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 500;
    color: #495057;
    margin-bottom: 4px;
}

.section-name {
    font-size: 18px;
    font-weight: 600;
    color: #333;
    margin: 0 0 6px;
}

.section-address {
    font-size: 14px;
    color: #6c757d;
    margin: 0 0 10px;
    line-height: 1.4;
}

.section-phone {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: linear-gradient(135deg, #2d2d2d 0%, #1a1a1a 100%);
    color: white;
    padding: 12px 20px;
    border-radius: 12px;
    text-decoration: none;
    font-size: 15px;
    font-weight: 500;
}

.section-phone:active {
    transform: scale(0.98);
}

/* Rota Çizgisi */
.route-line-vertical {
    display: flex;
    justify-content: center;
    padding: 0 0 0 44px;
    margin: -8px 0;
    position: relative;
    z-index: 1;
}

.route-dots {
    width: 3px;
    height: 30px;
    background: repeating-linear-gradient(
        to bottom,
        #dee2e6 0px,
        #dee2e6 4px,
        transparent 4px,
        transparent 8px
    );
}

/* Bilgi Kartı */
.detail-info-card {
    background: white;
    border-radius: 16px;
    padding: 20px;
    margin-top: 20px;
}

.info-row {
    display: flex;
    justify-content: space-between;
}

.info-item {
    flex: 1;
}

.info-label {
    display: block;
    font-size: 12px;
    color: #6c757d;
    margin-bottom: 4px;
}

.info-value {
    font-size: 15px;
    font-weight: 600;
    color: #333;
}

.info-value.earning {
    color: #2ecc71;
    font-size: 18px;
}

.info-divider {
    height: 1px;
    background: #f1f3f4;
    margin: 16px 0;
}

/* Notlar Kartı */
.notes-card {
    background: #fffbeb;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 16px 20px;
    margin-top: 16px;
}

.notes-header {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    font-weight: 600;
    color: #d97706;
    margin-bottom: 10px;
}

.notes-text {
    font-size: 14px;
    color: #92400e;
    margin: 0;
    line-height: 1.5;
}

/* Geçmiş Kartı */
.history-card {
    background: white;
    border-radius: 16px;
    padding: 20px;
    margin-top: 16px;
}

.history-header {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 16px;
    font-weight: 600;
    color: #333;
    margin-bottom: 20px;
}

.history-header i {
    color: #2d2d2d;
}

.history-timeline {
    position: relative;
}

.timeline-item {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding-bottom: 20px;
    position: relative;
}

.timeline-item:last-child {
    padding-bottom: 0;
}

.timeline-item::before {
    content: '';
    position: absolute;
    left: 6px;
    top: 16px;
    bottom: 0;
    width: 2px;
    background: #e9ecef;
}

.timeline-item:last-child::before {
    display: none;
}

.timeline-marker {
    width: 14px;
    height: 14px;
    border-radius: 50%;
    flex-shrink: 0;
    position: relative;
    z-index: 1;
}

.timeline-item.current .timeline-marker {
    box-shadow: 0 0 0 4px color-mix(in srgb, var(--marker-color, #2d2d2d) 30%, transparent);
}

.timeline-content {
    flex: 1;
    padding-top: -2px;
}

.timeline-status {
    display: block;
    font-size: 14px;
    font-weight: 500;
    color: #333;
}

.timeline-time {
    font-size: 12px;
    color: #adb5bd;
}

/* Responsive */
@media (min-width: 768px) {
    .courier-app-page {
        max-width: 600px;
        margin: 0 auto;
    }
    
    .mobile-page-header.detail-header {
        margin: -20px -20px 20px -20px;
        border-radius: 0 0 24px 24px;
    }
}
</style>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
