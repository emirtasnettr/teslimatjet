<?php
/**
 * Teslimat Sorgula - Misafir Müşteriler İçin
 */
require_once dirname(__DIR__) . '/config/config.php';

$db = Database::getInstance();

// Ayarlardan verileri al
$siteTitle = 'Point Kurye';

try {
    $titleSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'site_title'");
    if ($titleSetting && !empty($titleSetting['setting_value'])) {
        $siteTitle = $titleSetting['setting_value'];
    }
} catch (Exception $e) {
    // Hata durumunda varsayılan değerler kullanılacak
}

$deliveries = [];
$phone = '';
$error = '';
$searched = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone = trim($_POST['phone'] ?? '');
    
    if (empty($phone)) {
        $error = 'Lütfen telefon numaranızı giriniz.';
    } else {
        // Telefon numarasını temizle (sadece rakamlar)
        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
        
        if (strlen($cleanPhone) < 10) {
            $error = 'Lütfen geçerli bir telefon numarası giriniz.';
        } else {
            try {
                // Telefon numarasını temizleme fonksiyonu için SQL
                // Telefon numarası ile teslimatları bul (müşteri telefonu veya teslimat telefonu)
                $deliveries = $db->fetchAll(
                    "SELECT DISTINCT d.*, 
                            dt.name as delivery_type_name,
                            dt.icon as delivery_type_icon,
                            cou_u.full_name as courier_name,
                            u.full_name as customer_name
                     FROM deliveries d
                     LEFT JOIN customers c ON d.customer_id = c.id
                     LEFT JOIN users u ON c.user_id = u.id
                     LEFT JOIN delivery_types dt ON d.delivery_type_id = dt.id
                     LEFT JOIN couriers cou ON d.courier_id = cou.id
                     LEFT JOIN users cou_u ON cou.user_id = cou_u.id
                     WHERE REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(u.phone, ''), ' ', ''), '-', ''), '(', ''), ')', '') = ?
                        OR REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(d.pickup_contact_phone, ''), ' ', ''), '-', ''), '(', ''), ')', '') = ?
                        OR REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(d.delivery_contact_phone, ''), ' ', ''), '-', ''), '(', ''), ')', '') = ?
                     ORDER BY d.created_at DESC
                     LIMIT 5",
                    [$cleanPhone, $cleanPhone, $cleanPhone]
                );
                
                if (!empty($deliveries)) {
                    $searched = true;
                } else {
                    $error = 'Bu telefon numarası ile kayıtlı teslimat bulunamadı.';
                    $searched = true;
                }
            } catch (Exception $e) {
                $error = 'Bir hata oluştu. Lütfen tekrar deneyin.';
            }
        }
    }
}

// Durum çevirileri
$statusLabels = [
    'pending' => 'Onay Bekliyor',
    'planned' => 'Planlandı',
    'assigned' => 'Kuryeye Atandı',
    'on_way_pickup' => 'Alıma Gidiyor',
    'on_way_delivery' => 'Teslimata Gidiyor',
    'delivered' => 'Teslim Edildi',
    'cancelled' => 'İptal Edildi'
];

$statusColors = [
    'pending' => 'warning',
    'planned' => 'info',
    'assigned' => 'primary',
    'on_way_pickup' => 'primary',
    'on_way_delivery' => 'primary',
    'delivered' => 'success',
    'cancelled' => 'danger'
];

