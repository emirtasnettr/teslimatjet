<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::adminOrOperation();

$courierModel = new Courier();
$db = Database::getInstance();

// Ödeme ekleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        if ($_POST['action'] === 'add_payment') {
            $courierId = intval($_POST['courier_id']);
            $amount = floatval($_POST['amount']);
            $paymentDate = $_POST['payment_date'];
            $notes = trim($_POST['notes'] ?? '');
            
            if ($amount <= 0) {
                setFlash('error', 'Ödeme tutarı 0\'dan büyük olmalıdır');
            } else {
                try {
                    // Kurye kontrolü
                    $courier = $courierModel->findById($courierId);
                    if (!$courier) {
                        throw new Exception('Kurye bulunamadı');
                    }
                    
                    // Bekleyen bakiyeyi kontrol et
                    if ($amount > $courier['pending_balance']) {
                        setFlash('error', 'Ödeme tutarı bekleyen bakiyeden fazla olamaz');
                    } else {
                        // Dekont yükleme
                        $receiptPath = null;
                        $receiptFilename = null;
                        
                        if (isset($_FILES['receipt']) && $_FILES['receipt']['error'] === UPLOAD_ERR_OK) {
                            $uploadDir = ROOT_PATH . '/public/uploads/courier-payments/';
                            if (!file_exists($uploadDir)) {
                                mkdir($uploadDir, 0755, true);
                            }
                            
                            $fileExtension = strtolower(pathinfo($_FILES['receipt']['name'], PATHINFO_EXTENSION));
                            $allowedExtensions = ['jpg', 'jpeg', 'png', 'pdf'];
                            
                            if (!in_array($fileExtension, $allowedExtensions)) {
                                throw new Exception('Geçersiz dosya formatı. Sadece JPG, PNG ve PDF dosyaları yüklenebilir.');
                            }
                            
                            $filename = 'receipt_' . $courierId . '_' . time() . '_' . rand(1000, 9999) . '.' . $fileExtension;
                            $filepath = $uploadDir . $filename;
                            
                            if (move_uploaded_file($_FILES['receipt']['tmp_name'], $filepath)) {
                                $receiptPath = 'uploads/courier-payments/' . $filename;
                                $receiptFilename = $_FILES['receipt']['name'];
                            } else {
                                throw new Exception('Dosya yüklenemedi');
                            }
                        }
                        
                        // Ödeme kaydı oluştur
                        $paymentId = $db->insert(
                            "INSERT INTO courier_payments 
                            (courier_id, amount, payment_date, receipt_path, receipt_filename, notes, created_by) 
                            VALUES (?, ?, ?, ?, ?, ?, ?)",
                            [
                                $courierId,
                                $amount,
                                $paymentDate,
                                $receiptPath,
                                $receiptFilename,
                                $notes ?: null,
                                $_SESSION['user_id']
                            ]
                        );
                        
                        // Kurye bakiyesini güncelle
                        $newPendingBalance = $courier['pending_balance'] - $amount;
                        $db->execute(
                            "UPDATE couriers SET pending_balance = ? WHERE id = ?",
                            [$newPendingBalance, $courierId]
                        );
                        
                        setFlash('success', 'Ödeme başarıyla eklendi');
                    }
                } catch (Exception $e) {
                    setFlash('error', $e->getMessage());
                }
            }
        }
    }
    redirect('admin/courier-payments.php');
}

// Sayfalama parametreleri
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = 25;
$offset = ($page - 1) * $perPage;

// Filtreleme
$courierFilter = isset($_GET['courier_id']) ? intval($_GET['courier_id']) : 0;
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

// Tüm kuryeleri al
$allCouriers = $courierModel->getAll();

// Ödemeleri al
$sql = "SELECT cp.*, 
               c.id as courier_id, u.full_name as courier_name, u.phone as courier_phone,
               creator.full_name as created_by_name
        FROM courier_payments cp
        JOIN couriers c ON cp.courier_id = c.id
        JOIN users u ON c.user_id = u.id
        LEFT JOIN users creator ON cp.created_by = creator.id
        WHERE 1=1";
        
$params = [];

if ($courierFilter > 0) {
    $sql .= " AND cp.courier_id = ?";
    $params[] = $courierFilter;
}

if (!empty($dateFrom)) {
    $sql .= " AND cp.payment_date >= ?";
    $params[] = $dateFrom;
}

if (!empty($dateTo)) {
    $sql .= " AND cp.payment_date <= ?";
    $params[] = $dateTo;
}

$sql .= " ORDER BY cp.payment_date DESC, cp.created_at DESC LIMIT ? OFFSET ?";
$params[] = $perPage;
$params[] = $offset;

$payments = $db->fetchAll($sql, $params);

// Toplam kayıt sayısı
$totalSql = "SELECT COUNT(*) as total FROM courier_payments cp WHERE 1=1";
$totalParams = [];

