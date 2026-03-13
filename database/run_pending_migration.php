<?php
/**
 * Migration: Add 'pending' status to deliveries table
 * Run this file to update the database schema
 */

require_once dirname(__DIR__) . '/config/config.php';

$db = Database::getInstance();

try {
    echo "Migration başlatılıyor...\n";
    
    // Update deliveries table
    $db->execute("ALTER TABLE `deliveries` 
                  MODIFY COLUMN `status` enum('pending','planned','assigned','on_way_pickup','on_way_delivery','delivered','cancelled') NOT NULL DEFAULT 'pending'");
    echo "✓ deliveries tablosu güncellendi\n";
    
    // Update delivery_status_history table
    $db->execute("ALTER TABLE `delivery_status_history` 
                  MODIFY COLUMN `status` enum('pending','planned','assigned','on_way_pickup','on_way_delivery','delivered','cancelled') NOT NULL");
    echo "✓ delivery_status_history tablosu güncellendi\n";
    
    echo "\nMigration başarıyla tamamlandı!\n";
    echo "Artık yeni teslimatlar 'pending' durumunda oluşturulacak ve admin/operasyon onayından geçecek.\n";
    
} catch (Exception $e) {
    echo "HATA: " . $e->getMessage() . "\n";
    echo "Migration başarısız oldu. Lütfen veritabanı bağlantınızı kontrol edin.\n";
    exit(1);
}
