<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::adminOrOperation();

$db = Database::getInstance();

// Banka logosu yükleme fonksiyonu
function uploadBankLogo($file) {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Dosya yükleme hatası'];
    }
    
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $maxSize = 2 * 1024 * 1024; // 2MB
    $maxWidth = 300;
    $maxHeight = 300;
    
    // Dosya tipi kontrolü
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!in_array($mimeType, $allowedTypes)) {
        return ['success' => false, 'message' => 'Geçersiz dosya türü. Sadece JPEG, PNG, GIF ve WebP formatları kabul edilir.'];
    }
    
    if ($file['size'] > $maxSize) {
        return ['success' => false, 'message' => 'Dosya boyutu çok büyük. Maksimum 2MB olabilir.'];
    }
    
    // Resim boyutlarını kontrol et
    $imageInfo = getimagesize($file['tmp_name']);
    if ($imageInfo === false) {
        return ['success' => false, 'message' => 'Geçersiz resim dosyası'];
    }
    
    $width = $imageInfo[0];
    $height = $imageInfo[1];
    
    if ($width > $maxWidth || $height > $maxHeight) {
        return ['success' => false, 'message' => "Resim boyutu çok büyük. Maksimum {$maxWidth}x{$maxHeight} piksel olmalıdır. (Mevcut: {$width}x{$height})"];
    }
    
    // Logo klasörünü oluştur
    $logoDir = ROOT_PATH . '/public/assets/images/banks';
    if (!file_exists($logoDir)) {
        mkdir($logoDir, 0755, true);
    }
    
    // Dosya uzantısını al
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    if (empty($extension)) {
        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp'
        ];
        $extension = $extensions[$mimeType] ?? 'png';
    }
    
    $logoFileName = 'bank_' . uniqid() . '_' . time() . '.' . strtolower($extension);
    $logoPath = $logoDir . '/' . $logoFileName;
    
    // Dosyayı kaydet
    if (move_uploaded_file($file['tmp_name'], $logoPath)) {
        return [
            'success' => true,
            'file_path' => 'assets/images/banks/' . $logoFileName,
            'file_name' => $logoFileName
        ];
    } else {
        return ['success' => false, 'message' => 'Dosya kaydedilemedi'];
    }
}

