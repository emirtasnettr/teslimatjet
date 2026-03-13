<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::customer();

$customerModel = new Customer();
$customer = $customerModel->findByUserId($_SESSION['user_id']);
$db = Database::getInstance();

// Pul paket başvurusu ve borç ödeme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        if ($_POST['action'] === 'request_package') {
            $packageId = intval($_POST['package_id']);
            $paymentMethod = $_POST['payment_method'] ?? 'transfer';
            
            // Payment method validation
            $allowedMethods = ['transfer', 'card', 'debt'];
            if (!in_array($paymentMethod, $allowedMethods)) {
                $paymentMethod = 'transfer';
            }
            
            // Eğer cari borç ile ödeme seçildiyse ve müşterinin cari borç özelliği kapalıysa
            if ($paymentMethod === 'debt' && empty($customer['debt_enabled'])) {
                setFlash('error', 'Cari borç özelliği aktif değil.');
                redirect('customer/credit.php');
                return;
            }
            
            // Credit request oluştur
            try {
                // Önce payment_method kolonunun var olup olmadığını kontrol et
                $requestId = $db->insert(
                    "INSERT INTO credit_requests (customer_id, package_id, status, payment_method) VALUES (?, ?, 'pending', ?)",
                    [$customer['id'], $packageId, $paymentMethod]
                );
                
                redirect('customer/purchase-success.php?id=' . $requestId);
                return;
            } catch (Exception $e) {
                // Eğer payment_method kolonu yoksa eski şekilde kaydet
                $requestId = $db->insert(
                    "INSERT INTO credit_requests (customer_id, package_id, status) VALUES (?, ?, 'pending')",
                    [$customer['id'], $packageId]
                );
                
                redirect('customer/purchase-success.php?id=' . $requestId);
                return;
            }
        } elseif ($_POST['action'] === 'pay_debt') {
            try {
                $paymentAmount = floatval($_POST['payment_amount'] ?? 0);
                
                if ($paymentAmount <= 0) {
                    throw new Exception('Geçersiz ödeme tutarı');
                }
                
                // Cari borçlu teslimatları getir (en eski önce)
                $debtDeliveries = $db->fetchAll(
                    "SELECT id, delivery_fee 
                     FROM deliveries 
                     WHERE customer_id = ? AND payment_method = 'debt' AND status = 'delivered' 
                     ORDER BY created_at ASC",
                    [$customer['id']]
                );
                
                if (empty($debtDeliveries)) {
                    throw new Exception('Ödenecek borç bulunamadı');
                }
                
                $totalDebt = array_sum(array_column($debtDeliveries, 'delivery_fee'));
                
                if ($paymentAmount > $totalDebt) {
                    throw new Exception('Ödeme tutarı toplam borçtan fazla olamaz. Toplam borç: ' . formatMoney($totalDebt));
                }
                
                // Ödeme tutarına göre teslimatları ödenmiş olarak işaretle
                $remainingPayment = $paymentAmount;
                $paidDeliveries = [];
                
                foreach ($debtDeliveries as $delivery) {
                    if ($remainingPayment <= 0) {
                        break;
                    }
                    
                    if ($remainingPayment >= $delivery['delivery_fee']) {
                        // Tam ödeme
                        $db->execute(
                            "UPDATE deliveries SET payment_method = 'transfer' WHERE id = ?",
                            [$delivery['id']]
                        );
                        $paidDeliveries[] = $delivery['id'];
                        $remainingPayment -= $delivery['delivery_fee'];
                    } else {
                        // Kısmi ödeme - bu durumda sadece tam ödenenleri işaretliyoruz
                        // Kısmi ödeme için daha gelişmiş bir sistem gerekir
                        break;
                    }
                }
                
                if (empty($paidDeliveries)) {
                    throw new Exception('Ödeme tutarı en küçük borçtan az. Minimum ödeme: ' . formatMoney($debtDeliveries[0]['delivery_fee']));
                }
                
                $paidCount = count($paidDeliveries);
                $paidTotal = $paymentAmount - $remainingPayment;
                
                setFlash('success', $paidCount . ' teslimat için toplam ' . formatMoney($paidTotal) . ' tutarında borç ödendi.');
            } catch (Exception $e) {
                setFlash('error', $e->getMessage());
            }
        }
    }
    redirect('customer/credit.php');
}

