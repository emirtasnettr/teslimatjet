<?php
/**
 * Teslimat Talebi - Üye Olmadan
 */
require_once dirname(__DIR__) . '/config/config.php';

$db = Database::getInstance();
$deliveryModel = new Delivery();
$userModel = new User();
$customerModel = new Customer();

// İlçeleri getir
$districts = $db->fetchAll("SELECT * FROM districts ORDER BY name");

// Teslimat kategorileri (statik)
$deliveryCategories = [
    ['id' => 1, 'name' => 'Evrak', 'slug' => 'document', 'description' => 'Belge, dosya, zarf', 'icon' => 'fas fa-file-alt', 'color' => '#3498db'],
    ['id' => 2, 'name' => 'Paket', 'slug' => 'package', 'description' => 'Kutu, koli, paket', 'icon' => 'fas fa-box', 'color' => '#e74c3c'],
];

// Araç türleri (statik)
$vehicleTypes = [
    ['id' => 1, 'name' => 'Motosiklet', 'slug' => 'motorcycle', 'icon' => 'fas fa-motorcycle', 'color' => '#27ae60', 'max_weight' => '20kg'],
    ['id' => 2, 'name' => 'Araba', 'slug' => 'car', 'icon' => 'fas fa-car', 'color' => '#9b59b6', 'max_weight' => '200kg'],
];

// Teslimat tipleri
try {
    $deliveryTypesRaw = $db->fetchAll("SELECT * FROM delivery_types WHERE is_active = 1 ORDER BY sort_order");
} catch (Exception $e) {
    $deliveryTypesRaw = [];
}
$deliveryTypes = [];
foreach ($deliveryTypesRaw as $t) {
    $icon = $t['icon'] ?? '';
    if ($icon && strpos($icon, ' ') === false) {
        $icon = 'fas ' . $icon;
    }
    $deliveryTypes[] = [
        'id' => (int) $t['id'],
        'name' => $t['name'],
        'slug' => $t['slug'],
        'icon' => $icon ?: 'fas fa-box',
        'color' => $t['color'] ?? '#3498db',
        'estimated_minutes' => (int) ($t['estimated_minutes'] ?? 60),
        'extra_fee' => (float) (isset($t['extra_fee']) ? $t['extra_fee'] : 0),
    ];
}
if (empty($deliveryTypes)) {
    $deliveryTypes = [
        ['id' => 1, 'name' => 'Standart', 'slug' => 'standard', 'icon' => 'fas fa-clock', 'color' => '#3498db', 'estimated_minutes' => 180, 'extra_fee' => 0],
        ['id' => 2, 'name' => 'Hızlı', 'slug' => 'express', 'icon' => 'fas fa-bolt', 'color' => '#f39c12', 'estimated_minutes' => 90, 'extra_fee' => 25],
        ['id' => 3, 'name' => 'Acil', 'slug' => 'urgent', 'icon' => 'fas fa-rocket', 'color' => '#e74c3c', 'estimated_minutes' => 60, 'extra_fee' => 50],
    ];
}

// Route-based ücret haritası (pickup_district_id -> delivery_district_id -> fee_amount)
$routeFeeMap = [];
try {
    $routeFees = $db->fetchAll("SELECT pickup_district_id, delivery_district_id, fee_amount FROM delivery_route_fees");
    foreach ($routeFees as $routeFee) {
        $routeFeeMap[$routeFee['pickup_district_id']][$routeFee['delivery_district_id']] = $routeFee['fee_amount'];
    }
} catch (Exception $e) {
    // Tablo yoksa boş bırak
    $routeFeeMap = [];
}

// Aktif route'ları kontrol etmek için (sadece tanımlı route'lar için teslimat oluşturulabilir)
$availableRoutes = [];
try {
    $routes = $db->fetchAll("SELECT DISTINCT pickup_district_id, delivery_district_id FROM delivery_route_fees");
    foreach ($routes as $route) {
        $availableRoutes[$route['pickup_district_id']][] = $route['delivery_district_id'];
        $availableRoutes[$route['delivery_district_id']][] = $route['pickup_district_id']; // Ters yön
    }
} catch (Exception $e) {
    $availableRoutes = [];
}

