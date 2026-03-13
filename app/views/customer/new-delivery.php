<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::customer();

$customerModel = new Customer();
$customer = $customerModel->findByUserId($_SESSION['user_id']);
$db = Database::getInstance();

// Adresleri getir
$addresses = $db->fetchAll(
    "SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC",
    [$customer['id']]
);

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

// Teslimat tipleri (Admin > Teslimat Tipleri'nden yönetilir; tahmini süre ve ek ücret buradan yansır)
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
            $deliveryModel = new Delivery();
            
            // Ödeme yöntemi validasyonu
            $paymentMethod = $_POST['payment_method'] ?? 'transfer';
            $allowedMethods = ['transfer', 'card'];
            
            // Cari borç ve kredi bakiyesi sadece admin tarafından açılan kişiler için
            if (!empty($customer['debt_enabled'])) {
                $allowedMethods[] = 'debt';
            }
            if (!empty($customer['credit_enabled']) && $customer['credit_balance'] > 0) {
                $allowedMethods[] = 'credit';
            }
            
            if (!in_array($paymentMethod, $allowedMethods)) {
                throw new Exception('Seçilen ödeme yöntemi kullanılamaz');
            }
            
            // Pul bakiyesi kontrolü
            if ($paymentMethod === 'credit' && $customer['credit_balance'] < $deliveryFee) {
                throw new Exception('Pul bakiyeniz yetersiz. Mevcut bakiye: ' . formatMoney($customer['credit_balance']));
            }
            
            // Alım Bilgileri Validasyonu
            $pickupAddressType = $_POST['pickup_address_type'] ?? 'saved';
            $pickupAddressId = !empty($_POST['pickup_address_id']) ? intval($_POST['pickup_address_id']) : null;
            $pickupAddressManual = !empty($_POST['pickup_address_manual']) ? trim($_POST['pickup_address_manual']) : null;
            $pickupContactName = trim($_POST['pickup_contact_name'] ?? '');
            $pickupContactPhone = trim($_POST['pickup_contact_phone'] ?? '');
            $pickupDistrict = trim($_POST['pickup_district'] ?? '');
            
            if ($pickupAddressType === 'saved' && empty($pickupAddressId)) {
                throw new Exception('Lütfen alım adresi seçiniz.');
            }
            if ($pickupAddressType === 'manual') {
                if (empty($pickupAddressManual)) {
                    throw new Exception('Lütfen alım adresini giriniz.');
                }
                if (empty($pickupContactName)) {
                    throw new Exception('Lütfen alım için iletişim adını giriniz.');
                }
                if (empty($pickupContactPhone)) {
                    throw new Exception('Lütfen alım için iletişim telefonunu giriniz.');
                }
                if (empty($pickupDistrict)) {
                    throw new Exception('Lütfen alım ilçesini seçiniz.');
                }
            }
            
            // Teslimat Bilgileri Validasyonu
            $deliveryAddressType = $_POST['delivery_address_type'] ?? 'saved';
            $deliveryAddressId = !empty($_POST['delivery_address_id']) ? intval($_POST['delivery_address_id']) : null;
            $deliveryAddressManual = !empty($_POST['delivery_address_manual']) ? trim($_POST['delivery_address_manual']) : null;
            $deliveryContactName = trim($_POST['delivery_contact_name'] ?? '');
            $deliveryContactPhone = trim($_POST['delivery_contact_phone'] ?? '');
            $deliveryDistrict = trim($_POST['delivery_district'] ?? '');
            
            if ($deliveryAddressType === 'saved' && empty($deliveryAddressId)) {
                throw new Exception('Lütfen teslimat adresi seçiniz.');
            }
            if ($deliveryAddressType === 'manual') {
                if (empty($deliveryAddressManual)) {
                    throw new Exception('Lütfen teslimat adresini giriniz.');
                }
                if (empty($deliveryContactName)) {
                    throw new Exception('Lütfen teslimat için iletişim adını giriniz.');
                }
                if (empty($deliveryContactPhone)) {
                    throw new Exception('Lütfen teslimat için iletişim telefonunu giriniz.');
                }
                if (empty($deliveryDistrict)) {
                    throw new Exception('Lütfen teslimat ilçesini seçiniz.');
                }
            }
            
            // Pickup ve delivery district ID'lerini al
            $pickupDistrictId = null;
            $deliveryDistrictId = null;
            
            // Pickup district ID
            if (!empty($_POST['pickup_district_id'])) {
                $pickupDistrictId = intval($_POST['pickup_district_id']);
            } else {
                // District name'den ID'yi bul
                $pickupDistrictRow = $db->fetchOne("SELECT id FROM districts WHERE name = ?", [$pickupDistrict]);
                if ($pickupDistrictRow) {
                    $pickupDistrictId = $pickupDistrictRow['id'];
                }
            }
            
            // Delivery district ID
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
                'customer_id' => $customer['id'],
                'pickup_address_id' => $pickupAddressId,
                'pickup_address_manual' => $pickupAddressManual,
                'pickup_contact_name' => $pickupContactName,
                'pickup_contact_phone' => $pickupContactPhone,
                'pickup_district' => $pickupDistrict,
                'delivery_address_id' => $deliveryAddressId,
                'delivery_address_manual' => $deliveryAddressManual,
                'delivery_contact_name' => $deliveryContactName,
                'delivery_contact_phone' => $deliveryContactPhone,
                'delivery_district' => $deliveryDistrict,
                'delivery_fee' => $deliveryFee,
                'delivery_type_id' => !empty($_POST['delivery_type_id']) ? intval($_POST['delivery_type_id']) : null,
                'estimated_delivery_time' => !empty($_POST['estimated_delivery_time']) ? $_POST['estimated_delivery_time'] : null,
                'payment_method' => $paymentMethod,
                'created_by' => $_SESSION['user_id']
            ];
            
            $deliveryId = $deliveryModel->create($deliveryData);
            
            redirect('customer/delivery-success.php?id=' . $deliveryId);
        } catch (Exception $e) {
            setFlash('error', 'Hata: ' . $e->getMessage());
        }
    }
}