$packages = $db->fetchAll("SELECT * FROM credit_packages WHERE is_active = 1 ORDER BY credit_amount ASC");
$requests = $db->fetchAll(
    "SELECT cr.*, cp.name as package_name, cp.credit_amount, cp.bonus_amount 
     FROM credit_requests cr
     JOIN credit_packages cp ON cr.package_id = cp.id
     WHERE cr.customer_id = ? 
     ORDER BY cr.created_at DESC",
    [$customer['id']]
);

$transactions = $db->fetchAll(
    "SELECT * FROM credit_transactions WHERE customer_id = ? ORDER BY created_at DESC LIMIT 20",
    [$customer['id']]
);

// Cari Borç Hesaplama: payment_method='debt' olan teslimatların toplamı
$debtAmount = 0;
$debtDeliveries = [];
try {
    $debtResult = $db->fetchOne(
        "SELECT COALESCE(SUM(delivery_fee), 0) as total_debt 
         FROM deliveries 
         WHERE customer_id = ? AND payment_method = 'debt' AND status = 'delivered'",
        [$customer['id']]
    );
    $debtAmount = floatval($debtResult['total_debt'] ?? 0);
    
    // Borçlu teslimatları getir
    $debtDeliveries = $db->fetchAll(
        "SELECT id, delivery_fee, created_at, delivery_district 
         FROM deliveries 
         WHERE customer_id = ? AND payment_method = 'debt' AND status = 'delivered' 
         ORDER BY created_at ASC",
        [$customer['id']]
    );
} catch (Exception $e) {
    // Hata durumunda 0 olarak devam et
    $debtAmount = 0;
    $debtDeliveries = [];
}

// Müşterinin cari borç özelliği aktif mi kontrol et
$debtEnabled = !empty($customer['debt_enabled']);

$pageTitle = 'Cari Özet';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Page Header -->
<div class="credit-page-header">
    <h1>Cari Özet</h1>
</div>

<!-- Summary Cards Row -->
<div class="summary-cards-row">
    <!-- Cari Borç Card -->
    <div class="summary-card debt-card">
        <div class="summary-card-icon">
            <i class="fas fa-file-invoice-dollar"></i>
        </div>
        <div class="summary-card-content">
            <div class="summary-card-label">Cari Borç</div>
            <div class="summary-card-amount"><?= formatMoney($debtAmount) ?></div>
            <?php if ($debtAmount > 0): ?>
                <button type="button" class="btn-pay-debt-compact" data-bs-toggle="modal" data-bs-target="#payDebtModal">
                    <i class="fas fa-money-bill-wave"></i> Borç Öde
                </button>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Pul Bakiyesi Card -->
    <div class="summary-card credit-card">
        <div class="summary-card-icon">
            <i class="fas fa-wallet"></i>
        </div>
        <div class="summary-card-content">
            <div class="summary-card-label">Pul Bakiyesi</div>
            <div class="summary-card-amount"><?= formatMoney($customer['credit_balance']) ?></div>
            <div class="summary-card-status <?= $customer['credit_enabled'] ? 'active' : 'inactive' ?>">
                <?= $customer['credit_enabled'] ? 'Aktif' : 'Kapalı' ?>
            </div>
        </div>
    </div>
</div>

<!-- Pul Paketleri Section -->
<div class="credit-packages-section">
    <h3 class="section-title-simple">Pul Paketleri</h3>
    
    <div class="credit-packages-grid-simple">
        <?php foreach ($packages as $package): ?>
            <div class="credit-package-simple">
                <div class="package-name-simple"><?= e($package['name']) ?></div>
                
                <div class="package-amount-simple">
                    <?= formatMoney($package['credit_amount']) ?>
                </div>
                
                <?php if ($package['bonus_amount'] > 0): ?>
                    <div class="package-bonus-simple">
                        +<?= formatMoney($package['bonus_amount']) ?> Bonus
                    </div>
                <?php endif; ?>
                
                <div class="package-total-simple">
                    Ödenecek: <?= formatMoney($package['credit_amount']) ?>
                </div>
                <?php if ($package['bonus_amount'] > 0): ?>
                <div class="package-total-pul-simple">
                    Alacağınız Toplam Pul: <?= formatMoney($package['credit_amount'] + $package['bonus_amount']) ?>
                </div>
                <?php endif; ?>
                
                <button type="button" class="btn-package-simple" onclick="openPurchaseModal(<?= $package['id'] ?>, '<?= e($package['name']) ?>', <?= $package['credit_amount'] ?>, <?= $package['bonus_amount'] ?>)">
                    Satın Al
                </button>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Two Column Section -->
