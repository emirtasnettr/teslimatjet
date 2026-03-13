<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../config/config.php';
}

AuthMiddleware::check();

$db = Database::getInstance();
$courierModel = new Courier();
$pageTitle = 'Canlı Operasyon';

require_once dirname(__DIR__) . '/views/layouts/header.php';

if (hasRole('admin') || hasRole('operation_manager') || hasRole('operation_specialist')):
    // POST İşlemleri
    $deliveryModel = new Delivery();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
            setFlash('error', 'Güvenlik hatası');
        } else {
            if ($_POST['action'] === 'approve_delivery') {
                $deliveryId = intval($_POST['delivery_id']);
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
            } elseif ($_POST['action'] === 'assign') {
                $deliveryId = intval($_POST['delivery_id']);
                $courierId = intval($_POST['courier_id']);
                $earnings = floatval($_POST['earnings']);
                $delivery = $deliveryModel->findById($deliveryId);
                if ($delivery['status'] === 'delivered') {
                    setFlash('error', 'Teslim edilmiş siparişlerde değişiklik yapılamaz');
                } else {
                    try {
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
            }
        }
        redirect('dashboard.php');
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
    
    // Admin Dashboard - İstatistikler
    $totalDeliveries = $db->fetchOne("SELECT COUNT(*) as count FROM deliveries")['count'];
    $pendingCount = $db->fetchOne("SELECT COUNT(*) as count FROM deliveries WHERE status = 'pending'")['count'];
    $pendingDeliveries = $db->fetchOne("SELECT COUNT(*) as count FROM deliveries WHERE status = 'planned'")['count'];
    $inProgressCount = $db->fetchOne("SELECT COUNT(*) as count FROM deliveries WHERE status IN ('assigned', 'on_way_pickup', 'on_way_delivery')")['count'];
    $deliveredCount = $db->fetchOne("SELECT COUNT(*) as count FROM deliveries WHERE status = 'delivered'")['count'];
    
    // Finansal istatistikler
    $totalRevenue = $db->fetchOne("SELECT COALESCE(SUM(delivery_fee), 0) as total FROM deliveries WHERE status = 'delivered'")['total'];
    $totalExpense = $db->fetchOne("SELECT COALESCE(SUM(courier_earnings), 0) as total FROM deliveries WHERE status = 'delivered' AND courier_earnings IS NOT NULL")['total'];
    $netProfit = $totalRevenue - $totalExpense;
    
    // Sayfalama parametreleri
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $perPage = 25;
    $offset = ($page - 1) * $perPage;
    
    // Onay bekleyen teslimatları al (pending)
    $pendingDeliveriesList = $db->fetchAll(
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
    
    // Toplam kayıt sayısını al (pending ve delivered hariç)
    $totalOtherDeliveries = $db->fetchOne(
        "SELECT COUNT(*) as total
         FROM deliveries d
         WHERE d.status != 'delivered' AND d.status != 'pending'"
    )['total'];
    
    $totalPages = ceil($totalOtherDeliveries / $perPage);
    
    // Diğer teslimatları al (pending ve delivered hariç)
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
         WHERE d.status != 'delivered' AND d.status != 'pending'
         ORDER BY is_urgent ASC, is_pending_assignment ASC, priority_order ASC, d.created_at ASC
         LIMIT ? OFFSET ?",
        [$perPage, $offset]
    );
    
    $courierModel = new Courier();
    $couriers = $courierModel->getAll();
?>
    <!-- Admin Dashboard Header -->
    <div class="admin-dashboard-header">
        <div class="admin-welcome">
            <div class="admin-welcome-icon">
                <i class="fas fa-chart-line"></i>
            </div>
            <div class="admin-welcome-text">
                <h1>Canlı Operasyon</h1>
                <p>Teslimat ve kurye yönetim merkezi</p>
            </div>
        </div>
        <div class="admin-quick-actions">
            <a href="<?= url('admin/new-delivery.php') ?>" class="admin-action-btn">
                <i class="fas fa-plus"></i> Yeni Teslimat
            </a>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="admin-stats-row" style="display: flex !important; flex-wrap: nowrap !important; gap: 10px;">
        <div class="adm-card adm-total" style="flex: 1 1 0% !important; min-width: 0;">
            <div class="adm-card-inner">
                <div class="adm-icon"><i class="fas fa-box"></i></div>
                <div class="adm-info">
                    <h3><?= $totalDeliveries ?></h3>
                    <p>Toplam Teslimat</p>
                </div>
            </div>
        </div>
        <div class="adm-card adm-pending" style="flex: 1 1 0% !important; min-width: 0;">
            <div class="adm-card-inner">
                <div class="adm-icon"><i class="fas fa-hourglass-half"></i></div>
                <div class="adm-info">
                    <h3><?= $pendingDeliveries ?></h3>
                    <p>Atama Bekleyen</p>
                </div>
            </div>
        </div>
        <?php if ($pendingCount > 0): ?>
        <div class="adm-card" style="flex: 1 1 0% !important; min-width: 0; background: linear-gradient(135deg, #ff9800 0%, #f57c00 100%);">
            <div class="adm-card-inner">
                <div class="adm-icon"><i class="fas fa-clock"></i></div>
                <div class="adm-info">
                    <h3><?= $pendingCount ?></h3>
                    <p>Onay Bekleyen</p>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <div class="adm-card adm-active" style="flex: 1 1 0% !important; min-width: 0;">
            <div class="adm-card-inner">
                <div class="adm-icon"><i class="fas fa-motorcycle"></i></div>
                <div class="adm-info">
                    <h3><?= $inProgressCount ?></h3>
                    <p>Yolda</p>
                </div>
            </div>
        </div>
        <div class="adm-card adm-done" style="flex: 1 1 0% !important; min-width: 0;">
            <div class="adm-card-inner">
                <div class="adm-icon"><i class="fas fa-check"></i></div>
                <div class="adm-info">
                    <h3><?= $deliveredCount ?></h3>
                    <p>Teslim Edilen</p>
                </div>
            </div>
        </div>
        <div class="adm-card adm-revenue" style="flex: 1 1 0% !important; min-width: 0;">
            <div class="adm-card-inner">
                <div class="adm-icon"><i class="fas fa-money-bill-wave"></i></div>
                <div class="adm-info">
                    <h3><?= formatMoney($totalRevenue) ?></h3>
                    <p>Toplam Kazanç</p>
                </div>
            </div>
        </div>
        <div class="adm-card adm-expense" style="flex: 1 1 0% !important; min-width: 0;">
            <div class="adm-card-inner">
                <div class="adm-icon"><i class="fas fa-arrow-down"></i></div>
                <div class="adm-info">
                    <h3><?= formatMoney($totalExpense) ?></h3>
                    <p>Toplam Gider</p>
                </div>
            </div>
        </div>
        <div class="adm-card adm-profit" style="flex: 1 1 0% !important; min-width: 0;">
            <div class="adm-card-inner">
                <div class="adm-icon"><i class="fas fa-chart-line"></i></div>
                <div class="adm-info">
                    <h3><?= formatMoney($netProfit) ?></h3>
                    <p>Net Kar</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Teslimat Listesi -->
    <div class="row">
        <div class="col-12">
            <div class="card" style="border-radius: 12px; overflow: hidden; box-shadow: 0 2px 12px rgba(0,0,0,0.08);">
                <div class="card-body p-4">
                    <!-- Onay Bekleyen Teslimatlar -->
                    <?php if (!empty($pendingDeliveriesList)): ?>
                    <div class="mb-5">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="mb-0">
                                <i class="fas fa-clock text-warning me-2"></i>
                                Onay Bekleyen Teslimatlar 
                                <span class="badge bg-warning"><?= count($pendingDeliveriesList) ?></span>
                            </h5>
                        </div>
                        <div class="table-responsive">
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
                                <?php foreach ($pendingDeliveriesList as $delivery): ?>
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
                        <div class="table-responsive">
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
                                <?php if (empty($otherDeliveries)): ?>
                                    <tr>
                                        <td colspan="10" class="text-center py-4 text-muted">
                                            <i class="fas fa-inbox"></i> Henüz teslimat bulunmamaktadır.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($otherDeliveries as $index => $delivery): ?>
                                        <?php 
                                        $isUrgent = !$delivery['courier_id'] && ($delivery['minutes_ago'] ?? 0) >= 30;
                                        ?>
                                    <tr class="delivery-list-item <?= $isUrgent ? 'urgent-row' : '' ?> <?= $delivery['status'] === 'planned' ? 'planned-row' : '' ?>" 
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
                                Sayfa <?= $page ?> / <?= $totalPages ?> (Toplam <?= $totalOtherDeliveries ?> teslimat<?= !empty($pendingDeliveriesList) ? ' + ' . count($pendingDeliveriesList) . ' onay bekliyor' : '' ?>)
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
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
        formData.append('csrf_token', '<?= csrf_token() ?>');
        formData.append('delivery_id', deliveryId);
        formData.append('status', status);
        
        fetch('<?= url("dashboard.php") ?>', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert('Hata: ' + (data.message || 'Durum güncellenemedi'));
            }
        });
    }
    </script>
    
    <style>
    .deliveries-list-table {
        border-collapse: separate;
        border-spacing: 0;
        table-layout: fixed;
        width: 100%;
        font-size: 0.85rem;
    }
    .deliveries-list-table thead {
        background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%) !important;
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
    }
    .deliveries-list-table tbody td:last-child {
        border-right: none;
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
    .deliveries-list-table .urgent-row td,
    .deliveries-list-table .planned-row td {
        background-color: #fff5f5 !important;
    }
    .deliveries-list-table .urgent-row:hover td,
    .deliveries-list-table .planned-row:hover td {
        background-color: #ffe5e5 !important;
    }
    .deliveries-list-table .status-select {
        font-size: 0.75rem;
        padding: 4px 8px;
        border-radius: 5px;
        border: 1px solid #e2e8f0;
        background-color: #ffffff;
        color: #1e293b;
        cursor: pointer;
        transition: all 0.2s;
    }
    .deliveries-list-table .status-select:hover {
        border-color: #1a1a1a;
        background-color: #f8fafc;
    }
    .deliveries-list-table .urgent-row td {
        font-weight: 600;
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
    .deliveries-list-table .btn-outline-primary {
        border-color: #1a1a1a;
        color: #1a1a1a;
    }
    .deliveries-list-table .btn-outline-primary:hover {
        background: #1a1a1a;
        border-color: #1a1a1a;
        color: #ffffff;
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
    @keyframes pulse {
        0%, 100% {
            opacity: 1;
        }
        50% {
            opacity: 0.7;
        }
    }
    </style>

<?php elseif (hasRole('customer')):
    // Customer Dashboard
    $customerModel = new Customer();
    $customer = $customerModel->findByUserId($_SESSION['user_id']);
    
    $recentDeliveries = $db->fetchAll(
        "SELECT * FROM deliveries WHERE customer_id = ? ORDER BY created_at DESC LIMIT 5",
        [$customer['id']]
    );
    
    // İstatistikleri hesapla
    $stats = [
        'total' => 0,
        'pending' => 0,
        'in_progress' => 0,
        'completed' => 0
    ];
    $allDeliveries = $db->fetchAll("SELECT status FROM deliveries WHERE customer_id = ?", [$customer['id']]);
    foreach ($allDeliveries as $d) {
        $stats['total']++;
        if ($d['status'] === 'pending' || $d['status'] === 'planned') $stats['pending']++;
        elseif (in_array($d['status'], ['assigned', 'picked_up', 'in_transit', 'on_way_pickup', 'on_way_delivery'])) $stats['in_progress']++;
        elseif ($d['status'] === 'delivered') $stats['completed']++;
    }
?>
    <!-- Stats Cards -->
    <div class="customer-stats-row">
        <div class="cst-card cst-total">
            <div class="cst-card-inner">
                <div class="cst-icon"><i class="fas fa-box"></i></div>
                <div class="cst-info">
                    <h3><?= $stats['total'] ?></h3>
                    <p>Toplam Teslimat</p>
                </div>
            </div>
        </div>
        <div class="cst-card cst-pending">
            <div class="cst-card-inner">
                <div class="cst-icon"><i class="fas fa-hourglass-half"></i></div>
                <div class="cst-info">
                    <h3><?= $stats['pending'] ?></h3>
                    <p>Bekleyen</p>
                </div>
            </div>
        </div>
        <div class="cst-card cst-active">
            <div class="cst-card-inner">
                <div class="cst-icon"><i class="fas fa-motorcycle"></i></div>
                <div class="cst-info">
                    <h3><?= $stats['in_progress'] ?></h3>
                    <p>Yolda</p>
                </div>
            </div>
        </div>
        <div class="cst-card cst-done">
            <div class="cst-card-inner">
                <div class="cst-icon"><i class="fas fa-check"></i></div>
                <div class="cst-info">
                    <h3><?= $stats['completed'] ?></h3>
                    <p>Tamamlanan</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Quick Actions -->
    <div class="quick-actions-bar">
        <a href="<?= url('customer/new-delivery.php') ?>" class="quick-action-btn">
            <i class="fas fa-plus-circle"></i>
            <span>Yeni Teslimat</span>
        </a>
        <a href="<?= url('customer/addresses.php') ?>" class="quick-action-btn">
            <i class="fas fa-map-marker-alt"></i>
            <span>Adreslerim</span>
        </a>
        <a href="<?= url('customer/credit.php') ?>" class="quick-action-btn">
            <i class="fas fa-wallet"></i>
            <span>Cari Özet</span>
        </a>
        <a href="<?= url('customer/invoices.php') ?>" class="quick-action-btn">
            <i class="fas fa-file-invoice"></i>
            <span>Faturalar</span>
        </a>
    </div>
    
    <!-- Recent Deliveries -->
    <div class="customer-deliveries-section">
        <div class="section-header">
            <h2><i class="fas fa-history"></i> Son Teslimatlarım</h2>
            <a href="<?= url('customer/deliveries.php') ?>" class="btn btn-outline-primary btn-sm">
                Tümünü Gör <i class="fas fa-arrow-right"></i>
            </a>
        </div>
        
        <?php if (empty($recentDeliveries)): ?>
            <div class="empty-deliveries">
                <div class="empty-icon">
                    <i class="fas fa-box-open"></i>
                </div>
                <h3>Henüz teslimatınız yok</h3>
                <p>İlk teslimatınızı oluşturarak başlayın</p>
                <a href="<?= url('customer/new-delivery.php') ?>" class="btn-create-first">
                    <i class="fas fa-plus"></i> İlk Teslimatı Oluştur
                </a>
            </div>
        <?php else: ?>
            <div class="customer-deliveries-list">
                <?php foreach ($recentDeliveries as $delivery): 
                    $statusClasses2 = [
                        'pending' => 'status-pending',
                        'planned' => 'status-pending',
                        'assigned' => 'status-assigned',
                        'picked_up' => 'status-picked',
                        'on_way_pickup' => 'status-picked',
                        'in_transit' => 'status-transit',
                        'on_way_delivery' => 'status-transit',
                        'delivered' => 'status-delivered',
                        'cancelled' => 'status-cancelled',
                    ];
                    $statusClass = $statusClasses2[$delivery['status']] ?? '';
                ?>
                    <div class="customer-delivery-card <?= $statusClass ?>">
                        <div class="delivery-card-left">
                            <div class="delivery-id">#<?= $delivery['id'] ?></div>
                            <div class="delivery-status-badge">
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
                                    <span class="meta-price"><?= formatMoney($delivery['delivery_fee']) ?></span>
                                </div>
                                <div class="meta-item">
                                    <i class="fas fa-calendar"></i>
                                    <span><?= formatDate($delivery['created_at'], 'd M') ?></span>
                                </div>
                            </div>
                            <a href="<?= url('customer/delivery-detail.php?id=' . $delivery['id']) ?>" class="btn-view-detail">
                                <i class="fas fa-eye"></i> Detay
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

<?php elseif (hasRole('courier')):
    // Courier Dashboard
    $courierModel = new Courier();
    $courier = $courierModel->findByUserId($_SESSION['user_id']);
    $deliveryModel = new Delivery();
    $user = $db->fetchOne("SELECT * FROM users WHERE id = ?", [$_SESSION['user_id']]);
    
    // Durum güncelleme
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_status') {
        if (verify_csrf_token($_POST['csrf_token'] ?? '')) {
            try {
                $deliveryId = intval($_POST['delivery_id']);
                $status = $_POST['status'];
                $deliveryModel->updateStatus($deliveryId, $status, $_SESSION['user_id']);
                setFlash('success', 'Durum güncellendi');
            } catch (Exception $e) {
                setFlash('error', $e->getMessage());
            }
            redirect('dashboard.php');
        } else {
            setFlash('error', 'Güvenlik hatası, lütfen tekrar deneyin');
            redirect('dashboard.php');
        }
    }
    
    // Aktif teslimatlar (teslim edilmemiş)
    $activeDeliveries = $db->fetchAll(
        "SELECT * FROM deliveries WHERE courier_id = ? AND status IN ('assigned', 'on_way_pickup', 'on_way_delivery') ORDER BY created_at DESC",
        [$courier['id']]
    );
    
    // Son tamamlanan teslimatlar
    $completedDeliveries = $db->fetchAll(
        "SELECT * FROM deliveries WHERE courier_id = ? AND status = 'delivered' ORDER BY actual_delivery_time DESC LIMIT 5",
        [$courier['id']]
    );
    
    // İstatistikler
    $todayDelivered = $db->fetchOne(
        "SELECT COUNT(*) as count FROM deliveries WHERE courier_id = ? AND status = 'delivered' AND DATE(actual_delivery_time) = CURDATE()",
        [$courier['id']]
    )['count'] ?? 0;
    
    $todayEarnings = $db->fetchOne(
        "SELECT COALESCE(SUM(courier_earnings), 0) as total FROM deliveries WHERE courier_id = ? AND status = 'delivered' AND DATE(actual_delivery_time) = CURDATE()",
        [$courier['id']]
    )['total'] ?? 0;
    
    // Havuzdaki bekleyen teslimat sayısı
    $poolCount = $db->fetchOne(
        "SELECT COUNT(*) as count FROM deliveries WHERE courier_id IS NULL AND status = 'planned'"
    )['count'] ?? 0;
?>

<!-- Kurye Dashboard - Modern & Mobile First -->
<div class="courier-dashboard">
    
    <!-- Hoşgeldin Header -->
    <div class="courier-welcome-header">
        <div class="welcome-content">
            <div class="welcome-avatar">
                <i class="fas fa-motorcycle"></i>
            </div>
            <div class="welcome-text">
                <span class="welcome-greeting">Merhaba,</span>
                <h1 class="welcome-name"><?= e(explode(' ', $user['full_name'])[0]) ?></h1>
            </div>
        </div>
        <div class="welcome-status <?= $courier['is_active'] ? 'online' : 'offline' ?>">
            <span class="status-dot"></span>
            <span class="status-text"><?= $courier['is_active'] ? 'Aktif' : 'Pasif' ?></span>
        </div>
    </div>
    
    <!-- Kazanç Kartları -->
    <div class="courier-earnings-row">
        <div class="earnings-card total">
            <div class="earnings-icon">
                <i class="fas fa-wallet"></i>
            </div>
            <div class="earnings-info">
                <span class="earnings-label">Toplam Kazanç</span>
                <span class="earnings-value"><?= formatMoney($courier['total_earnings']) ?></span>
            </div>
        </div>
        <div class="earnings-card pending">
            <div class="earnings-icon">
                <i class="fas fa-hourglass-half"></i>
            </div>
            <div class="earnings-info">
                <span class="earnings-label">Bekleyen</span>
                <span class="earnings-value"><?= formatMoney($courier['pending_balance']) ?></span>
            </div>
        </div>
    </div>
    
    <!-- Bugünün Özeti -->
    <div class="courier-today-summary">
        <div class="today-header">
            <i class="fas fa-calendar-day"></i>
            <span>Bugün</span>
        </div>
        <div class="today-stats">
            <div class="today-stat">
                <span class="stat-number"><?= $todayDelivered ?></span>
                <span class="stat-label">Teslimat</span>
            </div>
            <div class="today-divider"></div>
            <div class="today-stat">
                <span class="stat-number"><?= formatMoney($todayEarnings) ?></span>
                <span class="stat-label">Kazanç</span>
            </div>
        </div>
    </div>
    
    <!-- Hızlı Aksiyonlar -->
    <div class="courier-quick-actions">
        <a href="<?= url('courier/pool.php') ?>" class="quick-action-card pool <?= $poolCount > 0 ? 'has-items' : '' ?>">
            <div class="action-icon">
                <i class="fas fa-layer-group"></i>
                <?php if ($poolCount > 0): ?>
                    <span class="action-badge"><?= $poolCount ?></span>
                <?php endif; ?>
            </div>
            <span class="action-text">İş Havuzu</span>
            <i class="fas fa-chevron-right action-arrow"></i>
        </a>
        <a href="<?= url('courier/deliveries.php') ?>" class="quick-action-card deliveries">
            <div class="action-icon">
                <i class="fas fa-box"></i>
            </div>
            <span class="action-text">Teslimatlarım</span>
            <i class="fas fa-chevron-right action-arrow"></i>
        </a>
        <a href="<?= url('courier/earnings.php') ?>" class="quick-action-card earnings">
            <div class="action-icon">
                <i class="fas fa-coins"></i>
            </div>
            <span class="action-text">Kazançlarım</span>
            <i class="fas fa-chevron-right action-arrow"></i>
        </a>
        <a href="<?= url('courier/bank-accounts.php') ?>" class="quick-action-card bank">
            <div class="action-icon">
                <i class="fas fa-university"></i>
            </div>
            <span class="action-text">Banka Hesaplarım</span>
            <i class="fas fa-chevron-right action-arrow"></i>
        </a>
    </div>
    
    <!-- Aktif Teslimatlar -->
    <?php if (!empty($activeDeliveries)): ?>
    <div class="courier-active-section">
        <div class="section-header">
            <h2><i class="fas fa-shipping-fast"></i> Aktif Teslimatlar</h2>
            <span class="section-badge"><?= count($activeDeliveries) ?></span>
        </div>
        
        <div class="active-deliveries-list">
            <?php foreach ($activeDeliveries as $delivery): 
                $statusInfoMap = [
                    'assigned' => ['text' => 'Atandı', 'color' => '#3498db', 'icon' => 'fa-clock', 'next' => 'on_way_pickup', 'nextText' => 'Yola Çık'],
                    'on_way_pickup' => ['text' => 'Alıma Gidiliyor', 'color' => '#f39c12', 'icon' => 'fa-route', 'next' => 'on_way_delivery', 'nextText' => 'Aldım, Teslimata'],
                    'on_way_delivery' => ['text' => 'Teslimata Gidiliyor', 'color' => '#9b59b6', 'icon' => 'fa-truck', 'next' => 'delivered', 'nextText' => 'Teslim Ettim'],
                ];
                $statusInfo = $statusInfoMap[$delivery['status']] ?? ['text' => 'Bekliyor', 'color' => '#95a5a6', 'icon' => 'fa-hourglass', 'next' => '', 'nextText' => ''];
            ?>
            <div class="active-delivery-card" style="--status-color: <?= $statusInfo['color'] ?>">
                <div class="delivery-status-bar"></div>
                
                <div class="delivery-card-header">
                    <div class="delivery-id-badge">
                        <span class="delivery-id">#<?= $delivery['id'] ?></span>
                        <span class="delivery-status">
                            <i class="fas <?= $statusInfo['icon'] ?>"></i>
                            <?= $statusInfo['text'] ?>
                        </span>
                    </div>
                    <div class="delivery-earning">
                        <?= formatMoney($delivery['courier_earnings'] ?? 0) ?>
                    </div>
                </div>
                
                <!-- İlçe Rotası -->
                <div class="delivery-route-badge">
                    <span class="route-district from">
                        <i class="fas fa-circle"></i>
                        <?= e($delivery['pickup_district'] ?? 'Alım') ?>
                    </span>
                    <i class="fas fa-arrow-right route-arrow-icon"></i>
                    <span class="route-district to">
                        <i class="fas fa-map-marker-alt"></i>
                        <?= e($delivery['delivery_district']) ?>
                    </span>
                </div>
                
                <div class="delivery-route-visual">
                    <!-- Alım Noktası -->
                    <div class="route-point pickup">
                        <div class="point-marker">
                            <i class="fas fa-store"></i>
                        </div>
                        <div class="point-info">
                            <span class="point-label">Alım</span>
                            <span class="point-name"><?= e($delivery['pickup_contact_name']) ?></span>
                            <a href="tel:<?= e($delivery['pickup_contact_phone']) ?>" class="point-phone">
                                <i class="fas fa-phone"></i> <?= e($delivery['pickup_contact_phone']) ?>
                            </a>
                        </div>
                    </div>
                    
                    <!-- Teslimat Noktası -->
                    <div class="route-point delivery">
                        <div class="point-marker">
                            <i class="fas fa-map-marker-alt"></i>
                        </div>
                        <div class="point-info">
                            <span class="point-label">Teslimat - <?= e($delivery['delivery_district']) ?></span>
                            <span class="point-name"><?= e($delivery['delivery_contact_name']) ?></span>
                            <a href="tel:<?= e($delivery['delivery_contact_phone']) ?>" class="point-phone">
                                <i class="fas fa-phone"></i> <?= e($delivery['delivery_contact_phone']) ?>
                            </a>
                        </div>
                    </div>
                </div>
                
                <!-- Aksiyon Butonları -->
                <div class="delivery-actions">
                    <?php if ($statusInfo['next']): ?>
                    <form method="POST" class="action-form">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="update_status">
                        <input type="hidden" name="delivery_id" value="<?= $delivery['id'] ?>">
                        <input type="hidden" name="status" value="<?= $statusInfo['next'] ?>">
                        <button type="submit" class="btn-status-update">
                            <i class="fas fa-check-circle"></i>
                            <span><?= $statusInfo['nextText'] ?></span>
                        </button>
                    </form>
                    <?php endif; ?>
                    
                    <a href="<?= url('courier/delivery-detail.php?id=' . $delivery['id']) ?>" class="btn-delivery-detail">
                        <i class="fas fa-info-circle"></i>
                        <span>Detay</span>
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php else: ?>
    <!-- Aktif Teslimat Yoksa -->
    <div class="courier-empty-state">
        <div class="empty-icon">
            <i class="fas fa-inbox"></i>
        </div>
        <h3>Aktif Teslimatınız Yok</h3>
        <p>İş havuzundan yeni teslimat alabilirsiniz</p>
        <a href="<?= url('courier/pool.php') ?>" class="btn-go-pool">
            <i class="fas fa-layer-group"></i>
            İş Havuzuna Git
            <?php if ($poolCount > 0): ?>
                <span class="pool-count"><?= $poolCount ?> iş bekliyor</span>
            <?php endif; ?>
        </a>
    </div>
    <?php endif; ?>
    
    <!-- Son Tamamlanan Teslimatlar -->
    <?php if (!empty($completedDeliveries)): ?>
    <div class="courier-completed-section">
        <div class="section-header">
            <h2><i class="fas fa-check-circle"></i> Son Tamamlananlar</h2>
            <a href="<?= url('courier/deliveries.php') ?>" class="see-all-link">
                Tümü <i class="fas fa-arrow-right"></i>
            </a>
        </div>
        
        <div class="completed-deliveries-list">
            <?php foreach ($completedDeliveries as $delivery): ?>
            <div class="completed-delivery-item">
                <div class="completed-icon">
                    <i class="fas fa-check"></i>
                </div>
                <div class="completed-info">
                    <span class="completed-id">#<?= $delivery['id'] ?></span>
                    <span class="completed-district"><?= e($delivery['delivery_district']) ?></span>
                </div>
                <div class="completed-earning">
                    +<?= formatMoney($delivery['courier_earnings'] ?? 0) ?>
                </div>
                <div class="completed-time">
                    <?= formatDate($delivery['actual_delivery_time'], 'd.m H:i') ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    
</div>

<style>
/* =============================================
   KURYE DASHBOARD - MOBİL FIRST TASARIM
   ============================================= */

.courier-dashboard {
    padding: 0;
    max-width: 100%;
    overflow-x: hidden;
    padding-bottom: 100px; /* Alt menü için alan */
}

/* Hoşgeldin Header */
.courier-welcome-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 24px 30px;
    background: linear-gradient(135deg, #2d2d2d 0%, #1a1a1a 100%);
    color: white;
    box-sizing: border-box;
    width: 100vw;
    position: relative;
    left: 50%;
    right: 50%;
    margin-left: -50vw;
    margin-right: -50vw;
    margin-top: 0;
    margin-bottom: 20px;
}

.welcome-content {
    display: flex;
    align-items: center;
    gap: 15px;
}

.welcome-avatar {
    width: 50px;
    height: 50px;
    background: rgba(255,255,255,0.2);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
}

.welcome-greeting {
    font-size: 14px;
    opacity: 0.9;
    display: block;
}

.welcome-name {
    font-size: 22px;
    font-weight: 700;
    margin: 0;
}

.welcome-status {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    background: rgba(255,255,255,0.15);
    border-radius: 20px;
    font-size: 13px;
}

.welcome-status .status-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #95a5a6;
}

.welcome-status.online .status-dot {
    background: #2ecc71;
    box-shadow: 0 0 8px #2ecc71;
}

/* Kazanç Kartları */
.courier-earnings-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin-bottom: 20px;
}

