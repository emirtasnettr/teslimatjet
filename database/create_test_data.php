<?php
/**
 * Test Verisi Oluşturma Scripti
 * 20 müşteri, adresler ve teslimatlar oluşturur
 */

require_once dirname(__DIR__) . '/config/config.php';

$db = Database::getInstance();

// İstanbul ilçeleri
$districts = [
    'Kadıköy', 'Beşiktaş', 'Şişli', 'Beyoğlu', 'Üsküdar', 'Bakırköy', 'Kartal', 
    'Maltepe', 'Pendik', 'Tuzla', 'Sarıyer', 'Kağıthane', 'Ataşehir', 'Ümraniye',
    'Zeytinburnu', 'Fatih', 'Eminönü', 'Beykoz', 'Çekmeköy', 'Sancaktepe',
    'Sultanbeyli', 'Arnavutköy', 'Başakşehir', 'Büyükçekmece', 'Silivri',
    'Avcılar', 'Güngören', 'Bahçelievler', 'Küçükçekmece', 'Gaziosmanpaşa'
];

// İsimler
$firstNames = [
    'Ahmet', 'Mehmet', 'Ali', 'Mustafa', 'Hasan', 'Hüseyin', 'İbrahim', 'İsmail',
    'Fatma', 'Ayşe', 'Hatice', 'Zeynep', 'Emine', 'Elif', 'Merve', 'Selin',
    'Can', 'Burak', 'Emre', 'Kerem', 'Deniz', 'Ege', 'Arda', 'Kaan', 'Berk'
];

$lastNames = [
    'Yılmaz', 'Kaya', 'Demir', 'Şahin', 'Çelik', 'Yıldız', 'Yıldırım', 'Öztürk',
    'Aydın', 'Özdemir', 'Arslan', 'Doğan', 'Kılıç', 'Aslan', 'Çetin', 'Kara',
    'Koç', 'Kurt', 'Özkan', 'Şimşek', 'Polat', 'Özkan', 'Ateş', 'Bulut', 'Güneş'
];

// Şirket isimleri
$companyNames = [
    'Teknoloji A.Ş.', 'İnşaat Ltd.', 'Ticaret A.Ş.', 'Gıda San.', 'Lojistik Ltd.',
    'Mobilya A.Ş.', 'Tekstil Ltd.', 'Otomotiv San.', 'Elektronik A.Ş.', 'Medya Ltd.',
    'Eğitim A.Ş.', 'Sağlık Ltd.', 'Turizm San.', 'Güvenlik A.Ş.', 'Danışmanlık Ltd.'
];

// Adres örnekleri
$addressTemplates = [
    ['title' => 'Ev', 'line1' => 'Mahalle Sokak', 'line2' => 'No: {num} Daire: {apt}'],
    ['title' => 'İş Yeri', 'line1' => 'İş Merkezi', 'line2' => 'Kat: {floor} No: {num}'],
    ['title' => 'Depo', 'line1' => 'Sanayi Sitesi', 'line2' => 'Blok: {block} No: {num}'],
    ['title' => 'Şube', 'line1' => 'Ticaret Merkezi', 'line2' => 'Kat: {floor} Daire: {apt}']
];

// Teslimat durumları
$statuses = ['pending', 'planned', 'assigned', 'on_way_pickup', 'on_way_delivery', 'delivered'];

// Teslimat kategorileri
$deliveryCategories = [1 => 'Evrak', 2 => 'Paket'];

