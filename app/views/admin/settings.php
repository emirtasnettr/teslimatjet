<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

// Sadece admin erişebilir
AuthMiddleware::check();
if (!hasRole('admin')) {
    setFlash('error', 'Bu sayfaya erişim yetkiniz yok');
    redirect('dashboard.php');
}

$db = Database::getInstance();
$error = '';
$success = '';

// Logo yükleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload_logo') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Güvenlik hatası';
    } else {
        if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['logo'];
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];
            $maxSize = 2 * 1024 * 1024; // 2MB
            
            // Dosya tipi kontrolü
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            
            if (!in_array($mimeType, $allowedTypes)) {
                $error = 'Geçersiz dosya tipi. Sadece JPEG, PNG, GIF, WebP ve SVG dosyaları yüklenebilir.';
            } elseif ($file['size'] > $maxSize) {
                $error = 'Dosya boyutu çok büyük. Maksimum 2MB olabilir.';
            } else {
                // Logo klasörünü oluştur
                $logoDir = ROOT_PATH . '/public/assets/images/logo';
                if (!file_exists($logoDir)) {
                    mkdir($logoDir, 0755, true);
                }
                
                // Dosya uzantısını al
                $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                if (empty($extension)) {
                    // MIME type'dan uzantı belirle
                    $extensions = [
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/gif' => 'gif',
                        'image/webp' => 'webp',
                        'image/svg+xml' => 'svg'
                    ];
                    $extension = $extensions[$mimeType] ?? 'png';
                }
                
                $logoFileName = 'logo.' . $extension;
                $logoPath = $logoDir . '/' . $logoFileName;
                
                // Eski logoyu sil
                $oldLogos = glob($logoDir . '/logo.*');
                foreach ($oldLogos as $oldLogo) {
                    if (file_exists($oldLogo)) {
                        unlink($oldLogo);
                    }
                }
                
                // Yeni logoyu kaydet
                if (move_uploaded_file($file['tmp_name'], $logoPath)) {
                    // Veritabanına kaydet (settings tablosu yoksa oluştur)
                    try {
                        $db->execute(
                            "CREATE TABLE IF NOT EXISTS settings (
                                id INT PRIMARY KEY AUTO_INCREMENT,
                                setting_key VARCHAR(100) UNIQUE NOT NULL,
                                setting_value TEXT,
                                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                            )"
                        );
                        
                        // Settings tablosunu oluştur (yoksa)
                        try {
                            $db->execute(
                                "CREATE TABLE IF NOT EXISTS settings (
                                    id INT PRIMARY KEY AUTO_INCREMENT,
                                    setting_key VARCHAR(100) UNIQUE NOT NULL,
                                    setting_value TEXT,
                                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                                )"
                            );
                        } catch (Exception $e2) {
                            // Tablo zaten varsa devam et
                        }
                        
                        $db->execute(
                            "INSERT INTO settings (setting_key, setting_value) 
                             VALUES ('logo_path', ?) 
                             ON DUPLICATE KEY UPDATE setting_value = ?",
                            ['assets/images/logo/' . $logoFileName, 'assets/images/logo/' . $logoFileName]
                        );
                        
                        $success = 'Logo başarıyla yüklendi!';
                    } catch (Exception $e) {
                        $error = 'Logo kaydedilirken hata oluştu: ' . $e->getMessage();
                    }
                } else {
                    $error = 'Logo yüklenirken hata oluştu.';
                }
            }
        } else {
            $error = 'Lütfen bir logo dosyası seçin.';
        }
    }
}

// Logo silme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_logo') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Güvenlik hatası';
    } else {
        try {
            $db->execute("DELETE FROM settings WHERE setting_key = 'logo_path'");
            
            // Logo dosyasını sil
            $logoDir = ROOT_PATH . '/public/assets/images/logo';
            $oldLogos = glob($logoDir . '/logo.*');
            foreach ($oldLogos as $oldLogo) {
                if (file_exists($oldLogo)) {
                    unlink($oldLogo);
                }
            }
            
            $success = 'Logo başarıyla silindi!';
        } catch (Exception $e) {
            $error = 'Logo silinirken hata oluştu: ' . $e->getMessage();
        }
    }
}

