            </main>
        </div>
    </div>
    
    <?php if (isLoggedIn() && hasRole('courier')): ?>
    <!-- Kurye Mobil Bottom Navigation -->
    <?php
    $requestUri = $_SERVER['REQUEST_URI'] ?? '';
    $currentPath = parse_url($requestUri, PHP_URL_PATH);
    ?>
    <nav class="courier-bottom-nav">
        <a href="<?= url('dashboard.php') ?>" class="bottom-nav-item <?= (strpos($currentPath, 'dashboard') !== false || $currentPath === '/' || $currentPath === '/public/' || $currentPath === '/public/index.php') ? 'active' : '' ?>">
            <i class="fas fa-home"></i>
            <span>Ana Sayfa</span>
        </a>
        <a href="<?= url('courier/pool.php') ?>" class="bottom-nav-item <?= strpos($currentPath, 'pool') !== false ? 'active' : '' ?>">
            <i class="fas fa-layer-group"></i>
            <span>İş Havuzu</span>
        </a>
        <a href="<?= url('courier/deliveries.php') ?>" class="bottom-nav-item <?= (strpos($currentPath, 'deliveries') !== false || strpos($currentPath, 'delivery-detail') !== false) ? 'active' : '' ?>">
            <i class="fas fa-box"></i>
            <span>Teslimatlar</span>
        </a>
        <a href="<?= url('courier/earnings.php') ?>" class="bottom-nav-item <?= strpos($currentPath, 'earnings') !== false ? 'active' : '' ?>">
            <i class="fas fa-wallet"></i>
            <span>Kazanç</span>
        </a>
        <a href="<?= url('courier/payments.php') ?>" class="bottom-nav-item <?= strpos($currentPath, 'payments') !== false ? 'active' : '' ?>">
            <i class="fas fa-money-check-alt"></i>
            <span>Ödemeler</span>
        </a>
        <a href="<?= url('profile.php') ?>" class="bottom-nav-item <?= strpos($currentPath, 'profile') !== false ? 'active' : '' ?>">
            <i class="fas fa-user"></i>
            <span>Profil</span>
        </a>
    </nav>
    
    <style>
    /* =============================================
       TOAST NOTİFİCATİON SİSTEMİ
       ============================================= */
    .toast-notification {
        position: fixed;
        bottom: 20px;
        right: 20px;
        min-width: 300px;
        max-width: calc(100vw - 40px);
        background: white;
        border-radius: 12px;
        box-shadow: 0 10px 40px rgba(0,0,0,0.2), 0 0 0 1px rgba(0,0,0,0.05);
        display: flex;
        align-items: center;
        padding: 14px 18px;
        gap: 12px;
        z-index: 99999;
        opacity: 0;
        transform: translateX(400px);
        animation: toastSlideIn 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
        overflow: hidden;
    }
    
    .toast-notification.hiding {
        animation: toastSlideOut 0.3s ease-in forwards;
    }
    
    @keyframes toastSlideIn {
        0% {
            opacity: 0;
            transform: translateX(400px) scale(0.8);
        }
        100% {
            opacity: 1;
            transform: translateX(0) scale(1);
        }
    }
    
    @keyframes toastSlideOut {
        0% {
            opacity: 1;
            transform: translateX(0) scale(1);
        }
        100% {
            opacity: 0;
            transform: translateX(400px) scale(0.8);
        }
    }
    
    .toast-notification .toast-icon {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        flex-shrink: 0;
    }
    
    .toast-notification.success .toast-icon {
        background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
        color: #155724;
    }
    
    .toast-notification.error .toast-icon {
        background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
        color: #721c24;
    }
    
    .toast-notification.warning .toast-icon {
        background: linear-gradient(135deg, #fff3cd 0%, #ffeeba 100%);
        color: #856404;
    }
    
    .toast-notification.info .toast-icon {
        background: linear-gradient(135deg, #d1ecf1 0%, #bee5eb 100%);
        color: #0c5460;
    }
    
    .toast-notification .toast-content {
        flex: 1;
        min-width: 0;
    }
    
    .toast-notification .toast-message {
        font-size: 15px;
        font-weight: 500;
        color: #1a1a2e;
        line-height: 1.4;
        display: block;
    }
    
    .toast-notification .toast-close {
        width: 32px;
        height: 32px;
        border: none;
        background: #f5f5f5;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        color: #666;
        transition: all 0.2s;
        flex-shrink: 0;
    }
    
    .toast-notification .toast-close:hover {
        background: #e0e0e0;
        color: #333;
    }
    
    .toast-notification .toast-close:active {
        transform: scale(0.95);
    }
    
    .toast-notification .toast-progress {
        position: absolute;
        bottom: 0;
        left: 0;
        height: 3px;
        border-radius: 0 0 12px 12px;
        animation: toastProgress 3s linear forwards;
    }
    
    .toast-notification.success .toast-progress {
        background: linear-gradient(90deg, #28a745, #20c997);
    }
    
    .toast-notification.error .toast-progress {
        background: linear-gradient(90deg, #dc3545, #e83e8c);
    }
    
    .toast-notification.warning .toast-progress {
        background: linear-gradient(90deg, #ffc107, #fd7e14);
    }
    
    .toast-notification.info .toast-progress {
        background: linear-gradient(90deg, #17a2b8, #6f42c1);
    }
    
    @keyframes toastProgress {
        0% {
            width: 100%;
        }
        100% {
            width: 0%;
        }
    }
    
    /* Mobil optimizasyonu */
    @media (max-width: 768px) {
        .toast-notification {
            bottom: 20px;
            right: 15px;
            left: 15px;
            min-width: auto;
            width: calc(100vw - 30px);
            max-width: none;
            padding: 14px 16px;
            gap: 12px;
            transform: translateY(100px);
        }
        
        @keyframes toastSlideIn {
            0% {
                opacity: 0;
                transform: translateY(100px) scale(0.9);
            }
            100% {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }
        
        @keyframes toastSlideOut {
            0% {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
            100% {
                opacity: 0;
                transform: translateY(100px) scale(0.9);
            }
        }
        
        .toast-notification .toast-icon {
            width: 36px;
            height: 36px;
            font-size: 16px;
        }
        
        .toast-notification .toast-message {
            font-size: 14px;
        }
        
        .toast-notification .toast-close {
            width: 28px;
            height: 28px;
        }
    }
    
    /* =============================================
       KURYE MOBİL BOTTOM NAVİGATİON
       ============================================= */
    .courier-bottom-nav {
        display: none;
        position: fixed;
        bottom: 0;
        left: 0;
        right: 0;
        background: white;
        box-shadow: 0 -2px 20px rgba(0,0,0,0.15);
        z-index: 9999;
        padding: 10px 0;
        padding-bottom: calc(10px + env(safe-area-inset-bottom));
    }
    
    @media (max-width: 768px) {
        .courier-bottom-nav {
            display: flex !important;
            justify-content: space-around;
            align-items: center;
        }
        
        /* Kurye için sidebar'ı mobilde gizle */
        body.courier-mobile #sidebar {
            display: none !important;
        }
        
        body.courier-mobile #content {
            margin-left: 0 !important;
            width: 100% !important;
        }
        
        body.courier-mobile .navbar {
            display: none !important;
        }
        
        body.courier-mobile main.container-fluid {
            padding-bottom: 90px !important;
            padding-top: 0 !important;
            padding-left: 12px !important;
            padding-right: 12px !important;
            overflow-x: hidden !important;
        }
        
        body.courier-mobile .wrapper {
            display: block;
            overflow-x: hidden;
        }
        
        body.courier-mobile #content.content-wrapper {
            width: 100%;
            overflow-x: hidden;
        }
        
        /* Genel overflow kontrolü */
        body.courier-mobile,
        body.courier-mobile html {
            overflow-x: hidden !important;
        }
    }
    
    .bottom-nav-item {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        color: #6c757d;
        font-size: 10px;
        padding: 5px 12px;
        border-radius: 12px;
        transition: all 0.2s ease;
        min-width: 60px;
    }
    
    .bottom-nav-item i {
        font-size: 20px;
        margin-bottom: 4px;
    }
    
    .bottom-nav-item span {
        font-weight: 500;
    }
    
    .bottom-nav-item.active {
        color: #1a1a1a;
    }
    
    .bottom-nav-item.active i {
        transform: scale(1.1);
    }
    
    .bottom-nav-item:hover {
        color: #1a1a1a;
        background: rgba(102, 126, 234, 0.1);
    }
    
    /* Kurye için wrapper düzenlemesi */
    @media (max-width: 768px) {
        .courier-mobile-wrapper {
            padding-bottom: 80px;
        }
    }
    </style>
    
    <script>
    // Kurye için body class ekle
    document.body.classList.add('courier-mobile');
    </script>
    <?php endif; ?>
    
    <!-- jQuery (for sidebar toggle) -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    
    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Select2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    
    <!-- Custom JS -->
    <script src="<?= url('assets/js/main.js') ?>"></script>
    
    <?php if (isset($extraScripts)): ?>
        <?php foreach ($extraScripts as $script): ?>
            <script src="<?= url($script) ?>"></script>
        <?php endforeach; ?>
    <?php endif; ?>
    
    <?php if (isLoggedIn()): ?>
    <script>
        $(document).ready(function () {
            $('#sidebarCollapse').on('click', function () {
                $('#sidebar').toggleClass('active');
                $('#content').toggleClass('active');
            });
            
            // Aktif sayfayı vurgula (PHP zaten yapıyor ama yine de kontrol et)
            var currentUrl = window.location.pathname;
            $('#sidebar a.nav-link').each(function() {
                var linkUrl = $(this).attr('href');
                var linkPath = new URL(linkUrl, window.location.origin).pathname;
                if (currentUrl === linkPath || currentUrl.includes(linkPath.replace(/^\//, ''))) {
                    $(this).addClass('active');
                }
            });
            
            // Bildirim dropdown'ını toggle et
            var notificationDropdown = document.getElementById('notificationDropdown');
            var notificationMenu = document.getElementById('notificationMenu');
            
            if (notificationDropdown && notificationMenu) {
                notificationDropdown.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    notificationMenu.classList.toggle('show');
                });
                
                // Dışarı tıklandığında kapat
                document.addEventListener('click', function(e) {
                    if (!notificationDropdown.contains(e.target) && !notificationMenu.contains(e.target)) {
                        notificationMenu.classList.remove('show');
                    }
                });
            }
        });
    </script>
    <?php endif; ?>
    
    <!-- Toast Notification Script -->
    <script>
    function closeToast() {
        var toast = document.getElementById('flashToast');
        if (toast) {
            toast.classList.add('hiding');
            setTimeout(function() {
                toast.remove();
            }, 300);
        }
    }
    
    // Otomatik kapanma - 3.5 saniye sonra
    document.addEventListener('DOMContentLoaded', function() {
        var toast = document.getElementById('flashToast');
        if (toast) {
            // Haptic feedback için titreşim (destekleniyorsa)
            if (navigator.vibrate) {
                if (toast.classList.contains('success')) {
                    navigator.vibrate(50);
                } else if (toast.classList.contains('error')) {
                    navigator.vibrate([50, 50, 50]);
                }
            }
            
            // Otomatik kapanma - 3 saniye sonra
            setTimeout(function() {
                closeToast();
            }, 3000);
        }
    });
    </script>
</body>
</html>
