<?php
/**
 * Logo Silme Scripti
 * Veritabanından logo ayarını ve logo dosyalarını siler
 */

require_once dirname(__DIR__) . '/config/config.php';

$db = Database::getInstance();

try {
    // Veritabanından logo ayarını sil
    $db->execute("DELETE FROM settings WHERE setting_key = 'logo_path'");
    echo "✓ Veritabanından logo ayarı silindi.\n";
    
    // Logo dosyalarını sil
    $logoDir = ROOT_PATH . '/public/assets/images/logo';
    if (file_exists($logoDir)) {
        $oldLogos = glob($logoDir . '/logo.*');
        $deletedCount = 0;
        foreach ($oldLogos as $oldLogo) {
            if (file_exists($oldLogo)) {
                unlink($oldLogo);
                $deletedCount++;
                echo "✓ Logo dosyası silindi: " . basename($oldLogo) . "\n";
            }
        }
        if ($deletedCount === 0) {
            echo "ℹ Silinecek logo dosyası bulunamadı.\n";
        }
    } else {
        echo "ℹ Logo klasörü bulunamadı.\n";
    }
    
    echo "\n✅ Logo başarıyla kaldırıldı!\n";
} catch (Exception $e) {
    echo "❌ Hata: " . $e->getMessage() . "\n";
    exit(1);
}