// Teslimat oluşturma
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        try {
            // Debug için log
            error_log('Delivery Request: Starting delivery creation process');
            // Müşteri bilgileri (anonim müşteri için)
            $customerName = trim($_POST['customer_name'] ?? '');
            $customerPhone = trim($_POST['customer_phone'] ?? '');
            $customerEmail = trim($_POST['customer_email'] ?? '');
            
            if (empty($customerName)) {
                throw new Exception('Lütfen adınızı soyadınızı giriniz.');
            }
            if (empty($customerPhone)) {
                throw new Exception('Lütfen telefon numaranızı giriniz.');
            }
            
            // Anonymous user oluştur
            $anonymousEmail = 'anonymous_' . time() . '_' . rand(1000, 9999) . '@temp.com';
            $anonymousPassword = bin2hex(random_bytes(16)); // Giriş yapılmayacak
            
            error_log('Delivery Request: Creating anonymous user with email: ' . $anonymousEmail);
            
            $userId = $userModel->create([
                'email' => $anonymousEmail,
                'password' => $anonymousPassword,
                'role' => 'customer',
                'full_name' => $customerName,
                'phone' => $customerPhone
            ]);
            
            if (!$userId) {
                throw new Exception('Kullanıcı oluşturulamadı. Lütfen tekrar deneyin.');
            }
            
            error_log('Delivery Request: User created with ID: ' . $userId);
            
            // Anonymous customer oluştur
            $customerId = $customerModel->create($userId, [
                'registration_type' => 'anonymous',
                'company_name' => null,
                'tax_office' => null,
                'tax_number' => null,
                'authorized_person' => null,
                'authorized_phone' => null,
                'authorized_email' => $customerEmail ?: null
            ]);
            
            if (!$customerId) {
                throw new Exception('Müşteri oluşturulamadı. Lütfen tekrar deneyin.');
            }
            
            error_log('Delivery Request: Customer created with ID: ' . $customerId);
            
            // Ödeme yöntemi (sadece transfer ve card)
            $paymentMethod = $_POST['payment_method'] ?? 'transfer';
            $allowedMethods = ['transfer', 'card'];
            if (!in_array($paymentMethod, $allowedMethods)) {
                $paymentMethod = 'transfer';
            }
            
            // Alım Bilgileri Validasyonu
            $pickupContactName = trim($_POST['pickup_contact_name'] ?? '');
            $pickupContactPhone = trim($_POST['pickup_contact_phone'] ?? '');
            $pickupAddressManual = trim($_POST['pickup_address_manual'] ?? '');
            $pickupDistrict = trim($_POST['pickup_district'] ?? '');
            
            if (empty($pickupContactName)) {
                throw new Exception('Lütfen alım için iletişim adını giriniz.');
            }
            if (empty($pickupContactPhone)) {
                throw new Exception('Lütfen alım için iletişim telefonunu giriniz.');
            }
            if (empty($pickupAddressManual)) {
                throw new Exception('Lütfen alım adresini giriniz.');
            }
            if (empty($pickupDistrict)) {
                throw new Exception('Lütfen alım ilçesini seçiniz.');
            }
            
            // Pickup district ID'yi al
            $pickupDistrictId = null;
            if (!empty($_POST['pickup_district_id'])) {
                $pickupDistrictId = intval($_POST['pickup_district_id']);
            } else {
                // District name'den ID'yi bul
                $pickupDistrictRow = $db->fetchOne("SELECT id FROM districts WHERE name = ?", [$pickupDistrict]);
                if ($pickupDistrictRow) {
                    $pickupDistrictId = $pickupDistrictRow['id'];
                }
            }
            
            // Teslimat Bilgileri Validasyonu
            $deliveryContactName = trim($_POST['delivery_contact_name'] ?? '');
            $deliveryContactPhone = trim($_POST['delivery_contact_phone'] ?? '');
            $deliveryAddressManual = trim($_POST['delivery_address_manual'] ?? '');
            $deliveryDistrict = trim($_POST['delivery_district'] ?? '');
            
            if (empty($deliveryContactName)) {
                throw new Exception('Lütfen teslimat için iletişim adını giriniz.');
            }
            if (empty($deliveryContactPhone)) {
                throw new Exception('Lütfen teslimat için iletişim telefonunu giriniz.');
            }
            if (empty($deliveryAddressManual)) {
                throw new Exception('Lütfen teslimat adresini giriniz.');
            }
            if (empty($deliveryDistrict)) {
                throw new Exception('Lütfen teslimat ilçesini seçiniz.');
            }
            
            // Delivery district ID'yi al
            $deliveryDistrictId = null;
            if (!empty($_POST['delivery_district_id'])) {
                $deliveryDistrictId = intval($_POST['delivery_district_id']);
            } else {
                // District name'den ID'yi bul
                $deliveryDistrictRow = $db->fetchOne("SELECT id FROM districts WHERE name = ?", [$deliveryDistrict]);
                if ($deliveryDistrictRow) {
                    $deliveryDistrictId = $deliveryDistrictRow['id'];
                }
            }
            
            // Route kontrolü - sadece tanımlı route'lar için teslimat oluşturulabilir
            if ($pickupDistrictId && $deliveryDistrictId && !empty($availableRoutes)) {
                $routeExists = false;
                // Her iki yönü de kontrol et
                if (isset($availableRoutes[$pickupDistrictId]) && in_array($deliveryDistrictId, $availableRoutes[$pickupDistrictId])) {
                    $routeExists = true;
                } elseif (isset($availableRoutes[$deliveryDistrictId]) && in_array($pickupDistrictId, $availableRoutes[$deliveryDistrictId])) {
                    $routeExists = true;
                }
                
                if (!$routeExists) {
                    throw new Exception('Seçilen ilçe çifti için tanımlı bir mesafe ücreti bulunmamaktadır. Lütfen admin panelinden mesafe ücreti tanımlayın.');
                }
            }
            
            // Route fee'yi hesapla
            $calculatedRouteFee = 0;
            if ($pickupDistrictId && $deliveryDistrictId && !empty($routeFeeMap)) {
                if (isset($routeFeeMap[$pickupDistrictId][$deliveryDistrictId])) {
                    $calculatedRouteFee = floatval($routeFeeMap[$pickupDistrictId][$deliveryDistrictId]);
                } elseif (isset($routeFeeMap[$deliveryDistrictId][$pickupDistrictId])) {
                    // Ters yön
                    $calculatedRouteFee = floatval($routeFeeMap[$deliveryDistrictId][$pickupDistrictId]);
                }
            }
            
            // Eğer route fee hesaplanamadıysa ve route kontrolü geçtiyse hata ver
            if ($calculatedRouteFee == 0 && $pickupDistrictId && $deliveryDistrictId && !empty($availableRoutes)) {
                throw new Exception('Seçilen ilçe çifti için ücret hesaplanamadı. Lütfen admin panelinden kontrol edin.');
            }
            
            // Teslimat ücreti (form'dan gelen değer veya hesaplanan route fee)
            $deliveryFee = floatval($_POST['delivery_fee'] ?? $calculatedRouteFee);
            
            $deliveryData = [
                'customer_id' => $customerId,
                'pickup_address_id' => null,
                'pickup_address_manual' => $pickupAddressManual,
                'pickup_contact_name' => $pickupContactName,
                'pickup_contact_phone' => $pickupContactPhone,
                'pickup_district' => $pickupDistrict,
                'delivery_address_id' => null,
                'delivery_address_manual' => $deliveryAddressManual,
                'delivery_contact_name' => $deliveryContactName,
                'delivery_contact_phone' => $deliveryContactPhone,
                'delivery_district' => $deliveryDistrict,
                'delivery_fee' => $deliveryFee,
                'delivery_category_id' => !empty($_POST['delivery_category_id']) ? intval($_POST['delivery_category_id']) : null,
                'delivery_type_id' => !empty($_POST['delivery_type_id']) ? intval($_POST['delivery_type_id']) : null,
                'estimated_delivery_time' => !empty($_POST['estimated_delivery_time']) ? $_POST['estimated_delivery_time'] : null,
                'payment_method' => $paymentMethod,
                'created_by' => $userId // Anonymous user'ın ID'si
            ];
            
            error_log('Delivery Request: Delivery data prepared: ' . json_encode($deliveryData));
            
            $deliveryId = $deliveryModel->create($deliveryData);
            
            error_log('Delivery Request: Delivery created with ID: ' . $deliveryId);
            
            if (!$deliveryId) {
                throw new Exception('Teslimat oluşturulamadı. Lütfen tekrar deneyin.');
            }
            
            redirect('delivery-request-success.php?id=' . $deliveryId);
        } catch (Exception $e) {
            error_log('Delivery Request Error: ' . $e->getMessage());
            error_log('Delivery Request Error Trace: ' . $e->getTraceAsString());
            setFlash('error', 'Hata: ' . $e->getMessage());
        }
    }
}