$pageTitle = 'Yeni Teslimat';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Modern Page Header -->
<div class="new-delivery-header">
    <div class="new-delivery-header-content">
        <div class="new-delivery-icon">
            <i class="fas fa-shipping-fast"></i>
        </div>
        <div class="new-delivery-title">
            <h1>Yeni Teslimat Oluştur</h1>
            <p>Teslimat bilgilerinizi girerek hızlıca kurye talep edin</p>
        </div>
    </div>
</div>

<div class="new-delivery-form-container">
    <form method="POST" class="new-delivery-form" id="deliveryForm">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="delivery_fee" id="delivery_fee_input" value="0">
        
        <!-- Step 1: Teslimat Türü -->
        <div class="form-step-card">
            <div class="form-step-header">
                <div class="step-number">1</div>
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
                                       id="vehicle_<?= $vehicle['id'] ?>" <?= $index === 0 ? 'checked' : '' ?> class="d-none" required>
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
        
        <!-- Step 2: Teslimat Tipi -->
        <div class="form-step-card">
            <div class="form-step-header">
                <div class="step-number">2</div>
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
        
        <!-- Step 3: Alım Bilgileri -->
        <div class="form-step-card">
            <div class="form-step-header">
                <div class="step-number">3</div>
                <div class="step-info">
                    <h3>Alım Bilgileri</h3>
                    <p>Gönderi nereden alınacak?</p>
                </div>
            </div>
            <div class="form-step-body">
                <div class="address-type-selection mb-3">
                    <label class="address-type-label">
                        <input type="radio" name="pickup_address_type" id="pickup_saved" value="saved" checked onchange="togglePickupAddress()">
                        <div class="address-type-card">
                            <i class="fas fa-bookmark"></i>
                            <span>Kayıtlı Adres</span>
                        </div>
                    </label>
                    <label class="address-type-label">
                        <input type="radio" name="pickup_address_type" id="pickup_manual" value="manual" onchange="togglePickupAddress()">
                        <div class="address-type-card">
                            <i class="fas fa-edit"></i>
                            <span>Manuel Adres</span>
                        </div>
                    </label>
                </div>
                
                <div id="pickup_saved_section">
                    <input type="hidden" id="pickup_address_id" name="pickup_address_id">
                    <input type="hidden" id="pickup_contact_name" name="pickup_contact_name">
                    <input type="hidden" id="pickup_contact_phone" name="pickup_contact_phone">
                    
                    <?php if (empty($addresses)): ?>
                        <div class="no-address-card">
                            <i class="fas fa-map-marker-alt"></i>
                            <p>Henüz kayıtlı adresiniz yok</p>
                            <a href="<?= url('customer/addresses.php') ?>" class="btn-add-address-compact">
                                <i class="fas fa-plus"></i> Adres Ekle
                            </a>
                        </div>
                    <?php else: ?>
                        <!-- Seçilen Adres Kartı veya Seç Butonu -->
                        <div class="selected-address-display" id="pickup_selected_display" onclick="openAddressModal('pickup')">
                            <div class="select-address-prompt" id="pickup_prompt">
                                <i class="fas fa-map-marker-alt"></i>
                                <span>Adres seçmek için tıklayın</span>
                                <i class="fas fa-chevron-right"></i>
                            </div>
                            <div class="selected-address-preview" id="pickup_preview" style="display: none;">
                                <div class="preview-icon">
                                    <i class="fas fa-map-marker-alt"></i>
                                </div>
                                <div class="preview-content">
                                    <h5 id="pickup_preview_title"></h5>
                                    <p id="pickup_preview_address"></p>
                                    <small id="pickup_preview_contact"></small>
                                </div>
                                <div class="preview-action">
                                    <i class="fas fa-pen"></i>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Manuel Adres Formu -->
                <div class="manual-address-form-new" id="pickup_manual_form" style="display: none;">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="pickup_manual_contact_name" class="form-label">
                                <i class="fas fa-user text-primary"></i> Ad Soyad
                            </label>
                            <input type="text" class="form-control" id="pickup_manual_contact_name" name="pickup_contact_name" placeholder="İsim Soyisim">
                        </div>
                        <div class="col-md-6">
                            <label for="pickup_manual_contact_phone" class="form-label">
                                <i class="fas fa-phone text-primary"></i> Telefon
                            </label>
                            <input type="text" class="form-control" id="pickup_manual_contact_phone" name="pickup_contact_phone" placeholder="05XX XXX XX XX">
                        </div>
                        <div class="col-12">
                            <label for="pickup_manual_district" class="form-label">
                                <i class="fas fa-map-pin text-primary"></i> İlçe
                            </label>
                            <select class="form-select" id="pickup_manual_district" name="pickup_manual_district" 
                                    onchange="updatePickupDistrict(this); updateRouteFee();">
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
                            <input type="hidden" id="pickup_district" name="pickup_district">
                            <input type="hidden" id="pickup_district_id" name="pickup_district_id">
                        </div>
                        <div class="col-12">
                            <label for="pickup_address_manual" class="form-label">
                                <i class="fas fa-home text-primary"></i> Adres
                            </label>
                            <textarea class="form-control" id="pickup_address_manual" name="pickup_address_manual" rows="2" placeholder="Mahalle, sokak, bina no, daire no..."></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Step 4: Teslimat Bilgileri -->
        <div class="form-step-card">
            <div class="form-step-header">
                <div class="step-number">4</div>
                <div class="step-info">
                    <h3>Teslimat Bilgileri</h3>
                    <p>Gönderi nereye teslim edilecek?</p>
                </div>
            </div>
            <div class="form-step-body">
                <div class="address-type-selection mb-3">
                    <label class="address-type-label">
                        <input type="radio" name="delivery_address_type" id="delivery_saved" value="saved" checked onchange="toggleDeliveryAddress()">
                        <div class="address-type-card">
                            <i class="fas fa-bookmark"></i>
                            <span>Kayıtlı Adres</span>
                        </div>
                    </label>
                    <label class="address-type-label">
                        <input type="radio" name="delivery_address_type" id="delivery_manual" value="manual" onchange="toggleDeliveryAddress()">
                        <div class="address-type-card">
                            <i class="fas fa-edit"></i>
                            <span>Manuel Adres</span>
                        </div>
                    </label>
                </div>
                
                <div id="delivery_saved_section">
                    <input type="hidden" id="delivery_address_id" name="delivery_address_id">
                    <input type="hidden" id="delivery_district" name="delivery_district">
                    <input type="hidden" id="delivery_district_id" name="delivery_district_id">
                    <input type="hidden" id="delivery_contact_name" name="delivery_contact_name">
                    <input type="hidden" id="delivery_contact_phone" name="delivery_contact_phone">
                    
                    <?php if (empty($addresses)): ?>
                        <div class="no-address-card">
                            <i class="fas fa-map-marker-alt"></i>
                            <p>Henüz kayıtlı adresiniz yok</p>
                            <a href="<?= url('customer/addresses.php') ?>" class="btn-add-address-compact">
                                <i class="fas fa-plus"></i> Adres Ekle
                            </a>
                        </div>
                    <?php else: ?>
                        <!-- Seçilen Adres Kartı veya Seç Butonu -->
                        <div class="selected-address-display" id="delivery_selected_display" onclick="openAddressModal('delivery')">
                            <div class="select-address-prompt" id="delivery_prompt">
                                <i class="fas fa-map-marker-alt"></i>
                                <span>Adres seçmek için tıklayın</span>
                                <i class="fas fa-chevron-right"></i>
                            </div>
                            <div class="selected-address-preview" id="delivery_preview" style="display: none;">
                                <div class="preview-icon">
                                    <i class="fas fa-map-marker-alt"></i>
                                </div>
                                <div class="preview-content">
                                    <h5 id="delivery_preview_title"></h5>
                                    <p id="delivery_preview_address"></p>
                                    <small id="delivery_preview_contact"></small>
                                </div>
                                <div class="preview-action">
                                    <i class="fas fa-pen"></i>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Manuel Adres Formu -->
                <div class="manual-address-form-new" id="delivery_manual_form" style="display: none;">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="delivery_manual_contact_name" class="form-label">
                                <i class="fas fa-user text-primary"></i> Ad Soyad
                            </label>
                            <input type="text" class="form-control" id="delivery_manual_contact_name" name="delivery_contact_name" placeholder="İsim Soyisim">
                        </div>
                        <div class="col-md-6">
                            <label for="delivery_manual_contact_phone" class="form-label">
                                <i class="fas fa-phone text-primary"></i> Telefon
                            </label>
                            <input type="text" class="form-control" id="delivery_manual_contact_phone" name="delivery_contact_phone" placeholder="05XX XXX XX XX">
                        </div>
                        <div class="col-12">
                            <label for="delivery_manual_district" class="form-label">
                                <i class="fas fa-map-pin text-primary"></i> İlçe
                            </label>
                            <select class="form-select" id="delivery_manual_district" name="delivery_district" 
                                    onchange="updateDeliveryDistrict(this); updateRouteFee();">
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
                        </div>
                        <div class="col-12">
                            <label for="delivery_address_manual" class="form-label">
                                <i class="fas fa-home text-primary"></i> Adres
                            </label>
                            <textarea class="form-control" id="delivery_address_manual" name="delivery_address_manual" rows="2" placeholder="Mahalle, sokak, bina no, daire no..."></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Ödeme Yöntemi -->
        <div class="form-step-card">
            <div class="form-step-header">
                <div class="step-number"><?php 
                    $stepNum = 4;
                    if (!empty($deliveryCategories)) $stepNum++;
                    if (!empty($deliveryTypes)) $stepNum++;
                    echo $stepNum;
                ?></div>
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
                    
                    <?php if (!empty($customer['debt_enabled'])): ?>
                    <div class="payment-method-card" data-method="debt" onclick="selectPaymentMethod(this)">
                        <input type="radio" name="payment_method" value="debt" id="payment_debt" class="d-none">
                        <div class="payment-method-icon">
                            <i class="fas fa-file-invoice-dollar"></i>
                        </div>
                        <div class="payment-method-info">
                            <h4>Cari Borç</h4>
                            <p>Fatura ile ödeme</p>
                        </div>
                        <div class="payment-method-check">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($customer['credit_enabled']) && $customer['credit_balance'] > 0): ?>
                    <div class="payment-method-card" data-method="credit" onclick="selectPaymentMethod(this)">
                        <input type="radio" name="payment_method" value="credit" id="payment_credit" class="d-none">
                        <div class="payment-method-icon">
                            <i class="fas fa-wallet"></i>
                        </div>
                        <div class="payment-method-info">
                            <h4>Pul Bakiyesi</h4>
                            <p>Mevcut bakiye: <?= formatMoney($customer['credit_balance']) ?></p>
                        </div>
                        <div class="payment-method-check">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </div>
                    <?php endif; ?>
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
function togglePickupAddress() {
    const saved = document.getElementById('pickup_saved').checked;
    document.getElementById('pickup_saved_section').style.display = saved ? 'block' : 'none';
    document.getElementById('pickup_manual_form').style.display = saved ? 'none' : 'block';
    
    // Manuel seçildiğinde inputları zorunlu yap
    const nameInput = document.getElementById('pickup_manual_contact_name');
    const phoneInput = document.getElementById('pickup_manual_contact_phone');
    const addressInput = document.getElementById('pickup_address_manual');
    const districtInput = document.getElementById('pickup_manual_district');
    
    if (!saved) {
        // Manuel seçildiğinde alanları temizle ve seçimi kaldır
        nameInput.value = '';
        phoneInput.value = '';
        addressInput.value = '';
        districtInput.value = '';
        document.getElementById('pickup_address_id').value = '';
        document.getElementById('pickup_contact_name').value = '';
        document.getElementById('pickup_contact_phone').value = '';
        
        // Preview'ı sıfırla
        document.getElementById('pickup_prompt').style.display = 'flex';
        document.getElementById('pickup_preview').style.display = 'none';
        
        nameInput.setAttribute('required', 'required');
        phoneInput.setAttribute('required', 'required');
        addressInput.setAttribute('required', 'required');
        districtInput.setAttribute('required', 'required');
    } else {
        nameInput.removeAttribute('required');
        phoneInput.removeAttribute('required');
        addressInput.removeAttribute('required');
        districtInput.removeAttribute('required');
    }
}

