<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../config/config.php';
}

AuthMiddleware::guest();

$db = Database::getInstance();

// Site başlığı
$siteTitle = 'Point Kurye';
try {
    $titleSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'site_title'");
    if ($titleSetting && !empty($titleSetting['setting_value'])) {
        $siteTitle = $titleSetting['setting_value'];
    }
} catch (Exception $e) {
    // Hata durumunda varsayılan değer kullanılacak
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Güvenlik hatası. Lütfen tekrar deneyin.';
    } else {
        $userModel = new User();
        $customerModel = new Customer();
        
        $email = $_POST['email'] ?? '';
        $password = $_POST['password'] ?? '';
        $passwordConfirm = $_POST['password_confirm'] ?? '';
        $fullName = $_POST['full_name'] ?? '';
        $phone = $_POST['phone'] ?? '';
        $registrationType = $_POST['registration_type'] ?? 'individual';
        
        // Şifre kontrolü
        if ($password !== $passwordConfirm) {
            $error = 'Şifreler eşleşmiyor!';
        } elseif (strlen($password) < 6) {
            $error = 'Şifre en az 6 karakter olmalıdır!';
        } else {
            // E-posta kontrolü
            if ($userModel->findByEmail($email)) {
                $error = 'Bu e-posta adresi zaten kullanılıyor';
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
                
                setFlash('success', 'Kayıt başarılı! Lütfen giriş yapın.');
                redirect('login.php');
            }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title>Kayıt Ol - <?= e($siteTitle) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
    <style>
        :root {
            --primary-blue: #1a4ba0;
            --white: #ffffff;
            --black: #1a1a1a;
            --gray-50: #f8fafc;
            --gray-100: #f1f5f9;
            --gray-200: #e2e8f0;
            --gray-300: #cbd5e1;
            --gray-400: #94a3b8;
            --gray-500: #64748b;
            --gray-600: #475569;
            --gray-700: #334155;
        }
        
        body {
            font-family: 'Montserrat', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: #f8f9fa;
            padding-top: 2rem;
        }
        
        .btn-primary {
            background: var(--primary-blue);
            color: var(--white);
        }
        
        .btn-primary:hover {
            background: #15408a;
            color: var(--white);
        }
        
        .btn {
            padding: 0.625rem 1.5rem;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.9375rem;
            text-decoration: none;
            transition: all 0.2s ease;
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        /* Content Container */
        .new-delivery-form-container {
            max-width: 900px;
            margin: 2rem auto;
            padding: 0 2rem;
        }
        
        .new-delivery-header {
            max-width: 900px !important;
            margin: 2rem auto 20px !important;
            padding: 0 2rem !important;
            background: none !important;
            border-radius: 0 !important;
            position: relative;
        }
        
        .new-delivery-header-content {
            background: linear-gradient(135deg, #1a1a1a 0%, #0d0d0d 100%) !important;
            border-radius: 12px !important;
            padding: 15px 20px !important;
            padding-right: 70px !important;
            position: relative;
            overflow: hidden;
            width: 100%;
            box-sizing: border-box;
            margin: 0;
        }
        
        .new-delivery-header::before {
            display: none !important;
        }
        
        .back-to-home-btn {
            position: absolute;
            right: 20px;
            top: 50%;
            transform: translateY(-50%);
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 8px;
            color: white;
            text-decoration: none;
            transition: all 0.3s ease;
            z-index: 2;
        }
        
        .back-to-home-btn:hover {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            transform: translateY(-50%) translateX(3px);
        }
        
        @media (max-width: 768px) {
            .new-delivery-form-container {
                padding: 0 1rem;
            }
            
            .new-delivery-header {
                padding: 0 1rem !important;
            }
            
            .new-delivery-header-content {
                padding: 15px 16px !important;
                padding-right: 60px !important;
            }
            
            .new-delivery-title h1 {
                font-size: 0.9375rem;
                line-height: 1.3;
            }
            
            .new-delivery-title p {
                font-size: 0.7rem;
                line-height: 1.4;
            }
            
            .back-to-home-btn {
                right: 12px;
                width: 36px;
                height: 36px;
            }
        }
    </style>
</head>
<body>

<!-- Modern Page Header -->
<div class="new-delivery-header">
    <div class="new-delivery-header-content" style="position: relative;">
        <a href="<?= url('landing.php') ?>" class="back-to-home-btn" title="Ana Sayfaya Dön">
            <i class="fas fa-arrow-left"></i>
        </a>
        <div class="new-delivery-icon">
            <i class="fas fa-user-plus"></i>
        </div>
        <div class="new-delivery-title">
            <h1>Kayıt Ol</h1>
            <p>Yeni hesap oluşturun ve hizmetlerimizden yararlanın</p>
        </div>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show" style="max-width: 800px; margin: 0 auto 20px;">
        <i class="fas fa-exclamation-circle me-2"></i><?= e($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="new-delivery-form-container">
    <form method="POST" action="<?= e(url('register.php')) ?>" id="registerForm">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        
        <!-- Tek Kart İçinde Tüm Form -->
        <div class="form-step-card">
            <div class="form-step-body">
                <!-- Kayıt Türü -->
                <div class="mb-4">
                    <h5 class="mb-3"><i class="fas fa-building text-primary me-2"></i>Kayıt Türü</h5>
                    <div class="row">
                        <div class="col-md-6">
                            <label for="registration_type" class="form-label">
                                Kayıt Türü <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="registration_type" name="registration_type" required onchange="toggleCompanyFields()">
                                <option value="individual">Bireysel</option>
                                <option value="corporate">Kurumsal</option>
                                <option value="sole_proprietorship">Şahıs İşletmesi</option>
                                <option value="limited">Limited Şirket</option>
                                <option value="anonymous">Anonim Şirket</option>
                            </select>
                        </div>
                    </div>
                    
                    <div id="companyFields" style="display:none; margin-top: 20px;">
                        <div class="card border">
                            <div class="card-header bg-light">
                                <h6 class="mb-0"><i class="fas fa-briefcase me-2"></i>Firma Bilgileri</h6>
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-md-12">
                                        <label for="company_name" class="form-label">Firma Ünvanı</label>
                                        <input type="text" class="form-control" id="company_name" name="company_name" placeholder="Firma adı">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="tax_office" class="form-label">Vergi Dairesi</label>
                                        <input type="text" class="form-control" id="tax_office" name="tax_office" placeholder="Vergi dairesi">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="tax_number" class="form-label">Vergi Numarası</label>
                                        <input type="text" class="form-control" id="tax_number" name="tax_number" placeholder="Vergi numarası">
                                    </div>
                                    <div class="col-md-12">
                                        <label for="authorized_person" class="form-label">Yetkili Kişi</label>
                                        <input type="text" class="form-control" id="authorized_person" name="authorized_person" placeholder="Yetkili kişi adı">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="authorized_phone" class="form-label">Yetkili Telefon</label>
                                        <input type="text" class="form-control" id="authorized_phone" name="authorized_phone" placeholder="0XXX XXX XX XX">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="authorized_email" class="form-label">Yetkili E-posta</label>
                                        <input type="email" class="form-control" id="authorized_email" name="authorized_email" placeholder="yetkili@email.com">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <hr class="my-4">
                
                <!-- Kişisel Bilgiler -->
                <div class="mb-4">
                    <h5 class="mb-3"><i class="fas fa-user text-primary me-2"></i>Kişisel Bilgiler</h5>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="full_name" class="form-label">
                                Ad Soyad <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control" id="full_name" name="full_name" placeholder="Adınız ve soyadınız" required>
                        </div>
                        <div class="col-md-6">
                            <label for="phone" class="form-label">
                                Telefon
                            </label>
                            <input type="text" class="form-control" id="phone" name="phone" placeholder="0XXX XXX XX XX">
                        </div>
                        <div class="col-md-12">
                            <label for="email" class="form-label">
                                E-posta Adresi <span class="text-danger">*</span>
                            </label>
                            <input type="email" class="form-control" id="email" name="email" placeholder="ornek@email.com" required>
                        </div>
                    </div>
                </div>
                
                <hr class="my-4">
                
                <!-- Şifre Bilgileri -->
                <div class="mb-4">
                    <h5 class="mb-3"><i class="fas fa-lock text-primary me-2"></i>Şifre Bilgileri</h5>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="password" class="form-label">
                                Şifre <span class="text-danger">*</span>
                            </label>
                            <input type="password" class="form-control" id="password" name="password" placeholder="En az 6 karakter" required minlength="6">
                        </div>
                        <div class="col-md-6">
                            <label for="password_confirm" class="form-label">
                                Şifre Tekrar <span class="text-danger">*</span>
                            </label>
                            <input type="password" class="form-control" id="password_confirm" name="password_confirm" placeholder="Şifrenizi tekrar girin" required>
                        </div>
                    </div>
                </div>
                
                <hr class="my-4">
                
                <!-- Submit Button -->
                <div class="text-center">
                    <button type="submit" class="btn btn-primary" style="padding: 12px 30px; font-weight: 600; margin-bottom: 15px;">
                        <i class="fas fa-check-circle me-2"></i>Kaydı Tamamla
                    </button>
                    <div>
                        <small class="text-muted">
                            Zaten hesabınız var mı? <a href="<?= url('login.php') ?>" style="text-decoration: none; color: #1a1a1a; font-weight: 600;">Giriş yapın</a>
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
function toggleCompanyFields() {
    const type = document.getElementById('registration_type').value;
    const fields = document.getElementById('companyFields');
    fields.style.display = (type !== 'individual') ? 'block' : 'none';
}

document.getElementById('registerForm').addEventListener('submit', function(e) {
    const password = document.getElementById('password').value;
    const passwordConfirm = document.getElementById('password_confirm').value;
    
    if (password !== passwordConfirm) {
        e.preventDefault();
        alert('Şifreler eşleşmiyor!');
        return false;
    }
    
    if (password.length < 6) {
        e.preventDefault();
        alert('Şifre en az 6 karakter olmalıdır!');
        return false;
    }
});

</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