try {
    echo "Test verisi oluşturuluyor...\n\n";
    
    // Delivery types kontrolü
    $deliveryTypes = $db->fetchAll("SELECT * FROM delivery_types ORDER BY sort_order LIMIT 10");
    if (empty($deliveryTypes)) {
        echo "UYARI: delivery_types tablosu boş. Varsayılan teslimat tipleri kullanılacak.\n";
        $deliveryTypes = [
            ['id' => null, 'name' => 'Standart', 'extra_fee' => 0],
            ['id' => null, 'name' => 'Hızlı', 'extra_fee' => 25],
            ['id' => null, 'name' => 'Acil', 'extra_fee' => 50]
        ];
    }
    
    // Districts kontrolü
    $existingDistricts = $db->fetchAll("SELECT id, name FROM districts");
    $districtMap = [];
    foreach ($existingDistricts as $d) {
        $districtMap[$d['name']] = $d['id'];
    }
    
    // Eksik ilçeleri ekle
    foreach ($districts as $districtName) {
        if (!isset($districtMap[$districtName])) {
            try {
                $districtId = $db->insert(
                    "INSERT INTO districts (name) VALUES (?)",
                    [$districtName]
                );
                $districtMap[$districtName] = $districtId;
                echo "✓ İlçe eklendi: {$districtName}\n";
            } catch (Exception $e) {
                // İlçe zaten varsa devam et
            }
        }
    }
    
    $userModel = new User();
    $customerModel = new Customer();
    $courierModel = new Courier();
    $deliveryModel = new Delivery();
    
    $createdCustomers = [];
    $createdAddresses = [];
    $createdCouriers = [];
    
    // Kurye isimleri
    $courierFirstNames = [
        'Murat', 'Serkan', 'Emre', 'Burak', 'Can', 'Kerem', 'Deniz', 'Ege', 'Arda', 'Kaan',
        'Okan', 'Tolga', 'Cem', 'Berk', 'Onur', 'Barış', 'Alper', 'Furkan', 'Yusuf', 'Mert'
    ];
    
    $courierLastNames = [
        'Yılmaz', 'Kaya', 'Demir', 'Şahin', 'Çelik', 'Yıldız', 'Öztürk', 'Aydın', 'Arslan', 'Doğan',
        'Kılıç', 'Aslan', 'Çetin', 'Kara', 'Koç', 'Kurt', 'Özkan', 'Şimşek', 'Polat', 'Bulut'
    ];
    
    // Araç tipleri
    $vehicleTypes = ['Motosiklet', 'Araba', 'Bisiklet'];
    
    // Banka isimleri
    $bankNames = [
        'Ziraat Bankası', 'İş Bankası', 'Garanti BBVA', 'Akbank', 'Yapı Kredi',
        'Halkbank', 'Vakıfbank', 'QNB Finansbank', 'Denizbank', 'TEB'
    ];
    
    // Kurye oluştur (10-15 adet)
    $numCouriers = rand(10, 15);
    $timestamp = time();
    echo "\n" . str_repeat('=', 50) . "\n";
    echo "Kuryeler oluşturuluyor...\n";
    echo str_repeat('=', 50) . "\n\n";
    
    for ($i = 1; $i <= $numCouriers; $i++) {
        $courierFirstName = $courierFirstNames[array_rand($courierFirstNames)];
        $courierLastName = $courierLastNames[array_rand($courierLastNames)];
        $courierFullName = $courierFirstName . ' ' . $courierLastName;
        $courierEmail = 'kurye' . $timestamp . '_' . $i . '_' . strtolower($courierFirstName) . '@test.com';
        $courierPhone = '5' . rand(10, 99) . ' ' . rand(100, 999) . ' ' . rand(10, 99) . ' ' . rand(10, 99);
        
        // Kullanıcı oluştur
        $courierUserId = $userModel->create([
            'email' => $courierEmail,
            'password' => password_hash('123456', PASSWORD_DEFAULT),
            'role' => 'courier',
            'full_name' => $courierFullName,
            'phone' => $courierPhone
        ]);
        
        // Kurye bilgileri
        $vehicleType = $vehicleTypes[array_rand($vehicleTypes)];
        $identityNumber = rand(10000000000, 99999999999); // 11 haneli TC
        $licensePlate = '34' . chr(65 + rand(0, 25)) . chr(65 + rand(0, 25)) . ' ' . rand(100, 999) . ' ' . rand(10, 99);
        
        // Kurye kaydı oluştur
        $courierId = $courierModel->create($courierUserId, [
            'identity_number' => (string)$identityNumber,
            'vehicle_type' => $vehicleType,
            'license_plate' => $licensePlate
        ]);
        
        // Bazı kuryelere banka hesabı ekle (%70 ihtimal)
        if (rand(1, 10) <= 7) {
            $bankName = $bankNames[array_rand($bankNames)];
            $iban = 'TR' . rand(10, 99) . ' ' . str_pad(rand(0, 9999), 4, '0', STR_PAD_LEFT) . ' ' . 
                    str_pad(rand(0, 9999), 4, '0', STR_PAD_LEFT) . ' ' . 
                    str_pad(rand(0, 9999), 4, '0', STR_PAD_LEFT) . ' ' . 
                    str_pad(rand(0, 9999), 4, '0', STR_PAD_LEFT) . ' ' . 
                    str_pad(rand(0, 99), 2, '0', STR_PAD_LEFT);
            
            $courierModel->addBankAccount($courierId, [
                'bank_name' => $bankName,
                'iban' => $iban,
                'account_holder' => $courierFullName,
                'is_default' => true
            ]);
        }
        
        // Rastgele kazanç ve bakiye ekle
        $totalEarnings = rand(500, 5000);
        $pendingBalance = rand(0, (int)($totalEarnings * 0.3));
        
        $db->execute(
            "UPDATE couriers SET total_earnings = ?, pending_balance = ? WHERE id = ?",
            [$totalEarnings, $pendingBalance, $courierId]
        );
        
        $createdCouriers[] = [
            'id' => $courierId,
            'user_id' => $courierUserId,
            'name' => $courierFullName,
            'email' => $courierEmail,
            'vehicle_type' => $vehicleType
        ];
        
        echo "✓ Kurye oluşturuldu: {$courierFullName} ({$vehicleType}) - {$licensePlate}\n";
    }
    
    echo "\n";
    
    // 20 müşteri oluştur
    $timestamp = time();
    for ($i = 1; $i <= 20; $i++) {
        $firstName = $firstNames[array_rand($firstNames)];
        $lastName = $lastNames[array_rand($lastNames)];
        $fullName = $firstName . ' ' . $lastName;
        $email = 'test' . $timestamp . '_' . $i . '_' . strtolower($firstName) . '@test.com';
        $phone = '5' . rand(10, 99) . ' ' . rand(100, 999) . ' ' . rand(10, 99) . ' ' . rand(10, 99);
        
        // Kullanıcı oluştur
        $userId = $userModel->create([
            'email' => $email,
            'password' => password_hash('123456', PASSWORD_DEFAULT),
            'role' => 'customer',
            'full_name' => $fullName,
            'phone' => $phone
        ]);
        
        // Müşteri tipi belirle
        $registrationTypes = ['individual', 'corporate', 'sole_proprietorship'];
        $registrationType = $registrationTypes[array_rand($registrationTypes)];
        
        $customerData = ['registration_type' => $registrationType];
        
        // Şirket bilgileri ekle
        if ($registrationType !== 'individual') {
            $customerData['company_name'] = $lastName . ' ' . $companyNames[array_rand($companyNames)];
            $customerData['tax_office'] = 'Kadıköy Vergi Dairesi';
            $customerData['tax_number'] = rand(1000000000, 9999999999);
            $customerData['authorized_person'] = $fullName;
            $customerData['authorized_phone'] = $phone;
            $customerData['authorized_email'] = $email;
        }
        
        // Müşteri kaydı oluştur
        $customerId = $customerModel->create($userId, $customerData);
        $createdCustomers[] = [
            'id' => $customerId,
            'user_id' => $userId,
            'name' => $fullName,
            'email' => $email
        ];
        
        echo "✓ Müşteri oluşturuldu: {$fullName} ({$email})\n";
        
        // Her müşteriye 2-4 adres ekle
        $numAddresses = rand(2, 4);
        $customerAddresses = [];
        
        for ($j = 1; $j <= $numAddresses; $j++) {
            $template = $addressTemplates[array_rand($addressTemplates)];
            $districtName = $districts[array_rand($districts)];
            $districtId = $districtMap[$districtName] ?? null;
            
            $addressLine1 = str_replace(
                ['{num}', '{apt}', '{floor}', '{block}'],
                [rand(1, 200), rand(1, 20), rand(1, 10), chr(65 + rand(0, 5))],
                $template['line1']
            );
            
            $addressLine2 = str_replace(
                ['{num}', '{apt}', '{floor}', '{block}'],
                [rand(1, 200), rand(1, 20), rand(1, 10), chr(65 + rand(0, 5))],
                $template['line2']
            );
            
            $contactName = $fullName;
            $contactPhone = $phone;
            
            $addressId = $db->insert(
                "INSERT INTO customer_addresses 
                (customer_id, title, address_line1, address_line2, district, city, 
                 contact_name, contact_phone, is_default) 
                VALUES (?, ?, ?, ?, ?, 'İstanbul', ?, ?, ?)",
                [
                    $customerId,
                    $template['title'] . ($j > 1 ? ' ' . $j : ''),
                    $addressLine1,
                    $addressLine2,
                    $districtName,
                    $contactName,
                    $contactPhone,
                    $j === 1 ? 1 : 0
                ]
            );
            
            $customerAddresses[] = [
                'id' => $addressId,
                'district' => $districtName,
                'address_line1' => $addressLine1,
                'address_line2' => $addressLine2,
                'contact_name' => $contactName,
                'contact_phone' => $contactPhone
            ];
            
            echo "  → Adres eklendi: {$template['title']} - {$districtName}\n";
        }
        
        $createdAddresses[$customerId] = $customerAddresses;
        
        // Her müşteri için 1-3 teslimat oluştur
        $numDeliveries = rand(1, 3);
        
        for ($k = 1; $k <= $numDeliveries; $k++) {
            // Alış ve varış adresleri seç
            $pickupAddress = $customerAddresses[array_rand($customerAddresses)];
            $deliveryAddress = $customerAddresses[array_rand($customerAddresses)];
            
            // Farklı durumlar
            $status = $statuses[array_rand($statuses)];
            
            // Teslimat tipi seç
            $deliveryType = $deliveryTypes[array_rand($deliveryTypes)];
            $deliveryTypeId = $deliveryType['id'] ?? null;
            
            // Teslimat kategorisi
            $deliveryCategoryId = array_rand($deliveryCategories) + 1;
            
            // Ücret hesapla (ilçe bazlı + teslimat tipi ek ücreti)
            $baseFee = rand(30, 150);
            $extraFee = $deliveryType['extra_fee'] ?? 0;
            $deliveryFee = $baseFee + $extraFee;
            
            // Kurye kazancı (%70)
            $courierEarnings = $status !== 'pending' && $status !== 'planned' ? round($deliveryFee * 0.7, 2) : null;
            
            // Tarih hesapla
            $createdAt = date('Y-m-d H:i:s', strtotime('-' . rand(0, 30) . ' days'));
            $estimatedTime = null;
            $actualTime = null;
            
            if (in_array($status, ['on_way_delivery', 'delivered'])) {
                $estimatedTime = date('Y-m-d H:i:s', strtotime($createdAt . ' +' . rand(30, 120) . ' minutes'));
            }
            
            if ($status === 'delivered') {
                $actualTime = date('Y-m-d H:i:s', strtotime($estimatedTime . ' +' . rand(-10, 20) . ' minutes'));
            }
            
            // Ödeme yöntemi (ENUM değerleri: transfer, card, debt, credit)
            $paymentMethods = ['transfer', 'card', 'debt', 'credit'];
            $paymentMethod = $paymentMethods[array_rand($paymentMethods)];
            
            // Teslimat oluştur
            $deliveryData = [
                'customer_id' => $customerId,
                'pickup_address_id' => $pickupAddress['id'],
                'pickup_address_manual' => null,
                'pickup_contact_name' => $pickupAddress['contact_name'],
                'pickup_contact_phone' => $pickupAddress['contact_phone'],
                'pickup_district' => $pickupAddress['district'],
                'delivery_address_id' => $deliveryAddress['id'],
                'delivery_address_manual' => null,
                'delivery_contact_name' => $deliveryAddress['contact_name'],
                'delivery_contact_phone' => $deliveryAddress['contact_phone'],
                'delivery_district' => $deliveryAddress['district'],
                'status' => $status,
                'delivery_fee' => $deliveryFee,
                'courier_earnings' => $courierEarnings,
                'delivery_type_id' => $deliveryTypeId,
                'delivery_category_id' => $deliveryCategoryId,
                'payment_method' => $paymentMethod,
                'estimated_delivery_time' => $estimatedTime,
                'actual_delivery_time' => $actualTime,
                'created_by' => $userId,
                'notes' => rand(0, 1) ? 'Test teslimat notu ' . rand(1, 100) : null
            ];
            
            // Delivery model kullanarak oluştur
            // Önce kolonları kontrol et
            $columns = "customer_id, pickup_address_id, pickup_address_manual, 
                 pickup_contact_name, pickup_contact_phone, pickup_district,
                 delivery_address_id, delivery_address_manual,
                 delivery_contact_name, delivery_contact_phone, delivery_district,
                 status, delivery_fee, courier_earnings, delivery_type_id, 
                 estimated_delivery_time, actual_delivery_time, notes, created_by, created_at";
            
            $values = "?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?";
            $params = [
                $deliveryData['customer_id'],
                $deliveryData['pickup_address_id'],
                $deliveryData['pickup_address_manual'],
                $deliveryData['pickup_contact_name'],
                $deliveryData['pickup_contact_phone'],
                $deliveryData['pickup_district'],
                $deliveryData['delivery_address_id'],
                $deliveryData['delivery_address_manual'],
                $deliveryData['delivery_contact_name'],
                $deliveryData['delivery_contact_phone'],
                $deliveryData['delivery_district'],
                $deliveryData['status'],
                $deliveryData['delivery_fee'],
                $deliveryData['courier_earnings'],
                $deliveryData['delivery_type_id'],
                $deliveryData['estimated_delivery_time'],
                $deliveryData['actual_delivery_time'],
                $deliveryData['notes'],
                $deliveryData['created_by'],
                $createdAt
            ];
            
            // payment_method ve delivery_category_id kolonları varsa ekle
            try {
                $checkPayment = $db->fetchOne("SHOW COLUMNS FROM deliveries LIKE 'payment_method'");
                if ($checkPayment) {
                    $columns .= ", payment_method";
                    $values .= ", ?";
                    $params[] = $deliveryData['payment_method'];
                }
            } catch (Exception $e) {
                // Kolon yoksa devam et
            }
            
            try {
                $checkCategory = $db->fetchOne("SHOW COLUMNS FROM deliveries LIKE 'delivery_category_id'");
                if ($checkCategory) {
                    $columns .= ", delivery_category_id";
                    $values .= ", ?";
                    $params[] = $deliveryData['delivery_category_id'];
                }
            } catch (Exception $e) {
                // Kolon yoksa devam et
            }
            
            $deliveryId = $db->insert(
                "INSERT INTO deliveries ({$columns}) VALUES ({$values})",
                $params
            );
            
            // Durum geçmişi ekle
            if ($deliveryId) {
                $db->insert(
                    "INSERT INTO delivery_status_history (delivery_id, status, updated_by, notes, created_at) 
                    VALUES (?, ?, ?, ?, ?)",
                    [$deliveryId, $status, $userId, 'Test verisi', $createdAt]
                );
            }
            
            echo "  → Teslimat oluşturuldu: {$pickupAddress['district']} → {$deliveryAddress['district']} ({$status})\n";
        }
        
        echo "\n";
    }
    
    // Özet
    $totalCustomers = count($createdCustomers);
    $totalAddresses = array_sum(array_map('count', $createdAddresses));
    $totalDeliveries = $db->fetchOne("SELECT COUNT(*) as count FROM deliveries WHERE created_by IN (" . implode(',', array_column($createdCustomers, 'user_id')) . ")")['count'];
    
    // Özet
    $totalCouriers = count($createdCouriers);
    
    // Tamamlanmış teslimatlar oluştur (100 adet)
    echo "\n" . str_repeat('=', 50) . "\n";
    echo "Tamamlanmış teslimatlar oluşturuluyor...\n";
    echo str_repeat('=', 50) . "\n\n";
    
    $completedDeliveries = 0;
    
    // Mevcut müşteriler ve adresleri kullan
    $allCustomers = $db->fetchAll(
        "SELECT c.id as customer_id, c.user_id, u.full_name as customer_name
         FROM customers c
         JOIN users u ON c.user_id = u.id"
    );
    
    // Müşterilerin adreslerini önceden al
    $customersWithAddresses = [];
    foreach ($allCustomers as $customer) {
        $addresses = $db->fetchAll(
            "SELECT * FROM customer_addresses WHERE customer_id = ?",
            [$customer['customer_id']]
        );
        if (!empty($addresses)) {
            $customersWithAddresses[] = [
                'customer' => $customer,
                'addresses' => $addresses
            ];
        }
    }
    
    // Mevcut kuryeleri al
    $allCouriers = $db->fetchAll(
        "SELECT id FROM couriers WHERE is_active = 1"
    );
    
    if (empty($allCouriers)) {
        echo "UYARI: Aktif kurye bulunamadı. Tamamlanmış teslimatlar için kurye gerekli.\n";
    } elseif (empty($customersWithAddresses)) {
        echo "UYARI: Adresi olan müşteri bulunamadı.\n";
    } else {
        $attempts = 0;
        $maxAttempts = 200; // 100 teslimat için maksimum deneme
        
        while ($completedDeliveries < 100 && $attempts < $maxAttempts) {
            $attempts++;
            
            // Rastgele müşteri seç
            $customerData = $customersWithAddresses[array_rand($customersWithAddresses)];
            $customer = $customerData['customer'];
            $customerAddresses = $customerData['addresses'];
            
            // Alış ve varış adresleri seç
            $pickupAddress = $customerAddresses[array_rand($customerAddresses)];
            $deliveryAddress = $customerAddresses[array_rand($customerAddresses)];
            
            // Rastgele kurye seç
            $courier = $allCouriers[array_rand($allCouriers)];
            
            // Teslimat tipi seç
            $deliveryType = $deliveryTypes[array_rand($deliveryTypes)];
            $deliveryTypeId = $deliveryType['id'] ?? null;
            
            // Teslimat kategorisi
            $deliveryCategoryId = array_rand($deliveryCategories) + 1;
            
            // Ücret hesapla
            $baseFee = rand(30, 200);
            $extraFee = $deliveryType['extra_fee'] ?? 0;
            $deliveryFee = $baseFee + $extraFee;
            
            // Kurye kazancı (%70)
            $courierEarnings = round($deliveryFee * 0.7, 2);
            
            // Geçmiş tarihler (son 90 gün içinde)
            $daysAgo = rand(1, 90);
            $createdAt = date('Y-m-d H:i:s', strtotime("-{$daysAgo} days"));
            
            // Teslimat süresi (oluşturulduktan 30-180 dakika sonra)
            $deliveryMinutes = rand(30, 180);
            $estimatedTime = date('Y-m-d H:i:s', strtotime($createdAt . " +{$deliveryMinutes} minutes"));
            
            // Gerçek teslimat zamanı (tahmin edilenden -10 ile +30 dakika arası)
            $actualDelay = rand(-10, 30);
            $actualTime = date('Y-m-d H:i:s', strtotime($estimatedTime . " +{$actualDelay} minutes"));
            
            // Ödeme yöntemi
            $paymentMethods = ['transfer', 'card', 'debt', 'credit'];
            $paymentMethod = $paymentMethods[array_rand($paymentMethods)];
            
            // SQL kolonları ve değerleri
            $columns = "customer_id, courier_id, pickup_address_id, pickup_address_manual, 
                 pickup_contact_name, pickup_contact_phone, pickup_district,
                 delivery_address_id, delivery_address_manual,
                 delivery_contact_name, delivery_contact_phone, delivery_district,
                 status, delivery_fee, courier_earnings, delivery_type_id, 
                 estimated_delivery_time, actual_delivery_time, notes, created_by, created_at";
            
            $values = "?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?";
            $params = [
                $customer['customer_id'],
                $courier['id'],
                $pickupAddress['id'],
                null,
                $pickupAddress['contact_name'],
                $pickupAddress['contact_phone'],
                $pickupAddress['district'],
                $deliveryAddress['id'],
                null,
                $deliveryAddress['contact_name'],
                $deliveryAddress['contact_phone'],
                $deliveryAddress['district'],
                'delivered',
                $deliveryFee,
                $courierEarnings,
                $deliveryTypeId,
                $estimatedTime,
                $actualTime,
                rand(0, 1) ? 'Tamamlanmış test teslimatı ' . $i : null,
                $customer['user_id'],
                $createdAt
            ];
            
            // payment_method ve delivery_category_id kolonları varsa ekle
            try {
                $checkPayment = $db->fetchOne("SHOW COLUMNS FROM deliveries LIKE 'payment_method'");
                if ($checkPayment) {
                    $columns .= ", payment_method";
                    $values .= ", ?";
                    $params[] = $paymentMethod;
                }
            } catch (Exception $e) {
                // Kolon yoksa devam et
            }
            
            try {
                $checkCategory = $db->fetchOne("SHOW COLUMNS FROM deliveries LIKE 'delivery_category_id'");
                if ($checkCategory) {
                    $columns .= ", delivery_category_id";
                    $values .= ", ?";
                    $params[] = $deliveryCategoryId;
                }
            } catch (Exception $e) {
                // Kolon yoksa devam et
            }
            
            // Teslimat oluştur
            try {
                $deliveryId = $db->insert(
                    "INSERT INTO deliveries ({$columns}) VALUES ({$values})",
                    $params
                );
                
                // Durum geçmişi ekle
                if ($deliveryId) {
                    // Farklı durum geçmişleri ekle (gerçekçi bir akış için)
                    $statusHistory = [
                        ['status' => 'pending', 'minutes' => 0],
                        ['status' => 'planned', 'minutes' => rand(5, 30)],
                        ['status' => 'assigned', 'minutes' => rand(10, 60)],
                        ['status' => 'on_way_pickup', 'minutes' => rand(15, 45)],
                        ['status' => 'on_way_delivery', 'minutes' => rand(20, 60)],
                        ['status' => 'delivered', 'minutes' => $deliveryMinutes]
                    ];
                    
                    $cumulativeMinutes = 0;
                    foreach ($statusHistory as $history) {
                        $cumulativeMinutes += $history['minutes'];
                        $historyTime = date('Y-m-d H:i:s', strtotime($createdAt . " +{$cumulativeMinutes} minutes"));
                        
                        $db->insert(
                            "INSERT INTO delivery_status_history (delivery_id, status, updated_by, notes, created_at) 
                            VALUES (?, ?, ?, ?, ?)",
                            [
                                $deliveryId,
                                $history['status'],
                                $customer['user_id'],
                                $history['status'] === 'delivered' ? 'Teslim edildi' : null,
                                $historyTime
                            ]
                        );
                    }
                    
                    // Kurye kazancını güncelle
                    $db->execute(
                        "UPDATE couriers SET total_earnings = total_earnings + ?, pending_balance = pending_balance + ? WHERE id = ?",
                        [$courierEarnings, $courierEarnings, $courier['id']]
                    );
                    
                    $completedDeliveries++;
                    
                    if ($completedDeliveries % 10 == 0) {
                        echo "✓ {$completedDeliveries} tamamlanmış teslimat oluşturuldu...\n";
                    }
                }
            } catch (Exception $e) {
                // Hata durumunda sessizce devam et
            }
        }
        
        if ($completedDeliveries < 100) {
            echo "UYARI: Sadece {$completedDeliveries} tamamlanmış teslimat oluşturulabildi (hedef: 100).\n";
        }
    }
    
    echo "\n✓ 100 tamamlanmış teslimat oluşturma tamamlandı!\n";
    
    echo "\n" . str_repeat('=', 50) . "\n";
    echo "✓ Test verisi oluşturma tamamlandı!\n\n";
    echo "Özet:\n";
    echo "- Oluşturulan müşteri sayısı: {$totalCustomers}\n";
    echo "- Oluşturulan adres sayısı: {$totalAddresses}\n";
    echo "- Oluşturulan teslimat sayısı: {$totalDeliveries}\n";
    echo "- Oluşturulan tamamlanmış teslimat sayısı: {$completedDeliveries}\n";
    echo "- Oluşturulan kurye sayısı: {$totalCouriers}\n";
    echo "\nTüm müşteriler ve kuryeler için şifre: 123456\n";
    echo str_repeat('=', 50) . "\n";
    
} catch (Exception $e) {
    echo "\nHATA: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