.earnings-card {
    background: white;
    border-radius: 16px;
    padding: 16px;
    display: flex;
    align-items: center;
    gap: 12px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.06);
}

.earnings-card .earnings-icon {
    width: 45px;
    height: 45px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.earnings-card.total .earnings-icon {
    background: #f1f5f9;
    color: #475569;
}

.earnings-card.pending .earnings-icon {
    background: #e2e8f0;
    color: #64748b;
}

.earnings-info {
    flex: 1;
    min-width: 0;
}

.earnings-label {
    font-size: 12px;
    color: #6c757d;
    display: block;
}

.earnings-value {
    font-size: 18px;
    font-weight: 700;
    color: #333;
}

/* Mobil: kazanç kartları yan yana, daha kompakt */
@media (max-width: 767px) {
    .courier-earnings-row {
        grid-template-columns: 1fr 1fr;
        gap: 8px;
        margin-bottom: 16px;
        padding: 0 4px;
    }
    
    .earnings-card {
        padding: 10px 12px;
        gap: 8px;
        border-radius: 12px;
    }
    
    .earnings-card .earnings-icon {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        font-size: 16px;
        flex-shrink: 0;
    }
    
    .earnings-label {
        font-size: 10px;
        color: #6c757d;
    }
    
    .earnings-value {
        font-size: 13px;
        font-weight: 700;
        line-height: 1.2;
        word-break: break-all;
    }
}

/* Mobil: İş Havuzu, Teslimatlarım, Kazançlarım, Banka Hesapları kartları kompakt */
@media (max-width: 767px) {
    .courier-quick-actions {
        grid-template-columns: 1fr 1fr;
        gap: 8px;
        margin-bottom: 16px;
        padding: 0 4px;
    }
    
    .quick-action-card {
        padding: 10px 12px;
        gap: 8px;
        border-radius: 12px;
    }
    
    .quick-action-card .action-icon {
        width: 32px;
        height: 32px;
        min-width: 32px;
        border-radius: 8px;
        font-size: 14px;
    }
    
    .action-text {
        font-size: 11px;
        font-weight: 500;
    }
    
    .action-arrow {
        font-size: 10px;
    }
    
    .action-badge {
        width: 16px;
        height: 16px;
        font-size: 9px;
        top: -3px;
        right: -3px;
    }
}

/* Bugünün Özeti */
.courier-today-summary {
    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
    border-radius: 16px;
    padding: 16px;
    margin-bottom: 20px;
}

.today-header {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    color: #6c757d;
    margin-bottom: 12px;
}

.today-stats {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 30px;
}

.today-stat {
    text-align: center;
}

.today-stat .stat-number {
    font-size: 24px;
    font-weight: 700;
    color: #333;
    display: block;
}

.today-stat .stat-label {
    font-size: 12px;
    color: #6c757d;
}

.today-divider {
    width: 1px;
    height: 40px;
    background: #dee2e6;
}

/* Hızlı Aksiyonlar */
.courier-quick-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin-bottom: 24px;
    width: 100%;
    box-sizing: border-box;
}