// Site Title güncelleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_site_title') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Güvenlik hatası';
    } else {
        try {
            $siteTitle = trim($_POST['site_title'] ?? 'Teslimat Sistemi');
            if (empty($siteTitle)) {
                $siteTitle = 'Teslimat Sistemi';
            }
            
            $db->execute(
                "INSERT INTO settings (setting_key, setting_value) 
                 VALUES ('site_title', ?) 
                 ON DUPLICATE KEY UPDATE setting_value = ?",
                [$siteTitle, $siteTitle]
            );
            
            $success = 'Site başlığı başarıyla güncellendi!';
        } catch (Exception $e) {
            $error = 'Site başlığı güncellenirken hata oluştu: ' . $e->getMessage();
        }
    }
}

// WhatsApp numarası güncelleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_whatsapp_number') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Güvenlik hatası';
    } else {
        try {
            $whatsappNumber = trim($_POST['whatsapp_number'] ?? '');
            
            $db->execute(
                "INSERT INTO settings (setting_key, setting_value) 
                 VALUES ('whatsapp_number', ?) 
                 ON DUPLICATE KEY UPDATE setting_value = ?",
                [$whatsappNumber, $whatsappNumber]
            );
            
            $success = 'WhatsApp numarası başarıyla güncellendi!';
        } catch (Exception $e) {
            $error = 'WhatsApp numarası güncellenirken hata oluştu: ' . $e->getMessage();
        }
    }
}

// Landing Page Metinleri Güncelleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_landing_texts') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Güvenlik hatası';
    } else {
        try {
            $heroTitle = trim($_POST['hero_title'] ?? '');
            $heroSubtitle = trim($_POST['hero_subtitle'] ?? '');
            
            if (!empty($heroTitle)) {
                $db->execute(
                    "INSERT INTO settings (setting_key, setting_value) 
                     VALUES ('landing_hero_title', ?) 
                     ON DUPLICATE KEY UPDATE setting_value = ?",
                    [$heroTitle, $heroTitle]
                );
            }
            
            if (!empty($heroSubtitle)) {
                $db->execute(
                    "INSERT INTO settings (setting_key, setting_value) 
                     VALUES ('landing_hero_subtitle', ?) 
                     ON DUPLICATE KEY UPDATE setting_value = ?",
                    [$heroSubtitle, $heroSubtitle]
                );
            }
            
            $success = 'Landing page metinleri başarıyla güncellendi!';
        } catch (Exception $e) {
            $error = 'Metinler güncellenirken hata oluştu: ' . $e->getMessage();
        }
    }
}

// Landing Page Görsel Yükleme Fonksiyonu
function uploadLandingImage($file, $settingKey, $db, $maxSize = 5 * 1024 * 1024) {
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!in_array($mimeType, $allowedTypes)) {
        return ['error' => 'Geçersiz dosya tipi. Sadece JPEG, PNG, GIF ve WebP dosyaları yüklenebilir.'];
    }
    
    if ($file['size'] > $maxSize) {
        return ['error' => 'Dosya boyutu çok büyük. Maksimum ' . ($maxSize / 1024 / 1024) . 'MB olabilir.'];
    }
    
    $imageDir = ROOT_PATH . '/public/assets/images/landing';
    if (!file_exists($imageDir)) {
        mkdir($imageDir, 0755, true);
    }
    
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    if (empty($extension)) {
        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp'
        ];
        $extension = $extensions[$mimeType] ?? 'jpg';
    }
    
    $fileName = $settingKey . '.' . $extension;
    $filePath = $imageDir . '/' . $fileName;
    
    // Eski görseli sil
    $oldFiles = glob($imageDir . '/' . $settingKey . '.*');
    foreach ($oldFiles as $oldFile) {
        if (file_exists($oldFile)) {
            unlink($oldFile);
        }
    }
    
    if (move_uploaded_file($file['tmp_name'], $filePath)) {
        $dbPath = 'assets/images/landing/' . $fileName;
        $db->execute(
            "INSERT INTO settings (setting_key, setting_value) 
             VALUES (?, ?) 
             ON DUPLICATE KEY UPDATE setting_value = ?",
            [$settingKey, $dbPath, $dbPath]
        );
        return ['success' => true, 'path' => $dbPath];
    }
    
    return ['error' => 'Görsel yüklenirken hata oluştu.'];
}

// Landing Page Görsel Yükleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && strpos($_POST['action'], 'upload_landing_') === 0) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Güvenlik hatası';
    } else {
        $imageKey = str_replace('upload_landing_', '', $_POST['action']);
        $fileKey = 'landing_image_' . $imageKey;
        
        // Belirli görsel için dosya kontrolü
        if (isset($_FILES[$fileKey]) && $_FILES[$fileKey]['error'] === UPLOAD_ERR_OK) {
            $result = uploadLandingImage($_FILES[$fileKey], 'landing_' . $imageKey, $db);
            if (isset($result['error'])) {
                $error = $result['error'];
            } else {
                $success = 'Görsel başarıyla yüklendi!';
            }
        } else {
            $error = 'Lütfen bir görsel dosyası seçin.';
        }
    }
}

