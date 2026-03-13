<?php
/**
 * Migration Script: Add bank_accounts and payment_notifications tables
 * 
 * Bu script bank_accounts ve payment_notifications tablolarını oluşturur.
 * 
 * Kullanım: Tarayıcıdan şu adresi açın:
 * http://localhost:5823/run-bank-migration.php
 */

require_once dirname(__DIR__) . '/config/config.php';

header('Content-Type: text/html; charset=utf-8');

?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bank Accounts Migration</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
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
        h1 {
            color: #333;
            border-bottom: 3px solid #1a1a1a;
            padding-bottom: 10px;
        }
        .success {
            color: #10b981;
            background: #d1fae5;
            padding: 15px;
            border-radius: 8px;
            margin: 10px 0;
            border-left: 4px solid #10b981;
        }
        .error {
            color: #ef4444;
            background: #fee2e2;
            padding: 15px;
            border-radius: 8px;
            margin: 10px 0;
            border-left: 4px solid #ef4444;
        }
        .info {
            color: #3b82f6;
            background: #dbeafe;
            padding: 15px;
            border-radius: 8px;
            margin: 10px 0;
            border-left: 4px solid #3b82f6;
        }
        .warning {
            color: #f59e0b;
            background: #fef3c7;
            padding: 15px;
            border-radius: 8px;
            margin: 10px 0;
            border-left: 4px solid #f59e0b;
        }
        pre {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            overflow-x: auto;
            border: 1px solid #e2e8f0;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔧 Bank Accounts Migration</h1>
        <p><strong>Migration:</strong> Add bank_accounts and payment_notifications tables</p>
        
        <?php
        try {
            $db = Database::getInstance();
            $pdo = $db->getConnection();
            
            // Tabloların var olup olmadığını kontrol et
            $checkBankAccounts = $pdo->query("SHOW TABLES LIKE 'bank_accounts'");
            $bankAccountsExists = $checkBankAccounts->rowCount() > 0;
            
            $checkPaymentNotifications = $pdo->query("SHOW TABLES LIKE 'payment_notifications'");
            $paymentNotificationsExists = $checkPaymentNotifications->rowCount() > 0;
            
            if ($bankAccountsExists && $paymentNotificationsExists) {
                echo '<div class="info">';
                echo '✓ bank_accounts ve payment_notifications tabloları zaten mevcut. Migration gerekli değil.';
                echo '</div>';
            } else {
                echo '<div class="warning">';
                echo '⚠ Tablolar bulunamadı. Migration başlatılıyor...';
                echo '</div>';
                
                // Migration SQL'ini oku
                $migrationFile = dirname(__DIR__) . '/database/migrations/add_bank_accounts_and_payment_notifications.sql';
                
                if (!file_exists($migrationFile)) {
                    throw new Exception("Migration dosyası bulunamadı: " . $migrationFile);
                }
                
                $sql = file_get_contents($migrationFile);
                
                // SQL'i temizle ve satırlara ayır
                $sql = preg_replace('/--.*$/m', '', $sql); // Yorumları kaldır
                $sql = preg_replace('/\/\*.*?\*\//s', '', $sql); // Çok satırlı yorumları kaldır
                $statements = array_filter(array_map('trim', explode(';', $sql)));
                
                $successCount = 0;
                $errorCount = 0;
                
                foreach ($statements as $statement) {
                    if (empty($statement)) {
                        continue;
                    }
                    
                    try {
                        // SET veya USE komutlarını atla
                        if (preg_match('/^\s*(SET|USE)\s+/i', $statement)) {
                            continue;
                        }
                        
                        $pdo->exec($statement);
                        $successCount++;
                        
                        echo '<div class="success">';
                        echo '✓ SQL başarıyla çalıştırıldı:<br>';
                        echo '<pre>' . htmlspecialchars(substr($statement, 0, 200)) . (strlen($statement) > 200 ? '...' : '') . '</pre>';
                        echo '</div>';
                        
                    } catch (PDOException $e) {
                        // Duplicate table hatasını yok say
                        if ($e->getCode() == 1050 || strpos($e->getMessage(), 'already exists') !== false) {
                            echo '<div class="info">';
                            echo 'ℹ Tablo zaten mevcut (duplicate table): ' . htmlspecialchars(substr($statement, 0, 100)) . '...';
                            echo '</div>';
                            $successCount++;
                        } 
                        // Duplicate column hatasını yok say
                        elseif ($e->getCode() == 1060 || strpos($e->getMessage(), 'Duplicate column') !== false) {
                            echo '<div class="info">';
                            echo 'ℹ Kolon zaten mevcut (duplicate column): ' . htmlspecialchars(substr($statement, 0, 100)) . '...';
                            echo '</div>';
                            $successCount++;
                        }
                        // Data truncated uyarısını yok say
                        elseif ($e->getCode() == 1265 || strpos($e->getMessage(), 'Data truncated') !== false) {
                            echo '<div class="warning">';
                            echo '⚠ Data truncated uyarısı (göz ardı edildi): ' . htmlspecialchars($e->getMessage());
                            echo '</div>';
                            $successCount++;
                        }
                        else {
                            $errorCount++;
                            echo '<div class="error">';
                            echo '✗ SQL hatası:<br>';
                            echo '<pre>' . htmlspecialchars($statement) . '</pre>';
                            echo '<strong>Hata:</strong> ' . htmlspecialchars($e->getMessage());
                            echo '</div>';
                        }
                    }
                }
                
                // Son kontrol
                $checkBankAccountsAfter = $pdo->query("SHOW TABLES LIKE 'bank_accounts'");
                $bankAccountsExistsAfter = $checkBankAccountsAfter->rowCount() > 0;
                
                $checkPaymentNotificationsAfter = $pdo->query("SHOW TABLES LIKE 'payment_notifications'");
                $paymentNotificationsExistsAfter = $checkPaymentNotificationsAfter->rowCount() > 0;
                
                if ($bankAccountsExistsAfter && $paymentNotificationsExistsAfter) {
                    echo '<div class="success">';
                    echo '<h2>✅ Migration Başarılı!</h2>';
                    echo '<p>bank_accounts ve payment_notifications tabloları başarıyla oluşturuldu.</p>';
                    echo '<p><strong>Başarılı:</strong> ' . $successCount . ' | <strong>Hata:</strong> ' . $errorCount . '</p>';
                    echo '</div>';
                } else {
                    echo '<div class="error">';
                    echo '<h2>❌ Migration Başarısız</h2>';
                    echo '<p>Bazı tablolar oluşturulamadı. Lütfen hataları kontrol edin.</p>';
                    echo '<p>bank_accounts: ' . ($bankAccountsExistsAfter ? '✓' : '✗') . '</p>';
                    echo '<p>payment_notifications: ' . ($paymentNotificationsExistsAfter ? '✓' : '✗') . '</p>';
                    echo '</div>';
                }
            }
            
        } catch (Exception $e) {
            echo '<div class="error">';
            echo '<h2>❌ Hata Oluştu</h2>';
            echo '<p><strong>Hata:</strong> ' . htmlspecialchars($e->getMessage()) . '</p>';
            echo '<p><strong>Dosya:</strong> ' . htmlspecialchars($e->getFile()) . '</p>';
            echo '<p><strong>Satır:</strong> ' . $e->getLine() . '</p>';
            echo '</div>';
        }
        ?>
        
        <div style="margin-top: 30px; padding-top: 20px; border-top: 2px solid #e2e8f0;">
            <p><a href="<?= url('dashboard.php') ?>" style="color: #1a1a1a; text-decoration: none; font-weight: 600;">← Ana Sayfaya Dön</a></p>
        </div>
    </div>
</body>
</html>
