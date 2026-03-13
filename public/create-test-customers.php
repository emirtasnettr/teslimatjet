<?php
require_once dirname(__DIR__) . '/config/config.php';

// Sadece admin erişimi
if (!isset($_SESSION['user_id']) || !hasRole('admin')) {
    die('Bu sayfaya sadece admin erişebilir.');
}

$userModel = new User();
$customerModel = new Customer();
$db = Database::getInstance();

// Türkçe isimler ve soyisimler
$firstNames = [
    'Ahmet', 'Mehmet', 'Ali', 'Mustafa', 'Hasan', 'Hüseyin', 'İbrahim', 'İsmail',
    'Osman', 'Yusuf', 'Fatih', 'Emre', 'Can', 'Burak', 'Kerem', 'Onur', 'Serkan',
    'Murat', 'Özgür', 'Deniz', 'Ayşe', 'Fatma', 'Hatice', 'Zeynep', 'Elif', 'Merve',
    'Selin', 'Derya', 'Gizem', 'Seda', 'Burcu', 'Esra', 'Ceren', 'Pınar', 'Özge',
    'Gamze', 'Selin', 'Duygu', 'Ebru', 'Şeyma', 'Büşra', 'Tuğba', 'Gülşah', 'Melis',
    'İrem', 'Selin', 'Dilara', 'Beren', 'Defne', 'Ece', 'İlayda'
];

$lastNames = [
    'Yılmaz', 'Kaya', 'Demir', 'Şahin', 'Çelik', 'Yıldız', 'Yıldırım', 'Öztürk',
    'Aydın', 'Özdemir', 'Arslan', 'Doğan', 'Kılıç', 'Aslan', 'Çetin', 'Kara',
    'Koç', 'Kurt', 'Özkan', 'Şimşek', 'Polat', 'Özkan', 'Çakır', 'Erdoğan',
    'Aydoğan', 'Aktaş', 'Bulut', 'Güneş', 'Türk', 'Keskin', 'Bozkurt', 'Şen',
    'Güler', 'Yavuz', 'Taş', 'Ateş', 'Toprak', 'Korkmaz', 'Özer', 'Sarı',
    'Güven', 'Çiftçi', 'Köse', 'Bektaş', 'Kılıç', 'Tunç', 'Öz', 'Aksoy'
];

// İstanbul ilçeleri
$districts = $db->fetchAll("SELECT id, name FROM districts WHERE is_active = 1 ORDER BY name");
$districtNames = array_column($districts, 'name');
$districtIds = array_column($districts, 'id');

if (empty($districts)) {
    die('Aktif ilçe bulunamadı. Önce ilçeleri ekleyin.');
}

// Sokak isimleri
$streets = [
    'Atatürk', 'Cumhuriyet', 'İstiklal', 'Mehmet Akif Ersoy', 'Namık Kemal', 'Özgürlük',
    'Barış', 'Zafer', 'Gazi', 'Fatih', 'Sultan', 'Beyazıt', 'Taksim', 'Kadıköy',
    'Üsküdar', 'Beşiktaş', 'Şişli', 'Bakırköy', 'Maltepe', 'Kartal', 'Pendik',
    'Ataşehir', 'Ümraniye', 'Beylikdüzü', 'Avcılar', 'Bahçelievler', 'Zeytinburnu'
];

$created = 0;
$errors = [];

for ($i = 0; $i < 50; $i++) {
    try {
        // Rastgele isim ve soyisim
        $firstName = $firstNames[array_rand($firstNames)];
        $lastName = $lastNames[array_rand($lastNames)];
        $fullName = $firstName . ' ' . $lastName;
        
        // Benzersiz e-posta
        $email = strtolower($firstName . '.' . $lastName . $i . '@test.com');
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
            'password' => 'test123', // Tüm test müşterileri için aynı şifre
            'role' => 'customer',
            'full_name' => $fullName,
            'phone' => $phone
        ]);
        
        // Müşteri kaydı oluştur (bireysel)
        $customerId = $customerModel->create($userId, [
            'registration_type' => 'individual'
        ]);
        
        // Rastgele ilçe seç
        $districtIndex = $i % count($districts); // İlçeleri döngüsel olarak dağıt
        $district = $districts[$districtIndex];
        $districtName = $district['name'];
        
        // Rastgele sokak
        $street = $streets[array_rand($streets)];
        $buildingNumber = rand(1, 200);
        $apartmentNumber = rand(1, 50);
        
        // Adres oluştur
        $addressLine1 = $street . ' Caddesi No:' . $buildingNumber;
        $addressLine2 = 'Daire:' . $apartmentNumber;
        
        // Posta kodu
        $postalCode = '34' . str_pad(rand(100, 999), 3, '0', STR_PAD_LEFT);
        
        // Adres ekle
        $db->insert(
            "INSERT INTO customer_addresses 
            (customer_id, title, address_line1, address_line2, district, city, postal_code, contact_name, contact_phone, is_default) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $customerId,
                'Ev Adresi',
                $addressLine1,
                $addressLine2,
                $districtName,
                'İstanbul',
                $postalCode,
                $fullName,
                $phone,
                1 // Varsayılan adres
            ]
        );
        
        $created++;
        
    } catch (Exception $e) {
        $errors[] = "Müşteri $i oluşturulurken hata: " . $e->getMessage();
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Test Müşterileri Oluşturuldu</title>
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
    <h1>Test Müşterileri Oluşturuldu</h1>
    
    <div class="success">
        <?= $created ?> müşteri başarıyla oluşturuldu!
    </div>
    
    <div class="info">
        <h3>Bilgiler:</h3>
        <ul>
            <li>Tüm müşteriler için şifre: <strong>test123</strong></li>
            <li>E-posta formatı: isim.soyisim{numara}@test.com</li>
            <li>Her müşteriye kayıtlı adres eklendi</li>
            <li>İlçeler müşterilere döngüsel olarak dağıtıldı</li>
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
        <a href="<?= url('admin/customers.php') ?>">Müşteriler sayfasına git</a> | 
        <a href="<?= url('dashboard.php') ?>">Ana sayfaya dön</a>
    </p>
</body>
</html>
