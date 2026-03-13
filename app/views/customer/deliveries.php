<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::customer();

$customerModel = new Customer();
$customer = $customerModel->findByUserId($_SESSION['user_id']);
$db = Database::getInstance();

// Sayfalama ayarları (önce tanımla, redirect'te kullanılacak)
$perPage = 15;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;

// Ödeme işlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'pay_delivery') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        try {
            $deliveryId = intval($_POST['delivery_id'] ?? 0);
            $paymentMethod = $_POST['payment_method'] ?? '';
            
            // Teslimatı kontrol et
            $delivery = $db->fetchOne(
                "SELECT * FROM deliveries WHERE id = ? AND customer_id = ? AND status = 'delivered'",
                [$deliveryId, $customer['id']]
            );
            
            if (!$delivery) {
                throw new Exception('Teslimat bulunamadı');
            }
            
            // Ödeme yöntemi kontrolü
            if ($paymentMethod === 'debt') {
                if (empty($customer['debt_enabled'])) {
                    throw new Exception('Cari ödeme izniniz bulunmamaktadır');
                }
                // Cari ödeme için sadece payment_method güncelle
                $db->execute(
                    "UPDATE deliveries SET payment_method = 'debt' WHERE id = ?",
                    [$deliveryId]
                );
                setFlash('success', 'Teslimat cari hesaba eklendi');
            } elseif ($paymentMethod === 'credit') {
                if (empty($customer['credit_enabled']) || $customer['credit_balance'] < $delivery['delivery_fee']) {
                    throw new Exception('Pul bakiyeniz yetersiz veya pul ödeme izniniz bulunmamaktadır');
                }
                // Pul ile ödeme - bakiyeden düş
                $newBalance = $customer['credit_balance'] - $delivery['delivery_fee'];
                $db->execute(
                    "UPDATE customers SET credit_balance = ? WHERE id = ?",
                    [$newBalance, $customer['id']]
                );
                // Payment method güncelle
                $db->execute(
                    "UPDATE deliveries SET payment_method = 'credit' WHERE id = ?",
                    [$deliveryId]
                );
                // İşlem geçmişine kaydet
                $db->insert(
                    "INSERT INTO credit_transactions (customer_id, transaction_type, amount, balance_before, balance_after, notes, created_by) 
                     VALUES (?, 'delivery_payment', ?, ?, ?, ?, ?)",
                    [$customer['id'], $delivery['delivery_fee'], $customer['credit_balance'], $newBalance, 'Teslimat ödemesi - #' . $deliveryId, $_SESSION['user_id']]
                );
                setFlash('success', 'Teslimat pul bakiyenizden ödendi');
            } else {
                throw new Exception('Geçersiz ödeme yöntemi');
            }
        } catch (Exception $e) {
            setFlash('error', $e->getMessage());
        }
    }
    $redirectPage = isset($_GET['page']) ? '?page=' . intval($_GET['page']) : '';
    redirect('customer/deliveries.php' . $redirectPage);
}
$offset = ($page - 1) * $perPage;

// Toplam tamamlanmış teslimat sayısı
$totalResult = $db->fetchOne(
    "SELECT COUNT(*) as count FROM deliveries WHERE customer_id = ? AND status = 'delivered'",
    [$customer['id']]
);
$totalDeliveries = $totalResult['count'];
$totalPages = ceil($totalDeliveries / $perPage);

// Müşteri bilgilerini yeniden al (ödeme sonrası güncellenmiş olabilir)
$customer = $customerModel->findByUserId($_SESSION['user_id']);

// Tamamlanmış teslimatları getir (sayfalı)
$deliveries = $db->fetchAll(
    "SELECT d.*, u.full_name as courier_name 
     FROM deliveries d 
     LEFT JOIN couriers c ON d.courier_id = c.id 
     LEFT JOIN users u ON c.user_id = u.id 
     WHERE d.customer_id = ? AND d.status = 'delivered' 
     ORDER BY d.updated_at DESC 
     LIMIT ? OFFSET ?",
    [$customer['id'], $perPage, $offset]
);

