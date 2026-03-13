<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::admin();

$userModel = new User();
$db = Database::getInstance();

// Kullanıcı işlemleri
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        $userId = intval($_POST['user_id'] ?? 0);
        
        if ($_POST['action'] === 'update_user') {
            // Email güncellemesi
            $newEmail = trim($_POST['email'] ?? '');
            if (!empty($newEmail)) {
                $currentUser = $userModel->findById($userId);
                if ($currentUser && $currentUser['email'] !== $newEmail) {
                    if (!$userModel->updateEmail($userId, $newEmail)) {
                        setFlash('error', 'Bu e-posta adresi zaten kullanılıyor');
                        redirect('admin/users.php');
                        return;
                    }
                }
            }
            
            // Ad soyad ve telefon güncellemesi
            $userModel->update($userId, [
                'full_name' => $_POST['full_name'] ?? '',
                'phone' => $_POST['phone'] ?? null
            ]);
            
            // Şifre değiştirildiyse güncelle
            if (!empty($_POST['password'])) {
                $userModel->updatePassword($userId, $_POST['password']);
            }
            
            // Rol değiştirildiyse güncelle
            if (isset($_POST['role'])) {
                $userModel->updateRole($userId, $_POST['role']);
            }
            
            setFlash('success', 'Kullanıcı başarıyla güncellendi');
        } elseif ($_POST['action'] === 'toggle_active') {
            $isActive = intval($_POST['is_active']);
            $userModel->updateStatus($userId, $isActive);
            setFlash('success', $isActive ? 'Kullanıcı aktif edildi' : 'Kullanıcı pasif edildi');
        }
    }
    redirect('admin/users.php');
}

// Kurye ve müşteriler hariç diğer kullanıcıları al
$users = $db->fetchAll(
    "SELECT * FROM users 
     WHERE role NOT IN ('courier', 'customer')
     ORDER BY 
         CASE role
             WHEN 'admin' THEN 1
             WHEN 'operation_manager' THEN 2
             WHEN 'operation_specialist' THEN 3
             WHEN 'accountant' THEN 4
             ELSE 5
         END,
         full_name"
);

// Rol etiketleri
$roleLabels = [
    'admin' => ['Admin', 'user-shield', 'red'],
    'operation_manager' => ['Operasyon Yöneticisi', 'user-tie', 'blue'],
    'operation_specialist' => ['Operasyon Uzmanı', 'user-cog', 'green'],
    'accountant' => ['Muhasebe Uzmanı', 'calculator', 'purple']
];

// İstatistikler
$totalUsers = count($users);
$activeUsers = count(array_filter($users, fn($u) => $u['is_active']));
$adminCount = count(array_filter($users, fn($u) => $u['role'] === 'admin'));
$operationCount = count(array_filter($users, fn($u) => in_array($u['role'], ['operation_manager', 'operation_specialist'])));

$pageTitle = 'Kullanıcı Yönetimi';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Page Header -->
<div class="admin-page-header">
    <div class="header-content">
        <div class="header-icon">
            <i class="fas fa-user-shield"></i>
        </div>
        <div class="header-text">
            <h1>Kullanıcı Yönetimi</h1>
            <p>Sistem kullanıcılarını görüntüleyin ve yönetin</p>
        </div>
    </div>
</div>

<!-- Stats Row -->
<div class="admin-stats-row">
    <div class="admin-stat-card">
        <div class="stat-icon blue">
            <i class="fas fa-users"></i>
        </div>
        <div class="stat-content">
            <span class="stat-number"><?= $totalUsers ?></span>
            <span class="stat-label">Toplam Kullanıcı</span>
        </div>
    </div>
    <div class="admin-stat-card">
        <div class="stat-icon green">
            <i class="fas fa-check-circle"></i>
        </div>
        <div class="stat-content">
            <span class="stat-number"><?= $activeUsers ?></span>
            <span class="stat-label">Aktif Kullanıcı</span>
        </div>
    </div>
    <div class="admin-stat-card">
        <div class="stat-icon red">
            <i class="fas fa-user-shield"></i>
        </div>
        <div class="stat-content">
            <span class="stat-number"><?= $adminCount ?></span>
            <span class="stat-label">Admin</span>
        </div>
    </div>
    <div class="admin-stat-card">
        <div class="stat-icon purple">
            <i class="fas fa-user-tie"></i>
        </div>
        <div class="stat-content">
            <span class="stat-number"><?= $operationCount ?></span>
            <span class="stat-label">Operasyon</span>
        </div>
    </div>
</div>

