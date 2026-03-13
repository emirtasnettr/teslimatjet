<?php
// Config dosyasını yükle
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::adminOrOperation();

$db = Database::getInstance();

// Talep işlemleri
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        $requestId = intval($_POST['request_id'] ?? 0);
        
        if ($_POST['action'] === 'approve') {
            // Talebi ve paketi al
            $request = $db->fetchOne(
                "SELECT cr.*, cp.credit_amount, cp.bonus_amount, cp.name as package_name, c.credit_balance, c.credit_enabled
                 FROM credit_requests cr
                 JOIN credit_packages cp ON cr.package_id = cp.id
                 JOIN customers c ON cr.customer_id = c.id
                 WHERE cr.id = ?",
                [$requestId]
            );
            
            if ($request && $request['status'] === 'pending') {
                $totalCredit = $request['credit_amount'] + $request['bonus_amount'];
                $paymentMethod = $request['payment_method'] ?? 'transfer';
                
                // Talebi onayla
                $db->execute("UPDATE credit_requests SET status = 'approved', processed_by = ?, processed_at = NOW() WHERE id = ?", [$_SESSION['user_id'], $requestId]);
                
                // Eğer ödeme yöntemi "debt" (cari borç) ise, paket tutarını borç olarak kaydet
                // NOT: Bonus ödeme tutarına dahil değildir, sadece paket tutarı borç olarak kaydedilir
                if ($paymentMethod === 'debt') {
                    // Paket tutarını deliveries tablosuna özel bir kayıt olarak ekle (sanal teslimat)
                    // Bu kayıt cari borç hesaplamasına dahil edilecek
                    // ÖNEMLİ: Sadece credit_amount borç olarak kaydedilir, bonus dahil değildir
                    try {
                        $db->insert(
                            "INSERT INTO deliveries (customer_id, pickup_address, pickup_district, delivery_address, delivery_district, 
                             delivery_fee, payment_method, status, notes, created_at) 
                             VALUES (?, ?, ?, ?, ?, ?, 'debt', 'delivered', ?, NOW())",
                            [
                                $request['customer_id'],
                                'Pul Paketi Satın Alma',
                                'Merkez',
                                'Pul Paketi Satın Alma',
                                'Merkez',
                                $request['credit_amount'], // Sadece paket tutarı, bonus dahil değil
                                'Pul Paketi: ' . e($request['package_name']) . ' - Talep ID: ' . $requestId
                            ]
                        );
                        setFlash('success', 'Pul paketi talebi onaylandı. Paket tutarı (' . formatMoney($request['credit_amount']) . ') cari borç hanesine eklendi.');
                    } catch (Exception $e) {
                        // Hata durumunda normal akışa devam et
                        setFlash('success', 'Pul paketi talebi onaylandı. Borç kaydı oluşturulurken bir hata oluştu.');
                    }
                } else {
                    // Normal ödeme yöntemleri için (havale-EFT, kart) bakiye yükle
                    $newBalance = $request['credit_balance'] + $totalCredit;
                    
                    // Müşteri bakiyesini güncelle ve krediyi aktifleştir
                    $db->execute(
                        "UPDATE customers SET credit_balance = ?, credit_enabled = 1 WHERE id = ?",
                        [$newBalance, $request['customer_id']]
                    );
                    
                    // Ana kredi işlemi
                    $db->insert(
                        "INSERT INTO credit_transactions (customer_id, transaction_type, amount, balance_before, balance_after, notes, created_by) 
                         VALUES (?, 'deposit', ?, ?, ?, ?, ?)",
                        [$request['customer_id'], $request['credit_amount'], $request['credit_balance'], $request['credit_balance'] + $request['credit_amount'], 'Pul paketi yüklemesi', $_SESSION['user_id']]
                    );
                    
                    // Bonus varsa ayrı işlem olarak ekle
                    if ($request['bonus_amount'] > 0) {
                        $bonusBeforeBalance = $request['credit_balance'] + $request['credit_amount'];
                        $db->insert(
                            "INSERT INTO credit_transactions (customer_id, transaction_type, amount, balance_before, balance_after, notes, created_by) 
                             VALUES (?, 'package_bonus', ?, ?, ?, ?, ?)",
                            [$request['customer_id'], $request['bonus_amount'], $bonusBeforeBalance, $newBalance, 'Paket bonusu', $_SESSION['user_id']]
                        );
                    }
                    
                    setFlash('success', 'Pul talebi onaylandı ve bakiye yüklendi.');
                }
            }
        } elseif ($_POST['action'] === 'reject') {
            $db->execute("UPDATE credit_requests SET status = 'rejected', processed_by = ?, processed_at = NOW() WHERE id = ?", [$_SESSION['user_id'], $requestId]);
            setFlash('success', 'Pul talebi reddedildi.');
        }
    }
    redirect('admin/credit-requests.php');
}

// Talepleri getir
$pendingRequests = $db->fetchAll(
    "SELECT cr.*, cp.name as package_name, cp.credit_amount, cp.bonus_amount,
            u.full_name as customer_name, u.email as customer_email, c.credit_balance,
            COALESCE(cr.payment_method, 'transfer') as payment_method
     FROM credit_requests cr
     JOIN credit_packages cp ON cr.package_id = cp.id
     JOIN customers c ON cr.customer_id = c.id
     JOIN users u ON c.user_id = u.id
     WHERE cr.status = 'pending'
     ORDER BY cr.created_at ASC"
);