// Landing Page Görsel Silme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && strpos($_POST['action'], 'delete_landing_') === 0) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Güvenlik hatası';
    } else {
        try {
            $imageKey = str_replace('delete_landing_', '', $_POST['action']);
            $settingKey = 'landing_' . $imageKey;
            
            $db->execute("DELETE FROM settings WHERE setting_key = ?", [$settingKey]);
            
            $imageDir = ROOT_PATH . '/public/assets/images/landing';
            $oldFiles = glob($imageDir . '/' . $settingKey . '.*');
            foreach ($oldFiles as $oldFile) {
                if (file_exists($oldFile)) {
                    unlink($oldFile);
                }
            }
            
            $success = 'Görsel başarıyla silindi!';
        } catch (Exception $e) {
            $error = 'Görsel silinirken hata oluştu: ' . $e->getMessage();
        }
    }
}

// Kredi Kartı Logo Yükleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload_payment_logo') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Güvenlik hatası';
    } else {
        if (isset($_FILES['payment_logo']) && $_FILES['payment_logo']['error'] === UPLOAD_ERR_OK) {
            $result = uploadLandingImage($_FILES['payment_logo'], 'payment_logo', $db);
            if (isset($result['error'])) {
                $error = $result['error'];
            } else {
                $success = 'Kredi kartı logosu başarıyla yüklendi!';
            }
        } else {
            $error = 'Lütfen bir görsel dosyası seçin.';
        }
    }
}

// Kredi Kartı Logo Silme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_payment_logo') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Güvenlik hatası';
    } else {
        try {
            $db->execute("DELETE FROM settings WHERE setting_key = 'payment_logo'");
            
            $imageDir = ROOT_PATH . '/public/assets/images/landing';
            $oldFiles = glob($imageDir . '/payment_logo.*');
            foreach ($oldFiles as $oldFile) {
                if (file_exists($oldFile)) {
                    unlink($oldFile);
                }
            }
            
            $success = 'Kredi kartı logosu başarıyla silindi!';
        } catch (Exception $e) {
            $error = 'Logo silinirken hata oluştu: ' . $e->getMessage();
        }
    }
}

// Müşteri görseli silme için özel kontrol
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && strpos($_POST['action'], 'delete_landing_client_image_') === 0) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Güvenlik hatası';
    } else {
        try {
            $imageKey = str_replace('delete_landing_', '', $_POST['action']);
            $settingKey = 'landing_' . $imageKey;
            
            $db->execute("DELETE FROM settings WHERE setting_key = ?", [$settingKey]);
            
            $imageDir = ROOT_PATH . '/public/assets/images/landing';
            $oldFiles = glob($imageDir . '/' . $settingKey . '.*');
            foreach ($oldFiles as $oldFile) {
                if (file_exists($oldFile)) {
                    unlink($oldFile);
                }
            }
            
            $success = 'Müşteri görseli başarıyla silindi!';
        } catch (Exception $e) {
            $error = 'Görsel silinirken hata oluştu: ' . $e->getMessage();
        }
    }
}

// Settings tablosunu oluştur (yoksa)
try {
    $db->execute(
        "CREATE TABLE IF NOT EXISTS settings (
            id INT PRIMARY KEY AUTO_INCREMENT,
            setting_key VARCHAR(100) UNIQUE NOT NULL,
            setting_value TEXT,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )"
    );
} catch (Exception $e) {
    // Tablo zaten varsa devam et
}

// Mevcut logo yolunu al
$logoPath = null;
try {
    $logoSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'logo_path'");
    if ($logoSetting && file_exists(ROOT_PATH . '/public/' . $logoSetting['setting_value'])) {
        $logoPath = $logoSetting['setting_value'];
    }
} catch (Exception $e) {
    // Hata durumunda devam et
}

// Mevcut site başlığını al
$siteTitle = 'Teslimat Sistemi';
try {
    $titleSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'site_title'");
    if ($titleSetting && !empty($titleSetting['setting_value'])) {
        $siteTitle = $titleSetting['setting_value'];
    }
} catch (Exception $e) {
    // Hata durumunda varsayılan değeri kullan
}

