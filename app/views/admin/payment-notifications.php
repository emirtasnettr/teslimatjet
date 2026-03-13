<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::adminOrOperation();

$db = Database::getInstance();

// Ödeme bildirimi onaylama/reddetme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        $notificationId = intval($_POST['notification_id']);
        
        if ($_POST['action'] === 'verify_payment') {
            try {
                $notification = $db->fetchOne(
                    "SELECT * FROM payment_notifications WHERE id = ?",
                    [$notificationId]
                );
                
                if ($notification && $notification['status'] === 'pending') {
                    $db->execute(
                        "UPDATE payment_notifications SET status = 'verified', verified_by = ?, verified_at = NOW() WHERE id = ?",
                        [$_SESSION['user_id'], $notificationId]
                    );
                    
                    // Teslimat durumunu güncelle (opsiyonel - ihtiyaca göre)
                    // $db->execute("UPDATE deliveries SET status = 'confirmed' WHERE id = ?", [$notification['delivery_id']]);
                    
                    setFlash('success', 'Ödeme bildirimi onaylandı');
                } else {
                    setFlash('error', 'Geçersiz işlem');
                }
            } catch (Exception $e) {
                setFlash('error', 'Hata: ' . $e->getMessage());
            }
        } elseif ($_POST['action'] === 'reject_payment') {
            $rejectionReason = $_POST['rejection_reason'] ?? '';
            
            try {
                $notification = $db->fetchOne(
                    "SELECT * FROM payment_notifications WHERE id = ?",
                    [$notificationId]
                );
                
                if ($notification && $notification['status'] === 'pending') {
                    $db->execute(
                        "UPDATE payment_notifications SET status = 'rejected', verified_by = ?, verified_at = NOW(), rejection_reason = ? WHERE id = ?",
                        [$_SESSION['user_id'], $rejectionReason, $notificationId]
                    );
                    
                    setFlash('success', 'Ödeme bildirimi reddedildi');
                } else {
                    setFlash('error', 'Geçersiz işlem');
                }
            } catch (Exception $e) {
                setFlash('error', 'Hata: ' . $e->getMessage());
            }
        }
    }
    redirect('admin/payment-notifications.php');
}

// Filtreleme
$statusFilter = $_GET['status'] ?? 'all';
$statusCondition = '';
if ($statusFilter === 'pending') {
    $statusCondition = "WHERE pn.status = 'pending'";
} elseif ($statusFilter === 'verified') {
    $statusCondition = "WHERE pn.status = 'verified'";
} elseif ($statusFilter === 'rejected') {
    $statusCondition = "WHERE pn.status = 'rejected'";
}

// Ödeme bildirimlerini getir
$notifications = $db->fetchAll(
    "SELECT pn.*, 
            d.id as delivery_id, d.delivery_fee, d.status as delivery_status,
            c.id as customer_id, c.company_name, c.registration_type,
            u.full_name as customer_name, u.email as customer_email, u.phone as customer_phone,
            ba.bank_name, ba.account_holder, ba.iban,
            verifier.full_name as verifier_name
     FROM payment_notifications pn
     LEFT JOIN deliveries d ON pn.delivery_id = d.id
     LEFT JOIN customers c ON pn.customer_id = c.id
     LEFT JOIN users u ON c.user_id = u.id
     LEFT JOIN bank_accounts ba ON pn.bank_account_id = ba.id
     LEFT JOIN users verifier ON pn.verified_by = verifier.id
     $statusCondition
     ORDER BY pn.created_at DESC"
);

// İstatistikler
$stats = [
    'total' => $db->fetchOne("SELECT COUNT(*) as count FROM payment_notifications")['count'] ?? 0,
    'pending' => $db->fetchOne("SELECT COUNT(*) as count FROM payment_notifications WHERE status = 'pending'")['count'] ?? 0,
    'verified' => $db->fetchOne("SELECT COUNT(*) as count FROM payment_notifications WHERE status = 'verified'")['count'] ?? 0,
    'rejected' => $db->fetchOne("SELECT COUNT(*) as count FROM payment_notifications WHERE status = 'rejected'")['count'] ?? 0,
];

$pageTitle = 'Ödeme Bildirimleri';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<style>
.payment-notifications-section {
    padding: 20px;
}

.page-header-card {
    background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
    color: white;
    padding: 20px;
    border-radius: 12px;
    margin-bottom: 24px;
}

