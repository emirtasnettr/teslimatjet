<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::customer();

$customerModel = new Customer();
$customer = $customerModel->findByUserId($_SESSION['user_id']);
$deliveryModel = new Delivery();
$db = Database::getInstance();

// Ödeme bildirimi gönderme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_payment') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        $deliveryId = intval($_POST['delivery_id']);
        $bankAccountId = !empty($_POST['bank_account_id']) ? intval($_POST['bank_account_id']) : null;
        $paymentDate = $_POST['payment_date'] ?? null;
        $paymentReference = $_POST['payment_reference'] ?? '';
        $notes = $_POST['notes'] ?? '';
        
        $delivery = $deliveryModel->findById($deliveryId);
        
        if ($delivery && $delivery['customer_id'] == $customer['id'] && $delivery['payment_method'] === 'transfer') {
            // Zaten bildirim var mı kontrol et
            $existingNotification = $db->fetchOne(
                "SELECT id FROM payment_notifications WHERE delivery_id = ?",
                [$deliveryId]
            );
            
            if ($existingNotification) {
                setFlash('info', 'Bu teslimat için zaten ödeme bildirimi gönderilmiş');
            } else {
                try {
                    $db->insert(
                        "INSERT INTO payment_notifications 
                         (delivery_id, customer_id, bank_account_id, amount, payment_date, payment_reference, notes, status) 
                         VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')",
                        [
                            $deliveryId,
                            $customer['id'],
                            $bankAccountId,
                            $delivery['delivery_fee'],
                            $paymentDate ?: null,
                            $paymentReference,
                            $notes
                        ]
                    );
                    setFlash('success', 'Ödeme bildiriminiz alınmıştır. Onaylandıktan sonra teslimatınız işleme alınacaktır.');
                } catch (Exception $e) {
                    setFlash('error', 'Ödeme bildirimi gönderilirken bir hata oluştu: ' . $e->getMessage());
                }
            }
        } else {
            setFlash('error', 'Geçersiz işlem');
        }
    }
    redirect('customer/delivery-success.php?id=' . intval($_POST['delivery_id']));
}

$deliveryId = intval($_GET['id'] ?? 0);
$delivery = $deliveryModel->findById($deliveryId);

if (!$delivery || $delivery['customer_id'] != $customer['id']) {
    setFlash('error', 'Teslimat bulunamadı');
    redirect('customer/deliveries.php');
}

// Havale/EFT için banka hesaplarını getir
$bankAccounts = [];
if ($delivery['payment_method'] === 'transfer') {
    $bankAccounts = $db->fetchAll(
        "SELECT * FROM bank_accounts WHERE is_active = 1 ORDER BY sort_order ASC, bank_name ASC"
    );
}

// Ödeme bildirimi kontrolü
$hasPaymentNotification = false;
if ($delivery['payment_method'] === 'transfer') {
    $existingNotification = $db->fetchOne(
        "SELECT * FROM payment_notifications WHERE delivery_id = ?",
        [$deliveryId]
    );
    $hasPaymentNotification = !empty($existingNotification);
}

// Ödeme yöntemi metinleri
$paymentMethods = [
    'transfer' => 'Havale/EFT',
    'card' => 'Kredi Kartı/Banka Kartı',
    'debt' => 'Cari Borç',
    'credit' => 'Pul Bakiyesi'
];

$paymentMethodText = $paymentMethods[$delivery['payment_method']] ?? 'Havale/EFT';

// Teslimat tipi bilgisi
$deliveryType = null;
if (!empty($delivery['delivery_type_id'])) {
    try {
        $db = Database::getInstance();
        $type = $db->fetchOne("SELECT * FROM delivery_types WHERE id = ?", [$delivery['delivery_type_id']]);
        if ($type) {
            $deliveryType = $type;
        }
    } catch (Exception $e) {
        // Hata durumunda devam et
    }
}

