<?php
require_once dirname(__DIR__) . '/config/config.php';

// Sadece admin erişimi
if (!isset($_SESSION['user_id']) || !hasRole('admin')) {
    die('Bu sayfaya sadece admin erişebilir.');
}

$db = Database::getInstance();
$pdo = $db->getConnection();

// Önce migration'ı kontrol et ve çalıştır (payment_method kolonu için)
try {
    $checkColumn = $db->fetchOne("SHOW COLUMNS FROM deliveries LIKE 'payment_method'");
    if (empty($checkColumn)) {
        // Migration dosyasını oku ve çalıştır
        $migrationFile = dirname(__DIR__) . '/database/migrations/add_payment_method.sql';
        if (file_exists($migrationFile)) {
            $migrationSQL = file_get_contents($migrationFile);
            $statements = array_filter(
                array_map('trim', explode(';', $migrationSQL)),
                function($stmt) {
                    return !empty($stmt) && 
                           !preg_match('/^--/', $stmt) && 
                           !preg_match('/^SET/', $stmt) &&
                           !preg_match('/^USE/', $stmt);
                }
            );
            
            foreach ($statements as $statement) {
                if (empty(trim($statement))) continue;
                try {
                    $pdo->exec($statement);
                } catch (PDOException $e) {
                    // Zaten varsa sorun değil
                    if (strpos($e->getMessage(), 'Duplicate') === false && 
                        strpos($e->getMessage(), 'already exists') === false) {
                        // Gerçek bir hata varsa logla ama devam et
                    }
                }
            }
        }
    }
} catch (Exception $e) {
    // Migration hatası - devam et, script çalışırken kontrol edeceğiz
}

// Müşterileri ve kuryeleri al
$customers = $db->fetchAll("SELECT c.id, c.user_id, u.full_name FROM customers c JOIN users u ON c.user_id = u.id LIMIT 50");
$couriers = $db->fetchAll("SELECT id FROM couriers WHERE is_active = 1 LIMIT 10");
$districts = $db->fetchAll("SELECT id, name FROM districts WHERE is_active = 1");
$fees = $db->fetchAll("SELECT district_id, fee_amount FROM delivery_fees");
$feeMap = [];
foreach ($fees as $fee) {
    $feeMap[$fee['district_id']] = $fee['fee_amount'];
}

// Delivery types
$deliveryTypes = $db->fetchAll("SELECT id FROM delivery_types LIMIT 1");
$defaultDeliveryTypeId = !empty($deliveryTypes) ? $deliveryTypes[0]['id'] : null;

if (empty($customers)) {
    die('Müşteri bulunamadı. Önce müşterileri oluşturun.');
}

if (empty($couriers)) {
    die('Kurye bulunamadı. Önce kuryeleri oluşturun.');
}

if (empty($districts)) {
    die('İlçe bulunamadı. Önce ilçeleri ekleyin.');
}

// Müşteri adreslerini al
$customerAddresses = [];
foreach ($customers as $customer) {
    $addresses = $db->fetchAll(
        "SELECT * FROM customer_addresses WHERE customer_id = ? LIMIT 1",
        [$customer['id']]
    );
    if (!empty($addresses)) {
        $customerAddresses[$customer['id']] = $addresses[0];
    }
}

$created = 0;
$delivered = 0;
$errors = [];

// Payment methods
$paymentMethods = ['transfer', 'card', 'debt', 'credit'];