function toggleDeliveryAddress() {
    const saved = document.getElementById('delivery_saved').checked;
    const savedSection = document.getElementById('delivery_saved_section');
    const manualForm = document.getElementById('delivery_manual_form');
    
    if (savedSection) savedSection.style.display = saved ? 'block' : 'none';
    if (manualForm) manualForm.style.display = saved ? 'none' : 'block';
    
    // Manuel seçildiğinde inputları zorunlu yap
    const nameInput = document.getElementById('delivery_manual_contact_name');
    const phoneInput = document.getElementById('delivery_manual_contact_phone');
    const addressInput = document.getElementById('delivery_address_manual');
    const districtInput = document.getElementById('delivery_manual_district');
    
    if (!saved) {
        // Manuel seçildiğinde alanları temizle ve seçimi kaldır
        if (nameInput) nameInput.value = '';
        if (phoneInput) phoneInput.value = '';
        if (addressInput) addressInput.value = '';
        if (districtInput) districtInput.value = '';
        
        const deliveryAddressId = document.getElementById('delivery_address_id');
        if (deliveryAddressId) deliveryAddressId.value = '';
        
        const deliveryDistrict = document.getElementById('delivery_district');
        if (deliveryDistrict) deliveryDistrict.value = '';
        
        const deliveryContactName = document.getElementById('delivery_contact_name');
        if (deliveryContactName) deliveryContactName.value = '';
        
        const deliveryContactPhone = document.getElementById('delivery_contact_phone');
        if (deliveryContactPhone) deliveryContactPhone.value = '';
        
        // Preview'ı sıfırla
        const deliveryPrompt = document.getElementById('delivery_prompt');
        const deliveryPreview = document.getElementById('delivery_preview');
        if (deliveryPrompt) deliveryPrompt.style.display = 'flex';
        if (deliveryPreview) deliveryPreview.style.display = 'none';
        
        // Ücreti sıfırla
        currentDistrictFee = 0;
        calculateTotalFee();
        
        // Required attribute'ları ekle
        if (nameInput) nameInput.setAttribute('required', 'required');
        if (phoneInput) phoneInput.setAttribute('required', 'required');
        if (addressInput) addressInput.setAttribute('required', 'required');
        if (districtInput) districtInput.setAttribute('required', 'required');
    } else {
        // Required attribute'ları kaldır
        if (nameInput) nameInput.removeAttribute('required');
        if (phoneInput) phoneInput.removeAttribute('required');
        if (addressInput) addressInput.removeAttribute('required');
        if (districtInput) districtInput.removeAttribute('required');
    }
}


