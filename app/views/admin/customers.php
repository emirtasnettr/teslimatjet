<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::adminOrOperation();

$customerModel = new Customer();
$db = Database::getInstance();

// Müşteri ekleme ve kredi işlemleri
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        if ($_POST['action'] === 'add_customer') {
            $userModel = new User();
            
            $email = $_POST['email'] ?? '';
            $password = $_POST['password'] ?? '';
            $fullName = $_POST['full_name'] ?? '';
            $phone = $_POST['phone'] ?? '';
            $registrationType = $_POST['registration_type'] ?? 'individual';
            
            // E-posta kontrolü
            if ($userModel->findByEmail($email)) {
                setFlash('error', 'Bu e-posta adresi zaten kullanılıyor');
            } else {
                // Kullanıcı oluştur
                $userId = $userModel->create([
                    'email' => $email,
                    'password' => $password,
                    'role' => 'customer',
                    'full_name' => $fullName,
                    'phone' => $phone
                ]);
                
                // Müşteri kaydı oluştur
                $customerData = [
                    'registration_type' => $registrationType
                ];
                
                if (in_array($registrationType, ['corporate', 'sole_proprietorship', 'limited', 'anonymous'])) {
                    $customerData['company_name'] = $_POST['company_name'] ?? null;
                    $customerData['tax_office'] = $_POST['tax_office'] ?? null;
                    $customerData['tax_number'] = $_POST['tax_number'] ?? null;
                    $customerData['authorized_person'] = $_POST['authorized_person'] ?? null;
                    $customerData['authorized_phone'] = $_POST['authorized_phone'] ?? null;
                    $customerData['authorized_email'] = $_POST['authorized_email'] ?? null;
                }
                
                $customerModel->create($userId, $customerData);
                setFlash('success', 'Müşteri başarıyla eklendi');
            }
        } else {
            $customerId = intval($_POST['customer_id']);
            
            if ($_POST['action'] === 'toggle_credit') {
                $enabled = intval($_POST['credit_enabled']);
                $customerModel->updateCreditStatus($customerId, $enabled);
                setFlash('success', 'Pul özelliği güncellendi');
            } elseif ($_POST['action'] === 'toggle_debt') {
                $enabled = intval($_POST['debt_enabled']);
                $customerModel->updateDebtStatus($customerId, $enabled);
                setFlash('success', 'Cari özelliği güncellendi');
            } elseif ($_POST['action'] === 'add_credit') {
                $amount = floatval($_POST['amount']);
                $customerModel->addCredit($customerId, $amount);
                setFlash('success', 'Pul eklendi');
            } elseif ($_POST['action'] === 'deduct_credit') {
                $amount = floatval($_POST['amount']);
                if ($customerModel->deductCredit($customerId, $amount)) {
                    setFlash('success', 'Pul düşüldü');
                } else {
                    setFlash('error', 'Yetersiz bakiye');
                }
            }
        }
    }
    $pageParam = isset($_GET['page']) && $_GET['page'] > 1 ? '?page=' . $_GET['page'] : '';
    redirect('admin/customers.php' . $pageParam);
}

// Sayfalama parametreleri
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = 25;
$offset = ($page - 1) * $perPage;

// Toplam müşteri sayısını al
$totalCustomers = $db->fetchOne("SELECT COUNT(*) as total FROM customers")['total'];

// Sayfalandırılmış müşteri listesi
$customers = $db->fetchAll(
    "SELECT c.*, u.email, u.full_name, u.phone 
     FROM customers c 
     JOIN users u ON c.user_id = u.id 
     ORDER BY c.created_at DESC
     LIMIT ? OFFSET ?",
    [$perPage, $offset]
);

// Toplam sayfa sayısı
$totalPages = ceil($totalCustomers / $perPage);