// Banka hesabı ekleme/güncelleme/silme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        if ($_POST['action'] === 'add_bank') {
            try {
                $bankLogo = null;
                
                // Logo yükleme kontrolü
                if (isset($_FILES['bank_logo_file']) && $_FILES['bank_logo_file']['error'] === UPLOAD_ERR_OK) {
                    $uploadResult = uploadBankLogo($_FILES['bank_logo_file']);
                    if (!$uploadResult['success']) {
                        setFlash('error', $uploadResult['message']);
                        redirect('admin/bank-accounts.php');
                        exit;
                    }
                    $bankLogo = $uploadResult['file_path'];
                }
                
                $db->insert(
                    "INSERT INTO bank_accounts (bank_name, bank_logo, account_holder, iban, account_number, branch_code, branch_name, is_active, sort_order) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $_POST['bank_name'],
                        $bankLogo,
                        $_POST['account_holder'],
                        $_POST['iban'],
                        $_POST['account_number'] ?? null,
                        $_POST['branch_code'] ?? null,
                        $_POST['branch_name'] ?? null,
                        !empty($_POST['is_active']) ? 1 : 0,
                        intval($_POST['sort_order'] ?? 0)
                    ]
                );
                setFlash('success', 'Banka hesabı eklendi');
            } catch (Exception $e) {
                setFlash('error', 'Hata: ' . $e->getMessage());
            }
        } elseif ($_POST['action'] === 'update_bank') {
            try {
                $bankId = intval($_POST['bank_id']);
                $bankLogo = $_POST['bank_logo_current'] ?? null;
                
                // Yeni logo yükleme kontrolü
                if (isset($_FILES['bank_logo_file']) && $_FILES['bank_logo_file']['error'] === UPLOAD_ERR_OK) {
                    $uploadResult = uploadBankLogo($_FILES['bank_logo_file']);
                    if (!$uploadResult['success']) {
                        setFlash('error', $uploadResult['message']);
                        redirect('admin/bank-accounts.php');
                        exit;
                    }
                    $bankLogo = $uploadResult['file_path'];
                    
                    // Eski logoyu sil
                    $oldBank = $db->fetchOne("SELECT bank_logo FROM bank_accounts WHERE id = ?", [$bankId]);
                    if ($oldBank && !empty($oldBank['bank_logo']) && file_exists(ROOT_PATH . '/public/' . $oldBank['bank_logo'])) {
                        unlink(ROOT_PATH . '/public/' . $oldBank['bank_logo']);
                    }
                }
                
                $db->execute(
                    "UPDATE bank_accounts SET bank_name = ?, bank_logo = ?, account_holder = ?, iban = ?, 
                     account_number = ?, branch_code = ?, branch_name = ?, is_active = ?, sort_order = ? 
                     WHERE id = ?",
                    [
                        $_POST['bank_name'],
                        $bankLogo,
                        $_POST['account_holder'],
                        $_POST['iban'],
                        $_POST['account_number'] ?? null,
                        $_POST['branch_code'] ?? null,
                        $_POST['branch_name'] ?? null,
                        !empty($_POST['is_active']) ? 1 : 0,
                        intval($_POST['sort_order'] ?? 0),
                        $bankId
                    ]
                );
                setFlash('success', 'Banka hesabı güncellendi');
            } catch (Exception $e) {
                setFlash('error', 'Hata: ' . $e->getMessage());
            }
        } elseif ($_POST['action'] === 'delete_bank') {
            try {
                $bankId = intval($_POST['bank_id']);
                
                // Logoyu sil
                $bank = $db->fetchOne("SELECT bank_logo FROM bank_accounts WHERE id = ?", [$bankId]);
                if ($bank && !empty($bank['bank_logo']) && file_exists(ROOT_PATH . '/public/' . $bank['bank_logo'])) {
                    unlink(ROOT_PATH . '/public/' . $bank['bank_logo']);
                }
                
                $db->execute("DELETE FROM bank_accounts WHERE id = ?", [$bankId]);
                setFlash('success', 'Banka hesabı silindi');
            } catch (Exception $e) {
                setFlash('error', 'Hata: ' . $e->getMessage());
            }
        }
    }
    redirect('admin/bank-accounts.php');
}

// Banka hesaplarını getir
$bankAccounts = $db->fetchAll("SELECT * FROM bank_accounts ORDER BY sort_order ASC, bank_name ASC");

$pageTitle = 'Banka Hesapları';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<style>
.bank-accounts-section {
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

.bank-accounts-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 20px;
    margin-bottom: 24px;
}

.bank-card {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 20px;
    transition: all 0.3s ease;
    position: relative;
}

.bank-card:hover {
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    transform: translateY(-2px);
}

.bank-card-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid #e2e8f0;
}

.bank-logo {
    width: 50px;
    height: 50px;
    border-radius: 10px;
    object-fit: contain;
    background: #f8fafc;
    padding: 8px;
    border: 1px solid #e2e8f0;
}

.bank-name {
    flex: 1;
    font-size: 1rem;
    font-weight: 600;
    color: #1a1a1a;
}

.bank-status {
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 0.75rem;
    font-weight: 600;
}

.bank-status.active {
    background: #d1fae5;
    color: #059669;
}

.bank-status.inactive {
    background: #fee2e2;
    color: #dc2626;
}

.bank-info-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 0;
    font-size: 0.85rem;
}

.bank-info-label {
    color: #64748b;
    font-weight: 500;
}

.bank-info-value {
    color: #1e293b;
    font-weight: 600;
    font-family: monospace;
}

.bank-actions {
    display: flex;
    gap: 8px;
    margin-top: 16px;
    padding-top: 16px;
    border-top: 1px solid #e2e8f0;
}

