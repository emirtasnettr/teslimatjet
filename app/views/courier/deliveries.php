<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::courier();

$courierModel = new Courier();
$courier = $courierModel->findByUserId($_SESSION['user_id']);
$deliveryModel = new Delivery();
$db = Database::getInstance();

// Durum güncelleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        if ($_POST['action'] === 'update_status') {
            try {
                $deliveryId = intval($_POST['delivery_id']);
                $status = $_POST['status'];
                $deliveryModel->updateStatus($deliveryId, $status, $_SESSION['user_id']);
                setFlash('success', 'Durum güncellendi');
            } catch (Exception $e) {
                setFlash('error', $e->getMessage());
            }
        }
    }
    redirect('courier/deliveries.php');
}

// Aktif teslimatlar
$activeDeliveries = $db->fetchAll(
    "SELECT * FROM deliveries WHERE courier_id = ? AND status IN ('assigned', 'on_way_pickup', 'on_way_delivery') ORDER BY created_at DESC",
    [$courier['id']]
);

// Tamamlanan teslimatlar
$completedDeliveries = $db->fetchAll(
    "SELECT * FROM deliveries WHERE courier_id = ? AND status = 'delivered' ORDER BY actual_delivery_time DESC LIMIT 20",
    [$courier['id']]
);

$pageTitle = 'Teslimatlarım';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="courier-app-page">
    <!-- Mobil Header -->
    <div class="mobile-page-header">
        <div class="page-header-content">
            <div class="page-header-icon deliveries">
                <i class="fas fa-box"></i>
            </div>
            <div class="page-header-text">
                <h1>Teslimatlarım</h1>
                <p><?= count($activeDeliveries) ?> aktif teslimat</p>
            </div>
        </div>
    </div>

    <!-- Tab Menüsü -->
    <div class="mobile-tabs">
        <button class="mobile-tab active" data-tab="active">
            <i class="fas fa-shipping-fast"></i>
            Aktif
            <?php if (count($activeDeliveries) > 0): ?>
                <span class="tab-badge"><?= count($activeDeliveries) ?></span>
            <?php endif; ?>
        </button>
        <button class="mobile-tab" data-tab="completed">
            <i class="fas fa-check-circle"></i>
            Tamamlanan
        </button>
    </div>

    <!-- Aktif Teslimatlar -->
    <div class="tab-content active" id="tab-active">
        <?php if (empty($activeDeliveries)): ?>
        <div class="mobile-empty-state small">
            <div class="empty-animation">
                <i class="fas fa-inbox"></i>
            </div>
            <h3>Aktif Teslimat Yok</h3>
            <p>İş havuzundan yeni teslimat alabilirsiniz</p>
            <a href="<?= url('courier/pool.php') ?>" class="btn-go-pool">
                <i class="fas fa-layer-group"></i>
                İş Havuzuna Git
            </a>
        </div>
        <?php else: ?>
        <div class="active-deliveries-list">
            <?php foreach ($activeDeliveries as $delivery): 
                $statusInfoMap = [
                    'assigned' => ['text' => 'Atandı', 'color' => '#3498db', 'icon' => 'fa-clock', 'next' => 'on_way_pickup', 'nextText' => 'Yola Çıktım'],
                    'on_way_pickup' => ['text' => 'Alıma Gidiliyor', 'color' => '#f39c12', 'icon' => 'fa-route', 'next' => 'on_way_delivery', 'nextText' => 'Aldım, Teslimata Gidiyorum'],
                    'on_way_delivery' => ['text' => 'Teslimata Gidiliyor', 'color' => '#9b59b6', 'icon' => 'fa-truck', 'next' => 'delivered', 'nextText' => 'Teslim Ettim'],
                ];
                $statusInfo = $statusInfoMap[$delivery['status']] ?? ['text' => 'Bekliyor', 'color' => '#95a5a6', 'icon' => 'fa-hourglass', 'next' => '', 'nextText' => ''];
            ?>
            <div class="delivery-action-card" style="--status-color: <?= $statusInfo['color'] ?>">
                <div class="delivery-status-indicator"></div>
                
                <!-- Header -->
                <div class="delivery-card-top">
                    <div class="delivery-meta">
                        <span class="delivery-id">#<?= $delivery['id'] ?></span>
                        <span class="delivery-status-badge">
                            <i class="fas <?= $statusInfo['icon'] ?>"></i>
                            <?= $statusInfo['text'] ?>
                        </span>
                    </div>
                    <div class="delivery-earning">
                        <?= formatMoney($delivery['courier_earnings'] ?? 0) ?>
                    </div>
                </div>
                
                <!-- İlçe Rotası -->
                <div class="delivery-route-badge">
                    <span class="route-from"><?= e($delivery['pickup_district'] ?? 'Alım') ?></span>
                    <i class="fas fa-long-arrow-alt-right"></i>
                    <span class="route-to"><?= e($delivery['delivery_district']) ?></span>
                </div>
                
                <!-- Rota -->
                <div class="delivery-route-compact">
                    <div class="route-item pickup">
                        <div class="route-marker"></div>
                        <div class="route-info">
                            <span class="route-type">Alım</span>
                            <span class="route-name"><?= e($delivery['pickup_contact_name']) ?></span>
                            <a href="tel:<?= e($delivery['pickup_contact_phone']) ?>" class="route-phone">
                                <i class="fas fa-phone"></i> <?= e($delivery['pickup_contact_phone']) ?>
                            </a>
                        </div>
                    </div>
                    <div class="route-item delivery">
                        <div class="route-marker"></div>
                        <div class="route-info">
                            <span class="route-type">Teslimat - <?= e($delivery['delivery_district']) ?></span>
                            <span class="route-name"><?= e($delivery['delivery_contact_name']) ?></span>
                            <a href="tel:<?= e($delivery['delivery_contact_phone']) ?>" class="route-phone">
                                <i class="fas fa-phone"></i> <?= e($delivery['delivery_contact_phone']) ?>
                            </a>
                        </div>
                    </div>
                </div>
                
                <!-- Aksiyonlar -->
                <div class="delivery-actions-bar">
                    <?php if ($statusInfo['next']): ?>
                    <form method="POST" class="action-form-main">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="update_status">
                        <input type="hidden" name="delivery_id" value="<?= $delivery['id'] ?>">
                        <input type="hidden" name="status" value="<?= $statusInfo['next'] ?>">
                        <button type="submit" class="btn-main-action">
                            <i class="fas fa-check-circle"></i>
                            <?= $statusInfo['nextText'] ?>
                        </button>
                    </form>
                    <?php endif; ?>
                    <a href="<?= url('courier/delivery-detail.php?id=' . $delivery['id']) ?>" class="btn-detail-action">
                        <i class="fas fa-info-circle"></i>
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Tamamlanan Teslimatlar -->
    <div class="tab-content" id="tab-completed" style="display: none;">
        <?php if (empty($completedDeliveries)): ?>
        <div class="mobile-empty-state small">
            <div class="empty-animation">
                <i class="fas fa-clipboard-check"></i>
            </div>
            <h3>Henüz Tamamlanan Teslimat Yok</h3>
            <p>Teslim ettiğiniz gönderiler burada görünecek</p>
        </div>
        <?php else: ?>
        <div class="completed-list">
            <?php foreach ($completedDeliveries as $delivery): ?>
            <div class="completed-item">
                <div class="completed-icon">
                    <i class="fas fa-check"></i>
                </div>
                <div class="completed-details">
                    <div class="completed-top">
                        <span class="completed-id">#<?= $delivery['id'] ?></span>
                        <span class="completed-date"><?= formatDate($delivery['actual_delivery_time'], 'd.m.Y H:i') ?></span>
                    </div>
                    <div class="completed-location"><?= e($delivery['delivery_district']) ?></div>
                </div>
                <div class="completed-earning">
                    +<?= formatMoney($delivery['courier_earnings'] ?? 0) ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<style>
