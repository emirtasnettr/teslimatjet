<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::adminOrOperation();

$deliveryModel = new Delivery();
$courierModel = new Courier();

// Drag & drop atama işlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        if ($_POST['action'] === 'assign') {
            $deliveryId = intval($_POST['delivery_id']);
            $courierId = intval($_POST['courier_id']);
            $earnings = floatval($_POST['earnings']);
            
            // Teslim edilmiş kontrolü
            $delivery = $deliveryModel->findById($deliveryId);
            if ($delivery['status'] === 'delivered') {
                setFlash('error', 'Teslim edilmiş siparişlerde değişiklik yapılamaz');
            } else {
                try {
                    // Eğer pending durumundaysa önce planned'e geçir, sonra ata
                    if ($delivery['status'] === 'pending') {
                        $deliveryModel->updateStatus($deliveryId, 'planned', $_SESSION['user_id'], null, false);
                    }
                    $deliveryModel->assignCourier($deliveryId, $courierId, $earnings);
                    setFlash('success', 'Teslimat kuryeye atandı');
                } catch (Exception $e) {
                    setFlash('error', $e->getMessage());
                }
            }
        } elseif ($_POST['action'] === 'unassign') {
            $deliveryId = intval($_POST['delivery_id']);
            
            // Teslim edilmiş kontrolü
            $delivery = $deliveryModel->findById($deliveryId);
            if ($delivery['status'] === 'delivered') {
                setFlash('error', 'Teslim edilmiş siparişlerde değişiklik yapılamaz');
            } else {
                try {
                    $deliveryModel->unassignCourier($deliveryId);
                    setFlash('success', 'Teslimat kuryeden geri alındı');
                } catch (Exception $e) {
                    setFlash('error', $e->getMessage());
                }
            }
        } elseif ($_POST['action'] === 'update_status') {
            $deliveryId = intval($_POST['delivery_id']);
            $status = $_POST['status'];
            
            // Teslim edilmiş kontrolü
            $delivery = $deliveryModel->findById($deliveryId);
            if ($delivery['status'] === 'delivered') {
                setFlash('error', 'Teslim edilmiş siparişlerde durum değiştirilemez');
            } else {
                try {
                    $deliveryModel->updateStatus($deliveryId, $status, $_SESSION['user_id']);
                    setFlash('success', 'Durum güncellendi');
                } catch (Exception $e) {
                    setFlash('error', $e->getMessage());
                }
            }
        } elseif ($_POST['action'] === 'approve_delivery') {
            $deliveryId = intval($_POST['delivery_id']);
            
            // Teslim edilmiş kontrolü
            $delivery = $deliveryModel->findById($deliveryId);
            if ($delivery['status'] === 'delivered') {
                setFlash('error', 'Teslim edilmiş siparişlerde değişiklik yapılamaz');
            } elseif ($delivery['status'] !== 'pending') {
                setFlash('error', 'Sadece bekleyen teslimatlar onaylanabilir');
            } else {
                try {
                    $deliveryModel->updateStatus($deliveryId, 'planned', $_SESSION['user_id']);
                    setFlash('success', 'Teslimat onaylandı ve havuza eklendi');
                } catch (Exception $e) {
                    setFlash('error', $e->getMessage());
                }
            }
        } elseif ($_POST['action'] === 'assign' && isset($_POST['delivery_id'])) {
            $deliveryId = intval($_POST['delivery_id']);
            $courierId = intval($_POST['courier_id']);
            $earnings = floatval($_POST['earnings']);
            
            // Teslim edilmiş kontrolü
            $delivery = $deliveryModel->findById($deliveryId);
            if ($delivery['status'] === 'delivered') {
                setFlash('error', 'Teslim edilmiş siparişlerde değişiklik yapılamaz');
            } else {
                try {
                    // Eğer pending durumundaysa önce planned'e geçir, sonra ata
                    if ($delivery['status'] === 'pending') {
                        $deliveryModel->updateStatus($deliveryId, 'planned', $_SESSION['user_id'], null, false);
                    }
                    $deliveryModel->assignCourier($deliveryId, $courierId, $earnings);
                    setFlash('success', 'Teslimat kuryeye atandı');
                } catch (Exception $e) {
                    setFlash('error', $e->getMessage());
                }
            }
        }
    }
    redirect('admin/deliveries.php');
}

