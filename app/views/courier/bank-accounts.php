<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::courier();

$courierModel = new Courier();
$courier = $courierModel->findByUserId($_SESSION['user_id']);
$db = Database::getInstance();

// Banka hesabı ekleme/silme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        if ($_POST['action'] === 'add_account') {
            // Varsayılan hesap varsa diğerlerini kaldır
            if (!empty($_POST['is_default'])) {
                $db->execute(
                    "UPDATE courier_bank_accounts SET is_default = 0 WHERE courier_id = ?",
                    [$courier['id']]
                );
            }
            
            $db->insert(
                "INSERT INTO courier_bank_accounts 
                 (courier_id, bank_name, iban, account_holder, is_default) 
                 VALUES (?, ?, ?, ?, ?)",
                [
                    $courier['id'],
                    $_POST['bank_name'],
                    $_POST['iban'],
                    $_POST['account_holder'],
                    !empty($_POST['is_default']) ? 1 : 0
                ]
            );
            
            setFlash('success', 'Banka hesabı eklendi');
        } elseif ($_POST['action'] === 'delete_account') {
            $accountId = intval($_POST['account_id']);
            $db->execute(
                "DELETE FROM courier_bank_accounts WHERE id = ? AND courier_id = ?",
                [$accountId, $courier['id']]
            );
            setFlash('success', 'Banka hesabı silindi');
        } elseif ($_POST['action'] === 'set_default') {
            $accountId = intval($_POST['account_id']);
            $db->execute("UPDATE courier_bank_accounts SET is_default = 0 WHERE courier_id = ?", [$courier['id']]);
            $db->execute("UPDATE courier_bank_accounts SET is_default = 1 WHERE id = ? AND courier_id = ?", [$accountId, $courier['id']]);
            setFlash('success', 'Varsayılan hesap güncellendi');
        }
    }
    redirect('courier/bank-accounts.php');
}

$bankAccounts = $courierModel->getBankAccounts($courier['id']);

$pageTitle = 'Banka Hesaplarım';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="courier-app-page">
    <!-- Mobil Header -->
    <div class="mobile-page-header bank-header">
        <div class="page-header-content">
            <div class="page-header-icon">
                <i class="fas fa-university"></i>
            </div>
            <div class="page-header-text">
                <h1>Banka Hesaplarım</h1>
                <p><?= count($bankAccounts) ?> kayıtlı hesap</p>
            </div>
        </div>
        <button class="add-btn" onclick="openAddModal()">
            <i class="fas fa-plus"></i>
        </button>
    </div>

    <!-- Bilgi Kartı -->
    <div class="info-banner">
        <div class="info-icon">
            <i class="fas fa-info-circle"></i>
        </div>
        <div class="info-text">
            Kazançlarınız varsayılan banka hesabınıza aktarılacaktır.
        </div>
    </div>

    <?php if (empty($bankAccounts)): ?>
    <!-- Boş Durum -->
    <div class="mobile-empty-state">
        <div class="empty-animation">
            <i class="fas fa-university"></i>
        </div>
        <h3>Banka Hesabı Yok</h3>
        <p>Ödemelerinizi alabilmek için banka hesabı ekleyin</p>
        <button class="btn-add-account" onclick="openAddModal()">
            <i class="fas fa-plus"></i>
            Hesap Ekle
        </button>
    </div>
    <?php else: ?>
    <!-- Hesap Listesi -->
    <div class="bank-accounts-list">
        <?php foreach ($bankAccounts as $account): ?>
        <div class="bank-account-card <?= $account['is_default'] ? 'default' : '' ?>">
            <?php if ($account['is_default']): ?>
            <div class="default-ribbon">
                <i class="fas fa-star"></i> Varsayılan
            </div>
            <?php endif; ?>
            
            <div class="bank-card-header">
                <div class="bank-logo">
                    <i class="fas fa-university"></i>
                </div>
                <div class="bank-name"><?= e($account['bank_name']) ?></div>
            </div>
            
            <div class="bank-card-body">
                <div class="iban-display">
                    <span class="iban-label">IBAN</span>
                    <span class="iban-value"><?= e($account['iban']) ?></span>
                </div>
                <div class="holder-display">
                    <span class="holder-label">Hesap Sahibi</span>
                    <span class="holder-value"><?= e($account['account_holder']) ?></span>
                </div>
            </div>
            
            <div class="bank-card-actions">
                <?php if (!$account['is_default']): ?>
                <form method="POST" class="action-form">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="set_default">
                    <input type="hidden" name="account_id" value="<?= $account['id'] ?>">
                    <button type="submit" class="btn-set-default">
                        <i class="fas fa-star"></i>
                        Varsayılan Yap
                    </button>
                </form>
                <?php endif; ?>
                <button class="btn-delete-account" onclick="deleteAccount(<?= $account['id'] ?>)">
                    <i class="fas fa-trash"></i>
                </button>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    
    <!-- Yeni Hesap Ekle Butonu -->
    <button class="btn-floating-add" onclick="openAddModal()">
        <i class="fas fa-plus"></i>
    </button>
    <?php endif; ?>
