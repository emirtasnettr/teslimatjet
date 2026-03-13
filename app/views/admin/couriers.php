<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::adminOrOperation();

$courierModel = new Courier();
$userModel = new User();
$db = Database::getInstance();

// Kurye ekleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        if ($_POST['action'] === 'add_courier') {
            // Kullanıcı oluştur
            $userId = $userModel->create([
                'email' => $_POST['email'],
                'password' => $_POST['password'],
                'role' => 'courier',
                'full_name' => $_POST['full_name'],
                'phone' => $_POST['phone']
            ]);
            
            // Kurye kaydı oluştur
            $courierModel->create($userId, [
                'identity_number' => $_POST['identity_number'] ?? null,
                'vehicle_type' => $_POST['vehicle_type'] ?? null,
                'license_plate' => $_POST['license_plate'] ?? null
            ]);
            
            setFlash('success', 'Kurye eklendi');
        } elseif ($_POST['action'] === 'toggle_active') {
            $courierId = intval($_POST['courier_id']);
            $isActive = intval($_POST['is_active']);
            $courier = $courierModel->findById($courierId);
            
            if ($courier) {
                // Kullanıcıyı aktif/pasif yap
                $db->execute("UPDATE users SET is_active = ? WHERE id = ?", [$isActive, $courier['user_id']]);
                $db->execute("UPDATE couriers SET is_active = ? WHERE id = ?", [$isActive, $courierId]);
                setFlash('success', $isActive ? 'Kurye aktif edildi' : 'Kurye pasif edildi');
            }
        }
    }
    $pageParam = isset($_GET['page']) && $_GET['page'] > 1 ? '?page=' . $_GET['page'] : '';
    redirect('admin/couriers.php' . $pageParam);
}

// Sayfalama parametreleri
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = 25;
$offset = ($page - 1) * $perPage;

// Toplam kurye sayısını al
$totalCouriers = $db->fetchOne("SELECT COUNT(*) as total FROM couriers")['total'];

// Sayfalandırılmış kurye listesi
$couriers = $db->fetchAll(
    "SELECT c.*, u.email, u.full_name, u.phone, u.is_active as user_active
     FROM couriers c 
     JOIN users u ON c.user_id = u.id 
     ORDER BY u.full_name
     LIMIT ? OFFSET ?",
    [$perPage, $offset]
);

// Toplam sayfa sayısı
$totalPages = ceil($totalCouriers / $perPage);

// İstatistikler (tüm kuryeler üzerinden - veritabanından direkt al)
$activeCouriersResult = $db->fetchOne(
    "SELECT COUNT(*) as total 
     FROM couriers c 
     JOIN users u ON c.user_id = u.id 
     WHERE c.is_active = 1 AND u.is_active = 1"
);
$activeCouriers = $activeCouriersResult['total'] ?? 0;

$totalEarningsResult = $db->fetchOne("SELECT SUM(total_earnings) as total FROM couriers");
$totalEarnings = floatval($totalEarningsResult['total'] ?? 0);

$pendingPaymentsResult = $db->fetchOne("SELECT SUM(pending_balance) as total FROM couriers");
$pendingPayments = floatval($pendingPaymentsResult['total'] ?? 0);

$pageTitle = 'Kurye Yönetimi';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Page Header -->
<div class="admin-page-header">
    <div class="header-content">
        <div class="header-icon">
            <i class="fas fa-motorcycle"></i>
        </div>
        <div class="header-text">
            <h1>Kurye Yönetimi</h1>
            <p>Tüm kuryelerinizi görüntüleyin ve yönetin</p>
        </div>
    </div>
    <button class="btn-add-new" data-bs-toggle="modal" data-bs-target="#addCourierModal">
        <i class="fas fa-plus"></i>
        <span>Yeni Kurye</span>
    </button>
</div>