$pageTitle = 'Teslimat Talebi Oluştur';
require_once dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<!-- Modern Page Header -->
<div class="new-delivery-header">
    <div class="new-delivery-header-content">
        <a href="<?= url('landing.php') ?>" class="back-to-home-btn" title="Ana Sayfaya Dön">
            <i class="fas fa-arrow-left"></i>
        </a>
        <div class="new-delivery-icon">
            <i class="fas fa-shipping-fast"></i>
        </div>
        <div class="new-delivery-title">
            <h1>Hızlı Teslimat Talebi</h1>
            <p>Üye olmadan hızlıca teslimat talebi oluşturun</p>
        </div>
    </div>
</div>

<div class="new-delivery-form-container">
    <form method="POST" class="new-delivery-form" id="deliveryForm">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="delivery_fee" id="delivery_fee_input" value="0">
        
        <!-- Müşteri Bilgileri -->
        <div class="form-step-card">
            <div class="form-step-header">
                <div class="step-number">1</div>
                <div class="step-info">
                    <h3>İletişim Bilgileri</h3>
                    <p>Size ulaşabilmemiz için bilgilerinizi giriniz</p>
                </div>
            </div>
            <div class="form-step-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="customer_name" class="form-label">
                            <i class="fas fa-user text-primary"></i> Ad Soyad <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control" id="customer_name" name="customer_name" 
                               placeholder="Adınız Soyadınız" required>
                    </div>
                    <div class="col-md-6">
                        <label for="customer_phone" class="form-label">
                            <i class="fas fa-phone text-primary"></i> Telefon <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control" id="customer_phone" name="customer_phone" 
                               placeholder='Başında " 0 " olmadan yazınız.' required>
                    </div>
                    <div class="col-12">
                        <label for="customer_email" class="form-label">
                            <i class="fas fa-envelope text-primary"></i> E-posta (Opsiyonel)
                        </label>
                        <input type="email" class="form-control" id="customer_email" name="customer_email" 
                               placeholder="ornek@email.com">
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Step 2: Teslimat Türü -->
        <div class="form-step-card">
            <div class="form-step-header">
                <div class="step-number">2</div>
                <div class="step-info">
                    <h3>Teslimat Türü</h3>
                    <p>Ne göndermek istiyorsunuz?</p>
                </div>
            </div>
            <div class="form-step-body">
                <div class="delivery-category-selection-new" id="category-selection">
                    <?php foreach ($deliveryCategories as $index => $category): ?>
                        <div class="category-card-new <?= $index === 0 ? 'selected' : '' ?>" 
                             data-category-id="<?= $category['id'] ?>"
                             data-slug="<?= $category['slug'] ?>"
                             onclick="selectDeliveryCategory(this)">
                            <input type="radio" name="delivery_category_id" value="<?= $category['id'] ?>" 
                                   id="category_<?= $category['id'] ?>" <?= $index === 0 ? 'checked' : '' ?> class="d-none" required>
                            <div class="category-card-icon" style="background: <?= $category['color'] ?>15; color: <?= $category['color'] ?>;">
                                <i class="<?= $category['icon'] ?>"></i>
                            </div>
                            <div class="category-card-content">
                                <h4><?= e($category['name']) ?></h4>
                                <p><?= e($category['description']) ?></p>
                            </div>
                            <div class="category-card-check">
                                <i class="fas fa-check-circle"></i>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Ağırlık Girişi (Paket için) -->
                <div class="weight-section-new" id="weight-section" style="display: none;">
                    <div class="weight-section-header">
                        <i class="fas fa-weight-hanging"></i>
                        <span>Paket Ağırlığı</span>
                    </div>
                    <div class="weight-input-wrapper">
                        <input type="number" class="weight-input-new" id="package_weight" 
                               name="package_weight" min="0.1" max="200" step="0.1" placeholder="0.0">
                        <span class="weight-unit">kg</span>
                    </div>
                    <div class="weight-hint-new" id="weight-hint">
                        <i class="fas fa-info-circle"></i>
                        <span>Ağırlığa göre araç türü otomatik belirlenecektir</span>
                    </div>
                </div>
                
                <!-- Araç Türü -->
                <div class="vehicle-section-new" id="vehicle-section" style="display: none;">
                    <div class="vehicle-section-header">
                        <i class="fas fa-truck"></i>
                        <span>Araç Türü</span>
                    </div>
                    <div class="vehicle-selection-new" id="vehicle-selection">
                        <?php foreach ($vehicleTypes as $index => $vehicle): ?>
                            <div class="vehicle-card-new <?= $index === 0 ? 'selected' : '' ?>" 
                                 data-vehicle-id="<?= $vehicle['id'] ?>"
                                 data-slug="<?= $vehicle['slug'] ?>"
                                 data-max-weight="<?= intval($vehicle['max_weight']) ?>"
                                 onclick="selectVehicleType(this)">
                                <input type="radio" name="vehicle_type_id" value="<?= $vehicle['id'] ?>" 
                                       id="vehicle_<?= $vehicle['id'] ?>" <?= $index === 0 ? 'checked' : '' ?> class="d-none">
                                <div class="vehicle-card-icon" style="background: <?= $vehicle['color'] ?>15; color: <?= $vehicle['color'] ?>;">
                                    <i class="<?= $vehicle['icon'] ?>"></i>
                                </div>
                                <div class="vehicle-card-info">
                                    <span class="vehicle-name"><?= e($vehicle['name']) ?></span>
                                    <span class="vehicle-capacity"><?= e($vehicle['max_weight']) ?>'a kadar</span>
                                </div>
                                <div class="vehicle-card-check">
                                    <i class="fas fa-check"></i>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Step 3: Teslimat Tipi -->
        <div class="form-step-card">
            <div class="form-step-header">
                <div class="step-number">3</div>
                <div class="step-info">
                    <h3>Teslimat Tipi</h3>
                    <p>Ne kadar hızlı olsun?</p>
                </div>
            </div>
            <div class="form-step-body">
                <div class="delivery-speed-selection">
                    <?php foreach ($deliveryTypes as $index => $type): ?>
                        <div class="speed-card <?= $index === 0 ? 'selected' : '' ?>" 
                             data-type-id="<?= $type['id'] ?>"
                             data-extra-fee="<?= $type['extra_fee'] ?>"
                             onclick="selectDeliveryType(this)">
                            <input type="radio" name="delivery_type_id" value="<?= $type['id'] ?>" 
                                   id="type_<?= $type['id'] ?>" <?= $index === 0 ? 'checked' : '' ?> class="d-none">
                            <div class="speed-card-header" style="background: <?= $type['color'] ?>;">
                                <i class="<?= $type['icon'] ?>"></i>
                            </div>
                            <div class="speed-card-body">
                                <h4><?= e($type['name']) ?></h4>
                                <div class="speed-time">
                                    <i class="fas fa-clock"></i> ~<?= $type['estimated_minutes'] ?> dk
                                </div>
                                <div class="speed-price">
                                    <?php if ($type['slug'] === 'standard'): ?>
                                        <span class="price-badge standard">İlçe Ücreti</span>
                                    <?php else: ?>
                                        <span class="price-badge extra">+<?= formatMoney($type['extra_fee']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="speed-card-check">
                                <i class="fas fa-check-circle"></i>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        
        <!-- Step 4: Alım Bilgileri -->
        <div class="form-step-card">
            <div class="form-step-header">
                <div class="step-number">4</div>
                <div class="step-info">
                    <h3>Alım Bilgileri</h3>
                    <p>Gönderi nereden alınacak?</p>
                </div>
            </div>
            <div class="form-step-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="pickup_contact_name" class="form-label">
                            <i class="fas fa-user text-primary"></i> Ad Soyad <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control" id="pickup_contact_name" name="pickup_contact_name" 
                               placeholder="İsim Soyisim" required>
                    </div>
                    <div class="col-md-6">
                        <label for="pickup_contact_phone" class="form-label">
                            <i class="fas fa-phone text-primary"></i> Telefon <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control" id="pickup_contact_phone" name="pickup_contact_phone" 
                               placeholder='Başında " 0 " olmadan yazınız.' required>
                    </div>
                    <div class="col-12">
                        <label for="pickup_district" class="form-label">
                            <i class="fas fa-map-pin text-primary"></i> İlçe <span class="text-danger">*</span>
                        </label>
                        <select class="form-select" id="pickup_district" name="pickup_district" 
                                onchange="updatePickupDistrict(this); updateRouteFee();" required>
                            <option value="">İlçe seçiniz...</option>
                            <?php foreach ($districts as $district): ?>
                                <?php 
                                // Sadece tanımlı route'larda yer alan ilçeleri göster
                                $hasRoute = false;
                                foreach ($availableRoutes as $pickupId => $deliveryIds) {
                                    if ($pickupId == $district['id'] || in_array($district['id'], $deliveryIds)) {
                                        $hasRoute = true;
                                        break;
                                    }
                                }
                                if ($hasRoute || empty($availableRoutes)): // Eğer hiç route yoksa tüm ilçeleri göster
                                ?>
                                    <option value="<?= e($district['name']) ?>" 
                                            data-id="<?= $district['id'] ?>">
                                        <?= e($district['name']) ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                        <input type="hidden" id="pickup_district_id" name="pickup_district_id">
                    </div>
                    <div class="col-12">
                        <label for="pickup_address_manual" class="form-label">
                            <i class="fas fa-home text-primary"></i> Adres <span class="text-danger">*</span>
                        </label>
                        <textarea class="form-control" id="pickup_address_manual" name="pickup_address_manual" 
                                  rows="2" placeholder="Mahalle, sokak, bina no, daire no..." required></textarea>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Step 5: Teslimat Bilgileri -->
        <div class="form-step-card">
            <div class="form-step-header">
                <div class="step-number">5</div>
                <div class="step-info">
                    <h3>Teslimat Bilgileri</h3>
                    <p>Gönderi nereye teslim edilecek?</p>
                </div>
            </div>
            <div class="form-step-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="delivery_contact_name" class="form-label">
                            <i class="fas fa-user text-primary"></i> Ad Soyad <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control" id="delivery_contact_name" name="delivery_contact_name" 
                               placeholder="İsim Soyisim" required>
                    </div>
                    <div class="col-md-6">
                        <label for="delivery_contact_phone" class="form-label">
                            <i class="fas fa-phone text-primary"></i> Telefon <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control" id="delivery_contact_phone" name="delivery_contact_phone" 
                               placeholder='Başında " 0 " olmadan yazınız.' required>
                    </div>
                    <div class="col-12">
                        <label for="delivery_district" class="form-label">
                            <i class="fas fa-map-pin text-primary"></i> İlçe <span class="text-danger">*</span>
                        </label>
                        <select class="form-select" id="delivery_district" name="delivery_district" 
                                onchange="updateDeliveryDistrict(this); updateRouteFee();" required>
                            <option value="">İlçe seçiniz...</option>
                            <?php foreach ($districts as $district): ?>
                                <?php 
                                // Sadece tanımlı route'larda yer alan ilçeleri göster
                                $hasRoute = false;
                                foreach ($availableRoutes as $pickupId => $deliveryIds) {
                                    if ($pickupId == $district['id'] || in_array($district['id'], $deliveryIds)) {
                                        $hasRoute = true;
                                        break;
                                    }
                                }
                                if ($hasRoute || empty($availableRoutes)): // Eğer hiç route yoksa tüm ilçeleri göster
                                ?>
                                    <option value="<?= e($district['name']) ?>" 
                                            data-id="<?= $district['id'] ?>">
                                        <?= e($district['name']) ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                        <input type="hidden" id="delivery_district_id" name="delivery_district_id">
                    </div>
                    <div class="col-12">
                        <label for="delivery_address_manual" class="form-label">
                            <i class="fas fa-home text-primary"></i> Adres <span class="text-danger">*</span>
                        </label>
                        <textarea class="form-control" id="delivery_address_manual" name="delivery_address_manual" 
                                  rows="2" placeholder="Mahalle, sokak, bina no, daire no..." required></textarea>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Ödeme Yöntemi -->
        <div class="form-step-card">
            <div class="form-step-header">
                <div class="step-number">6</div>
                <div class="step-info">
                    <h3>Ödeme Yöntemi</h3>
                    <p>Nasıl ödemek istersiniz?</p>
                </div>
            </div>
            <div class="form-step-body">
                <div class="payment-method-selection">
                    <div class="payment-method-card selected" data-method="transfer" onclick="selectPaymentMethod(this)">
                        <input type="radio" name="payment_method" value="transfer" id="payment_transfer" checked class="d-none">
                        <div class="payment-method-icon">
                            <i class="fas fa-university"></i>
                        </div>
                        <div class="payment-method-info">
                            <h4>Havale/EFT</h4>
                            <p>Banka hesabına transfer</p>
                        </div>
                        <div class="payment-method-check">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </div>
                    
                    <div class="payment-method-card coming-soon" data-method="card" onclick="return false;">
                        <input type="radio" name="payment_method" value="card" id="payment_card" class="d-none" disabled>
                        <div class="payment-method-icon">
                            <i class="fas fa-credit-card"></i>
                        </div>
                        <div class="payment-method-info">
                            <h4>Kredi Kartı/Banka Kartı</h4>
                            <p><span class="coming-soon-badge">Yakında</span></p>
                        </div>
                        <div class="payment-method-check">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Ücret Özeti ve Gönder -->
        <div class="form-step-card summary-card-compact">
            <div class="fee-summary-compact">
                <div class="fee-summary-header">
                    <div class="fee-header-icon">
                        <i class="fas fa-calculator"></i>
                    </div>
                    <div class="fee-header-text">
                        <h3>Ücret Özeti</h3>
                        <p>Teslimat ücreti detayları</p>
                    </div>
                </div>
                
                <div class="fee-summary-content">
                    <div class="fee-item-compact">
                        <div class="fee-item-label-compact">
                            <i class="fas fa-map-marker-alt"></i>
                            <span>İlçe Teslimat Ücreti</span>
                        </div>
                        <div class="fee-item-value-compact" id="district_fee_display">0,00 ₺</div>
                    </div>
                    <div class="fee-item-compact extra-fee-item" id="extra_fee_row" style="display: none;">
                        <div class="fee-item-label-compact">
                            <i class="fas fa-bolt"></i>
                            <span>Hızlı Teslimat Ek Ücreti</span>
                        </div>
                        <div class="fee-item-value-compact text-warning" id="extra_fee_display">+0,00 ₺</div>
                    </div>
                    <div class="fee-item-compact" id="kdv_row">
                        <div class="fee-item-label-compact">
                            <i class="fas fa-receipt"></i>
                            <span>KDV (%20)</span>
                        </div>
                        <div class="fee-item-value-compact" id="kdv_display">0,00 ₺</div>
                    </div>
                    <div class="fee-divider"></div>
                    <div class="fee-total-compact">
                        <div class="fee-total-label-compact">
                            <i class="fas fa-wallet"></i>
                            <span>Toplam Ücret (KDV Dahil)</span>
                        </div>
                        <div class="fee-total-value-compact" id="delivery_fee_display">0,00 ₺</div>
                    </div>
                </div>
                
                <button type="submit" class="btn-submit-delivery-compact" id="submitDeliveryBtn">
                    <span class="btn-submit-icon-compact">
                        <i class="fas fa-paper-plane"></i>
                    </span>
                    <span class="btn-submit-text-compact">
                        <strong>Teslimat Talebi Oluştur</strong>
                        <small>Kuryeniz en kısa sürede atanacaktır</small>
                    </span>
                    <span class="btn-submit-arrow-compact">
                        <i class="fas fa-arrow-right"></i>
                    </span>
                </button>
            </div>
        </div>
    </form>
</div>

<script>
let currentDistrictFee = 0;
let currentExtraFee = 0;

function selectDeliveryCategory(element) {
    document.querySelectorAll('.category-card-new').forEach(card => {
        card.classList.remove('selected');
    });
    
    element.classList.add('selected');
    element.querySelector('input[type="radio"]').checked = true;
}

function selectDeliveryCategory(element) {
    // Sadece teslimat türü seçeneklerinden seçimi kaldır
    document.querySelectorAll('#category-selection .category-card-new').forEach(opt => {
        opt.classList.remove('selected');
    });
    
    // Bu seçeneği seç
    element.classList.add('selected');
    element.querySelector('input[type="radio"]').checked = true;
    
    // Slug'a göre işlem yap
    const slug = element.dataset.slug;
    const weightSection = document.getElementById('weight-section');
    const vehicleSection = document.getElementById('vehicle-section');
    const weightInput = document.getElementById('package_weight');
    const motorcycleOption = document.querySelector('.vehicle-card-new[data-slug="motorcycle"]');
    const carOption = document.querySelector('.vehicle-card-new[data-slug="car"]');
    
    if (slug === 'document') {
        // Evrak Teslimatı - Ağırlık ve Araç Türü gizle, Motosiklet otomatik seç
        weightSection.style.display = 'none';
        vehicleSection.style.display = 'none';
        weightInput.value = '';
        weightInput.removeAttribute('required');
        
        // Motosiklet otomatik seç
        if (motorcycleOption) {
            selectVehicleAuto(motorcycleOption);
        }
        
    } else if (slug === 'package') {
        // Paket Teslimatı - Ağırlık ve Araç Türü göster
        weightSection.style.display = 'block';
        vehicleSection.style.display = 'block';
        weightInput.setAttribute('required', 'required');
        
        // Tüm araçları etkinleştir
        enableAllVehicles();
        
        // Eğer daha önce ağırlık girildiyse kontrol et
        if (weightInput.value) {
            checkWeightAndUpdateVehicle();
        }
    }
}

function selectVehicleType(element) {
    // Disabled ise seçme
    if (element.classList.contains('disabled')) {
        return;
    }
    
    // Sadece araç türü seçeneklerinden seçimi kaldır
    document.querySelectorAll('#vehicle-selection .vehicle-card-new').forEach(opt => {
        opt.classList.remove('selected');
    });
    
    // Bu seçeneği seç
    element.classList.add('selected');
    element.querySelector('input[type="radio"]').checked = true;
}

function selectVehicleAuto(element) {
    // Tüm seçimleri kaldır
    document.querySelectorAll('#vehicle-selection .vehicle-card-new').forEach(opt => {
        opt.classList.remove('selected');
    });
    
    // Bu seçeneği seç
    element.classList.add('selected');
    element.querySelector('input[type="radio"]').checked = true;
}

function enableAllVehicles() {
    document.querySelectorAll('.vehicle-card-new').forEach(opt => {
        opt.classList.remove('disabled');
    });
    const weightHint = document.getElementById('weight-hint');
    if (weightHint) {
        weightHint.innerHTML = '<i class="fas fa-info-circle"></i> <span>Ağırlığa göre araç türü otomatik belirlenecektir</span>';
        weightHint.className = 'weight-hint-new';
    }
}

let wasAbove20kg = false; // 20kg üstünden altına düştüğünü takip et

function checkWeightAndUpdateVehicle() {
    const weightInput = document.getElementById('package_weight');
    const weight = parseFloat(weightInput.value) || 0;
    const motorcycleOption = document.querySelector('.vehicle-card-new[data-slug="motorcycle"]');
    const carOption = document.querySelector('.vehicle-card-new[data-slug="car"]');
    const weightHint = document.getElementById('weight-hint');
    
    if (weight > 20) {
        // 20kg üstü - Araba zorunlu, Motosiklet devre dışı
        if (motorcycleOption) motorcycleOption.classList.add('disabled');
        if (carOption) selectVehicleAuto(carOption);
        if (weightHint) {
            weightHint.innerHTML = '<i class="fas fa-exclamation-triangle"></i> <span>20kg üzeri yükler için araba ile teslimat zorunludur</span>';
            weightHint.className = 'weight-hint-new warning';
        }
        wasAbove20kg = true;
    } else if (weight > 0) {
        // 20kg ve altı - İkisi de seçilebilir
        enableAllVehicles();
        
        // Sadece 20kg üstünden altına düştüyse motosiklete geç
        if (wasAbove20kg && motorcycleOption) {
            selectVehicleAuto(motorcycleOption);
            wasAbove20kg = false;
        }
        
        if (weightHint) {
            weightHint.innerHTML = '<i class="fas fa-check-circle"></i> <span>Bu ağırlık için motosiklet veya araba seçebilirsiniz</span>';
            weightHint.className = 'weight-hint-new success';
        }
    } else {
        enableAllVehicles();
        if (weightHint) {
            weightHint.innerHTML = '<i class="fas fa-info-circle"></i> <span>Ağırlığa göre araç türü otomatik belirlenecektir</span>';
            weightHint.className = 'weight-hint-new';
        }
        wasAbove20kg = false;
    }
}

function selectDeliveryType(element) {
    document.querySelectorAll('.speed-card').forEach(opt => {
        opt.classList.remove('selected');
    });
    
    element.classList.add('selected');
    element.querySelector('input[type="radio"]').checked = true;
    
    currentExtraFee = parseFloat(element.dataset.extraFee) || 0;
    
    calculateTotalFee();
}

function selectPaymentMethod(element) {
    document.querySelectorAll('.payment-method-card').forEach(card => {
        card.classList.remove('selected');
    });
    
    element.classList.add('selected');
    element.querySelector('input[type="radio"]').checked = true;
}

// Route fee map'i JavaScript'e aktar
const routeFeeMap = <?= json_encode($routeFeeMap) ?>;
const availableRoutes = <?= json_encode($availableRoutes) ?>;

function updatePickupDistrict(select) {
    const option = select.options[select.selectedIndex];
    if (option.value) {
        const districtId = option.dataset.id || '';
        document.getElementById('pickup_district_id').value = districtId;
    } else {
        document.getElementById('pickup_district_id').value = '';
    }
    updateRouteFee();
}

function updateDeliveryDistrict(select) {
    const option = select.options[select.selectedIndex];
    if (option.value) {
        const districtId = option.dataset.id || '';
        document.getElementById('delivery_district_id').value = districtId;
    } else {
        document.getElementById('delivery_district_id').value = '';
    }
    updateRouteFee();
}

function updateRouteFee() {
    // Pickup ve delivery district ID'lerini al
    const pickupSelect = document.getElementById('pickup_district');
    const deliverySelect = document.getElementById('delivery_district');
    
    let pickupDistrictId = null;
    let deliveryDistrictId = null;
    
    if (pickupSelect && pickupSelect.value) {
        const pickupOption = pickupSelect.options[pickupSelect.selectedIndex];
        pickupDistrictId = pickupOption.dataset.id ? parseInt(pickupOption.dataset.id) : null;
    }
    
    if (deliverySelect && deliverySelect.value) {
        const deliveryOption = deliverySelect.options[deliverySelect.selectedIndex];
        deliveryDistrictId = deliveryOption.dataset.id ? parseInt(deliveryOption.dataset.id) : null;
    }
    
    // Route fee'yi hesapla
    if (pickupDistrictId && deliveryDistrictId && routeFeeMap[pickupDistrictId] && routeFeeMap[pickupDistrictId][deliveryDistrictId]) {
        currentDistrictFee = parseFloat(routeFeeMap[pickupDistrictId][deliveryDistrictId]) || 0;
    } else {
        currentDistrictFee = 0;
    }
    
    calculateTotalFee();
}

// Eski updateFee fonksiyonu - geriye uyumluluk için
function updateFee() {
    updateRouteFee();
}

function calculateTotalFee() {
    function formatMoney(amount) {
        const parts = amount.toFixed(2).split('.');
        return parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ',' + parts[1] + ' ₺';
    }
    
    document.getElementById('district_fee_display').textContent = formatMoney(currentDistrictFee);
    
    const extraFeeRow = document.getElementById('extra_fee_row');
    if (currentExtraFee > 0) {
        extraFeeRow.style.display = 'flex';
        document.getElementById('extra_fee_display').textContent = '+' + formatMoney(currentExtraFee);
    } else {
        extraFeeRow.style.display = 'none';
    }
    
    const subtotal = currentDistrictFee + currentExtraFee;
    const kdv = subtotal * 0.20;
    document.getElementById('kdv_display').textContent = formatMoney(kdv);
    
    const totalFee = subtotal + kdv;
    document.getElementById('delivery_fee_display').textContent = formatMoney(totalFee);
    
    let deliveryFeeInput = document.querySelector('input[name="delivery_fee"]');
    if (!deliveryFeeInput) {
        deliveryFeeInput = document.createElement('input');
        deliveryFeeInput.type = 'hidden';
        deliveryFeeInput.name = 'delivery_fee';
        const form = document.querySelector('form[method="POST"]');
        if (form) {
            form.appendChild(deliveryFeeInput);
        }
    }
    deliveryFeeInput.value = totalFee.toFixed(2);
}

// Telefon numarası formatlama fonksiyonu (3-3-2-2 formatı, 0 ile başlamaz)
function formatPhoneNumber(input) {
    // Cursor pozisyonunu kaydet
    const cursorPosition = input.selectionStart;
    const oldValue = input.value;
    
    // Sadece rakamları al
    let value = input.value.replace(/\D/g, '');
    
    // 0 ile başlıyorsa kaldır
    if (value.length > 0 && value[0] === '0') {
        value = value.substring(1);
    }
    
    // Maksimum 10 haneli olmalı (0 olmadan)
    if (value.length > 10) {
        value = value.substring(0, 10);
    }
    
    // Formatla: 3-3-2-2
    let formatted = '';
    if (value.length > 0) {
        if (value.length <= 3) {
            formatted = value;
        } else if (value.length <= 6) {
            formatted = value.slice(0, 3) + ' ' + value.slice(3);
        } else if (value.length <= 8) {
            formatted = value.slice(0, 3) + ' ' + value.slice(3, 6) + ' ' + value.slice(6);
        } else {
            formatted = value.slice(0, 3) + ' ' + value.slice(3, 6) + ' ' + value.slice(6, 8) + ' ' + value.slice(8, 10);
        }
    }
    
    // Değeri güncelle
    input.value = formatted;
    
    // Cursor pozisyonunu ayarla
    let newCursorPosition = cursorPosition;
    
    // Eğer değer değiştiyse cursor pozisyonunu ayarla
    if (oldValue !== formatted) {
        // Formatlanmış değerdeki rakam sayısını say
        const digitsBeforeCursor = oldValue.substring(0, cursorPosition).replace(/\D/g, '').length;
        
        // Yeni formatlanmış değerde bu kadar rakamın nerede olduğunu bul
        let digitCount = 0;
        for (let i = 0; i < formatted.length; i++) {
            if (/\d/.test(formatted[i])) {
                digitCount++;
                if (digitCount === digitsBeforeCursor) {
                    newCursorPosition = i + 1;
                    break;
                }
            }
        }
        
        // Eğer tüm rakamların sonuna geldiyse
        if (digitCount < digitsBeforeCursor) {
            newCursorPosition = formatted.length;
        }
    }
    
    input.setSelectionRange(newCursorPosition, newCursorPosition);
}

// Telefon numarası input alanlarına formatlama ekle
document.addEventListener('DOMContentLoaded', function() {
    const phoneInputs = ['customer_phone', 'pickup_contact_phone', 'delivery_contact_phone'];
    
    phoneInputs.forEach(function(inputId) {
        const input = document.getElementById(inputId);
        if (input) {
            // Input event'inde formatla (yazarken otomatik formatla)
            input.addEventListener('input', function(e) {
                formatPhoneNumber(e.target);
            });
            
            // Keydown event'inde de kontrol et (0 ile başlamasını engelle)
            input.addEventListener('keydown', function(e) {
                // Eğer input boşsa ve 0 tuşuna basılırsa engelle
                if (input.value === '' && e.key === '0') {
                    e.preventDefault();
                }
            });
            
            // Paste event'inde de formatla
            input.addEventListener('paste', function(e) {
                setTimeout(function() {
                    formatPhoneNumber(input);
                }, 10);
            });
            
            // Focus event'inde formatla (eğer değer varsa)
            input.addEventListener('focus', function(e) {
                if (e.target.value) {
                    formatPhoneNumber(e.target);
                }
            });
        }
    });
    
    // Ağırlık input değiştiğinde kontrol et
    const weightInput = document.getElementById('package_weight');
    if (weightInput) {
        weightInput.addEventListener('input', checkWeightAndUpdateVehicle);
    }
    
    // İlk yüklemede kategori seçimini kontrol et
    const selectedCategory = document.querySelector('#category-selection .category-card-new.selected');
    if (selectedCategory) {
        selectDeliveryCategory(selectedCategory);
    }
});

// Form submit
document.getElementById('deliveryForm').addEventListener('submit', function(e) {
    // Telefon numaralarından boşlukları kaldır ve gönder
    const phoneInputs = ['customer_phone', 'pickup_contact_phone', 'delivery_contact_phone'];
    phoneInputs.forEach(function(inputId) {
        const input = document.getElementById(inputId);
        if (input && input.value) {
            // Boşlukları kaldır ve hidden input'a kaydet (eğer gerekirse)
            const cleanValue = input.value.replace(/\s/g, '');
            input.value = cleanValue;
        }
    });
    
    const subtotal = currentDistrictFee + currentExtraFee;
    const kdv = subtotal * 0.20;
    const totalFee = subtotal + kdv;
    document.getElementById('delivery_fee_input').value = totalFee.toFixed(2);
    
    const submitBtn = document.getElementById('submitDeliveryBtn');
    submitBtn.disabled = true;
    const originalHTML = submitBtn.innerHTML;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Gönderiliyor...';
    
    setTimeout(function() {
        if (submitBtn.disabled) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalHTML;
        }
    }, 5000);
});
</script>

