<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::courier();

$courierModel = new Courier();
$courier = $courierModel->findByUserId($_SESSION['user_id']);
$db = Database::getInstance();

$earnings = $db->fetchAll(
    "SELECT ce.*, d.id as delivery_id, d.delivery_district, d.status as delivery_status
     FROM courier_earnings ce
     JOIN deliveries d ON ce.delivery_id = d.id
     WHERE ce.courier_id = ?
     ORDER BY ce.created_at DESC",
    [$courier['id']]
);

// Bu haftanın kazancı
$weeklyEarnings = $db->fetchOne(
    "SELECT COALESCE(SUM(amount), 0) as total FROM courier_earnings 
     WHERE courier_id = ? AND YEARWEEK(created_at) = YEARWEEK(NOW())",
    [$courier['id']]
)['total'] ?? 0;

// Bu ayın kazancı
$monthlyEarnings = $db->fetchOne(
    "SELECT COALESCE(SUM(amount), 0) as total FROM courier_earnings 
     WHERE courier_id = ? AND MONTH(created_at) = MONTH(NOW()) AND YEAR(created_at) = YEAR(NOW())",
    [$courier['id']]
)['total'] ?? 0;

$pageTitle = 'Kazançlarım';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="courier-app-page">
    <!-- Mobil Header -->
    <div class="mobile-page-header earnings-header">
        <div class="page-header-content">
            <div class="page-header-icon">
                <i class="fas fa-wallet"></i>
            </div>
            <div class="page-header-text">
                <h1>Kazançlarım</h1>
                <p>Tüm kazanç detaylarınız</p>
            </div>
        </div>
    </div>

    <!-- Toplam Kazanç Kartı -->
    <div class="earnings-hero-card">
        <div class="hero-top">
            <span class="hero-label">Toplam Kazanç</span>
            <span class="hero-value"><?= formatMoney($courier['total_earnings']) ?></span>
        </div>
        <div class="hero-divider"></div>
        <div class="hero-bottom">
            <div class="hero-stat">
                <span class="stat-value pending"><?= formatMoney($courier['pending_balance']) ?></span>
                <span class="stat-label">Bekleyen</span>
            </div>
            <div class="hero-stat">
                <span class="stat-value paid"><?= formatMoney($courier['total_earnings'] - $courier['pending_balance']) ?></span>
                <span class="stat-label">Ödenen</span>
            </div>
        </div>
    </div>

    <!-- Dönem Kazançları -->
    <div class="period-earnings-row">
        <div class="period-card">
            <div class="period-icon weekly">
                <i class="fas fa-calendar-week"></i>
            </div>
            <div class="period-info">
                <span class="period-label">Bu Hafta</span>
                <span class="period-value"><?= formatMoney($weeklyEarnings) ?></span>
            </div>
        </div>
        <div class="period-card">
            <div class="period-icon monthly">
                <i class="fas fa-calendar-alt"></i>
            </div>
            <div class="period-info">
                <span class="period-label">Bu Ay</span>
                <span class="period-value"><?= formatMoney($monthlyEarnings) ?></span>
            </div>
        </div>
    </div>

    <!-- Kazanç Listesi -->
    <div class="earnings-section">
        <div class="section-title">
            <span class="section-title-icon"><i class="fas fa-history"></i></span>
            <span>Kazanç Geçmişi</span>
        </div>

        <?php if (empty($earnings)): ?>
        <div class="mobile-empty-state small">
            <div class="empty-animation">
                <i class="fas fa-coins"></i>
            </div>
            <h3>Henüz Kazanç Yok</h3>
            <p>Teslimat tamamladığınızda kazançlarınız burada görünecek</p>
        </div>
        <?php else: ?>
        <div class="earnings-list">
            <?php foreach ($earnings as $earning): ?>
            <div class="earning-item <?= $earning['status'] === 'paid' ? 'paid' : 'pending' ?>">
                <div class="earning-icon">
                    <i class="fas fa-<?= $earning['status'] === 'paid' ? 'check-circle' : 'clock' ?>"></i>
                </div>
                <div class="earning-details">
                    <div class="earning-top-row">
                        <span class="earning-id">#<?= $earning['delivery_id'] ?></span>
                        <span class="earning-status <?= $earning['status'] ?>">
                            <?= $earning['status'] === 'paid' ? 'Ödendi' : 'Bekliyor' ?>
                        </span>
                    </div>
                    <div class="earning-location"><?= e($earning['delivery_district']) ?></div>
                    <div class="earning-date">
                        <i class="fas fa-calendar"></i>
                        <?= formatDate($earning['created_at'], 'd.m.Y H:i') ?>
                    </div>
                </div>
                <div class="earning-amount <?= $earning['status'] ?>">
                    +<?= formatMoney($earning['amount']) ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<style>