.quick-action-card {
    background: white;
    border-radius: 16px;
    padding: 14px;
    display: flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
    color: #333;
    box-shadow: 0 2px 12px rgba(0,0,0,0.06);
    transition: all 0.2s ease;
    position: relative;
    min-width: 0; /* Taşmayı önle */
    overflow: hidden;
    box-sizing: border-box;
}

.quick-action-card:active {
    transform: scale(0.98);
}

.quick-action-card .action-icon {
    width: 40px;
    height: 40px;
    min-width: 40px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    position: relative;
    flex-shrink: 0;
}

.quick-action-card.pool .action-icon {
    background: #f1f5f9;
    color: #475569;
}

.quick-action-card.pool.has-items {
    background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
    border: 2px solid #64748b;
}

.quick-action-card.deliveries .action-icon {
    background: #f1f5f9;
    color: #475569;
}

.quick-action-card.earnings .action-icon {
    background: #f1f5f9;
    color: #475569;
}

.quick-action-card.bank .action-icon {
    background: #f1f5f9;
    color: #475569;
}

.action-badge {
    position: absolute;
    top: -5px;
    right: -5px;
    width: 20px;
    height: 20px;
    background: #e74c3c;
    color: white;
    border-radius: 50%;
    font-size: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
}

.action-text {
    flex: 1;
    font-size: 13px;
    font-weight: 500;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    min-width: 0;
}