// İstatistikler (tüm müşteriler üzerinden - veritabanından direkt al)
$activeCredit = $db->fetchOne("SELECT COUNT(*) as total FROM customers WHERE credit_enabled = 1")['total'];
$activeDebt = $db->fetchOne("SELECT COUNT(*) as total FROM customers WHERE debt_enabled = 1")['total'];
$totalBalanceResult = $db->fetchOne("SELECT SUM(credit_balance) as total FROM customers");
$totalBalance = floatval($totalBalanceResult['total'] ?? 0);
$corporateCount = $db->fetchOne("SELECT COUNT(*) as total FROM customers WHERE registration_type != 'individual'")['total'];

$pageTitle = 'Müşteri Yönetimi';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Page Header -->
<div class="admin-page-header">
    <div class="header-content">
        <div class="header-icon">
            <i class="fas fa-users"></i>
        </div>
        <div class="header-text">
            <h1>Müşteri Yönetimi</h1>
            <p>Tüm müşterilerinizi görüntüleyin ve yönetin</p>
        </div>
    </div>
    <button class="btn-add-new" data-bs-toggle="modal" data-bs-target="#addCustomerModal">
        <i class="fas fa-plus"></i>
        <span>Yeni Müşteri</span>
    </button>
</div>

<!-- Stats Row -->
<div class="admin-stats-row">
    <div class="admin-stat-card">
        <div class="stat-icon blue">
            <i class="fas fa-users"></i>
        </div>
        <div class="stat-content">
            <span class="stat-number"><?= $totalCustomers ?></span>
            <span class="stat-label">Toplam Müşteri</span>
        </div>
    </div>
    <div class="admin-stat-card">
        <div class="stat-icon green">
            <i class="fas fa-credit-card"></i>
        </div>
        <div class="stat-content">
            <span class="stat-number"><?= $activeCredit ?></span>
            <span class="stat-label">Pul Aktif</span>
        </div>
    </div>
    <div class="admin-stat-card">
        <div class="stat-icon orange">
            <i class="fas fa-file-invoice-dollar"></i>
        </div>
        <div class="stat-content">
            <span class="stat-number"><?= $activeDebt ?></span>
            <span class="stat-label">Cari Aktif</span>
        </div>
    </div>
    <div class="admin-stat-card">
        <div class="stat-icon purple">
            <i class="fas fa-wallet"></i>
        </div>
        <div class="stat-content">
            <span class="stat-number"><?= formatMoney($totalBalance) ?></span>
            <span class="stat-label">Toplam Bakiye</span>
        </div>
    </div>
</div>