?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title>Teslimat Sorgula - <?= e($siteTitle) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
    <style>
        :root {
            --primary-blue: #1a4ba0;
            --white: #ffffff;
            --black: #1a1a1a;
            --gray-50: #f8fafc;
            --gray-100: #f1f5f9;
            --gray-200: #e2e8f0;
            --gray-300: #cbd5e1;
            --gray-400: #94a3b8;
            --gray-500: #64748b;
            --gray-600: #475569;
            --gray-700: #334155;
        }
        
        body {
            font-family: 'Montserrat', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: #f8f9fa;
            padding-top: 0;
        }
        
        
        /* Content Container */
        .new-delivery-form-container {
            max-width: 900px;
            margin: 2rem auto;
            padding: 0 2rem;
        }
        
        .new-delivery-header {
            max-width: 900px !important;
            margin: 2rem auto 20px !important;
            padding: 0 2rem !important;
            background: none !important;
            border-radius: 0 !important;
            position: relative;
        }
        
        .new-delivery-header-content {
            background: linear-gradient(135deg, #1a1a1a 0%, #0d0d0d 100%) !important;
            border-radius: 12px !important;
            padding: 15px 20px !important;
            padding-right: 70px !important;
            position: relative;
            overflow: hidden;
            width: 100%;
            box-sizing: border-box;
            margin: 0;
        }
        
        .new-delivery-header::before {
            display: none !important;
        }
        
        .back-to-home-btn {
            position: absolute;
            right: 20px;
            top: 50%;
            transform: translateY(-50%);
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 8px;
            color: white;
            text-decoration: none;
            transition: all 0.3s ease;
            z-index: 2;
        }
        
        .back-to-home-btn:hover {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            transform: translateY(-50%) translateX(3px);
        }
        
        .step-number i {
            font-size: 1.1rem;
        }
        
        @media (max-width: 768px) {
            .new-delivery-form-container {
                padding: 0 1rem;
            }
            
            .new-delivery-header {
                padding: 0 1rem;
            }
            
            .new-delivery-header-content {
                padding: 15px 20px;
                padding-right: 60px !important;
            }
            
            .back-to-home-btn {
                right: 12px;
                width: 36px;
                height: 36px;
            }
            
            .alert {
                padding: 0 1rem !important;
            }
        }
    </style>
</head>
<body>

<!-- Modern Page Header -->
<div class="new-delivery-header">
    <div class="new-delivery-header-content">
        <a href="<?= url('landing.php') ?>" class="back-to-home-btn" title="Ana Sayfaya Dön">
            <i class="fas fa-arrow-left"></i>
        </a>
        <div class="new-delivery-icon">
            <i class="fas fa-search"></i>
        </div>
        <div class="new-delivery-title">
            <h1>Teslimat Sorgula</h1>
            <p>Telefon numaranız ile teslimatlarınızı sorgulayın</p>
        </div>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show" style="max-width: 900px; margin: 0 auto 20px; padding: 0 2rem; background: #dc3545 !important; background-color: #dc3545 !important; color: #ffffff !important; border: none !important; box-shadow: 0 2px 8px rgba(220, 53, 69, 0.3);">
        <i class="fas fa-exclamation-circle me-2"></i><strong style="color: #ffffff !important;"><?= e($error) ?></strong>
        <button type="button" class="btn-close" data-bs-dismiss="alert" style="filter: brightness(0) invert(1); opacity: 1;"></button>
    </div>
<?php endif; ?>

<div class="new-delivery-form-container">
    <!-- Sorgulama Formu -->
    <div class="form-step-card">
        <div class="form-step-header">
            <div class="step-number"><i class="fas fa-question-circle"></i></div>
            <div class="step-info">
                <h3>Telefon Numarası</h3>
                <p>Teslimat sorgulamak için telefon numaranızı giriniz</p>
            </div>
        </div>
        <div class="form-step-body">
            <form method="POST" action="<?= e(url('track-delivery.php')) ?>">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <div class="row">
                    <div class="col-md-8">
                        <label for="phone" class="form-label">
                            <i class="fas fa-phone text-primary"></i> Telefon Numarası <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control" id="phone" name="phone" 
                               placeholder='Başında " 0 " olmadan yazınız.' value="<?= e($phone) ?>" required>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100" style="padding: 12px;">
                            <i class="fas fa-search me-2"></i>Sorgula
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Teslimat Listesi -->
    <?php if ($searched && !empty($deliveries)): ?>
        <div class="form-step-card">
            <div class="form-step-header">
                <div class="step-number"><i class="fas fa-list-alt"></i></div>
                <div class="step-info">
                    <h3>Teslimatlarınız</h3>
                    <p>Son 5 teslimat talebiniz</p>
                </div>
            </div>
            <div class="form-step-body">
                <div class="delivery-list">
                    <?php foreach ($deliveries as $delivery): ?>
                        <div class="delivery-item-card">
                            <div class="delivery-item-header">
                                <div class="delivery-item-info">
                                    <div class="delivery-item-id">
                                        <i class="fas fa-hashtag"></i>
                                        <strong>#<?= $delivery['id'] ?></strong>
                                    </div>
                                    <div class="delivery-item-date">
                                        <i class="fas fa-calendar"></i>
                                        <?= date('d.m.Y H:i', strtotime($delivery['created_at'])) ?>
                                    </div>
                                </div>
                                <div class="delivery-item-status">
                                    <span class="badge bg-<?= $statusColors[$delivery['status']] ?? 'secondary' ?>">
                                        <?= $statusLabels[$delivery['status']] ?? $delivery['status'] ?>
                                    </span>
                                </div>
                            </div>
                            
                            <div class="delivery-item-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <div class="delivery-route-item">
                                            <div class="route-label">
                                                <i class="fas fa-map-marker-alt text-danger"></i>
                                                <strong>Alım Adresi</strong>
                                            </div>
                                            <div class="route-value">
                                                <?= e($delivery['pickup_address_manual'] ?? 'Adres bilgisi yok') ?>
                                            </div>
                                            <?php if ($delivery['pickup_district']): ?>
                                                <div class="route-district">
                                                    <i class="fas fa-map-pin"></i> <?= e($delivery['pickup_district']) ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="delivery-route-item">
                                            <div class="route-label">
                                                <i class="fas fa-map-marker-alt text-success"></i>
                                                <strong>Teslimat Adresi</strong>
                                            </div>
                                            <div class="route-value">
                                                <?= e($delivery['delivery_address_manual'] ?? 'Adres bilgisi yok') ?>
                                            </div>
                                            <?php if ($delivery['delivery_district']): ?>
                                                <div class="route-district">
                                                    <i class="fas fa-map-pin"></i> <?= e($delivery['delivery_district']) ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="delivery-item-details">
                                    <div class="row g-3 mt-2">
                                        <div class="col-md-4">
                                            <div class="detail-item">
                                                <i class="fas fa-money-bill-wave text-primary"></i>
                                                <span class="detail-label">Ücret:</span>
                                                <span class="detail-value"><?= formatMoney($delivery['delivery_fee']) ?></span>
                                            </div>
                                        </div>
                                        <?php if ($delivery['courier_name']): ?>
                                        <div class="col-md-4">
                                            <div class="detail-item">
                                                <i class="fas fa-motorcycle text-primary"></i>
                                                <span class="detail-label">Kurye:</span>
                                                <span class="detail-value"><?= e($delivery['courier_name']) ?></span>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        <?php if ($delivery['delivery_type_name']): ?>
                                        <div class="col-md-4">
                                            <div class="detail-item">
                                                <i class="fas fa-clock text-primary"></i>
                                                <span class="detail-label">Tip:</span>
                                                <span class="detail-value"><?= e($delivery['delivery_type_name']) ?></span>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php elseif ($searched && empty($deliveries)): ?>
        <div class="form-step-card">
            <div class="form-step-body text-center py-5">
                <i class="fas fa-inbox fa-3x text-danger mb-3"></i>
                <p class="text-danger fw-bold">Bu telefon numarası ile kayıtlı teslimat bulunamadı.</p>
            </div>
        </div>
    <?php endif; ?>
</div>

<style>
.delivery-list {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.delivery-item-card {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 1.25rem;
    transition: all 0.3s ease;
}

.delivery-item-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    transform: translateY(-2px);
}

.delivery-item-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1rem;
    padding-bottom: 1rem;
    border-bottom: 1px solid #e2e8f0;
}