<!-- Stats Row -->
<div class="admin-stats-row">
    <div class="admin-stat-card">
        <div class="stat-icon blue">
            <i class="fas fa-motorcycle"></i>
        </div>
        <div class="stat-content">
            <span class="stat-number"><?= $totalCouriers ?></span>
            <span class="stat-label">Toplam Kurye</span>
        </div>
    </div>
    <div class="admin-stat-card">
        <div class="stat-icon green">
            <i class="fas fa-check-circle"></i>
        </div>
        <div class="stat-content">
            <span class="stat-number"><?= $activeCouriers ?></span>
            <span class="stat-label">Aktif Kurye</span>
        </div>
    </div>
    <div class="admin-stat-card">
        <div class="stat-icon purple">
            <i class="fas fa-coins"></i>
        </div>
        <div class="stat-content">
            <span class="stat-number"><?= formatMoney($totalEarnings) ?></span>
            <span class="stat-label">Toplam Kazanç</span>
        </div>
    </div>
    <div class="admin-stat-card">
        <div class="stat-icon orange">
            <i class="fas fa-clock"></i>
        </div>
        <div class="stat-content">
            <span class="stat-number"><?= formatMoney($pendingPayments) ?></span>
            <span class="stat-label">Bekleyen Ödeme</span>
        </div>
    </div>
</div>