// Durum güncelleme AJAX endpoint
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_update_status'])) {
    header('Content-Type: application/json');
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        echo json_encode(['success' => false, 'message' => 'Güvenlik hatası']);
        exit;
    }
    
    $deliveryId = intval($_POST['delivery_id']);
    $status = $_POST['status'];
    
    // Teslim edilmiş kontrolü
    $delivery = $deliveryModel->findById($deliveryId);
    if ($delivery['status'] === 'delivered') {
        echo json_encode(['success' => false, 'message' => 'Teslim edilmiş siparişlerde durum değiştirilemez']);
        exit;
    }
    
    try {
        $deliveryModel->updateStatus($deliveryId, $status, $_SESSION['user_id']);
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// Sayfalama parametreleri
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = 25;
$offset = ($page - 1) * $perPage;

// Tüm teslimatları minutes_ago ile birlikte al
$db = Database::getInstance();

// Toplam kayıt sayısını al (pending hariç)
$totalOtherDeliveries = $db->fetchOne(
    "SELECT COUNT(*) as total
     FROM deliveries d
     WHERE d.status != 'pending'"
)['total'];

$totalPages = ceil($totalOtherDeliveries / $perPage);

// Onay bekleyen teslimatları al (pending)
$pendingDeliveries = $db->fetchAll(
    "SELECT d.*, 
            d.pickup_district,
            d.delivery_district,
            c.company_name as customer_company, u.full_name as customer_name,
            cou_u.full_name as courier_name,
            dt.name as delivery_type_name,
            dt.name as type_name,
            TIMESTAMPDIFF(MINUTE, d.created_at, NOW()) as minutes_ago,
            CASE 
                WHEN LOWER(dt.name) LIKE '%vip%' OR LOWER(dt.name) LIKE '%v.i.p%' THEN 1
                WHEN LOWER(dt.name) LIKE '%express%' THEN 2
                ELSE 3
            END as priority_order
     FROM deliveries d
     LEFT JOIN customers c ON d.customer_id = c.id
     LEFT JOIN users u ON c.user_id = u.id
     LEFT JOIN couriers cou ON d.courier_id = cou.id
     LEFT JOIN users cou_u ON cou.user_id = cou_u.id
     LEFT JOIN delivery_types dt ON d.delivery_type_id = dt.id
     WHERE d.status = 'pending'
     ORDER BY priority_order ASC, d.created_at ASC"
);

// Diğer teslimatları al (pending hariç)
$otherDeliveries = $db->fetchAll(
    "SELECT d.*, 
            d.pickup_district,
            d.delivery_district,
            c.company_name as customer_company, u.full_name as customer_name,
            cou_u.full_name as courier_name,
            dt.name as delivery_type_name,
            dt.name as type_name,
            TIMESTAMPDIFF(MINUTE, d.created_at, NOW()) as minutes_ago,
            CASE 
                WHEN d.courier_id IS NULL 
                AND d.status != 'delivered' 
                AND d.status != 'cancelled'
                AND TIMESTAMPDIFF(MINUTE, d.created_at, NOW()) >= 30 
                THEN 0 
                ELSE 1 
            END as is_urgent,
            CASE 
                WHEN LOWER(dt.name) LIKE '%vip%' OR LOWER(dt.name) LIKE '%v.i.p%' THEN 1
                WHEN LOWER(dt.name) LIKE '%express%' THEN 2
                ELSE 3
            END as priority_order,
            CASE 
                WHEN d.status = 'planned' THEN 0
                ELSE 1
            END as is_pending_assignment
     FROM deliveries d
     LEFT JOIN customers c ON d.customer_id = c.id
     LEFT JOIN users u ON c.user_id = u.id
     LEFT JOIN couriers cou ON d.courier_id = cou.id
     LEFT JOIN users cou_u ON cou.user_id = cou_u.id
     LEFT JOIN delivery_types dt ON d.delivery_type_id = dt.id
     WHERE d.status != 'pending'
     ORDER BY is_urgent ASC, is_pending_assignment ASC, priority_order ASC, d.created_at ASC
     LIMIT ? OFFSET ?",
    [$perPage, $offset]
);

// Tüm teslimatları saymak için (unassigned için)
$allDeliveries = $db->fetchAll(
    "SELECT d.*, 
            TIMESTAMPDIFF(MINUTE, d.created_at, NOW()) as minutes_ago
     FROM deliveries d"
);
$couriers = $courierModel->getAll();
$unassignedDeliveries = array_filter($allDeliveries, fn($d) => !$d['courier_id']);

$pageTitle = 'Teslimat Yönetimi';
require_once dirname(__DIR__) . '/layouts/header.php';
?>
<style>
.stats-badge span + span {
    margin-left: 4px;
}

.deliveries-list-table {
    border-collapse: separate;
    border-spacing: 0;
    table-layout: fixed;
    width: 100%;
}
.deliveries-list-table thead th,
.deliveries-list-table tbody td {
    box-sizing: border-box;
}
.deliveries-list-table thead {
    background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%) !important;
}
.deliveries-list-table {
    font-size: 0.85rem;
}
.deliveries-list-table thead th {
    font-size: 0.75rem;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    font-weight: 600;
    padding: 10px 8px;
    color: #ffffff !important;
    background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%) !important;
    background-color: #1a1a1a !important;
    border-bottom: 2px solid #3d3d3d;
    border-right: 1px solid rgba(255, 255, 255, 0.1);
    white-space: nowrap;
}
.deliveries-list-table thead th * {
    color: #ffffff !important;
}
.deliveries-list-table thead th:last-child {
    border-right: none;
}
.deliveries-list-table tbody td {
    padding: 10px 8px;
    vertical-align: middle;
    border-bottom: 1px solid #e2e8f0;
    border-right: 1px solid #e2e8f0;
    background-color: #ffffff;
    font-size: 0.85rem;
    box-sizing: border-box;
}
.deliveries-list-table tbody td:last-child {
    border-right: none;
}
.deliveries-list-table thead th {
    box-sizing: border-box;
}
.deliveries-list-table tbody tr:last-child td {
    border-bottom: none;
}
.deliveries-list-table tbody tr:hover td {
    background-color: #f8fafc;
}
.deliveries-list-table tbody tr:hover {
    background-color: transparent;
}
.customer-avatar-small {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #475569;
    font-size: 0.8rem;
    flex-shrink: 0;
    border: 1px solid #e2e8f0;
}
.deliveries-list-table .status-select {
    font-size: 0.75rem;
    padding: 4px 8px;
    border-radius: 5px;
    border: 1px solid #d1d5db;
    background: #ffffff;
    transition: all 0.2s;
    width: 100%;
    max-width: 120px;
}
.deliveries-list-table .status-select:hover {
    border-color: #9ca3af;
    box-shadow: 0 2px 4px rgba(0,0,0,0.05);
}
.deliveries-list-table .btn-sm {
    padding: 4px 10px;
    font-size: 0.75rem;
    border-radius: 5px;
    font-weight: 500;
    transition: all 0.2s;
    border-width: 1px;
    white-space: nowrap;
}
.deliveries-list-table .btn-sm:hover {
    transform: translateY(-1px);
    box-shadow: 0 2px 6px rgba(0,0,0,0.1);
}
.deliveries-list-table .btn-primary {
    background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
    border-color: #1a1a1a;
    color: #ffffff;
}
.deliveries-list-table .btn-primary:hover {
    background: linear-gradient(135deg, #2d2d2d 0%, #1a1a1a 100%);
    border-color: #2d2d2d;
    color: #ffffff;
}
.deliveries-list-table .btn-outline-primary {
    border-color: #1a1a1a;
    color: #1a1a1a;
}
.deliveries-list-table .btn-outline-primary:hover {
    background: #1a1a1a;
    border-color: #1a1a1a;
    color: #ffffff;
}
.deliveries-list-table .btn-outline-danger {
    border-color: #dc3545;
    color: #dc3545;
}
.deliveries-list-table .btn-outline-danger:hover {
    background: #dc3545;
    border-color: #dc3545;
    color: #ffffff;
}
.deliveries-list-table .badge {
    padding: 4px 8px;
    font-size: 0.7rem;
    font-weight: 500;
    border-radius: 5px;
    white-space: nowrap;
}
.deliveries-list-table td .badge {
    font-size: 0.6rem !important;
    padding: 3px 7px;
    line-height: 1.3;
}
.deliveries-list-table td .badge.bg-success,
.deliveries-list-table td .badge.bg-info,
.deliveries-list-table td .badge.bg-warning,
.deliveries-list-table td .badge.bg-primary,
.deliveries-list-table td .badge.bg-danger,
.deliveries-list-table td .badge.bg-secondary {
    font-size: 0.6rem !important;
}
.deliveries-list-table .fw-semibold {
    color: #1e293b;
    font-weight: 600;
}
.deliveries-list-table .text-muted {
    color: #64748b !important;
    font-size: 0.85rem;
}
.deliveries-list-table .urgent-row td {
    background-color: #fff5f5 !important;
    font-weight: 600;
}
.deliveries-list-table .urgent-row:hover td {
    background-color: #ffe5e5 !important;
}
.deliveries-list-table .delivery-list-item[data-status="planned"] td {
    background-color: #fff5f5 !important;
}
.deliveries-list-table .delivery-list-item[data-status="planned"]:hover td {
    background-color: #ffe5e5 !important;
}
.deliveries-list-table .empty-row td {
    padding: 40px 20px;
    text-align: center;
    color: #94a3b8;
    font-size: 0.9rem;
    border: none;
}
.deliveries-list-table .empty-row td i {
    font-size: 2rem;
    margin-bottom: 10px;
    display: block;
    opacity: 0.5;
}
@keyframes pulse {
    0%, 100% {
        opacity: 1;
    }
    50% {
        opacity: 0.7;
    }
}
@media (max-width: 768px) {
    .deliveries-list-table thead th {
        font-size: 0.7rem;
        padding: 10px 8px;
    }
    .deliveries-list-table tbody td {
        padding: 12px 8px;
        font-size: 0.85rem;
    }
    .deliveries-list-table .btn-sm {
        padding: 5px 8px;
        font-size: 0.75rem;
    }
    .deliveries-list-table .status-select {
        min-width: 100px !important;
        font-size: 0.75rem;
    }
    .customer-avatar-small {
        width: 32px;
        height: 32px;
        font-size: 0.8rem;
    }
}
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
<meta name="csrf-token" content="<?= csrf_token() ?>">

<!-- Page Header -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card page-header-card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-3">
                <h5 class="mb-0"><i class="fas fa-list me-2"></i> Tüm Teslimatlar</h5>
                <div class="d-flex align-items-center gap-3 flex-wrap">
                    <span class="stats-badge primary">
                        <i class="fas fa-box me-2"></i> <span id="total-count"><?= count($pendingDeliveries) + count($otherDeliveries) ?></span><span> Teslimat</span>
                    </span>
                    <span class="stats-badge warning">
                        <i class="fas fa-clock me-2"></i> <span><?= count($unassignedDeliveries) ?></span><span> Atanmamış</span>
                    </span>
                    <a href="<?= url('admin/new-delivery.php') ?>" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Yeni Teslimat
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Filtreler -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label for="filter_status" class="form-label small fw-semibold">Durum</label>
                        <select class="form-select form-select-sm" id="filter_status" onchange="filterDeliveries()">
                            <option value="">Tüm Durumlar</option>
                            <option value="pending">Onay Bekliyor</option>
                            <option value="planned">Atama Bekliyor</option>
                            <option value="assigned">Atandı</option>
                            <option value="on_way_pickup">Göndericiye Gidiyorum</option>
                            <option value="on_way_delivery">Alıcıya Gidiyorum</option>
                            <option value="delivered">Teslim Edildi</option>
                            <option value="cancelled">İptal Edildi</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="filter_courier" class="form-label small fw-semibold">Kurye</label>
                        <select class="form-select form-select-sm" id="filter_courier" onchange="filterDeliveries()">
                            <option value="">Tüm Kuryeler</option>
                            <option value="unassigned">Atanmamış</option>
                            <?php foreach ($couriers as $courier): ?>
                                <option value="<?= $courier['id'] ?>"><?= e($courier['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="filter_district" class="form-label small fw-semibold">İlçe</label>
                        <select class="form-select form-select-sm" id="filter_district" onchange="filterDeliveries()">
                            <option value="">Tüm İlçeler</option>
                            <?php 
                            $allDistricts = array_merge(
                                array_column(array_merge($pendingDeliveries, $otherDeliveries), 'pickup_district'),
                                array_column(array_merge($pendingDeliveries, $otherDeliveries), 'delivery_district')
                            );
                            $districts = array_unique(array_filter($allDistricts));
                            sort($districts);
                            foreach ($districts as $district): 
                                if (empty($district)) continue;
                            ?>
                                <option value="<?= e($district) ?>"><?= e($district) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button class="btn btn-sm btn-outline-secondary w-100" onclick="clearFilters()">
                            <i class="fas fa-times"></i> Filtreleri Temizle
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Teslimat Listesi -->
<div class="card" style="border-radius: 12px; overflow: hidden; box-shadow: 0 2px 12px rgba(0,0,0,0.08);">
    <div class="card-body p-4">
        <div class="table-responsive">
            <!-- Onay Bekleyen Teslimatlar -->
            <?php if (!empty($pendingDeliveries)): ?>
            <div class="mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0">
                        <i class="fas fa-clock text-warning me-2"></i>
                        Onay Bekleyen Teslimatlar 
                        <span class="badge bg-warning"><?= count($pendingDeliveries) ?></span>
                    </h5>
                </div>
                <table class="table align-middle mb-0 deliveries-list-table">
                    <thead>
                        <tr>
                            <th style="width: 4%;">#</th>
                            <th style="width: 15%;">Müşteri</th>
                            <th style="width: 9%;">Tür</th>
                            <th style="width: 9%;">Alış İlçe</th>
                            <th style="width: 9%;">Varış İlçe</th>
                            <th style="width: 7%;">Ücret</th>
                            <th style="width: 10%;">Kurye</th>
                            <th style="width: 8%;">Durum</th>
                            <th style="width: 10%;">Tarih</th>
                            <th style="width: 13%;" class="text-end">İşlem</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingDeliveries as $index => $delivery): ?>
                        <tr class="delivery-list-item" data-status="<?= $delivery['status'] ?>">
                            <td class="fw-bold text-dark" style="font-size: 0.85rem;">
                                #<?= $delivery['id'] ?>
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="customer-avatar-small">
                                        <i class="fas fa-user"></i>
                                    </div>
                                    <div style="min-width: 0;">
                                        <div class="fw-semibold text-dark" style="font-size: 0.85rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?= e($delivery['customer_name']) ?></div>
                                        <?php if ($delivery['customer_company']): ?>
                                            <small class="text-muted d-block" style="font-size: 0.75rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?= e($delivery['customer_company']) ?></small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php 
                                $typeName = $delivery['delivery_type_name'] ?? $delivery['type_name'] ?? 'Standart';
                                $isVip = stripos($typeName, 'vip') !== false || stripos($typeName, 'v.i.p') !== false;
                                $isExpress = stripos($typeName, 'express') !== false;
                                
                                if ($isVip) {
                                    $typeBg = 'linear-gradient(135deg, #dc3545 0%, #c82333 100%)';
                                    $typeColor = '#ffffff';
                                    $typeShadow = '0 0 8px rgba(220, 53, 69, 0.4)';
                                } elseif ($isExpress) {
                                    $typeBg = 'linear-gradient(135deg, #ff9800 0%, #f57c00 100%)';
                                    $typeColor = '#ffffff';
                                    $typeShadow = '0 0 8px rgba(255, 152, 0, 0.4)';
                                } else {
                                    $typeBg = 'linear-gradient(135deg, #64748b 0%, #475569 100%)';
                                    $typeColor = '#ffffff';
                                    $typeShadow = 'none';
                                }
                                ?>
                                <span class="badge" style="font-size: 0.6rem; padding: 3px 7px; font-weight: 600; background: <?= $typeBg ?> !important; color: <?= $typeColor ?> !important; box-shadow: <?= $typeShadow ?>; border: none;">
                                    <?= e($typeName) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge bg-secondary" style="white-space: nowrap;">
                                    <?= e($delivery['pickup_district'] ?? '-') ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge bg-secondary" style="white-space: nowrap;">
                                    <?= e($delivery['delivery_district'] ?? '-') ?>
                                </span>
                            </td>
                            <td class="fw-semibold text-dark" style="white-space: nowrap;">
                                <?= formatMoney($delivery['delivery_fee']) ?>
                            </td>
                            <td style="white-space: nowrap;">
                                <span class="text-warning fw-semibold" style="font-size: 0.8rem;">
                                    Atanmamış
                                </span>
                            </td>
                            <td style="font-size: 0.6rem;"><?= statusBadge($delivery['status']) ?></td>
                            <td style="white-space: nowrap;">
                                <small class="text-muted" style="font-size: 0.75rem;">
                                    <?= formatDate($delivery['created_at'], 'd.m.Y H:i') ?>
                                </small>
                            </td>
                            <td class="text-end" style="white-space: nowrap;">
                                <div class="d-flex gap-1 justify-content-end align-items-center flex-nowrap">
                                    <button type="button" class="btn btn-sm btn-success" 
                                            onclick="showApproveModal(<?= $delivery['id'] ?>, '<?= e($delivery['delivery_district']) ?>', <?= $delivery['delivery_fee'] ?>)"
                                            style="padding: 4px 8px; min-width: 32px;"
                                            title="Onayla">
                                        <i class="fas fa-check"></i>
                                    </button>
                                    <a href="<?= url('admin/delivery-detail.php?id=' . $delivery['id']) ?>" 
                                       class="btn btn-sm btn-outline-primary"
                                       style="padding: 4px 8px; min-width: 32px;"
                                       title="Detay Görüntüle">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Diğer Teslimatlar -->
            <div>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0">
                        <i class="fas fa-list text-primary me-2"></i>
                        Diğer Teslimatlar
                    </h5>
                </div>
                <table class="table align-middle mb-0 deliveries-list-table">
                <thead>
                    <tr>
                        <th style="width: 4%;">#</th>
                        <th style="width: 15%;">Müşteri</th>
                        <th style="width: 9%;">Tür</th>
                        <th style="width: 9%;">Alış İlçe</th>
                        <th style="width: 9%;">Varış İlçe</th>
                        <th style="width: 7%;">Ücret</th>
                        <th style="width: 10%;">Kurye</th>
                        <th style="width: 8%;">Durum</th>
                        <th style="width: 10%;">Tarih</th>
                        <th style="width: 13%;" class="text-end">İşlem</th>
                    </tr>
                </thead>
                <tbody id="deliveries-list">
                    <?php foreach ($otherDeliveries as $index => $delivery): ?>
                        <?php 
                        $isUrgent = !$delivery['courier_id'] && ($delivery['minutes_ago'] ?? 0) >= 30;
                        ?>
                    <tr class="delivery-list-item <?= $isUrgent ? 'urgent-row' : '' ?>" 
                        data-status="<?= $delivery['status'] ?>" 
                        data-courier-id="<?= $delivery['courier_id'] ?? 'unassigned' ?>"
                        data-district="<?= e($delivery['delivery_district'] ?? '') ?>"
                        data-pickup-district="<?= e($delivery['pickup_district'] ?? '') ?>">
                        <td class="fw-bold text-dark" style="font-size: 0.85rem;">
                            <?php if ($isUrgent): ?>
                                <span class="badge bg-danger me-1" style="font-size: 0.65rem; padding: 3px 8px; font-weight: 700; letter-spacing: 0.5px; animation: pulse 2s infinite;">ACİL</span>
                            <?php endif; ?>
                            #<?= $delivery['id'] ?>
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="customer-avatar-small">
                                    <i class="fas fa-user"></i>
                                </div>
                                <div style="min-width: 0;">
                                    <div class="fw-semibold text-dark" style="font-size: 0.85rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?= e($delivery['customer_name']) ?></div>
                                    <?php if ($delivery['customer_company']): ?>
                                        <small class="text-muted d-block" style="font-size: 0.75rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?= e($delivery['customer_company']) ?></small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td>
                            <?php 
                            $typeName = $delivery['delivery_type_name'] ?? $delivery['type_name'] ?? 'Standart';
                            $isVip = stripos($typeName, 'vip') !== false || stripos($typeName, 'v.i.p') !== false;
                            $isExpress = stripos($typeName, 'express') !== false;
                            
                            // Her tür için farklı renk
                            if ($isVip) {
                                $typeBg = 'linear-gradient(135deg, #dc3545 0%, #c82333 100%)';
                                $typeColor = '#ffffff';
                                $typeShadow = '0 0 8px rgba(220, 53, 69, 0.4)';
                            } elseif ($isExpress) {
                                $typeBg = 'linear-gradient(135deg, #ff9800 0%, #f57c00 100%)';
                                $typeColor = '#ffffff';
                                $typeShadow = '0 0 8px rgba(255, 152, 0, 0.4)';
                            } else {
                                $typeBg = 'linear-gradient(135deg, #64748b 0%, #475569 100%)';
                                $typeColor = '#ffffff';
                                $typeShadow = 'none';
                            }
                            ?>
                            <span class="badge" style="font-size: 0.6rem; padding: 3px 7px; font-weight: 600; background: <?= $typeBg ?> !important; color: <?= $typeColor ?> !important; box-shadow: <?= $typeShadow ?>; border: none;">
                                <?= e($typeName) ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge bg-secondary" style="white-space: nowrap;">
                                <?= e($delivery['pickup_district'] ?? '-') ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge bg-secondary" style="white-space: nowrap;">
                                <?= e($delivery['delivery_district'] ?? '-') ?>
                            </span>
                        </td>
                        <td class="fw-semibold text-dark" style="white-space: nowrap;">
                            <?= formatMoney($delivery['delivery_fee']) ?>
                        </td>
                        <td style="white-space: nowrap;">
                            <?php if ($delivery['courier_name']): ?>
                                <span class="text-success fw-semibold" style="font-size: 0.8rem;">
                                    <?= e($delivery['courier_name']) ?>
                                </span>
                            <?php else: ?>
                                <span class="text-warning fw-semibold" style="font-size: 0.8rem;">
                                    Atanmamış
                                </span>
                            <?php endif; ?>
                        </td>
                        <td style="font-size: 0.6rem;"><?= statusBadge($delivery['status']) ?></td>
                        <td style="white-space: nowrap;">
                            <small class="text-muted" style="font-size: 0.75rem;">
                                <?= formatDate($delivery['created_at'], 'd.m.Y H:i') ?>
                            </small>
                        </td>
                        <td class="text-end" style="white-space: nowrap;">
                            <div class="d-flex gap-1 justify-content-end align-items-center flex-nowrap">
                                <?php if ($delivery['status'] === 'delivered'): ?>
                                    <span class="badge bg-success" style="font-size: 0.6rem !important; padding: 3px 7px;">
                                        Teslim
                                    </span>
                                <?php elseif ($delivery['status'] === 'pending'): ?>
                                    <button type="button" class="btn btn-sm btn-success" 
                                            onclick="showApproveModal(<?= $delivery['id'] ?>, '<?= e($delivery['delivery_district']) ?>', <?= $delivery['delivery_fee'] ?>)"
                                            style="padding: 4px 8px; min-width: 32px;"
                                            title="Onayla">
                                        <i class="fas fa-check"></i>
                                    </button>
                                <?php elseif (!$delivery['courier_id']): ?>
                                    <button class="btn btn-sm btn-primary" 
                                            onclick="showAssignModal(<?= $delivery['id'] ?>, '<?= e($delivery['delivery_district']) ?>', <?= $delivery['delivery_fee'] ?>)"
                                            style="padding: 4px 8px; min-width: 32px;">
                                        <i class="fas fa-user-plus"></i>
                                    </button>
                                <?php else: ?>
                                    <select class="form-select form-select-sm status-select"
                                            onchange="updateDeliveryStatus(<?= $delivery['id'] ?>, this.value)"
                                            style="min-width: 100px;">
                                        <option value="assigned" <?= $delivery['status'] === 'assigned' ? 'selected' : '' ?>>Atandı</option>
                                        <option value="on_way_pickup" <?= $delivery['status'] === 'on_way_pickup' ? 'selected' : '' ?>>Göndericiye</option>
                                        <option value="on_way_delivery" <?= $delivery['status'] === 'on_way_delivery' ? 'selected' : '' ?>>Alıcıya</option>
                                        <option value="delivered" <?= $delivery['status'] === 'delivered' ? 'selected' : '' ?>>Teslim</option>
                                    </select>
                                    <button class="btn btn-sm btn-outline-danger" 
                                            onclick="unassignDelivery(<?= $delivery['id'] ?>)" 
                                            title="Kuryeden Geri Al"
                                            style="padding: 4px 8px; min-width: 32px;">
                                        <i class="fas fa-user-minus"></i>
                                    </button>
                                <?php endif; ?>
                                <a href="<?= url('admin/delivery-detail.php?id=' . $delivery['id']) ?>" 
                                   class="btn btn-sm btn-outline-primary"
                                   style="padding: 4px 8px; min-width: 32px;"
                                   title="Detay Görüntüle">
                                    <i class="fas fa-eye"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($otherDeliveries)): ?>
                    <tr class="empty-row">
                        <td colspan="10" class="text-center py-4">
                            <i class="fas fa-inbox fa-2x text-muted mb-2"></i>
                            <p class="text-muted mb-0">Henüz teslimat bulunmuyor</p>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
            </div>
            
            <!-- Pagination -->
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
            <div class="text-center mt-3 text-muted" style="font-size: 0.85rem;">
                Sayfa <?= $page ?> / <?= $totalPages ?> (Toplam <?= $totalOtherDeliveries ?> teslimat<?= !empty($pendingDeliveries) ? ' + ' . count($pendingDeliveries) . ' onay bekliyor' : '' ?>)
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Onaylama Modal -->
<div class="modal fade" id="approveModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Teslimat Onayla</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Teslimat Bilgisi</label>
                    <p class="form-control-plaintext" id="approve_delivery_info"></p>
                </div>
                <div class="d-grid gap-2">
                    <button type="button" class="btn btn-primary btn-lg" onclick="approveToPool()">
                        <i class="fas fa-layer-group me-2"></i>
                        Havuza Ata
                    </button>
                    <button type="button" class="btn btn-success btn-lg" onclick="showCourierSelection()">
                        <i class="fas fa-user-plus me-2"></i>
                        Kuryeye Ata
                    </button>
                </div>
                
                <!-- Kurye Seçimi (Başlangıçta gizli) -->
                <div id="courier-selection" style="display: none; margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid #dee2e6;">
                    <form method="POST" id="approveAssignForm">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="assign">
                        <input type="hidden" name="delivery_id" id="approve_assign_delivery_id">
                        <div class="mb-3">
                            <label for="approve_courier_id" class="form-label">Kurye Seçiniz</label>
                            <select class="form-select" id="approve_courier_id" name="courier_id" required>
                                <option value="">Seçiniz...</option>
                                <?php foreach ($couriers as $courier): ?>
                                    <option value="<?= $courier['id'] ?>"><?= e($courier['full_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="approve_earnings" class="form-label">Kurye Kazancı (₺)</label>
                            <input type="number" class="form-control" id="approve_earnings" name="earnings" 
                                   step="0.01" min="0" required>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-secondary" onclick="hideCourierSelection()">İptal</button>
                            <button type="submit" class="btn btn-success">Kuryeye Ata</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Atama Modal -->
<div class="modal fade" id="assignModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Teslimat Ata</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="assignForm">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="assign">
                <input type="hidden" name="delivery_id" id="assign_delivery_id">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Teslimat Bilgisi</label>
                        <p class="form-control-plaintext" id="assign_delivery_info"></p>
                    </div>
                    <div class="mb-3">
                        <label for="assign_courier_id" class="form-label">Kurye</label>
                        <select class="form-select" id="assign_courier_id" name="courier_id" required>
                            <option value="">Seçiniz...</option>
                            <?php foreach ($couriers as $courier): ?>
                                <option value="<?= $courier['id'] ?>"><?= e($courier['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="assign_earnings" class="form-label">Kurye Kazancı (₺)</label>
                        <input type="number" class="form-control" id="assign_earnings" name="earnings" 
                               step="0.01" min="0" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-primary">Ata</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let currentApproveDeliveryId = null;
let currentApproveDeliveryFee = null;

function showApproveModal(deliveryId, district, fee) {
    currentApproveDeliveryId = deliveryId;
    currentApproveDeliveryFee = fee;
    document.getElementById('approve_delivery_info').textContent = district + ' - ' + fee.toFixed(2) + ' ₺';
    document.getElementById('approve_assign_delivery_id').value = deliveryId;
    document.getElementById('courier-selection').style.display = 'none';
    
    // Select2'yi temizle
    if ($('#approve_courier_id').hasClass('select2-hidden-accessible')) {
        $('#approve_courier_id').select2('destroy');
        $('#approve_courier_id').val('').trigger('change');
    }
    
    const modal = new bootstrap.Modal(document.getElementById('approveModal'));
    modal.show();
    
    // Modal kapatıldığında Select2'yi temizle
    $('#approveModal').on('hidden.bs.modal', function() {
        if ($('#approve_courier_id').hasClass('select2-hidden-accessible')) {
            $('#approve_courier_id').select2('destroy');
            $('#approve_courier_id').val('').trigger('change');
        }
        document.getElementById('courier-selection').style.display = 'none';
    });
}

function approveToPool() {
    if (!confirm('Bu teslimatı onaylayıp havuza eklemek istediğinize emin misiniz?')) {
        return;
    }
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="approve_delivery">
        <input type="hidden" name="delivery_id" value="${currentApproveDeliveryId}">
    `;
    document.body.appendChild(form);
    form.submit();
}

function showCourierSelection() {
    document.getElementById('courier-selection').style.display = 'block';
    document.getElementById('approve_earnings').value = (currentApproveDeliveryFee * 0.7).toFixed(2);
    // Select2'yi başlat (kısa bir gecikme ile modal render'ı tamamlansın)
    setTimeout(function() {
        if (!$('#approve_courier_id').hasClass('select2-hidden-accessible')) {
            $('#approve_courier_id').select2({
                theme: 'bootstrap-5',
                placeholder: 'Kurye seçiniz...',
                allowClear: true,
                dropdownParent: $('#approveModal'),
                language: {
                    noResults: function() {
                        return "Kurye bulunamadı";
                    },
                    searching: function() {
                        return "Aranıyor...";
                    }
                }
            });
        }
    }, 100);
}

function hideCourierSelection() {
    document.getElementById('courier-selection').style.display = 'none';
    // Select2'yi temizle
    if ($('#approve_courier_id').hasClass('select2-hidden-accessible')) {
        $('#approve_courier_id').select2('destroy');
        $('#approve_courier_id').val('').trigger('change');
    }
}

function showAssignModal(deliveryId, district, fee) {
    document.getElementById('assign_delivery_id').value = deliveryId;
    document.getElementById('assign_delivery_info').textContent = district + ' - ' + fee.toFixed(2) + ' ₺';
    document.getElementById('assign_earnings').value = (fee * 0.7).toFixed(2);
    
    const modal = new bootstrap.Modal(document.getElementById('assignModal'));
    modal.show();
    
    // Select2'yi başlat (modal açıldıktan sonra)
    $('#assignModal').on('shown.bs.modal', function() {
        if ($('#assign_courier_id').hasClass('select2-hidden-accessible')) {
            $('#assign_courier_id').select2('destroy');
        }
        $('#assign_courier_id').select2({
            theme: 'bootstrap-5',
            placeholder: 'Kurye seçiniz...',
            allowClear: true,
            dropdownParent: $('#assignModal'),
            language: {
                noResults: function() {
                    return "Kurye bulunamadı";
                },
                searching: function() {
                    return "Aranıyor...";
                }
            }
        });
    });
    
    // Modal kapatıldığında Select2'yi temizle
    $('#assignModal').on('hidden.bs.modal', function() {
        if ($('#assign_courier_id').hasClass('select2-hidden-accessible')) {
            $('#assign_courier_id').select2('destroy');
            $('#assign_courier_id').val('').trigger('change');
        }
    });
}

function unassignDelivery(deliveryId) {
    if (!confirm('Teslimatı kuryeden geri almak istediğinize emin misiniz?')) {
        return;
    }
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="unassign">
        <input type="hidden" name="delivery_id" value="${deliveryId}">
    `;
    document.body.appendChild(form);
    form.submit();
}

function updateDeliveryStatus(deliveryId, status) {
    const formData = new FormData();
    formData.append('ajax_update_status', '1');
    formData.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);
    formData.append('delivery_id', deliveryId);
    formData.append('status', status);
    
    const currentPage = new URLSearchParams(window.location.search).get('page') || '1';
    
    fetch('<?= url("admin/deliveries.php") ?>?page=' + currentPage, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Sayfayı yenile
            location.reload();
        } else {
            alert('Hata: ' + (data.message || 'Durum güncellenemedi'));
        }
    });
}

// Filtreleme fonksiyonu - Client-side filtreleme (sayfalama ile uyumlu değil, sayfa yenilenmeli)
function filterDeliveries() {
    // Filtreleme yapıldığında sayfa numarasını sıfırla ve sayfayı yenile
    const statusFilter = document.getElementById('filter_status').value;
    const courierFilter = document.getElementById('filter_courier').value;
    const districtFilter = document.getElementById('filter_district').value;
    
    const urlParams = new URLSearchParams();
    if (statusFilter) urlParams.set('status', statusFilter);
    if (courierFilter) urlParams.set('courier', courierFilter);
    if (districtFilter) urlParams.set('district', districtFilter);
    // Sayfa numarasını sıfırla
    urlParams.set('page', '1');
    
    window.location.href = window.location.pathname + '?' + urlParams.toString();
    return;
    
    // Aşağıdaki kod client-side filtreleme için (şu an kullanılmıyor)
    const rows = document.querySelectorAll('.delivery-list-item');
    let visibleCount = 0;
    
    rows.forEach(row => {
        let show = true;
        
        if (statusFilter && row.dataset.status !== statusFilter) {
            show = false;
        }
        
        if (courierFilter) {
            if (courierFilter === 'unassigned' && row.dataset.courierId !== 'unassigned') {
                show = false;
            } else if (courierFilter !== 'unassigned' && row.dataset.courierId !== courierFilter) {
                show = false;
            }
        }
        
        if (districtFilter) {
            const matchesDelivery = row.dataset.district === districtFilter;
            const matchesPickup = row.dataset.pickupDistrict === districtFilter;
            if (!matchesDelivery && !matchesPickup) {
                show = false;
            }
        }
        
        if (show) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });
    
    // Sonuç sayısını göster (opsiyonel)
    const tbody = document.getElementById('deliveries-list');
    if (tbody) {
        const emptyRow = tbody.querySelector('.empty-row');
        if (emptyRow) emptyRow.remove();
        
        if (visibleCount === 0) {
            const empty = document.createElement('tr');
            empty.className = 'empty-row';
            empty.innerHTML = '<td colspan="10"><i class="fas fa-inbox"></i><div class="mt-2">Filtreye uygun teslimat bulunamadı</div></td>';
            tbody.appendChild(empty);
        }
        
        // Toplam sayıyı güncelle
        const totalCountEl = document.getElementById('total-count');
        if (totalCountEl) {
            totalCountEl.textContent = visibleCount;
        }
    }
}

function clearFilters() {
    document.getElementById('filter_status').value = '';
    document.getElementById('filter_courier').value = '';
    document.getElementById('filter_district').value = '';
    filterDeliveries();
}
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