// Mevcut WhatsApp numarasını al
$whatsappNumber = '';
try {
    $whatsappSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'whatsapp_number'");
    if ($whatsappSetting && !empty($whatsappSetting['setting_value'])) {
        $whatsappNumber = $whatsappSetting['setting_value'];
    }
} catch (Exception $e) {
    // Hata durumunda varsayılan değeri kullan
}

// Landing Page metinlerini al
$heroTitle = 'Hızlı ve Güvenilir Teslimat Hizmeti';
$heroSubtitle = 'İstanbul genelinde 7/24 hızlı teslimat çözümleri';
try {
    $heroTitleSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'landing_hero_title'");
    if ($heroTitleSetting && !empty($heroTitleSetting['setting_value'])) {
        $heroTitle = $heroTitleSetting['setting_value'];
    }
    
    $heroSubtitleSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'landing_hero_subtitle'");
    if ($heroSubtitleSetting && !empty($heroSubtitleSetting['setting_value'])) {
        $heroSubtitle = $heroSubtitleSetting['setting_value'];
    }
} catch (Exception $e) {
    // Hata durumunda varsayılan değerleri kullan
}

// Landing Page görsellerini al
$landingImages = [
    'hero_image' => null,
    'service_image_1' => null,
    'service_image_2' => null,
    'service_image_3' => null,
    'service_image_4' => null,
    'service_image_5' => null,
    'service_image_6' => null,
    'client_image_1' => null,
    'client_image_2' => null,
    'client_image_3' => null,
    'client_image_4' => null,
    'client_image_5' => null,
    'client_image_6' => null,
    'client_image_7' => null,
    'client_image_8' => null,
    'client_image_9' => null,
    'client_image_10' => null
];

try {
    foreach ($landingImages as $key => $value) {
        $settingKey = 'landing_' . $key;
        $imageSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = ?", [$settingKey]);
        if ($imageSetting && !empty($imageSetting['setting_value']) && file_exists(ROOT_PATH . '/public/' . $imageSetting['setting_value'])) {
            $landingImages[$key] = $imageSetting['setting_value'];
        }
    }
} catch (Exception $e) {
    // Hata durumunda devam et
}

// Kredi kartı logosunu al
$paymentLogoPath = null;
try {
    $paymentLogoSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'payment_logo'");
    if ($paymentLogoSetting && !empty($paymentLogoSetting['setting_value']) && file_exists(ROOT_PATH . '/public/' . $paymentLogoSetting['setting_value'])) {
        $paymentLogoPath = $paymentLogoSetting['setting_value'];
    }
} catch (Exception $e) {
    // Hata durumunda devam et
}