let currentDistrictFee = 0;
let currentExtraFee = 0;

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
        selectVehicleAuto(motorcycleOption);
        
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
    document.getElementById('weight-hint').innerHTML = '<i class="fas fa-info-circle"></i> <span>Ağırlığa göre araç türü otomatik belirlenecektir</span>';
    document.getElementById('weight-hint').className = 'weight-hint-new';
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
        motorcycleOption.classList.add('disabled');
        selectVehicleAuto(carOption);
        weightHint.innerHTML = '<i class="fas fa-exclamation-triangle"></i> <span>20kg üzeri yükler için araba ile teslimat zorunludur</span>';
        weightHint.className = 'weight-hint-new warning';
        wasAbove20kg = true;
    } else if (weight > 0) {
        // 20kg ve altı - İkisi de seçilebilir
        enableAllVehicles();
        
        // Sadece 20kg üstünden altına düştüyse motosiklete geç
        if (wasAbove20kg) {
            selectVehicleAuto(motorcycleOption);
            wasAbove20kg = false;
        }
        
        weightHint.innerHTML = '<i class="fas fa-check-circle"></i> <span>Bu ağırlık için motosiklet veya araba seçebilirsiniz</span>';
        weightHint.className = 'weight-hint-new success';
    } else {
        enableAllVehicles();
        weightHint.innerHTML = '<i class="fas fa-info-circle"></i> <span>Ağırlığa göre araç türü otomatik belirlenecektir</span>';
        weightHint.className = 'weight-hint-new';
        wasAbove20kg = false;
    }
}

// Ağırlık input değiştiğinde kontrol et
document.addEventListener('DOMContentLoaded', function() {
    const weightInput = document.getElementById('package_weight');
    if (weightInput) {
        weightInput.addEventListener('input', checkWeightAndUpdateVehicle);
    }
});

