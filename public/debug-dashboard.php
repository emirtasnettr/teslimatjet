<?php
/**
 * Dashboard Debug Script
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "<pre style='background:#1a1a2e;color:#fff;padding:20px;font-size:14px;'>";
echo "Dashboard Debug\n";
echo "==================\n\n";

try {
    echo "1. Config yükleniyor...\n";
    require_once dirname(__DIR__) . '/config/config.php';
    echo "   OK Config OK\n\n";
    
    echo "2. Session kontrol...\n";
    echo "   user_id: " . ($_SESSION['user_id'] ?? 'YOK') . "\n";
    echo "   user_role: " . ($_SESSION['user_role'] ?? 'YOK') . "\n";
    echo "   user_email: " . ($_SESSION['user_email'] ?? 'YOK') . "\n";
    echo "   user_name: " . ($_SESSION['user_name'] ?? 'YOK') . "\n\n";
    
    if (!isset($_SESSION['user_id'])) {
        echo "HATA: Giriş yapılmamış! Önce login olun.\n";
        echo "</pre>";
        echo "<a href='login.php'>Giriş Yap</a>";
        exit;
    }
    
    $role = $_SESSION['user_role'] ?? '';
    echo "3. Role: {$role}\n\n";
    
    if (empty($role)) {
        echo "UYARI: Role boş! Session düzgün oluşmamış.\n";
        echo "   Çözüm: Çıkış yapıp tekrar giriş yapın.\n\n";
    }
    
    $db = Database::getInstance();
    
    if ($role === 'admin') {
        echo "4. Admin Dashboard test ediliyor...\n\n";
        
        // Test queries
        echo "   Toplam kullanıcı sorgusu...\n";
        $totalUsers = $db->fetchOne("SELECT COUNT(*) as count FROM users");
        echo "   OK Toplam kullanıcı: " . ($totalUsers['count'] ?? 0) . "\n";
        
        echo "   Toplam kurye sorgusu...\n";
        $totalCouriers = $db->fetchOne("SELECT COUNT(*) as count FROM couriers");
        echo "   OK Toplam kurye: " . ($totalCouriers['count'] ?? 0) . "\n";
        
        echo "   Toplam müşteri sorgusu...\n";
        $totalCustomers = $db->fetchOne("SELECT COUNT(*) as count FROM customers");
        echo "   OK Toplam müşteri: " . ($totalCustomers['count'] ?? 0) . "\n";
        
        echo "   Toplam teslimat sorgusu...\n";
        $totalDeliveries = $db->fetchOne("SELECT COUNT(*) as count FROM deliveries");
        echo "   OK Toplam teslimat: " . ($totalDeliveries['count'] ?? 0) . "\n";
        
        echo "   Bugünkü teslimat sorgusu...\n";
        $todayDeliveries = $db->fetchOne("SELECT COUNT(*) as count FROM deliveries WHERE DATE(created_at) = CURDATE()");
        echo "   OK Bugünkü teslimat: " . ($todayDeliveries['count'] ?? 0) . "\n";
        
        echo "   Son teslimatlar sorgusu...\n";
        $recentDeliveries = $db->fetchAll("
            SELECT d.*, c.company_name as customer_company 
            FROM deliveries d 
            LEFT JOIN customers c ON d.customer_id = c.id 
            ORDER BY d.created_at DESC 
            LIMIT 5
        ");
        echo "   OK Son teslimatlar: " . count($recentDeliveries) . " adet\n";
        
        echo "\nOK Admin dashboard sorguları başarılı!\n";
        
    } elseif ($role === 'courier') {
        echo "4. Kurye Dashboard test ediliyor...\n\n";
        
        echo "   Courier model yükleniyor...\n";
        $courierModel = new Courier();
        echo "   OK Courier model OK\n";
        
        echo "   Kurye bilgisi alınıyor (user_id: {$_SESSION['user_id']})...\n";
        $courier = $courierModel->findByUserId($_SESSION['user_id']);
        
        if (!$courier) {
            echo "   HATA: Kurye kaydı bulunamadı! Couriers tablosunda user_id={$_SESSION['user_id']} yok.\n";
            echo "\n   Çözüm: setup-accounts.php scriptini tekrar çalıştırın.\n";
        } else {
            echo "   OK Kurye bulundu (ID: {$courier['id']})\n";
            
            echo "   Aktif teslimatlar sorgusu...\n";
            $activeDeliveries = $db->fetchAll(
                "SELECT * FROM deliveries WHERE courier_id = ? AND status IN ('assigned', 'on_way_pickup', 'on_way_delivery')",
                [$courier['id']]
            );
            echo "   OK Aktif teslimatlar: " . count($activeDeliveries) . " adet\n";
        }
        
        echo "\nOK Kurye dashboard sorguları başarılı!\n";
        
    } elseif ($role === 'customer') {
        echo "4. Müşteri Dashboard test ediliyor...\n\n";
        
        echo "   Customer model yükleniyor...\n";
        $customerModel = new Customer();
        echo "   OK Customer model OK\n";
        
        echo "   Müşteri bilgisi alınıyor (user_id: {$_SESSION['user_id']})...\n";
        $customer = $customerModel->findByUserId($_SESSION['user_id']);
        
        if (!$customer) {
            echo "   HATA: Müşteri kaydı bulunamadı! Customers tablosunda user_id={$_SESSION['user_id']} yok.\n";
        } else {
            echo "   OK Müşteri bulundu (ID: {$customer['id']})\n";
        }
        
    } else {
        echo "HATA: Bilinmeyen role: {$role}\n";
    }
    
    echo "\n==================\n";
    echo "OK Debug tamamlandı!\n";
    echo "</pre>";
    
    echo "<br><a href='dashboard.php' style='padding:10px 20px;background:#1a1a1a;color:#fff;text-decoration:none;border-radius:5px;'>Dashboard'a Git</a>";
    echo " <a href='logout.php' style='padding:10px 20px;background:#dc3545;color:#fff;text-decoration:none;border-radius:5px;margin-left:10px;'>Çıkış Yap</a>";
    
} catch (Exception $e) {
    echo "\nHATA: " . $e->getMessage() . "\n";
    echo "\nDosya: " . $e->getFile() . "\n";
    echo "Satır: " . $e->getLine() . "\n";
    echo "\nStack trace:\n" . $e->getTraceAsString() . "\n";
    echo "</pre>";
}