.btn-bank-action {
    flex: 1;
    padding: 8px 12px;
    border-radius: 8px;
    font-size: 0.85rem;
    font-weight: 600;
    border: none;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
}

.btn-edit-bank {
    background: #f8fafc;
    color: #1a1a1a;
    border: 1px solid #e2e8f0;
}

.btn-edit-bank:hover {
    background: #1a1a1a;
    color: white;
}

.btn-delete-bank {
    background: #fee2e2;
    color: #dc2626;
    border: 1px solid #fee2e2;
}

.btn-delete-bank:hover {
    background: #dc2626;
    color: white;
}

.btn-add-bank {
    background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
    color: white;
    padding: 12px 20px;
    border-radius: 10px;
    font-weight: 600;
    border: none;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 24px;
    transition: all 0.3s ease;
}

.btn-add-bank:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(26, 26, 26, 0.3);
    color: white;
}

.modal-bank-form .form-label {
    font-weight: 600;
    color: #374151;
    margin-bottom: 6px;
    font-size: 0.85rem;
}

.modal-bank-form .form-control,
.modal-bank-form .form-select {
    border-radius: 8px;
    border: 1px solid #e2e8f0;
    font-size: 0.9rem;
    padding: 8px 12px;
}

.modal-bank-form .form-control:focus,
.modal-bank-form .form-select:focus {
    border-color: #1a1a1a;
    box-shadow: 0 0 0 3px rgba(26, 26, 26, 0.1);
}

.logo-preview-container {
    text-align: center;
    padding: 12px;
    background: #f8fafc;
    border-radius: 8px;
    border: 1px dashed #cbd5e1;
}

.logo-preview-container img {
    display: block;
    margin: 0 auto;
}

