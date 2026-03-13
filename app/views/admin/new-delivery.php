<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::adminOrOperation();

$customerModel = new Customer();
$db = Database::getInstance();

// Müşterileri getir
$customers = $customerModel->getAll();

// İlçeleri getir
$districts = $db->fetchAll("SELECT * FROM districts ORDER BY name");

// Teslimat tipleri (Admin > Teslimat Tipleri'nden; tahmini süre ve ek ücret buradan yansır)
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

// Teslimat kategorileri ve araç türleri (varsa DB'den)
try {
    $deliveryCategories = $db->fetchAll("SELECT * FROM delivery_categories WHERE is_active = 1 ORDER BY sort_order");
    foreach ($deliveryCategories as &$c) {
        if (!empty($c['icon']) && strpos($c['icon'], ' ') === false) {
            $c['icon'] = 'fas ' . $c['icon'];
        }
    }
    unset($c);
} catch (Exception $e) {
    $deliveryCategories = [];
}
try {
    $vehicleTypes = $db->fetchAll("SELECT * FROM vehicle_types WHERE is_active = 1 ORDER BY sort_order");
    foreach ($vehicleTypes as &$v) {
        if (!empty($v['icon']) && strpos($v['icon'], ' ') === false) {
            $v['icon'] = 'fas ' . $v['icon'];
        }
        $v['max_weight'] = isset($v['max_weight']) ? (string) (int) $v['max_weight'] . 'kg' : '0kg';
    }
    unset($v);
} catch (Exception $e) {
    $vehicleTypes = [];
}