// Ödeme yöntemi seçimi
function selectPaymentMethod(element) {
    document.querySelectorAll('.payment-method-card').forEach(card => {
        card.classList.remove('selected');
    });
    
    element.classList.add('selected');
    element.querySelector('input[type="radio"]').checked = true;
    
    // Pul bakiyesi kontrolü
    const method = element.dataset.method;
    const subtotal = currentDistrictFee + currentExtraFee;
    const kdv = subtotal * 0.20;
    const totalFee = subtotal + kdv; // KDV dahil toplam
    
    if (method === 'credit') {
        const creditBalance = <?= floatval($customer['credit_balance'] ?? 0) ?>;
        if (creditBalance < totalFee) {
            function formatMoney(amount) {
                const parts = amount.toFixed(2).split('.');
                return parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ',' + parts[1] + ' ₺';
            }
            alert('Pul bakiyeniz yetersiz. Mevcut bakiye: ' + formatMoney(creditBalance));
            // Transfer'e geri dön
            const transferCard = document.querySelector('.payment-method-card[data-method="transfer"]');
            if (transferCard) {
                selectPaymentMethod(transferCard);
            }
        }
    }
}

// Route fee map'i JavaScript'e aktar
const routeFeeMap = <?= json_encode($routeFeeMap) ?>;
const availableRoutes = <?= json_encode($availableRoutes) ?>;

function updatePickupDistrict(select) {
    const option = select.options[select.selectedIndex];
    if (option.value) {
        const districtId = option.dataset.id || '';
        document.getElementById('pickup_district').value = option.value;
        document.getElementById('pickup_district_id').value = districtId;
    } else {
        document.getElementById('pickup_district').value = '';
        document.getElementById('pickup_district_id').value = '';
    }
    updateRouteFee();
}

function updateDeliveryDistrict(select) {
    const option = select.options[select.selectedIndex];
    if (option.value) {
        const districtId = option.dataset.id || '';
        document.getElementById('delivery_district_id').value = districtId;
        document.getElementById('delivery_district').value = option.value;
    } else {
        document.getElementById('delivery_district_id').value = '';
        document.getElementById('delivery_district').value = '';
    }
    updateRouteFee();
}