<!-- Customers Table -->
<div class="admin-table-card">
    <div class="table-card-header">
        <div class="header-left">
            <i class="fas fa-list"></i>
            <h3>Müşteri Listesi</h3>
        </div>
        <div class="header-right">
            <div class="search-box">
                <i class="fas fa-search"></i>
                <input type="text" id="customerSearch" placeholder="Müşteri ara..." onkeyup="filterCustomers()">
            </div>
        </div>
    </div>
    
    <div class="table-responsive">
        <table class="admin-table" id="customersTable">
            <thead>
                <tr>
                    <th width="60">ID</th>
                    <th>Müşteri</th>
                    <th>E-posta</th>
                    <th>Tür</th>
                    <th>Cari</th>
                    <th>Pul</th>
                    <th>Bakiye</th>
                    <th width="100">İşlem</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($customers as $customer): 
                    $types = [
                        'individual' => ['Bireysel', 'user', 'blue'],
                        'corporate' => ['Kurumsal', 'building', 'purple'],
                        'sole_proprietorship' => ['Şahıs', 'store', 'orange'],
                        'limited' => ['Limited', 'landmark', 'green'],
                        'anonymous' => ['Anonim', 'city', 'gray']
                    ];
                    $type = $types[$customer['registration_type']] ?? [$customer['registration_type'], 'user', 'gray'];
                ?>
                    <tr class="customer-row">
                        <td>
                            <span class="id-badge">#<?= $customer['id'] ?></span>
                        </td>
                        <td>
                            <div class="customer-cell-compact">
                                <span class="customer-name"><?= e($customer['full_name']) ?></span>
                                <?php if ($customer['company_name']): ?>
                                    <span class="customer-company"><?= e($customer['company_name']) ?></span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <span class="customer-email-cell"><?= e($customer['email']) ?></span>
                        </td>
                        <td>
                            <span class="type-badge <?= $type[2] ?>">
                                <i class="fas fa-<?= $type[1] ?>"></i>
                                <?= $type[0] ?>
                            </span>
                        </td>
                        <td>
                            <form method="POST" style="display: inline;" onsubmit="return confirm('Cari özelliğini <?= !empty($customer['debt_enabled']) ? 'kapatmak' : 'aktif etmek' ?> istediğinizden emin misiniz?');">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="action" value="toggle_debt">
                                <input type="hidden" name="customer_id" value="<?= $customer['id'] ?>">
                                <input type="hidden" name="debt_enabled" value="<?= !empty($customer['debt_enabled']) ? 0 : 1 ?>">
                                <button type="submit" class="feature-toggle-btn <?= !empty($customer['debt_enabled']) ? 'active' : 'inactive' ?>" title="<?= !empty($customer['debt_enabled']) ? 'Cari Özelliği Aktif - Kapatmak için tıklayın' : 'Cari Özelliği Kapalı - Aktif etmek için tıklayın' ?>">
                                    <i class="fas fa-<?= !empty($customer['debt_enabled']) ? 'check-circle' : 'times-circle' ?>"></i>
                                    <?= !empty($customer['debt_enabled']) ? 'Aktif' : 'Kapalı' ?>
                                </button>
                            </form>
                        </td>
                        <td>
                            <form method="POST" style="display: inline;" onsubmit="return confirm('Pul özelliğini <?= $customer['credit_enabled'] ? 'kapatmak' : 'aktif etmek' ?> istediğinizden emin misiniz?');">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="action" value="toggle_credit">
                                <input type="hidden" name="customer_id" value="<?= $customer['id'] ?>">
                                <input type="hidden" name="credit_enabled" value="<?= $customer['credit_enabled'] ? 0 : 1 ?>">
                                <button type="submit" class="feature-toggle-btn <?= $customer['credit_enabled'] ? 'active' : 'inactive' ?>" title="<?= $customer['credit_enabled'] ? 'Pul Özelliği Aktif - Kapatmak için tıklayın' : 'Pul Özelliği Kapalı - Aktif etmek için tıklayın' ?>">
                                    <i class="fas fa-<?= $customer['credit_enabled'] ? 'check-circle' : 'times-circle' ?>"></i>
                                    <?= $customer['credit_enabled'] ? 'Aktif' : 'Kapalı' ?>
                                </button>
                            </form>
                        </td>
                        <td>
                            <span class="balance-amount"><?= formatMoney($customer['credit_balance']) ?></span>
                        </td>
                        <td>
                            <div class="action-buttons">
                                <button class="action-btn wallet" title="Pul İşlemleri"
                                        onclick="showCustomerModal(<?= $customer['id'] ?>, '<?= e($customer['full_name']) ?>', <?= $customer['credit_enabled'] ?>, <?= $customer['credit_balance'] ?>)">
                                    <i class="fas fa-wallet"></i>
                                </button>
                                <a href="<?= url('admin/customer-detail.php?id=' . $customer['id']) ?>" 
                                   class="action-btn view" title="Detay Görüntüle">
                                    <i class="fas fa-eye"></i>
                                </a>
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
            Sayfa <?= $page ?> / <?= $totalPages ?> (Toplam <?= $totalCustomers ?> müşteri)
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Yeni Müşteri Ekleme Modal -->
<div class="modal fade" id="addCustomerModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content custom-modal">
            <div class="modal-header custom-modal-header">
                <div class="modal-header-icon">
                    <i class="fas fa-user-plus"></i>
                </div>
                <h5 class="modal-title">Yeni Müşteri Ekle</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="addCustomerForm">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="add_customer">
                <div class="modal-body custom-modal-body">
                    <div class="form-section">
                        <h6 class="section-title"><i class="fas fa-building"></i> Kayıt Bilgileri</h6>
                        <div class="mb-4">
                            <label class="form-label-custom">Kayıt Türü</label>
                            <select class="form-select form-select-lg" id="add_registration_type" name="registration_type" required onchange="toggleCompanyFieldsAdd()">
                                <option value="individual">Bireysel</option>
                                <option value="corporate">Kurumsal</option>
                                <option value="sole_proprietorship">Şahıs İşletmesi</option>
                                <option value="limited">Limited Şirket</option>
                                <option value="anonymous">Anonim Şirket</option>
                            </select>
                        </div>
                        
                        <div id="add_companyFields" style="display:none;">
                            <div class="mb-3">
                                <label class="form-label-custom">Firma Ünvanı</label>
                                <input type="text" class="form-control" id="add_company_name" name="company_name">
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label-custom">Vergi Dairesi</label>
                                    <input type="text" class="form-control" id="add_tax_office" name="tax_office">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label-custom">Vergi Numarası</label>
                                    <input type="text" class="form-control" id="add_tax_number" name="tax_number">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label-custom">Yetkili Kişi</label>
                                <input type="text" class="form-control" id="add_authorized_person" name="authorized_person">
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label-custom">Yetkili Telefon</label>
                                    <input type="text" class="form-control" id="add_authorized_phone" name="authorized_phone">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label-custom">Yetkili E-posta</label>
                                    <input type="email" class="form-control" id="add_authorized_email" name="authorized_email">
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-section">
                        <h6 class="section-title"><i class="fas fa-user"></i> Kişisel Bilgiler</h6>
                        <div class="mb-3">
                            <label class="form-label-custom">Ad Soyad *</label>
                            <input type="text" class="form-control form-control-lg" id="add_full_name" name="full_name" required>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label-custom">E-posta *</label>
                                <input type="email" class="form-control" id="add_email" name="email" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label-custom">Telefon</label>
                                <input type="text" class="form-control" id="add_phone" name="phone">
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label-custom">Şifre *</label>
                            <input type="password" class="form-control" id="add_password" name="password" required minlength="6">
                            <small class="text-muted">Minimum 6 karakter</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer custom-modal-footer">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn-modal-save">
                        <i class="fas fa-check"></i> Müşteri Ekle
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Müşteri Pul Modal -->
<div class="modal fade" id="customerModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content custom-modal">
            <div class="modal-header custom-modal-header purple">
                <div class="modal-header-icon">
                    <i class="fas fa-wallet"></i>
                </div>
                <h5 class="modal-title">Pul İşlemleri</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="customerForm">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" id="customer_action">
                <input type="hidden" name="customer_id" id="customer_id">
                <div class="modal-body custom-modal-body">
                    <div class="customer-modal-header">
                        <h4 id="customer_name_display"></h4>
                        <div class="current-balance-display">
                            <span class="label">Mevcut Bakiye</span>
                            <span class="amount" id="current_balance"></span>
                        </div>
                    </div>
                    
                    <div class="credit-toggle-section">
                        <span class="toggle-label">Pul Hesabı</span>
                        <button type="button" class="credit-toggle-btn" id="toggle_credit_btn" onclick="toggleCredit()">
                            <span id="credit_status_text"></span>
                        </button>
                    </div>
                    
                    <div class="credit-actions-grid">
                        <div class="credit-action-card add">
                            <div class="action-header">
                                <i class="fas fa-plus-circle"></i>
                                <span>Pul Ekle</span>
                            </div>
                            <input type="number" class="form-control" id="credit_amount_add" placeholder="0.00" step="0.01" min="0">
                            <button type="button" class="btn-credit-action add" onclick="addCredit()">
                                <i class="fas fa-plus"></i> Ekle
                            </button>
                        </div>
                        <div class="credit-action-card deduct">
                            <div class="action-header">
                                <i class="fas fa-minus-circle"></i>
                                <span>Pul Düş</span>
                            </div>
                            <input type="number" class="form-control" id="credit_amount_deduct" placeholder="0.00" step="0.01" min="0">
                            <button type="button" class="btn-credit-action deduct" onclick="deductCredit()">
                                <i class="fas fa-minus"></i> Düş
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let currentCustomerCreditEnabled = false;
let currentCustomerBalance = 0;