.page-header-card h1 {
    font-size: 1.5rem;
    font-weight: 600;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 12px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.stat-card {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 16px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.3rem;
    color: white;
}

.stat-icon.total {
    background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
}

.stat-icon.pending {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
}

.stat-icon.verified {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
}

.stat-icon.rejected {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
}

.stat-content {
    flex: 1;
}

.stat-label {
    font-size: 0.75rem;
    color: #64748b;
    font-weight: 500;
    margin-bottom: 4px;
}

.stat-value {
    font-size: 1.5rem;
    font-weight: 700;
    color: #1a1a1a;
}

.filter-tabs {
    display: flex;
    gap: 8px;
    margin-bottom: 20px;
    flex-wrap: wrap;
}

.filter-tab {
    padding: 8px 16px;
    border-radius: 8px;
    background: white;
    border: 1px solid #e2e8f0;
    color: #64748b;
    text-decoration: none;
    font-weight: 500;
    font-size: 0.9rem;
    transition: all 0.3s ease;
}

.filter-tab:hover {
    background: #f8fafc;
    border-color: #1a1a1a;
    color: #1a1a1a;
}

.filter-tab.active {
    background: #1a1a1a;
    border-color: #1a1a1a;
    color: white;
}

.notifications-table {
    background: white;
    border-radius: 12px;
    overflow: hidden;
    border: 1px solid #e2e8f0;
}

.notifications-table table {
    width: 100%;
    border-collapse: collapse;
}

.notifications-table thead {
    background: #f8fafc;
}

.notifications-table th {
    padding: 12px 16px;
    text-align: left;
    font-size: 0.75rem;
    font-weight: 600;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: 1px solid #e2e8f0;
}

.notifications-table td {
    padding: 16px;
    border-bottom: 1px solid #f1f5f9;
    font-size: 0.9rem;
}

.notifications-table tbody tr:hover {
    background: #f8fafc;
}

.notifications-table tbody tr:last-child td {
    border-bottom: none;
}

.notification-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 0.75rem;
    font-weight: 600;
}

.notification-status.pending {
    background: #fef3c7;
    color: #92400e;
}

.notification-status.verified {
    background: #d1fae5;
    color: #065f46;
}

.notification-status.rejected {
    background: #fee2e2;
    color: #991b1b;
}

.notification-actions {
    display: flex;
    gap: 6px;
}

