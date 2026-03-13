<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::accountant();

$db = Database::getInstance();

// GET ile delivery_ids gelirse gösterim modu
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['delivery_ids'])) {
    $deliveryIds = array_filter(array_map('intval', explode(',', $_GET['delivery_ids'])));
    
    if (empty($deliveryIds)) {
        setFlash('error', 'Geçersiz sipariş seçimi');
        redirect('accountant/pending-invoices.php');
    }
    
    // Seçilen siparişleri getir
    $placeholders = implode(',', array_fill(0, count($deliveryIds), '?'));
    $deliveries = $db->fetchAll(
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
         WHERE d.id IN ($placeholders)
         AND d.status = 'delivered'
         ORDER BY d.customer_id, d.actual_delivery_time DESC",
        $deliveryIds
    );
    
    if (empty($deliveries)) {
        setFlash('error', 'Seçilen siparişler bulunamadı veya teslim edilmemiş');
        redirect('accountant/pending-invoices.php');
    }
    
    // Müşteri kontrolü - farklı müşterilerden sipariş varsa hata
    $customerIds = array_unique(array_column($deliveries, 'customer_id'));
    if (count($customerIds) > 1) {
        setFlash('error', 'Toplu fatura sadece aynı müşterinin siparişleri için kesilebilir');
        redirect('accountant/pending-invoices.php');
    }
    
    $customer = [
        'id' => $deliveries[0]['customer_id'],
        'name' => $deliveries[0]['customer_name'],
        'company' => $deliveries[0]['customer_company'],
        'email' => $deliveries[0]['customer_email']
    ];
    
    $totalAmount = array_sum(array_column($deliveries, 'delivery_fee'));
    
    $pageTitle = 'Fatura Ekle';
    require_once dirname(__DIR__) . '/layouts/header.php';
    ?>
    
    <!-- Page Header -->
    <div class="admin-page-header">
        <div class="header-content">
            <div class="header-icon">
                <i class="fas fa-file-invoice"></i>
            </div>
            <div class="header-text">
                <h1>Fatura Ekle</h1>
                <p><?= count($deliveries) ?> sipariş için fatura oluştur</p>
            </div>
        </div>
    </div>
    
    <!-- Customer Info -->
    <div class="admin-content-card">
        <div class="customer-info-section">
            <h3>Müşteri Bilgileri</h3>
            <div class="customer-details">
                <div class="detail-item">
                    <span class="label">Müşteri:</span>
                    <span class="value"><?= e($customer['company'] ?: $customer['name']) ?></span>
                </div>
                <div class="detail-item">
                    <span class="label">E-posta:</span>
                    <span class="value"><?= e($customer['email']) ?></span>
                </div>
                <div class="detail-item">
                    <span class="label">Toplam Tutar:</span>
                    <span class="value amount"><?= formatMoney($totalAmount) ?></span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Deliveries List -->
    <div class="admin-content-card">
        <h3>Siparişler</h3>
        <div class="deliveries-table-wrapper">
            <table class="deliveries-list-table">
                <thead>
                    <tr>
                        <th width="5%">#</th>
                        <th width="15%">Tarih</th>
                        <th width="15%">Alış İlçe</th>
                        <th width="15%">Varış İlçe</th>
                        <th width="15%">Ücret</th>
                        <th width="15%">Kurye</th>
                        <th width="20%">Durum</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($deliveries as $delivery): ?>
                        <tr>
                            <td><?= $delivery['id'] ?></td>
                            <td><?= formatDate($delivery['actual_delivery_time'] ?: $delivery['created_at']) ?></td>
                            <td><?= e($delivery['pickup_district'] ?: '-') ?></td>
                            <td><?= e($delivery['delivery_district']) ?></td>
                            <td><?= formatMoney($delivery['delivery_fee']) ?></td>
                            <td><?= e($delivery['courier_name'] ?: '-') ?></td>
                            <td><?= statusBadge($delivery['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="4" style="text-align: right; font-weight: 600;">Toplam:</td>
                        <td style="font-weight: 700; font-size: 1.1rem;"><?= formatMoney($totalAmount) ?></td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
    
    <!-- Invoice Upload Form -->
    <div class="admin-content-card">
        <h3>Fatura Dosyası Yükle</h3>
        <form method="POST" enctype="multipart/form-data" id="invoiceForm">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="customer_id" value="<?= $customer['id'] ?>">
            <input type="hidden" name="delivery_ids" value="<?= implode(',', $deliveryIds) ?>">
            <input type="hidden" name="total_amount" value="<?= $totalAmount ?>">
            
            <div class="form-group">
                <label for="invoice_number" class="form-label">
                    <i class="fas fa-hashtag"></i> Fatura Numarası *
                </label>
                <input type="text" 
                       class="form-control" 
                       id="invoice_number" 
                       name="invoice_number" 
                       required 
                       placeholder="Örn: FAT-2026-001">
            </div>
            
            <div class="form-group">
                <label for="invoice_file" class="form-label">
                    <i class="fas fa-file-pdf"></i> Fatura Dosyası (PDF) *
                </label>
                <input type="file" 
                       class="form-control" 
                       id="invoice_file" 
                       name="invoice_file" 
                       accept=".pdf,.PDF" 
                       required>
                <small class="form-text text-muted">Sadece PDF dosyaları kabul edilir</small>
            </div>
            
            <div class="form-actions">
                <a href="<?= url('accountant/pending-invoices.php') ?>" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Geri Dön
                </a>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Faturayı Kaydet
                </button>
            </div>
        </form>
    </div>
    
    <?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
    <?php
    exit;
}

// POST ile fatura kaydetme
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
        redirect('accountant/pending-invoices.php');
    }
    
    try {
        $customerId = intval($_POST['customer_id']);
        $deliveryIds = array_filter(array_map('intval', explode(',', $_POST['delivery_ids'] ?? '')));
        $invoiceNumber = trim($_POST['invoice_number'] ?? '');
        $totalAmount = floatval($_POST['total_amount'] ?? 0);
        
        if (empty($deliveryIds)) {
            throw new Exception('Sipariş seçilmedi');
        }
        
        if (empty($invoiceNumber)) {
            throw new Exception('Fatura numarası gereklidir');
        }
        
        // Dosya yükleme kontrolü
        if (!isset($_FILES['invoice_file']) || $_FILES['invoice_file']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('Fatura dosyası yüklenemedi');
        }
        
        $file = $_FILES['invoice_file'];
        
        // Dosya tipi kontrolü
        $allowedTypes = ['application/pdf'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        
        if (!in_array($mimeType, $allowedTypes)) {
            throw new Exception('Sadece PDF dosyaları kabul edilir');
        }
        
        // Dosya boyutu kontrolü (max 10MB)
        if ($file['size'] > 10 * 1024 * 1024) {
            throw new Exception('Dosya boyutu 10MB\'dan büyük olamaz');
        }
        
        // Dosya adını güvenli hale getir
        $fileName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $file['name']);
        $fileName = time() . '_' . $fileName;
        $filePath = INVOICE_PATH . '/' . $fileName;
        
        // Dosyayı yükle
        if (!move_uploaded_file($file['tmp_name'], $filePath)) {
            throw new Exception('Dosya kaydedilemedi');
        }
        
        // Relative path (veritabanına kaydetmek için)
        $relativePath = 'uploads/invoices/' . $fileName;
        
        // Invoice oluştur
        $invoiceId = $db->insert(
            "INSERT INTO invoices (customer_id, invoice_number, file_path, file_name, total_amount, uploaded_by) 
             VALUES (?, ?, ?, ?, ?, ?)",
            [
                $customerId,
                $invoiceNumber,
                $relativePath,
                $file['name'],
                $totalAmount,
                $_SESSION['user_id']
            ]
        );
        
        // invoice_deliveries tablosuna kayıtları ekle
        foreach ($deliveryIds as $deliveryId) {
            // Bu sipariş için zaten fatura var mı kontrol et
            $existing = $db->fetchOne(
                "SELECT id FROM invoice_deliveries WHERE delivery_id = ?",
                [$deliveryId]
            );
            
            if (!$existing) {
                $db->insert(
                    "INSERT INTO invoice_deliveries (invoice_id, delivery_id) VALUES (?, ?)",
                    [$invoiceId, $deliveryId]
                );
            }
        }
        
        setFlash('success', 'Fatura başarıyla oluşturuldu');
        // Muhasebeci faturalar sayfasına yönlendir
        redirect('accountant/invoices.php');
        
    } catch (Exception $e) {
        setFlash('error', 'Hata: ' . $e->getMessage());
        redirect('accountant/pending-invoices.php');
    }
}

// Varsayılan yönlendirme
redirect('accountant/pending-invoices.php');