</div>

<!-- Banka Hesabı Ekleme Modal -->
<div class="mobile-modal" id="addBankModal">
    <div class="modal-overlay" onclick="closeAddModal()"></div>
    <div class="modal-sheet">
        <div class="modal-handle"></div>
        <div class="modal-header">
            <h3>Yeni Banka Hesabı</h3>
            <button class="modal-close" onclick="closeAddModal()">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form method="POST" class="modal-form">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="add_account">
            
            <div class="form-group">
                <label>Banka Adı</label>
                <select name="bank_name" required class="mobile-select">
                    <option value="">Banka Seçin</option>
                    <option value="Ziraat Bankası">Ziraat Bankası</option>
                    <option value="İş Bankası">İş Bankası</option>
                    <option value="Garanti BBVA">Garanti BBVA</option>
                    <option value="Yapı Kredi">Yapı Kredi</option>
                    <option value="Akbank">Akbank</option>
                    <option value="QNB Finansbank">QNB Finansbank</option>
                    <option value="Halkbank">Halkbank</option>
                    <option value="Vakıfbank">Vakıfbank</option>
                    <option value="Denizbank">Denizbank</option>
                    <option value="ING Bank">ING Bank</option>
                    <option value="Enpara">Enpara</option>
                    <option value="Papara">Papara</option>
                    <option value="Diğer">Diğer</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>IBAN</label>
                <input type="text" name="iban" required class="mobile-input" 
                       placeholder="TR00 0000 0000 0000 0000 0000 00"
                       maxlength="32">
            </div>
            
            <div class="form-group">
                <label>Hesap Sahibi</label>
                <input type="text" name="account_holder" required class="mobile-input" 
                       value="<?= e($_SESSION['user_name']) ?>" readonly>
                <span class="input-hint">Ad Soyad otomatik doldurulmuştur</span>
            </div>
            
            <div class="form-group">
                <label class="checkbox-label">
                    <input type="checkbox" name="is_default" value="1">
                    <span class="checkbox-custom"></span>
                    <span class="checkbox-text">Varsayılan hesap olarak ayarla</span>
                </label>
            </div>
            
            <button type="submit" class="btn-submit-account">
                <i class="fas fa-check"></i>
                Hesap Ekle
            </button>
        </form>
    </div>
</div>

<style>
/* =============================================
   KURYE BANKA HESAPLARIM - MOBİL TASARIM
   ============================================= */

.courier-app-page {
    padding: 0;
    min-height: 100vh;
    background: #f5f6fa;
    overflow-x: hidden;
    padding-bottom: 100px;
    width: 100%;
    box-sizing: border-box;
}

