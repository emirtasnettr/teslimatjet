<?php
declare(strict_types=1);
session_start();

/*
|--------------------------------------------------------------------------
| Kurulum Kilidi
|--------------------------------------------------------------------------
*/
$installLockFile = dirname(__DIR__) . '/.installed';

if (file_exists($installLockFile) && !isset($_GET['force'])) {
    die('
    <!DOCTYPE html>
    <html lang="tr">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Kurulum Tamamlandı</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
        <style>
            body { background: #f5f5f5; padding-top: 100px; }
            .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-body text-center p-5">
                            <i class="fas fa-check-circle text-success" style="font-size: 4rem;"></i>
                            <h3 class="mt-4">Kurulum Zaten Tamamlanmış</h3>
                            <p class="text-muted">Bu sistem zaten kurulmuş görünüyor.</p>
                            <a href="login.php" class="btn btn-primary mt-3">Giriş Sayfasına Git</a>
                            <br><br>
                            <small class="text-muted">
                                Yeniden kurulum yapmak istiyorsanız, 
                                <a href="?force=1">buraya tıklayın</a>
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </body>
    </html>
    ');
}

/*
|--------------------------------------------------------------------------
| Step Yönetimi
|--------------------------------------------------------------------------
*/
// Gerekli klasörleri oluştur
$uploadsPath = dirname(__DIR__) . '/public/uploads';
$logsPath = dirname(__DIR__) . '/logs';
if (!file_exists($uploadsPath)) {
    @mkdir($uploadsPath, 0755, true);
}
if (!file_exists($logsPath)) {
    @mkdir($logsPath, 0755, true);
}

$step = isset($_GET['step']) ? (int)$_GET['step'] : 1;
$errors = [];
$success = [];

// Step 1'i atla, direkt step 2'ye (veritabanı) yönlendir
if ($step === 1) {
    $step = 2;
    $_SESSION['install_step'] = 2;
}

// Step koruması
if ($step > 2 && $step < 5 && empty($_SESSION['install_db'])) {
    $step = 2;
    header('Location: install.php?step=2');
    exit;
}

/*
|--------------------------------------------------------------------------
| POST İşlemleri
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentStep = (int)($_POST['step'] ?? $step);

    /* ---------- STEP 1: Veritabanı Bağlantısı ---------- */
    if ($currentStep === 1) {
        $dbHost = trim($_POST['db_host'] ?? 'localhost');
        $dbPort = trim($_POST['db_port'] ?? '3306');
        $dbName = trim($_POST['db_name'] ?? '');
        $dbUser = trim($_POST['db_user'] ?? '');
        $dbPass = $_POST['db_pass'] ?? '';

        if (empty($dbName) || empty($dbUser)) {
            $errors[] = 'Veritabanı adı ve kullanıcı adı zorunludur.';
            $step = 2;
        } else {
            try {
                // Veritabanı bağlantısını test et
                $pdo = new PDO(
                    "mysql:host={$dbHost};port={$dbPort};charset=utf8mb4",
                    $dbUser,
                    $dbPass,
                    [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_TIMEOUT => 5
                    ]
                );

                // Veritabanı adını güvenli hale getir
                $dbNameSafe = preg_replace('/[^a-zA-Z0-9_]/', '', $dbName);
                if ($dbNameSafe !== $dbName) {
                    throw new Exception('Veritabanı adı geçersiz karakterler içeriyor.');
                }

                // Veritabanının var olup olmadığını kontrol et
                $stmt = $pdo->query("SHOW DATABASES LIKE " . $pdo->quote($dbNameSafe));
                if ($stmt->rowCount() === 0) {
                    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbNameSafe}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                    $success[] = "Veritabanı '{$dbNameSafe}' başarıyla oluşturuldu.";
                }

                // Bağlantıyı test et
                $pdoTest = new PDO(
                    "mysql:host={$dbHost};port={$dbPort};dbname={$dbNameSafe};charset=utf8mb4",
                    $dbUser,
                    $dbPass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );
                $pdoTest->query("SELECT 1");

                $_SESSION['install_db'] = [
                    'host' => $dbHost,
                    'port' => $dbPort,
                    'dbname' => $dbNameSafe,
                    'username' => $dbUser,
                    'password' => $dbPass,
                ];
                
                $_SESSION['install_step'] = 3;
                header('Location: install.php?step=3');
                exit;

            } catch (PDOException $e) {
                $errors[] = 'Veritabanı bağlantı hatası: ' . $e->getMessage();
                $step = 2;
            } catch (Exception $e) {
                $errors[] = 'Hata: ' . $e->getMessage();
                $step = 2;
            }
        }
    }

    /* ---------- STEP 2: SQL Şeması Yükleme ---------- */
    if ($currentStep === 2) {
        try {
            $db = $_SESSION['install_db'];
            $pdo = new PDO(
                "mysql:host={$db['host']};port={$db['port']};dbname={$db['dbname']};charset=utf8mb4",
                $db['username'],
                $db['password'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );

            $sqlFile = dirname(__DIR__) . '/database/schema.sql';
            if (!file_exists($sqlFile)) {
                throw new Exception('schema.sql dosyası bulunamadı.');
            }

            $sql = file_get_contents($sqlFile);
            $sql = preg_replace('/CREATE DATABASE.*?;/i', '', $sql);
            $sql = preg_replace('/USE.*?;/i', '', $sql);
            $sql = preg_replace('/SET SQL_MODE.*?;/i', '', $sql);
            $sql = preg_replace('/SET time_zone.*?;/i', '', $sql);
            $sql = preg_replace('/INSERT INTO `users`/i', 'INSERT IGNORE INTO `users`', $sql);

            $statements = array_filter(array_map('trim', explode(';', $sql)));
            $executed = 0;
            foreach ($statements as $statement) {
                if (!empty($statement) && strlen($statement) > 10) {
                    try {
                        $pdo->exec($statement);
                        $executed++;
                    } catch (PDOException $e) {
                        if (strpos($e->getCode(), '23000') === false && strpos($e->getCode(), '42S02') === false) {
                            throw $e;
                        }
                    }
                }
            }
            
            // Settings tablosunu oluştur
            try {
                $pdo->exec("CREATE TABLE IF NOT EXISTS `settings` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `setting_key` varchar(255) NOT NULL,
                    `setting_value` text,
                    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `setting_key` (`setting_key`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            } catch (PDOException $e) {
                // Tablo zaten varsa sorun değil
            }

            $_SESSION['install_step'] = 4;
            header('Location: install.php?step=4');
            exit;

        } catch (Throwable $e) {
            $errors[] = 'SQL şema yükleme hatası: ' . $e->getMessage();
        }
    }

    /* ---------- STEP 3: Site Ayarları ve Admin ---------- */
    if ($currentStep === 3) {
        try {
            $db = $_SESSION['install_db'];
            
            $siteTitle = $_POST['site_title'] ?? 'Point Kurye';
            $baseUrl = $_POST['base_url'] ?? '';
            $adminEmail = $_POST['admin_email'] ?? '';
            $adminPassword = $_POST['admin_password'] ?? '';
            $adminName = $_POST['admin_name'] ?? 'Admin';
            $adminPhone = $_POST['admin_phone'] ?? '';

            if (empty($adminEmail) || empty($adminPassword)) {
                throw new Exception('Admin e-posta ve şifre zorunludur.');
            }

            if (strlen($adminPassword) < 6) {
                throw new Exception('Admin şifresi en az 6 karakter olmalıdır.');
            }

            $pdo = new PDO(
                "mysql:host={$db['host']};port={$db['port']};dbname={$db['dbname']}",
                $db['username'],
                $db['password'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );

            // Site ayarlarını kaydet
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute(['site_title', $siteTitle, $siteTitle]);
            
            if (!empty($baseUrl)) {
                $stmt->execute(['base_url', $baseUrl, $baseUrl]);
            }

            // Admin kullanıcısı oluştur veya güncelle
            $checkStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND role = 'admin'");
            $checkStmt->execute([$adminEmail]);
            $existingAdmin = $checkStmt->fetch();
            
            if ($existingAdmin) {
                $stmt = $pdo->prepare(
                    "UPDATE users SET 
                     password = ?, 
                     full_name = ?, 
                     phone = ?, 
                     is_active = 1,
                     updated_at = NOW()
                     WHERE id = ?"
                );
                $stmt->execute([
                    password_hash($adminPassword, PASSWORD_DEFAULT),
                    $adminName,
                    $adminPhone ?: null,
                    $existingAdmin['id']
                ]);
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO users (email, password, role, full_name, phone, is_active, created_at)
                     VALUES (?, ?, ?, ?, ?, 1, NOW())
                     ON DUPLICATE KEY UPDATE 
                     password = VALUES(password),
                     full_name = VALUES(full_name),
                     phone = VALUES(phone),
                     is_active = 1"
                );
                $stmt->execute([
                    $adminEmail,
                    password_hash($adminPassword, PASSWORD_DEFAULT),
                    'admin',
                    $adminName,
                    $adminPhone ?: null
                ]);
            }

            // Config dosyasını oluştur
            $configContent = "<?php\nreturn " . var_export([
                'host' => $db['host'],
                'port' => $db['port'],
                'dbname' => $db['dbname'],
                'username' => $db['username'],
                'password' => $db['password'],
                'charset' => 'utf8mb4',
                'options' => [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ],
            ], true) . ";\n";

            file_put_contents(dirname(__DIR__) . '/config/database.php', $configContent);

            // Gerekli klasörleri oluştur
            @mkdir(dirname(__DIR__) . '/public/uploads', 0755, true);
            @mkdir(dirname(__DIR__) . '/public/uploads/invoices', 0755, true);
            @mkdir(dirname(__DIR__) . '/logs', 0755, true);

            // Kurulum kilidini oluştur
            file_put_contents($installLockFile, date('Y-m-d H:i:s'));

            $_SESSION['install_step'] = 4;
            header('Location: install.php?step=4');
            exit;

        } catch (Throwable $e) {
            $errors[] = 'Kurulum hatası: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kurulum Sihirbazı - Point Kurye</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 2rem 0;
        }
        .install-container {
            max-width: 800px;
            margin: 0 auto;
        }
        .install-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            overflow: hidden;
        }
        .install-header {
            background: linear-gradient(135deg, #1A4BA0 0%, #1999CB 100%);
            color: white;
            padding: 2rem;
            text-align: center;
        }
        .install-body {
            padding: 2rem;
        }
        .step-indicator {
            display: flex;
            justify-content: space-between;
            margin-bottom: 2rem;
            position: relative;
        }
        .step-indicator::before {
            content: '';
            position: absolute;
            top: 20px;
            left: 0;
            right: 0;
            height: 2px;
            background: #e0e0e0;
            z-index: 0;
        }
        .step-item {
            flex: 1;
            text-align: center;
            position: relative;
            z-index: 1;
        }
        .step-number {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #e0e0e0;
            color: #666;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 0.5rem;
            font-weight: bold;
            transition: all 0.3s;
        }
        .step-item.active .step-number {
            background: #1A4BA0;
            color: white;
        }
        .step-item.completed .step-number {
            background: #28a745;
            color: white;
        }
        .step-label {
            font-size: 0.875rem;
            color: #666;
        }
        .step-item.active .step-label {
            color: #1A4BA0;
            font-weight: 600;
        }
        .form-label {
            font-weight: 600;
            color: #333;
            margin-bottom: 0.5rem;
        }
        .btn-install {
            background: linear-gradient(135deg, #1A4BA0 0%, #1999CB 100%);
            border: none;
            color: white;
            padding: 0.75rem 2rem;
            font-weight: 600;
            border-radius: 8px;
            transition: all 0.3s;
        }
        .btn-install:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(26, 75, 160, 0.3);
            color: white;
        }
        .alert {
            border-radius: 8px;
            border: none;
        }
        .info-box {
            background: #f8f9fa;
            border-left: 4px solid #1A4BA0;
            padding: 1rem;
            border-radius: 4px;
            margin-bottom: 1rem;
        }
        .info-box i {
            color: #1A4BA0;
            margin-right: 0.5rem;
        }
    </style>
</head>
<body>
    <div class="install-container">
        <div class="install-card">
            <div class="install-header">
                <h2><i class="fas fa-rocket me-2"></i>Kurulum Sihirbazı</h2>
                <p class="mb-0">Point Kurye Teslimat Yönetim Sistemi</p>
            </div>
            
            <div class="install-body">
                <!-- Step Indicator -->
                <div class="step-indicator">
                    <div class="step-item <?= $step >= 2 ? 'active' : '' ?> <?= $step > 2 ? 'completed' : '' ?>">
                        <div class="step-number">1</div>
                        <div class="step-label">Veritabanı</div>
                    </div>
                    <div class="step-item <?= $step >= 3 ? 'active' : '' ?> <?= $step > 3 ? 'completed' : '' ?>">
                        <div class="step-number">2</div>
                        <div class="step-label">Şema</div>
                    </div>
                    <div class="step-item <?= $step >= 4 ? 'active' : '' ?> <?= $step > 4 ? 'completed' : '' ?>">
                        <div class="step-number">3</div>
                        <div class="step-label">Ayarlar</div>
                    </div>
                    <div class="step-item <?= $step >= 4 ? 'active' : '' ?>">
                        <div class="step-number">4</div>
                        <div class="step-label">Tamamlandı</div>
                    </div>
                </div>

                <!-- Error Messages -->
                <?php if (!empty($errors)): ?>
                    <?php foreach ($errors as $error): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <!-- Success Messages -->
                <?php if (!empty($success)): ?>
                    <?php foreach ($success as $msg): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($msg) ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <!-- STEP 1: Veritabanı Bağlantısı -->
                <?php if ($step === 2): ?>
                    <h4 class="mb-4"><i class="fas fa-database me-2"></i>Veritabanı Bağlantı Bilgileri</h4>
                    
                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        <strong>Bilgi:</strong> Hosting panelinizden aldığınız veritabanı bilgilerini girin. 
                        Veritabanı yoksa otomatik olarak oluşturulacaktır.
                    </div>

                    <form method="post" action="install.php?step=2">
                        <input type="hidden" name="step" value="1">
                        
                        <div class="mb-3">
                            <label class="form-label">Veritabanı Sunucusu (Host)</label>
                            <input type="text" name="db_host" class="form-control" value="<?= htmlspecialchars($_POST['db_host'] ?? 'localhost') ?>" required>
                            <small class="text-muted">Genellikle "localhost" veya hosting sağlayıcınızın verdiği adres</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Port</label>
                            <input type="text" name="db_port" class="form-control" value="<?= htmlspecialchars($_POST['db_port'] ?? '3306') ?>" required>
                            <small class="text-muted">MySQL portu (genellikle 3306)</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Veritabanı Adı</label>
                            <input type="text" name="db_name" class="form-control" value="<?= htmlspecialchars($_POST['db_name'] ?? '') ?>" placeholder="delivery_system" required>
                            <small class="text-muted">Veritabanı adınız (yoksa otomatik oluşturulacak)</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Veritabanı Kullanıcı Adı</label>
                            <input type="text" name="db_user" class="form-control" value="<?= htmlspecialchars($_POST['db_user'] ?? '') ?>" required>
                            <small class="text-muted">Veritabanı kullanıcı adınız</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Veritabanı Şifresi</label>
                            <input type="password" name="db_pass" class="form-control" value="<?= htmlspecialchars($_POST['db_pass'] ?? '') ?>" required>
                            <small class="text-muted">Veritabanı şifreniz</small>
                        </div>

                        <button type="submit" class="btn btn-install w-100">
                            <i class="fas fa-arrow-right me-2"></i>Bağlantıyı Test Et ve Devam Et
                        </button>
                    </form>

                <!-- STEP 2: SQL Şeması -->
                <?php elseif ($step === 3): ?>
                    <h4 class="mb-4"><i class="fas fa-table me-2"></i>Veritabanı Şeması Yükleme</h4>
                    
                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        <strong>Bilgi:</strong> Veritabanı tabloları ve yapıları oluşturulacak. Bu işlem birkaç saniye sürebilir.
                    </div>

                    <form method="post" action="install.php?step=3">
                        <input type="hidden" name="step" value="2">
                        <button type="submit" class="btn btn-install w-100">
                            <i class="fas fa-download me-2"></i>Şemayı Yükle ve Devam Et
                        </button>
                    </form>

                <!-- STEP 3: Site Ayarları ve Admin -->
                <?php elseif ($step === 4): ?>
                    <h4 class="mb-4"><i class="fas fa-cog me-2"></i>Site Ayarları ve Admin Hesabı</h4>
                    
                    <form method="post" action="install.php?step=4">
                        <input type="hidden" name="step" value="3">
                        
                        <h5 class="mb-3"><i class="fas fa-globe me-2"></i>Site Ayarları</h5>
                        
                        <div class="mb-3">
                            <label class="form-label">Site Başlığı</label>
                            <input type="text" name="site_title" class="form-control" value="<?= htmlspecialchars($_POST['site_title'] ?? 'Point Kurye') ?>" required>
                            <small class="text-muted">Sitenizin görünen adı</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Base URL (Opsiyonel)</label>
                            <input type="url" name="base_url" class="form-control" value="<?= htmlspecialchars($_POST['base_url'] ?? '') ?>" placeholder="https://ornek.com">
                            <small class="text-muted">Sitenizin tam URL'i (otomatik tespit edilebilir, boş bırakabilirsiniz)</small>
                        </div>

                        <hr class="my-4">

                        <h5 class="mb-3"><i class="fas fa-user-shield me-2"></i>Admin Hesabı</h5>
                        
                        <div class="mb-3">
                            <label class="form-label">Admin E-posta</label>
                            <input type="email" name="admin_email" class="form-control" value="<?= htmlspecialchars($_POST['admin_email'] ?? '') ?>" placeholder="admin@example.com" required>
                            <small class="text-muted">Admin girişi için e-posta adresi</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Admin Şifresi</label>
                            <input type="password" name="admin_password" class="form-control" minlength="6" required>
                            <small class="text-muted">En az 6 karakter</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Admin Ad Soyad</label>
                            <input type="text" name="admin_name" class="form-control" value="<?= htmlspecialchars($_POST['admin_name'] ?? 'Admin') ?>" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Admin Telefon (Opsiyonel)</label>
                            <input type="text" name="admin_phone" class="form-control" value="<?= htmlspecialchars($_POST['admin_phone'] ?? '') ?>" placeholder="05XX XXX XX XX">
                        </div>

                        <button type="submit" class="btn btn-install w-100">
                            <i class="fas fa-check me-2"></i>Kurulumu Tamamla
                        </button>
                    </form>

                <!-- STEP 4: Tamamlandı -->
                <?php elseif ($step >= 4 && isset($_SESSION['install_db'])): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-check-circle text-success" style="font-size: 5rem;"></i>
                        <h3 class="mt-4">Kurulum Başarıyla Tamamlandı!</h3>
                        <p class="text-muted mb-4">
                            Sisteminiz kuruldu ve kullanıma hazır. 
                            Aşağıdaki bilgileri not alın ve güvenli bir yerde saklayın.
                        </p>

                        <div class="card bg-light mb-4">
                            <div class="card-body text-start">
                                <h5 class="card-title"><i class="fas fa-key me-2"></i>Giriş Bilgileri</h5>
                                <p class="mb-1"><strong>E-posta:</strong> <?= htmlspecialchars($_POST['admin_email'] ?? 'Belirtilen e-posta') ?></p>
                                <p class="mb-0"><strong>Şifre:</strong> Kurulum sırasında girdiğiniz şifre</p>
                            </div>
                        </div>

                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <strong>Güvenlik Uyarısı:</strong> Kurulum tamamlandıktan sonra bu sayfaya erişim engellenecektir. 
                            Eğer yeniden kurulum yapmak isterseniz, <code>.installed</code> dosyasını silmeniz gerekir.
                        </div>

                        <a href="login.php" class="btn btn-install btn-lg">
                            <i class="fas fa-sign-in-alt me-2"></i>Giriş Sayfasına Git
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="text-center mt-4 text-white">
            <small>Point Kurye Teslimat Yönetim Sistemi v1.0</small>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