/* =============================================
   KURYE KAZANÇLARIM - MOBİL TASARIM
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
    margin-bottom: 20px;
    color: white;
    box-sizing: border-box;
}

.mobile-page-header.earnings-header {
    background: linear-gradient(135deg, #2d2d2d 0%, #1a1a1a 100%);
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

/* Hero Kart */
.earnings-hero-card {
    background: white;
    border-radius: 20px;
    padding: 24px;
    margin-bottom: 16px;
    box-shadow: 0 2px 15px rgba(0,0,0,0.06);
}

.hero-top {
    text-align: center;
    margin-bottom: 20px;
}

.hero-label {
    display: block;
    font-size: 13px;
    color: #6c757d;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 8px;
}

.hero-value {
    font-size: 36px;
    font-weight: 700;
    color: #1a1a1a;
}

.hero-divider {
    height: 1px;
    background: #e9ecef;
    margin: 0 -24px 20px;
}

.hero-bottom {
    display: flex;
    justify-content: space-around;
}

.hero-stat {
    text-align: center;
}

.hero-stat .stat-value {
    display: block;
    font-size: 20px;
    font-weight: 700;
}

.hero-stat .stat-value.pending {
    color: #64748b;
}

.hero-stat .stat-value.paid {
    color: #374151;
}

.hero-stat .stat-label {
    font-size: 12px;
    color: #6c757d;
}

/* Dönem Kartları */
.period-earnings-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin-bottom: 24px;
}

.period-card {
    background: white;
    border-radius: 16px;
    padding: 16px;
    display: flex;
    align-items: center;
    gap: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.04);
}

.period-icon {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
}

.period-icon.weekly {
    background: #f1f5f9;
    color: #475569;
}

.period-icon.monthly {
    background: #e2e8f0;
    color: #64748b;
}

.period-info {
    flex: 1;
}

.period-label {
    display: block;
    font-size: 12px;
    color: #6c757d;
}

.period-value {
    font-size: 18px;
    font-weight: 700;
    color: #333;
}

/* Kazanç Bölümü */
.earnings-section {
    margin-bottom: 20px;
}

.section-title {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 16px;
    font-weight: 600;
    color: #333;
    margin-bottom: 16px;
    padding-left: 4px;
}

.section-title-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    background: #e2e8f0;
    color: #1a1a1a;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
}

.section-title-icon i {
    color: inherit;
}

/* Boş Durum */
.mobile-empty-state {
    text-align: center;
    padding: 40px 20px;
    background: white;
    border-radius: 20px;
}

.mobile-empty-state.small {
    padding: 30px 20px;
}

.empty-animation {
    width: 70px;
    height: 70px;
    background: linear-gradient(135deg, #f5f6fa 0%, #e9ecef 100%);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 16px;
    font-size: 28px;
    color: #dee2e6;
}

.mobile-empty-state h3 {
    font-size: 16px;
    color: #333;
    margin: 0 0 6px;
}

.mobile-empty-state p {
    color: #6c757d;
    margin: 0;
    font-size: 13px;
}

/* Kazanç Listesi */
.earnings-list {
    background: white;
    border-radius: 20px;
    overflow: hidden;
}

.earning-item {
    display: flex;
    align-items: center;
    padding: 16px 20px;
    border-bottom: 1px solid #f1f3f4;
    gap: 14px;
}

.earning-item:last-child {
    border-bottom: none;
}

.earning-icon {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    flex-shrink: 0;
    background: #e2e8f0 !important;
    color: #1a1a1a !important;
}

.earning-item.paid .earning-icon {
    background: #e2e8f0 !important;
    color: #1a1a1a !important;
}

.earning-item.pending .earning-icon {
    background: #cbd5e1 !important;
    color: #1a1a1a !important;
}

.earning-details {
    flex: 1;
    min-width: 0;
}

.earning-top-row {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 4px;
}

.earning-id {
    font-weight: 600;
    font-size: 15px;
    color: #333;
}

.earning-status {
    font-size: 11px;
    padding: 3px 8px;
    border-radius: 10px;
    font-weight: 500;
}

.earning-status.paid {
    background: #f1f5f9;
    color: #374151;
}

.earning-status.pending {
    background: #e2e8f0;
    color: #64748b;
}

.earning-location {
    font-size: 14px;
    color: #495057;
    margin-bottom: 4px;
}

.earning-date {
    font-size: 12px;
    color: #adb5bd;
    display: flex;
    align-items: center;
    gap: 5px;
}

.earning-amount {
    font-size: 16px;
    font-weight: 700;
    white-space: nowrap;
}

.earning-amount.paid {
    color: #374151;
}

.earning-amount.pending {
    color: #64748b;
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