$pageTitle = 'Teslimat Talebi Oluşturuldu';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<style>
.delivery-success-container {
    max-width: 700px;
    margin: 30px auto;
    padding: 0 20px;
}

.success-card {
    background: #ffffff;
    border-radius: 12px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.08);
    overflow: hidden;
}

.success-header {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    padding: 30px 24px;
    text-align: center;
    color: white;
}

.success-icon {
    width: 60px;
    height: 60px;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 16px;
    font-size: 1.8rem;
    animation: scaleIn 0.4s ease;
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
    font-size: 1.4rem;
    font-weight: 600;
    margin: 0 0 8px 0;
    color: white;
}

.success-header p {
    font-size: 0.9rem;
    margin: 0;
    opacity: 0.95;
    line-height: 1.5;
}

.success-body {
    padding: 24px;
}

.info-sections-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
    margin-bottom: 20px;
}

.info-section {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 14px;
}

.section-title {
    font-size: 0.7rem;
    font-weight: 600;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 6px;
    padding-bottom: 8px;
    border-bottom: 1px solid #e2e8f0;
}

.section-title i {
    font-size: 0.75rem;
}

.info-item {
    margin-bottom: 8px;
    padding-bottom: 8px;
    border-bottom: 1px solid #e2e8f0;
}

.info-item:last-child {
    margin-bottom: 0;
    padding-bottom: 0;
    border-bottom: none;
}

.info-label {
    font-size: 0.7rem;
    color: #64748b;
    margin-bottom: 3px;
    font-weight: 500;
}

.info-value {
    font-size: 0.8rem;
    font-weight: 500;
    color: #1e293b;
    line-height: 1.4;
}

.info-value.address {
    font-size: 0.75rem;
    line-height: 1.4;
    color: #475569;
}

.delivery-id-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 6px;
    font-size: 0.8rem;
    font-weight: 600;
    margin-top: 12px;
}

.fee-summary-box {
    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 16px;
    margin-bottom: 24px;
}

.fee-summary-title {
    font-size: 0.8rem;
    font-weight: 600;
    color: #64748b;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 6px;
}

.fee-summary-title i {
    font-size: 0.85rem;
}

.fee-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 0;
    font-size: 0.85rem;
}

.fee-row:last-child {
    border-top: 1px solid #e2e8f0;
    margin-top: 8px;
    padding-top: 12px;
    font-weight: 600;
    font-size: 0.95rem;
}

.fee-label {
    color: #64748b;
}

.fee-value {
    color: #1e293b;
    font-weight: 500;
}

.fee-row:last-child .fee-value {
    font-size: 1rem;
    color: #059669;
}

.message-box {
    background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
    border: 1px solid #bfdbfe;
    border-radius: 10px;
    padding: 16px;
    margin-top: 20px;
}

.message-box-icon {
    width: 32px;
    height: 32px;
    background: #3b82f6;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 0.9rem;
    margin-bottom: 10px;
}

.message-box-text {
    font-size: 0.85rem;
    color: #1e40af;
    line-height: 1.6;
    margin: 0;
}

.action-buttons {
    display: flex;
    gap: 10px;
    margin-top: 24px;
    flex-wrap: wrap;
}

.action-btn {
    flex: 1;
    min-width: 140px;
    padding: 10px 16px;
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.85rem;
    text-align: center;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    transition: all 0.3s ease;
    border: none;
    cursor: pointer;
}

.action-btn-primary {
    background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
    color: white;
}

.action-btn-primary:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(26, 26, 26, 0.25);
    color: white;
}

.action-btn-secondary {
    background: #f8fafc;
    color: #1a1a1a;
    border: 1px solid #e2e8f0;
}

.action-btn-secondary:hover {
    background: #f1f5f9;
    border-color: #1a1a1a;
    color: #1a1a1a;
}

@media (max-width: 768px) {
    .info-sections-grid {
        grid-template-columns: 1fr;
        gap: 12px;
    }
}