if ($courierFilter > 0) {
    $totalSql .= " AND cp.courier_id = ?";
    $totalParams[] = $courierFilter;
}

if (!empty($dateFrom)) {
    $totalSql .= " AND cp.payment_date >= ?";
    $totalParams[] = $dateFrom;
}

if (!empty($dateTo)) {
    $totalSql .= " AND cp.payment_date <= ?";
    $totalParams[] = $dateTo;
}

$totalCount = $db->fetchOne($totalSql, $totalParams)['total'];
$totalPages = ceil($totalCount / $perPage);

// İstatistikler
$totalPaid = $db->fetchOne(
    "SELECT COALESCE(SUM(amount), 0) as total FROM courier_payments" . 
    ($courierFilter > 0 ? " WHERE courier_id = ?" : ""),
    $courierFilter > 0 ? [$courierFilter] : []
)['total'];

$pageTitle = 'Kurye Ödemeleri';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="admin-page">
    <div class="admin-page-header">
        <div class="admin-page-title">
            <h1><i class="fas fa-money-bill-wave"></i> Kurye Ödemeleri</h1>
            <p>Kurye ödemelerini yönetin ve takip edin</p>
        </div>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addPaymentModal">
            <i class="fas fa-plus"></i> Yeni Ödeme
        </button>
    </div>

    <!-- İstatistikler -->
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <div class="stat-icon bg-primary">
                                <i class="fas fa-money-bill-wave"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h6 class="text-muted mb-1">Toplam Ödenen</h6>
                            <h4 class="mb-0"><?= formatMoney($totalPaid) ?></h4>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <div class="stat-icon bg-success">
                                <i class="fas fa-list"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h6 class="text-muted mb-1">Toplam Ödeme</h6>
                            <h4 class="mb-0"><?= $totalCount ?></h4>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <div class="stat-icon bg-info">
                                <i class="fas fa-users"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h6 class="text-muted mb-1">Toplam Kurye</h6>
                            <h4 class="mb-0"><?= count($allCouriers) ?></h4>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filtreler -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Kurye</label>
                    <select name="courier_id" class="form-select">
                        <option value="0">Tümü</option>
                        <?php foreach ($allCouriers as $courier): ?>
                            <option value="<?= $courier['id'] ?>" <?= $courierFilter == $courier['id'] ? 'selected' : '' ?>>
                                <?= e($courier['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Başlangıç Tarihi</label>
                    <input type="date" name="date_from" class="form-control" value="<?= e($dateFrom) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Bitiş Tarihi</label>
                    <input type="date" name="date_to" class="form-control" value="<?= e($dateTo) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-filter"></i> Filtrele
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Ödemeler Listesi -->
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Kurye</th>
                            <th>Tutar</th>
                            <th>Ödeme Tarihi</th>
                            <th>Dekont</th>
                            <th>Notlar</th>
                            <th>Oluşturan</th>
                            <th>İşlem</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($payments)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">
                                    <i class="fas fa-inbox fa-2x mb-2"></i>
                                    <p class="mb-0">Henüz ödeme kaydı bulunmamaktadır.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($payments as $index => $payment): ?>
                                <tr>
                                    <td><?= ($page - 1) * $perPage + $index + 1 ?></td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="avatar-sm me-2">
                                                <i class="fas fa-user"></i>
                                            </div>
                                            <div>
                                                <div class="fw-semibold"><?= e($payment['courier_name']) ?></div>
                                                <small class="text-muted"><?= e($payment['courier_phone']) ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="fw-bold text-success"><?= formatMoney($payment['amount']) ?></td>
                                    <td><?= formatDate($payment['payment_date'], 'd.m.Y') ?></td>
                                    <td>
                                        <?php if ($payment['receipt_path']): ?>
                                            <a href="<?= url($payment['receipt_path']) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                                                <i class="fas fa-file-pdf"></i> Görüntüle
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($payment['notes']): ?>
                                            <span class="text-muted" title="<?= e($payment['notes']) ?>">
                                                <?= mb_substr($payment['notes'], 0, 30) . (mb_strlen($payment['notes']) > 30 ? '...' : '') ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e($payment['created_by_name']) ?></td>
                                    <td>
                                        <a href="<?= url('admin/courier-detail.php?id=' . $payment['courier_id']) ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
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
                                <a class="page-link" href="?page=<?= $page - 1 ?>&courier_id=<?= $courierFilter ?>&date_from=<?= e($dateFrom) ?>&date_to=<?= e($dateTo) ?>">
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
                                <a class="page-link" href="?page=<?= $i ?>&courier_id=<?= $courierFilter ?>&date_from=<?= e($dateFrom) ?>&date_to=<?= e($dateTo) ?>">
                                    <?= $i ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        
                        <?php if ($page < $totalPages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?= $page + 1 ?>&courier_id=<?= $courierFilter ?>&date_from=<?= e($dateFrom) ?>&date_to=<?= e($dateTo) ?>">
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
        </div>
    </div>
</div>

<!-- Ödeme Ekleme Modal -->
<div class="modal fade" id="addPaymentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Yeni Ödeme Ekle</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="add_payment">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="payment_courier_id" class="form-label">Kurye <span class="text-danger">*</span></label>
                        <select class="form-select" id="payment_courier_id" name="courier_id" required>
                            <option value="">Seçiniz...</option>
                            <?php foreach ($allCouriers as $courier): ?>
                                <option value="<?= $courier['id'] ?>" 
                                        data-balance="<?= $courier['pending_balance'] ?>"
                                        data-name="<?= e($courier['full_name']) ?>">
                                    <?= e($courier['full_name']) ?> 
                                    (Bekleyen: <?= formatMoney($courier['pending_balance']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div id="courier_balance_info" class="mt-2 text-muted" style="display: none;">
                            <small>Bekleyen Bakiye: <span id="courier_balance_amount" class="fw-bold"></span></small>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="payment_amount" class="form-label">Tutar (₺) <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" id="payment_amount" name="amount" 
                               step="0.01" min="0.01" required>
                    </div>
                    <div class="mb-3">
                        <label for="payment_date" class="form-label">Ödeme Tarihi <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" id="payment_date" name="payment_date" 
                               value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="payment_receipt" class="form-label">Dekont</label>
                        <input type="file" class="form-control" id="payment_receipt" name="receipt" 
                               accept=".jpg,.jpeg,.png,.pdf">
                        <small class="text-muted">JPG, PNG veya PDF formatında (Maks: 5MB)</small>
                    </div>
                    <div class="mb-3">
                        <label for="payment_notes" class="form-label">Notlar</label>
                        <textarea class="form-control" id="payment_notes" name="notes" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-primary">Ödeme Ekle</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    // Select2'yi başlat
    $('#payment_courier_id').select2({
        theme: 'bootstrap-5',
        placeholder: 'Kurye seçiniz...',
        allowClear: true,
        dropdownParent: $('#addPaymentModal'),
        language: {
            noResults: function() {
                return "Kurye bulunamadı";
            },
            searching: function() {
                return "Aranıyor...";
            }
        }
    });
    
    // Kurye seçildiğinde bakiyeyi güncelle
    $('#payment_courier_id').on('change', function() {
        updateCourierBalance(this.value);
    });
    
    // Modal açıldığında Select2'yi yeniden başlat
    $('#addPaymentModal').on('shown.bs.modal', function() {
        $('#payment_courier_id').select2({
            theme: 'bootstrap-5',
            placeholder: 'Kurye seçiniz...',
            allowClear: true,
            dropdownParent: $('#addPaymentModal'),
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
    $('#addPaymentModal').on('hidden.bs.modal', function() {
        if ($('#payment_courier_id').hasClass('select2-hidden-accessible')) {
            $('#payment_courier_id').select2('destroy');
            $('#payment_courier_id').val('').trigger('change');
        }
        document.getElementById('courier_balance_info').style.display = 'none';
        document.getElementById('payment_amount').value = '';
        document.getElementById('payment_amount').removeAttribute('max');
    });
});

function updateCourierBalance(courierId) {
    const select = document.getElementById('payment_courier_id');
    const option = select.querySelector('option[value="' + courierId + '"]');
    
    if (!option) {
        document.getElementById('courier_balance_info').style.display = 'none';
        return;
    }
    
    const balance = parseFloat(option.getAttribute('data-balance')) || 0;
    const infoDiv = document.getElementById('courier_balance_info');
    const balanceSpan = document.getElementById('courier_balance_amount');
    
    if (courierId && balance > 0) {
        balanceSpan.textContent = balance.toFixed(2).replace('.', ',') + ' ₺';
        infoDiv.style.display = 'block';
        
        // Maksimum tutarı ayarla
        const amountInput = document.getElementById('payment_amount');
        amountInput.setAttribute('max', balance);
    } else {
        infoDiv.style.display = 'none';
        const amountInput = document.getElementById('payment_amount');
        amountInput.removeAttribute('max');
    }
}

// Form gönderiminde tutar kontrolü
document.querySelector('#addPaymentModal form').addEventListener('submit', function(e) {
    const courierId = document.getElementById('payment_courier_id').value;
    const amount = parseFloat(document.getElementById('payment_amount').value);
    
    if (!courierId) {
        e.preventDefault();
        alert('Lütfen bir kurye seçiniz!');
        return false;
    }
    
    const option = document.querySelector('#payment_courier_id option[value="' + courierId + '"]');
    if (option) {
        const balance = parseFloat(option.getAttribute('data-balance')) || 0;
        
        if (amount > balance) {
            e.preventDefault();
            alert('Ödeme tutarı bekleyen bakiyeden fazla olamaz!');
            return false;
        }
    }
});
</script>

<style>
.stat-icon {
    width: 50px;
    height: 50px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 1.5rem;
}
.avatar-sm {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 0.875rem;
}
</style>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