$pageTitle = 'Teslimatlarım';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Customer Dashboard Header -->
<div class="customer-dashboard-header">
    <div class="dashboard-welcome">
        <div class="welcome-icon">
            <i class="fas fa-check-circle"></i>
        </div>
        <div class="welcome-text">
            <h1>Tamamlanan Teslimatlarım</h1>
            <p>Toplam <?= $totalDeliveries ?> tamamlanmış teslimat</p>
        </div>
    </div>
    <div class="dashboard-actions">
        <a href="<?= url('customer/new-delivery.php') ?>" class="btn-new-delivery">
            <i class="fas fa-plus"></i>
            <span>Yeni Teslimat</span>
        </a>
    </div>
</div>

<!-- Deliveries Section -->
<div class="customer-deliveries-section">
    <?php if (empty($deliveries)): ?>
        <div class="empty-deliveries">
            <div class="empty-icon">
                <i class="fas fa-box-open"></i>
            </div>
            <h3>Henüz tamamlanmış teslimatınız yok</h3>
            <p>İlk teslimatınızı oluşturarak başlayın</p>
            <a href="<?= url('customer/new-delivery.php') ?>" class="btn-create-first">
                <i class="fas fa-plus"></i> İlk Teslimatı Oluştur
            </a>
        </div>
    <?php else: ?>
        <div class="customer-deliveries-list">
            <?php foreach ($deliveries as $delivery): ?>
                <div class="customer-delivery-card status-delivered">
                    <div class="delivery-card-left">
                        <div class="delivery-id">#<?= $delivery['id'] ?></div>
                        <div class="delivery-status-badge status-delivered">
                            <?= statusBadge($delivery['status']) ?>
                        </div>
                    </div>
                    <div class="delivery-card-center">
                        <div class="delivery-route">
                            <div class="route-point pickup">
                                <i class="fas fa-circle"></i>
                                <div class="route-info">
                                    <span class="route-label">Alım</span>
                                    <span class="route-address"><?= e($delivery['pickup_address_manual'] ?: 'Kayıtlı Adres') ?></span>
                                </div>
                            </div>
                            <div class="route-line"></div>
                            <div class="route-point delivery">
                                <i class="fas fa-map-marker-alt"></i>
                                <div class="route-info">
                                    <span class="route-label">Teslimat</span>
                                    <span class="route-address"><?= e($delivery['delivery_district']) ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="delivery-card-right">
                        <div class="delivery-meta">
                            <div class="meta-item">
                                <i class="fas fa-lira-sign"></i>
                                <span><?= formatMoney($delivery['delivery_fee']) ?></span>
                            </div>
                            <div class="meta-item">
                                <i class="fas fa-calendar"></i>
                                <span><?= formatDate($delivery['created_at'], 'd M Y') ?></span>
                            </div>
                            <?php if ($delivery['courier_name']): ?>
                            <div class="meta-item courier">
                                <i class="fas fa-motorcycle"></i>
                                <span><?= e($delivery['courier_name']) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php
                            // Ödeme durumu göster
                            $paymentMethods = [
                                'transfer' => ['label' => 'Havale/EFT', 'icon' => 'fa-university', 'color' => '#3498db'],
                                'card' => ['label' => 'Kart', 'icon' => 'fa-credit-card', 'color' => '#9b59b6'],
                                'debt' => ['label' => 'Cari Ödeme', 'icon' => 'fa-file-invoice-dollar', 'color' => '#e67e22'],
                                'credit' => ['label' => 'Pul İle Ödendi', 'icon' => 'fa-wallet', 'color' => '#27ae60']
                            ];
                            $currentPaymentMethod = $delivery['payment_method'] ?? 'transfer';
                            $paymentInfo = $paymentMethods[$currentPaymentMethod] ?? $paymentMethods['transfer'];
                            ?>
                            <div class="meta-item payment-status">
                                <i class="fas <?= $paymentInfo['icon'] ?>" style="color: <?= $paymentInfo['color'] ?>"></i>
                                <span><?= e($paymentInfo['label']) ?></span>
                            </div>
                        </div>
                        <div class="delivery-actions">
                            <?php
                            // Ödeme yapılmamışsa ve izin varsa ödeme butonları göster
                            $canPayWithDebt = !empty($customer['debt_enabled']) && ($currentPaymentMethod === 'transfer' || $currentPaymentMethod === 'card');
                            $canPayWithCredit = !empty($customer['credit_enabled']) && $customer['credit_balance'] >= $delivery['delivery_fee'] && ($currentPaymentMethod === 'transfer' || $currentPaymentMethod === 'card');
                            
                            if ($canPayWithDebt || $canPayWithCredit):
                            ?>
                                <div class="payment-options">
                                    <?php if ($canPayWithDebt): ?>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Bu teslimatı cari hesaba eklemek istediğinizden emin misiniz?');">
                                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                            <input type="hidden" name="action" value="pay_delivery">
                                            <input type="hidden" name="delivery_id" value="<?= $delivery['id'] ?>">
                                            <input type="hidden" name="payment_method" value="debt">
                                            <button type="submit" class="btn-pay-debt">
                                                <i class="fas fa-file-invoice-dollar"></i> Cari Ödeme
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($canPayWithCredit): ?>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Bu teslimatı pul bakiyenizden ödemek istediğinizden emin misiniz?\n\nÖdenecek Tutar: <?= formatMoney($delivery['delivery_fee']) ?>\nMevcut Pul Bakiyeniz: <?= formatMoney($customer['credit_balance']) ?>');">
                                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                            <input type="hidden" name="action" value="pay_delivery">
                                            <input type="hidden" name="delivery_id" value="<?= $delivery['id'] ?>">
                                            <input type="hidden" name="payment_method" value="credit">
                                            <button type="submit" class="btn-pay-credit">
                                                <i class="fas fa-wallet"></i> Pul İle Öde
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <a href="<?= url('customer/delivery-detail.php?id=' . $delivery['id']) ?>" class="btn-view-detail">
                                <i class="fas fa-eye"></i> Detay
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <?php if ($totalPages > 1): ?>
        <!-- Pagination -->
        <div class="pagination-wrapper">
            <nav aria-label="Sayfalama">
                <ul class="pagination-custom">
                    <?php if ($page > 1): ?>
                        <li>
                            <a href="?page=<?= $page - 1 ?>" class="page-link-custom">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        </li>
                    <?php endif; ?>
                    
                    <?php
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);
                    
                    if ($startPage > 1): ?>
                        <li><a href="?page=1" class="page-link-custom">1</a></li>
                        <?php if ($startPage > 2): ?>
                            <li><span class="page-dots">...</span></li>
                        <?php endif; ?>
                    <?php endif; ?>
                    
                    <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                        <li>
                            <a href="?page=<?= $i ?>" class="page-link-custom <?= $i === $page ? 'active' : '' ?>">
                                <?= $i ?>
                            </a>
                        </li>
                    <?php endfor; ?>
                    
                    <?php if ($endPage < $totalPages): ?>
                        <?php if ($endPage < $totalPages - 1): ?>
                            <li><span class="page-dots">...</span></li>
                        <?php endif; ?>
                        <li><a href="?page=<?= $totalPages ?>" class="page-link-custom"><?= $totalPages ?></a></li>
                    <?php endif; ?>
                    
                    <?php if ($page < $totalPages): ?>
                        <li>
                            <a href="?page=<?= $page + 1 ?>" class="page-link-custom">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
            <div class="pagination-info">
                Sayfa <?= $page ?> / <?= $totalPages ?> (Toplam <?= $totalDeliveries ?> teslimat)
            </div>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<style>
