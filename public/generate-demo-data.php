<?php
/**
 * Demo Veri Oluşturma Script
 * 40 Müşteri, 30 Kurye, 150 Teslimat
 */

ini_set('display_errors', 1);
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

require_once dirname(__DIR__) . '/config/config.php';

if (!isset($_GET['confirm']) || $_GET['confirm'] !== 'yes') {
    die('
    <html>
    <head><title>Demo Veri Oluşturma</title></head>
    <body style="font-family: Arial, sans-serif; padding: 40px; background: linear-gradient(135deg, #1a1a1a 0%, #1a1a1a 100%); min-height: 100vh;">
        <div style="max-width: 600px; margin: 0 auto; background: white; padding: 40px; border-radius: 16px; box-shadow: 0 20px 60px rgba(0,0,0,0.3);">
            <h2 style="color: #1a1a1a; margin-top: 0;">Demo Veri Oluşturma</h2>
            <p>Bu script aşağıdaki verileri oluşturacak:</p>
            <ul style="line-height: 2;">
                <li><strong>40</strong> Müşteri (Firma)</li>
                <li><strong>30</strong> Kurye</li>
                <li><strong>150</strong> Teslimat (çeşitli durumlarda)</li>
            </ul>
            <p style="color: #856404; background: #fff3cd; padding: 15px; border-radius: 8px;">
                <strong>Dikkat:</strong> Bu işlem birkaç dakika sürebilir.
            </p>
            <a href="?confirm=yes" style="display: inline-block; background: linear-gradient(135deg, #1a1a1a 0%, #1a1a1a 100%); color: white; padding: 15px 30px; text-decoration: none; border-radius: 8px; font-weight: bold; margin-top: 15px;">Verileri Oluştur</a>
        </div>
    </body>
    </html>
    ');
}

$db = Database::getInstance();
$results = [];
$startTime = microtime(true);

// Türkçe isimler
$firstNames = ['Ahmet', 'Mehmet', 'Ali', 'Mustafa', 'Hasan', 'Hüseyin', 'İbrahim', 'Osman', 'Yusuf', 'Murat', 
               'Emre', 'Burak', 'Fatih', 'Onur', 'Serkan', 'Cem', 'Tolga', 'Kaan', 'Baran', 'Deniz',
               'Ayşe', 'Fatma', 'Zeynep', 'Elif', 'Merve', 'Esra', 'Seda', 'Büşra', 'Gamze', 'Derya',
               'Ece', 'İrem', 'Selin', 'Pınar', 'Aslı', 'Ceren', 'Melis', 'Dilan', 'Cansu', 'Gizem'];

$lastNames = ['Yılmaz', 'Kaya', 'Demir', 'Çelik', 'Şahin', 'Yıldız', 'Yıldırım', 'Öztürk', 'Aydın', 'Özdemir',
              'Arslan', 'Doğan', 'Kılıç', 'Aslan', 'Çetin', 'Kara', 'Koç', 'Kurt', 'Özkan', 'Şimşek',
              'Polat', 'Korkmaz', 'Çakır', 'Erdoğan', 'Güneş', 'Ak', 'Tekin', 'Aksoy', 'Ünal', 'Güler'];

$companyTypes = ['Teknoloji', 'Gıda', 'Tekstil', 'Mobilya', 'Elektronik', 'Kozmetik', 'Eczane', 'Market', 
                 'Restaurant', 'Cafe', 'Pastane', 'Kırtasiye', 'Spor', 'Oyuncak', 'Bijuteri', 'Optik',
                 'Pet Shop', 'Çiçekçi', 'Fırın', 'Kasap', 'Manav', 'Kargo', 'Matbaa', 'Hırdavat'];

$companySuffixes = ['A.Ş.', 'Ltd. Şti.', 'Tic.', 'San.', ''];

$streets = ['Atatürk Cad.', 'Cumhuriyet Cad.', 'İstiklal Cad.', 'Bağdat Cad.', 'Barbaros Bulvarı',
            'Halaskargazi Cad.', 'Büyükdere Cad.', 'Nispetiye Cad.', 'Vatan Cad.', 'Millet Cad.',
            'Abdi İpekçi Cad.', 'Rumeli Cad.', 'Teşvikiye Cad.', 'Maçka Cad.', 'Cihangir Cad.'];

$vehicleTypes = ['motorcycle', 'car', 'minivan', 'bicycle'];
$vehiclePlates = ['34', '06', '35', '16', '41'];

// İlçeleri al
$districts = $db->fetchAll("SELECT id, name, side FROM districts ORDER BY name");
if (empty($districts)) {
    die("Hata: districts tablosu boş! Önce ilçeleri ekleyin.");
}

$asianDistricts = array_filter($districts, fn($d) => ($d['side'] ?? '') === 'asian');
$europeanDistricts = array_filter($districts, fn($d) => ($d['side'] ?? '') !== 'asian');

if (empty($asianDistricts)) $asianDistricts = $districts;
if (empty($europeanDistricts)) $europeanDistricts = $districts;

$asianDistricts = array_values($asianDistricts);
$europeanDistricts = array_values($europeanDistricts);

// Helper functions
function randomPhone() {
    return '5' . rand(30, 59) . rand(100, 999) . rand(1000, 9999);
}

function randomElement($array) {
    return $array[array_rand($array)];
}

try {
    // ==================== 1. MÜŞTERİLER (40 adet) ====================
    $results[] = "<h3>Müşteriler Oluşturuluyor...</h3>";
    $customerIds = [];
    $customerAddresses = [];
    
    for ($i = 1; $i <= 40; $i++) {
        $firstName = randomElement($firstNames);
        $lastName = randomElement($lastNames);
        $fullName = $firstName . ' ' . $lastName;
        $email = strtolower(str_replace(['ı', 'ğ', 'ü', 'ş', 'ö', 'ç', 'İ'], ['i', 'g', 'u', 's', 'o', 'c', 'i'], $firstName)) . '.' . 
                 strtolower(str_replace(['ı', 'ğ', 'ü', 'ş', 'ö', 'ç', 'İ'], ['i', 'g', 'u', 's', 'o', 'c', 'i'], $lastName)) . $i . '@firma.com';
        $phone = randomPhone();
        $password = password_hash('musteri123', PASSWORD_DEFAULT);
        
        // User oluştur
        $userId = $db->insert(
            "INSERT INTO users (email, password, full_name, phone, role, is_active, created_at) VALUES (?, ?, ?, ?, 'customer', 1, NOW())",
            [$email, $password, $fullName, $phone]
        );
        
        // Firma bilgileri
        $companyName = randomElement($lastNames) . ' ' . randomElement($companyTypes) . ' ' . randomElement($companySuffixes);
        $district = randomElement($districts);
        $address = randomElement($streets) . ' No:' . rand(1, 150) . ' ' . $district['name'];
        $regTypes = ['individual', 'corporate', 'sole_proprietorship', 'limited'];
        
        // Customer oluştur
        $customerId = $db->insert(
            "INSERT INTO customers (user_id, registration_type, company_name, tax_number, tax_office, authorized_person, authorized_phone, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [$userId, randomElement($regTypes), $companyName, rand(1000000000, 9999999999), $district['name'] . ' VD', $fullName, $phone]
        );
        
        $customerIds[] = $customerId;
        
        // Müşteri adresi oluştur
        $addressId = $db->insert(
            "INSERT INTO customer_addresses (customer_id, title, address_line1, district, city, contact_name, contact_phone, is_default, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW())",
            [$customerId, 'Merkez', $address, $district['name'], 'İstanbul', $fullName, $phone]
        );
        
        $customerAddresses[$customerId] = [
            'address_id' => $addressId,
            'address' => $address,
            'district' => $district,
            'contact_name' => $fullName,
            'contact_phone' => $phone
        ];
    }
    
    $results[] = "OK 40 müşteri oluşturuldu";
    
    // ==================== 2. KURYELER (30 adet) ====================
    $results[] = "<h3>Kuryeler Oluşturuluyor...</h3>";
    $courierIds = [];
    
    for ($i = 1; $i <= 30; $i++) {
        $firstName = randomElement($firstNames);
        $lastName = randomElement($lastNames);
        $fullName = $firstName . ' ' . $lastName;
        $email = 'kurye' . $i . '@pointhub.com.tr';
        $phone = randomPhone();
        $password = password_hash('kurye123', PASSWORD_DEFAULT);
        
        // User oluştur
        $userId = $db->insert(
            "INSERT INTO users (email, password, full_name, phone, role, is_active, created_at) VALUES (?, ?, ?, ?, 'courier', 1, NOW())",
            [$email, $password, $fullName, $phone]
        );
        
        // Courier oluştur
        $vehicleType = randomElement($vehicleTypes);
        $plate = randomElement($vehiclePlates) . chr(rand(65, 90)) . chr(rand(65, 90)) . rand(100, 999);
        
        $courierId = $db->insert(
            "INSERT INTO couriers (user_id, vehicle_type, license_plate, is_active, total_earnings, pending_balance, created_at) VALUES (?, ?, ?, 1, 0, 0, NOW())",
            [$userId, $vehicleType, $plate]
        );
        
        $courierIds[] = $courierId;
    }
    
    $results[] = "OK 30 kurye oluşturuldu";
    
    // ==================== 3. TESLİMATLAR (150 adet) ====================
    $results[] = "<h3>Teslimatlar Oluşturuluyor...</h3>";
    
    $statuses = [
        'delivered' => 60,      // 60 teslim edildi
        'on_way_delivery' => 20, // 20 teslimata gidiyor
        'on_way_pickup' => 15,   // 15 alıma gidiyor
        'assigned' => 25,        // 25 atandı
        'planned' => 30,         // 30 planlandı (havuzda)
    ];
    
    $deliveryCount = 0;
    $adminId = $db->fetchOne("SELECT id FROM users WHERE role = 'admin' LIMIT 1")['id'] ?? 1;
    
    foreach ($statuses as $status => $count) {
        for ($i = 0; $i < $count; $i++) {
            $customerId = randomElement($customerIds);
            $customerData = $customerAddresses[$customerId];
            
            // Teslimat adresi (farklı ilçe)
            $deliveryDistrict = randomElement($districts);
            $deliveryAddress = randomElement($streets) . ' No:' . rand(1, 200) . ' Daire:' . rand(1, 20) . ' ' . $deliveryDistrict['name'];
            $deliveryContact = randomElement($firstNames) . ' ' . randomElement($lastNames);
            $deliveryPhone = randomPhone();
            
            // Ücret ve kazanç
            $deliveryFee = rand(30, 150);
            $courierEarnings = round($deliveryFee * 0.7, 2);
            
            // Kurye ataması (planned hariç)
            $courierId = null;
            if ($status !== 'planned') {
                $courierId = randomElement($courierIds);
            }
            
            // Tarihler
            $daysAgo = rand(0, 30);
            $hoursAgo = rand(0, 23);
            $createdAt = date('Y-m-d H:i:s', strtotime("-{$daysAgo} days -{$hoursAgo} hours"));
            
            $estimatedTime = date('Y-m-d H:i:s', strtotime($createdAt . ' +2 hours'));
            $actualTime = null;
            
            if ($status === 'delivered') {
                $actualTime = date('Y-m-d H:i:s', strtotime($createdAt . ' +' . rand(30, 180) . ' minutes'));
            }
            
            // Teslimat oluştur
            $deliveryId = $db->insert(
                "INSERT INTO deliveries (
                    customer_id, courier_id, 
                    pickup_address_id, pickup_contact_name, pickup_contact_phone, pickup_district,
                    delivery_address_manual, delivery_contact_name, delivery_contact_phone, delivery_district,
                    status, delivery_fee, courier_earnings, estimated_delivery_time, actual_delivery_time,
                    created_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $customerId, $courierId,
                    $customerData['address_id'], $customerData['contact_name'], $customerData['contact_phone'], $customerData['district']['name'],
                    $deliveryAddress, $deliveryContact, $deliveryPhone, $deliveryDistrict['name'],
                    $status, $deliveryFee, $courierId ? $courierEarnings : null, $estimatedTime, $actualTime,
                    $adminId, $createdAt
                ]
            );
            
            // Durum geçmişi
            $db->insert(
                "INSERT INTO delivery_status_history (delivery_id, status, updated_by, created_at) VALUES (?, ?, ?, ?)",
                [$deliveryId, 'planned', $adminId, $createdAt]
            );
            
            if ($status !== 'planned' && $courierId) {
                $db->insert(
                    "INSERT INTO delivery_status_history (delivery_id, status, updated_by, created_at) VALUES (?, ?, ?, ?)",
                    [$deliveryId, 'assigned', $adminId, date('Y-m-d H:i:s', strtotime($createdAt . ' +5 minutes'))]
                );
                
                // Kurye kazancını güncelle
                if ($status === 'delivered') {
                    $db->execute(
                        "UPDATE couriers SET total_earnings = total_earnings + ?, pending_balance = pending_balance + ? WHERE id = ?",
                        [$courierEarnings, $courierEarnings, $courierId]
                    );
                }
            }
            
            $deliveryCount++;
        }
    }
    
    $results[] = "OK 150 teslimat oluşturuldu";
    $results[] = "<ul>
        <li>60 Teslim Edildi</li>
        <li>20 Teslimata Gidiyor</li>
        <li>15 Alıma Gidiyor</li>
        <li>25 Atandı</li>
        <li>30 Havuzda Bekliyor</li>
    </ul>";
    
    $endTime = microtime(true);
    $duration = round($endTime - $startTime, 2);
    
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
    <title>Demo Veri Oluşturma Sonuçları</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: linear-gradient(135deg, #1a1a1a 0%, #1a1a1a 100%); min-height: 100vh; padding: 40px 20px; margin: 0; }
        .container { max-width: 700px; margin: 0 auto; background: white; padding: 40px; border-radius: 16px; box-shadow: 0 20px 60px rgba(0,0,0,0.3); }
        h1 { color: #1a1a2e; margin-bottom: 10px; }
        .duration { color: #888; margin-bottom: 30px; }
        .result { padding: 15px; margin: 10px 0; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #1a1a1a; }
        .btn { display: inline-block; background: #1a1a1a; color: white; padding: 14px 28px; text-decoration: none; border-radius: 8px; margin: 10px 10px 10px 0; font-weight: 600; }
        .btn:hover { opacity: 0.9; }
        .summary { display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; margin: 30px 0; }
        .summary-item { background: linear-gradient(135deg, #1a1a1a 0%, #1a1a1a 100%); color: white; padding: 25px; border-radius: 12px; text-align: center; }
        .summary-number { font-size: 36px; font-weight: bold; }
        .summary-label { opacity: 0.9; margin-top: 5px; }
        h3 { color: #1a1a1a; margin-top: 25px; margin-bottom: 10px; }
        ul { margin: 10px 0; padding-left: 25px; }
        li { margin: 5px 0; }
    </style>
</head>
<body>
    <div class="container">
        <h1><?= $success ? 'Demo Veriler Oluşturuldu!' : 'Hata Oluştu' ?></h1>
        <p class="duration">İşlem süresi: <?= $duration ?? '?' ?> saniye</p>
        
        <div class="summary">
            <div class="summary-item">
                <div class="summary-number">40</div>
                <div class="summary-label">Müşteri</div>
            </div>
            <div class="summary-item">
                <div class="summary-number">30</div>
                <div class="summary-label">Kurye</div>
            </div>
            <div class="summary-item">
                <div class="summary-number">150</div>
                <div class="summary-label">Teslimat</div>
            </div>
        </div>
        
        <?php foreach ($results as $result): ?>
            <div class="result"><?= $result ?></div>
        <?php endforeach; ?>
        
        <div style="margin-top: 30px;">
<a href="dashboard.php" class="btn">Dashboard'a Git</a>
        <a href="login.php" class="btn">Giriş Yap</a>
        </div>
        
        <p style="margin-top: 30px; padding: 15px; background: #fff3cd; border-radius: 8px; color: #856404;">
            <strong>Güvenlik:</strong> Bu scripti kullandıktan sonra sunucudan silmeyi unutmayın!
        </p>
    </div>
</body>
</html>
