<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../config/config.php';
}

AuthMiddleware::check();

$userModel = new User();
$user = currentUser();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        $userModel->update($user['id'], [
            'full_name' => $_POST['full_name'],
            'phone' => $_POST['phone'] ?? null
        ]);
        setFlash('success', 'Profil güncellendi');
        redirect('profile.php');
    }
}

$pageTitle = 'Profil';
require_once dirname(__DIR__) . '/views/layouts/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-user-edit"></i> Profil Bilgileri</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    
                    <div class="mb-3">
                        <label for="email" class="form-label">E-posta</label>
                        <input type="email" class="form-control" id="email" value="<?= e($user['email']) ?>" disabled>
                        <small class="text-muted">E-posta değiştirilemez</small>
                    </div>
                    
                    <div class="mb-3">
                        <label for="full_name" class="form-label">Ad Soyad *</label>
                        <input type="text" class="form-control" id="full_name" name="full_name" 
                               value="<?= e($user['full_name']) ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="phone" class="form-label">Telefon</label>
                        <input type="text" class="form-control" id="phone" name="phone" 
                               value="<?= e($user['phone'] ?? '') ?>">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Rol</label>
                        <input type="text" class="form-control" value="<?= e($user['role']) ?>" disabled>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Kaydet
                    </button>
                </form>
            </div>
        </div>
        
        <!-- Bildirim Ayarları -->
        <div class="card mt-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-bell"></i> Bildirim Ayarları</h5>
            </div>
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <h6 class="mb-1">Push Bildirimleri</h6>
                        <p class="text-muted mb-0 small" id="notification-status">Durum kontrol ediliyor...</p>
                    </div>
                    <div>
                        <button type="button" class="btn btn-primary" id="enable-notifications-btn" style="display:none;">
                            <i class="fas fa-bell"></i> İzin Ver
                        </button>
                        <span class="badge bg-success" id="notifications-enabled-badge" style="display:none;">
                            <i class="fas fa-check"></i> Aktif
                        </span>
                        <span class="badge bg-secondary" id="notifications-blocked-badge" style="display:none;">
                            <i class="fas fa-ban"></i> Engellendi
                        </span>
                    </div>
                </div>
                <hr>
                <div class="small text-muted">
                    <i class="fas fa-info-circle"></i> 
                    Bildirimleri açarak yeni teslimatlar, durum güncellemeleri ve önemli bilgilerden anında haberdar olabilirsiniz.
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const statusText = document.getElementById('notification-status');
    const enableBtn = document.getElementById('enable-notifications-btn');
    const enabledBadge = document.getElementById('notifications-enabled-badge');
    const blockedBadge = document.getElementById('notifications-blocked-badge');
    
    // OneSignal yüklü mü kontrol et
    if (typeof OneSignalDeferred === 'undefined') {
        statusText.textContent = 'Bildirim servisi yüklenemedi';
        return;
    }
    
    // Bildirim durumunu kontrol et
    function checkNotificationStatus() {
        OneSignalDeferred.push(async function(OneSignal) {
            const permission = OneSignal.Notifications.permission;
            
            if (permission) {
                statusText.textContent = 'Bildirimler açık';
                enabledBadge.style.display = 'inline-block';
                enableBtn.style.display = 'none';
                blockedBadge.style.display = 'none';
            } else {
                // Tarayıcı izni kontrol et
                if (Notification.permission === 'denied') {
                    statusText.textContent = 'Bildirimler tarayıcı ayarlarından engellenmiş';
                    blockedBadge.style.display = 'inline-block';
                    enableBtn.style.display = 'none';
                    enabledBadge.style.display = 'none';
                } else {
                    statusText.textContent = 'Bildirimler kapalı';
                    enableBtn.style.display = 'inline-block';
                    enabledBadge.style.display = 'none';
                    blockedBadge.style.display = 'none';
                }
            }
        });
    }
    
    // İzin ver butonuna tıklanınca
    enableBtn.addEventListener('click', function() {
        enableBtn.disabled = true;
        enableBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> İzin isteniyor...';
        
        OneSignalDeferred.push(async function(OneSignal) {
            try {
                await OneSignal.Notifications.requestPermission();
                setTimeout(checkNotificationStatus, 500);
            } catch(error) {
                console.error('Bildirim izni hatası:', error);
                statusText.textContent = 'Bir hata oluştu, tekrar deneyin';
            }
            enableBtn.disabled = false;
            enableBtn.innerHTML = '<i class="fas fa-bell"></i> İzin Ver';
        });
    });
    
    // Sayfa yüklenince durumu kontrol et
    setTimeout(checkNotificationStatus, 1000);
});
</script>

<?php require_once dirname(__DIR__) . '/views/layouts/footer.php'; ?>
