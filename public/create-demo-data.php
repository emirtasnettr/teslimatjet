<?php
/**
 * Demo Veri Oluşturma Script'i
 * 20 Müşteri, 20 Kurye, 50 Teslimat
 */
require_once dirname(__DIR__) . '/config/config.php';

// Güvenlik kontrolü
if (!isset($_GET['confirm']) || $_GET['confirm'] !== 'yes') {
    die("Bu scripti çalıştırmak için: create-demo-data.php?confirm=yes");
}

$db = Database::getInstance();
$messages = [];

// Türkçe isimler
$firstNames = ['Ahmet', 'Mehmet', 'Mustafa', 'Ali', 'Hüseyin', 'Hasan', 'İbrahim', 'Osman', 'Yusuf', 'Murat',
               'Ayşe', 'Fatma', 'Emine', 'Hatice', 'Zeynep', 'Elif', 'Merve', 'Esra', 'Seda', 'Büşra'];
$lastNames = ['Yılmaz', 'Kaya', 'Demir', 'Çelik', 'Şahin', 'Yıldız', 'Yıldırım', 'Öztürk', 'Aydın', 'Özdemir',
              'Arslan', 'Doğan', 'Kılıç', 'Aslan', 'Çetin', 'Kara', 'Koç', 'Kurt', 'Özkan', 'Şimşek'];

$companyTypes = ['Restoran', 'Kafe', 'Pastane', 'Market', 'Eczane', 'Kargo', 'E-Ticaret', 'Çiçekçi', 'Kırtasiye', 'Mobilya'];
$companyNames = ['Lezzet', 'Mutlu', 'Güneş', 'Yıldız', 'Mavi', 'Yeşil', 'Altın', 'Gümüş', 'Deniz', 'Dağ'];

$streets = ['Atatürk Cad.', 'Cumhuriyet Cad.', 'İstiklal Cad.', 'Bağdat Cad.', 'Barbaros Blv.', 
            'Halaskargazi Cad.', 'Büyükdere Cad.', 'Nispetiye Cad.', 'Bağlarbaşı Cad.', 'Moda Cad.'];

$vehicleTypes = ['Motosiklet', 'Bisiklet', 'Elektrikli Scooter', 'Araç'];
$bankNames = ['Ziraat Bankası', 'İş Bankası', 'Garanti BBVA', 'Yapı Kredi', 'Akbank', 'QNB Finansbank', 'Halkbank', 'Vakıfbank'];

$registrationTypes = ['individual', 'corporate', 'sole_proprietorship', 'limited'];

