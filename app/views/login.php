<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../config/config.php';
}

AuthMiddleware::guest();

$db = Database::getInstance();
$logoPath = null;
$siteTitle = 'Point Kurye';

try {
    $logoSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'logo_path'");
    if ($logoSetting && file_exists(ROOT_PATH . '/public/' . $logoSetting['setting_value'])) {
        $logoPath = $logoSetting['setting_value'];
    }
    
    $titleSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'site_title'");
    if ($titleSetting && !empty($titleSetting['setting_value'])) {
        $siteTitle = $titleSetting['setting_value'];
    }
} catch (Exception $e) {
    // Hata durumunda varsayılan değerleri kullan
}

$error = '';
$errorResetUrl = '';

// Hızlı giriş hesapları (rol => [email, şifre])
$quickAccounts = [
    'admin'      => ['admin@pointkurye.com', '123456'],
    'kurye'      => ['kurye@pointkurye.com', '123456'],
    'musteri'   => ['musteri@pointkurye.com', '123456'],
    'muhasebeci' => ['muhasebe@pointhub.com.tr', 'muhasebe123'],
    'operasyon_yoneticisi' => ['operasyon.yoneticisi@pointkurye.com', '123456'],
    'operasyon_uzmani' => ['operasyon.uzmani@pointkurye.com', '123456'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Güvenlik hatası. Lütfen tekrar deneyin.';
    } else {
        $userModel = new User();
        $email = $_POST['email'] ?? '';
        $password = $_POST['password'] ?? '';
        $quick = $_POST['quick'] ?? '';
        if ($quick !== '' && isset($quickAccounts[$quick])) {
            $email = $quickAccounts[$quick][0];
            $password = $quickAccounts[$quick][1];
        }
        if ($userModel->login($email, $password)) {
            redirect('dashboard.php');
        } else {
            $error = 'E-posta veya şifre hatalı!';
            $errorResetUrl = url('reset-data.php?confirm=yes');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Giriş Yap - Point Kurye</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
</head>
<body>
    <div class="login-page">
        <div class="login-container">
            <div class="login-card">
                <div class="login-header">
                    <?php if ($logoPath): ?>
                        <img src="<?= urlWithCache($logoPath) ?>" alt="<?= e($siteTitle) ?>" class="login-logo">
                    <?php else: ?>
                        <span class="login-logo-text"><?= e($siteTitle) ?></span>
                    <?php endif; ?>
                </div>
                
                <div class="login-body">
                    <?php if ($error): ?>
                        <div class="login-alert alert-danger">
                            <i class="fas fa-exclamation-circle"></i>
                            <?= e($error) ?>
                            <?php if (!empty($errorResetUrl)): ?>
                                <br><br>
                                <a href="<?= e($errorResetUrl) ?>" class="login-reset-link">Hesapları oluşturmak için buraya tıklayın</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" action="<?= e(url('login.php')) ?>" class="login-form">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        
                        <div class="form-group">
                            <label for="email" class="form-label">
                                <i class="fas fa-envelope"></i>
                                E-posta Adresi
                            </label>
                            <input 
                                type="email" 
                                class="form-control" 
                                id="email" 
                                name="email" 
                                placeholder="ornek@email.com"
                                required 
                                autofocus
                            >
                        </div>
                        
                        <div class="form-group">
                            <label for="password" class="form-label">
                                <i class="fas fa-lock"></i>
                                Şifre
                            </label>
                            <input 
                                type="password" 
                                class="form-control" 
                                id="password" 
                                name="password" 
                                placeholder="••••••••"
                                required
                            >
                        </div>
                        
                        <div class="d-flex gap-2">
                            <button type="submit" class="login-btn flex-fill">
                                <i class="fas fa-sign-in-alt"></i>
                                Giriş Yap
                            </button>
                            <a href="<?= url('register.php') ?>" class="btn btn-outline-primary flex-fill" style="padding: 0.875rem 1.5rem; border-radius: 8px; font-weight: 600; display: flex; align-items: center; justify-content: center; gap: 0.5rem; text-decoration: none;">
                                <i class="fas fa-user-plus"></i>
                                Kayıt Ol
                            </a>
                        </div>
                    </form>
                    
                    <!-- Hızlı Giriş: Tek form, butonla hangi hesap gönderileceği belli -->
                    <div class="quick-login-section">
                        <div class="quick-login-title">
                            <span>Rol ile Hızlı Giriş</span>
                        </div>
                        <form method="POST" action="<?= e(url('login.php')) ?>" class="quick-login-form-wrap">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <div class="quick-login-grid">
                                <button type="submit" name="quick" value="admin" class="quick-login-btn admin">
                                    <i class="fas fa-user-shield"></i>
                                    <span>Admin</span>
                                </button>
                                <button type="submit" name="quick" value="kurye" class="quick-login-btn courier">
                                    <i class="fas fa-motorcycle"></i>
                                    <span>Kurye</span>
                                </button>
                                <button type="submit" name="quick" value="musteri" class="quick-login-btn customer-individual">
                                    <i class="fas fa-user"></i>
                                    <span>Müşteri</span>
                                </button>
                                <button type="submit" name="quick" value="muhasebeci" class="quick-login-btn accountant">
                                    <i class="fas fa-calculator"></i>
                                    <span>Muhasebe</span>
                                </button>
                                <button type="submit" name="quick" value="operasyon_yoneticisi" class="quick-login-btn operation-manager">
                                    <i class="fas fa-user-tie"></i>
                                    <span>Operasyon Yöneticisi</span>
                                </button>
                                <button type="submit" name="quick" value="operasyon_uzmani" class="quick-login-btn operation-specialist">
                                    <i class="fas fa-user-cog"></i>
                                    <span>Operasyon Uzmanı</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
