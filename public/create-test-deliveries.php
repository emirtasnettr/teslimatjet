<?php
require_once dirname(__DIR__) . '/config/config.php';

// Sadece admin erişimi
if (!isset($_SESSION['user_id']) || !hasRole('admin')) {
    die('Bu sayfaya sadece admin erişebilir.');
}

$db = Database::getInstance();
$deliveryModel = new Delivery();

// Müşterileri ve kuryeleri al
$customers = $db->fetchAll("SELECT c.id, c.user_id, u.full_name FROM customers c JOIN users u ON c.user_id = u.id LIMIT 50");
$couriers = $db->fetchAll("SELECT id FROM couriers WHERE is_active = 1 LIMIT 10");
$districts = $db->fetchAll("SELECT id, name FROM districts WHERE is_active = 1");
$fees = $db->fetchAll("SELECT district_id, fee_amount FROM delivery_fees");
$feeMap = [];
foreach ($fees as $fee) {
    $feeMap[$fee['district_id']] = $fee['fee_amount'];
}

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
$errors = [];

// Son 1 hafta içinde teslim edilmiş 20 sipariş
for ($i = 0; $i < 20; $i++) {
    try {
        // Rastgele müşteri seç
        $customer = $customers[array_rand($customers)];
        $customerId = $customer['id'];
        
        // Rastgele kurye seç
        $courier = $couriers[array_rand($couriers)];
        $courierId = $courier['id'];
        
        // Rastgele ilçe seç
        $district = $districts[array_rand($districts)];
        $districtId = $district['id'];
        $districtName = $district['name'];
        $deliveryFee = $feeMap[$districtId] ?? 50.00;
        
        // Son 1 hafta içinde rastgele tarih (teslim edilme tarihi)
        $daysAgo = rand(1, 7);
        $deliveredDate = date('Y-m-d H:i:s', strtotime("-{$daysAgo} days"));
        $createdDate = date('Y-m-d H:i:s', strtotime("-{$daysAgo} days -" . rand(1, 3) . " hours"));
        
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
        
        // Kurye kazancı (ücretin %70'i)
        $courierEarnings = round($deliveryFee * 0.7, 2);
        
        // Teslimat oluştur (doğrudan SQL ile tarihleri ayarlayarak)
        $sql = "INSERT INTO deliveries 
                (customer_id, pickup_address_id, pickup_address_manual, 
                 pickup_contact_name, pickup_contact_phone,
                 delivery_address_id, delivery_address_manual,
                 delivery_contact_name, delivery_contact_phone, delivery_district,
                 status, delivery_fee, courier_id, courier_earnings, 
                 estimated_delivery_time, created_by, created_at, updated_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $db->insert($sql, [
            $customerId,
            $pickupAddressId,
            $pickupAddressManual,
            $pickupContactName,
            $pickupContactPhone,
            $deliveryAddressId,
            $deliveryAddressManual,
            $deliveryContactName,
            $deliveryContactPhone,
            $districtName,
            'delivered', // Teslim edilmiş
            $deliveryFee,
            $courierId,
            $courierEarnings,
            null,
            1, // Admin user_id
            $createdDate,
            $deliveredDate
        ]);
        
        // Kurye kazancını güncelle
        $db->execute(
            "UPDATE couriers SET total_earnings = total_earnings + ?, pending_balance = pending_balance + ? WHERE id = ?",
            [$courierEarnings, $courierEarnings, $courierId]
        );
        
        $created++;
        
    } catch (Exception $e) {
        $errors[] = "Teslimat $i oluşturulurken hata: " . $e->getMessage();
    }
}

// Bugün oluşturulmuş 5 sipariş
for ($i = 0; $i < 5; $i++) {
    try {
        // Rastgele müşteri seç
        $customer = $customers[array_rand($customers)];
        $customerId = $customer['id'];
        
        // Rastgele ilçe seç
        $district = $districts[array_rand($districts)];
        $districtId = $district['id'];
        $districtName = $district['name'];
        $deliveryFee = $feeMap[$districtId] ?? 50.00;
        
        // Bugün oluşturulmuş
        $createdDate = date('Y-m-d H:i:s', strtotime("-" . rand(0, 23) . " hours"));
        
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
        
        // Durumlar: planned, assigned, on_way_pickup, on_way_delivery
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
        
        // Teslimat oluştur
        $deliveryData = [
            'customer_id' => $customerId,
            'pickup_address_id' => $pickupAddressId,
            'pickup_address_manual' => $pickupAddressManual,
            'pickup_contact_name' => $pickupContactName,
            'pickup_contact_phone' => $pickupContactPhone,
            'delivery_address_id' => $deliveryAddressId,
            'delivery_address_manual' => $deliveryAddressManual,
            'delivery_contact_name' => $deliveryContactName,
            'delivery_contact_phone' => $deliveryContactPhone,
            'delivery_district' => $districtName,
            'status' => $status,
            'delivery_fee' => $deliveryFee,
            'estimated_delivery_time' => null,
            'created_by' => 1
        ];
        
        $deliveryId = $deliveryModel->create($deliveryData);
        
        // Eğer kurye atandıysa güncelle
        if ($courierId) {
            $db->execute(
                "UPDATE deliveries SET courier_id = ?, courier_earnings = ? WHERE id = ?",
                [$courierId, $courierEarnings, $deliveryId]
            );
        }
        
        // Tarihi bugün olarak ayarla
        $db->execute(
            "UPDATE deliveries SET created_at = ? WHERE id = ?",
            [$createdDate, $deliveryId]
        );
        
        $created++;
        
    } catch (Exception $e) {
        $errors[] = "Teslimat $i oluşturulurken hata: " . $e->getMessage();
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Test Teslimatları Oluşturuldu</title>
    <meta charset="UTF-8">
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 50px auto;
            padding: 20px;
        }
        .success {
            color: green;
            font-size: 18px;
            margin: 20px 0;
        }
        .error {
            color: red;
            margin: 10px 0;
        }
        .info {
            background: #f0f0f0;
            padding: 15px;
            border-radius: 5px;
            margin: 20px 0;
        }
    </style>
</head>
<body>
    <h1>Test Teslimatları Oluşturuldu</h1>
    
    <div class="success">
        <?= $created ?> teslimat başarıyla oluşturuldu!
    </div>
    
    <div class="info">
        <h3>Oluşturulan Teslimatlar:</h3>
        <ul>
            <li><strong>20 teslimat:</strong> Son 1 hafta içinde teslim edilmiş (delivered durumunda)</li>
            <li><strong>5 teslimat:</strong> Bugün oluşturulmuş (farklı durumlarda: planned, assigned, on_way_pickup, on_way_delivery)</li>
        </ul>
        <p><strong>Toplam:</strong> 25 teslimat</p>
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
    
    <p>
        <a href="<?= url('admin/deliveries.php') ?>">Teslimatlar sayfasına git</a> | 
        <a href="<?= url('dashboard.php') ?>">Ana sayfaya dön</a>
    </p>
</body>
</html>
