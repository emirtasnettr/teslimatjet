<?php
/**
 * Test: Teslimat Oluşturma Kontrolü
 */
require_once dirname(__DIR__) . '/config/config.php';

$db = Database::getInstance();

echo "<h1>Teslimat Oluşturma Testi</h1>";

// Son 10 teslimatı kontrol et
echo "<h2>Son 10 Teslimat:</h2>";
$recentDeliveries = $db->fetchAll(
    "SELECT d.*, 
            c.registration_type, c.company_name,
            u.full_name as customer_name, u.email as customer_email
     FROM deliveries d
     LEFT JOIN customers c ON d.customer_id = c.id
     LEFT JOIN users u ON c.user_id = u.id
     ORDER BY d.created_at DESC
     LIMIT 10"
);

echo "<table border='1' cellpadding='10'>";
echo "<tr>
        <th>ID</th>
        <th>Müşteri ID</th>
        <th>Müşteri Adı</th>
        <th>Müşteri Email</th>
        <th>Kayıt Tipi</th>
        <th>Durum</th>
        <th>Ücret</th>
        <th>Ödeme Yöntemi</th>
        <th>Oluşturulma</th>
      </tr>";

foreach ($recentDeliveries as $delivery) {
    echo "<tr>";
    echo "<td>" . ($delivery['id'] ?? 'N/A') . "</td>";
    echo "<td>" . ($delivery['customer_id'] ?? 'N/A') . "</td>";
    echo "<td>" . ($delivery['customer_name'] ?? 'N/A') . "</td>";
    echo "<td>" . ($delivery['customer_email'] ?? 'N/A') . "</td>";
    echo "<td>" . ($delivery['registration_type'] ?? 'N/A') . "</td>";
    echo "<td>" . ($delivery['status'] ?? 'N/A') . "</td>";
    echo "<td>" . ($delivery['delivery_fee'] ?? 'N/A') . "</td>";
    echo "<td>" . ($delivery['payment_method'] ?? 'N/A') . "</td>";
    echo "<td>" . ($delivery['created_at'] ?? 'N/A') . "</td>";
    echo "</tr>";
}

echo "</table>";

// Toplam teslimat sayısı
$totalCount = $db->fetchOne("SELECT COUNT(*) as total FROM deliveries");
echo "<h2>Toplam Teslimat Sayısı: " . ($totalCount['total'] ?? 0) . "</h2>";

// Anonymous customer sayısı
$anonymousCount = $db->fetchOne(
    "SELECT COUNT(*) as total 
     FROM customers c
     WHERE c.registration_type = 'anonymous'"
);
echo "<h2>Anonymous Müşteri Sayısı: " . ($anonymousCount['total'] ?? 0) . "</h2>";

// Anonymous customer'ların teslimatları
$anonymousDeliveries = $db->fetchAll(
    "SELECT d.*, 
            c.registration_type,
            u.full_name as customer_name
     FROM deliveries d
     LEFT JOIN customers c ON d.customer_id = c.id
     LEFT JOIN users u ON c.user_id = u.id
     WHERE c.registration_type = 'anonymous'
     ORDER BY d.created_at DESC
     LIMIT 10"
);

echo "<h2>Anonymous Müşteri Teslimatları:</h2>";
echo "<table border='1' cellpadding='10'>";
echo "<tr>
        <th>ID</th>
        <th>Müşteri Adı</th>
        <th>Durum</th>
        <th>Ücret</th>
        <th>Oluşturulma</th>
      </tr>";

foreach ($anonymousDeliveries as $delivery) {
    echo "<tr>";
    echo "<td>" . ($delivery['id'] ?? 'N/A') . "</td>";
    echo "<td>" . ($delivery['customer_name'] ?? 'N/A') . "</td>";
    echo "<td>" . ($delivery['status'] ?? 'N/A') . "</td>";
    echo "<td>" . ($delivery['delivery_fee'] ?? 'N/A') . "</td>";
    echo "<td>" . ($delivery['created_at'] ?? 'N/A') . "</td>";
    echo "</tr>";
}

echo "</table>";

// Veritabanı şeması kontrolü
echo "<h2>Deliveries Tablosu Şeması:</h2>";
$columns = $db->fetchAll("SHOW COLUMNS FROM deliveries");
echo "<table border='1' cellpadding='10'>";
echo "<tr><th>Alan</th><th>Tip</th><th>Null</th><th>Key</th><th>Default</th></tr>";
foreach ($columns as $col) {
    echo "<tr>";
    echo "<td>" . ($col['Field'] ?? 'N/A') . "</td>";
    echo "<td>" . ($col['Type'] ?? 'N/A') . "</td>";
    echo "<td>" . ($col['Null'] ?? 'N/A') . "</td>";
    echo "<td>" . ($col['Key'] ?? 'N/A') . "</td>";
    echo "<td>" . ($col['Default'] ?? 'N/A') . "</td>";
    echo "</tr>";
}
echo "</table>";