.delivery-actions {
    display: flex;
    flex-direction: column;
    gap: 10px;
    margin-top: 15px;
}

.payment-options {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.btn-pay-debt,
.btn-pay-credit {
    padding: 8px 16px;
    border: none;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    flex: 1;
    min-width: 120px;
    justify-content: center;
}

.btn-pay-debt {
    background: #e67e22;
    color: white;
}

.btn-pay-debt:hover {
    background: #d35400;
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(230, 126, 34, 0.3);
}

.btn-pay-credit {
    background: #27ae60;
    color: white;
}

.btn-pay-credit:hover {
    background: #229954;
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(39, 174, 96, 0.3);
}

.btn-view-detail {
    width: 100%;
    padding: 10px 16px;
    background: #1a1a1a;
    color: white;
    text-decoration: none;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    transition: all 0.3s ease;
}

.btn-view-detail:hover {
    background: #2d2d2d;
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(26, 26, 26, 0.3);
    color: white;
}

.payment-status {
    padding: 4px 8px;
    background: #f8f9fa;
    border-radius: 6px;
    font-size: 12px;
}

@media (max-width: 768px) {
    .payment-options {
        flex-direction: column;
    }
    
    .btn-pay-debt,
    .btn-pay-credit {
        width: 100%;
    }
}
</style>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
