<?php
/**
 * Script to delete all delivery records from the database
 * WARNING: This will permanently delete all delivery data!
 */

require_once dirname(__DIR__) . '/config/config.php';

$db = Database::getInstance();

try {
    echo "Teslimat kayıtları siliniyor...\n\n";
    
    // Önce ilişkili tablolardaki kayıt sayılarını göster
    $deliveryStatusHistoryCount = $db->fetchOne("SELECT COUNT(*) as count FROM delivery_status_history")['count'];
    $courierEarningsCount = $db->fetchOne("SELECT COUNT(*) as count FROM courier_earnings")['count'];
    $invoiceDeliveriesCount = $db->fetchOne("SELECT COUNT(*) as count FROM invoice_deliveries")['count'] ?? 0;
    $paymentNotificationsCount = $db->fetchOne("SELECT COUNT(*) as count FROM payment_notifications WHERE delivery_id IS NOT NULL")['count'] ?? 0;
    $deliveriesCount = $db->fetchOne("SELECT COUNT(*) as count FROM deliveries")['count'];
    
    echo "Mevcut kayıt sayıları:\n";
    echo "- Teslimatlar: {$deliveriesCount}\n";
    echo "- Durum Geçmişi: {$deliveryStatusHistoryCount}\n";
    echo "- Kurye Kazançları: {$courierEarningsCount}\n";
    echo "- Fatura Teslimatları: {$invoiceDeliveriesCount}\n";
    echo "- Ödeme Bildirimleri: {$paymentNotificationsCount}\n\n";
    
    if ($deliveriesCount == 0) {
        echo "Silinecek teslimat kaydı bulunmamaktadır.\n";
        exit(0);
    }
    
    // Onay iste
    echo "UYARI: Bu işlem geri alınamaz!\n";
    echo "Tüm teslimat kayıtları ve ilişkili veriler kalıcı olarak silinecektir.\n";
    echo "Devam etmek için 'EVET' yazın: ";
    
    $handle = fopen("php://stdin", "r");
    $line = trim(fgets($handle));
    fclose($handle);
    
    if (strtoupper($line) !== 'EVET') {
        echo "\nİşlem iptal edildi.\n";
        exit(0);
    }
    
    echo "\nSilme işlemi başlatılıyor...\n";
    
    // Foreign key kontrollerini geçici olarak devre dışı bırak
    $db->execute("SET FOREIGN_KEY_CHECKS = 0");
    
    // İlişkili tabloları temizle (CASCADE ile otomatik silinir ama manuel de temizleyelim)
    if ($deliveryStatusHistoryCount > 0) {
        $db->execute("DELETE FROM delivery_status_history");
        echo "✓ delivery_status_history temizlendi\n";
    }
    
    if ($courierEarningsCount > 0) {
        $db->execute("DELETE FROM courier_earnings");
        echo "✓ courier_earnings temizlendi\n";
    }
    
    if ($invoiceDeliveriesCount > 0) {
        $db->execute("DELETE FROM invoice_deliveries");
        echo "✓ invoice_deliveries temizlendi\n";
    }
    
    if ($paymentNotificationsCount > 0) {
        $db->execute("DELETE FROM payment_notifications WHERE delivery_id IS NOT NULL");
        echo "✓ payment_notifications temizlendi\n";
    }
    
    // Ana teslimat tablosunu temizle
    $db->execute("DELETE FROM deliveries");
    echo "✓ deliveries temizlendi\n";
    
    // Foreign key kontrollerini tekrar aktif et
    $db->execute("SET FOREIGN_KEY_CHECKS = 1");
    
    // Sonuçları kontrol et
    $remainingCount = $db->fetchOne("SELECT COUNT(*) as count FROM deliveries")['count'];
    
    echo "\n✓ İşlem tamamlandı!\n";
    echo "Kalan teslimat sayısı: {$remainingCount}\n";
    
} catch (Exception $e) {
    // Foreign key kontrollerini tekrar aktif et (hata durumunda)
    try {
        $db->execute("SET FOREIGN_KEY_CHECKS = 1");
    } catch (Exception $e2) {
        // Ignore
    }
    
    echo "\nHATA: " . $e->getMessage() . "\n";
    echo "İşlem başarısız oldu. Lütfen veritabanı bağlantınızı kontrol edin.\n";
    exit(1);
}
