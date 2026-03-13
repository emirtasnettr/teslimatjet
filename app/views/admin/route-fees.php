<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::adminOrOperation();

$db = Database::getInstance();

// Tablo yoksa oluştur
try {
    $db->fetchOne("SELECT 1 FROM delivery_route_fees LIMIT 1");
} catch (Exception $e) {
    // Tablo yoksa oluştur
    try {
        $db->execute("
            CREATE TABLE IF NOT EXISTS `delivery_route_fees` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `pickup_district_id` int(11) NOT NULL,
              `delivery_district_id` int(11) NOT NULL,
              `fee_amount` decimal(10,2) NOT NULL,
              `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `unique_route` (`pickup_district_id`, `delivery_district_id`),
              KEY `pickup_district_id` (`pickup_district_id`),
              KEY `delivery_district_id` (`delivery_district_id`),
              CONSTRAINT `delivery_route_fees_ibfk_1` FOREIGN KEY (`pickup_district_id`) REFERENCES `districts` (`id`) ON DELETE CASCADE,
              CONSTRAINT `delivery_route_fees_ibfk_2` FOREIGN KEY (`delivery_district_id`) REFERENCES `districts` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        setFlash('success', 'Mesafe ücretleri tablosu oluşturuldu.');
    } catch (Exception $createError) {
        setFlash('error', 'Tablo oluşturulurken hata oluştu: ' . $createError->getMessage());
    }
}

// AJAX istekleri için JSON response
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        echo json_encode(['success' => false, 'message' => 'Güvenlik hatası']);
        exit;
    }
    
    if ($_POST['action'] === 'add_route_fee') {
        $pickupDistrictId = intval($_POST['pickup_district_id']);
        $deliveryDistrictId = intval($_POST['delivery_district_id']);
        $feeAmount = floatval($_POST['fee_amount']);
        
        if ($pickupDistrictId === $deliveryDistrictId) {
            echo json_encode(['success' => false, 'message' => 'Başlangıç ve varış ilçesi aynı olamaz']);
            exit;
        }
        
        try {
            // Mevcut ücret var mı kontrol et (her iki yön için)
            $existing = $db->fetchOne(
                "SELECT id FROM delivery_route_fees 
                 WHERE (pickup_district_id = ? AND delivery_district_id = ?) 
                 OR (pickup_district_id = ? AND delivery_district_id = ?)",
                [$pickupDistrictId, $deliveryDistrictId, $deliveryDistrictId, $pickupDistrictId]
            );
            
            if ($existing) {
                // Güncelle
                $db->execute(
                    "UPDATE delivery_route_fees SET fee_amount = ? WHERE id = ?",
                    [$feeAmount, $existing['id']]
                );
                
                // Ters yönü de güncelle
                $reverse = $db->fetchOne(
                    "SELECT id FROM delivery_route_fees 
                     WHERE pickup_district_id = ? AND delivery_district_id = ? AND id != ?",
                    [$deliveryDistrictId, $pickupDistrictId, $existing['id']]
                );
                
                if ($reverse) {
                    $db->execute(
                        "UPDATE delivery_route_fees SET fee_amount = ? WHERE id = ?",
                        [$feeAmount, $reverse['id']]
                    );
                } else {
                    // Ters yön yoksa ekle
                    $db->insert(
                        "INSERT INTO delivery_route_fees (pickup_district_id, delivery_district_id, fee_amount) VALUES (?, ?, ?)",
                        [$deliveryDistrictId, $pickupDistrictId, $feeAmount]
                    );
                }
            } else {
                // Yeni ekle (her iki yön için)
                $db->insert(
                    "INSERT INTO delivery_route_fees (pickup_district_id, delivery_district_id, fee_amount) VALUES (?, ?, ?)",
                    [$pickupDistrictId, $deliveryDistrictId, $feeAmount]
                );
                
                // Ters yönü de ekle
                $db->insert(
                    "INSERT INTO delivery_route_fees (pickup_district_id, delivery_district_id, fee_amount) VALUES (?, ?, ?)",
                    [$deliveryDistrictId, $pickupDistrictId, $feeAmount]
                );
            }
            
            echo json_encode(['success' => true, 'message' => 'Ücret eklendi/güncellendi']);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Hata: ' . $e->getMessage()]);
        }
        exit;
    } elseif ($_POST['action'] === 'delete_route_fee') {
        $routeId = intval($_POST['route_id']);
        
        try {
            // Route bilgisini al
            $route = $db->fetchOne("SELECT pickup_district_id, delivery_district_id FROM delivery_route_fees WHERE id = ?", [$routeId]);
            
            if ($route) {
                // Her iki yönü de sil
                $db->execute(
                    "DELETE FROM delivery_route_fees 
                     WHERE (pickup_district_id = ? AND delivery_district_id = ?) 
                     OR (pickup_district_id = ? AND delivery_district_id = ?)",
                    [$route['pickup_district_id'], $route['delivery_district_id'], 
                     $route['delivery_district_id'], $route['pickup_district_id']]
                );
            }
            
            echo json_encode(['success' => true, 'message' => 'Ücret silindi']);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Hata: ' . $e->getMessage()]);
        }
        exit;
    }
}

// Normal POST işlemleri
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['ajax'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        if (isset($_POST['action']) && $_POST['action'] === 'add_route_fee') {
            $pickupDistrictId = intval($_POST['pickup_district_id']);
            $deliveryDistrictId = intval($_POST['delivery_district_id']);
            $feeAmount = floatval($_POST['fee_amount']);
            
            if ($pickupDistrictId === $deliveryDistrictId) {
                setFlash('error', 'Başlangıç ve varış ilçesi aynı olamaz');
            } else {
                try {
                    // Mevcut ücret var mı kontrol et
                    $existing = $db->fetchOne(
                        "SELECT id FROM delivery_route_fees 
                         WHERE (pickup_district_id = ? AND delivery_district_id = ?) 
                         OR (pickup_district_id = ? AND delivery_district_id = ?)",
                        [$pickupDistrictId, $deliveryDistrictId, $deliveryDistrictId, $pickupDistrictId]
                    );
                    
                    if ($existing) {
                        // Güncelle
                        $db->execute(
                            "UPDATE delivery_route_fees SET fee_amount = ? WHERE id = ?",
                            [$feeAmount, $existing['id']]
                        );
                        
                        // Ters yönü de güncelle
                        $reverse = $db->fetchOne(
                            "SELECT id FROM delivery_route_fees 
                             WHERE pickup_district_id = ? AND delivery_district_id = ? AND id != ?",
                            [$deliveryDistrictId, $pickupDistrictId, $existing['id']]
                        );
                        
                        if ($reverse) {
                            $db->execute(
                                "UPDATE delivery_route_fees SET fee_amount = ? WHERE id = ?",
                                [$feeAmount, $reverse['id']]
                            );
                        } else {
                            $db->insert(
                                "INSERT INTO delivery_route_fees (pickup_district_id, delivery_district_id, fee_amount) VALUES (?, ?, ?)",
                                [$deliveryDistrictId, $pickupDistrictId, $feeAmount]
                            );
                        }
                    } else {
                        // Yeni ekle (her iki yön için)
                        $db->insert(
                            "INSERT INTO delivery_route_fees (pickup_district_id, delivery_district_id, fee_amount) VALUES (?, ?, ?)",
                            [$pickupDistrictId, $deliveryDistrictId, $feeAmount]
                        );
                        
                        $db->insert(
                            "INSERT INTO delivery_route_fees (pickup_district_id, delivery_district_id, fee_amount) VALUES (?, ?, ?)",
                            [$deliveryDistrictId, $pickupDistrictId, $feeAmount]
                        );
                    }
                    
                    setFlash('success', 'Ücret eklendi/güncellendi');
                } catch (Exception $e) {
                    setFlash('error', 'Hata: ' . $e->getMessage());
                }
            }
        } elseif (isset($_POST['action']) && $_POST['action'] === 'delete_route_fee') {
            $routeId = intval($_POST['route_id']);
            
            try {
                $route = $db->fetchOne("SELECT pickup_district_id, delivery_district_id FROM delivery_route_fees WHERE id = ?", [$routeId]);
                
                if ($route) {
                    $db->execute(
                        "DELETE FROM delivery_route_fees 
                         WHERE (pickup_district_id = ? AND delivery_district_id = ?) 
                         OR (pickup_district_id = ? AND delivery_district_id = ?)",
                        [$route['pickup_district_id'], $route['delivery_district_id'], 
                         $route['delivery_district_id'], $route['pickup_district_id']]
                    );
                }
                
                setFlash('success', 'Ücret silindi');
            } catch (Exception $e) {
                setFlash('error', 'Hata: ' . $e->getMessage());
            }
        } elseif (isset($_POST['action']) && $_POST['action'] === 'export_excel') {
            // Excel export
            $vendorPath = ROOT_PATH . '/vendor/autoload.php';
            if (!file_exists($vendorPath)) {
                setFlash('error', 'PhpSpreadsheet kütüphanesi bulunamadı. Lütfen composer install çalıştırın.');
                redirect('admin/route-fees.php');
            }
            
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="mesafe_ureticileri_' . date('Y-m-d') . '.xlsx"');
            
            require_once $vendorPath;
            
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            
            // Başlıklar
            $sheet->setCellValue('A1', 'Başlangıç İlçesi');
            $sheet->setCellValue('B1', 'Varış İlçesi');
            $sheet->setCellValue('C1', 'Ücret (TL)');
            
            // Stil
            $sheet->getStyle('A1:C1')->getFont()->setBold(true);
            $sheet->getStyle('A1:C1')->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFE0E0E0');
            
            // Veriler
            $routes = $db->fetchAll(
                "SELECT rf.*, 
                        pd.name as pickup_district_name, 
                        dd.name as delivery_district_name 
                 FROM delivery_route_fees rf
                 LEFT JOIN districts pd ON rf.pickup_district_id = pd.id
                 LEFT JOIN districts dd ON rf.delivery_district_id = dd.id
                 WHERE rf.pickup_district_id < rf.delivery_district_id
                 ORDER BY pd.name, dd.name"
            );
            
            $row = 2;
            foreach ($routes as $route) {
                $sheet->setCellValue('A' . $row, $route['pickup_district_name']);
                $sheet->setCellValue('B' . $row, $route['delivery_district_name']);
                $sheet->setCellValue('C' . $row, $route['fee_amount']);
                $row++;
            }
            
            // Kolon genişlikleri
            $sheet->getColumnDimension('A')->setWidth(25);
            $sheet->getColumnDimension('B')->setWidth(25);
            $sheet->getColumnDimension('C')->setWidth(15);
            
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');
            exit;
        } elseif (isset($_POST['action']) && $_POST['action'] === 'import_excel') {
            if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] === UPLOAD_ERR_OK) {
                $vendorPath = ROOT_PATH . '/vendor/autoload.php';
                if (!file_exists($vendorPath)) {
                    setFlash('error', 'PhpSpreadsheet kütüphanesi bulunamadı. Lütfen composer install çalıştırın.');
                    redirect('admin/route-fees.php');
                }
                
                require_once $vendorPath;
                
                $file = $_FILES['excel_file']['tmp_name'];
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file);
                $sheet = $spreadsheet->getActiveSheet();
                $rows = $sheet->toArray();
                
                $successCount = 0;
                $errorCount = 0;
                
                // İlk satır başlık, atla
                for ($i = 1; $i < count($rows); $i++) {
                    $row = $rows[$i];
                    if (empty($row[0]) || empty($row[1]) || empty($row[2])) {
                        continue;
                    }
                    
                    $pickupDistrictName = trim($row[0]);
                    $deliveryDistrictName = trim($row[1]);
                    $feeAmount = floatval($row[2]);
                    
                    // İlçe ID'lerini bul
                    $pickupDistrict = $db->fetchOne("SELECT id FROM districts WHERE name = ?", [$pickupDistrictName]);
                    $deliveryDistrict = $db->fetchOne("SELECT id FROM districts WHERE name = ?", [$deliveryDistrictName]);
                    
                    if (!$pickupDistrict || !$deliveryDistrict) {
                        $errorCount++;
                        continue;
                    }
                    
                    $pickupDistrictId = $pickupDistrict['id'];
                    $deliveryDistrictId = $deliveryDistrict['id'];
                    
                    if ($pickupDistrictId === $deliveryDistrictId) {
                        $errorCount++;
                        continue;
                    }
                    
                    try {
                        // Mevcut ücret var mı kontrol et
                        $existing = $db->fetchOne(
                            "SELECT id FROM delivery_route_fees 
                             WHERE (pickup_district_id = ? AND delivery_district_id = ?) 
                             OR (pickup_district_id = ? AND delivery_district_id = ?)",
                            [$pickupDistrictId, $deliveryDistrictId, $deliveryDistrictId, $pickupDistrictId]
                        );
                        
                        if ($existing) {
                            // Güncelle
                            $db->execute(
                                "UPDATE delivery_route_fees SET fee_amount = ? WHERE id = ?",
                                [$feeAmount, $existing['id']]
                            );
                            
                            // Ters yönü de güncelle
                            $reverse = $db->fetchOne(
                                "SELECT id FROM delivery_route_fees 
                                 WHERE pickup_district_id = ? AND delivery_district_id = ? AND id != ?",
                                [$deliveryDistrictId, $pickupDistrictId, $existing['id']]
                            );
                            
                            if ($reverse) {
                                $db->execute(
                                    "UPDATE delivery_route_fees SET fee_amount = ? WHERE id = ?",
                                    [$feeAmount, $reverse['id']]
                                );
                            } else {
                                $db->insert(
                                    "INSERT INTO delivery_route_fees (pickup_district_id, delivery_district_id, fee_amount) VALUES (?, ?, ?)",
                                    [$deliveryDistrictId, $pickupDistrictId, $feeAmount]
                                );
                            }
                        } else {
                            // Yeni ekle
                            $db->insert(
                                "INSERT INTO delivery_route_fees (pickup_district_id, delivery_district_id, fee_amount) VALUES (?, ?, ?)",
                                [$pickupDistrictId, $deliveryDistrictId, $feeAmount]
                            );
                            
                            $db->insert(
                                "INSERT INTO delivery_route_fees (pickup_district_id, delivery_district_id, fee_amount) VALUES (?, ?, ?)",
                                [$deliveryDistrictId, $pickupDistrictId, $feeAmount]
                            );
                        }
                        
                        $successCount++;
                    } catch (Exception $e) {
                        $errorCount++;
                    }
                }
                
                setFlash('success', "$successCount ücret eklendi/güncellendi. $errorCount hata oluştu.");
            } else {
                setFlash('error', 'Excel dosyası yüklenemedi');
            }
        }
    }
    redirect('admin/route-fees.php');
}

// İlçeleri getir
$districts = $db->fetchAll("SELECT * FROM districts WHERE is_active = 1 ORDER BY name");

// Mevcut route fiyatlarını getir (tekrarları önlemek için pickup_district_id < delivery_district_id)
$routes = $db->fetchAll(
    "SELECT rf.*, 
            pd.name as pickup_district_name, 
            dd.name as delivery_district_name 
     FROM delivery_route_fees rf
     LEFT JOIN districts pd ON rf.pickup_district_id = pd.id
     LEFT JOIN districts dd ON rf.delivery_district_id = dd.id
     WHERE rf.pickup_district_id < rf.delivery_district_id
     ORDER BY pd.name, dd.name"
);

$pageTitle = 'Mesafe Ücretleri';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<style>
.route-fees-header {
    background: linear-gradient(135deg, #1a1a1a 0%, #333333 100%);
    border-radius: 24px;
    padding: 2rem 2.5rem;
    margin-bottom: 0;
    position: relative;
    overflow: hidden;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 1.5rem;
}

.route-fees-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -10%;
    width: 300px;
    height: 300px;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
    border-radius: 50%;
}

.route-fees-header .header-content {
    display: flex;
    align-items: center;
    gap: 1.25rem;
    position: relative;
    z-index: 1;
    flex: 1;
    min-width: 0;
}

.route-fees-header .header-icon {
    width: 64px;
    height: 64px;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.75rem;
    color: #fff;
    backdrop-filter: blur(10px);
}

.route-fees-header .header-text h2 {
    color: #fff;
    font-size: 1.5rem;
    font-weight: 700;
    margin: 0 0 0.25rem 0;
}

.route-fees-header .header-text p {
    color: rgba(255, 255, 255, 0.8);
    margin: 0;
    font-size: 0.9rem;
}

.route-fees-header .header-stats {
    display: flex;
    gap: 1rem;
    margin-left: auto;
    z-index: 1;
    flex-shrink: 0;
}

.route-fees-header .header-stat {
    background: rgba(255, 255, 255, 0.15);
    backdrop-filter: blur(10px);
    border-radius: 16px;
    padding: 1rem 1.5rem;
    text-align: center;
    min-width: 100px;
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.route-fees-header .header-stat .stat-number {
    display: block;
    font-size: 1.75rem;
    font-weight: 800;
    color: #fff;
    line-height: 1;
}

.route-fees-header .header-stat .stat-text {
    display: block;
    font-size: 0.75rem;
    color: rgba(255, 255, 255, 0.8);
    margin-top: 4px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.route-fees-header .header-stat.active-stat {
    background: rgba(34, 197, 94, 0.3);
    border-color: rgba(34, 197, 94, 0.5);
}

.route-fees-form {
    background: white;
    border-radius: 20px;
    padding: 2rem;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
    margin-top: 0;
    margin-bottom: 2rem;
    margin-top: 1.5rem;
}

.route-fees-form h3 {
    margin-bottom: 1.5rem;
    color: #1a1a1a;
    font-weight: 700;
    font-size: 1.25rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr auto;
    gap: 1rem;
    align-items: end;
}

.routes-table {
    background: white;
    border-radius: 20px;
    padding: 2rem;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
    overflow-x: auto;
}

.routes-table h3 {
    margin-bottom: 1.5rem;
    color: #1a1a1a;
    font-weight: 700;
    font-size: 1.25rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.table-responsive {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
}

table th {
    background: #f8f9fa;
    padding: 14px 16px;
    text-align: left;
    font-weight: 600;
    color: #1a1a1a;
    border-bottom: 2px solid #e2e8f0;
    font-size: 0.875rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

table td {
    padding: 14px 16px;
    border-bottom: 1px solid #e2e8f0;
    color: #334155;
}

table tr:hover {
    background: #f8fafc;
}

.btn-delete {
    color: #dc3545;
    background: #fee2e2;
    border: none;
    cursor: pointer;
    padding: 6px 12px;
    border-radius: 8px;
    transition: all 0.2s;
    font-size: 0.875rem;
}

.btn-delete:hover {
    background: #dc3545;
    color: white;
    transform: translateY(-1px);
}

.export-import-section {
    display: flex;
    gap: 0.75rem;
    margin: 1.5rem 0 1.5rem 0;
    width: 100%;
    justify-content: flex-end;
}

.export-import-section .btn {
    border-radius: 12px;
    padding: 0.625rem 1.25rem;
    font-weight: 600;
    transition: all 0.2s;
}

.export-import-section .btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

@media (max-width: 768px) {
    .form-row {
        grid-template-columns: 1fr;
    }
    
    .route-fees-header {
        padding: 1.5rem;
    }
    
    .route-fees-header {
        padding: 1.5rem;
        flex-direction: column;
        align-items: stretch;
    }
    
    .route-fees-header .header-content {
        width: 100%;
    }
    
    .route-fees-header .header-stats {
        margin-left: 0;
        width: 100%;
        justify-content: space-between;
    }
    
    .export-import-section {
        flex-direction: column;
        width: 100%;
    }
    
    .export-import-section .btn {
        width: 100%;
    }
}
</style>

<!-- Page Header -->
<div class="route-fees-header">
    <div class="header-content">
        <div class="header-icon">
            <i class="fas fa-route"></i>
        </div>
        <div class="header-text">
            <h2>Mesafe Ücretleri</h2>
            <p>Başlangıç ve varış ilçelerine göre teslimat ücretlerini yönetin</p>
        </div>
    </div>
    <div class="header-stats">
        <div class="header-stat active-stat">
            <span class="stat-number"><?= count($routes) ?></span>
            <span class="stat-text">Aktif Rota</span>
        </div>
    </div>
</div>

<!-- Excel Import/Export Actions -->
<div class="export-import-section">
    <form method="POST" action="<?= url('admin/route-fees.php') ?>" style="display: inline;">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="export_excel">
        <button type="submit" class="btn btn-success">
            <i class="fas fa-file-excel"></i> Excel İndir
        </button>
    </form>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#importModal">
        <i class="fas fa-file-upload"></i> Excel Yükle
    </button>
</div>

<div class="container-fluid">
    
    <!-- Yeni Ücret Ekleme Formu -->
    <div class="route-fees-form">
        <h3><i class="fas fa-plus-circle"></i> Yeni Mesafe Ücreti Ekle</h3>
        <form method="POST" action="<?= url('admin/route-fees.php') ?>" id="addRouteForm">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="add_route_fee">
            <div class="form-row">
                <div>
                    <label for="pickup_district_id" class="form-label">Başlangıç İlçesi <span class="text-danger">*</span></label>
                    <select class="form-select" id="pickup_district_id" name="pickup_district_id" required>
                        <option value="">Seçiniz...</option>
                        <?php foreach ($districts as $district): ?>
                            <option value="<?= $district['id'] ?>"><?= e($district['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="delivery_district_id" class="form-label">Varış İlçesi <span class="text-danger">*</span></label>
                    <select class="form-select" id="delivery_district_id" name="delivery_district_id" required>
                        <option value="">Seçiniz...</option>
                        <?php foreach ($districts as $district): ?>
                            <option value="<?= $district['id'] ?>"><?= e($district['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="fee_amount" class="form-label">Ücret (TL) <span class="text-danger">*</span></label>
                    <input type="number" class="form-control" id="fee_amount" name="fee_amount" 
                           step="0.01" min="0" placeholder="0.00" required>
                </div>
                <div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Kaydet
                    </button>
                </div>
            </div>
            <div class="mt-2">
                <small class="text-muted">
                    <i class="fas fa-info-circle"></i> Ters yön (Varış → Başlangıç) otomatik olarak aynı ücretle eklenecektir.
                </small>
            </div>
        </form>
    </div>
    
    <!-- Mevcut Ücretler Tablosu -->
    <div class="routes-table">
        <h3><i class="fas fa-list"></i> Mevcut Mesafe Ücretleri (<?= count($routes) ?> rota)</h3>
        <?php if (empty($routes)): ?>
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i> Henüz mesafe ücreti tanımlanmamış.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Başlangıç İlçesi</th>
                            <th>Varış İlçesi</th>
                            <th>Ücret (TL)</th>
                            <th>İşlemler</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($routes as $route): ?>
                            <tr>
                                <td><?= e($route['pickup_district_name']) ?></td>
                                <td><?= e($route['delivery_district_name']) ?></td>
                                <td><strong><?= formatMoney($route['fee_amount']) ?></strong></td>
                                <td>
                                    <button type="button" class="btn-delete" onclick="deleteRoute(<?= $route['id'] ?>)" title="Sil">
                                        <i class="fas fa-trash"></i>
                                    </button>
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

<!-- Excel Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Excel Dosyası Yükle</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="<?= url('admin/route-fees.php') ?>" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="import_excel">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="excel_file" class="form-label">Excel Dosyası</label>
                        <input type="file" class="form-control" id="excel_file" name="excel_file" 
                               accept=".xlsx,.xls" required>
                        <small class="text-muted">
                            Excel dosyası formatı: Başlangıç İlçesi | Varış İlçesi | Ücret (TL)
                        </small>
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> 
                        <strong>Not:</strong> Dosyadaki her satır için ters yön otomatik olarak eklenecektir.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-primary">Yükle</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function deleteRoute(routeId) {
    if (!confirm('Bu mesafe ücretini silmek istediğinizden emin misiniz? Ters yön de silinecektir.')) {
        return;
    }
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '<?= url('admin/route-fees.php') ?>';
    
    const csrfToken = document.createElement('input');
    csrfToken.type = 'hidden';
    csrfToken.name = 'csrf_token';
    csrfToken.value = '<?= csrf_token() ?>';
    form.appendChild(csrfToken);
    
    const action = document.createElement('input');
    action.type = 'hidden';
    action.name = 'action';
    action.value = 'delete_route_fee';
    form.appendChild(action);
    
    const routeIdInput = document.createElement('input');
    routeIdInput.type = 'hidden';
    routeIdInput.name = 'route_id';
    routeIdInput.value = routeId;
    form.appendChild(routeIdInput);
    
    document.body.appendChild(form);
    form.submit();
}
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
