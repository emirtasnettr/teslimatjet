<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::customer();

$customerModel = new Customer();
$customer = $customerModel->findByUserId($_SESSION['user_id']);
$db = Database::getInstance();

// Request ID'yi al
$requestId = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$requestId) {
    redirect('customer/credit.php');
    return;
}

// Request bilgilerini al
$request = $db->fetchOne(
    "SELECT cr.*, cp.name as package_name, cp.credit_amount, cp.bonus_amount, cp.description as package_description
     FROM credit_requests cr
     JOIN credit_packages cp ON cr.package_id = cp.id
     WHERE cr.id = ? AND cr.customer_id = ?",
    [$requestId, $customer['id']]
);

if (!$request) {
    setFlash('error', 'Satın alma talebi bulunamadı');
    redirect('customer/credit.php');
    return;
}

$paymentMethodLabels = [
    'transfer' => 'Havale-EFT',
    'card' => 'Kredi Kartı / Banka Kartı',
    'debt' => 'Cari Borç'
];

$statusLabels = [
    'pending' => 'Beklemede',
    'approved' => 'Onaylandı',
    'rejected' => 'Reddedildi'
];

$statusColors = [
    'pending' => '#f59e0b',
    'approved' => '#10b981',
    'rejected' => '#ef4444'
];

$pageTitle = 'Satın Alma Başarılı';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<style>
.purchase-success-container {
    max-width: 600px;
    margin: 40px auto;
    padding: 0 20px;
}

.success-card {
    background: #ffffff;
    border-radius: 16px;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
    overflow: hidden;
}

.success-header {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    padding: 40px 30px;
    text-align: center;
    color: white;
}

.success-icon {
    width: 80px;
    height: 80px;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 20px;
    font-size: 2.5rem;
    animation: scaleIn 0.5s ease;
}

@keyframes scaleIn {
    from {
        transform: scale(0);
        opacity: 0;
    }
    to {
        transform: scale(1);
        opacity: 1;
    }
}

.success-header h1 {
    font-size: 1.75rem;
    font-weight: 700;
    margin: 0 0 10px 0;
    color: white;
}

.success-header p {
    font-size: 1rem;
    margin: 0;
    opacity: 0.95;
    line-height: 1.6;
}

.success-body {
    padding: 30px;
}

.info-section {
    margin-bottom: 25px;
}

.info-section:last-child {
    margin-bottom: 0;
}

.section-title {
    font-size: 0.85rem;
    font-weight: 600;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.section-title i {
    font-size: 0.9rem;
}

.info-item {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 10px;
}

.info-item:last-child {
    margin-bottom: 0;
}

.info-label {
    font-size: 0.8rem;
    color: #64748b;
    margin-bottom: 5px;
}

.info-value {
    font-size: 1rem;
    font-weight: 600;
    color: #1e293b;
}

.info-value.highlight {
    color: #059669;
    font-size: 1.1rem;
}

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 600;
    color: white;
}

.status-badge i {
    font-size: 0.75rem;
}

.message-box {
    background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
    border: 1px solid #bfdbfe;
    border-radius: 12px;
    padding: 20px;
    margin-top: 25px;
}

.message-box-icon {
    width: 40px;
    height: 40px;
    background: #3b82f6;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 1.1rem;
    margin-bottom: 12px;
}

.message-box-text {
    font-size: 0.95rem;
    color: #1e40af;
    line-height: 1.6;
    margin: 0;
}

.action-buttons {
    display: flex;
    gap: 12px;
    margin-top: 30px;
    flex-wrap: wrap;
}

.action-btn {
    flex: 1;
    min-width: 150px;
    padding: 12px 20px;
    border-radius: 10px;
    font-weight: 600;
    font-size: 0.9rem;
    text-align: center;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: all 0.3s ease;
    border: none;
    cursor: pointer;
}

.action-btn-primary {
    background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
    color: white;
}

.action-btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(26, 26, 26, 0.3);
    color: white;
}

.action-btn-secondary {
    background: #f8fafc;
    color: #1a1a1a;
    border: 2px solid #e2e8f0;
}