.mobile-page-header {
    background: linear-gradient(135deg, #2d2d2d 0%, #1a1a1a 100%);
    padding: 24px 30px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    width: 100vw;
    position: relative;
    left: 50%;
    right: 50%;
    margin-left: -50vw;
    margin-right: -50vw;
    margin-top: 0;
    margin-bottom: 20px;
    color: white;
    box-sizing: border-box;
}

.mobile-page-header.bank-header {
    background: linear-gradient(135deg, #2d2d2d 0%, #1a1a1a 100%);
}

.page-header-content {
    display: flex;
    align-items: center;
    gap: 15px;
}

.page-header-icon {
    width: 50px;
    height: 50px;
    background: rgba(255,255,255,0.2);
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.page-header-text h1 {
    font-size: 22px;
    font-weight: 700;
    margin: 0;
}

.page-header-text p {
    font-size: 13px;
    margin: 0;
    opacity: 0.9;
}

.add-btn {
    width: 44px;
    height: 44px;
    background: rgba(255,255,255,0.2);
    border: none;
    border-radius: 12px;
    color: white;
    font-size: 18px;
    cursor: pointer;
}

/* Bilgi Banner */
.info-banner {
    display: flex;
    align-items: center;
    gap: 12px;
    background: #f1f5f9;
    padding: 14px 16px;
    border-radius: 12px;
    margin-bottom: 20px;
}

.info-banner .info-icon {
    color: #475569;
    font-size: 18px;
}

.info-banner .info-text {
    font-size: 13px;
    color: #64748b;
}

/* Boş Durum */
.mobile-empty-state {
    text-align: center;
    padding: 50px 30px;
    background: white;
    border-radius: 20px;
}

.empty-animation {
    width: 90px;
    height: 90px;
    background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 20px;
    font-size: 36px;
    color: #64748b;
}

.mobile-empty-state h3 {
    font-size: 18px;
    color: #333;
    margin: 0 0 8px;
}

.mobile-empty-state p {
    color: #6c757d;
    margin: 0 0 24px;
    font-size: 14px;
}

.btn-add-account {
    padding: 16px 32px;
    background: linear-gradient(135deg, #1a1a1a 0%, #333333 100%);
    color: white;
    border: none;
    border-radius: 14px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 10px;
}

/* Hesap Listesi */
.bank-accounts-list {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

/* Banka Hesap Kartı */
.bank-account-card {
    background: white;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 2px 15px rgba(0,0,0,0.06);
    position: relative;
}

.bank-account-card.default {
    border: 2px solid #475569;
}

.default-ribbon {
    position: absolute;
    top: 12px;
    right: 12px;
    background: linear-gradient(135deg, #374151 0%, #1f2937 100%);
    color: white;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 5px;
}

.bank-card-header {
    padding: 20px 20px 0;
    display: flex;
    align-items: center;
    gap: 14px;
}

.bank-logo {
    width: 50px;
    height: 50px;
    background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
    color: #475569;
}

.bank-name {
    font-size: 18px;
    font-weight: 600;
    color: #333;
}

.bank-card-body {
    padding: 20px;
}

.iban-display, .holder-display {
    margin-bottom: 12px;
}

.iban-display:last-child, .holder-display:last-child {
    margin-bottom: 0;
}

.iban-label, .holder-label {
    display: block;
    font-size: 11px;
    color: #6c757d;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 4px;
}

.iban-value {
    font-size: 14px;
    font-weight: 600;
    color: #333;
    font-family: 'Courier New', monospace;
    letter-spacing: 1px;
}

.holder-value {
    font-size: 15px;
    color: #495057;
}

.bank-card-actions {
    display: flex;
    gap: 10px;
    padding: 0 20px 20px;
}

.action-form {
    flex: 1;
}

.btn-set-default {
    width: 100%;
    padding: 12px 16px;
    background: #f1f5f9;
    color: #374151;
    border: none;
    border-radius: 12px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.btn-delete-account {
    width: 48px;
    height: 48px;
    background: #ffebee;
    color: #e74c3c;
    border: none;
    border-radius: 12px;
    font-size: 16px;
    cursor: pointer;
}

/* Floating Add Button */
.btn-floating-add {
    position: fixed;
    bottom: 100px;
    right: 20px;
    width: 60px;
    height: 60px;
    background: linear-gradient(135deg, #1a1a1a 0%, #333333 100%);
    color: white;
    border: none;
    border-radius: 50%;
    font-size: 24px;
    cursor: pointer;
    box-shadow: 0 4px 20px rgba(52, 152, 219, 0.4);
    z-index: 100;
}

/* Mobil Modal */
.mobile-modal {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 1050;
    display: none;
}

.mobile-modal.show {
    display: block;
}

.modal-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.5);
}

.modal-sheet {
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    background: white;
    border-radius: 24px 24px 0 0;
    padding: 20px;
    padding-bottom: calc(20px + env(safe-area-inset-bottom));
    max-height: 90vh;
    overflow-y: auto;
    transform: translateY(100%);
    transition: transform 0.3s ease;
}

.mobile-modal.show .modal-sheet {
    transform: translateY(0);
}

.modal-handle {
    width: 40px;
    height: 4px;
    background: #dee2e6;
    border-radius: 2px;
    margin: 0 auto 16px;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
}

.modal-header h3 {
    font-size: 20px;
    font-weight: 600;
    margin: 0;
}

.modal-close {
    width: 36px;
    height: 36px;
    background: #f1f3f4;
    border: none;
    border-radius: 50%;
    font-size: 16px;
    color: #6c757d;
    cursor: pointer;
}

/* Form Styles */
.modal-form {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.form-group label {
    display: block;
    font-size: 13px;
    font-weight: 500;
    color: #333;
    margin-bottom: 8px;
}

.mobile-input, .mobile-select {
    width: 100%;
    padding: 16px;
    border: 2px solid #e9ecef;
    border-radius: 14px;
    font-size: 16px;
    transition: all 0.2s ease;
    -webkit-appearance: none;
}

.mobile-input:focus, .mobile-select:focus {
    outline: none;
    border-color: #1a1a1a;
}

.input-hint {
    font-size: 12px;
    color: #6c757d;
    margin-top: 6px;
    display: block;
}

/* Checkbox */
.checkbox-label {
    display: flex;
    align-items: center;
    gap: 12px;
    cursor: pointer;
}

.checkbox-label input {
    display: none;
}

.checkbox-custom {
    width: 24px;
    height: 24px;
    border: 2px solid #dee2e6;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s ease;
}

.checkbox-label input:checked + .checkbox-custom {
    background: #1a1a1a;
    border-color: #1a1a1a;
}

.checkbox-label input:checked + .checkbox-custom::after {
    content: '✓';
    color: white;
    font-size: 14px;
}

.checkbox-text {
    font-size: 14px;
    color: #495057;
}

.btn-submit-account {
    width: 100%;
    padding: 18px;
    background: linear-gradient(135deg, #1a1a1a 0%, #333333 100%);
    color: white;
    border: none;
    border-radius: 14px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    margin-top: 10px;
}

/* Responsive */
@media (min-width: 768px) {
    .courier-app-page {
        max-width: 600px;
        margin: 0 auto;
    }
    
    .mobile-page-header {
        margin: -20px -20px 20px -20px;
        border-radius: 0 0 24px 24px;
    }
    
    .btn-floating-add {
        bottom: 30px;
    }
}
</style>

<script>
function openAddModal() {
    document.getElementById('addBankModal').classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeAddModal() {
    document.getElementById('addBankModal').classList.remove('show');
    document.body.style.overflow = '';
}

function deleteAccount(accountId) {
    if (!confirm('Banka hesabını silmek istediğinize emin misiniz?')) {
        return;
    }
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="delete_account">
        <input type="hidden" name="account_id" value="${accountId}">
    `;
    document.body.appendChild(form);
    form.submit();
}

// Escape tuşuna basınca modal'ı kapat
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeAddModal();
    }
});
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