<style>
/* Ödeme Yöntemi Seçimi Stilleri */
.payment-method-selection {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 15px;
    margin-top: 20px;
}

.payment-method-card {
    position: relative;
    padding: 12px 15px;
    border: 2px solid #e9ecef;
    border-radius: 10px;
    cursor: pointer;
    transition: all 0.3s ease;
    background: #ffffff;
    display: flex;
    align-items: center;
    gap: 12px;
}

.payment-method-card:hover {
    border-color: #1a1a1a;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}

.payment-method-card.selected {
    border-color: #1a1a1a;
    background: linear-gradient(135deg, #1a1a1a15 0%, #1a1a1a05 100%);
    box-shadow: 0 4px 12px rgba(26, 26, 26, 0.15);
}

.payment-method-icon {
    width: 40px;
    height: 40px;
    background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
    color: #ffffff;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    flex-shrink: 0;
}

.payment-method-info {
    flex: 1;
}

.payment-method-info h4 {
    margin: 0 0 3px 0;
    font-size: 14px;
    font-weight: 600;
    color: #1a1a1a;
}

.payment-method-info p {
    margin: 0;
    font-size: 12px;
    color: #6c757d;
}

.payment-method-check {
    opacity: 0;
    color: #1a1a1a;
    font-size: 20px;
    transition: opacity 0.3s ease;
}

.payment-method-card.selected .payment-method-check {
    opacity: 1;
}

.payment-method-card.coming-soon {
    opacity: 0.6;
    cursor: not-allowed;
    pointer-events: none;
}

.coming-soon-badge {
    display: inline-block;
    background: #f39c12;
    color: #ffffff;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Ücret Özeti Stilleri - customer/new-delivery.php'den kopyalandı */
.summary-card-compact {
    margin-top: 20px;
}

.fee-summary-compact {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 0;
    overflow: hidden;
}

.fee-summary-header {
    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
    padding: 15px 20px;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    gap: 12px;
}

.fee-header-icon {
    width: 40px;
    height: 40px;
    background: #ffffff;
    color: #1a1a1a;
    border: 2px solid #e2e8f0;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
    flex-shrink: 0;
}

.fee-header-text h3 {
    margin: 0 0 3px 0;
    font-size: 16px;
    font-weight: 600;
    color: #1a1a1a;
}

.fee-header-text p {
    margin: 0;
    font-size: 12px;
    color: #6c757d;
}

.fee-summary-content {
    padding: 15px 20px;
}

.fee-item-compact {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 0;
    border-bottom: 1px solid #f1f3f5;
}

.fee-item-compact:last-of-type {
    border-bottom: none;
}

.fee-item-label-compact {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    color: #495057;
    font-weight: 500;
}

.fee-item-label-compact i {
    color: #6c757d;
    font-size: 14px;
    width: 18px;
    text-align: center;
}

.fee-item-value-compact {
    font-size: 14px;
    font-weight: 600;
    color: #1a1a1a;
}

.fee-item-value-compact.text-warning {
    color: #f39c12;
}

.fee-divider {
    height: 1px;
    background: #e2e8f0;
    margin: 15px 0;
}

.fee-total-compact {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 14px 0 0 0;
    margin-top: 8px;
    border-top: 2px solid #1a1a1a;
}

.fee-total-label-compact {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 15px;
    color: #1a1a1a;
    font-weight: 600;
}

.fee-total-value-compact {
    font-size: 20px;
    font-weight: 700;
    color: #1a1a1a;
}

.btn-submit-delivery-compact {
    width: 100%;
    background: #1a1a1a;
    color: #ffffff;
    border: none;
    border-radius: 0;
    padding: 14px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    cursor: pointer;
    transition: all 0.3s ease;
    margin-top: 0;
    border-top: 1px solid #e2e8f0;
}

.btn-submit-delivery-compact:hover {
    background: #2d2d2d;
}

.btn-submit-icon-compact {
    width: 36px;
    height: 36px;
    background: rgba(255, 255, 255, 0.1);
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
    flex-shrink: 0;
}

.btn-submit-text-compact {
    flex: 1;
    text-align: left;
}

.btn-submit-text-compact strong {
    display: block;
    font-size: 15px;
    font-weight: 600;
    margin-bottom: 3px;
}

.btn-submit-text-compact small {
    display: block;
    font-size: 11px;
    opacity: 0.8;
    font-weight: 400;
}

.btn-submit-arrow-compact {
    font-size: 16px;
    opacity: 0.8;
    flex-shrink: 0;
}

/* Geri Butonu */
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

.new-delivery-header-content {
    padding-right: 70px !important;
}

@media (max-width: 768px) {
    .new-delivery-header-content {
        padding-right: 60px !important;
    }
    
    .back-to-home-btn {
        right: 12px;
        width: 36px;
        height: 36px;
    }
}
</style>

<?php require_once dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