.action-arrow {
    color: #ccc;
    font-size: 12px;
    flex-shrink: 0;
}

/* Aktif Teslimatlar Bölümü */
.courier-active-section {
    margin-bottom: 24px;
}

.section-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 16px;
}

.section-header h2 {
    font-size: 18px;
    font-weight: 600;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 8px;
}

.section-header h2 i {
    color: #2d2d2d;
}

.section-badge {
    background: #2d2d2d;
    color: white;
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 13px;
    font-weight: 600;
}

/* Aktif Teslimat Kartı */
.active-delivery-card {
    background: white;
    border-radius: 16px;
    overflow: hidden;
    margin-bottom: 16px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.08);
    position: relative;
}

.active-delivery-card .delivery-status-bar {
    height: 4px;
    background: var(--status-color, #2d2d2d);
}

.active-delivery-card .delivery-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 16px;
    border-bottom: 1px solid #f1f3f4;
}

.active-delivery-card .delivery-id-badge {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.active-delivery-card .delivery-id {
    font-weight: 700;
    font-size: 16px;
    color: #333;
}

.active-delivery-card .delivery-status {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 12px;
    color: var(--status-color, #2d2d2d);
    background: rgba(102, 126, 234, 0.1);
    padding: 4px 10px;
    border-radius: 12px;
}

.active-delivery-card .delivery-earning {
    font-size: 16px;
    font-weight: 700;
    color: #2ecc71;
    white-space: nowrap;
}

/* İlçe Rota Badge */
.active-delivery-card .delivery-route-badge {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 10px 16px;
    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
    border-bottom: 1px solid #e9ecef;
}

.active-delivery-card .route-district {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 13px;
    font-weight: 500;
}

.active-delivery-card .route-district.from {
    color: #2196f3;
}

.active-delivery-card .route-district.from i {
    font-size: 8px;
}

.active-delivery-card .route-district.to {
    color: #e91e63;
}

.active-delivery-card .route-district.to i {
    font-size: 12px;
}

.active-delivery-card .route-arrow-icon {
    color: #adb5bd;
    font-size: 12px;
}

/* Rota Görselleştirme */
.active-delivery-card .delivery-route-visual {
    padding: 16px;
    position: relative;
}

.active-delivery-card .route-point {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    position: relative;
}

.active-delivery-card .route-point.pickup {
    margin-bottom: 16px;
    padding-bottom: 16px;
}

/* Alım ve teslimat arası noktalı çizgi */
.active-delivery-card .route-point.pickup::after {
    content: '';
    position: absolute;
    left: 19px;
    bottom: 0;
    width: 2px;
    height: 16px;
    background: repeating-linear-gradient(
        to bottom,
        #dee2e6 0px,
        #dee2e6 4px,
        transparent 4px,
        transparent 8px
    );
}

.active-delivery-card .point-marker {
    width: 40px;
    height: 40px;
    min-width: 40px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
}

.active-delivery-card .route-point.pickup .point-marker {
    background: #f1f5f9;
    color: #475569;
}

.active-delivery-card .route-point.delivery .point-marker {
    background: #e2e8f0;
    color: #64748b;
}

.active-delivery-card .point-info {
    flex: 1;
    min-width: 0;
}

.active-delivery-card .point-label {
    font-size: 11px;
    color: #6c757d;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    display: block;
    margin-bottom: 2px;
}

.active-delivery-card .point-name {
    font-size: 14px;
    font-weight: 600;
    color: #333;
    display: block;
    margin-bottom: 6px;
    word-break: break-word;
}

.active-delivery-card .point-phone {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 13px;
    color: #2d2d2d;
    text-decoration: none;
    padding: 8px 14px;
    background: #f0f0ff;
    border-radius: 10px;
}

.active-delivery-card .point-phone:active {
    background: #2d2d2d;
    color: white;
}

/* Aksiyon Butonları */
.active-delivery-card .delivery-actions {
    display: flex;
    gap: 10px;
    padding: 16px;
    border-top: 1px solid #f1f3f4;
}

.active-delivery-card .action-form {
    flex: 1;
}

.active-delivery-card .btn-status-update {
    width: 100%;
    padding: 14px 16px;
    background: linear-gradient(135deg, #2ecc71 0%, #27ae60 100%);
    color: white;
    border: none;
    border-radius: 12px;
    font-size: 14px;
    font-weight: 600;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    cursor: pointer;
    transition: all 0.2s ease;
    -webkit-tap-highlight-color: transparent;
}

.active-delivery-card .btn-status-update:active {
    transform: scale(0.98);
}

.active-delivery-card .btn-delivery-detail {
    padding: 14px 16px;
    background: #f8f9fa;
    color: #333;
    border: none;
    border-radius: 12px;
    font-size: 14px;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 6px;
    text-decoration: none;
    -webkit-tap-highlight-color: transparent;
}

.active-delivery-card .btn-delivery-detail:active {
    background: #e9ecef;
}

/* Boş Durum */
.courier-empty-state {
    text-align: center;
    padding: 40px 20px;
    background: white;
    border-radius: 16px;
    margin-bottom: 24px;
}

.courier-empty-state .empty-icon {
    width: 80px;
    height: 80px;
    background: #f8f9fa;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 20px;
    font-size: 36px;
    color: #dee2e6;
}

.courier-empty-state h3 {
    font-size: 18px;
    margin: 0 0 8px;
    color: #333;
}

.courier-empty-state p {
    color: #6c757d;
    margin: 0 0 20px;
}

.btn-go-pool {
    display: inline-flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    padding: 16px 32px;
    background: linear-gradient(135deg, #2d2d2d 0%, #1a1a1a 100%);
    color: white;
    text-decoration: none;
    border-radius: 12px;
    font-weight: 600;
    transition: all 0.2s ease;
}

.btn-go-pool:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 20px rgba(102, 126, 234, 0.4);
    color: white;
}

.btn-go-pool .pool-count {
    font-size: 12px;
    font-weight: 400;
    opacity: 0.9;
}

/* Tamamlanan Teslimatlar */
.courier-completed-section {
    margin-bottom: 24px;
}

.see-all-link {
    font-size: 14px;
    color: #2d2d2d;
    text-decoration: none;
    display: flex;
    align-items: center;
    gap: 4px;
}

.completed-deliveries-list {
    background: white;
    border-radius: 16px;
    overflow: hidden;
}

.completed-delivery-item {
    display: flex;
    align-items: center;
    padding: 14px 16px;
    border-bottom: 1px solid #f1f3f4;
    gap: 12px;
}

.completed-delivery-item:last-child {
    border-bottom: none;
}

.completed-icon {
    width: 32px;
    height: 32px;
    background: #f1f5f9;
    color: #475569;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
}

.completed-info {
    flex: 1;
}

.completed-id {
    font-weight: 600;
    font-size: 14px;
    color: #333;
    display: block;
}

.completed-district {
    font-size: 12px;
    color: #6c757d;
}

.completed-earning {
    font-weight: 600;
    color: #2ecc71;
    font-size: 14px;
}

.completed-time {
    font-size: 11px;
    color: #adb5bd;
}

/* Mobil için container düzeltmeleri */
@media (max-width: 767px) {
    .courier-dashboard {
        padding: 0 !important;
        margin: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
        overflow-x: hidden !important;
    }
    
    .courier-welcome-header {
        width: 100vw !important;
        left: 50% !important;
        margin-left: -50vw !important;
        margin-right: -50vw !important;
    }
    
    .courier-earnings-row,
    .courier-today-summary,
    .courier-quick-actions,
    .courier-active-section,
    .courier-empty-state,
    .courier-completed-section {
        width: 100%;
        box-sizing: border-box;
    }
}

/* Responsive - Tablet ve Desktop */
@media (min-width: 768px) {
    .courier-dashboard {
        max-width: 600px;
        margin: 0 auto;
    }
    
    .courier-welcome-header {
        margin: -24px -20px 20px -20px;
        border-radius: 0;
    }
    
    .welcome-name {
        font-size: 26px;
    }
    
    .courier-quick-actions {
        grid-template-columns: repeat(4, 1fr);
    }
    
    .quick-action-card {
        flex-direction: column;
        text-align: center;
        padding: 20px 16px;
    }
    
    .action-arrow {
        display: none;
    }
}

/* Safari/iOS için özel fix */
@supports (-webkit-touch-callout: none) {
    .point-phone {
        -webkit-tap-highlight-color: transparent;
    }
    
    .btn-status-update,
    .btn-delivery-detail,
    .quick-action-card {
        -webkit-tap-highlight-color: transparent;
    }
}

/* Body ve html için genel overflow kontrolü */
body.courier-mobile {
    overflow-x: hidden !important;
}

body.courier-mobile main.container-fluid {
    padding-left: 12px !important;
    padding-right: 12px !important;
    overflow-x: hidden !important;
}
</style>

<?php elseif (hasRole('accountant')):
    // Accountant Dashboard - Son 5 bekleyen fatura ve son 5 kesilen fatura
    $pageTitle = 'Ana Sayfa';
    
    // Son 5 bekleyen fatura (teslim edilmiş ama fatura eklenmemiş)
    $pendingInvoices = $db->fetchAll(
        "SELECT d.*,
                c.id as customer_id,
                c.company_name as customer_company,
                u.full_name as customer_name,
                u.email as customer_email,
                cou_u.full_name as courier_name
         FROM deliveries d
         LEFT JOIN customers c ON d.customer_id = c.id
         LEFT JOIN users u ON c.user_id = u.id
         LEFT JOIN couriers cou ON d.courier_id = cou.id
         LEFT JOIN users cou_u ON cou.user_id = cou_u.id
         LEFT JOIN invoice_deliveries id_rel ON d.id = id_rel.delivery_id
         WHERE d.status = 'delivered'
         AND id_rel.id IS NULL
         ORDER BY d.actual_delivery_time DESC
         LIMIT 5"
    );
    
    // Son 5 kesilen fatura
    $recentInvoices = $db->fetchAll(
        "SELECT i.*,
                c.company_name as customer_company,
                u.full_name as customer_name,
                u.email as customer_email,
                COUNT(id_rel.delivery_id) as delivery_count,
                uploader.full_name as uploaded_by_name
         FROM invoices i
         LEFT JOIN customers c ON i.customer_id = c.id
         LEFT JOIN users u ON c.user_id = u.id
         LEFT JOIN invoice_deliveries id_rel ON i.id = id_rel.invoice_id
         LEFT JOIN users uploader ON i.uploaded_by = uploader.id
         GROUP BY i.id
         ORDER BY i.created_at DESC
         LIMIT 5"
    );
    
    // İstatistikler
    $totalPendingCount = $db->fetchOne(
        "SELECT COUNT(*) as count
         FROM deliveries d
         LEFT JOIN invoice_deliveries id_rel ON d.id = id_rel.delivery_id
         WHERE d.status = 'delivered'
         AND id_rel.id IS NULL"
    )['count'] ?? 0;
    
    $totalIssuedCount = $db->fetchOne(
        "SELECT COUNT(*) as count FROM invoices"
    )['count'] ?? 0;
    
    $totalPendingAmount = $db->fetchOne(
        "SELECT COALESCE(SUM(d.delivery_fee), 0) as total
         FROM deliveries d
         LEFT JOIN invoice_deliveries id_rel ON d.id = id_rel.delivery_id
         WHERE d.status = 'delivered'
         AND id_rel.id IS NULL"
    )['total'] ?? 0;
    
    $totalIssuedAmount = $db->fetchOne(
        "SELECT COALESCE(SUM(i.total_amount), 0) as total FROM invoices i"
    )['total'] ?? 0;
?>
    <!-- Accountant Dashboard Header -->
    <div class="admin-dashboard-header">
        <div class="admin-welcome">
            <div class="admin-welcome-icon">
                <i class="fas fa-calculator"></i>
            </div>
            <div class="admin-welcome-text">
                <h1>Muhasebe Paneli</h1>
                <p>Fatura yönetim merkezi</p>
            </div>
        </div>
        <div class="admin-quick-actions">
            <a href="<?= url('accountant/pending-invoices.php') ?>" class="admin-action-btn">
                <i class="fas fa-plus"></i> Yeni Fatura
            </a>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="admin-stats-row" style="display: flex !important; flex-wrap: nowrap !important; gap: 10px;">
        <div class="adm-card adm-pending" style="flex: 1 1 0% !important; min-width: 0;">
            <div class="adm-card-inner">
                <div class="adm-icon"><i class="fas fa-clock"></i></div>
                <div class="adm-info">
                    <h3><?= $totalPendingCount ?></h3>
                    <p>Bekleyen Fatura</p>
                </div>
            </div>
        </div>
        <div class="adm-card adm-done" style="flex: 1 1 0% !important; min-width: 0;">
            <div class="adm-card-inner">
                <div class="adm-icon"><i class="fas fa-file-invoice"></i></div>
                <div class="adm-info">
                    <h3><?= $totalIssuedCount ?></h3>
                    <p>Kesilen Fatura</p>
                </div>
            </div>
        </div>
        <div class="adm-card adm-revenue" style="flex: 1 1 0% !important; min-width: 0;">
            <div class="adm-card-inner">
                <div class="adm-icon"><i class="fas fa-money-bill-wave"></i></div>
                <div class="adm-info">
                    <h3><?= formatMoney($totalPendingAmount) ?></h3>
                    <p>Bekleyen Tutar</p>
                </div>
            </div>
        </div>
        <div class="adm-card adm-profit" style="flex: 1 1 0% !important; min-width: 0;">
            <div class="adm-card-inner">
                <div class="adm-icon"><i class="fas fa-chart-line"></i></div>
                <div class="adm-info">
                    <h3><?= formatMoney($totalIssuedAmount) ?></h3>
                    <p>Kesilen Tutar</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- İki Kolonlu Layout -->
    <div class="row">
        <!-- Bekleyen Faturalar -->
        <div class="col-md-6 mb-4">
            <div class="card" style="border-radius: 12px; overflow: hidden; box-shadow: 0 2px 12px rgba(0,0,0,0.08);">
                <div class="card-header" style="background: linear-gradient(135deg, #f8fafc 0%, #ffffff 100%); border-bottom: 2px solid #e2e8f0;">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="mb-0" style="font-weight: 600;">
                            <i class="fas fa-clock text-warning"></i> Son 5 Bekleyen Fatura
                        </h5>
                        <a href="<?= url('accountant/pending-invoices.php') ?>" class="btn btn-sm btn-outline-primary">
                            Tümü <i class="fas fa-arrow-right"></i>
                        </a>
                    </div>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($pendingInvoices)): ?>
                        <div class="text-center py-5 text-muted">
                            <i class="fas fa-check-circle fa-2x mb-2"></i>
                            <p class="mb-0">Bekleyen fatura yok</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead style="background: #f8fafc;">
                                    <tr>
                                        <th style="font-size: 0.75rem; padding: 10px 8px;">Sipariş</th>
                                        <th style="font-size: 0.75rem; padding: 10px 8px;">Müşteri</th>
                                        <th style="font-size: 0.75rem; padding: 10px 8px;">Tutar</th>
                                        <th style="font-size: 0.75rem; padding: 10px 8px;">Tarih</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pendingInvoices as $delivery): ?>
                                        <tr style="cursor: pointer;" onclick="window.location.href='<?= url('accountant/pending-invoices.php') ?>'">
                                            <td style="font-size: 0.85rem; padding: 12px 8px;">
                                                <strong>#<?= $delivery['id'] ?></strong>
                                            </td>
                                            <td style="font-size: 0.85rem; padding: 12px 8px;">
                                                <div>
                                                    <strong><?= e($delivery['customer_company'] ?: $delivery['customer_name']) ?></strong>
                                                    <br>
                                                    <small class="text-muted"><?= e($delivery['customer_email']) ?></small>
                                                </div>
                                            </td>
                                            <td style="font-size: 0.85rem; padding: 12px 8px;">
                                                <strong><?= formatMoney($delivery['delivery_fee']) ?></strong>
                                            </td>
                                            <td style="font-size: 0.85rem; padding: 12px 8px;">
                                                <small><?= formatDate($delivery['actual_delivery_time'] ?: $delivery['created_at'], 'd.m.Y H:i') ?></small>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Kesilen Faturalar -->
        <div class="col-md-6 mb-4">
            <div class="card" style="border-radius: 12px; overflow: hidden; box-shadow: 0 2px 12px rgba(0,0,0,0.08);">
                <div class="card-header" style="background: linear-gradient(135deg, #f8fafc 0%, #ffffff 100%); border-bottom: 2px solid #e2e8f0;">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="mb-0" style="font-weight: 600;">
                            <i class="fas fa-file-invoice text-success"></i> Son 5 Kesilen Fatura
                        </h5>
                        <a href="<?= url('accountant/invoices.php') ?>" class="btn btn-sm btn-outline-primary">
                            Tümü <i class="fas fa-arrow-right"></i>
                        </a>
                    </div>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($recentInvoices)): ?>
                        <div class="text-center py-5 text-muted">
                            <i class="fas fa-file-invoice fa-2x mb-2"></i>
                            <p class="mb-0">Henüz fatura kesilmemiş</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead style="background: #f8fafc;">
                                    <tr>
                                        <th style="font-size: 0.75rem; padding: 10px 8px;">Fatura No</th>
                                        <th style="font-size: 0.75rem; padding: 10px 8px;">Müşteri</th>
                                        <th style="font-size: 0.75rem; padding: 10px 8px;">Tutar</th>
                                        <th style="font-size: 0.75rem; padding: 10px 8px;">Tarih</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentInvoices as $invoice): ?>
                                        <tr style="cursor: pointer;" onclick="window.location.href='<?= url('accountant/invoices.php') ?>'">
                                            <td style="font-size: 0.85rem; padding: 12px 8px;">
                                                <strong><?= e($invoice['invoice_number']) ?></strong>
                                                <br>
                                                <small class="text-muted"><?= $invoice['delivery_count'] ?> sipariş</small>
                                            </td>
                                            <td style="font-size: 0.85rem; padding: 12px 8px;">
                                                <div>
                                                    <strong><?= e($invoice['customer_company'] ?: $invoice['customer_name']) ?></strong>
                                                    <br>
                                                    <small class="text-muted"><?= e($invoice['customer_email']) ?></small>
                                                </div>
                                            </td>
                                            <td style="font-size: 0.85rem; padding: 12px 8px;">
                                                <strong><?= formatMoney($invoice['total_amount'] ?: 0) ?></strong>
                                            </td>
                                            <td style="font-size: 0.85rem; padding: 12px 8px;">
                                                <small><?= formatDate($invoice['created_at'], 'd.m.Y H:i') ?></small>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

<?php endif; ?>

<?php require_once dirname(__DIR__) . '/views/layouts/footer.php'; ?>