try {
    // İlçeleri al
    $districts = $db->fetchAll("SELECT * FROM districts WHERE is_active = 1");
    if (empty($districts)) {
        $districts = $db->fetchAll("SELECT * FROM districts LIMIT 20");
    }
    
    if (empty($districts)) {
        die("Hata: districts tablosunda veri yok. Önce schema.sql'i import edin.");
    }
    
    $messages[] = "OK " . count($districts) . " aktif ilçe bulundu";
    
    // ========================================
    // 20 MÜŞTERİ OLUŞTUR
    // ========================================
    $customerIds = [];
    $customerUserIds = [];
    
    for ($i = 1; $i <= 20; $i++) {
        $firstName = $firstNames[array_rand($firstNames)];
        $lastName = $lastNames[array_rand($lastNames)];
        $fullName = $firstName . ' ' . $lastName;
        $email = 'musteri' . $i . '@demo.com';
        $phone = '053' . rand(10000000, 99999999);
        $password = password_hash('demo123', PASSWORD_DEFAULT);
        
        // Kullanıcı oluştur
        $userId = $db->insert(
            "INSERT INTO users (email, password, role, full_name, phone, is_active) VALUES (?, ?, 'customer', ?, ?, 1)",
            [$email, $password, $fullName, $phone]
        );
        $customerUserIds[] = $userId;
        
        // Müşteri detayı oluştur
        $regType = $registrationTypes[array_rand($registrationTypes)];
        $companyName = null;
        $taxOffice = null;
        $taxNumber = null;
        
        if ($regType !== 'individual') {
            $companyName = $companyNames[array_rand($companyNames)] . ' ' . $companyTypes[array_rand($companyTypes)];
            $taxOffice = $districts[array_rand($districts)]['name'] . ' VD';
            $taxNumber = rand(1000000000, 9999999999);
        }
        
        $creditEnabled = rand(0, 1);
        $creditBalance = $creditEnabled ? rand(100, 5000) : 0;
        
        $customerId = $db->insert(
            "INSERT INTO customers (user_id, registration_type, company_name, tax_office, tax_number, credit_enabled, credit_balance) 
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$userId, $regType, $companyName, $taxOffice, $taxNumber, $creditEnabled, $creditBalance]
        );
        $customerIds[] = $customerId;
        
        // Her müşteriye 1-3 adres ekle
        $addressCount = rand(1, 3);
        for ($j = 1; $j <= $addressCount; $j++) {
            $district = $districts[array_rand($districts)];
            $addressTitle = ($j == 1) ? 'Merkez' : ($j == 2 ? 'Şube' : 'Depo');
            $street = $streets[array_rand($streets)];
            $buildingNo = rand(1, 200);
            $addressLine = $street . ' No:' . $buildingNo;
            
            $isDefault = ($j == 1) ? 1 : 0;
            
            $db->insert(
                "INSERT INTO customer_addresses (customer_id, title, address_line1, district, city, contact_name, contact_phone, is_default) 
                 VALUES (?, ?, ?, ?, 'İstanbul', ?, ?, ?)",
                [$customerId, $addressTitle, $addressLine, $district['name'], $fullName, $phone, $isDefault]
            );
        }
    }
    $messages[] = "OK 20 müşteri oluşturuldu (şifre: demo123)";
    
    // ========================================
    // 20 KURYE OLUŞTUR
    // ========================================
    $courierIds = [];
    
    for ($i = 1; $i <= 20; $i++) {
        $firstName = $firstNames[array_rand($firstNames)];
        $lastName = $lastNames[array_rand($lastNames)];
        $fullName = $firstName . ' ' . $lastName;
        $email = 'kurye' . $i . '@demo.com';
        $phone = '054' . rand(10000000, 99999999);
        $password = password_hash('demo123', PASSWORD_DEFAULT);
        
        // Kullanıcı oluştur
        $userId = $db->insert(
            "INSERT INTO users (email, password, role, full_name, phone, is_active) VALUES (?, ?, 'courier', ?, ?, 1)",
            [$email, $password, $fullName, $phone]
        );
        
        // Kurye detayı oluştur
        $vehicleType = $vehicleTypes[array_rand($vehicleTypes)];
        $identityNumber = rand(10000000000, 99999999999);
        $licensePlate = chr(rand(65, 90)) . chr(rand(65, 90)) . ' ' . rand(100, 999) . ' ' . chr(rand(65, 90)) . chr(rand(65, 90));
        $totalEarnings = rand(0, 10000);
        $pendingBalance = rand(0, 2000);
        
        $courierId = $db->insert(
            "INSERT INTO couriers (user_id, identity_number, vehicle_type, license_plate, is_active, total_earnings, pending_balance) 
             VALUES (?, ?, ?, ?, 1, ?, ?)",
            [$userId, $identityNumber, $vehicleType, $licensePlate, $totalEarnings, $pendingBalance]
        );
        $courierIds[] = $courierId;
        
        // Her kuryeye 1 banka hesabı ekle
        $bankName = $bankNames[array_rand($bankNames)];
        $iban = 'TR' . rand(10, 99) . ' ' . rand(1000, 9999) . ' ' . rand(1000, 9999) . ' ' . rand(1000, 9999) . ' ' . rand(1000, 9999) . ' ' . rand(1000, 9999);
        
        $db->insert(
            "INSERT INTO courier_bank_accounts (courier_id, bank_name, iban, account_holder, is_default) VALUES (?, ?, ?, ?, 1)",
            [$courierId, $bankName, $iban, $fullName]
        );
    }
    $messages[] = "OK 20 kurye oluşturuldu (şifre: demo123)";
    
    // ========================================
    // 50 TESLİMAT OLUŞTUR
    // ========================================
    $statuses = ['planned', 'assigned', 'on_way_pickup', 'on_way_delivery', 'delivered', 'cancelled'];
    $statusWeights = [
        'planned' => 8,
        'assigned' => 7,
        'on_way_pickup' => 6,
        'on_way_delivery' => 8,
        'delivered' => 15,
        'cancelled' => 6
    ];
    
    // Ağırlıklı status dizisi oluştur
    $weightedStatuses = [];
    foreach ($statusWeights as $status => $weight) {
        for ($w = 0; $w < $weight; $w++) {
            $weightedStatuses[] = $status;
        }
    }
    
    // Admin user ID'yi al
    $admin = $db->fetchOne("SELECT id FROM users WHERE role = 'admin' LIMIT 1");
    $adminId = $admin ? $admin['id'] : $customerUserIds[0];
    
    // Teslimat ücretlerini al
    $fees = $db->fetchAll("SELECT district_id, fee_amount FROM delivery_fees");
    $feeMap = [];
    foreach ($fees as $fee) {
        $feeMap[$fee['district_id']] = $fee['fee_amount'];
    }
    $defaultFee = 75; // Varsayılan ücret
    
    for ($i = 1; $i <= 50; $i++) {
        $customerId = $customerIds[array_rand($customerIds)];
        $status = $weightedStatuses[array_rand($weightedStatuses)];
        
        // Müşteri adreslerini al
        $addresses = $db->fetchAll("SELECT * FROM customer_addresses WHERE customer_id = ?", [$customerId]);
        $pickupAddress = !empty($addresses) ? $addresses[array_rand($addresses)] : null;
        
        // Teslimat adresi (farklı ilçe)
        $deliveryDistrict = $districts[array_rand($districts)];
        $deliveryStreet = $streets[array_rand($streets)] . ' No:' . rand(1, 200);
        $deliveryContactName = $firstNames[array_rand($firstNames)] . ' ' . $lastNames[array_rand($lastNames)];
        $deliveryContactPhone = '055' . rand(10000000, 99999999);
        
        // Ücret hesapla
        $deliveryFee = $feeMap[$deliveryDistrict['id']] ?? $defaultFee;
        $courierEarnings = $deliveryFee * 0.7; // %70 kurye payı
        
        // Kurye ata (sadece belirli durumlar için)
        $courierId = null;
        if (in_array($status, ['assigned', 'on_way_pickup', 'on_way_delivery', 'delivered'])) {
            $courierId = $courierIds[array_rand($courierIds)];
        }
        
        // Tarihler
        $daysAgo = rand(0, 30);
        $createdAt = date('Y-m-d H:i:s', strtotime("-{$daysAgo} days"));
        $estimatedTime = date('Y-m-d H:i:s', strtotime($createdAt . ' +2 hours'));
        $actualTime = null;
        
        if ($status === 'delivered') {
            $actualTime = date('Y-m-d H:i:s', strtotime($createdAt . ' +' . rand(30, 180) . ' minutes'));
        }
        
        // Notlar
        $notes = null;
        if (rand(0, 1)) {
            $noteOptions = [
                'Kapıda ödeme alınacak',
                'Zile basmayın, arayın',
                'Kırılacak ürün, dikkatli taşıyın',
                'Acil teslimat',
                'Müşteri telefonla aranacak',
                'Fatura isteniyor',
                '2. kata çıkılacak',
                'İş yeri teslimatı'
            ];
            $notes = $noteOptions[array_rand($noteOptions)];
        }
        
        $pickupAddressId = $pickupAddress ? $pickupAddress['id'] : null;
        $pickupContactName = $pickupAddress ? $pickupAddress['contact_name'] : $deliveryContactName;
        $pickupContactPhone = $pickupAddress ? $pickupAddress['contact_phone'] : $deliveryContactPhone;
        
        // Alım ilçesi - rastgele seç
        $pickupDistrict = $districts[array_rand($districts)]['name'];
        
        $deliveryId = $db->insert(
            "INSERT INTO deliveries (
                customer_id, courier_id, pickup_address_id, pickup_contact_name, pickup_contact_phone, pickup_district,
                delivery_address_manual, delivery_contact_name, delivery_contact_phone, delivery_district,
                status, estimated_delivery_time, actual_delivery_time, delivery_fee, courier_earnings,
                notes, created_by, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $customerId, $courierId, $pickupAddressId, $pickupContactName, $pickupContactPhone, $pickupDistrict,
                $deliveryStreet, $deliveryContactName, $deliveryContactPhone, $deliveryDistrict['name'],
                $status, $estimatedTime, $actualTime, $deliveryFee, $courierEarnings,
                $notes, $adminId, $createdAt
            ]
        );
        
        // Durum geçmişi ekle
        $db->insert(
            "INSERT INTO delivery_status_history (delivery_id, status, updated_by, created_at) VALUES (?, ?, ?, ?)",
            [$deliveryId, 'planned', $adminId, $createdAt]
        );
        
        // Eğer teslim edildiyse kurye kazancı ekle
        if ($status === 'delivered' && $courierId) {
            $db->insert(
                "INSERT INTO courier_earnings (courier_id, delivery_id, amount, status, created_at) VALUES (?, ?, ?, 'pending', ?)",
                [$courierId, $deliveryId, $courierEarnings, $actualTime]
            );
        }
    }
    $messages[] = "OK 50 teslimat oluşturuldu";
    
    // ========================================
    // ÖZET
    // ========================================
    $totalCustomers = $db->fetchOne("SELECT COUNT(*) as count FROM customers")['count'];
    $totalCouriers = $db->fetchOne("SELECT COUNT(*) as count FROM couriers")['count'];
    $totalDeliveries = $db->fetchOne("SELECT COUNT(*) as count FROM deliveries")['count'];
    
    $messages[] = "";
    $messages[] = "=== ÖZET ===";
    $messages[] = "Toplam Müşteri: " . $totalCustomers;
    $messages[] = "Toplam Kurye: " . $totalCouriers;
    $messages[] = "Toplam Teslimat: " . $totalDeliveries;
    $messages[] = "";
    $messages[] = "=== GİRİŞ BİLGİLERİ ===";
    $messages[] = "Müşteriler: musteri1@demo.com - musteri20@demo.com (şifre: demo123)";
    $messages[] = "Kuryeler: kurye1@demo.com - kurye20@demo.com (şifre: demo123)";
    
} catch (Exception $e) {
    $messages[] = "HATA: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demo Veri Oluştur</title>
    <style>
        body { 
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; 
            padding: 40px; 
            background: linear-gradient(135deg, #1a1a1a 0%, #1a1a1a 100%);
            min-height: 100vh;
        }
        .container { 
            max-width: 700px; 
            margin: 0 auto; 
            background: white; 
            padding: 40px; 
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }
        h1 { 
            color: #333; 
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        h1::before {
            content: '';
            font-size: 40px;
        }
        .message { 
            padding: 12px 16px; 
            margin: 8px 0; 
            border-radius: 8px;
            font-size: 15px;
        }
        .success { 
            background: #d4edda; 
            color: #155724;
            border-left: 4px solid #28a745;
        }
        .error { 
            background: #f8d7da; 
            color: #721c24;
            border-left: 4px solid #dc3545;
        }
        .info { 
            background: #e7f3ff; 
            color: #004085;
            border-left: 4px solid #007bff;
        }
        .summary {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 12px;
            margin-top: 20px;
        }
        a.btn { 
            display: inline-block; 
            margin-top: 25px; 
            padding: 14px 28px; 
            background: linear-gradient(135deg, #1a1a1a 0%, #1a1a1a 100%);
            color: white; 
            text-decoration: none; 
            border-radius: 8px;
            font-weight: 600;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        a.btn:hover { 
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }
        .warning {
            background: #fff3cd;
            border: 1px solid #ffc107;
            padding: 15px;
            border-radius: 8px;
            margin-top: 20px;
            color: #856404;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Demo Veri Oluşturma</h1>
        
        <?php foreach ($messages as $msg): ?>
            <?php if (empty($msg)): ?>
                <br>
            <?php elseif (strpos($msg, '===') !== false): ?>
                <h3 style="margin-top: 20px; color: #333;"><?= str_replace('===', '', $msg) ?></h3>
            <?php else: ?>
                <div class="message <?= strpos($msg, 'OK ') === 0 ? 'success' : (strpos($msg, 'HATA:') !== false ? 'error' : 'info') ?>">
                    <?= htmlspecialchars($msg) ?>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
        
        <div class="warning">
            <strong>Güvenlik:</strong> İşlem tamamlandıktan sonra bu dosyayı sunucudan silin!
        </div>
        
        <a href="login.php" class="btn">Giriş Sayfasına Git</a>
        <a href="admin/" class="btn" style="margin-left: 10px;">Admin Panele Git</a>
    </div>
</body>
</html>