@media (max-width: 576px) {
    .delivery-success-container {
        margin: 20px auto;
        padding: 0 15px;
    }
    
    .success-header {
        padding: 24px 20px;
    }
    
    .success-icon {
        width: 50px;
        height: 50px;
        font-size: 1.5rem;
    }
    
    .success-header h1 {
        font-size: 1.2rem;
    }
    
    .success-body {
        padding: 20px;
    }
    
    .info-sections-grid {
        grid-template-columns: 1fr;
        gap: 12px;
    }
    
    .info-section {
        padding: 12px;
    }
    
    .action-buttons {
        flex-direction: column;
    }
    
    .action-btn {
        width: 100%;
    }
}

.payment-instructions-box {
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    border: 1px solid #fbbf24;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 24px;
}

.payment-instructions-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 12px;
}

.payment-instructions-header i {
    font-size: 1.2rem;
    color: #92400e;
}

.payment-instructions-header h3 {
    font-size: 1rem;
    font-weight: 600;
    color: #92400e;
    margin: 0;
}

.payment-instructions-text {
    font-size: 0.9rem;
    color: #78350f;
    margin-bottom: 16px;
    font-weight: 500;
}

.bank-accounts-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 12px;
    margin-bottom: 16px;
}

.bank-card-payment {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    overflow: hidden;
    transition: all 0.3s ease;
}