<!-- Users Table -->
<div class="admin-table-card">
    <div class="table-card-header">
        <div class="header-left">
            <i class="fas fa-list"></i>
            <h3>Kullanıcı Listesi</h3>
        </div>
        <div class="header-right">
            <div class="search-box">
                <i class="fas fa-search"></i>
                <input type="text" id="userSearch" placeholder="Kullanıcı ara..." onkeyup="filterUsers()">
            </div>
        </div>
    </div>
    
    <div class="table-responsive">
        <table class="admin-table" id="usersTable">
            <thead>
                <tr>
                    <th width="60">ID</th>
                    <th>Kullanıcı</th>
                    <th>E-posta</th>
                    <th>Telefon</th>
                    <th>Rol</th>
                    <th>Durum</th>
                    <th width="120">İşlem</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $user): 
                    $role = $roleLabels[$user['role']] ?? ['Bilinmeyen', 'user', 'gray'];
                ?>
                    <tr class="user-row">
                        <td>
                            <span class="id-badge">#<?= $user['id'] ?></span>
                        </td>
                        <td>
                            <div class="customer-cell-compact">
                                <span class="customer-name"><?= e($user['full_name']) ?></span>
                            </div>
                        </td>
                        <td>
                            <span class="customer-email-cell"><?= e($user['email']) ?></span>
                        </td>
                        <td>
                            <span><?= e($user['phone'] ?? '-') ?></span>
                        </td>
                        <td>
                            <span class="type-badge <?= $role[2] ?>">
                                <i class="fas fa-<?= $role[1] ?>"></i>
                                <?= $role[0] ?>
                            </span>
                        </td>
                        <td>
                            <form method="POST" style="display: inline;" onsubmit="return confirm('Kullanıcıyı <?= $user['is_active'] ? 'pasif' : 'aktif' ?> etmek istediğinizden emin misiniz?');">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="action" value="toggle_active">
                                <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                <input type="hidden" name="is_active" value="<?= $user['is_active'] ? 0 : 1 ?>">
                                <button type="submit" class="feature-toggle-btn <?= $user['is_active'] ? 'active' : 'inactive' ?>" title="<?= $user['is_active'] ? 'Aktif - Pasif etmek için tıklayın' : 'Pasif - Aktif etmek için tıklayın' ?>">
                                    <i class="fas fa-<?= $user['is_active'] ? 'check-circle' : 'times-circle' ?>"></i>
                                    <?= $user['is_active'] ? 'Aktif' : 'Pasif' ?>
                                </button>
                            </form>
                        </td>
                        <td>
                            <div class="action-buttons">
                                <button class="action-btn edit" title="Düzenle"
                                        data-user-id="<?= $user['id'] ?>"
                                        data-user-name="<?= e($user['full_name']) ?>"
                                        data-user-email="<?= e($user['email']) ?>"
                                        data-user-phone="<?= e($user['phone'] ?? '') ?>"
                                        data-user-role="<?= e($user['role']) ?>"
                                        onclick="editUser(this)">
                                    <i class="fas fa-edit"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Edit User Modal -->
<div class="modal fade" id="editUserModal" tabindex="-1" aria-labelledby="editUserModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editUserModalLabel">
                    <i class="fas fa-edit"></i> Kullanıcı Düzenle
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" id="editUserForm">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="update_user">
                <input type="hidden" name="user_id" id="edit_user_id">
                
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="edit_full_name" class="form-label">Ad Soyad <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="edit_full_name" name="full_name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="edit_email" class="form-label">E-posta <span class="text-danger">*</span></label>
                        <input type="email" class="form-control" id="edit_email" name="email" required>
                        <small class="text-muted">E-posta adresi giriş için kullanılır</small>
                    </div>
                    
                    <div class="mb-3">
                        <label for="edit_phone" class="form-label">Telefon</label>
                        <input type="text" class="form-control" id="edit_phone" name="phone" placeholder="5551234567">
                    </div>
                    
                    <div class="mb-3">
                        <label for="edit_role" class="form-label">Rol <span class="text-danger">*</span></label>
                        <select class="form-select" id="edit_role" name="role" required>
                            <option value="admin">Admin</option>
                            <option value="operation_manager">Operasyon Yöneticisi</option>
                            <option value="operation_specialist">Operasyon Uzmanı</option>
                            <option value="accountant">Muhasebe Uzmanı</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label for="edit_password" class="form-label">Yeni Şifre</label>
                        <input type="password" class="form-control" id="edit_password" name="password" placeholder="Değiştirmek istemiyorsanız boş bırakın">
                        <small class="text-muted">Şifreyi değiştirmek istemiyorsanız boş bırakın</small>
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

<script>
function filterUsers() {
    const input = document.getElementById('userSearch');
    const filter = input.value.toLowerCase();
    const table = document.getElementById('usersTable');
    const rows = table.getElementsByTagName('tr');
    
    for (let i = 1; i < rows.length; i++) {
        const row = rows[i];
        const text = row.textContent || row.innerText;
        if (text.toLowerCase().indexOf(filter) > -1) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    }
}

function editUser(button) {
    const userId = button.getAttribute('data-user-id');
    const userName = button.getAttribute('data-user-name');
    const userEmail = button.getAttribute('data-user-email');
    const userPhone = button.getAttribute('data-user-phone');
    const userRole = button.getAttribute('data-user-role');
    
    document.getElementById('edit_user_id').value = userId;
    document.getElementById('edit_full_name').value = userName;
    document.getElementById('edit_email').value = userEmail;
    document.getElementById('edit_phone').value = userPhone || '';
    document.getElementById('edit_role').value = userRole;
    document.getElementById('edit_password').value = '';
    
    const modalElement = document.getElementById('editUserModal');
    const modal = new bootstrap.Modal(modalElement);
    modal.show();
}
</script>

<style>
.feature-toggle-btn {
    padding: 6px 12px;
    border: none;
    border-radius: 6px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.feature-toggle-btn.active {
    background: #10b981;
    color: white;
}

.feature-toggle-btn.inactive {
    background: #ef4444;
    color: white;
}

.feature-toggle-btn:hover {
    opacity: 0.9;
    transform: translateY(-1px);
}

.action-btn.edit {
    background: #3b82f6;
    color: white;
}

.action-btn.edit:hover {
    background: #2563eb;
}
</style>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