/* =============================================
   KURYE TESLİMATLARIM - MOBİL TASARIM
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

.mobile-page-header {
    background: linear-gradient(135deg, #2d2d2d 0%, #1a1a1a 100%);
    padding: 24px 30px;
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
    margin-bottom: 0;
    color: white;
    box-sizing: border-box;
}

.page-header-content {
    display: flex;
    align-items: center;
    gap: 15px;
}

.page-header-icon {
    width: 50px;
    height: 50px;
    background: rgba(255,255,255,0.2);
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.page-header-text h1 {
    font-size: 22px;
    font-weight: 700;
    margin: 0;
}

.page-header-text p {
    font-size: 13px;
    margin: 0;
    opacity: 0.9;
}

/* Tab Menüsü */
.mobile-tabs {
    display: flex;
    background: white;
    margin: 0 -15px;
    padding: 0 15px;
    border-bottom: 1px solid #e9ecef;
    position: sticky;
    top: 0;
    z-index: 10;
}

.mobile-tab {
    flex: 1;
    padding: 16px 10px;
    background: none;
    border: none;
    font-size: 14px;
    font-weight: 500;
    color: #6c757d;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    cursor: pointer;
    position: relative;
    transition: all 0.2s ease;
}

.mobile-tab.active {
    color: #2d2d2d;
}