.bank-card-payment:hover {
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

.bank-card-payment-header {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px;
    cursor: pointer;
    background: #f8fafc;
    user-select: none;
    transition: background-color 0.2s ease;
}

.bank-card-payment-header:hover {
    background: #f1f5f9;
}

.bank-logo-payment {
    width: 40px;
    height: 40px;
    border-radius: 8px;
    object-fit: contain;
    background: white;
    padding: 6px;
    border: 1px solid #e2e8f0;
}

.bank-logo-payment-placeholder {
    width: 40px;
    height: 40px;
    border-radius: 8px;
    background: white;
    border: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #64748b;
    font-size: 1.2rem;
}

.bank-name-payment {
    flex: 1;
    font-size: 0.9rem;
    font-weight: 600;
    color: #1a1a1a;
}

.bank-toggle-btn {
    color: #64748b;
    padding: 4px;
    transition: transform 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
}

.bank-card-payment-header.active .bank-toggle-btn {
    transform: rotate(180deg);
}

.bank-details {
    padding: 16px 12px;
    background: white;
    border-top: 1px solid #e2e8f0;
}

.bank-detail-item {
    display: flex;
    flex-direction: column;
    padding: 12px 0;
    font-size: 0.85rem;
    border-bottom: 1px solid #e2e8f0;
}

.bank-detail-item:last-child {
    border-bottom: none;
}

.bank-detail-label {
    color: #64748b;
    font-weight: 500;
    margin-bottom: 6px;
    font-size: 0.75rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.bank-detail-value {
    color: #1e293b;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 0.9rem;
}

.bank-detail-value.iban-value {
    cursor: pointer;
    transition: color 0.3s ease;
}

.bank-detail-value.iban-value:hover {
    color: #059669;
}

.copy-icon {
    font-size: 0.75rem;
    opacity: 0.6;
    transition: opacity 0.3s ease;
}

.bank-detail-value.iban-value:hover .copy-icon {
    opacity: 1;
}

.payment-submit-section {
    margin-top: 16px;
    text-align: center;
}

.btn-submit-payment {
    background: linear-gradient(135deg, #059669 0%, #047857 100%);
    color: white;
    padding: 12px 24px;
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.9rem;
    border: none;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.3s ease;
}

.btn-submit-payment:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(5, 150, 105, 0.3);
    color: white;
}

.payment-notification-sent {
    background: #d1fae5;
    border: 1px solid #10b981;
    border-radius: 8px;
    padding: 12px 16px;
    margin-top: 16px;
    display: flex;
    align-items: center;
    gap: 10px;
    color: #065f46;
    font-size: 0.9rem;
    font-weight: 500;
}

.payment-notification-sent i {
    color: #10b981;
    font-size: 1.1rem;
}

@media (max-width: 576px) {
    .bank-accounts-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="delivery-success-container">
    <div class="success-card">
        <div class="success-header">
            <div class="success-icon">
                <i class="fas fa-check"></i>
            </div>
            <h1>Teslimat Talebiniz Oluşturuldu</h1>
            <p>Teslimat talebiniz sisteme kaydedildi ve en kısa sürede işleme alınacaktır.</p>
            <div class="delivery-id-badge">
                <i class="fas fa-hashtag"></i>
                #<?= $delivery['id'] ?>
            </div>
        </div>
        
        <div class="success-body">
            <div class="fee-summary-box">
                <div class="fee-summary-title">
                    <i class="fas fa-calculator"></i>
                    Ücret Özeti
                </div>
                <div class="fee-row">
                    <span class="fee-label">Teslimat Ücreti</span>
                    <span class="fee-value"><?= formatMoney($delivery['delivery_fee']) ?></span>
                </div>
                <div class="fee-row">
                    <span class="fee-label">Ödeme Yöntemi</span>
                    <span class="fee-value"><?= e($paymentMethodText) ?></span>
                </div>
            </div>
            
            <?php if ($delivery['payment_method'] === 'transfer' && !empty($bankAccounts)): ?>
            <div class="payment-instructions-box">
                <div class="payment-instructions-header">
                    <i class="fas fa-university"></i>
                    <h3>Ödeme Bilgileri</h3>
                </div>
                <p class="payment-instructions-text">
                    Lütfen aşağıdaki banka hesabına ödemeyi gerçekleştiriniz.
                </p>
                
                <div class="bank-accounts-grid">
                    <?php foreach ($bankAccounts as $bank): ?>
                        <div class="bank-card-payment" data-bank-id="<?= $bank['id'] ?>">
                            <div class="bank-card-payment-header" onclick="toggleBankDetails(<?= $bank['id'] ?>)">
                                <?php if (!empty($bank['bank_logo'])): ?>
                                    <img src="<?= url($bank['bank_logo']) ?>" alt="<?= e($bank['bank_name']) ?>" class="bank-logo-payment">
                                <?php else: ?>
                                    <div class="bank-logo-payment-placeholder">
                                        <i class="fas fa-university"></i>
                                    </div>
                                <?php endif; ?>
                                <div class="bank-name-payment"><?= e($bank['bank_name']) ?></div>
                                <div class="bank-toggle-btn">
                                    <i class="fas fa-chevron-down" id="icon-<?= $bank['id'] ?>"></i>
                                </div>
                            </div>
                            <div class="bank-details" id="details-<?= $bank['id'] ?>" style="display: none;">
                                <div class="bank-detail-item">
                                    <span class="bank-detail-label">Hesap Sahibi:</span>
                                    <span class="bank-detail-value"><?= e($bank['account_holder']) ?></span>
                                </div>
                                <div class="bank-detail-item">
                                    <span class="bank-detail-label">IBAN:</span>
                                    <span class="bank-detail-value iban-value" onclick="copyToClipboard('<?= e($bank['iban']) ?>', this)">
                                        <?= e($bank['iban']) ?>
                                        <i class="fas fa-copy copy-icon"></i>
                                    </span>
                                </div>
                                <?php if (!empty($bank['account_number'])): ?>
                                <div class="bank-detail-item">
                                    <span class="bank-detail-label">Hesap No:</span>
                                    <span class="bank-detail-value"><?= e($bank['account_number']) ?></span>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($bank['branch_name'])): ?>
                                <div class="bank-detail-item">
                                    <span class="bank-detail-label">Şube:</span>
                                    <span class="bank-detail-value"><?= e($bank['branch_name']) ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <?php if (!$hasPaymentNotification): ?>
                <div class="payment-submit-section">
                    <button class="btn-submit-payment" data-bs-toggle="modal" data-bs-target="#submitPaymentModal">
                        <i class="fas fa-check-circle"></i>
                        Ödeme Yaptım
                    </button>
                </div>
                <?php else: ?>
                <div class="payment-notification-sent">
                    <i class="fas fa-check-circle"></i>
                    <span>Ödeme bildiriminiz alınmıştır. Onaylandıktan sonra teslimatınız işleme alınacaktır.</span>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            
            <div class="info-sections-grid">
                <div class="info-section">
                    <div class="section-title">
                        <i class="fas fa-map-marker-alt"></i>
                        Alım Bilgileri
                    </div>
                    <div class="info-item">
                        <div class="info-label">Adres</div>
                        <div class="info-value address">
                            <?php if (!empty($delivery['pickup_address_manual'])): ?>
                                <?= e($delivery['pickup_address_manual']) ?>
                            <?php else: ?>
                                <span style="color: #94a3b8;">Kayıtlı adres</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if (!empty($delivery['pickup_district'])): ?>
                    <div class="info-item">
                        <div class="info-label">İlçe</div>
                        <div class="info-value"><?= e($delivery['pickup_district']) ?></div>
                    </div>
                    <?php endif; ?>
                    <div class="info-item">
                        <div class="info-label">İletişim</div>
                        <div class="info-value"><?= e($delivery['pickup_contact_name']) ?></div>
                        <div class="info-value" style="font-size: 0.75rem; color: #64748b; margin-top: 2px;"><?= e($delivery['pickup_contact_phone']) ?></div>
                    </div>
                </div>
                
                <div class="info-section">
                    <div class="section-title">
                        <i class="fas fa-truck"></i>
                        Teslimat Bilgileri
                    </div>
                    <div class="info-item">
                        <div class="info-label">Adres</div>
                        <div class="info-value address">
                            <?php if (!empty($delivery['delivery_address_manual'])): ?>
                                <?= e($delivery['delivery_address_manual']) ?>
                            <?php else: ?>
                                <span style="color: #94a3b8;">Kayıtlı adres</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">İlçe</div>
                        <div class="info-value"><?= e($delivery['delivery_district']) ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">İletişim</div>
                        <div class="info-value"><?= e($delivery['delivery_contact_name']) ?></div>
                        <div class="info-value" style="font-size: 0.75rem; color: #64748b; margin-top: 2px;"><?= e($delivery['delivery_contact_phone']) ?></div>
                    </div>
                </div>
            </div>
            
            <div class="info-section" style="margin-bottom: 20px; background: #ffffff; border: 1px solid #e2e8f0;">
                <div class="section-title">
                    <i class="fas fa-info-circle"></i>
                    Ödeme & Durum
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 12px;">
                    <div class="info-item" style="border-bottom: none; padding-bottom: 0;">
                        <div class="info-label">Durum</div>
                        <div class="info-value" style="font-size: 0.75rem;"><?= statusBadge($delivery['status']) ?></div>
                    </div>
                    <div class="info-item" style="border-bottom: none; padding-bottom: 0;">
                        <div class="info-label">Ödeme</div>
                        <div class="info-value"><?= e($paymentMethodText) ?></div>
                    </div>
                    <?php if ($deliveryType): ?>
                    <div class="info-item" style="border-bottom: none; padding-bottom: 0;">
                        <div class="info-label">Tip</div>
                        <div class="info-value">
                            <i class="<?= e($deliveryType['icon']) ?>" style="color: <?= e($deliveryType['color']) ?>; font-size: 0.85rem;"></i>
                            <span style="font-size: 0.75rem;"><?= e($deliveryType['name']) ?></span>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="info-item" style="border-bottom: none; padding-bottom: 0;">
                        <div class="info-label">Tarih</div>
                        <div class="info-value" style="font-size: 0.75rem;"><?= formatDate($delivery['created_at']) ?></div>
                    </div>
                </div>
            </div>
            
            <div class="message-box">
                <div class="message-box-icon">
                    <i class="fas fa-info-circle"></i>
                </div>
                <p class="message-box-text">
                    Teslimat talebiniz başarıyla oluşturuldu. Talebiniz en kısa sürede operasyon ekibimiz tarafından incelenecek ve size uygun bir kurye atanacaktır.
                </p>
            </div>
            
            <div class="action-buttons">
                <a href="<?= url('customer/delivery-detail.php?id=' . $delivery['id']) ?>" class="action-btn action-btn-primary">
                    <i class="fas fa-eye"></i>
                    Detayları Gör
                </a>
                <a href="<?= url('customer/deliveries.php') ?>" class="action-btn action-btn-secondary">
                    <i class="fas fa-list"></i>
                    Teslimatlarım
                </a>
                <a href="<?= url('customer/new-delivery.php') ?>" class="action-btn action-btn-secondary">
                    <i class="fas fa-plus"></i>
                    Yeni Teslimat
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Submit Payment Modal -->
<?php if ($delivery['payment_method'] === 'transfer' && !empty($bankAccounts) && !$hasPaymentNotification): ?>
<div class="modal fade" id="submitPaymentModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-check-circle"></i> Ödeme Bildirimi
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="submitPaymentForm">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="submit_payment">
                <input type="hidden" name="delivery_id" value="<?= $delivery['id'] ?>">
                <div class="modal-body">
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i>
                        Ödeme yaptığınızı bildirmek için aşağıdaki bilgileri doldurunuz.
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Banka Hesabı <span class="text-danger">*</span></label>
                        <select class="form-select" name="bank_account_id" required>
                            <option value="">Seçiniz...</option>
                            <?php foreach ($bankAccounts as $bank): ?>
                                <option value="<?= $bank['id'] ?>"><?= e($bank['bank_name']) ?> - <?= e($bank['iban']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Ödeme Tarihi</label>
                        <input type="date" class="form-control" name="payment_date" value="<?= date('Y-m-d') ?>">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Referans/İşlem No</label>
                        <input type="text" class="form-control" name="payment_reference" placeholder="Örn: EFT123456">
                        <small class="text-muted">Banka işlem numaranızı girebilirsiniz</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Notlar</label>
                        <textarea class="form-control" name="notes" rows="3" placeholder="Ek bilgi varsa buraya yazabilirsiniz"></textarea>
                    </div>
                    
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                        <strong>Önemli:</strong> Ödeme bildiriminiz onaylandıktan sonra teslimatınız işleme alınacaktır.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-paper-plane"></i> Bildirimi Gönder
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
function toggleBankDetails(bankId) {
    const details = document.getElementById('details-' + bankId);
    const icon = document.getElementById('icon-' + bankId);
    const header = icon.closest('.bank-card-payment-header');
    
    if (details.style.display === 'none' || !details.style.display) {
        details.style.display = 'block';
        header.classList.add('active');
        icon.classList.remove('fa-chevron-down');
        icon.classList.add('fa-chevron-up');
    } else {
        details.style.display = 'none';
        header.classList.remove('active');
        icon.classList.remove('fa-chevron-up');
        icon.classList.add('fa-chevron-down');
    }
}

function copyToClipboard(text, element) {
    navigator.clipboard.writeText(text).then(function() {
        const originalText = element.innerHTML;
        element.innerHTML = '<i class="fas fa-check"></i> Kopyalandı!';
        element.style.color = '#10b981';
        setTimeout(function() {
            element.innerHTML = originalText;
            element.style.color = '';
        }, 2000);
    }).catch(function(err) {
        console.error('Kopyalama hatası:', err);
        alert('Kopyalama başarısız. Manuel olarak kopyalayınız: ' + text);
    });
}
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