<div class="credit-sections-grid">
    <!-- Başvurularım -->
    <div class="credit-section-simple">
        <h3 class="section-title-simple">Başvurularım</h3>
        
        <?php if (empty($requests)): ?>
            <div class="empty-simple">
                <p>Henüz başvurunuz yok</p>
            </div>
        <?php else: ?>
            <div class="requests-list-simple">
                <?php foreach ($requests as $request): ?>
                    <div class="request-item-simple">
                        <div class="request-info-simple">
                            <span class="request-name"><?= e($request['package_name']) ?></span>
                            <span class="request-date-simple"><?= formatDate($request['created_at']) ?></span>
                        </div>
                        <span class="request-status-simple status-<?= $request['status'] ?>">
                            <?php
                            $statusLabels = [
                                'pending' => 'Beklemede',
                                'approved' => 'Onaylandı',
                                'rejected' => 'Reddedildi'
                            ];
                            echo $statusLabels[$request['status']] ?? 'Bilinmiyor';
                            ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- İşlem Geçmişi -->
    <div class="credit-section-simple">
        <h3 class="section-title-simple">İşlem Geçmişi</h3>
        
        <?php if (empty($transactions)): ?>
            <div class="empty-simple">
                <p>Henüz işlem geçmişiniz yok</p>
            </div>
        <?php else: ?>
            <div class="transactions-list-simple">
                <?php foreach ($transactions as $transaction): 
                    $isPositive = in_array($transaction['transaction_type'], ['deposit', 'package_bonus']);
                    $types = [
                        'deposit' => 'Yatırma',
                        'withdrawal' => 'Çekme',
                        'package_bonus' => 'Paket Bonusu',
                        'delivery_payment' => 'Teslimat Ödemesi'
                    ];
                    $type = $types[$transaction['transaction_type']] ?? $transaction['transaction_type'];
                ?>
                    <div class="transaction-item-simple">
                        <div class="transaction-info-simple">
                            <span class="transaction-type-simple"><?= $type ?></span>
                            <span class="transaction-date-simple"><?= formatDate($transaction['created_at']) ?></span>
                        </div>
                        <span class="transaction-amount-simple <?= $isPositive ? 'positive' : 'negative' ?>">
                            <?= $isPositive ? '+' : '-' ?><?= formatMoney($transaction['amount']) ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Borç Ödeme Modal -->