function updateRouteFee() {
    // Pickup ve delivery district ID'lerini al
    let pickupDistrictId = null;
    let deliveryDistrictId = null;
    
    // Pickup district ID'yi al
    const pickupAddressType = document.querySelector('input[name="pickup_address_type"]:checked')?.value;
    if (pickupAddressType === 'manual') {
        const pickupSelect = document.getElementById('pickup_manual_district');
        if (pickupSelect && pickupSelect.value) {
            const pickupOption = pickupSelect.options[pickupSelect.selectedIndex];
            pickupDistrictId = pickupOption.dataset.id ? parseInt(pickupOption.dataset.id) : null;
        }
    } else if (pickupAddressType === 'saved') {
        const pickupAddressId = document.getElementById('pickup_address_id')?.value;
        if (pickupAddressId) {
            // Kayıtlı adresten district ID'yi al (address modal'dan set edilmiş olmalı)
            const pickupDistrictIdInput = document.getElementById('pickup_district_id');
            if (pickupDistrictIdInput && pickupDistrictIdInput.value) {
                pickupDistrictId = parseInt(pickupDistrictIdInput.value);
            }
        }
    }
    
    // Delivery district ID'yi al
    const deliveryAddressType = document.querySelector('input[name="delivery_address_type"]:checked')?.value;
    if (deliveryAddressType === 'manual') {
        const deliverySelect = document.getElementById('delivery_manual_district');
        if (deliverySelect && deliverySelect.value) {
            const deliveryOption = deliverySelect.options[deliverySelect.selectedIndex];
            deliveryDistrictId = deliveryOption.dataset.id ? parseInt(deliveryOption.dataset.id) : null;
        }
    } else if (deliveryAddressType === 'saved') {
        const deliveryAddressId = document.getElementById('delivery_address_id')?.value;
        if (deliveryAddressId) {
            const deliveryDistrictIdInput = document.getElementById('delivery_district_id');
            if (deliveryDistrictIdInput && deliveryDistrictIdInput.value) {
                deliveryDistrictId = parseInt(deliveryDistrictIdInput.value);
            }
        }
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

function selectDeliveryType(element) {
    // Tüm seçimleri kaldır
    document.querySelectorAll('.speed-card').forEach(opt => {
        opt.classList.remove('selected');
    });
    
    // Bu seçeneği seç
    element.classList.add('selected');
    element.querySelector('input[type="radio"]').checked = true;
    
    // Ek ücreti al
    currentExtraFee = parseFloat(element.dataset.extraFee) || 0;
    
    calculateTotalFee();
}

function calculateTotalFee() {
    // Formatla - Türkçe format
    function formatMoney(amount) {
        const parts = amount.toFixed(2).split('.');
        return parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ',' + parts[1] + ' ₺';
    }
    
    // İlçe ücreti göster
    document.getElementById('district_fee_display').textContent = formatMoney(currentDistrictFee);
    
    // Ek ücret satırı
    const extraFeeRow = document.getElementById('extra_fee_row');
    if (currentExtraFee > 0) {
        extraFeeRow.style.display = 'flex';
        document.getElementById('extra_fee_display').textContent = '+' + formatMoney(currentExtraFee);
    } else {
        extraFeeRow.style.display = 'none';
    }
    
    // KDV hariç toplam
    const subtotal = currentDistrictFee + currentExtraFee;
    
    // KDV hesapla (%20)
    const kdv = subtotal * 0.20;
    document.getElementById('kdv_display').textContent = formatMoney(kdv);
    
    // KDV dahil toplam ücret
    const totalFee = subtotal + kdv;
    document.getElementById('delivery_fee_display').textContent = formatMoney(totalFee);
    
    // Hidden input'a KDV dahil tutarı kaydet (veritabanına KDV dahil kaydedilecek)
    let deliveryFeeInput = document.querySelector('input[name="delivery_fee"]');
    if (!deliveryFeeInput) {
        // Hidden input yoksa oluştur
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

// Form submit edilirken delivery_fee değerini ayarla
function setDeliveryFee() {
    const subtotal = currentDistrictFee + currentExtraFee;
    const kdv = subtotal * 0.20;
    const totalFee = subtotal + kdv;
    document.getElementById('delivery_fee_input').value = totalFee.toFixed(2);
    return true;
}

// Form validasyonu ve submit
function validateDeliveryForm(e) {
    try {
        console.log('Form validation başladı...');
        
        // Delivery fee'i ayarla
        setDeliveryFee();
        
        // Alım Bilgileri Validasyonu
        const pickupAddressTypeRadio = document.querySelector('input[name="pickup_address_type"]:checked');
        if (!pickupAddressTypeRadio) {
            alert('Lütfen alım adres tipini seçiniz (Kayıtlı Adres veya Manuel Adres).');
            e?.preventDefault();
            return false;
        }
        
        const pickupAddressType = pickupAddressTypeRadio.value;
        console.log('Pickup address type:', pickupAddressType);
        
        if (pickupAddressType === 'saved') {
            const pickupAddressId = document.getElementById('pickup_address_id')?.value;
            if (!pickupAddressId || pickupAddressId === '') {
                alert('Lütfen alım adresi seçiniz.');
                const pickupDisplay = document.getElementById('pickup_selected_display');
                if (pickupDisplay) {
                    pickupDisplay.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                e?.preventDefault();
                return false;
            }
        } else if (pickupAddressType === 'manual') {
            const pickupName = document.getElementById('pickup_manual_contact_name')?.value.trim();
            const pickupPhone = document.getElementById('pickup_manual_contact_phone')?.value.trim();
            const pickupAddress = document.getElementById('pickup_address_manual')?.value.trim();
            const pickupDistrict = document.getElementById('pickup_manual_district')?.value;
            
            if (!pickupName) {
                alert('Lütfen alım için iletişim adını giriniz.');
                const nameInput = document.getElementById('pickup_manual_contact_name');
                if (nameInput) nameInput.focus();
                e?.preventDefault();
                return false;
            }
            if (!pickupPhone) {
                alert('Lütfen alım için iletişim telefonunu giriniz.');
                const phoneInput = document.getElementById('pickup_manual_contact_phone');
                if (phoneInput) phoneInput.focus();
                e?.preventDefault();
                return false;
            }
            if (!pickupDistrict) {
                alert('Lütfen alım ilçesini seçiniz.');
                const districtInput = document.getElementById('pickup_manual_district');
                if (districtInput) districtInput.focus();
                e?.preventDefault();
                return false;
            }
            if (!pickupAddress) {
                alert('Lütfen alım adresini giriniz.');
                const addressInput = document.getElementById('pickup_address_manual');
                if (addressInput) addressInput.focus();
                e?.preventDefault();
                return false;
            }
        }
        
        // Teslimat Bilgileri Validasyonu
        const deliveryAddressTypeRadio = document.querySelector('input[name="delivery_address_type"]:checked');
        if (!deliveryAddressTypeRadio) {
            alert('Lütfen teslimat adres tipini seçiniz (Kayıtlı Adres veya Manuel Adres).');
            e?.preventDefault();
            return false;
        }
        
        const deliveryAddressType = deliveryAddressTypeRadio.value;
        console.log('Delivery address type:', deliveryAddressType);
        
        if (deliveryAddressType === 'saved') {
            const deliveryAddressId = document.getElementById('delivery_address_id')?.value;
            if (!deliveryAddressId || deliveryAddressId === '') {
                alert('Lütfen teslimat adresi seçiniz.');
                const deliveryDisplay = document.getElementById('delivery_selected_display');
                if (deliveryDisplay) {
                    deliveryDisplay.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                e?.preventDefault();
                return false;
            }
        } else if (deliveryAddressType === 'manual') {
            const deliveryName = document.getElementById('delivery_manual_contact_name')?.value.trim();
            const deliveryPhone = document.getElementById('delivery_manual_contact_phone')?.value.trim();
            const deliveryAddress = document.getElementById('delivery_address_manual')?.value.trim();
            const deliveryDistrict = document.getElementById('delivery_manual_district')?.value;
            
            if (!deliveryName) {
                alert('Lütfen teslimat için iletişim adını giriniz.');
                const nameInput = document.getElementById('delivery_manual_contact_name');
                if (nameInput) nameInput.focus();
                e?.preventDefault();
                return false;
            }
            if (!deliveryPhone) {
                alert('Lütfen teslimat için iletişim telefonunu giriniz.');
                const phoneInput = document.getElementById('delivery_manual_contact_phone');
                if (phoneInput) phoneInput.focus();
                e?.preventDefault();
                return false;
            }
            if (!deliveryDistrict) {
                alert('Lütfen teslimat ilçesini seçiniz.');
                const districtInput = document.getElementById('delivery_manual_district');
                if (districtInput) districtInput.focus();
                e?.preventDefault();
                return false;
            }
            if (!deliveryAddress) {
                alert('Lütfen teslimat adresini giriniz.');
                const addressInput = document.getElementById('delivery_address_manual');
                if (addressInput) addressInput.focus();
                e?.preventDefault();
                return false;
            }
        }
        
        // Ödeme yöntemi kontrolü
        const paymentMethod = document.querySelector('input[name="payment_method"]:checked');
        if (!paymentMethod) {
            alert('Lütfen ödeme yöntemi seçiniz.');
            e?.preventDefault();
            return false;
        }
        
        console.log('Form validation başarılı, submit ediliyor...');
        return true;
    } catch (error) {
        console.error('Form validation error:', error);
        alert('Form validasyonu sırasında bir hata oluştu: ' + error.message);
        if (e) {
            e.preventDefault();
            e.stopPropagation();
        }
        return false;
    }
}

// Sayfa yüklendiğinde manuel formların required attribute'larını kaldır
(function() {
    function initRequiredAttributes() {
        // İlk yüklemede toggle fonksiyonlarını çağırarak required attribute'larını düzenle
        // Bu sayede gizli formlardaki required attribute'ları kaldırılır
        try {
            togglePickupAddress();
            toggleDeliveryAddress();
        } catch (e) {
            console.error('Toggle fonksiyonları çalıştırılamadı:', e);
        }
    }
    
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initRequiredAttributes);
    } else {
        initRequiredAttributes();
    }
})();

// Form submit event listener
(function() {
    function initFormSubmit() {
        const form = document.getElementById('deliveryForm');
        const submitBtn = document.getElementById('submitDeliveryBtn');
        
        if (!form) {
            console.error('Form bulunamadı!');
            return;
        }
        
        if (!submitBtn) {
            console.error('Submit butonu bulunamadı!');
            return;
        }
        
        console.log('Form ve submit butonu bulundu, event listener ekleniyor...');
        
        // Form submit eventi
        form.addEventListener('submit', function(e) {
            console.log('Form submit eventi tetiklendi');
            
            const isValid = validateDeliveryForm(e);
            
            if (!isValid) {
                console.log('Validasyon başarısız, form submit edilmedi');
                e.preventDefault();
                e.stopPropagation();
                return false;
            }
            
            console.log('Validasyon başarılı, form submit ediliyor...');
            
            // Loading state göster
            if (submitBtn) {
                submitBtn.disabled = true;
                const originalHTML = submitBtn.innerHTML;
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Gönderiliyor...';
                
                // Eğer submit gerçekleşmezse butonu tekrar aktif et
                setTimeout(function() {
                    if (submitBtn.disabled) {
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = originalHTML;
                    }
                }, 5000);
            }
            
            return true;
        });
        
        // Submit butonuna tıklama eventi (yedek)
        submitBtn.addEventListener('click', function(e) {
            console.log('Submit butonu tıklandı');
            // Form submit eventini tetikle
            // Buton type="submit" olduğu için otomatik tetiklenecek
        });
    }
    
    // DOM yüklendiğinde çalıştır
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initFormSubmit);
    } else {
        // DOM zaten yüklü
        initFormSubmit();
    }
})();

// ============================================
// ADRES SEÇİM MODAL FONKSİYONLARI
// ============================================

let currentAddressType = ''; // 'pickup' veya 'delivery'

function openAddressModal(type) {
    currentAddressType = type;
    const modal = document.getElementById('addressModal');
    const modalTitle = document.getElementById('addressModalTitle');
    const addressList = document.getElementById('addressModalList');
    
    // Modal başlığını ayarla
    modalTitle.textContent = type === 'pickup' ? 'Alım Adresi Seçin' : 'Teslimat Adresi Seçin';
    
    // Mevcut seçili adresi bul
    const currentSelectedId = document.getElementById(type + '_address_id').value;
    
    // Adres kartlarındaki seçimleri güncelle
    addressList.querySelectorAll('.modal-address-card').forEach(card => {
        if (card.dataset.id === currentSelectedId) {
            card.classList.add('selected');
        } else {
            card.classList.remove('selected');
        }
    });
    
    // Modal'ı göster
    modal.classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeAddressModal() {
    const modal = document.getElementById('addressModal');
    modal.classList.remove('show');
    document.body.style.overflow = '';
}

function selectAddressFromModal(element) {
    const type = currentAddressType;
    const data = element.dataset;
    
    // Tüm kartlardan seçimi kaldır
    document.querySelectorAll('#addressModalList .modal-address-card').forEach(card => {
        card.classList.remove('selected');
    });
    
    // Bu kartı seç
    element.classList.add('selected');
    
    // Hidden input'ları doldur
    document.getElementById(type + '_address_id').value = data.id;
    
    // District name'den district ID'yi bul
    function findDistrictId(districtName) {
        const pickupSelect = document.getElementById('pickup_manual_district');
        const deliverySelect = document.getElementById('delivery_manual_district');
        
        // Pickup select'te ara
        if (pickupSelect) {
            for (let i = 0; i < pickupSelect.options.length; i++) {
                if (pickupSelect.options[i].value === districtName) {
                    return pickupSelect.options[i].dataset.id ? parseInt(pickupSelect.options[i].dataset.id) : null;
                }
            }
        }
        
        // Delivery select'te ara
        if (deliverySelect) {
            for (let i = 0; i < deliverySelect.options.length; i++) {
                if (deliverySelect.options[i].value === districtName) {
                    return deliverySelect.options[i].dataset.id ? parseInt(deliverySelect.options[i].dataset.id) : null;
                }
            }
        }
        
        return null;
    }
    
    if (type === 'pickup') {
        document.getElementById('pickup_contact_name').value = data.name || '';
        document.getElementById('pickup_contact_phone').value = data.phone || '';
        document.getElementById('pickup_district').value = data.district || '';
        
        const pickupDistrictId = findDistrictId(data.district);
        if (pickupDistrictId) {
            document.getElementById('pickup_district_id').value = pickupDistrictId;
        }
    } else {
        document.getElementById('delivery_contact_name').value = data.name || '';
        document.getElementById('delivery_contact_phone').value = data.phone || '';
        document.getElementById('delivery_district').value = data.district || '';
        
        const deliveryDistrictId = findDistrictId(data.district);
        if (deliveryDistrictId) {
            document.getElementById('delivery_district_id').value = deliveryDistrictId;
        }
    }
    
    // Route fee'yi güncelle
    updateRouteFee();
    
    // Önizlemeyi güncelle
    updateAddressPreview(type, data);
    
    // Modal'ı kapat
    closeAddressModal();
}

function updateAddressPreview(type, data) {
    const prompt = document.getElementById(type + '_prompt');
    const preview = document.getElementById(type + '_preview');
    
    // Prompt'u gizle, preview'ı göster
    prompt.style.display = 'none';
    preview.style.display = 'flex';
    
    // Preview içeriğini doldur
    document.getElementById(type + '_preview_title').textContent = data.title || 'Seçilen Adres';
    document.getElementById(type + '_preview_address').textContent = data.address + ', ' + data.district + '/' + data.city;
    document.getElementById(type + '_preview_contact').textContent = data.name + ' - ' + data.phone;
}

// Modal dışına tıklayınca kapat
document.addEventListener('click', function(e) {
    const modal = document.getElementById('addressModal');
    if (e.target === modal) {
        closeAddressModal();
    }
});

// ESC tuşuna basınca kapat
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeAddressModal();
    }
});
</script>