.action-btn-secondary:hover {
    background: #f1f5f9;
    border-color: #1a1a1a;
    color: #1a1a1a;
}

@media (max-width: 576px) {
    .purchase-success-container {
        margin: 20px auto;
        padding: 0 15px;
    }
    
    .success-header {
        padding: 30px 20px;
    }
    
    .success-icon {
        width: 60px;
        height: 60px;
        font-size: 2rem;
    }
    
    .success-header h1 {
        font-size: 1.5rem;
    }
    
    .success-body {
        padding: 20px;
    }
    
    .action-buttons {
        flex-direction: column;
    }
    
    .action-btn {
        width: 100%;
    }
}
</style>

<div class="purchase-success-container">
    <div class="success-card">
        <div class="success-header">
            <div class="success-icon">
                <i class="fas fa-check"></i>
            </div>
            <h1>Satın Alma Talebiniz Alınmıştır</h1>
            <p>Muhasebe departmanımız onaylaması halinde Cari Özetinize yansıtılacaktır.</p>
        </div>
        
        <div class="success-body">
            <div class="info-section">
                <div class="section-title">
                    <i class="fas fa-box"></i>
                    Paket Bilgileri
                </div>
                <div class="info-item">
                    <div class="info-label">Paket Adı</div>
                    <div class="info-value"><?= e($request['package_name']) ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Pul Miktarı</div>
                    <div class="info-value highlight"><?= formatMoney($request['credit_amount']) ?> Pul</div>
                </div>
                <?php if ($request['bonus_amount'] > 0): ?>
                <div class="info-item">
                    <div class="info-label">Bonus Pul</div>
                    <div class="info-value highlight">+<?= formatMoney($request['bonus_amount']) ?> Pul (Hediyemiz)</div>
                </div>
                <?php endif; ?>
                <div class="info-item">
                    <div class="info-label">Toplam Alacağınız Pul</div>
                    <div class="info-value highlight"><?= formatMoney($request['credit_amount'] + $request['bonus_amount']) ?> Pul</div>
                </div>
            </div>
            
            <div class="info-section">
                <div class="section-title">
                    <i class="fas fa-credit-card"></i>
                    Ödeme Bilgileri
                </div>
                <div class="info-item">
                    <div class="info-label">Ödeme Yöntemi</div>
                    <div class="info-value"><?= e($paymentMethodLabels[$request['payment_method']] ?? 'Havale-EFT') ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Durum</div>
                    <div class="info-value">
                        <span class="status-badge" style="background: <?= $statusColors[$request['status']] ?? '#64748b' ?>;">
                            <i class="fas fa-<?= $request['status'] === 'pending' ? 'clock' : ($request['status'] === 'approved' ? 'check-circle' : 'times-circle') ?>"></i>
                            <?= e($statusLabels[$request['status']] ?? 'Bilinmiyor') ?>
                        </span>
                    </div>
                </div>
                <div class="info-item">
                    <div class="info-label">Talep Tarihi</div>
                    <div class="info-value"><?= date('d.m.Y H:i', strtotime($request['created_at'])) ?></div>
                </div>
            </div>
            
            <div class="message-box">
                <div class="message-box-icon">
                    <i class="fas fa-info-circle"></i>
                </div>
                <p class="message-box-text">
                    Satın alma talebiniz sisteme kaydedilmiştir. Muhasebe departmanımız talebinizi inceledikten sonra onayladığı takdirde, 
                    pul bakiyeniz otomatik olarak güncellenecek ve Cari Özet sayfanızdan görüntüleyebileceksiniz.
                </p>
            </div>
            
            <div class="action-buttons">
                <a href="<?= url('customer/credit.php') ?>" class="action-btn action-btn-primary">
                    <i class="fas fa-arrow-left"></i>
                    Cari Özete Dön
                </a>
                <a href="<?= url('dashboard.php') ?>" class="action-btn action-btn-secondary">
                    <i class="fas fa-home"></i>
                    Ana Sayfa
                </a>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