$pageTitle = 'Ayarlar';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Page Header -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card page-header-card">
            <div class="card-header">
                <h5><i class="fas fa-cog"></i> Sistem Ayarları</h5>
            </div>
        </div>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show mb-4">
        <i class="fas fa-exclamation-circle me-2"></i><?= e($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($success): ?>
    <div class="alert alert-success alert-dismissible fade show mb-4">
        <i class="fas fa-check-circle me-2"></i><?= e($success) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-6 mb-4">
        <div class="card content-card h-100">
            <div class="card-header">
                <h5><i class="fas fa-heading"></i> Site Başlığı</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="update_site_title">
                    
                    <div class="mb-4">
                        <label for="site_title" class="form-label">Site Başlığı</label>
                        <input type="text" class="form-control" id="site_title" name="site_title" 
                               value="<?= e($siteTitle) ?>" placeholder="Point Kurye" required>
                        <small class="text-muted mt-2 d-block">
                            <i class="fas fa-info-circle me-1"></i>Sidebar'da logo yoksa bu başlık gösterilir.
                        </small>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-1"></i> Kaydet
                    </button>
                </form>
            </div>
        </div>
    </div>
    
    <div class="col-lg-6 mb-4">
        <div class="card content-card h-100">
            <div class="card-header">
                <h5><i class="fas fa-heading"></i> WhatsApp Numarası</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="update_whatsapp_number">
                    
                    <div class="mb-4">
                        <label for="whatsapp_number" class="form-label">WhatsApp Numarası</label>
                        <input type="text" class="form-control" id="whatsapp_number" name="whatsapp_number" 
                               value="<?= e($whatsappNumber) ?>" placeholder="905551234567" 
                               pattern="[0-9+]+" title="Sadece rakam ve + işareti kullanın">
                        <small class="text-muted mt-2 d-block">
                            <i class="fas fa-info-circle me-1"></i>Ülke kodu ile birlikte giriniz (örn: 905551234567). Landing page'de sağ altta WhatsApp butonu görünecektir.
                        </small>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-1"></i> Kaydet
                    </button>
                </form>
            </div>
        </div>
    </div>
    
    <div class="col-lg-6 mb-4">
        <div class="card content-card h-100">
            <div class="card-header">
                <h5><i class="fas fa-image"></i> Logo Yönetimi</h5>
            </div>
            <div class="card-body">
                <div class="logo-preview mb-4">
                    <?php if ($logoPath): ?>
                        <img src="<?= urlWithCache($logoPath) ?>" alt="Logo">
                        <p class="text-muted mt-2 mb-0"><small>Mevcut Logo</small></p>
                    <?php else: ?>
                        <div class="py-3">
                            <i class="fas fa-image fa-3x text-muted mb-2"></i>
                            <p class="text-muted mb-0">Henüz logo yüklenmemiş</p>
                        </div>
                    <?php endif; ?>
                </div>
                
                <form method="POST" enctype="multipart/form-data" class="mb-3">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="upload_logo">
                    
                    <div class="mb-3">
                        <label for="logo" class="form-label">Logo Dosyası Seç</label>
                        <input type="file" class="form-control" id="logo" name="logo" accept="image/*" required>
                        <small class="text-muted mt-2 d-block">
                            <i class="fas fa-info-circle me-1"></i>JPEG, PNG, GIF, WebP, SVG (Maks. 2MB)
                        </small>
                    </div>
                    
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-upload me-1"></i> Yükle
                        </button>
                        
                        <?php if ($logoPath): ?>
                </form>
                <form method="POST" onsubmit="return confirm('Logoyu silmek istediğinize emin misiniz?');" class="d-inline">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="delete_logo">
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="fas fa-trash me-1"></i> Sil
                    </button>
                </form>
                        <?php else: ?>
                    </div>
                </form>
                        <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Landing Page Ayarları -->
<div class="row mt-4">
    <div class="col-12">
        <div class="card content-card">
            <div class="card-header">
                <h5><i class="fas fa-globe"></i> Landing Page Ayarları</h5>
            </div>
            <div class="card-body">
                <!-- Hero Metinleri -->
                <div class="mb-5">
                    <h6 class="mb-3"><i class="fas fa-heading me-2"></i>Hero Bölümü Metinleri</h6>
                    <form method="POST" class="mb-4">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="update_landing_texts">
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="hero_title" class="form-label">Hero Başlık</label>
                                <input type="text" class="form-control" id="hero_title" name="hero_title" 
                                       value="<?= e($heroTitle) ?>" placeholder="Hızlı ve Güvenilir Teslimat Hizmeti">
                            </div>
                            <div class="col-md-6">
                                <label for="hero_subtitle" class="form-label">Hero Alt Başlık</label>
                                <input type="text" class="form-control" id="hero_subtitle" name="hero_subtitle" 
                                       value="<?= e($heroSubtitle) ?>" placeholder="İstanbul genelinde 7/24 hızlı teslimat çözümleri">
                            </div>
                        </div>
                        
                        <button type="submit" class="btn btn-primary mt-3">
                            <i class="fas fa-save me-1"></i> Metinleri Kaydet
                        </button>
                    </form>
                </div>
                
                <hr class="my-4">
                
                <!-- Landing Page Görselleri -->
                <h6 class="mb-4"><i class="fas fa-images me-2"></i>Landing Page Görselleri</h6>
                
                <div class="row g-4">
                    <!-- Hero Image -->
                    <div class="col-lg-6 col-md-6">
                        <div class="card border">
                            <div class="card-body">
                                <h6 class="card-title">Hero Görseli</h6>
                                <div class="mb-3">
                                    <?php if ($landingImages['hero_image']): ?>
                                        <img src="<?= url($landingImages['hero_image']) ?>" alt="Hero" 
                                             class="img-fluid rounded" style="max-height: 200px; width: 100%; object-fit: cover;">
                                    <?php else: ?>
                                        <div class="bg-light rounded p-4 text-center" style="min-height: 150px; display: flex; align-items: center; justify-content: center;">
                                            <div>
                                                <i class="fas fa-image fa-3x text-muted mb-2"></i>
                                                <p class="text-muted mb-0">Görsel yüklenmemiş</p>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <form method="POST" enctype="multipart/form-data" class="mb-2">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="upload_landing_hero_image">
                                    <input type="file" class="form-control form-control-sm mb-2" name="landing_image_hero_image" accept="image/*" required>
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            <i class="fas fa-upload"></i> Yükle
                                        </button>
                                    </div>
                                </form>
                                <?php if ($landingImages['hero_image']): ?>
                                <form method="POST" onsubmit="return confirm('Görseli silmek istediğinize emin misiniz?');" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="delete_landing_hero_image">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="fas fa-trash"></i> Sil
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Service Image 1 -->
                    <div class="col-lg-6 col-md-6">
                        <div class="card border">
                            <div class="card-body">
                                <h6 class="card-title">Hizmet Görseli 1 (Evrak Teslimatı)</h6>
                                <div class="mb-3">
                                    <?php if ($landingImages['service_image_1']): ?>
                                        <img src="<?= url($landingImages['service_image_1']) ?>" alt="Service 1" 
                                             class="img-fluid rounded" style="max-height: 200px; width: 100%; object-fit: cover;">
                                    <?php else: ?>
                                        <div class="bg-light rounded p-4 text-center" style="min-height: 150px; display: flex; align-items: center; justify-content: center;">
                                            <div>
                                                <i class="fas fa-image fa-3x text-muted mb-2"></i>
                                                <p class="text-muted mb-0">Görsel yüklenmemiş</p>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <form method="POST" enctype="multipart/form-data" class="mb-2">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="upload_landing_service_image_1">
                                    <input type="file" class="form-control form-control-sm mb-2" name="landing_image_service_image_1" accept="image/*" required>
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            <i class="fas fa-upload"></i> Yükle
                                        </button>
                                    </div>
                                </form>
                                <?php if ($landingImages['service_image_1']): ?>
                                <form method="POST" onsubmit="return confirm('Görseli silmek istediğinize emin misiniz?');" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="delete_landing_service_image_1">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="fas fa-trash"></i> Sil
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Service Image 2 -->
                    <div class="col-lg-6 col-md-6">
                        <div class="card border">
                            <div class="card-body">
                                <h6 class="card-title">Hizmet Görseli 2 (Kargo Teslimatı)</h6>
                                <div class="mb-3">
                                    <?php if ($landingImages['service_image_2']): ?>
                                        <img src="<?= url($landingImages['service_image_2']) ?>" alt="Service 2" 
                                             class="img-fluid rounded" style="max-height: 200px; width: 100%; object-fit: cover;">
                                    <?php else: ?>
                                        <div class="bg-light rounded p-4 text-center" style="min-height: 150px; display: flex; align-items: center; justify-content: center;">
                                            <div>
                                                <i class="fas fa-image fa-3x text-muted mb-2"></i>
                                                <p class="text-muted mb-0">Görsel yüklenmemiş</p>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <form method="POST" enctype="multipart/form-data" class="mb-2">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="upload_landing_service_image_2">
                                    <input type="file" class="form-control form-control-sm mb-2" name="landing_image_service_image_2" accept="image/*" required>
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            <i class="fas fa-upload"></i> Yükle
                                        </button>
                                    </div>
                                </form>
                                <?php if ($landingImages['service_image_2']): ?>
                                <form method="POST" onsubmit="return confirm('Görseli silmek istediğinize emin misiniz?');" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="delete_landing_service_image_2">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="fas fa-trash"></i> Sil
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Service Image 3 -->
                    <div class="col-lg-6 col-md-6">
                        <div class="card border">
                            <div class="card-body">
                                <h6 class="card-title">Hizmet Görseli 3 (E-Ticaret Teslimatı)</h6>
                                <div class="mb-3">
                                    <?php if ($landingImages['service_image_3']): ?>
                                        <img src="<?= url($landingImages['service_image_3']) ?>" alt="Service 3" 
                                             class="img-fluid rounded" style="max-height: 200px; width: 100%; object-fit: cover;">
                                    <?php else: ?>
                                        <div class="bg-light rounded p-4 text-center" style="min-height: 150px; display: flex; align-items: center; justify-content: center;">
                                            <div>
                                                <i class="fas fa-image fa-3x text-muted mb-2"></i>
                                                <p class="text-muted mb-0">Görsel yüklenmemiş</p>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <form method="POST" enctype="multipart/form-data" class="mb-2">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="upload_landing_service_image_3">
                                    <input type="file" class="form-control form-control-sm mb-2" name="landing_image_service_image_3" accept="image/*" required>
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            <i class="fas fa-upload"></i> Yükle
                                        </button>
                                    </div>
                                </form>
                                <?php if ($landingImages['service_image_3']): ?>
                                <form method="POST" onsubmit="return confirm('Görseli silmek istediğinize emin misiniz?');" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="delete_landing_service_image_3">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="fas fa-trash"></i> Sil
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Service Image 4 -->
                    <div class="col-lg-6 col-md-6">
                        <div class="card border">
                            <div class="card-body">
                                <h6 class="card-title">Hizmet Görseli 4 (Araçlı Kurye)</h6>
                                <div class="mb-3">
                                    <?php if ($landingImages['service_image_4']): ?>
                                        <img src="<?= url($landingImages['service_image_4']) ?>" alt="Service 4" 
                                             class="img-fluid rounded" style="max-height: 200px; width: 100%; object-fit: cover;">
                                    <?php else: ?>
                                        <div class="bg-light rounded p-4 text-center" style="min-height: 150px; display: flex; align-items: center; justify-content: center;">
                                            <div>
                                                <i class="fas fa-image fa-3x text-muted mb-2"></i>
                                                <p class="text-muted mb-0">Görsel yüklenmemiş</p>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <form method="POST" enctype="multipart/form-data" class="mb-2">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="upload_landing_service_image_4">
                                    <input type="file" class="form-control form-control-sm mb-2" name="landing_image_service_image_4" accept="image/*" required>
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            <i class="fas fa-upload"></i> Yükle
                                        </button>
                                    </div>
                                </form>
                                <?php if ($landingImages['service_image_4']): ?>
                                <form method="POST" onsubmit="return confirm('Görseli silmek istediğinize emin misiniz?');" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="delete_landing_service_image_4">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="fas fa-trash"></i> Sil
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Service Image 5 -->
                    <div class="col-lg-6 col-md-6">
                        <div class="card border">
                            <div class="card-body">
                                <h6 class="card-title">Hizmet Görseli 5 (Medikal Teslimat)</h6>
                                <div class="mb-3">
                                    <?php if ($landingImages['service_image_5']): ?>
                                        <img src="<?= url($landingImages['service_image_5']) ?>" alt="Service 5" 
                                             class="img-fluid rounded" style="max-height: 200px; width: 100%; object-fit: cover;">
                                    <?php else: ?>
                                        <div class="bg-light rounded p-4 text-center" style="min-height: 150px; display: flex; align-items: center; justify-content: center;">
                                            <div>
                                                <i class="fas fa-image fa-3x text-muted mb-2"></i>
                                                <p class="text-muted mb-0">Görsel yüklenmemiş</p>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <form method="POST" enctype="multipart/form-data" class="mb-2">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="upload_landing_service_image_5">
                                    <input type="file" class="form-control form-control-sm mb-2" name="landing_image_service_image_5" accept="image/*" required>
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            <i class="fas fa-upload"></i> Yükle
                                        </button>
                                    </div>
                                </form>
                                <?php if ($landingImages['service_image_5']): ?>
                                <form method="POST" onsubmit="return confirm('Görseli silmek istediğinize emin misiniz?');" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="delete_landing_service_image_5">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="fas fa-trash"></i> Sil
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Service Image 6 -->
                    <div class="col-lg-6 col-md-6">
                        <div class="card border">
                            <div class="card-body">
                                <h6 class="card-title">Hizmet Görseli 6 (Çiçek Teslimatı)</h6>
                                <div class="mb-3">
                                    <?php if ($landingImages['service_image_6']): ?>
                                        <img src="<?= url($landingImages['service_image_6']) ?>" alt="Service 6" 
                                             class="img-fluid rounded" style="max-height: 200px; width: 100%; object-fit: cover;">
                                    <?php else: ?>
                                        <div class="bg-light rounded p-4 text-center" style="min-height: 150px; display: flex; align-items: center; justify-content: center;">
                                            <div>
                                                <i class="fas fa-image fa-3x text-muted mb-2"></i>
                                                <p class="text-muted mb-0">Görsel yüklenmemiş</p>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <form method="POST" enctype="multipart/form-data" class="mb-2">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="upload_landing_service_image_6">
                                    <input type="file" class="form-control form-control-sm mb-2" name="landing_image_service_image_6" accept="image/*" required>
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            <i class="fas fa-upload"></i> Yükle
                                        </button>
                                    </div>
                                </form>
                                <?php if ($landingImages['service_image_6']): ?>
                                <form method="POST" onsubmit="return confirm('Görseli silmek istediğinize emin misiniz?');" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="delete_landing_service_image_6">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="fas fa-trash"></i> Sil
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <hr class="my-4">
                
                <!-- Müşterilerimiz Görselleri -->
                <h6 class="mb-4"><i class="fas fa-users me-2"></i>Müşterilerimiz Görselleri</h6>
                <p class="text-muted mb-4">Her satırda 5 görsel olacak şekilde toplam 10 müşteri logosu yükleyebilirsiniz.</p>
                
                <div class="row g-4">
                    <?php for ($i = 1; $i <= 10; $i++): ?>
                        <div class="col-lg-2 col-md-3 col-6">
                            <div class="card border">
                                <div class="card-body">
                                    <h6 class="card-title" style="font-size: 0.875rem;">Müşteri <?= $i ?></h6>
                                    <div class="mb-3">
                                        <?php if ($landingImages['client_image_' . $i]): ?>
                                            <img src="<?= url($landingImages['client_image_' . $i]) ?>" alt="Client <?= $i ?>" 
                                                 class="img-fluid rounded" style="max-height: 100px; width: 100%; object-fit: contain; background: var(--gray-50); padding: 0.5rem;">
                                        <?php else: ?>
                                            <div class="bg-light rounded p-3 text-center" style="min-height: 100px; display: flex; align-items: center; justify-content: center;">
                                                <div>
                                                    <i class="fas fa-image fa-2x text-muted mb-2"></i>
                                                    <p class="text-muted mb-0" style="font-size: 0.75rem;">Görsel yok</p>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <form method="POST" enctype="multipart/form-data" class="mb-2">
                                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                        <input type="hidden" name="action" value="upload_landing_client_image_<?= $i ?>">
                                        <input type="file" class="form-control form-control-sm mb-2" name="landing_image_client_image_<?= $i ?>" accept="image/*" required>
                                        <div class="d-flex gap-2">
                                            <button type="submit" class="btn btn-sm btn-primary" style="font-size: 0.75rem; padding: 0.25rem 0.5rem;">
                                                <i class="fas fa-upload"></i> Yükle
                                            </button>
                                        </div>
                                    </form>
                                    <?php if ($landingImages['client_image_' . $i]): ?>
                                    <form method="POST" onsubmit="return confirm('Görseli silmek istediğinize emin misiniz?');" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                        <input type="hidden" name="action" value="delete_landing_client_image_<?= $i ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" style="font-size: 0.75rem; padding: 0.25rem 0.5rem;">
                                            <i class="fas fa-trash"></i> Sil
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endfor; ?>
                </div>
                
                <div class="alert alert-info mt-4">
                    <i class="fas fa-info-circle me-2"></i>
                    <strong>Not:</strong> Landing page görsellerini yükledikten sonra ana sayfayı ziyaret ederek değişiklikleri görebilirsiniz.
                    <a href="<?= url('landing.php') ?>" target="_blank" class="btn btn-sm btn-outline-primary ms-2">
                        <i class="fas fa-external-link-alt"></i> Landing Page'i Görüntüle
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Footer Ayarları -->
<div class="row mt-4">
    <div class="col-12">
        <div class="card content-card">
            <div class="card-header">
                <h5><i class="fas fa-credit-card me-2"></i> Footer Ayarları</h5>
            </div>
            <div class="card-body">
                <!-- Kredi Kartı Logo -->
                <div class="mb-4">
                    <h6 class="mb-3"><i class="fas fa-image me-2"></i>Kredi Kartı Logo</h6>
                    <div class="card border">
                        <div class="card-body">
                            <div class="mb-3">
                                <?php if ($paymentLogoPath): ?>
                                    <img src="<?= urlWithCache($paymentLogoPath) ?>" alt="Kredi Kartı Logoları" 
                                         class="img-fluid rounded" style="max-height: 150px; width: auto; object-fit: contain;">
                                <?php else: ?>
                                    <div class="bg-light rounded p-4 text-center" style="min-height: 150px; display: flex; align-items: center; justify-content: center;">
                                        <div>
                                            <i class="fas fa-credit-card fa-3x text-muted mb-2"></i>
                                            <p class="text-muted mb-0">Kredi kartı logosu yüklenmemiş</p>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <form method="POST" enctype="multipart/form-data" class="mb-2">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="action" value="upload_payment_logo">
                                <input type="file" class="form-control form-control-sm mb-2" name="payment_logo" accept="image/*" required>
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-sm btn-primary">
                                        <i class="fas fa-upload"></i> Yükle
                                    </button>
                                </div>
                            </form>
                            <?php if ($paymentLogoPath): ?>
                            <form method="POST" onsubmit="return confirm('Kredi kartı logosunu silmek istediğinize emin misiniz?');" class="d-inline">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="action" value="delete_payment_logo">
                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                    <i class="fas fa-trash"></i> Sil
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