<?php if ($debtAmount > 0): ?>
<div class="modal fade" id="payDebtModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content custom-modal">
            <div class="modal-header custom-modal-header orange">
                <div class="modal-header-icon">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <h5 class="modal-title">Borç Ödeme</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="payDebtForm">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="pay_debt">
                <div class="modal-body custom-modal-body">
                    <div class="debt-info-section">
                        <div class="debt-total-info">
                            <span class="debt-label">Toplam Borç:</span>
                            <span class="debt-amount"><?= formatMoney($debtAmount) ?></span>
                        </div>
                        <?php if (!empty($debtDeliveries)): ?>
                        <div class="debt-deliveries-list">
                            <small class="text-muted">Borçlu Teslimatlar:</small>
                            <ul class="debt-list">
                                <?php foreach ($debtDeliveries as $debt): ?>
                                <li>
                                    <span>#<?= $debt['id'] ?></span>
                                    <span><?= e($debt['delivery_district']) ?></span>
                                    <span class="debt-item-amount"><?= formatMoney($debt['delivery_fee']) ?></span>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="payment-amount-section">
                        <label class="form-label-custom">Ödeme Tutarı *</label>
                        <div class="input-group mb-3">
                            <span class="input-group-text">₺</span>
                            <input type="number" 
                                   class="form-control form-control-lg" 
                                   id="payment_amount" 
                                   name="payment_amount" 
                                   step="0.01" 
                                   min="0.01" 
                                   max="<?= $debtAmount ?>"
                                   value="<?= $debtAmount ?>"
                                   required>
                        </div>
                        <div class="payment-options-buttons">
                            <button type="button" class="btn-quick-amount" onclick="setPaymentAmount(<?= $debtAmount ?>)">
                                <i class="fas fa-check-circle"></i> Tümünü Öde
                            </button>
                            <?php if (count($debtDeliveries) > 0 && $debtDeliveries[0]['delivery_fee'] < $debtAmount): ?>
                            <button type="button" class="btn-quick-amount" onclick="setPaymentAmount(<?= $debtDeliveries[0]['delivery_fee'] ?>)">
                                <i class="fas fa-list"></i> İlk Teslimat (<?= formatMoney($debtDeliveries[0]['delivery_fee']) ?>)
                            </button>
                            <?php endif; ?>
                        </div>
                        <small class="text-muted mt-2 d-block">
                            <i class="fas fa-info-circle"></i> Ödeme en eski teslimatlarından başlayarak yapılacaktır.
                        </small>
                    </div>
                </div>
                <div class="modal-footer custom-modal-footer">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn-modal-save">
                        <i class="fas fa-check"></i> Ödeme Yap
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Pul Paketi Satın Alma Modal -->
<div class="modal fade" id="purchasePackageModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content custom-modal">
            <div class="modal-header custom-modal-header">
                <div class="modal-header-icon">
                    <i class="fas fa-shopping-cart"></i>
                </div>
                <h5 class="modal-title">Pul Paketi Satın Al</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="purchasePackageForm">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="request_package">
                <input type="hidden" name="package_id" id="purchase_package_id">
                <input type="hidden" name="payment_method" id="purchase_payment_method">
                
                <div class="modal-body custom-modal-body">
                    <div class="package-info-section">
                        <div class="package-info-item">
                            <span class="package-info-label">Paket:</span>
                            <span class="package-info-value" id="purchase_package_name"></span>
                        </div>
                        <div class="package-info-item">
                            <span class="package-info-label">Tutar:</span>
                            <span class="package-info-value" id="purchase_package_amount"></span>
                        </div>
                        <div class="package-info-item" id="purchase_bonus_section" style="display: none;">
                            <span class="package-info-label">Bonus:</span>
                            <span class="package-info-value text-success" id="purchase_package_bonus"></span>
                        </div>
                        <div class="package-info-item package-total-item">
                            <span class="package-info-label">Ödenecek Tutar:</span>
                            <span class="package-info-value package-total-value" id="purchase_package_payment"></span>
                        </div>
                        <div class="package-info-item" id="purchase_total_section" style="display: none;">
                            <span class="package-info-label">Alacağınız Toplam Pul:</span>
                            <span class="package-info-value text-success" id="purchase_package_total"></span>
                        </div>
                    </div>
                    
                    <div class="payment-methods-section">
                        <label class="form-label-custom">Ödeme Yöntemi <span class="text-danger">*</span></label>
                        <div class="payment-methods-grid">
                            <div class="payment-method-option" onclick="selectPaymentMethod('transfer')">
                                <input type="radio" name="payment_method_radio" id="payment_transfer" value="transfer" checked>
                                <label for="payment_transfer" class="payment-method-label">
                                    <div class="payment-method-icon">
                                        <i class="fas fa-university"></i>
                                    </div>
                                    <div class="payment-method-text">
                                        <span class="payment-method-name">Havale-EFT</span>
                                        <span class="payment-method-desc">Banka havalesi ile ödeme</span>
                                    </div>
                                    <div class="payment-method-check">
                                        <i class="fas fa-check-circle"></i>
                                    </div>
                                </label>
                            </div>
                            
                            <div class="payment-method-option coming-soon" onclick="return false;">
                                <input type="radio" name="payment_method_radio" id="payment_card" value="card" disabled>
                                <label for="payment_card" class="payment-method-label">
                                    <div class="payment-method-icon">
                                        <i class="fas fa-credit-card"></i>
                                    </div>
                                    <div class="payment-method-text">
                                        <span class="payment-method-name">Kredi Kartı / Banka Kartı</span>
                                        <span class="payment-method-desc"><span class="coming-soon-badge">Yakında</span></span>
                                    </div>
                                    <div class="payment-method-check">
                                        <i class="fas fa-check-circle"></i>
                                    </div>
                                </label>
                            </div>
                            
                            <?php if ($debtEnabled): ?>
                            <div class="payment-method-option" onclick="selectPaymentMethod('debt')">
                                <input type="radio" name="payment_method_radio" id="payment_debt" value="debt">
                                <label for="payment_debt" class="payment-method-label">
                                    <div class="payment-method-icon">
                                        <i class="fas fa-file-invoice-dollar"></i>
                                    </div>
                                    <div class="payment-method-text">
                                        <span class="payment-method-name">Cari Borç</span>
                                        <span class="payment-method-desc">Paket tutarı cari borç hanesine eklenir</span>
                                    </div>
                                    <div class="payment-method-check">
                                        <i class="fas fa-check-circle"></i>
                                    </div>
                                </label>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="payment-note-section" id="payment_note_section" style="display: none;">
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i>
                            <span id="payment_note_text"></span>
                        </div>
                    </div>
                </div>
                <div class="modal-footer custom-modal-footer">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn-modal-save">
                        <i class="fas fa-check"></i> Onayla ve Satın Al
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function setPaymentAmount(amount) {
    document.getElementById('payment_amount').value = amount.toFixed(2);
}