function filterCustomers() {
    const search = document.getElementById('customerSearch').value.toLowerCase();
    const rows = document.querySelectorAll('#customersTable tbody tr');
    
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(search) ? '' : 'none';
    });
}

function showCustomerModal(customerId, customerName, creditEnabled, balance) {
    document.getElementById('customer_id').value = customerId;
    document.getElementById('customer_name_display').textContent = customerName;
    currentCustomerCreditEnabled = creditEnabled;
    currentCustomerBalance = balance;
    document.getElementById('current_balance').textContent = balance.toFixed(2) + ' ₺';
    
    updateCreditButton();
    
    new bootstrap.Modal(document.getElementById('customerModal')).show();
}

function toggleCredit() {
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="toggle_credit">
        <input type="hidden" name="customer_id" value="${document.getElementById('customer_id').value}">
        <input type="hidden" name="credit_enabled" value="${currentCustomerCreditEnabled ? 0 : 1}">
    `;
    document.body.appendChild(form);
    form.submit();
}

function addCredit() {
    const amount = parseFloat(document.getElementById('credit_amount_add').value);
    if (!amount || amount <= 0) {
        alert('Lütfen geçerli bir tutar girin');
        return;
    }
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="add_credit">
        <input type="hidden" name="customer_id" value="${document.getElementById('customer_id').value}">
        <input type="hidden" name="amount" value="${amount}">
    `;
    document.body.appendChild(form);
    form.submit();
}