<!-- Adres Seçim Modal -->
<div class="address-modal" id="addressModal">
    <div class="address-modal-content">
        <div class="address-modal-header">
            <h3 id="addressModalTitle">Adres Seçin</h3>
            <button type="button" class="modal-close-btn" onclick="closeAddressModal()">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="address-modal-body" id="addressModalList">
            <?php foreach ($addresses as $addr): ?>
                <div class="modal-address-card" 
                     data-id="<?= $addr['id'] ?>"
                     data-title="<?= e($addr['title']) ?>"
                     data-name="<?= e($addr['contact_name']) ?>"
                     data-phone="<?= e($addr['contact_phone']) ?>"
                     data-address="<?= e($addr['address_line1']) ?>"
                     data-district="<?= e($addr['district']) ?>"
                     data-city="<?= e($addr['city']) ?>"
                     onclick="selectAddressFromModal(this)">
                    <div class="modal-card-icon">
                        <i class="fas fa-<?= $addr['is_default'] ? 'star' : 'map-marker-alt' ?>"></i>
                    </div>
                    <div class="modal-card-content">
                        <div class="modal-card-title">
                            <h5><?= e($addr['title']) ?></h5>
                            <?php if ($addr['is_default']): ?>
                                <span class="default-badge">Varsayılan</span>
                            <?php endif; ?>
                        </div>
                        <p class="modal-card-address"><?= e($addr['address_line1']) ?></p>
                        <p class="modal-card-location"><?= e($addr['district']) ?> / <?= e($addr['city']) ?></p>
                        <p class="modal-card-contact">
                            <i class="fas fa-user"></i> <?= e($addr['contact_name']) ?>
                            <i class="fas fa-phone ms-3"></i> <?= e($addr['contact_phone']) ?>
                        </p>
                    </div>
                    <div class="modal-card-check">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="address-modal-footer">
            <a href="<?= url('customer/addresses.php') ?>" class="btn btn-outline-primary">
                <i class="fas fa-plus"></i> Yeni Adres Ekle
            </a>
        </div>
    </div>