.btn-action {
    padding: 6px 12px;
    border-radius: 6px;
    font-size: 0.8rem;
    font-weight: 600;
    border: none;
    cursor: pointer;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.btn-verify {
    background: #d1fae5;
    color: #065f46;
}

.btn-verify:hover {
    background: #10b981;
    color: white;
}

.btn-reject {
    background: #fee2e2;
    color: #991b1b;
}

.btn-reject:hover {
    background: #ef4444;
    color: white;
}

.no-notifications {
    text-align: center;
    padding: 60px 20px;
    color: #64748b;
}

.no-notifications i {
    font-size: 3rem;
    margin-bottom: 16px;
    opacity: 0.5;
}

.no-notifications h3 {
    font-size: 1.1rem;
    margin-bottom: 8px;
    color: #1a1a1a;
}

.no-notifications p {
    font-size: 0.9rem;
    margin: 0;
}

@media (max-width: 768px) {
    .notifications-table {
        overflow-x: auto;
    }
    
    .notifications-table table {
        min-width: 800px;
    }
    
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}
</style>

<div class="payment-notifications-section">
    <div class="page-header-card">
        <h1>
            <i class="fas fa-bell"></i>
            Ödeme Bildirimleri
        </h1>
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon total">
                <i class="fas fa-list"></i>
            </div>
            <div class="stat-content">
                <div class="stat-label">Toplam Bildirim</div>
                <div class="stat-value"><?= $stats['total'] ?></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon pending">
                <i class="fas fa-clock"></i>
            </div>
            <div class="stat-content">
                <div class="stat-label">Bekleyen</div>
                <div class="stat-value"><?= $stats['pending'] ?></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon verified">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="stat-content">
                <div class="stat-label">Onaylanan</div>
                <div class="stat-value"><?= $stats['verified'] ?></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon rejected">
                <i class="fas fa-times-circle"></i>
            </div>
            <div class="stat-content">
                <div class="stat-label">Reddedilen</div>
                <div class="stat-value"><?= $stats['rejected'] ?></div>
            </div>
        </div>
    </div>

    <div class="filter-tabs">
        <a href="?status=all" class="filter-tab <?= $statusFilter === 'all' ? 'active' : '' ?>">
            Tümü
        </a>
        <a href="?status=pending" class="filter-tab <?= $statusFilter === 'pending' ? 'active' : '' ?>">
            Bekleyen
        </a>
        <a href="?status=verified" class="filter-tab <?= $statusFilter === 'verified' ? 'active' : '' ?>">
            Onaylanan
        </a>
        <a href="?status=rejected" class="filter-tab <?= $statusFilter === 'rejected' ? 'active' : '' ?>">
            Reddedilen
        </a>
    </div>

    <?php if (empty($notifications)): ?>
        <div class="no-notifications">
            <i class="fas fa-inbox"></i>
            <h3>Ödeme bildirimi bulunamadı</h3>
            <p>Henüz hiç ödeme bildirimi gönderilmemiş.</p>
        </div>
    <?php else: ?>
        <div class="notifications-table">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Müşteri</th>
                        <th>Teslimat</th>
                        <th>Banka</th>
                        <th>Tutar</th>
                        <th>Tarih</th>
                        <th>Durum</th>
                        <th>İşlemler</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($notifications as $notif): ?>
                        <tr>
                            <td>#<?= $notif['id'] ?></td>
                            <td>
                                <div style="font-weight: 600; color: #1a1a1a;"><?= e($notif['customer_name'] ?? 'Bilinmiyor') ?></div>
                                <div style="font-size: 0.8rem; color: #64748b;"><?= e($notif['customer_email'] ?? '') ?></div>
                            </td>
                            <td>
                                <a href="<?= url('admin/delivery-detail.php?id=' . $notif['delivery_id']) ?>" style="color: #1a1a1a; text-decoration: none; font-weight: 600;">
                                    #<?= $notif['delivery_id'] ?>
                                </a>
                                <div style="font-size: 0.8rem; color: #64748b;">
                                    <?= statusBadge($notif['delivery_status']) ?>
                                </div>
                            </td>
                            <td>
                                <div style="font-weight: 600; color: #1a1a1a;"><?= e($notif['bank_name'] ?? 'Belirtilmemiş') ?></div>
                                <?php if (!empty($notif['iban'])): ?>
                                <div style="font-size: 0.8rem; color: #64748b; font-family: monospace;"><?= e($notif['iban']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="font-weight: 600; color: #059669;">
                                <?= formatMoney($notif['amount']) ?>
                            </td>
                            <td>
                                <div><?= formatDate($notif['created_at']) ?></div>
                                <?php if (!empty($notif['payment_date'])): ?>
                                <div style="font-size: 0.8rem; color: #64748b;">Ödeme: <?= formatDate($notif['payment_date']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="notification-status <?= $notif['status'] ?>">
                                    <?php
                                    $statusTexts = [
                                        'pending' => 'Bekliyor',
                                        'verified' => 'Onaylandı',
                                        'rejected' => 'Reddedildi'
                                    ];
                                    echo $statusTexts[$notif['status']] ?? $notif['status'];
                                    ?>
                                </span>
                                <?php if ($notif['status'] !== 'pending' && !empty($notif['verifier_name'])): ?>
                                <div style="font-size: 0.75rem; color: #64748b; margin-top: 4px;">
                                    <?= e($notif['verifier_name']) ?>
                                </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($notif['status'] === 'pending'): ?>
                                <div class="notification-actions">
                                    <button class="btn-action btn-verify" onclick="verifyPayment(<?= $notif['id'] ?>)">
                                        <i class="fas fa-check"></i>
                                        Onayla
                                    </button>
                                    <button class="btn-action btn-reject" onclick="rejectPayment(<?= $notif['id'] ?>)">
                                        <i class="fas fa-times"></i>
                                        Reddet
                                    </button>
                                </div>
                                <?php else: ?>
                                <span style="color: #94a3b8; font-size: 0.85rem;">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php if (!empty($notif['payment_reference']) || !empty($notif['notes']) || !empty($notif['rejection_reason'])): ?>
                        <tr>
                            <td colspan="8" style="background: #f8fafc; padding: 12px 16px; font-size: 0.85rem;">
                                <?php if (!empty($notif['payment_reference'])): ?>
                                <div style="margin-bottom: 4px;">
                                    <strong>Referans:</strong> <?= e($notif['payment_reference']) ?>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($notif['notes'])): ?>
                                <div style="margin-bottom: 4px;">
                                    <strong>Notlar:</strong> <?= e($notif['notes']) ?>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($notif['rejection_reason'])): ?>
                                <div style="color: #dc2626;">
                                    <strong>Red Nedeni:</strong> <?= e($notif['rejection_reason']) ?>
                                </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Reject Payment Modal -->
<div class="modal fade" id="rejectPaymentModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-times-circle"></i> Ödeme Bildirimini Reddet
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="rejectPaymentForm">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="reject_payment">
                <input type="hidden" name="notification_id" id="reject_notification_id">
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                        Bu ödeme bildirimini reddetmek istediğinize emin misiniz?
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Red Nedeni <span class="text-danger">*</span></label>
                        <textarea class="form-control" name="rejection_reason" rows="3" required placeholder="Red nedeni..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-danger">Reddet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function verifyPayment(notificationId) {
    if (!confirm('Bu ödeme bildirimini onaylamak istediğinize emin misiniz?')) {
        return;
    }
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="verify_payment">
        <input type="hidden" name="notification_id" value="${notificationId}">
    `;
    document.body.appendChild(form);
    form.submit();
}

function rejectPayment(notificationId) {
    document.getElementById('reject_notification_id').value = notificationId;
    const modal = new bootstrap.Modal(document.getElementById('rejectPaymentModal'));
    modal.show();
}
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