.mobile-tab.active::after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 20%;
    right: 20%;
    height: 3px;
    background: #2d2d2d;
    border-radius: 3px 3px 0 0;
}

.tab-badge {
    background: #e74c3c;
    color: white;
    padding: 2px 8px;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 600;
}

/* Tab İçerik */
.tab-content {
    padding: 20px 0;
}

/* Boş Durum */
.mobile-empty-state {
    text-align: center;
    padding: 50px 30px;
    background: white;
    border-radius: 20px;
    margin: 10px 0;
}

.mobile-empty-state.small {
    padding: 40px 20px;
}

.empty-animation {
    width: 80px;
    height: 80px;
    background: linear-gradient(135deg, #f5f6fa 0%, #e9ecef 100%);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 20px;
    font-size: 32px;
    color: #dee2e6;
}

.mobile-empty-state h3 {
    font-size: 18px;
    color: #333;
    margin: 0 0 8px;
}

.mobile-empty-state p {
    color: #6c757d;
    margin: 0 0 20px;
    font-size: 14px;
}

.btn-go-pool {
    padding: 14px 28px;
    background: linear-gradient(135deg, #2d2d2d 0%, #1a1a1a 100%);
    color: white;
    border: none;
    border-radius: 12px;
    font-size: 15px;
    font-weight: 600;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

/* Aktif Teslimat Listesi */
.active-deliveries-list {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

/* Teslimat Aksiyon Kartı */
.delivery-action-card {
    background: white;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 2px 15px rgba(0,0,0,0.06);
    position: relative;
}

.delivery-status-indicator {
    height: 4px;
    background: var(--status-color);
}

.delivery-card-top {
    padding: 16px 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-bottom: 1px solid #f1f3f4;
}

.delivery-meta {
    display: flex;
    align-items: center;
    gap: 12px;
}

.delivery-id {
    font-size: 18px;
    font-weight: 700;
    color: #333;
}

.delivery-status-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 12px;
    background: color-mix(in srgb, var(--status-color) 15%, white);
    color: var(--status-color);
    border-radius: 20px;
    font-size: 12px;
    font-weight: 500;
}

.delivery-earning {
    font-size: 18px;
    font-weight: 700;
    color: #2ecc71;
}

/* İlçe Rota Badge */
.delivery-route-badge {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    padding: 10px 20px;
    background: #f8f9fa;
    font-size: 14px;
    font-weight: 600;
}

.delivery-route-badge .route-from {
    color: #2196f3;
}

.delivery-route-badge .route-to {
    color: #e91e63;
}

.delivery-route-badge i {
    color: #adb5bd;
    font-size: 14px;
}

/* Kompakt Rota */
.delivery-route-compact {
    padding: 16px 20px;
}

.route-item {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 8px 0;
}

.route-marker {
    width: 12px;
    height: 12px;
    border-radius: 50%;
    margin-top: 4px;
    flex-shrink: 0;
}

.route-item.pickup .route-marker {
    background: #3498db;
}

.route-item.delivery .route-marker {
    background: #e91e63;
}

.route-info {
    flex: 1;
}

.route-type {
    display: block;
    font-size: 11px;
    color: #6c757d;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.route-name {
    display: block;
    font-size: 15px;
    font-weight: 600;
    color: #333;
    margin: 2px 0;
}

.route-phone {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 13px;
    color: #2d2d2d;
    text-decoration: none;
    padding: 6px 12px;
    background: #f0f0ff;
    border-radius: 8px;
    margin-top: 4px;
}

.route-phone:active {
    background: #2d2d2d;
    color: white;
}

/* Aksiyon Bar */
.delivery-actions-bar {
    display: flex;
    gap: 10px;
    padding: 0 20px 20px;
}

.action-form-main {
    flex: 1;
}

.btn-main-action {
    width: 100%;
    padding: 16px 20px;
    background: linear-gradient(135deg, #2ecc71 0%, #27ae60 100%);
    color: white;
    border: none;
    border-radius: 14px;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: all 0.2s ease;
}

.btn-main-action:active {
    transform: scale(0.98);
}

.btn-detail-action {
    width: 54px;
    height: 54px;
    background: #f8f9fa;
    color: #6c757d;
    border: none;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    text-decoration: none;
}

.btn-detail-action:active {
    background: #e9ecef;
}

/* Tamamlanan Liste */
.completed-list {
    background: white;
    border-radius: 20px;
    overflow: hidden;
}

.completed-item {
    display: flex;
    align-items: center;
    padding: 16px 20px;
    border-bottom: 1px solid #f1f3f4;
    gap: 14px;
}

.completed-item:last-child {
    border-bottom: none;
}

.completed-icon {
    width: 40px;
    height: 40px;
    background: #f1f5f9;
    color: #475569;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
    flex-shrink: 0;
}

.completed-details {
    flex: 1;
    min-width: 0;
}

.completed-top {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 4px;
}

.completed-id {
    font-weight: 600;
    font-size: 15px;
    color: #333;
}

.completed-date {
    font-size: 12px;
    color: #adb5bd;
}

.completed-location {
    font-size: 13px;
    color: #6c757d;
}

.completed-earning {
    font-weight: 700;
    color: #2ecc71;
    font-size: 15px;
}

/* Responsive */
@media (min-width: 768px) {
    .courier-app-page {
        max-width: 600px;
        margin: 0 auto;
    }
    
    .mobile-page-header {
        margin: -20px -20px 0 -20px;
        border-radius: 0 0 24px 24px;
    }
    
    .mobile-tabs {
        margin: 0 -20px;
        padding: 0 20px;
    }
}
</style>

<script>
// Tab değiştirme
document.querySelectorAll('.mobile-tab').forEach(tab => {
    tab.addEventListener('click', function() {
        const targetTab = this.dataset.tab;
        
        // Aktif tab'ı değiştir
        document.querySelectorAll('.mobile-tab').forEach(t => t.classList.remove('active'));
        this.classList.add('active');
        
        // İçeriği değiştir
        document.querySelectorAll('.tab-content').forEach(content => {
            content.style.display = 'none';
        });
        document.getElementById('tab-' + targetTab).style.display = 'block';
    });
});
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
