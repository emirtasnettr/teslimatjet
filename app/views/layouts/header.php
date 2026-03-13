<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php
    // Site başlığını veritabanından al (title için)
    $db = Database::getInstance();
    $siteTitleForPage = 'Point Kurye';
    try {
        $titleSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'site_title'");
        if ($titleSetting && !empty($titleSetting['setting_value'])) {
            $siteTitleForPage = $titleSetting['setting_value'];
        }
    } catch (Exception $e) {
        // Hata durumunda varsayılan değeri kullan
    }
    ?>
    <title><?= isset($pageTitle) ? e($pageTitle) . ' - ' : '' ?><?= e($siteTitleForPage) ?></title>
    
    <!-- PWA Manifest -->
    <link rel="manifest" href="<?= url('manifest.json') ?>">
    <meta name="theme-color" content="#1a1a1a">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Point Kurye">
    <meta name="application-name" content="Point Kurye">
    <meta name="msapplication-TileColor" content="#1a1a1a">
    <meta name="msapplication-TileImage" content="<?= url('assets/images/logo/appgorsel.png') ?>">
    <link rel="apple-touch-icon" href="<?= url('assets/images/logo/appgorsel.png') ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= url('assets/images/logo/appgorsel.png') ?>">
    <link rel="apple-touch-icon" sizes="152x152" href="<?= url('assets/images/logo/appgorsel.png') ?>">
    <link rel="apple-touch-icon" sizes="144x144" href="<?= url('assets/images/logo/appgorsel.png') ?>">
    <link rel="apple-touch-icon" sizes="120x120" href="<?= url('assets/images/logo/appgorsel.png') ?>">
    <link rel="icon" type="image/png" sizes="512x512" href="<?= url('assets/images/logo/appgorsel.png') ?>">
    <link rel="icon" type="image/png" sizes="192x192" href="<?= url('assets/images/logo/appgorsel.png') ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= url('assets/images/logo/appgorsel.png') ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= url('assets/images/logo/appgorsel.png') ?>">
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- SortableJS -->
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
    
    <!-- Select2 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
    
    <!-- OneSignal Push Notifications -->
    <script src="https://cdn.onesignal.com/sdks/web/v16/OneSignalSDK.page.js" defer></script>
    <script>
      window.OneSignalDeferred = window.OneSignalDeferred || [];
      OneSignalDeferred.push(async function(OneSignal) {
        await OneSignal.init({
          appId: "d1075346-04d6-417d-998f-b73a5f7b3326",
        });
        
        <?php if (isLoggedIn()): ?>
        // Kullanıcı giriş yaptıysa external_id olarak kaydet
        await OneSignal.login("<?= $_SESSION['user_id'] ?>");
        <?php endif; ?>
      });
    </script>