function openPurchaseModal(packageId, packageName, creditAmount, bonusAmount) {
    document.getElementById('purchase_package_id').value = packageId;
    document.getElementById('purchase_package_name').textContent = packageName;
    document.getElementById('purchase_package_amount').textContent = formatMoney(creditAmount);
    
    // Ödenecek tutar sadece paket tutarı (bonus dahil değil)
    document.getElementById('purchase_package_payment').textContent = formatMoney(creditAmount);
    
    // Toplam pul (paket + bonus) - sadece bilgilendirme amaçlı
    const totalPul = creditAmount + bonusAmount;
    
    if (bonusAmount > 0) {
        document.getElementById('purchase_bonus_section').style.display = 'flex';
        document.getElementById('purchase_package_bonus').textContent = '+' + formatMoney(bonusAmount) + ' (Hediyemiz)';
        document.getElementById('purchase_total_section').style.display = 'flex';
        document.getElementById('purchase_package_total').textContent = formatMoney(totalPul);
    } else {
        document.getElementById('purchase_bonus_section').style.display = 'none';
        document.getElementById('purchase_total_section').style.display = 'none';
    }
    
    // Reset payment method to transfer
    selectPaymentMethod('transfer');
    document.getElementById('payment_transfer').checked = true;
    
    const modal = new bootstrap.Modal(document.getElementById('purchasePackageModal'));
    modal.show();
}

function selectPaymentMethod(method) {
    document.getElementById('purchase_payment_method').value = method;
    
    // Update radio buttons
    document.querySelectorAll('input[name="payment_method_radio"]').forEach(radio => {
        radio.checked = radio.value === method;
    });
    
    // Update note section
    const noteSection = document.getElementById('payment_note_section');
    const noteText = document.getElementById('payment_note_text');
    
    if (method === 'transfer') {
        noteSection.style.display = 'none';
    } else if (method === 'card') {
        noteSection.style.display = 'block';
        noteText.textContent = 'Kredi kartı ile ödeme yakında aktif olacaktır.';
    } else if (method === 'debt') {
        noteSection.style.display = 'block';
        noteText.textContent = 'Paket tutarı cari borç hanesine eklenecektir.';
    }
}

// Format money helper (if not already defined)
function formatMoney(amount) {
    return new Intl.NumberFormat('tr-TR', {
        style: 'currency',
        currency: 'TRY',
        minimumFractionDigits: 2
    }).format(amount);
}

// Initialize payment method on page load
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('purchasePackageForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            const paymentMethod = document.getElementById('purchase_payment_method').value;
            if (!paymentMethod) {
                e.preventDefault();
                alert('Lütfen bir ödeme yöntemi seçin.');
                return false;
            }
            
            if (paymentMethod === 'card') {
                e.preventDefault();
                alert('Kredi kartı ile ödeme yakında aktif olacaktır.');
                return false;
            }
        });
    }
    
    // Set default payment method
    selectPaymentMethod('transfer');
});
</script>

<style>
.package-info-section {
    margin-bottom: 25px;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 10px;
}

.package-info-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 0;
    border-bottom: 1px solid #e9ecef;
}

.package-info-item:last-child {
    border-bottom: none;
}

.package-info-label {
    font-size: 14px;
    font-weight: 500;
    color: #6c757d;
}

.package-info-value {
    font-size: 16px;
    font-weight: 600;
    color: #1a1a1a;
}

.package-total-item {
    margin-top: 10px;
    padding-top: 15px;
    border-top: 2px solid #dee2e6;
}

.package-total-value {
    font-size: 20px;
    color: #1a1a1a;
}

.package-total-pul-simple {
    font-size: 13px;
    color: #10b981;
    font-weight: 600;
    margin-top: 8px;
    text-align: center;
}

#purchase_total_section {
    margin-top: 10px;
    padding-top: 10px;
    border-top: 1px solid #e9ecef;
}

#purchase_total_section .package-info-label {
    color: #10b981;
    font-weight: 600;
}

#purchase_total_section .package-info-value {
    color: #10b981;
    font-size: 18px;
}

