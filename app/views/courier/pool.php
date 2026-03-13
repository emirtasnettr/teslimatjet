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

// İş üzerine alma
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        if ($_POST['action'] === 'take_delivery') {
            try {
                $deliveryId = intval($_POST['delivery_id']);
                $delivery = $deliveryModel->findById($deliveryId);
                
                if ($delivery && !$delivery['courier_id']) {
                    // Varsayılan kazanç hesapla (%70)
                    $earnings = $delivery['delivery_fee'] * 0.7;
                    $deliveryModel->assignCourier($deliveryId, $courier['id'], $earnings);
                    setFlash('success', 'Teslimat üzerinize alındı');
                } else {
                    setFlash('error', 'Bu teslimat artık müsait değil');
                }
            } catch (Exception $e) {
                setFlash('error', $e->getMessage());
            }
        }
    }
    redirect('courier/pool.php');
}

$availableDeliveries = $deliveryModel->getAll(['unassigned' => true]);

$pageTitle = 'İş Havuzu';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="courier-app-page">
    <!-- Mobil Header -->
    <div class="mobile-page-header">
        <div class="page-header-content">
            <div class="page-header-icon pool">
                <i class="fas fa-layer-group"></i>
            </div>
            <div class="page-header-text">
                <h1>İş Havuzu</h1>
                <p><?= count($availableDeliveries) ?> müsait teslimat</p>
            </div>
        </div>
        <button class="refresh-btn" onclick="location.reload()">
            <i class="fas fa-sync-alt"></i>
        </button>
    </div>

    <?php if (empty($availableDeliveries)): ?>
    <!-- Boş Durum -->
    <div class="mobile-empty-state">
        <div class="empty-animation">
            <i class="fas fa-inbox"></i>
        </div>
        <h3>Müsait Teslimat Yok</h3>
        <p>Şu anda havuzda bekleyen teslimat bulunmuyor.</p>
        <button class="btn-refresh-pool" onclick="location.reload()">
            <i class="fas fa-sync-alt"></i>
            Yenile
        </button>
    </div>
    <?php else: ?>
    <!-- Teslimat Listesi -->
    <div class="pool-delivery-list">
        <?php foreach ($availableDeliveries as $delivery): 
            $minutesAgo = floor((time() - strtotime($delivery['created_at'])) / 60);
            $isUrgent = $minutesAgo > 30;
        ?>
        <div class="pool-delivery-card <?= $isUrgent ? 'urgent' : '' ?>">
            <!-- Kart Header -->
            <div class="pool-card-header">
                <div class="delivery-id-time">
                    <span class="delivery-id">#<?= $delivery['id'] ?></span>
                    <span class="delivery-time">
                        <i class="fas fa-clock"></i>
                        <?php if ($minutesAgo < 60): ?>
                            <?= $minutesAgo ?> dk önce
                        <?php else: ?>
                            <?= floor($minutesAgo / 60) ?> saat önce
                        <?php endif; ?>
                    </span>
                </div>
                <div class="header-right">
                    <?php if ($isUrgent): ?>
                    <span class="urgent-badge"><i class="fas fa-fire"></i> Acil</span>
                    <?php endif; ?>
                    <div class="estimated-earning">
                        <span class="earning-label">Kazanç</span>
                        <span class="earning-value"><?= formatMoney($delivery['delivery_fee'] * 0.7) ?></span>
                    </div>
                </div>
            </div>
            
            <!-- Rota Özeti: İlçe + Adres -->
            <div class="pool-route-summary">
                <div class="pool-route-block">
                    <div class="pool-route-line"><span class="pool-route-line-label">Alım Noktası:</span> <?= e($delivery['pickup_district'] ?? '—') ?></div>
                    <div class="pool-route-address"><?= e($delivery['pickup_address_manual'] ?: 'Kayıtlı Adres') ?></div>
                </div>
                <div class="pool-route-block">
                    <div class="pool-route-line"><span class="pool-route-line-label">Varış Noktası:</span> <?= e($delivery['delivery_district']) ?></div>
                    <div class="pool-route-address"><?= e($delivery['delivery_address_manual'] ?: 'Kayıtlı Adres') ?></div>
                </div>
            </div>
            
            <!-- Aksiyon -->
            <form method="POST" class="pool-card-action">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="take_delivery">
                <input type="hidden" name="delivery_id" value="<?= $delivery['id'] ?>">
                <button type="submit" class="btn-take-delivery">
                    <i class="fas fa-hand-pointer"></i>
                    <span>Bu İşi Al</span>
                    <span class="earning-badge"><?= formatMoney($delivery['delivery_fee'] * 0.7) ?></span>
                </button>
            </form>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<style>