$processedRequests = $db->fetchAll(
    "SELECT cr.*, cp.name as package_name, cp.credit_amount, cp.bonus_amount,
            u.full_name as customer_name, u.email as customer_email
     FROM credit_requests cr
     JOIN credit_packages cp ON cr.package_id = cp.id
     JOIN customers c ON cr.customer_id = c.id
     JOIN users u ON c.user_id = u.id
     WHERE cr.status IN ('approved', 'rejected')
     ORDER BY cr.processed_at DESC
     LIMIT 50"
);

$pageTitle = 'Pul Talepleri';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Page Header -->
<div class="admin-page-header">
    <div class="header-content">
        <div class="header-icon">
            <i class="fas fa-hand-holding-usd"></i>
        </div>
        <div class="header-text">
            <h1>Pul Talepleri</h1>
            <p>Müşteri pul paket taleplerini yönetin</p>
        </div>
    </div>
    <div class="header-stats">
        <div class="stat-badge pending">
            <i class="fas fa-clock"></i>
            <span><?= count($pendingRequests) ?> Bekleyen</span>
        </div>
    </div>
</div>

<!-- Pending Requests -->
<div class="credit-requests-section">
    <div class="section-title">
        <i class="fas fa-hourglass-half"></i>
        <h2>Bekleyen Talepler</h2>
    </div>
    
    <?php if (empty($pendingRequests)): ?>
        <div class="empty-requests">
            <div class="empty-icon">
                <i class="fas fa-check-circle"></i>
            </div>
            <h3>Bekleyen talep yok</h3>
            <p>Tüm talepler işlendi</p>
        </div>
    <?php else: ?>
        <div class="requests-grid">
            <?php foreach ($pendingRequests as $request): ?>
                <div class="credit-request-card pending">
                    <div class="request-header">
                        <div class="customer-info">
                            <div class="customer-avatar">
                                <?= strtoupper(substr($request['customer_name'], 0, 1)) ?>
                            </div>
                            <div class="customer-details">
                                <h4><?= e($request['customer_name']) ?></h4>
                                <span><?= e($request['customer_email']) ?></span>
                            </div>
                        </div>
                        <div class="request-date">
                            <i class="fas fa-clock"></i>
                            <?= formatDate($request['created_at']) ?>
                        </div>
                    </div>
                    
                    <div class="request-package">
                        <div class="package-name">
                            <i class="fas fa-box"></i>
                            <?= e($request['package_name']) ?>
                        </div>
                        <div class="package-details">
                            <div class="detail-item">
                                <span class="label">Pul:</span>
                                <span class="value"><?= formatMoney($request['credit_amount']) ?></span>
                            </div>
                            <?php if ($request['bonus_amount'] > 0): ?>
                                <div class="detail-item bonus">
                                    <span class="label">Bonus:</span>
                                    <span class="value">+<?= formatMoney($request['bonus_amount']) ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="detail-item total">
                                <span class="label">Toplam:</span>
                                <span class="value"><?= formatMoney($request['credit_amount'] + $request['bonus_amount']) ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="request-current-balance">
                        <span>Mevcut Bakiye:</span>
                        <strong><?= formatMoney($request['credit_balance']) ?></strong>
                    </div>
                    
                    <div class="request-actions">
                        <form method="POST" class="action-form" onsubmit="return confirm('Bu talebi onaylamak istediğinize emin misiniz?')">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="action" value="approve">
                            <input type="hidden" name="request_id" value="<?= $request['id'] ?>">
                            <button type="submit" class="btn-approve">
                                <i class="fas fa-check"></i> Onayla
                            </button>
                        </form>
                        <form method="POST" class="action-form" onsubmit="return confirm('Bu talebi reddetmek istediğinize emin misiniz?')">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="action" value="reject">
                            <input type="hidden" name="request_id" value="<?= $request['id'] ?>">
                            <button type="submit" class="btn-reject">
                                <i class="fas fa-times"></i> Reddet
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Processed Requests -->
<div class="credit-requests-section processed">
    <div class="section-title">
        <i class="fas fa-history"></i>
        <h2>İşlem Geçmişi</h2>
    </div>
    
    <?php if (empty($processedRequests)): ?>
        <div class="empty-requests small">
            <p>Henüz işlenmiş talep yok</p>
        </div>
    <?php else: ?>
        <div class="processed-requests-table">
            <table>
                <thead>
                    <tr>
                        <th>Müşteri</th>
                        <th>Paket</th>
                        <th>Tutar</th>
                        <th>Durum</th>
                        <th>Tarih</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($processedRequests as $request): ?>
                        <tr>
                            <td>
                                <div class="customer-cell">
                                    <strong><?= e($request['customer_name']) ?></strong>
                                    <small><?= e($request['customer_email']) ?></small>
                                </div>
                            </td>
                            <td><?= e($request['package_name']) ?></td>
                            <td><?= formatMoney($request['credit_amount'] + $request['bonus_amount']) ?></td>
                            <td>
                                <span class="status-badge <?= $request['status'] ?>">
                                    <?= $request['status'] === 'approved' ? 'Onaylandı' : 'Reddedildi' ?>
                                </span>
                            </td>
                            <td><?= formatDate($request['processed_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