</head>
<body>
    <?php if (isLoggedIn()): ?>
    <div class="wrapper">
        <!-- Sidebar -->
        <nav id="sidebar" class="sidebar">
            <div class="sidebar-header">
                <?php
                // Logo yolunu kontrol et
                $db = Database::getInstance();
                $logoPath = null;
                try {
                    $logoSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'logo_path'");
                    if ($logoSetting && file_exists(ROOT_PATH . '/public/' . $logoSetting['setting_value'])) {
                        $logoPath = $logoSetting['setting_value'];
                    }
                } catch (Exception $e) {
                    // Settings tablosu yoksa devam et
                }
                ?>
                <?php
                // Site başlığını al
                $siteTitle = 'Point Kurye';
                try {
                    $titleSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'site_title'");
                    if ($titleSetting && !empty($titleSetting['setting_value'])) {
                        $siteTitle = $titleSetting['setting_value'];
                    }
                } catch (Exception $e) {
                    // Hata durumunda varsayılan değeri kullan
                }
                ?>
                <?php if ($logoPath): ?>
                    <div class="logo-container">
                        <img src="<?= urlWithCache($logoPath) ?>" alt="Logo" class="sidebar-logo">
                    </div>
                <?php else: ?>
                    <div class="logo-container">
                        <span class="sidebar-logo-text"><?= e($siteTitle) ?></span>
                    </div>
                <?php endif; ?>
            </div>
            <ul class="list-unstyled components">
                <?php
                // Aktif sayfayı belirle
                $requestUri = $_SERVER['REQUEST_URI'] ?? '';
                $requestUri = parse_url($requestUri, PHP_URL_PATH);
                $requestUri = trim($requestUri, '/');
                
                // Wrapper dosyaları için kontrol
                if (strpos($requestUri, 'admin/') !== false) {
                    $currentPage = str_replace('admin/', '', $requestUri);
                } elseif (strpos($requestUri, 'customer/') !== false) {
                    $currentPage = str_replace('customer/', '', $requestUri);
                } elseif (strpos($requestUri, 'courier/') !== false) {
                    $currentPage = str_replace('courier/', '', $requestUri);
                } else {
                    $currentPage = $requestUri;
                }
                
                // PHP uzantısını kaldır
                $currentPage = str_replace('.php', '', $currentPage);
                ?>
                <li>
                    <a href="<?= url('dashboard.php') ?>" class="nav-link <?= (empty($currentPage) || $currentPage === 'dashboard' || $currentPage === 'index') ? 'active' : '' ?>">
                        <i class="fas fa-home"></i> <span><?= (hasRole('admin') || hasRole('operation_manager') || hasRole('operation_specialist')) ? 'Canlı Operasyon' : 'Ana Sayfa' ?></span>
                    </a>
                </li>
                <?php if (hasRole('admin') || hasRole('operation_manager') || hasRole('operation_specialist')): ?>
                    <li>
                        <a href="<?= url('admin/deliveries.php') ?>" class="nav-link <?= (strpos($requestUri, 'deliveries') !== false || strpos($requestUri, 'delivery-detail') !== false) ? 'active' : '' ?>">
                            <i class="fas fa-box"></i> <span>Teslimatlar</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= url('admin/customers.php') ?>" class="nav-link <?= (strpos($requestUri, 'customers') !== false || strpos($requestUri, 'customer-detail') !== false) ? 'active' : '' ?>">
                            <i class="fas fa-users"></i> <span>Müşteriler</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= url('admin/couriers.php') ?>" class="nav-link <?= (strpos($requestUri, 'couriers') !== false || strpos($requestUri, 'courier-detail') !== false) ? 'active' : '' ?>">
                            <i class="fas fa-motorcycle"></i> <span>Kuryeler</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= url('admin/courier-payments.php') ?>" class="nav-link <?= strpos($requestUri, 'courier-payments') !== false ? 'active' : '' ?>">
                            <i class="fas fa-money-check-alt"></i> <span>Kurye Ödemeleri</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= url('admin/route-fees.php') ?>" class="nav-link <?= strpos($requestUri, 'route-fees') !== false ? 'active' : '' ?>">
                            <i class="fas fa-route"></i> <span>Mesafe Ücretleri</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= url('admin/delivery-types.php') ?>" class="nav-link <?= strpos($requestUri, 'delivery-types') !== false ? 'active' : '' ?>">
                            <i class="fas fa-shipping-fast"></i> <span>Teslimat Tipleri</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= url('admin/credit-requests.php') ?>" class="nav-link <?= strpos($requestUri, 'credit-requests') !== false ? 'active' : '' ?>">
                            <i class="fas fa-hand-holding-usd"></i> <span>Pul Talepleri</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= url('admin/payment-notifications.php') ?>" class="nav-link <?= strpos($requestUri, 'payment-notifications') !== false ? 'active' : '' ?>">
                            <i class="fas fa-bell"></i> <span>Ödeme Bildirimleri</span>
                        </a>
                    </li>
                    <?php if (hasRole('admin')): ?>
                    <li>
                        <a href="<?= url('admin/bank-accounts.php') ?>" class="nav-link <?= strpos($requestUri, 'bank-accounts') !== false ? 'active' : '' ?>">
                            <i class="fas fa-university"></i> <span>Banka Hesapları</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= url('admin/users.php') ?>" class="nav-link <?= strpos($requestUri, 'users') !== false ? 'active' : '' ?>">
                            <i class="fas fa-user-shield"></i> <span>Kullanıcılar</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= url('admin/settings.php') ?>" class="nav-link <?= strpos($requestUri, 'settings') !== false ? 'active' : '' ?>">
                            <i class="fas fa-cog"></i> <span>Ayarlar</span>
                        </a>
                    </li>
                    <?php endif; ?>
                <?php elseif (hasRole('customer')): ?>
                    <li>
                        <a href="<?= url('customer/new-delivery.php') ?>" class="nav-link <?= strpos($requestUri, 'new-delivery') !== false ? 'active' : '' ?>">
                            <i class="fas fa-plus-circle"></i> <span>Yeni Teslimat</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= url('customer/deliveries.php') ?>" class="nav-link <?= (strpos($requestUri, 'deliveries') !== false || strpos($requestUri, 'delivery-detail') !== false) ? 'active' : '' ?>">
                            <i class="fas fa-list"></i> <span>Teslimatlarım</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= url('customer/addresses.php') ?>" class="nav-link <?= strpos($requestUri, 'addresses') !== false ? 'active' : '' ?>">
                            <i class="fas fa-map-marked-alt"></i> <span>Adreslerim</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= url('customer/invoices.php') ?>" class="nav-link <?= (strpos($requestUri, 'invoices') !== false || strpos($requestUri, 'download-invoice') !== false) ? 'active' : '' ?>">
                            <i class="fas fa-file-invoice"></i> <span>Faturalarım</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= url('customer/credit.php') ?>" class="nav-link <?= strpos($requestUri, 'credit') !== false ? 'active' : '' ?>">
                            <i class="fas fa-credit-card"></i> <span>Cari Özet</span>
                        </a>
                    </li>
                <?php elseif (hasRole('courier')): ?>
                    <!-- Kurye menüsü mobilde bottom nav'da, desktop'ta sidebar'da gösterilir -->
                    <li class="d-none d-md-block">
                        <a href="<?= url('courier/deliveries.php') ?>" class="nav-link <?= (strpos($requestUri, 'deliveries') !== false || strpos($requestUri, 'delivery-detail') !== false) ? 'active' : '' ?>">
                            <i class="fas fa-box"></i> <span>Teslimatlarım</span>
                        </a>
                    </li>
                    <li class="d-none d-md-block">
                        <a href="<?= url('courier/pool.php') ?>" class="nav-link <?= strpos($requestUri, 'pool') !== false ? 'active' : '' ?>">
                            <i class="fas fa-swimming-pool"></i> <span>İş Havuzu</span>
                        </a>
                    </li>
                    <li class="d-none d-md-block">
                        <a href="<?= url('courier/earnings.php') ?>" class="nav-link <?= strpos($requestUri, 'earnings') !== false ? 'active' : '' ?>">
                            <i class="fas fa-money-bill-wave"></i> <span>Kazançlarım</span>
                        </a>
                    </li>
                    <li class="d-none d-md-block">
                        <a href="<?= url('courier/payments.php') ?>" class="nav-link <?= strpos($requestUri, 'payments') !== false ? 'active' : '' ?>">
                            <i class="fas fa-money-check-alt"></i> <span>Ödemelerim</span>
                        </a>
                    </li>
                    <li class="d-none d-md-block">
                        <a href="<?= url('courier/bank-accounts.php') ?>" class="nav-link <?= strpos($requestUri, 'bank-accounts') !== false ? 'active' : '' ?>">
                            <i class="fas fa-university"></i> <span>Banka Hesaplarım</span>
                        </a>
                    </li>
                <?php elseif (hasRole('accountant')): ?>
                    <li>
                        <a href="<?= url('accountant/pending-invoices.php') ?>" class="nav-link <?= strpos($requestUri, 'pending-invoices') !== false ? 'active' : '' ?>">
                            <i class="fas fa-clock"></i> <span>Bekleyen Faturalar</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?= url('accountant/invoices.php') ?>" class="nav-link <?= (strpos($requestUri, 'invoices') !== false && strpos($requestUri, 'pending') === false) ? 'active' : '' ?>">
                            <i class="fas fa-file-invoice"></i> <span>Kesilen Faturalar</span>
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
            <div class="sidebar-footer">
                <div class="dropdown">
                    <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-user"></i> <span><?= e($_SESSION['user_name']) ?></span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="<?= url('profile.php') ?>">
                            <i class="fas fa-user-edit"></i> Profil
                        </a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= url('logout.php') ?>">
                            <i class="fas fa-sign-out-alt"></i> Çıkış
                        </a></li>
                    </ul>
                </div>
            </div>
        </nav>
        
        <!-- Page Content -->
        <div id="content" class="content-wrapper">
            <!-- Top Bar -->
            <nav class="navbar navbar-light bg-light border-bottom">
                <div class="container-fluid">
                    <button type="button" id="sidebarCollapse" class="btn btn-outline-secondary">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div class="ms-auto d-flex align-items-center gap-2">
                        <?php if (hasRole('customer')): ?>
                        <a href="<?= url('customer/new-delivery.php') ?>" class="btn btn-primary btn-sm">
                            <i class="fas fa-plus"></i> Yeni Teslimat
                        </a>
                        <?php endif; ?>
                        <div class="dropdown">
                            <button class="btn btn-outline-secondary position-relative notification-btn" type="button" id="notificationDropdown">
                                <i class="fas fa-bell"></i>
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger notification-badge" id="notificationBadge" style="display: none;">
                                    0
                                </span>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end notification-dropdown" id="notificationMenu">
                                <div class="notification-header">
                                    <div class="d-flex align-items-center justify-content-between">
                                        <h6 class="mb-0 fw-bold">
                                            <i class="fas fa-bell me-2"></i>Bildirimler
                                        </h6>
                                        <button class="btn btn-sm btn-link text-muted p-0" id="markAllRead" style="display: none;">
                                            <small>Tümünü okundu işaretle</small>
                                        </button>
                                    </div>
                                </div>
                                <div class="notification-body">
                                    <div class="notification-empty">
                                        <div class="empty-icon">
                                            <i class="fas fa-bell-slash"></i>
                                        </div>
                                        <p class="empty-text">Şimdilik bildirim yok</p>
                                        <small class="empty-subtext">Yeni bildirimler burada görünecek</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </nav>
            
            <main class="container-fluid py-4">
            
                <?php
                $flash = getFlash();
                if ($flash):
                ?>
                <div class="toast-notification <?= $flash['type'] ?>" id="flashToast">
                    <div class="toast-icon">
                        <?php if ($flash['type'] === 'success'): ?>
                            <i class="fas fa-check-circle"></i>
                        <?php elseif ($flash['type'] === 'error'): ?>
                            <i class="fas fa-exclamation-circle"></i>
                        <?php elseif ($flash['type'] === 'warning'): ?>
                            <i class="fas fa-exclamation-triangle"></i>
                        <?php else: ?>
                            <i class="fas fa-info-circle"></i>
                        <?php endif; ?>
                    </div>
                    <div class="toast-content">
                        <span class="toast-message"><?= e($flash['message']) ?></span>
                    </div>
                    <button class="toast-close" onclick="closeToast()">
                        <i class="fas fa-times"></i>
                    </button>
                    <div class="toast-progress"></div>
                </div>
                <?php endif; ?>
    <?php else: ?>
    <main class="container-fluid py-4">
        <?php
        $flash = getFlash();
        if ($flash):
        ?>
        <div class="toast-notification <?= $flash['type'] ?>" id="flashToast">
            <div class="toast-icon">
                <?php if ($flash['type'] === 'success'): ?>
                    <i class="fas fa-check-circle"></i>
                <?php elseif ($flash['type'] === 'error'): ?>
                    <i class="fas fa-exclamation-circle"></i>
                <?php elseif ($flash['type'] === 'warning'): ?>
                    <i class="fas fa-exclamation-triangle"></i>
                <?php else: ?>
                    <i class="fas fa-info-circle"></i>
                <?php endif; ?>
            </div>
            <div class="toast-content">
                <span class="toast-message"><?= e($flash['message']) ?></span>
            </div>
            <button class="toast-close" onclick="closeToast()">
                <i class="fas fa-times"></i>
            </button>
            <div class="toast-progress"></div>
        </div>
        <?php endif; ?>
    <?php endif; // isLoggedIn() ?>