.delivery-item-info {
    display: flex;
    align-items: center;
    gap: 1.5rem;
    flex-wrap: wrap;
}

.delivery-item-id {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 1rem;
    color: #1a1a1a;
}

.delivery-item-date {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.875rem;
    color: #64748b;
}

.delivery-item-status .badge {
    font-size: 0.875rem;
    padding: 0.5rem 1rem;
    font-weight: 600;
}

.delivery-route-item {
    background: white;
    padding: 1rem;
    border-radius: 8px;
    border: 1px solid #e2e8f0;
}

.route-label {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 0.5rem;
    font-size: 0.875rem;
    color: #64748b;
}

.route-value {
    font-size: 0.95rem;
    color: #1e293b;
    font-weight: 500;
    margin-bottom: 0.25rem;
}

.route-district {
    display: flex;
    align-items: center;
    gap: 0.25rem;
    font-size: 0.8rem;
    color: #94a3b8;
}

.delivery-item-details {
    margin-top: 1rem;
    padding-top: 1rem;
    border-top: 1px solid #e2e8f0;
}

.detail-item {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.875rem;
}

.detail-label {
    color: #64748b;
}

.detail-value {
    color: #1a1a1a;
    font-weight: 600;
}

@media (max-width: 768px) {
    .delivery-item-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 1rem;
    }
    
    .delivery-item-info {
        flex-direction: column;
        gap: 0.75rem;
        align-items: flex-start;
    }
}
</style>

<script>
// Telefon numarası formatlaması
document.addEventListener('DOMContentLoaded', function() {
    const phoneInput = document.getElementById('phone');
    if (phoneInput) {
        phoneInput.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length > 0) {
                if (value.length <= 3) {
                    value = value;
                } else if (value.length <= 6) {
                    value = value.slice(0, 3) + ' ' + value.slice(3);
                } else if (value.length <= 8) {
                    value = value.slice(0, 3) + ' ' + value.slice(3, 6) + ' ' + value.slice(6);
                } else {
                    value = value.slice(0, 3) + ' ' + value.slice(3, 6) + ' ' + value.slice(6, 8) + ' ' + value.slice(8, 10);
                }
            }
            e.target.value = value;
        });
    }
});

</script>

    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