@media (max-width: 768px) {
    .bank-accounts-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="bank-accounts-section">
    <div class="page-header-card">
        <h1>
            <i class="fas fa-university"></i>
            Banka Hesapları Yönetimi
        </h1>
    </div>

    <button class="btn-add-bank" data-bs-toggle="modal" data-bs-target="#addBankModal">
        <i class="fas fa-plus"></i>
        Yeni Banka Hesabı Ekle
    </button>

    <?php if (empty($bankAccounts)): ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i>
            Henüz banka hesabı eklenmemiş. Yukarıdaki butona tıklayarak banka hesabı ekleyebilirsiniz.
        </div>
    <?php else: ?>
        <div class="bank-accounts-grid">
            <?php foreach ($bankAccounts as $bank): ?>
                <div class="bank-card">
                    <div class="bank-card-header">
                        <?php if (!empty($bank['bank_logo'])): ?>
                            <img src="<?= url($bank['bank_logo']) ?>" alt="<?= e($bank['bank_name']) ?>" class="bank-logo">
                        <?php else: ?>
                            <div class="bank-logo" style="display: flex; align-items: center; justify-content: center;">
                                <i class="fas fa-university" style="font-size: 1.5rem; color: #64748b;"></i>
                            </div>
                        <?php endif; ?>
                        <div class="bank-name"><?= e($bank['bank_name']) ?></div>
                        <span class="bank-status <?= $bank['is_active'] ? 'active' : 'inactive' ?>">
                            <?= $bank['is_active'] ? 'Aktif' : 'Pasif' ?>
                        </span>
                    </div>
                    
                    <div class="bank-info-item">
                        <span class="bank-info-label">Hesap Sahibi:</span>
                        <span class="bank-info-value"><?= e($bank['account_holder']) ?></span>
                    </div>
                    <div class="bank-info-item">
                        <span class="bank-info-label">IBAN:</span>
                        <span class="bank-info-value"><?= e($bank['iban']) ?></span>
                    </div>
                    <?php if (!empty($bank['account_number'])): ?>
                    <div class="bank-info-item">
                        <span class="bank-info-label">Hesap No:</span>
                        <span class="bank-info-value"><?= e($bank['account_number']) ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($bank['branch_name'])): ?>
                    <div class="bank-info-item">
                        <span class="bank-info-label">Şube:</span>
                        <span class="bank-info-value"><?= e($bank['branch_name']) ?></span>
                    </div>
                    <?php endif; ?>
                    
                    <div class="bank-actions">
                        <button class="btn-bank-action btn-edit-bank" onclick="editBank(<?= htmlspecialchars(json_encode($bank)) ?>)">
                            <i class="fas fa-edit"></i>
                            Düzenle
                        </button>
                        <button class="btn-bank-action btn-delete-bank" onclick="deleteBank(<?= $bank['id'] ?>, '<?= e($bank['bank_name']) ?>')">
                            <i class="fas fa-trash"></i>
                            Sil
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Add Bank Modal -->
<div class="modal fade" id="addBankModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-plus"></i> Yeni Banka Hesabı Ekle
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" class="modal-bank-form" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="add_bank">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Banka Adı <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="bank_name" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Banka Logosu</label>
                        <input type="file" class="form-control" id="add_bank_logo_file" name="bank_logo_file" accept="image/jpeg,image/png,image/gif,image/webp" onchange="previewLogo(this, 'add_logo_preview')">
                        <small class="text-muted d-block mt-2">
                            <i class="fas fa-info-circle"></i> 
                            Maksimum 300x300 piksel, JPEG, PNG, GIF veya WebP formatında (Maks. 2MB)
                        </small>
                        <div id="add_logo_preview" class="logo-preview-container mt-3" style="display: none;">
                            <img id="add_logo_preview_img" src="" alt="Logo Önizleme" style="max-width: 150px; max-height: 150px; border-radius: 8px; border: 1px solid #e2e8f0;">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Hesap Sahibi <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="account_holder" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">IBAN <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="iban" required placeholder="TR00 0000 0000 0000 0000 0000 00">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Hesap No</label>
                            <input type="text" class="form-control" name="account_number">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Şube Kodu</label>
                            <input type="text" class="form-control" name="branch_code">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Şube Adı</label>
                        <input type="text" class="form-control" name="branch_name">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Sıralama</label>
                            <input type="number" class="form-control" name="sort_order" value="0" min="0">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Durum</label>
                            <select class="form-select" name="is_active">
                                <option value="1">Aktif</option>
                                <option value="0">Pasif</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-primary">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Bank Modal -->
<div class="modal fade" id="editBankModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-edit"></i> Banka Hesabı Düzenle
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" class="modal-bank-form" id="editBankForm" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="update_bank">
                <input type="hidden" name="bank_id" id="edit_bank_id">
                <input type="hidden" name="bank_logo_current" id="edit_bank_logo_current">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Banka Adı <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="bank_name" id="edit_bank_name" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Banka Logosu</label>
                        <div id="edit_current_logo" class="mb-2" style="display: none;">
                            <div style="display: flex; align-items: center; gap: 10px; padding: 8px; background: #f8fafc; border-radius: 8px; margin-bottom: 8px;">
                                <img id="edit_current_logo_img" src="" alt="Mevcut Logo" style="max-width: 60px; max-height: 60px; border-radius: 6px;">
                                <span style="font-size: 0.85rem; color: #64748b;">Mevcut Logo</span>
                            </div>
                        </div>
                        <input type="file" class="form-control" id="edit_bank_logo_file" name="bank_logo_file" accept="image/jpeg,image/png,image/gif,image/webp" onchange="previewLogo(this, 'edit_logo_preview')">
                        <small class="text-muted d-block mt-2">
                            <i class="fas fa-info-circle"></i> 
                            Maksimum 300x300 piksel, JPEG, PNG, GIF veya WebP formatında (Maks. 2MB)
                        </small>
                        <div id="edit_logo_preview" class="logo-preview-container mt-3" style="display: none;">
                            <img id="edit_logo_preview_img" src="" alt="Logo Önizleme" style="max-width: 150px; max-height: 150px; border-radius: 8px; border: 1px solid #e2e8f0;">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Hesap Sahibi <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="account_holder" id="edit_account_holder" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">IBAN <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="iban" id="edit_iban" required placeholder="TR00 0000 0000 0000 0000 0000 00">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Hesap No</label>
                            <input type="text" class="form-control" name="account_number" id="edit_account_number">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Şube Kodu</label>
                            <input type="text" class="form-control" name="branch_code" id="edit_branch_code">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Şube Adı</label>
                        <input type="text" class="form-control" name="branch_name" id="edit_branch_name">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Sıralama</label>
                            <input type="number" class="form-control" name="sort_order" id="edit_sort_order" min="0">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Durum</label>
                            <select class="form-select" name="is_active" id="edit_is_active">
                                <option value="1">Aktif</option>
                                <option value="0">Pasif</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-primary">Güncelle</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const BASE_URL = '<?= url("") ?>';