/* =============================================
   KURYE İŞ HAVUZU - MOBİL TASARIM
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

/* Mobil Sayfa Header */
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
    margin-bottom: 20px;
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

.page-header-icon.pool {
    background: rgba(255,255,255,0.25);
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

.refresh-btn {
    width: 44px;
    height: 44px;
    background: rgba(255,255,255,0.2);
    border: none;
    border-radius: 12px;
    color: white;
    font-size: 18px;
    cursor: pointer;
    transition: all 0.2s ease;
}

.refresh-btn:hover {
    background: rgba(255,255,255,0.3);
    transform: rotate(180deg);
}

/* Boş Durum */
.mobile-empty-state {
    text-align: center;
    padding: 60px 30px;
    background: white;
    border-radius: 20px;
    margin: 20px 0;
}

.empty-animation {
    width: 100px;
    height: 100px;
    background: linear-gradient(135deg, #f5f6fa 0%, #e9ecef 100%);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 25px;
    font-size: 40px;
    color: #dee2e6;
}

.mobile-empty-state h3 {
    font-size: 20px;
    color: #333;
    margin: 0 0 10px;
}

.mobile-empty-state p {
    color: #6c757d;
    margin: 0 0 25px;
}

.btn-refresh-pool {
    padding: 14px 30px;
    background: linear-gradient(135deg, #2d2d2d 0%, #1a1a1a 100%);
    color: white;
    border: none;
    border-radius: 12px;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

/* Havuz Teslimat Listesi */
.pool-delivery-list {
    display: flex;
    flex-direction: column;
    gap: 16px;
    padding-bottom: 20px;
}

/* Havuz Teslimat Kartı */
.pool-delivery-card {
    background: white;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 2px 15px rgba(0,0,0,0.06);
    position: relative;
}

.pool-delivery-card.urgent {
    border: 2px solid #e74c3c;
}

/* Kart Header */
.pool-card-header {
    padding: 18px 20px;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    border-bottom: 1px solid #f1f3f4;
}

.header-right {
    display: flex;
    align-items: center;
    gap: 10px;
}

.urgent-badge {
    background: #e74c3c;
    color: white;
    padding: 4px 10px;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    white-space: nowrap;
}

.delivery-id-time {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.delivery-id {
    font-size: 18px;
    font-weight: 700;
    color: #333;
}

.delivery-time {
    font-size: 12px;
    color: #6c757d;
    display: flex;
    align-items: center;
    gap: 5px;
}

.estimated-earning {
    text-align: right;
}

.earning-label {
    display: block;
    font-size: 11px;
    color: #6c757d;
    text-transform: uppercase;
}

.earning-value {
    font-size: 20px;
    font-weight: 700;
    color: #1a1a1a;
}

/* İlçe Rota Badge */
/* Rota Özeti: İlçe + Adres */
.pool-route-summary {
    padding: 12px 20px;
    border-top: 1px solid #f1f3f4;
    font-size: 14px;
}

.pool-route-summary .pool-route-block {
    margin-bottom: 10px;
}

.pool-route-summary .pool-route-block:last-child {
    margin-bottom: 0;
}

.pool-route-summary .pool-route-line {
    display: flex;
    align-items: baseline;
    gap: 6px;
    margin-bottom: 2px;
    color: #333;
    font-weight: 500;
}

.pool-route-summary .pool-route-line-label {
    color: #6c757d;
    font-size: 13px;
    flex-shrink: 0;
}

.pool-route-summary .pool-route-address {
    font-size: 13px;
    color: #495057;
    padding-left: 0;
    word-wrap: break-word;
    overflow-wrap: break-word;
    white-space: normal;
    line-height: 1.4;
}

/* Aksiyon */
.pool-card-action {
    padding: 0 20px 20px;
}

.btn-take-delivery {
    width: 100%;
    padding: 16px 24px;
    background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
    color: white;
    border: none;
    border-radius: 14px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    transition: all 0.2s ease;
    -webkit-tap-highlight-color: transparent;
}

.btn-take-delivery:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(34, 197, 94, 0.4);
}

.btn-take-delivery:active {
    transform: scale(0.98);
}

.btn-take-delivery .earning-badge {
    background: rgba(255,255,255,0.25);
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 14px;
}

/* Responsive */
@media (min-width: 768px) {
    .courier-app-page {
        max-width: 600px;
        margin: 0 auto;
    }
    
    .mobile-page-header {
        margin: -20px -20px 20px -20px;
        border-radius: 0 0 24px 24px;
    }
}
</style>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
