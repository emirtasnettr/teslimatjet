<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::courier();

$courierModel = new Courier();
$courier = $courierModel->findByUserId($_SESSION['user_id']);
$db = Database::getInstance();

// Sayfalama parametreleri
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Ödemeleri al
$payments = $db->fetchAll(
    "SELECT cp.*, creator.full_name as created_by_name
     FROM courier_payments cp
     LEFT JOIN users creator ON cp.created_by = creator.id
     WHERE cp.courier_id = ?
     ORDER BY cp.payment_date DESC, cp.created_at DESC
     LIMIT ? OFFSET ?",
    [$courier['id'], $perPage, $offset]
);

// Toplam kayıt sayısı
$totalCount = $db->fetchOne(
    "SELECT COUNT(*) as total FROM courier_payments WHERE courier_id = ?",
    [$courier['id']]
)['total'];

$totalPages = ceil($totalCount / $perPage);

// İstatistikler
$totalPaid = $db->fetchOne(
    "SELECT COALESCE(SUM(amount), 0) as total FROM courier_payments WHERE courier_id = ?",
    [$courier['id']]
)['total'];

$thisMonthPaid = $db->fetchOne(
    "SELECT COALESCE(SUM(amount), 0) as total 
     FROM courier_payments 
     WHERE courier_id = ? AND MONTH(payment_date) = MONTH(NOW()) AND YEAR(payment_date) = YEAR(NOW())",
    [$courier['id']]
)['total'];

$pageTitle = 'Ödemelerim';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="courier-app-page">
    <!-- Mobil Header -->
    <div class="mobile-page-header payments-header">
        <div class="page-header-content">
            <div class="page-header-icon">
                <i class="fas fa-money-check-alt"></i>
            </div>
            <div class="page-header-text">
                <h1>Ödemelerim</h1>
                <p>Alacaklarınız ve ödeme geçmişiniz</p>
            </div>
        </div>
    </div>

    <!-- Alacaklar ve Ödemeler Özeti -->
    <div class="earnings-hero-card">
        <div class="hero-top">
            <span class="hero-label">Bekleyen Alacak</span>
            <span class="hero-value pending"><?= formatMoney($courier['pending_balance']) ?></span>
        </div>
        <div class="hero-divider"></div>
        <div class="hero-bottom">
            <div class="hero-stat">
                <span class="stat-value paid"><?= formatMoney($totalPaid) ?></span>
                <span class="stat-label">Toplam Ödenen</span>
            </div>
            <div class="hero-stat">
                <span class="stat-value paid"><?= formatMoney($thisMonthPaid) ?></span>
                <span class="stat-label">Bu Ay Ödenen</span>
            </div>
        </div>
    </div>

    <!-- Ödemeler Listesi -->
    <div class="earnings-section">
        <div class="section-title">
            <span class="section-title-icon"><i class="fas fa-history"></i></span>
            <span>Ödeme Geçmişi</span>
        </div>

        <?php if (empty($payments)): ?>
            <div class="empty-state">
                <div class="empty-icon">
                    <i class="fas fa-inbox"></i>
                </div>
                <h3>Henüz ödeme kaydı yok</h3>
                <p>Size yapılan ödemeler burada görüntülenecektir.</p>
            </div>
        <?php else: ?>
            <div class="earnings-list">
                <?php foreach ($payments as $payment): ?>
                    <div class="earnings-item">
                        <div class="earnings-item-header">
                            <div class="earnings-item-icon paid">
                                <i class="fas fa-money-check-alt"></i>
                            </div>
                            <div class="earnings-item-info">
                                <div class="earnings-item-title">
                                    <?= formatMoney($payment['amount']) ?>
                                </div>
                                <div class="earnings-item-meta">
                                    <span><i class="fas fa-calendar"></i> <?= formatDate($payment['payment_date'], 'd.m.Y') ?></span>
                                    <?php if ($payment['created_by_name']): ?>
                                        <span><i class="fas fa-user"></i> <?= e($payment['created_by_name']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="earnings-item-actions">
                                <?php if ($payment['receipt_path']): ?>
                                    <a href="<?= url($payment['receipt_path']) ?>" target="_blank" class="btn-action">
                                        <i class="fas fa-file-pdf"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($payment['notes']): ?>
                            <div class="earnings-item-notes">
                                <i class="fas fa-sticky-note"></i> <?= e($payment['notes']) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Sayfalama -->
            <?php if ($totalPages > 1): ?>
            <div class="mt-4 pt-3 border-top">
                <nav aria-label="Sayfalama" class="d-flex justify-content-center">
                    <ul class="pagination mb-0">
                        <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?= $page - 1 ?>">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                            </li>
                        <?php endif; ?>
                        
                        <?php
                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);
                        
                        for ($i = $startPage; $i <= $endPage; $i++):
                        ?>
                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        
                        <?php if ($page < $totalPages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?= $page + 1 ?>">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </nav>
                <div class="text-center mt-3 text-muted" style="font-size: 0.85rem;">
                    Sayfa <?= $page ?> / <?= $totalPages ?> (Toplam <?= $totalCount ?> ödeme)
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<style>
.payments-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
}

.earnings-item-icon.paid {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
}

.btn-action {
    width: 36px;
    height: 36px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f3f4f6;
    color: #6b7280;
    text-decoration: none;
    transition: all 0.2s;
}

.btn-action:hover {
    background: #e5e7eb;
    color: #374151;
}

.earnings-item-notes {
    margin-top: 12px;
    padding: 12px;
    background: #f9fafb;
    border-radius: 8px;
    font-size: 0.875rem;
    color: #6b7280;
    border-left: 3px solid #d1d5db;
}

.earnings-item-notes i {
    margin-right: 6px;
    color: #9ca3af;
}
</style>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
