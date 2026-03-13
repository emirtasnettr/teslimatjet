<?php
/**
 * Test Verileri Oluşturma Script
 * Güzel bir şekilde içerik doldurur: 5-6 müşteri, 3-4 kurye, 20-25 teslimat
 * Kullanım: fill-test-data.php?confirm=yes
 */

require_once dirname(__DIR__) . '/config/config.php';

if (!isset($_GET['confirm']) || $_GET['confirm'] !== 'yes') {
    die('
    <html>
    <head><title>Test Verileri Oluşturma</title></head>
    <body style="font-family: Arial, sans-serif; padding: 40px; background: #f5f5f5;">
        <div style="max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">
            <h2 style="color: #1a1a1a;">Test Verileri Oluştur</h2>
            <p>Bu script aşağıdaki test verilerini oluşturacak:</p>
            <ul>
                <li><strong>5-6 Müşteri</strong> (farklı kayıt tipleri ile)</li>
                <li><strong>3-4 Kurye</strong> (farklı araç tipleri ile)</li>
                <li><strong>20-25 Teslimat</strong> (çeşitli durumlarda)</li>
                <li>Müşteri adresleri ve kurye banka hesapları</li>
            </ul>
            <p style="color: #856404; background: #fff3cd; padding: 15px; border-radius: 8px;">
                <strong>Not:</strong> Mevcut veriler silinmeyecek, sadece yeni veriler eklenecek.
            </p>
            <a href="?confirm=yes" style="display: inline-block; background: #1a1a1a; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; margin-top: 10px;">Test Verilerini Oluştur</a>
        </div>
    </body>
    </html>
    ');
}

$db = Database::getInstance();
$pdo = $db->getConnection();
$results = [];

// Türkçe isimler
$firstNames = ['Ahmet', 'Mehmet', 'Ali', 'Mustafa', 'Hasan', 'Ayşe', 'Fatma', 'Zeynep', 'Elif', 'Merve'];
$lastNames = ['Yılmaz', 'Kaya', 'Demir', 'Çelik', 'Şahin', 'Yıldız', 'Öztürk', 'Aydın', 'Arslan', 'Doğan'];

$companyTypes = ['Restoran', 'Kafe', 'Market', 'Eczane', 'Kargo', 'E-Ticaret', 'Çiçekçi', 'Kırtasiye'];
$companyNames = ['Lezzet', 'Mutlu', 'Güneş', 'Yıldız', 'Mavi', 'Yeşil'];

$streets = ['Atatürk Cad.', 'Cumhuriyet Cad.', 'İstiklal Cad.', 'Bağdat Cad.', 'Barbaros Bulvarı', 'Halaskargazi Cad.'];
$vehicleTypes = ['motorcycle', 'car', 'bicycle'];
$bankNames = ['Ziraat Bankası', 'İş Bankası', 'Garanti BBVA', 'Yapı Kredi'];

$registrationTypes = ['individual', 'corporate', 'sole_proprietorship'];

try {
    // Eksik kolonları kontrol et ve ekle
    $pdo = $db->getConnection();
    
    // deliveries.pickup_district kolonu
    $columns = $pdo->query("SHOW COLUMNS FROM deliveries LIKE 'pickup_district'")->fetchAll();
    if (empty($columns)) {
        $pdo->exec("ALTER TABLE deliveries ADD COLUMN `pickup_district` varchar(100) DEFAULT NULL AFTER `pickup_contact_phone`");
        $results[] = "OK deliveries.pickup_district kolonu eklendi";
    }
    
    // delivery_types.base_price kolonu
    $columns = $pdo->query("SHOW COLUMNS FROM delivery_types LIKE 'base_price'")->fetchAll();
    if (empty($columns)) {
        $pdo->exec("ALTER TABLE delivery_types ADD COLUMN `base_price` decimal(10,2) DEFAULT 0.00 AFTER `estimated_minutes`");
        $results[] = "OK delivery_types.base_price kolonu eklendi";
    }
    
    // delivery_types.extra_fee kolonu
    $columns = $pdo->query("SHOW COLUMNS FROM delivery_types LIKE 'extra_fee'")->fetchAll();
    if (empty($columns)) {
        $pdo->exec("ALTER TABLE delivery_types ADD COLUMN `extra_fee` decimal(10,2) DEFAULT 0.00 AFTER `base_price`");
        $results[] = "OK delivery_types.extra_fee kolonu eklendi";
    }
    
    // İlçeleri al
    $districts = $db->fetchAll("SELECT * FROM districts WHERE is_active = 1 ORDER BY name");
    if (empty($districts)) {
        $districts = $db->fetchAll("SELECT * FROM districts ORDER BY name LIMIT 20");
    }
    
    if (empty($districts)) {
        die("Hata: districts tablosunda veri yok!");
    }
    
    $results[] = "OK " . count($districts) . " ilçe bulundu";
    
    // İlçe ücretlerini al
    $fees = $db->fetchAll("SELECT district_id, fee_amount FROM delivery_fees");
    $feeMap = [];
    foreach ($fees as $fee) {
        $feeMap[$fee['district_id']] = $fee['fee_amount'];
    }
    
    // ========================================
    // 5-6 MÜŞTERİ OLUŞTUR
    // ========================================
    $customerIds = [];
    $customerUserIds = [];
    $customerCount = 6;
    
    for ($i = 1; $i <= $customerCount; $i++) {
        $firstName = $firstNames[array_rand($firstNames)];
        $lastName = $lastNames[array_rand($lastNames)];
        $fullName = $firstName . ' ' . $lastName;
        $email = 'test.musteri' . $i . '@pointkurye.com';
        $phone = '5' . rand(30, 59) . rand(100, 999) . rand(1000, 9999);
        $password = password_hash('123456', PASSWORD_DEFAULT);
        
        // Mevcut kullanıcıyı kontrol et
        $existingUser = $db->fetchOne("SELECT id FROM users WHERE email = ?", [$email]);
        
        if ($existingUser) {
            // Mevcut kullanıcıyı güncelle
            $db->execute(
                "UPDATE users SET password = ?, full_name = ?, phone = ?, is_active = 1 WHERE email = ?",
                [$password, $fullName, $phone, $email]
            );
            $userId = $existingUser['id'];
            $results[] = "Güncellendi: $email";
        } else {
            // Yeni kullanıcı oluştur
            $userId = $db->insert(
                "INSERT INTO users (email, password, role, full_name, phone, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, 1, NOW())",
                [$email, $password, $fullName, $phone]
            );
            $results[] = "Oluşturuldu: $email";
        }
        $customerUserIds[] = $userId;
        
        // Müşteri detayı
        $regType = $registrationTypes[array_rand($registrationTypes)];
        $companyName = null;
        $taxOffice = null;
        $taxNumber = null;
        
        if ($regType !== 'individual') {
            $companyName = $companyNames[array_rand($companyNames)] . ' ' . $companyTypes[array_rand($companyTypes)];
            $taxOffice = $districts[array_rand($districts)]['name'] . ' VD';
            $taxNumber = rand(1000000000, 9999999999);
        }
        
        // Müşteri kaydını kontrol et
        $existingCustomer = $db->fetchOne("SELECT id FROM customers WHERE user_id = ?", [$userId]);
        
        if ($existingCustomer) {
            $customerId = $existingCustomer['id'];
            // Müşteri bilgilerini güncelle
            $db->execute(
                "UPDATE customers SET registration_type = ?, company_name = ?, tax_office = ?, tax_number = ?, authorized_person = ?, authorized_phone = ?, authorized_email = ? WHERE id = ?",
                [$regType, $companyName, $taxOffice, $taxNumber, $fullName, $phone, $email, $customerId]
            );
        } else {
            $customerId = $db->insert(
                "INSERT INTO customers (user_id, registration_type, company_name, tax_office, tax_number, authorized_person, authorized_phone, authorized_email, credit_enabled, credit_balance, created_at) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 0, NOW())",
                [$userId, $regType, $companyName, $taxOffice, $taxNumber, $fullName, $phone, $email]
            );
        }
        $customerIds[] = $customerId;
        
        // Müşteriye 1-2 adres ekle
        $addressCount = rand(1, 2);
        for ($j = 1; $j <= $addressCount; $j++) {
            $district = $districts[array_rand($districts)];
            $addressTitle = ($j == 1) ? 'Merkez' : 'Şube';
            $street = $streets[array_rand($streets)];
            $buildingNo = rand(1, 200);
            $addressLine = $street . ' No:' . $buildingNo;
            
            $db->insert(
                "INSERT INTO customer_addresses (customer_id, title, address_line1, district, city, contact_name, contact_phone, is_default, created_at) 
                 VALUES (?, ?, ?, ?, 'İstanbul', ?, ?, ?, NOW())",
                [$customerId, $addressTitle, $addressLine, $district['name'], $fullName, $phone, ($j == 1) ? 1 : 0]
            );
        }
    }
    
    $results[] = "OK $customerCount müşteri oluşturuldu";
    
    // ========================================
    // 3-4 KURYE OLUŞTUR
    // ========================================
    $courierIds = [];
    $courierUserIds = [];
    $courierCount = 4;
    
    for ($i = 1; $i <= $courierCount; $i++) {
        $firstName = $firstNames[array_rand($firstNames)];
        $lastName = $lastNames[array_rand($lastNames)];
        $fullName = $firstName . ' ' . $lastName;
        $email = 'test.kurye' . $i . '@pointkurye.com';
        $phone = '5' . rand(30, 59) . rand(100, 999) . rand(1000, 9999);
        $password = password_hash('123456', PASSWORD_DEFAULT);
        
        // Mevcut kullanıcıyı kontrol et
        $existingUser = $db->fetchOne("SELECT id FROM users WHERE email = ?", [$email]);
        
        if ($existingUser) {
            // Mevcut kullanıcıyı güncelle
            $db->execute(
                "UPDATE users SET password = ?, full_name = ?, phone = ?, is_active = 1 WHERE email = ?",
                [$password, $fullName, $phone, $email]
            );
            $userId = $existingUser['id'];
        } else {
            // Yeni kullanıcı oluştur
            $userId = $db->insert(
                "INSERT INTO users (email, password, role, full_name, phone, is_active, created_at) VALUES (?, ?, 'courier', ?, ?, 1, NOW())",
                [$email, $password, $fullName, $phone]
            );
        }
        $courierUserIds[] = $userId;
        
        // Kurye profili kontrol et
        $existingCourier = $db->fetchOne("SELECT id FROM couriers WHERE user_id = ?", [$userId]);
        
        if ($existingCourier) {
            $courierId = $existingCourier['id'];
            $vehicleType = $vehicleTypes[array_rand($vehicleTypes)];
            $licensePlate = '34' . chr(65 + rand(0, 25)) . chr(65 + rand(0, 25)) . rand(100, 999);
            $db->execute(
                "UPDATE couriers SET vehicle_type = ?, license_plate = ?, is_active = 1 WHERE id = ?",
                [$vehicleType, $licensePlate, $courierId]
            );
        } else {
            $vehicleType = $vehicleTypes[array_rand($vehicleTypes)];
            $licensePlate = '34' . chr(65 + rand(0, 25)) . chr(65 + rand(0, 25)) . rand(100, 999);
            $courierId = $db->insert(
                "INSERT INTO couriers (user_id, vehicle_type, license_plate, is_active, total_earnings, pending_balance, created_at) 
                 VALUES (?, ?, ?, 1, 0, 0, NOW())",
                [$userId, $vehicleType, $licensePlate]
            );
        }
        $courierIds[] = $courierId;
        
        // Kurye banka hesabı kontrol et
        $existingBank = $db->fetchOne("SELECT id FROM courier_bank_accounts WHERE courier_id = ? AND is_default = 1", [$courierId]);
        
        if (!$existingBank) {
            $bankName = $bankNames[array_rand($bankNames)];
            $iban = 'TR' . rand(10, 99) . '000' . rand(100000000000000000, 999999999999999999);
            $accountHolder = strtoupper(str_replace(' ', '', $fullName));
            
            $db->insert(
                "INSERT INTO courier_bank_accounts (courier_id, bank_name, iban, account_holder, is_default, created_at) 
                 VALUES (?, ?, ?, ?, 1, NOW())",
                [$courierId, $bankName, $iban, $accountHolder]
            );
        }
    }
    
    $results[] = "OK $courierCount kurye oluşturuldu";
    
    // ========================================
    // 20-25 TESLİMAT OLUŞTUR
    // ========================================
    $deliveryCount = rand(20, 25);
    $statuses = ['planned', 'assigned', 'on_way_pickup', 'on_way_delivery', 'delivered', 'delivered', 'delivered']; // delivered daha fazla
    $deliveryTypes = $db->fetchAll("SELECT * FROM delivery_types WHERE is_active = 1 ORDER BY sort_order");
    
    for ($i = 1; $i <= $deliveryCount; $i++) {
        $customerId = $customerIds[array_rand($customerIds)];
        $customer = $db->fetchOne("SELECT * FROM customers WHERE id = ?", [$customerId]);
        
        // Teslimat adresleri
        $pickupDistrict = $districts[array_rand($districts)];
        $deliveryDistrict = $districts[array_rand($districts)];
        
        $pickupStreet = $streets[array_rand($streets)];
        $deliveryStreet = $streets[array_rand($streets)];
        $pickupAddress = $pickupStreet . ' No:' . rand(1, 200);
        $deliveryAddress = $deliveryStreet . ' No:' . rand(1, 200);
        
        $pickupContact = $firstNames[array_rand($firstNames)] . ' ' . $lastNames[array_rand($lastNames)];
        $deliveryContact = $firstNames[array_rand($firstNames)] . ' ' . $lastNames[array_rand($lastNames)];
        $pickupPhone = '5' . rand(30, 59) . rand(100, 999) . rand(1000, 9999);
        $deliveryPhone = '5' . rand(30, 59) . rand(100, 999) . rand(1000, 9999);
        
        // Ücret hesapla
        $baseFee = $feeMap[$deliveryDistrict['id']] ?? 50.00;
        
        // Delivery type seç (mutlaka bir tane olmalı)
        if (empty($deliveryTypes)) {
            // Eğer delivery_types boşsa, varsayılan bir tane oluştur
            $defaultTypeId = $db->insert(
                "INSERT INTO delivery_types (name, slug, icon, color, estimated_minutes, base_price, extra_fee, is_active, sort_order, created_at) 
                 VALUES ('Standart Teslimat', 'standard', 'fa-box', '#1a1a1a', 180, 0, 0, 1, 1, NOW())"
            );
            $deliveryType = ['id' => $defaultTypeId, 'extra_fee' => 0];
            $results[] = "OK Varsayılan teslimat tipi oluşturuldu";
        } else {
            $deliveryType = $deliveryTypes[array_rand($deliveryTypes)];
        }
        
        $extraFee = $deliveryType['extra_fee'] ?? 0;
        $deliveryFee = $baseFee + $extraFee;
        
        // Durum
        $status = $statuses[array_rand($statuses)];
        $courierId = null;
        $courierEarnings = null;
        $estimatedTime = null;
        $actualTime = null;
        
        if (in_array($status, ['assigned', 'on_way_pickup', 'on_way_delivery', 'delivered'])) {
            $courierId = $courierIds[array_rand($courierIds)];
            $courierEarnings = $deliveryFee * 0.7;
            
            if ($status === 'delivered') {
                $hoursAgo = rand(1, 72);
                $actualTime = date('Y-m-d H:i:s', strtotime("-$hoursAgo hours"));
                $estimatedTime = date('Y-m-d H:i:s', strtotime("-$hoursAgo hours -30 minutes"));
            } else {
                $hoursFromNow = rand(1, 6);
                $estimatedTime = date('Y-m-d H:i:s', strtotime("+$hoursFromNow hours"));
            }
        } else {
            $hoursFromNow = rand(1, 24);
            $estimatedTime = date('Y-m-d H:i:s', strtotime("+$hoursFromNow hours"));
        }
        
        $deliveryTypeId = $deliveryType['id'];
        
        $deliveryId = $db->insert(
            "INSERT INTO deliveries 
             (customer_id, courier_id, delivery_type_id, pickup_address_manual, pickup_contact_name, pickup_contact_phone, pickup_district,
              delivery_address_manual, delivery_contact_name, delivery_contact_phone, delivery_district,
              status, delivery_fee, courier_earnings, estimated_delivery_time, actual_delivery_time, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $customerId, $courierId, $deliveryTypeId, $pickupAddress, $pickupContact, $pickupPhone, $pickupDistrict['name'],
                $deliveryAddress, $deliveryContact, $deliveryPhone, $deliveryDistrict['name'],
                $status, $deliveryFee, $courierEarnings, $estimatedTime, $actualTime, $customer['user_id']
            ]
        );
        
        // Kurye kazancı kaydı (assigned ve sonrası için)
        if ($courierId && $courierEarnings) {
            $earningsStatus = ($status === 'delivered') ? 'paid' : 'pending';
            $db->insert(
                "INSERT INTO courier_earnings (courier_id, delivery_id, amount, status, created_at) 
                 VALUES (?, ?, ?, ?, NOW())",
                [$courierId, $deliveryId, $courierEarnings, $earningsStatus]
            );
        }
        
        // Kurye toplam kazanç güncelle
        if ($courierId && $status === 'delivered') {
            $db->execute(
                "UPDATE couriers SET total_earnings = total_earnings + ? WHERE id = ?",
                [$courierEarnings, $courierId]
            );
        } elseif ($courierId) {
            $db->execute(
                "UPDATE couriers SET pending_balance = pending_balance + ? WHERE id = ?",
                [$courierEarnings, $courierId]
            );
        }
    }
    
    $results[] = "OK $deliveryCount teslimat oluşturuldu";
    
    $success = true;
    
} catch (Exception $e) {
    $results[] = "Hata: " . $e->getMessage();
    $success = false;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Verileri Oluşturuldu</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #1a1a1a; min-height: 100vh; padding: 40px 20px; margin: 0; }
        .container { max-width: 600px; margin: 0 auto; background: white; padding: 40px; border-radius: 16px; box-shadow: 0 20px 60px rgba(0,0,0,0.3); }
        h1 { color: #1a1a1a; margin-bottom: 24px; font-size: 22px; }
        .result-item { padding: 10px 14px; margin: 6px 0; background: #f8fafc; border-radius: 8px; font-size: 14px; }
        .btn { display: inline-block; background: #1a1a1a; color: white; padding: 14px 28px; text-decoration: none; border-radius: 8px; margin-top: 20px; font-weight: 600; }
        .btn:hover { opacity: 0.9; }
        .btn-secondary { background: #6c757d; margin-left: 10px; }
    </style>
</head>
<body>
    <div class="container">
        <h1><?= $success ? 'Test Verileri Oluşturuldu!' : 'Hata Oluştu' ?></h1>
        <?php foreach ($results as $r): ?>
            <div class="result-item"><?= htmlspecialchars($r) ?></div>
        <?php endforeach; ?>
        <?php if ($success): ?>
        <div style="margin-top: 30px;">
            <a href="dashboard.php" class="btn">Dashboard'a Git</a>
            <a href="admin/deliveries.php" class="btn btn-secondary">Teslimatları Gör</a>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>
