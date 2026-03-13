<?php
require_once dirname(__DIR__) . '/config/config.php';

// Sadece admin erişimi
if (!isset($_SESSION['user_id']) || !hasRole('admin')) {
    die('Bu sayfaya sadece admin erişebilir.');
}

$userModel = new User();
$courierModel = new Courier();
$db = Database::getInstance();

// Türkçe isimler ve soyisimler (kurye için)
$firstNames = [
    'Emre', 'Burak', 'Kerem', 'Onur', 'Serkan', 'Murat', 'Özgür', 'Deniz',
    'Can', 'Fatih', 'Yusuf', 'İbrahim', 'Hasan', 'Mehmet', 'Ahmet', 'Ali',
    'Mustafa', 'Osman', 'İsmail', 'Hüseyin', 'Tolga', 'Cem', 'Eren', 'Berk',
    'Arda', 'Kaan', 'Mert', 'Okan', 'Tayfun', 'Barış', 'Volkan', 'Erkan',
    'Selin', 'Derya', 'Gizem', 'Seda', 'Burcu', 'Esra', 'Ceren', 'Pınar'
];

$lastNames = [
    'Yılmaz', 'Kaya', 'Demir', 'Şahin', 'Çelik', 'Yıldız', 'Yıldırım', 'Öztürk',
    'Aydın', 'Özdemir', 'Arslan', 'Doğan', 'Kılıç', 'Aslan', 'Çetin', 'Kara',
    'Koç', 'Kurt', 'Özkan', 'Şimşek', 'Polat', 'Çakır', 'Erdoğan', 'Aydoğan',
    'Aktaş', 'Bulut', 'Güneş', 'Türk', 'Keskin', 'Bozkurt', 'Şen', 'Güler',
    'Yavuz', 'Taş', 'Ateş', 'Toprak', 'Korkmaz', 'Özer', 'Sarı', 'Güven'
];

// Araç tipleri
$vehicleTypes = ['Motosiklet', 'Bisiklet', 'Araba', 'Scooter'];

// Plaka formatları
$platePrefixes = ['34', '06', '35', '16'];
$plateLetters = ['ABC', 'DEF', 'GHI', 'JKL', 'MNO', 'PRS', 'TUV', 'XYZ'];

$created = 0;
$errors = [];

for ($i = 0; $i < 10; $i++) {
    try {
        // Rastgele isim ve soyisim
        $firstName = $firstNames[array_rand($firstNames)];
        $lastName = $lastNames[array_rand($lastNames)];
        $fullName = $firstName . ' ' . $lastName;
        
        // Benzersiz e-posta
        $email = strtolower($firstName . '.' . $lastName . '.courier' . $i . '@test.com');
        $email = str_replace(['ı', 'ğ', 'ü', 'ş', 'ö', 'ç'], ['i', 'g', 'u', 's', 'o', 'c'], $email);
        
        // Telefon numarası
        $phone = '05' . rand(10, 99) . ' ' . rand(100, 999) . ' ' . rand(10, 99) . ' ' . rand(10, 99);
        
        // E-posta kontrolü
        if ($userModel->findByEmail($email)) {
            continue; // Bu e-posta zaten varsa atla
        }
        
        // Kullanıcı oluştur
        $userId = $userModel->create([
            'email' => $email,
            'password' => 'test123', // Tüm test kuryeleri için aynı şifre
            'role' => 'courier',
            'full_name' => $fullName,
            'phone' => $phone
        ]);
        
        // Kurye bilgileri
        $identityNumber = rand(10000000000, 99999999999); // 11 haneli TC
        $vehicleType = $vehicleTypes[array_rand($vehicleTypes)];
        $platePrefix = $platePrefixes[array_rand($platePrefixes)];
        $plateNumber = rand(100, 999);
        $plateLetter = $plateLetters[array_rand($plateLetters)];
        $licensePlate = $platePrefix . ' ' . $plateLetter . ' ' . $plateNumber;
        
        // Kurye kaydı oluştur
        $courierId = $courierModel->create($userId, [
            'identity_number' => (string)$identityNumber,
            'vehicle_type' => $vehicleType,
            'license_plate' => $licensePlate,
            'is_active' => 1
        ]);
        
        $created++;
        
    } catch (Exception $e) {
        $errors[] = "Kurye $i oluşturulurken hata: " . $e->getMessage();
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Test Kuryeleri Oluşturuldu</title>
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
    <h1>Test Kuryeleri Oluşturuldu</h1>
    
    <div class="success">
        <?= $created ?> kurye başarıyla oluşturuldu!
    </div>
    
    <div class="info">
        <h3>Bilgiler:</h3>
        <ul>
            <li>Tüm kuryeler için şifre: <strong>test123</strong></li>
            <li>E-posta formatı: isim.soyisim.courier{numara}@test.com</li>
            <li>Her kuryeye rastgele araç tipi ve plaka atandı</li>
            <li>Tüm kuryeler aktif durumda</li>
        </ul>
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
        <a href="<?= url('admin/couriers.php') ?>">Kuryeler sayfasına git</a> | 
        <a href="<?= url('dashboard.php') ?>">Ana sayfaya dön</a>
    </p>
</body>
</html>