<!-- Couriers Table -->
<div class="admin-table-card">
    <div class="table-card-header">
        <div class="header-left">
            <i class="fas fa-list"></i>
            <h3>Kurye Listesi</h3>
        </div>
        <div class="header-right">
            <div class="search-box">
                <i class="fas fa-search"></i>
                <input type="text" id="courierSearch" placeholder="Kurye ara..." onkeyup="filterCouriers()">
            </div>
        </div>
    </div>
    
    <div class="table-responsive">
        <table class="admin-table" id="couriersTable">
            <thead>
                <tr>
                    <th width="60">ID</th>
                    <th>Kurye</th>
                    <th>E-posta</th>
                    <th>Telefon</th>
                    <th>Durum</th>
                    <th>Kazanç</th>
                    <th>Bekleyen</th>
                    <th width="100">İşlem</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($couriers as $courier): 
                    $isActive = $courier['is_active'] && $courier['user_active'];
                ?>
                    <tr class="courier-row">
                        <td>
                            <span class="id-badge">#<?= $courier['id'] ?></span>
                        </td>
                        <td>
                            <div class="courier-cell-compact">
                                <span class="courier-name"><?= e($courier['full_name']) ?></span>
                                <?php if ($courier['vehicle_type']): ?>
                                    <span class="courier-vehicle">
                                        <i class="fas fa-<?= $courier['vehicle_type'] === 'Motosiklet' ? 'motorcycle' : 'car' ?>"></i>
                                        <?= e($courier['vehicle_type']) ?>
                                        <?php if ($courier['license_plate']): ?>
                                            - <?= e($courier['license_plate']) ?>
                                        <?php endif; ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <span class="email-cell"><?= e($courier['email']) ?></span>
                        </td>
                        <td>
                            <span class="phone-cell"><?= e($courier['phone'] ?? '-') ?></span>
                        </td>
                        <td>
                            <?php if ($isActive): ?>
                                <span class="status-badge active">
                                    <i class="fas fa-check-circle"></i> Aktif
                                </span>
                            <?php else: ?>
                                <span class="status-badge inactive">
                                    <i class="fas fa-pause-circle"></i> Pasif
                                </span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="earning-amount"><?= formatMoney($courier['total_earnings']) ?></span>
                        </td>
                        <td>
                            <span class="pending-amount"><?= formatMoney($courier['pending_balance']) ?></span>
                        </td>
                        <td>
                            <div class="action-buttons">
                                <a href="<?= url('admin/courier-detail.php?id=' . $courier['id']) ?>" 
                                   class="action-btn view" title="Detay Görüntüle">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="toggle_active">
                                    <input type="hidden" name="courier_id" value="<?= $courier['id'] ?>">
                                    <input type="hidden" name="is_active" value="<?= $isActive ? 0 : 1 ?>">
                                    <button type="submit" class="action-btn <?= $isActive ? 'pause' : 'play' ?>" 
                                            title="<?= $isActive ? 'Pasif Yap' : 'Aktif Yap' ?>"
                                            onclick="return confirm('<?= $isActive ? 'Kuryeyi pasif yapmak' : 'Kuryeyi aktif yapmak' ?> istediğinize emin misiniz?')">
                                        <i class="fas fa-<?= $isActive ? 'pause' : 'play' ?>"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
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
                <?php else: ?>
                    <li class="page-item disabled">
                        <span class="page-link">
                            <i class="fas fa-chevron-left"></i>
                        </span>
                    </li>
                <?php endif; ?>
                
                <?php
                $startPage = max(1, $page - 2);
                $endPage = min($totalPages, $page + 2);
                
                if ($startPage > 1): ?>
                    <li class="page-item">
                        <a class="page-link" href="?page=1">1</a>
                    </li>
                    <?php if ($startPage > 2): ?>
                        <li class="page-item disabled">
                            <span class="page-link">...</span>
                        </li>
                    <?php endif; ?>
                <?php endif; ?>
                
                <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                        <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                    </li>
                <?php endfor; ?>
                
                <?php if ($endPage < $totalPages): ?>
                    <?php if ($endPage < $totalPages - 1): ?>
                        <li class="page-item disabled">
                            <span class="page-link">...</span>
                        </li>
                    <?php endif; ?>
                    <li class="page-item">
                        <a class="page-link" href="?page=<?= $totalPages ?>"><?= $totalPages ?></a>
                    </li>
                <?php endif; ?>
                
                <?php if ($page < $totalPages): ?>
                    <li class="page-item">
                        <a class="page-link" href="?page=<?= $page + 1 ?>">
                            <i class="fas fa-chevron-right"></i>
                        </a>
                    </li>
                <?php else: ?>
                    <li class="page-item disabled">
                        <span class="page-link">
                            <i class="fas fa-chevron-right"></i>
                        </span>
                    </li>
                <?php endif; ?>
            </ul>
        </nav>
        <div class="text-center mt-3 text-muted small">
            Sayfa <?= $page ?> / <?= $totalPages ?> (Toplam <?= $totalCouriers ?> kurye)
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Kurye Ekleme Modal -->
<div class="modal fade" id="addCourierModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content custom-modal">
            <div class="modal-header custom-modal-header">
                <div class="modal-header-icon">
                    <i class="fas fa-motorcycle"></i>
                </div>
                <h5 class="modal-title">Yeni Kurye Ekle</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="addCourierForm">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="add_courier">
                <div class="modal-body custom-modal-body">
                    <div class="form-section">
                        <h6 class="section-title"><i class="fas fa-user"></i> Kişisel Bilgiler</h6>
                        <div class="mb-3">
                            <label class="form-label-custom">Ad Soyad *</label>
                            <input type="text" class="form-control" name="full_name" required>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label-custom">E-posta *</label>
                                <input type="email" class="form-control" name="email" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label-custom">Telefon</label>
                                <input type="text" class="form-control" name="phone">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label-custom">Şifre *</label>
                                <input type="password" class="form-control" name="password" required minlength="6">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label-custom">TC Kimlik No</label>
                                <input type="text" class="form-control" name="identity_number" maxlength="11">
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-section">
                        <h6 class="section-title"><i class="fas fa-car"></i> Araç Bilgileri</h6>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label-custom">Araç Türü</label>
                                <select class="form-select" name="vehicle_type">
                                    <option value="">Seçiniz</option>
                                    <option value="Motosiklet">Motosiklet</option>
                                    <option value="Araba">Araba</option>
                                    <option value="Bisiklet">Bisiklet</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label-custom">Plaka</label>
                                <input type="text" class="form-control" name="license_plate" placeholder="34 ABC 123">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer custom-modal-footer">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn-modal-save">
                        <i class="fas fa-check"></i> Kurye Ekle
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function filterCouriers() {
    const search = document.getElementById('courierSearch').value.toLowerCase();
    const rows = document.querySelectorAll('#couriersTable tbody tr');
    
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(search) ? '' : 'none';
    });
}
</script>

<style>
.pagination {
    margin-top: 20px;
}
.pagination .page-link {
    color: #1a1a1a;
    border-color: #e2e8f0;
    padding: 8px 12px;
}
.pagination .page-link:hover {
    background-color: #f8fafc;
    border-color: #1a1a1a;
    color: #1a1a1a;
}
.pagination .page-item.active .page-link {
    background-color: #1a1a1a;
    border-color: #1a1a1a;
    color: #ffffff;
}
.pagination .page-item.disabled .page-link {
    color: #94a3b8;
    background-color: #f8fafc;
    border-color: #e2e8f0;
    cursor: not-allowed;
}
</style>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