.payment-methods-section {
    margin-top: 25px;
}

.payment-methods-grid {
    display: flex;
    flex-direction: column;
    gap: 12px;
    margin-top: 15px;
}

.payment-method-option {
    position: relative;
}

.payment-method-option input[type="radio"] {
    position: absolute;
    opacity: 0;
    pointer-events: none;
}

.payment-method-label {
    display: flex;
    align-items: center;
    padding: 16px;
    border: 2px solid #e9ecef;
    border-radius: 10px;
    background: #ffffff;
    cursor: pointer;
    transition: all 0.2s ease;
    gap: 15px;
}

.payment-method-option input[type="radio"]:checked + .payment-method-label {
    border-color: #1a1a1a;
    background: #f8f9fa;
}

.payment-method-option.coming-soon .payment-method-label {
    opacity: 0.6;
    cursor: not-allowed;
    background: #f5f5f5;
}

.payment-method-icon {
    width: 48px;
    height: 48px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f8f9fa;
    border-radius: 10px;
    color: #1a1a1a;
    font-size: 20px;
}

.payment-method-option input[type="radio"]:checked + .payment-method-label .payment-method-icon {
    background: #1a1a1a;
    color: #ffffff;
}

.payment-method-text {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.payment-method-name {
    font-size: 15px;
    font-weight: 600;
    color: #1a1a1a;
}

.payment-method-desc {
    font-size: 13px;
    color: #6c757d;
}

.payment-method-check {
    width: 24px;
    height: 24px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #1a1a1a;
    opacity: 0;
    transition: opacity 0.2s ease;
}

.payment-method-option input[type="radio"]:checked + .payment-method-label .payment-method-check {
    opacity: 1;
}

.coming-soon-badge {
    display: inline-block;
    padding: 2px 8px;
    background: #ffc107;
    color: #000;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
}

.payment-note-section {
    margin-top: 20px;
}

.payment-note-section .alert {
    padding: 12px 16px;
    border-radius: 8px;
    font-size: 14px;
    display: flex;
    align-items: center;
    gap: 10px;
}

.payment-note-section .alert i {
    font-size: 16px;
}

@media (max-width: 768px) {
    .payment-method-label {
        padding: 12px;
        gap: 12px;
    }
    
    .payment-method-icon {
        width: 40px;
        height: 40px;
        font-size: 18px;
    }
}
</style>

<style>
.btn-pay-debt-compact {
    margin-top: 10px;
    padding: 8px 16px;
    background: #e67e22;
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    width: 100%;
    justify-content: center;
}

.btn-pay-debt-compact:hover {
    background: #d35400;
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(230, 126, 34, 0.3);
}

.debt-info-section {
    margin-bottom: 25px;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 10px;
}

.debt-total-info {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
    padding-bottom: 15px;
    border-bottom: 2px solid #dee2e6;
}

.debt-label {
    font-size: 16px;
    font-weight: 600;
    color: #495057;
}

.debt-amount {
    font-size: 24px;
    font-weight: 700;
    color: #e67e22;
}

.debt-deliveries-list {
    margin-top: 15px;
}

.debt-list {
    list-style: none;
    padding: 0;
    margin: 10px 0 0 0;
    max-height: 200px;
    overflow-y: auto;
}

.debt-list li {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 12px;
    margin-bottom: 6px;
    background: white;
    border-radius: 6px;
    font-size: 13px;
}

.debt-list li span:first-child {
    font-weight: 600;
    color: #1a1a1a;
    min-width: 50px;
}

.debt-list li span:nth-child(2) {
    flex: 1;
    color: #6c757d;
    margin-left: 10px;
}

.debt-item-amount {
    font-weight: 600;
    color: #e67e22;
    min-width: 80px;
    text-align: right;
}

.payment-amount-section {
    margin-top: 20px;
}

.payment-options-buttons {
    display: flex;
    gap: 10px;
    margin-top: 15px;
    flex-wrap: wrap;
}

.btn-quick-amount {
    flex: 1;
    min-width: 150px;
    padding: 10px 15px;
    background: #f8f9fa;
    border: 2px solid #e9ecef;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    color: #495057;
    cursor: pointer;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
}

.btn-quick-amount:hover {
    background: #e9ecef;
    border-color: #1a1a1a;
    color: #1a1a1a;
}

@media (max-width: 768px) {
    .payment-options-buttons {
        flex-direction: column;
    }
    
    .btn-quick-amount {
        width: 100%;
    }
}
</style>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