function previewLogo(input, previewId) {
    const previewContainer = document.getElementById(previewId);
    const previewImg = document.getElementById(previewId + '_img');
    
    if (input.files && input.files[0]) {
        const file = input.files[0];
        
        // Dosya boyutu kontrolü (2MB)
        if (file.size > 2 * 1024 * 1024) {
            alert('Dosya boyutu çok büyük. Maksimum 2MB olabilir.');
            input.value = '';
            previewContainer.style.display = 'none';
            return;
        }
        
        const reader = new FileReader();
        reader.onload = function(e) {
            previewImg.src = e.target.result;
            previewContainer.style.display = 'block';
            
            // Resim boyutunu kontrol et
            const img = new Image();
            img.onload = function() {
                if (this.width > 300 || this.height > 300) {
                    alert(`Resim boyutu çok büyük. Maksimum 300x300 piksel olmalıdır. (Mevcut: ${this.width}x${this.height})`);
                    input.value = '';
                    previewContainer.style.display = 'none';
                }
            };
            img.src = e.target.result;
        };
        reader.readAsDataURL(file);
    } else {
        previewContainer.style.display = 'none';
    }
}

function editBank(bank) {
    document.getElementById('edit_bank_id').value = bank.id;
    document.getElementById('edit_bank_name').value = bank.bank_name || '';
    document.getElementById('edit_bank_logo_current').value = bank.bank_logo || '';
    document.getElementById('edit_account_holder').value = bank.account_holder || '';
    document.getElementById('edit_iban').value = bank.iban || '';
    document.getElementById('edit_account_number').value = bank.account_number || '';
    document.getElementById('edit_branch_code').value = bank.branch_code || '';
    document.getElementById('edit_branch_name').value = bank.branch_name || '';
    document.getElementById('edit_sort_order').value = bank.sort_order || 0;
    document.getElementById('edit_is_active').value = bank.is_active || 0;
    
    // Mevcut logo gösterimi
    const currentLogoDiv = document.getElementById('edit_current_logo');
    const currentLogoImg = document.getElementById('edit_current_logo_img');
    const logoFileInput = document.getElementById('edit_bank_logo_file');
    const logoPreview = document.getElementById('edit_logo_preview');
    
    if (bank.bank_logo) {
        const logoPath = bank.bank_logo.startsWith('/') ? bank.bank_logo.substring(1) : bank.bank_logo;
        currentLogoImg.src = BASE_URL + logoPath;
        currentLogoDiv.style.display = 'block';
    } else {
        currentLogoDiv.style.display = 'none';
    }
    
    // Önizleme ve dosya input'unu sıfırla
    logoFileInput.value = '';
    logoPreview.style.display = 'none';
    
    const modal = new bootstrap.Modal(document.getElementById('editBankModal'));
    modal.show();
}

function deleteBank(bankId, bankName) {
    if (!confirm('"' + bankName + '" banka hesabını silmek istediğinize emin misiniz?')) {
        return;
    }
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="delete_bank">
        <input type="hidden" name="bank_id" value="${bankId}">
    `;
    document.body.appendChild(form);
    form.submit();
}
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