</div>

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

.payment-method-card.selected .payment-method-icon {
    background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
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

.payment-method-card.coming-soon:hover {
    border-color: #e9ecef;
    box-shadow: none;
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

@media (max-width: 768px) {
    .payment-method-selection {
        grid-template-columns: 1fr;
    }
}

/* Ücret Özeti - Kompakt ve Düzenli Tasarım */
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

.fee-total-label-compact i {
    color: #1a1a1a;
    font-size: 16px;
    width: 18px;
    text-align: center;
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

.btn-submit-delivery-compact:active {
    transform: translateY(1px);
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

@media (max-width: 768px) {
    .fee-summary-header {
        padding: 15px 20px;
    }
    
    .fee-header-icon {
        width: 40px;
        height: 40px;
        font-size: 18px;
    }
    
    .fee-header-text h3 {
        font-size: 16px;
    }
    
    .fee-summary-content {
        padding: 15px 20px;
    }
    
    .fee-item-compact {
        padding: 10px 0;
    }
    
    .fee-total-value-compact {
        font-size: 20px;
    }
    
    .btn-submit-delivery-compact {
        padding: 15px 20px;
        flex-wrap: wrap;
    }
    
    .btn-submit-text-compact {
        flex: 1 1 100%;
        order: 2;
        margin-top: 10px;
    }
    
    .btn-submit-icon-compact {
        order: 1;
    }
    
    .btn-submit-arrow-compact {
        order: 3;
    }
}

/* Adres Ekle Butonu - Kompakt ve Modern */
.btn-add-address-compact {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 16px;
    background: #1a1a1a;
    color: #ffffff;
    border: none;
    border-radius: 8px;
    font-size: 0.85rem;
    font-weight: 500;
    text-decoration: none;
    transition: all 0.2s ease;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.1);
}

.btn-add-address-compact:hover {
    background: #2d2d2d;
    color: #ffffff;
    transform: translateY(-1px);
    box-shadow: 0 4px 10px rgba(0, 0, 0, 0.15);
}

.btn-add-address-compact:active {
    transform: translateY(0);
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.1);
}

.btn-add-address-compact i {
    font-size: 0.8rem;
}
</style>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