// Teslimat oluşturma
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        try {
            $deliveryModel = new Delivery();
            
            $customerId = intval($_POST['customer_id']);
            
            // Teslimat ücreti
            $deliveryFee = floatval($_POST['delivery_fee'] ?? 50.00);
            
            // Müşteri bilgilerini al (ödeme yöntemi kontrolü için)
            $selectedCustomer = $customerModel->findById($customerId);
            if (!$selectedCustomer) {
                throw new Exception('Müşteri bulunamadı');
            }
            
            // Ödeme yöntemi validasyonu
            $paymentMethod = $_POST['payment_method'] ?? 'transfer';
            $allowedMethods = ['transfer', 'card'];
            
            // Cari borç ve kredi bakiyesi sadece admin tarafından açılan kişiler için
            if (!empty($selectedCustomer['debt_enabled'])) {
                $allowedMethods[] = 'debt';
            }
            if (!empty($selectedCustomer['credit_enabled']) && $selectedCustomer['credit_balance'] > 0) {
                $allowedMethods[] = 'credit';
            }
            
            if (!in_array($paymentMethod, $allowedMethods)) {
                throw new Exception('Seçilen ödeme yöntemi kullanılamaz');
            }
            
            // Pul bakiyesi kontrolü
            if ($paymentMethod === 'credit' && $selectedCustomer['credit_balance'] < $deliveryFee) {
                throw new Exception('Pul bakiyesi yetersiz. Mevcut bakiye: ' . formatMoney($selectedCustomer['credit_balance']));
            }
            
            // Alım Bilgileri Validasyonu
            $pickupAddressManual = trim($_POST['pickup_address_manual'] ?? '');
            $pickupContactName = trim($_POST['pickup_contact_name'] ?? '');
            $pickupContactPhone = trim($_POST['pickup_contact_phone'] ?? '');
            $pickupDistrict = trim($_POST['pickup_district'] ?? '');
            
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
            
            // Teslimat Bilgileri Validasyonu
            $deliveryAddressManual = trim($_POST['delivery_address_manual'] ?? '');
            $deliveryContactName = trim($_POST['delivery_contact_name'] ?? '');
            $deliveryContactPhone = trim($_POST['delivery_contact_phone'] ?? '');
            $deliveryDistrict = trim($_POST['delivery_district'] ?? '');
            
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
            
            $deliveryData = [
                'customer_id' => $customerId,
                'pickup_address_manual' => $pickupAddressManual,
                'pickup_contact_name' => $pickupContactName,
                'pickup_contact_phone' => $pickupContactPhone,
                'pickup_district' => $pickupDistrict,
                'delivery_address_manual' => $deliveryAddressManual,
                'delivery_contact_name' => $deliveryContactName,
                'delivery_contact_phone' => $deliveryContactPhone,
                'delivery_district' => $deliveryDistrict,
                'delivery_fee' => $deliveryFee,
                'delivery_type_id' => !empty($_POST['delivery_type_id']) ? intval($_POST['delivery_type_id']) : null,
                'estimated_delivery_time' => $_POST['estimated_delivery_time'] ?? null,
                'payment_method' => $paymentMethod,
                'created_by' => $_SESSION['user_id']
            ];
            
            $deliveryId = $deliveryModel->create($deliveryData);
            
            setFlash('success', 'Teslimat oluşturuldu');
            redirect('admin/deliveries.php');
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
            <p>Müşteri adına teslimat talebi oluşturun</p>
        </div>
    </div>
</div>

<div class="new-delivery-form-container">
    <form method="POST" class="new-delivery-form" id="deliveryForm" onsubmit="return validateDeliveryForm()">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="delivery_fee" id="delivery_fee_input" value="0">
        
        <!-- Step 1: Müşteri Seçimi -->
        <div class="form-step-card">
            <div class="form-step-header">
                <div class="step-number">1</div>
                <div class="step-info">
                    <h3>Müşteri Seçimi</h3>
                    <p>Teslimat hangi müşteri için?</p>
                </div>
            </div>
            <div class="form-step-body">
                <div class="customer-search-wrapper">
                    <div class="search-input-container">
                        <i class="fas fa-search"></i>
                        <input type="text" class="customer-search-input" id="customerSearch" 
                               placeholder="Müşteri adı veya firma ara..." autocomplete="off">
                    </div>
                    <input type="hidden" name="customer_id" id="customer_id" required>
                </div>
                
                <div class="selected-customer-card" id="selectedCustomerCard" style="display: none;">
                    <div class="customer-card-icon">
                        <i class="fas fa-user-circle"></i>
                    </div>
                    <div class="customer-card-info">
                        <h4 id="selectedCustomerName"></h4>
                        <p id="selectedCustomerCompany"></p>
                    </div>
                    <button type="button" class="customer-card-change" onclick="clearCustomerSelection()">
                        <i class="fas fa-exchange-alt"></i> Değiştir
                    </button>
                </div>
                
                <div class="customer-list" id="customerList">
                    <?php foreach ($customers as $customer): ?>
                        <div class="customer-list-item" 
                             data-id="<?= $customer['id'] ?>"
                             data-name="<?= e($customer['full_name']) ?>"
                             data-company="<?= e($customer['company_name'] ?? '') ?>"
                             data-phone="<?= e($customer['phone'] ?? '') ?>"
                             data-debt-enabled="<?= $customer['debt_enabled'] ?? 0 ?>"
                             data-credit-enabled="<?= $customer['credit_enabled'] ?? 0 ?>"
                             data-credit-balance="<?= $customer['credit_balance'] ?? 0 ?>"
                             onclick="selectCustomer(this)">
                            <div class="customer-item-icon">
                                <i class="fas fa-<?= $customer['company_name'] ? 'building' : 'user' ?>"></i>
                            </div>
                            <div class="customer-item-info">
                                <strong><?= e($customer['full_name']) ?></strong>
                                <?php if ($customer['company_name']): ?>
                                    <span class="company-name"><?= e($customer['company_name']) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="customer-item-check">
                                <i class="fas fa-check-circle"></i>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        
        <?php if (!empty($deliveryCategories)): ?>
        <!-- Step 2: Teslimat Türü -->
        <div class="form-step-card">
            <div class="form-step-header">
                <div class="step-number">2</div>
                <div class="step-info">
                    <h3>Teslimat Türü</h3>
                    <p>Ne gönderilecek?</p>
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
                                   id="category_<?= $category['id'] ?>" <?= $index === 0 ? 'checked' : '' ?> class="d-none">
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
                
                <?php if (!empty($vehicleTypes)): ?>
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
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if (!empty($deliveryTypes)): ?>
        <!-- Step 3: Teslimat Tipi (Hız) -->
        <div class="form-step-card">
            <div class="form-step-header">
                <div class="step-number"><?= !empty($deliveryCategories) ? '3' : '2' ?></div>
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
        <?php endif; ?>
        
        <!-- Step 4: Alım Bilgileri -->
        <div class="form-step-card">
            <div class="form-step-header">
                <div class="step-number pickup-step">
                    <?php 
                    $stepNum = 2;
                    if (!empty($deliveryCategories)) $stepNum++;
                    if (!empty($deliveryTypes)) $stepNum++;
                    echo $stepNum;
                    ?>
                </div>
                <div class="step-info">
                    <h3>Alım Bilgileri</h3>
                    <p>Gönderi nereden alınacak?</p>
                </div>
            </div>
            <div class="form-step-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="pickup_contact_name" class="form-label">
                            <i class="fas fa-user text-primary"></i> Ad Soyad *
                        </label>
                        <input type="text" class="form-control form-control-lg" id="pickup_contact_name" 
                               name="pickup_contact_name" placeholder="İsim Soyisim" required>
                    </div>
                    <div class="col-md-6">
                        <label for="pickup_contact_phone" class="form-label">
                            <i class="fas fa-phone text-primary"></i> Telefon *
                        </label>
                        <input type="text" class="form-control form-control-lg" id="pickup_contact_phone" 
                               name="pickup_contact_phone" placeholder="05XX XXX XX XX" required>
                    </div>
                    <div class="col-12">
                        <label for="pickup_district" class="form-label">
                            <i class="fas fa-map-pin text-primary"></i> İlçe *
                        </label>
                        <select class="form-select form-select-lg" id="pickup_district" name="pickup_district" required>
                            <option value="">İlçe seçiniz...</option>
                            <?php foreach ($districts as $district): ?>
                                <option value="<?= e($district['name']) ?>"><?= e($district['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label for="pickup_address_manual" class="form-label">
                            <i class="fas fa-map-marker-alt text-primary"></i> Adres *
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
                <div class="step-number delivery-step">
                    <?php echo $stepNum + 1; ?>
                </div>
                <div class="step-info">
                    <h3>Teslimat Bilgileri</h3>
                    <p>Gönderi nereye teslim edilecek?</p>
                </div>
            </div>
            <div class="form-step-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="delivery_contact_name" class="form-label">
                            <i class="fas fa-user text-success"></i> Ad Soyad *
                        </label>
                        <input type="text" class="form-control form-control-lg" id="delivery_contact_name" 
                               name="delivery_contact_name" placeholder="İsim Soyisim" required>
                    </div>
                    <div class="col-md-6">
                        <label for="delivery_contact_phone" class="form-label">
                            <i class="fas fa-phone text-success"></i> Telefon *
                        </label>
                        <input type="text" class="form-control form-control-lg" id="delivery_contact_phone" 
                               name="delivery_contact_phone" placeholder="05XX XXX XX XX" required>
                    </div>
                    <div class="col-12">
                        <label for="delivery_district" class="form-label">
                            <i class="fas fa-map-pin text-success"></i> İlçe *
                        </label>
                        <select class="form-select form-select-lg" id="delivery_district" name="delivery_district" required onchange="updateFee()">
                            <option value="">İlçe seçiniz...</option>
                            <?php foreach ($districts as $district): ?>
                                <option value="<?= e($district['name']) ?>" 
                                        data-id="<?= $district['id'] ?>"
                                        data-fee="<?= $feeMap[$district['id']] ?? 0 ?>">
                                    <?= e($district['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="hidden" id="delivery_district_id" name="delivery_district_id">
                    </div>
                    <div class="col-12">
                        <label for="delivery_address_manual" class="form-label">
                            <i class="fas fa-home text-success"></i> Adres *
                        </label>
                        <textarea class="form-control" id="delivery_address_manual" name="delivery_address_manual" 
                                  rows="2" placeholder="Mahalle, sokak, bina no, daire no..." required></textarea>
                    </div>
                    <div class="col-12">
                        <label for="estimated_delivery_time" class="form-label">
                            <i class="fas fa-calendar-alt text-success"></i> Tahmini Teslimat Zamanı
                        </label>
                        <input type="datetime-local" class="form-control form-control-lg" 
                               id="estimated_delivery_time" name="estimated_delivery_time">
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Ödeme Yöntemi -->
        <div class="form-step-card" id="payment_method_section" style="display: none;">
            <div class="form-step-header">
                <div class="step-number"><?php 
                    $stepNum = 3;
                    if (!empty($deliveryCategories)) $stepNum++;
                    if (!empty($deliveryTypes)) $stepNum++;
                    echo $stepNum + 1;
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
                    
                    <div class="payment-method-card" data-method="debt" id="payment_debt_card" style="display: none;" onclick="selectPaymentMethod(this)">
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
                    
                    <div class="payment-method-card" data-method="credit" id="payment_credit_card" style="display: none;" onclick="selectPaymentMethod(this)">
                        <input type="radio" name="payment_method" value="credit" id="payment_credit" class="d-none">
                        <div class="payment-method-icon">
                            <i class="fas fa-wallet"></i>
                        </div>
                        <div class="payment-method-info">
                            <h4>Kredi Bakiyesi</h4>
                            <p id="credit_balance_text">Mevcut bakiye: 0,00 ₺</p>
                        </div>
                        <div class="payment-method-check">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Ücret Özeti ve Gönder -->
        <div class="form-step-card summary-card">
            <div class="form-step-header">
                <div class="step-number"><i class="fas fa-receipt"></i></div>
                <div class="step-info">
                    <h3>Ücret Özeti</h3>
                    <p>Teslimat ücreti detayları</p>
                </div>
            </div>
            <div class="form-step-body">
                <div class="fee-summary-new">
                    <div class="fee-item">
                        <div class="fee-item-label">
                            <i class="fas fa-map-marker-alt"></i>
                            <span>İlçe Teslimat Ücreti</span>
                        </div>
                        <div class="fee-item-value" id="district_fee_display">0,00 ₺</div>
                    </div>
                    <div class="fee-item extra-fee-item" id="extra_fee_row" style="display: none;">
                        <div class="fee-item-label">
                            <i class="fas fa-bolt"></i>
                            <span>Hızlı Teslimat Ek Ücreti</span>
                        </div>
                        <div class="fee-item-value text-warning" id="extra_fee_display">+0,00 ₺</div>
                    </div>
                    <div class="fee-item" id="kdv_row">
                        <div class="fee-item-label">
                            <i class="fas fa-receipt"></i>
                            <span>KDV (%20)</span>
                        </div>
                        <div class="fee-item-value" id="kdv_display">0,00 ₺</div>
                    </div>
                    <div class="fee-total">
                        <div class="fee-total-label">
                            <i class="fas fa-wallet"></i>
                            <span>Toplam Ücret (KDV Dahil)</span>
                        </div>
                        <div class="fee-total-value" id="delivery_fee_display">0,00 ₺</div>
                    </div>
                </div>
                
                <button type="submit" class="btn-submit-delivery">
                    <span class="btn-submit-icon">
                        <i class="fas fa-paper-plane"></i>
                    </span>
                    <span class="btn-submit-text">
                        <strong>Teslimat Oluştur</strong>
                        <small>Kuryeye atanmak üzere oluşturulacak</small>
                    </span>
                    <span class="btn-submit-arrow">
                        <i class="fas fa-arrow-right"></i>
                    </span>
                </button>
            </div>
        </div>
    </form>
</div>

<script>
// Müşteri arama ve seçim
const customerSearch = document.getElementById('customerSearch');
const customerList = document.getElementById('customerList');
const customerItems = customerList.querySelectorAll('.customer-list-item');

customerSearch.addEventListener('input', function() {
    const searchTerm = this.value.toLowerCase();
    
    customerItems.forEach(item => {
        const name = item.dataset.name.toLowerCase();
        const company = item.dataset.company.toLowerCase();
        
        if (name.includes(searchTerm) || company.includes(searchTerm)) {
            item.style.display = 'flex';
        } else {
            item.style.display = 'none';
        }
    });
});

function selectCustomer(element) {
    const id = element.dataset.id;
    const name = element.dataset.name;
    const company = element.dataset.company;
    const debtEnabled = parseInt(element.dataset.debtEnabled) === 1;
    const creditEnabled = parseInt(element.dataset.creditEnabled) === 1;
    const creditBalance = parseFloat(element.dataset.creditBalance) || 0;
    
    document.getElementById('customer_id').value = id;
    document.getElementById('selectedCustomerName').textContent = name;
    document.getElementById('selectedCustomerCompany').textContent = company || 'Bireysel Müşteri';
    
    // Tüm seçimleri kaldır
    customerItems.forEach(item => item.classList.remove('selected'));
    element.classList.add('selected');
    
    // Seçili müşteri kartını göster, listeyi gizle
    document.getElementById('selectedCustomerCard').style.display = 'flex';
    customerSearch.style.display = 'none';
    customerList.style.display = 'none';
    
    // Ödeme yöntemlerini güncelle
    updatePaymentMethods(debtEnabled, creditEnabled, creditBalance);
}

function updatePaymentMethods(debtEnabled, creditEnabled, creditBalance) {
    const paymentSection = document.getElementById('payment_method_section');
    const debtCard = document.getElementById('payment_debt_card');
    const creditCard = document.getElementById('payment_credit_card');
    
    // Ödeme yöntemi bölümünü göster
    paymentSection.style.display = 'block';
    
    // Cari borç kartını göster/gizle
    if (debtEnabled) {
        debtCard.style.display = 'flex';
    } else {
        debtCard.style.display = 'none';
        if (document.getElementById('payment_debt').checked) {
            document.getElementById('payment_transfer').checked = true;
            document.querySelector('.payment-method-card[data-method="transfer"]').classList.add('selected');
            document.querySelector('.payment-method-card[data-method="debt"]').classList.remove('selected');
        }
    }
    
    // Pul bakiyesi kartını göster/gizle
    if (creditEnabled && creditBalance > 0) {
        creditCard.style.display = 'flex';
        document.getElementById('credit_balance_text').textContent = 'Mevcut bakiye: ' + creditBalance.toFixed(2).replace('.', ',') + ' ₺';
    } else {
        creditCard.style.display = 'none';
        if (document.getElementById('payment_credit').checked) {
            document.getElementById('payment_transfer').checked = true;
            document.querySelector('.payment-method-card[data-method="transfer"]').classList.add('selected');
            document.querySelector('.payment-method-card[data-method="credit"]').classList.remove('selected');
        }
    }
}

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
        const creditCard = document.getElementById('payment_credit_card');
        if (creditCard && creditCard.style.display !== 'none') {
            const balanceText = document.getElementById('credit_balance_text').textContent;
            const balanceMatch = balanceText.match(/([\d.,]+)/);
            if (balanceMatch) {
                const creditBalance = parseFloat(balanceMatch[1].replace(',', '.').replace('.', ''));
                if (creditBalance < totalFee) {
                    alert('Pul bakiyesi yetersiz. Mevcut bakiye: ' + creditBalance.toFixed(2).replace('.', ',') + ' ₺');
                    // Transfer'e geri dön
                    const transferCard = document.querySelector('.payment-method-card[data-method="transfer"]');
                    if (transferCard) {
                        selectPaymentMethod(transferCard);
                    }
                }
            }
        }
    }
}

function clearCustomerSelection() {
    document.getElementById('customer_id').value = '';
    customerItems.forEach(item => item.classList.remove('selected'));
    
    document.getElementById('selectedCustomerCard').style.display = 'none';
    customerSearch.style.display = 'block';
    customerSearch.value = '';
    customerList.style.display = 'block';
    customerItems.forEach(item => item.style.display = 'flex');
    
    // Ödeme yöntemi bölümünü gizle
    document.getElementById('payment_method_section').style.display = 'none';
    
    // Ödeme yöntemini varsayılana döndür
    document.getElementById('payment_transfer').checked = true;
    document.querySelectorAll('.payment-method-card').forEach(card => {
        card.classList.remove('selected');
    });
    document.querySelector('.payment-method-card[data-method="transfer"]').classList.add('selected');
}

// Ücret hesaplamaları
let currentDistrictFee = 0;
let currentExtraFee = 0;

function updateFee() {
    const select = document.getElementById('delivery_district');
    const option = select.options[select.selectedIndex];
    if (option.value) {
        currentDistrictFee = parseFloat(option.dataset.fee) || 0;
        document.getElementById('delivery_district_id').value = option.dataset.id;
    } else {
        currentDistrictFee = 0;
        document.getElementById('delivery_district_id').value = '';
    }
    calculateTotalFee();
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
function validateDeliveryForm() {
    // Delivery fee'i ayarla
    setDeliveryFee();
    
    // Müşteri seçimi kontrolü
    const customerId = document.getElementById('customer_id').value;
    if (!customerId || customerId === '') {
        alert('Lütfen müşteri seçiniz.');
        document.getElementById('customer_id').focus();
        return false;
    }
    
    // Alım Bilgileri Validasyonu
    const pickupName = document.getElementById('pickup_contact_name').value.trim();
    const pickupPhone = document.getElementById('pickup_contact_phone').value.trim();
    const pickupAddress = document.getElementById('pickup_address_manual').value.trim();
    const pickupDistrict = document.getElementById('pickup_district').value;
    
    if (!pickupName) {
        alert('Lütfen alım için iletişim adını giriniz.');
        document.getElementById('pickup_contact_name').focus();
        return false;
    }
    if (!pickupPhone) {
        alert('Lütfen alım için iletişim telefonunu giriniz.');
        document.getElementById('pickup_contact_phone').focus();
        return false;
    }
    if (!pickupDistrict) {
        alert('Lütfen alım ilçesini seçiniz.');
        document.getElementById('pickup_district').focus();
        return false;
    }
    if (!pickupAddress) {
        alert('Lütfen alım adresini giriniz.');
        document.getElementById('pickup_address_manual').focus();
        return false;
    }
    
    // Teslimat Bilgileri Validasyonu
    const deliveryName = document.getElementById('delivery_contact_name').value.trim();
    const deliveryPhone = document.getElementById('delivery_contact_phone').value.trim();
    const deliveryAddress = document.getElementById('delivery_address_manual').value.trim();
    const deliveryDistrict = document.getElementById('delivery_district').value;
    
    if (!deliveryName) {
        alert('Lütfen teslimat için iletişim adını giriniz.');
        document.getElementById('delivery_contact_name').focus();
        return false;
    }
    if (!deliveryPhone) {
        alert('Lütfen teslimat için iletişim telefonunu giriniz.');
        document.getElementById('delivery_contact_phone').focus();
        return false;
    }
    if (!deliveryDistrict) {
        alert('Lütfen teslimat ilçesini seçiniz.');
        document.getElementById('delivery_district').focus();
        return false;
    }
    if (!deliveryAddress) {
        alert('Lütfen teslimat adresini giriniz.');
        document.getElementById('delivery_address_manual').focus();
        return false;
    }
    
    return true;
}

// Teslimat kategorisi seçimi
function selectDeliveryCategory(element) {
    document.querySelectorAll('#category-selection .category-card-new').forEach(opt => {
        opt.classList.remove('selected');
    });
    
    element.classList.add('selected');
    element.querySelector('input[type="radio"]').checked = true;
    
    const slug = element.dataset.slug;
    const weightSection = document.getElementById('weight-section');
    const vehicleSection = document.getElementById('vehicle-section');
    const weightInput = document.getElementById('package_weight');
    
    if (slug === 'document') {
        if (weightSection) weightSection.style.display = 'none';
        if (vehicleSection) vehicleSection.style.display = 'none';
        if (weightInput) {
            weightInput.value = '';
            weightInput.removeAttribute('required');
        }
        
        const motorcycleOption = document.querySelector('.vehicle-card-new[data-slug="motorcycle"]');
        if (motorcycleOption) selectVehicleAuto(motorcycleOption);
        
    } else if (slug === 'package') {
        if (weightSection) weightSection.style.display = 'block';
        if (vehicleSection) vehicleSection.style.display = 'block';
        if (weightInput) weightInput.setAttribute('required', 'required');
        
        enableAllVehicles();
        
        if (weightInput && weightInput.value) {
            checkWeightAndUpdateVehicle();
        }
    }
}

function selectVehicleType(element) {
    if (element.classList.contains('disabled')) return;
    
    document.querySelectorAll('#vehicle-selection .vehicle-card-new').forEach(opt => {
        opt.classList.remove('selected');
    });
    
    element.classList.add('selected');
    element.querySelector('input[type="radio"]').checked = true;
}

function selectVehicleAuto(element) {
    document.querySelectorAll('#vehicle-selection .vehicle-card-new').forEach(opt => {
        opt.classList.remove('selected');
    });
    
    element.classList.add('selected');
    element.querySelector('input[type="radio"]').checked = true;
}

function enableAllVehicles() {
    document.querySelectorAll('.vehicle-card-new').forEach(opt => {
        opt.classList.remove('disabled');
    });
    const hint = document.getElementById('weight-hint');
    if (hint) {
        hint.innerHTML = '<i class="fas fa-info-circle"></i> <span>Ağırlığa göre araç türü otomatik belirlenecektir</span>';
        hint.className = 'weight-hint-new';
    }
}

let wasAbove20kg = false;

function checkWeightAndUpdateVehicle() {
    const weightInput = document.getElementById('package_weight');
    if (!weightInput) return;
    
    const weight = parseFloat(weightInput.value) || 0;
    const motorcycleOption = document.querySelector('.vehicle-card-new[data-slug="motorcycle"]');
    const carOption = document.querySelector('.vehicle-card-new[data-slug="car"]');
    const weightHint = document.getElementById('weight-hint');
    
    if (weight > 20) {
        if (motorcycleOption) motorcycleOption.classList.add('disabled');
        if (carOption) selectVehicleAuto(carOption);
        if (weightHint) {
            weightHint.innerHTML = '<i class="fas fa-exclamation-triangle"></i> <span>20kg üzeri yükler için araba ile teslimat zorunludur</span>';
            weightHint.className = 'weight-hint-new warning';
        }
        wasAbove20kg = true;
    } else if (weight > 0) {
        enableAllVehicles();
        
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
        wasAbove20kg = false;
    }
}

// Ağırlık input listener
document.addEventListener('DOMContentLoaded', function() {
    const weightInput = document.getElementById('package_weight');
    if (weightInput) {
        weightInput.addEventListener('input', checkWeightAndUpdateVehicle);
    }
});
</script>

<style>
/* Admin Müşteri Seçimi Stilleri */
.customer-search-wrapper {
    margin-bottom: 15px;
}

.search-input-container {
    position: relative;
}

.search-input-container i {
    position: absolute;
    left: 15px;
    top: 50%;
    transform: translateY(-50%);
    color: #6c757d;
}

.customer-search-input {
    width: 100%;
    padding: 15px 15px 15px 45px;
    border: 2px solid #e9ecef;
    border-radius: 12px;
    font-size: 16px;
    transition: all 0.3s ease;
}

.customer-search-input:focus {
    outline: none;
    border-color: var(--primary-color, #1a1a1a);
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

.selected-customer-card {
    display: flex;
    align-items: center;
    padding: 15px 20px;
    background: linear-gradient(135deg, #1a1a1a15 0%, #1a1a1a15 100%);
    border: 2px solid var(--primary-color, #1a1a1a);
    border-radius: 12px;
    margin-bottom: 15px;
}

.customer-card-icon {
    width: 50px;
    height: 50px;
    background: var(--primary-color, #1a1a1a);
    color: white;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    margin-right: 15px;
}

.customer-card-info {
    flex: 1;
}

.customer-card-info h4 {
    margin: 0 0 5px 0;
    font-size: 16px;
    font-weight: 600;
}

.customer-card-info p {
    margin: 0;
    color: #6c757d;
    font-size: 14px;
}

.customer-card-change {
    padding: 8px 15px;
    background: white;
    border: 1px solid #dee2e6;
    border-radius: 8px;
    font-size: 13px;
    cursor: pointer;
    transition: all 0.2s ease;
}

.customer-card-change:hover {
    background: #f8f9fa;
    border-color: var(--primary-color, #1a1a1a);
    color: var(--primary-color, #1a1a1a);
}

.customer-list {
    max-height: 300px;
    overflow-y: auto;
    border: 1px solid #e9ecef;
    border-radius: 12px;
}

.customer-list-item {
    display: flex;
    align-items: center;
    padding: 12px 15px;
    cursor: pointer;
    transition: all 0.2s ease;
    border-bottom: 1px solid #f1f3f4;
}

.customer-list-item:last-child {
    border-bottom: none;
}

.customer-list-item:hover {
    background: #f8f9fa;
}

.customer-list-item.selected {
    background: linear-gradient(135deg, #1a1a1a10 0%, #1a1a1a10 100%);
}

.customer-item-icon {
    width: 40px;
    height: 40px;
    background: #e9ecef;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 12px;
    color: #6c757d;
}

.customer-list-item.selected .customer-item-icon {
    background: var(--primary-color, #1a1a1a);
    color: white;
}

.customer-item-info {
    flex: 1;
}

.customer-item-info strong {
    display: block;
    font-size: 14px;
}

.customer-item-info .company-name {
    display: block;
    font-size: 12px;
    color: #6c757d;
}

.customer-item-check {
    opacity: 0;
    color: var(--primary-color, #1a1a1a);
    font-size: 18px;
}

.customer-list-item.selected .customer-item-check {
    opacity: 1;
}

/* Ödeme Yöntemi Seçimi Stilleri */
.payment-method-selection {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 15px;
    margin-top: 20px;
}

.payment-method-card {
    position: relative;
    padding: 20px;
    border: 2px solid #e9ecef;
    border-radius: 12px;
    cursor: pointer;
    transition: all 0.3s ease;
    background: #ffffff;
    display: flex;
    align-items: center;
    gap: 15px;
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
    width: 50px;
    height: 50px;
    background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
    color: #ffffff;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    flex-shrink: 0;
}

.payment-method-card.selected .payment-method-icon {
    background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
}

.payment-method-info {
    flex: 1;
}

.payment-method-info h4 {
    margin: 0 0 5px 0;
    font-size: 16px;
    font-weight: 600;
    color: #1a1a1a;
}

.payment-method-info p {
    margin: 0;
    font-size: 13px;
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
</style>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