function deductCredit() {
    const amount = parseFloat(document.getElementById('credit_amount_deduct').value);
    if (!amount || amount <= 0) {
        alert('Lütfen geçerli bir tutar girin');
        return;
    }
    
    if (amount > currentCustomerBalance) {
        alert('Yetersiz bakiye');
        return;
    }
    
    if (!confirm('Pulu düşmek istediğinize emin misiniz?')) {
        return;
    }
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="deduct_credit">
        <input type="hidden" name="customer_id" value="${document.getElementById('customer_id').value}">
        <input type="hidden" name="amount" value="${amount}">
    `;
    document.body.appendChild(form);
    form.submit();
}

function updateCreditButton() {
    const btn = document.getElementById('toggle_credit_btn');
    const text = document.getElementById('credit_status_text');
    
    if (currentCustomerCreditEnabled) {
        btn.className = 'credit-toggle-btn active';
        text.textContent = 'Aktif - Kapatmak için tıkla';
    } else {
        btn.className = 'credit-toggle-btn inactive';
        text.textContent = 'Kapalı - Açmak için tıkla';
    }
}

function toggleCompanyFieldsAdd() {
    const type = document.getElementById('add_registration_type').value;
    const fields = document.getElementById('add_companyFields');
    fields.style.display = (type !== 'individual') ? 'block' : 'none';
}

// Modal kapandığında formu temizle
document.getElementById('addCustomerModal').addEventListener('hidden.bs.modal', function() {
    document.getElementById('addCustomerForm').reset();
    document.getElementById('add_companyFields').style.display = 'none';
});
</script>

<style>
.feature-toggle-btn {
    padding: 6px 12px;
    border: none;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
}

.feature-toggle-btn.active {
    background: #27ae60;
    color: white;
}

.feature-toggle-btn.active:hover {
    background: #229954;
    transform: translateY(-1px);
    box-shadow: 0 2px 6px rgba(39, 174, 96, 0.3);
}

.feature-toggle-btn.inactive {
    background: #e74c3c;
    color: white;
}

.feature-toggle-btn.inactive:hover {
    background: #c0392b;
    transform: translateY(-1px);
    box-shadow: 0 2px 6px rgba(231, 76, 60, 0.3);
}

.feature-toggle-btn i {
    font-size: 14px;
}

@media (max-width: 768px) {
    .feature-toggle-btn {
        font-size: 11px;
        padding: 5px 10px;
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

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