// 50 sipariş oluştur
for ($i = 0; $i < 50; $i++) {
    try {
        // Rastgele müşteri seç
        $customer = $customers[array_rand($customers)];
        $customerId = $customer['id'];
        
        // Rastgele ilçe seç (pickup ve delivery için)
        $pickupDistrict = $districts[array_rand($districts)];
        $pickupDistrictId = $pickupDistrict['id'];
        $pickupDistrictName = $pickupDistrict['name'];
        
        $deliveryDistrict = $districts[array_rand($districts)];
        $deliveryDistrictId = $deliveryDistrict['id'];
        $deliveryDistrictName = $deliveryDistrict['name'];
        
        $deliveryFee = $feeMap[$deliveryDistrictId] ?? 50.00;
        
        // İlk 25'i delivered, son 25'i farklı durumlarda
        $isDelivered = ($i < 25);
        
        if ($isDelivered) {
            // Teslim edilmiş siparişler - son 7 gün içinde rastgele tarih
            $daysAgo = rand(1, 7);
            $deliveredDate = date('Y-m-d H:i:s', strtotime("-{$daysAgo} days"));
            $createdDate = date('Y-m-d H:i:s', strtotime("-{$daysAgo} days -" . rand(1, 3) . " hours"));
            
            // Rastgele kurye seç
            $courier = $couriers[array_rand($couriers)];
            $courierId = $courier['id'];
            $courierEarnings = round($deliveryFee * 0.7, 2);
            $status = 'delivered';
        } else {
            // Diğer durumlar
            $createdDate = date('Y-m-d H:i:s', strtotime("-" . rand(0, 2) . " days -" . rand(0, 23) . " hours"));
            $deliveredDate = null;
            
            $statuses = ['planned', 'assigned', 'on_way_pickup', 'on_way_delivery'];
            $status = $statuses[array_rand($statuses)];
            
            // Eğer assigned veya üzeri ise kurye ata
            $courierId = null;
            $courierEarnings = null;
            if (in_array($status, ['assigned', 'on_way_pickup', 'on_way_delivery'])) {
                $courier = $couriers[array_rand($couriers)];
                $courierId = $courier['id'];
                $courierEarnings = round($deliveryFee * 0.7, 2);
            }
        }
        
        // Müşteri adresi varsa kullan
        $pickupAddressId = null;
        $pickupAddressManual = null;
        $deliveryAddressId = null;
        $deliveryAddressManual = null;
        
        if (isset($customerAddresses[$customerId])) {
            $address = $customerAddresses[$customerId];
            $pickupAddressId = $address['id'];
            $deliveryAddressId = $address['id'];
            $pickupContactName = $address['contact_name'];
            $pickupContactPhone = $address['contact_phone'];
            $deliveryContactName = $address['contact_name'];
            $deliveryContactPhone = $address['contact_phone'];
        } else {
            // Manuel adres oluştur
            $pickupAddressManual = 'Test Alım Adresi ' . rand(1, 100) . '. Sokak No:' . rand(1, 50);
            $deliveryAddressManual = 'Test Teslimat Adresi ' . rand(1, 100) . '. Sokak No:' . rand(1, 50);
            $pickupContactName = $customer['full_name'];
            $pickupContactPhone = '05' . rand(10, 99) . ' ' . rand(100, 999) . ' ' . rand(10, 99) . ' ' . rand(10, 99);
            $deliveryContactName = 'Alıcı ' . rand(1, 100);
            $deliveryContactPhone = '05' . rand(10, 99) . ' ' . rand(100, 999) . ' ' . rand(10, 99) . ' ' . rand(10, 99);
        }
        
        // Rastgele ödeme yöntemi
        $paymentMethod = $paymentMethods[array_rand($paymentMethods)];
        
        // Önce payment_method kolonunun var olup olmadığını kontrol et
        $hasPaymentMethod = false;
        try {
            $checkColumn = $db->fetchOne("SHOW COLUMNS FROM deliveries LIKE 'payment_method'");
            $hasPaymentMethod = !empty($checkColumn);
        } catch (Exception $e) {
            $hasPaymentMethod = false;
        }
        
        // Teslimat oluştur
        if ($hasPaymentMethod) {
            $sql = "INSERT INTO deliveries 
                    (customer_id, pickup_address_id, pickup_address_manual, 
                     pickup_contact_name, pickup_contact_phone, pickup_district,
                     delivery_address_id, delivery_address_manual,
                     delivery_contact_name, delivery_contact_phone, delivery_district,
                     status, delivery_fee, payment_method, delivery_type_id,
                     courier_id, courier_earnings, 
                     actual_delivery_time, estimated_delivery_time, created_by, created_at, updated_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $db->insert($sql, [
                $customerId,
                $pickupAddressId,
                $pickupAddressManual,
                $pickupContactName,
                $pickupContactPhone,
                $pickupDistrictName,
                $deliveryAddressId,
                $deliveryAddressManual,
                $deliveryContactName,
                $deliveryContactPhone,
                $deliveryDistrictName,
                $status,
                $deliveryFee,
                $paymentMethod,
                $defaultDeliveryTypeId,
                $courierId,
                $courierEarnings,
                $deliveredDate,
                null,
                1, // Admin user_id
                $createdDate,
                $deliveredDate ?: $createdDate
            ]);
        } else {
            // payment_method kolonu yoksa, onu dahil etme
            $sql = "INSERT INTO deliveries 
                    (customer_id, pickup_address_id, pickup_address_manual, 
                     pickup_contact_name, pickup_contact_phone, pickup_district,
                     delivery_address_id, delivery_address_manual,
                     delivery_contact_name, delivery_contact_phone, delivery_district,
                     status, delivery_fee, delivery_type_id,
                     courier_id, courier_earnings, 
                     actual_delivery_time, estimated_delivery_time, created_by, created_at, updated_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $db->insert($sql, [
                $customerId,
                $pickupAddressId,
                $pickupAddressManual,
                $pickupContactName,
                $pickupContactPhone,
                $pickupDistrictName,
                $deliveryAddressId,
                $deliveryAddressManual,
                $deliveryContactName,
                $deliveryContactPhone,
                $deliveryDistrictName,
                $status,
                $deliveryFee,
                $defaultDeliveryTypeId,
                $courierId,
                $courierEarnings,
                $deliveredDate,
                null,
                1, // Admin user_id
                $createdDate,
                $deliveredDate ?: $createdDate
            ]);
        }
        
        // Eğer teslim edilmişse ve kurye varsa kurye kazancını güncelle
        if ($isDelivered && $courierId) {
            $db->execute(
                "UPDATE couriers SET total_earnings = total_earnings + ?, pending_balance = pending_balance + ? WHERE id = ?",
                [$courierEarnings, $courierEarnings, $courierId]
            );
        }
        
        $created++;
        if ($isDelivered) {
            $delivered++;
        }
        
    } catch (Exception $e) {
        $errors[] = "Teslimat $i oluşturulurken hata: " . $e->getMessage();
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>50 Test Siparişi Oluşturuldu</title>
    <meta charset="UTF-8">
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 50px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .success {
            color: #28a745;
            font-size: 20px;
            font-weight: bold;
            margin: 20px 0;
            padding: 15px;
            background: #d4edda;
            border-radius: 5px;
            border: 1px solid #c3e6cb;
        }
        .error {
            color: #dc3545;
            margin: 10px 0;
            padding: 10px;
            background: #f8d7da;
            border-radius: 5px;
            border: 1px solid #f5c6cb;
        }
        .info {
            background: #e7f3ff;
            padding: 20px;
            border-radius: 5px;
            margin: 20px 0;
            border: 1px solid #b3d9ff;
        }
        .info h3 {
            margin-top: 0;
            color: #004085;
        }
        .info ul {
            margin: 10px 0;
            padding-left: 20px;
        }
        .info li {
            margin: 8px 0;
        }
        .stats {
            display: flex;
            gap: 20px;
            margin: 20px 0;
        }
        .stat-box {
            flex: 1;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 5px;
            text-align: center;
        }
        .stat-box .number {
            font-size: 32px;
            font-weight: bold;
            color: #1a1a1a;
        }
        .stat-box .label {
            font-size: 14px;
            color: #6c757d;
            margin-top: 5px;
        }
        a {
            color: #1a1a1a;
            text-decoration: none;
            padding: 10px 20px;
            background: #e9ecef;
            border-radius: 5px;
            display: inline-block;
            margin: 5px;
        }
        a:hover {
            background: #dee2e6;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>50 Test Siparişi Oluşturuldu</h1>
        
        <div class="success">
            ✓ <?= $created ?> sipariş başarıyla oluşturuldu!
        </div>
        
        <div class="stats">
            <div class="stat-box">
                <div class="number"><?= $delivered ?></div>
                <div class="label">Teslim Edilmiş<br>(Fatura Bekliyor)</div>
            </div>
            <div class="stat-box">
                <div class="number"><?= $created - $delivered ?></div>
                <div class="label">Diğer Durumlar</div>
            </div>
        </div>
        
        <div class="info">
            <h3>Oluşturulan Siparişler:</h3>
            <ul>
                <li><strong><?= $delivered ?> sipariş:</strong> Teslim edilmiş durumda (delivered) - Fatura kesilmeyi bekliyor</li>
                <li><strong><?= $created - $delivered ?> sipariş:</strong> Farklı durumlarda (planned, assigned, on_way_pickup, on_way_delivery)</li>
            </ul>
            <p><strong>Toplam:</strong> <?= $created ?> sipariş</p>
            <p><strong>Not:</strong> Teslim edilmiş siparişler "Bekleyen Faturalar" sayfasında görünecektir.</p>
        </div>
        
        <?php if (!empty($errors)): ?>
            <div class="error">
                <h3>Hatalar:</h3>
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= htmlspecialchars($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        
        <div style="margin-top: 30px;">
            <a href="<?= url('accountant/pending-invoices.php') ?>">Bekleyen Faturalar</a>
            <a href="<?= url('admin/deliveries.php') ?>">Tüm Teslimatlar</a>
            <a href="<?= url('dashboard.php') ?>">Ana Sayfa</a>
        </div>
    </div>
</body>
</html>
