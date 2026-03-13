<?php
/**
 * Landing Page - Ana Sayfa
 */
require_once dirname(__DIR__) . '/config/config.php';

$db = Database::getInstance();

// Ayarlardan verileri al
$siteTitle = 'Point Kurye';
$whatsappNumber = null;
$heroTitle = 'Hızlı ve Güvenilir Teslimat Hizmeti';
$heroSubtitle = 'İstanbul genelinde 7/24 hızlı teslimat çözümleri';
$heroImage = null;
$serviceImage1 = null;
$serviceImage2 = null;
$serviceImage3 = null;
$serviceImage4 = null;
$serviceImage5 = null;
$serviceImage6 = null;
$aboutImage = null;
$featuresImage = null;
$clientImage1 = null;
$clientImage2 = null;
$clientImage3 = null;
$clientImage4 = null;
$clientImage5 = null;
$clientImage6 = null;
$clientImage7 = null;
$clientImage8 = null;
$clientImage9 = null;
$clientImage10 = null;

try {
    $titleSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'site_title'");
    if ($titleSetting && !empty($titleSetting['setting_value'])) {
        $siteTitle = $titleSetting['setting_value'];
    }
    
    $heroTitleSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'landing_hero_title'");
    if ($heroTitleSetting && !empty($heroTitleSetting['setting_value'])) {
        $heroTitle = $heroTitleSetting['setting_value'];
    }
    
    $heroSubtitleSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'landing_hero_subtitle'");
    if ($heroSubtitleSetting && !empty($heroSubtitleSetting['setting_value'])) {
        $heroSubtitle = $heroSubtitleSetting['setting_value'];
    }
    
    // Görselleri al
    $heroImageSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'landing_hero_image'");
    if ($heroImageSetting && !empty($heroImageSetting['setting_value']) && file_exists(ROOT_PATH . '/public/' . $heroImageSetting['setting_value'])) {
        $heroImage = $heroImageSetting['setting_value'];
    }
    
    $serviceImage1Setting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'landing_service_image_1'");
    if ($serviceImage1Setting && !empty($serviceImage1Setting['setting_value']) && file_exists(ROOT_PATH . '/public/' . $serviceImage1Setting['setting_value'])) {
        $serviceImage1 = $serviceImage1Setting['setting_value'];
    }
    
    $serviceImage2Setting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'landing_service_image_2'");
    if ($serviceImage2Setting && !empty($serviceImage2Setting['setting_value']) && file_exists(ROOT_PATH . '/public/' . $serviceImage2Setting['setting_value'])) {
        $serviceImage2 = $serviceImage2Setting['setting_value'];
    }
    
    $serviceImage3Setting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'landing_service_image_3'");
    if ($serviceImage3Setting && !empty($serviceImage3Setting['setting_value']) && file_exists(ROOT_PATH . '/public/' . $serviceImage3Setting['setting_value'])) {
        $serviceImage3 = $serviceImage3Setting['setting_value'];
    }
    
    $serviceImage4Setting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'landing_service_image_4'");
    if ($serviceImage4Setting && !empty($serviceImage4Setting['setting_value']) && file_exists(ROOT_PATH . '/public/' . $serviceImage4Setting['setting_value'])) {
        $serviceImage4 = $serviceImage4Setting['setting_value'];
    }
    
    $serviceImage5Setting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'landing_service_image_5'");
    if ($serviceImage5Setting && !empty($serviceImage5Setting['setting_value']) && file_exists(ROOT_PATH . '/public/' . $serviceImage5Setting['setting_value'])) {
        $serviceImage5 = $serviceImage5Setting['setting_value'];
    }
    
    $serviceImage6Setting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'landing_service_image_6'");
    if ($serviceImage6Setting && !empty($serviceImage6Setting['setting_value']) && file_exists(ROOT_PATH . '/public/' . $serviceImage6Setting['setting_value'])) {
        $serviceImage6 = $serviceImage6Setting['setting_value'];
    }
    
    $aboutImageSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'landing_about_image'");
    if ($aboutImageSetting && !empty($aboutImageSetting['setting_value']) && file_exists(ROOT_PATH . '/public/' . $aboutImageSetting['setting_value'])) {
        $aboutImage = $aboutImageSetting['setting_value'];
    }
    
    $featuresImageSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'landing_features_image'");
    if ($featuresImageSetting && !empty($featuresImageSetting['setting_value']) && file_exists(ROOT_PATH . '/public/' . $featuresImageSetting['setting_value'])) {
        $featuresImage = $featuresImageSetting['setting_value'];
    }
    
    // Müşteri görsellerini al
    for ($i = 1; $i <= 10; $i++) {
        $clientImageSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = ?", ['landing_client_image_' . $i]);
        if ($clientImageSetting && !empty($clientImageSetting['setting_value']) && file_exists(ROOT_PATH . '/public/' . $clientImageSetting['setting_value'])) {
            ${'clientImage' . $i} = $clientImageSetting['setting_value'];
        }
    }
    
    // WhatsApp numarasını al
    $whatsappSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'whatsapp_number'");
    if ($whatsappSetting && !empty($whatsappSetting['setting_value'])) {
        $whatsappNumber = $whatsappSetting['setting_value'];
    }
    
    // Kredi kartı logosunu al
    $paymentLogo = null;
    $paymentLogoSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'payment_logo'");
    if ($paymentLogoSetting && !empty($paymentLogoSetting['setting_value']) && file_exists(ROOT_PATH . '/public/' . $paymentLogoSetting['setting_value'])) {
        $paymentLogo = $paymentLogoSetting['setting_value'];
    }
} catch (Exception $e) {
    // Hata durumunda varsayılan değerleri kullan
}

// İstatistikler
$stats = [
    'total_deliveries' => 0,
    'active_couriers' => 0,
    'satisfaction_rate' => 98,
    'avg_delivery_time' => 45
];

try {
    $totalDeliveries = $db->fetchOne("SELECT COUNT(*) as total FROM deliveries WHERE status = 'delivered'");
    if ($totalDeliveries) {
        $stats['total_deliveries'] = number_format($totalDeliveries['total'] ?? 0, 0, ',', '.');
    }
    
    $activeCouriers = $db->fetchOne("SELECT COUNT(*) as total FROM couriers WHERE is_active = 1");
    if ($activeCouriers) {
        $stats['active_couriers'] = $activeCouriers['total'] ?? 0;
    }
} catch (Exception $e) {
    // Hata durumunda varsayılan değerleri kullan
}

?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title><?= e($siteTitle) ?> - Hızlı Teslimat Hizmeti</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --black: #000000;
            --primary-blue: #000000;
            --white: #ffffff;
            --gray-50: #fafafa;
            --gray-100: #f5f5f5;
            --gray-200: #e5e5e5;
            --gray-300: #d4d4d4;
            --gray-400: #a3a3a3;
            --gray-500: #737373;
            --gray-600: #525252;
            --gray-700: #404040;
            --gray-800: #262626;
            --gray-900: #171717;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            color: var(--gray-900);
            background: var(--white);
            line-height: 1.6;
            overflow-x: hidden;
        }
        
        /* Header */
        .header {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            background: var(--white);
            border-bottom: 1px solid var(--gray-200);
            z-index: 1000;
            transition: all 0.3s ease;
        }
        
        .header.scrolled {
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }
        
        .header-content {
            max-width: 1280px;
            margin: 0 auto;
            padding: 1rem 2rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            color: var(--black);
            font-weight: 700;
            font-size: 1.25rem;
            letter-spacing: -0.5px;
        }
        
        .logo img {
            height: 52px;
            width: auto;
        }
        
        .logo-text {
            font-weight: 700;
            font-size: 1.25rem;
            color: var(--black);
        }
        
        .nav-menu {
            display: flex;
            align-items: center;
            gap: 2rem;
            list-style: none;
            margin: 0;
            padding: 0;
        }
        
        .nav-link {
            color: var(--gray-700);
            text-decoration: none;
            font-weight: 500;
            font-size: 0.9375rem;
            transition: color 0.2s ease;
            position: relative;
        }
        
        .nav-link:hover {
            color: var(--black);
        }
        
        .nav-link::after {
            content: '';
            position: absolute;
            bottom: -4px;
            left: 0;
            width: 0;
            height: 2px;
            background: var(--primary-blue);
            transition: width 0.3s ease;
        }
        
        .nav-link:hover::after {
            width: 100%;
        }
        
        .header-actions {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .btn-header-mobile {
            display: none;
        }
        
        .btn {
            padding: 0.625rem 1.5rem;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.9375rem;
            text-decoration: none;
            transition: all 0.2s ease;
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .btn-black {
            background: var(--primary-blue);
            color: var(--white);
        }
        
        .btn-black:hover {
            background: #15408a;
            color: var(--white);
            transform: translateY(-1px);
        }
        
        .btn-outline {
            background: transparent;
            color: var(--gray-700);
            border: 1px solid var(--gray-300);
        }
        
        .btn-outline:hover {
            background: var(--gray-50);
            color: var(--black);
            border-color: var(--primary-blue);
        }
        
        .btn-primary {
            background: var(--primary-blue);
            color: var(--white);
        }
        
        .btn-primary:hover {
            background: #15408a;
            color: var(--white);
            transform: translateY(-1px);
        }
        
        /* Hero Section */
        .hero-wrapper {
            background: linear-gradient(135deg, rgba(26, 75, 160, 0.05) 0%, rgba(25, 153, 203, 0.08) 50%, rgba(26, 75, 160, 0.05) 100%);
            width: 100%;
            position: relative;
            overflow: hidden;
        }
        
        .hero-wrapper::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-image: 
                linear-gradient(90deg, rgba(26, 75, 160, 0.15) 1px, transparent 1px),
                linear-gradient(180deg, rgba(26, 75, 160, 0.15) 1px, transparent 1px),
                linear-gradient(45deg, rgba(25, 153, 203, 0.12) 1px, transparent 1px),
                linear-gradient(-45deg, rgba(25, 153, 203, 0.12) 1px, transparent 1px);
            background-size: 
                60px 60px,
                60px 60px,
                80px 80px,
                80px 80px;
            background-position: 
                0 0,
                0 0,
                0 0,
                0 0;
            pointer-events: none;
            opacity: 0.8;
        }
        
        .hero-wrapper::after {
            content: '';
            position: absolute;
            top: -50%;
            right: -10%;
            width: 600px;
            height: 600px;
            background: radial-gradient(circle, rgba(26, 75, 160, 0.1) 0%, transparent 70%);
            border-radius: 50%;
            pointer-events: none;
        }
        
        .hero {
            padding: 140px 2rem 100px;
            max-width: 1280px;
            margin: 0 auto;
            position: relative;
            z-index: 1;
        }
        
        .hero-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 4rem;
            align-items: center;
        }
        
        .hero-content {
            text-align: left;
            position: relative;
        }
        
        .hero-content::before {
            content: '';
            position: absolute;
            top: -20px;
            left: -20px;
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, rgba(26, 75, 160, 0.08) 0%, rgba(25, 153, 203, 0.12) 100%);
            border-radius: 30% 70% 70% 30% / 30% 30% 70% 70%;
            z-index: -1;
            filter: blur(30px);
        }
        
        .hero-badge {
            display: inline-block;
            padding: 0.5rem 1rem;
            background: linear-gradient(135deg, var(--primary-blue) 0%, #1999CB 100%);
            border-radius: 50px;
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--white);
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 15px rgba(26, 75, 160, 0.25);
        }
        
        .hero-title {
            font-size: 3.5rem;
            font-weight: 500;
            line-height: 1.1;
            background: linear-gradient(135deg, var(--black) 0%, var(--primary-blue) 50%, #1999CB 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 1.5rem;
            letter-spacing: -2px;
            position: relative;
            animation: fadeInUp 0.8s ease-out;
        }
        
        .hero-title strong {
            font-weight: 700;
            background: linear-gradient(135deg, var(--primary-blue) 0%, #1999CB 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        
        .hero-subtitle {
            font-size: 1.25rem;
            color: var(--gray-600);
            line-height: 1.7;
            margin-bottom: 1.5rem;
        }
        
        .hero-subtitle-badge {
            display: inline-block;
            padding: 0.5rem 1rem;
            background: linear-gradient(135deg, #dc2626 0%, #ef4444 100%);
            border-radius: 50px;
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--white);
            margin-bottom: 2.5rem;
            box-shadow: 0 4px 15px rgba(220, 38, 38, 0.3);
            position: relative;
            overflow: hidden;
        }
        
        .hero-subtitle-badge::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.4), transparent);
            animation: shine 3s infinite;
        }
        
        @keyframes shine {
            0% { left: -100%; }
            100% { left: 100%; }
        }
        
        .hero-cta {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }
        
        .hero-cta .btn-black,
        .hero-cta .btn-red {
            font-size: 20px;
            padding: 1rem 2.5rem;
            min-width: 280px;
            height: 56px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .btn-red {
            background: linear-gradient(135deg, #dc2626 0%, #ef4444 100%);
            color: var(--white);
        }
        
        .btn-red:hover {
            background: linear-gradient(135deg, #b91c1c 0%, #dc2626 100%);
            color: var(--white);
            transform: translateY(-1px);
        }
        
        .hero-image-wrapper {
            overflow: hidden;
            background: transparent;
            aspect-ratio: 4/3;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .hero-image-wrapper img {
            width: 110%;
            height: 110%;
            object-fit: contain;
            position: relative;
            z-index: 1;
        }
        
        .hero-image-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: var(--gray-400);
            background: transparent;
        }
        
        .hero-image-placeholder i {
            font-size: 4rem;
            margin-bottom: 1rem;
        }
        
        /* Scrolling Text Section */
        .scrolling-text {
            background: var(--primary-blue);
            color: var(--white);
            padding: 0.625rem 0;
            overflow: hidden;
            position: relative;
            margin-top: -1px;
        }
        
        .scrolling-text-wrapper {
            display: flex;
            white-space: nowrap;
            animation: scroll-left 30s linear infinite;
        }
        
        .scrolling-text-item {
            display: inline-flex;
            align-items: center;
            padding: 0 4rem;
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--white);
        }
        
        .scrolling-text-item::after {
            content: '•';
            margin-left: 4rem;
            color: var(--gray-500);
        }
        
        @keyframes scroll-left {
            0% {
                transform: translateX(0);
            }
            100% {
                transform: translateX(-50%);
            }
        }
        
        .scrolling-text-wrapper:hover {
            animation-play-state: paused;
        }
        
        /* Scrolling Text Section */
        .scrolling-text {
            background: var(--primary-blue);
            color: var(--white);
            padding: 0.625rem 0;
            overflow: hidden;
            position: relative;
            margin-top: -1px;
        }
        
        .scrolling-text-wrapper {
            display: flex;
            white-space: nowrap;
            animation: scroll-left 30s linear infinite;
        }
        
        .scrolling-text-item {
            display: inline-flex;
            align-items: center;
            padding: 0 4rem;
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--white);
        }
        
        .scrolling-text-item::after {
            content: '•';
            margin-left: 4rem;
            color: var(--gray-500);
        }
        
        @keyframes scroll-left {
            0% {
                transform: translateX(0);
            }
            100% {
                transform: translateX(-50%);
            }
        }
        
        .scrolling-text-wrapper:hover {
            animation-play-state: paused;
        }
        
        /* Clients Section */
        .clients {
            padding: 5rem 2rem;
            background: var(--gray-50);
            border-top: 1px solid var(--gray-200);
            border-bottom: 1px solid var(--gray-200);
        }
        
        .clients-container {
            max-width: 1280px;
            margin: 0 auto;
        }
        
        .clients-title {
            text-align: center;
            font-size: 2rem;
            font-weight: 700;
            color: var(--black);
            margin-bottom: 3rem;
        }
        
        .clients-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 2rem;
        }
        
        .client-item {
            background: var(--white);
            border: 1px solid var(--gray-200);
            border-radius: 12px;
            padding: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            aspect-ratio: 1;
            transition: all 0.3s ease;
        }
        
        .client-item:hover {
            border-color: var(--gray-300);
            transform: translateY(-4px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }
        
        .client-item img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        
        .client-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--gray-400);
            font-size: 0.875rem;
        }
        
        /* Section */
        .section {
            padding: 6rem 2rem;
            max-width: 1280px;
            margin: 0 auto;
        }
        
        .section-header {
            text-align: center;
            max-width: 700px;
            margin: 0 auto 4rem;
        }
        
        .section-title {
            font-size: 2.5rem;
            font-weight: 800;
            color: var(--black);
            margin-bottom: 1rem;
            letter-spacing: -1px;
        }
        
        .section-subtitle {
            font-size: 1.125rem;
            color: var(--gray-600);
            line-height: 1.6;
        }
        
        /* Services */
        .services-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
        }
        
        .service-card {
            background: var(--white);
            border: 1px solid var(--gray-200);
            border-radius: 16px;
            padding: 2.5rem;
            transition: all 0.3s ease;
            display: flex;
            flex-direction: column;
            height: 100%;
        }
        
        .service-card:hover {
            border-color: var(--gray-300);
            transform: translateY(-4px);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
        }
        
        .service-card-content {
            flex: 1;
            display: flex;
            flex-direction: column;
        }
        
        .service-icon {
            width: 56px;
            height: 56px;
            background: var(--primary-blue);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 1.5rem;
            margin-bottom: 1.5rem;
        }
        
        .service-card h3 {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--black);
            margin-bottom: 1rem;
        }
        
        .service-card p {
            color: var(--gray-600);
            line-height: 1.7;
            margin-bottom: 1.5rem;
        }
        
        .service-image {
            width: 100%;
            height: 200px;
            object-fit: cover;
            border-radius: 12px;
            margin-bottom: 1.5rem;
        }
        
        .service-card .btn-service {
            width: 100%;
            justify-content: center;
            margin-top: 1.5rem;
            padding: 0.75rem 1.5rem;
            font-size: 0.9375rem;
        }
        
        .service-card .btn-service:hover {
            background: linear-gradient(135deg, #dc2626 0%, #ef4444 100%);
            color: var(--white);
            transform: translateY(-1px);
        }
        
        .service-card .btn {
            width: 100%;
            justify-content: center;
            margin-top: auto;
        }
        
        /* Features */
        .features-section {
            background: var(--white);
        }
        
        .features-grid {
            display: flex;
            flex-direction: column;
        }
        
        .features-list {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 2rem;
        }
        
        .feature-item {
            background: var(--white);
            border: 1px solid var(--gray-200);
            border-radius: 16px;
            padding: 2rem;
            transition: all 0.3s ease;
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        
        .feature-item:hover {
            border-color: var(--gray-300);
            transform: translateY(-4px);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
        }
        
        .feature-icon {
            width: 64px;
            height: 64px;
            background: var(--primary-blue);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 1.5rem;
            flex-shrink: 0;
            margin-bottom: 0.5rem;
        }
        
        .feature-content h4 {
            font-size: 1.375rem;
            font-weight: 700;
            color: var(--black);
            margin-bottom: 0.75rem;
            letter-spacing: -0.5px;
        }
        
        .feature-content p {
            color: var(--gray-600);
            line-height: 1.7;
            font-size: 0.9375rem;
        }
        
        .feature-image {
            width: 100%;
            border-radius: 20px;
            overflow: hidden;
            background: var(--gray-100);
            aspect-ratio: 4/3;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
        }
        
        .feature-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        /* CTA Section */
        .cta {
            padding: 4rem 2rem;
            background: var(--primary-blue);
            color: var(--white);
        }
        
        .cta-container {
            max-width: 1280px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 3rem;
        }
        
        .cta-content {
            flex: 1;
        }
        
        .cta-title {
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 0.75rem;
            letter-spacing: -1px;
            text-align: left;
        }
        
        .cta-subtitle {
            font-size: 1.125rem;
            color: var(--gray-300);
            line-height: 1.6;
            text-align: left;
        }
        
        .cta-buttons {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            flex-shrink: 0;
        }
        
        .btn-white {
            background: var(--white);
            color: var(--black);
        }
        
        .btn-white:hover {
            background: var(--gray-100);
            color: var(--black);
        }
        
        .btn-white-outline {
            background: transparent;
            color: var(--white);
            border: 1px solid var(--white);
        }
        
        .btn-white-outline:hover {
            background: rgba(255, 255, 255, 0.1);
            color: var(--white);
            border-color: var(--white);
        }
        
        /* Footer */
        .footer {
            padding: 4rem 2rem 2rem;
            background: var(--gray-50);
            border-top: 1px solid var(--gray-200);
        }
        
        .footer-container {
            max-width: 1280px;
            margin: 0 auto;
        }
        
        .footer-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 3rem;
            margin-bottom: 3rem;
        }
        
        .footer-section h5 {
            font-weight: 700;
            color: var(--black);
            margin-bottom: 1rem;
            font-size: 1rem;
        }
        
        .footer-logo {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 1rem;
        }
        
        .footer-logo img {
            height: 40px;
            width: auto;
        }
        
        .footer-logo-text {
            font-weight: 700;
            font-size: 1.25rem;
            color: var(--black);
        }
        
        .footer-section ul {
            list-style: none;
            padding: 0;
        }
        
        .footer-section ul li {
            margin-bottom: 0.75rem;
        }
        
        .footer-section ul li a {
            color: var(--gray-600);
            text-decoration: none;
            font-size: 0.9375rem;
            transition: color 0.2s ease;
        }
        
        .footer-section ul li a:hover {
            color: var(--black);
        }
        
        .footer-bottom {
            padding: 1rem 0 1.5625rem 0;
            border-top: 1px solid var(--gray-200);
            color: var(--gray-500);
            font-size: 0.875rem;
            display: flex;
            flex-direction: column;
            min-height: 100px;
        }
        
        .footer-bottom-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 2rem;
            flex: 1;
            margin: auto 0;
        }
        
        .footer-legal-links {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        
        .footer-legal-links a {
            color: var(--gray-600);
            text-decoration: none;
            font-size: 0.875rem;
            transition: color 0.2s ease;
        }
        
        .footer-legal-links a:hover {
            color: var(--primary-blue);
        }
        
        .footer-legal-links .separator {
            color: var(--gray-400);
            margin: 0 0.25rem;
        }
        
        .footer-payment-logos {
            display: flex;
            align-items: center;
            gap: 1rem;
            flex-wrap: wrap;
        }
        
        .footer-payment-logos img {
            height: 30px;
            width: auto;
            opacity: 0.7;
            transition: opacity 0.2s ease;
        }
        
        .footer-payment-logos img:hover {
            opacity: 1;
        }
        
        .footer-copyright {
            text-align: center;
            width: 100%;
            padding-top: 1rem;
            margin-top: auto;
        }
        
        @media (max-width: 768px) {
            .footer-bottom-content {
                flex-direction: column;
                align-items: flex-start;
                gap: 1.5rem;
            }
            
            .footer-legal-links {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }
            
            .footer-legal-links .separator {
                display: none;
            }
            
            .footer-payment-logos {
                width: 100%;
                justify-content: flex-start;
            }
        }
        
        /* WhatsApp Button */
        .whatsapp-button-wrapper {
            position: fixed;
            bottom: 2rem;
            right: 2rem;
            z-index: 999;
        }
        
        .whatsapp-button {
            position: relative;
            width: 60px;
            height: 60px;
            background: #25D366;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.75rem;
            text-decoration: none;
            box-shadow: 0 4px 12px rgba(37, 211, 102, 0.4);
            transition: all 0.3s ease;
        }
        
        .whatsapp-button:hover {
            background: #20BA5A;
            color: white;
            transform: scale(1.1);
            box-shadow: 0 6px 20px rgba(37, 211, 102, 0.5);
        }
        
        /* WhatsApp Tooltip */
        .whatsapp-tooltip {
            position: absolute;
            right: 75px;
            top: 50%;
            transform: translateY(-50%);
            background: #1a1a1a;
            color: white;
            padding: 10px 16px;
            border-radius: 12px;
            font-size: 0.875rem;
            font-weight: 500;
            white-space: nowrap;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            pointer-events: none;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }
        
        .whatsapp-tooltip::after {
            content: '';
            position: absolute;
            left: 100%;
            top: 50%;
            transform: translateY(-50%);
            border: 8px solid transparent;
            border-left-color: #1a1a1a;
        }
        
        .whatsapp-button:hover .whatsapp-tooltip {
            opacity: 1;
            visibility: visible;
            transform: translateY(-50%) translateX(-5px);
        }
        
        /* Mobile Menu */
        .mobile-menu-btn {
            display: none;
            background: none;
            border: none;
            font-size: 1.5rem;
            color: var(--black);
            cursor: pointer;
            padding: 0.5rem;
            z-index: 1001;
        }
        
        .mobile-menu-container {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: var(--white);
            z-index: 1000;
            flex-direction: column;
            overflow-y: auto;
        }
        
        .mobile-menu-container.active {
            display: flex;
        }
        
        .mobile-menu-header {
            padding: 1.5rem;
            border-bottom: 1px solid var(--gray-200);
            display: flex;
            justify-content: center;
            align-items: center;
            position: relative;
        }
        
        .mobile-menu-header .logo {
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .mobile-menu-header .logo img {
            height: 40px;
        }
        
        .mobile-menu-header .logo-text {
            font-weight: 700;
            font-size: 1.25rem;
            color: var(--black);
        }
        
        .mobile-menu-close {
            background: none;
            position: absolute;
            right: 1.5rem;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            font-size: 1.5rem;
            color: var(--black);
            cursor: pointer;
            padding: 0.5rem;
        }
        
        .nav-menu.mobile-open {
            display: flex !important;
            flex-direction: column;
            flex: 1;
            padding: 2rem 1.5rem;
            gap: 0.5rem;
        }
        
        .nav-menu.mobile-open li {
            margin-bottom: 0;
        }
        
        .nav-menu.mobile-open .nav-link {
            font-size: 1.125rem;
            padding: 1rem 1.5rem;
            border-radius: 8px;
            transition: all 0.2s ease;
            display: block;
        }
        
        .nav-menu.mobile-open .nav-link:hover {
            background: var(--gray-50);
            color: var(--primary-blue);
        }
        
        .mobile-menu-footer {
            padding: 1.5rem;
            border-top: 1px solid var(--gray-200);
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }
        
        .mobile-menu-footer .btn {
            width: 100%;
            justify-content: center;
        }
        
        .mobile-menu-footer .btn-black {
            background: var(--black);
            color: var(--white);
        }
        
        .mobile-menu-footer .btn-black:hover {
            background: #0d0d0d;
            color: var(--white);
        }
        
        .mobile-menu-footer .btn-red {
            background: linear-gradient(135deg, #dc2626 0%, #ef4444 100%);
            color: var(--white);
        }
        
        .mobile-menu-footer .btn-red:hover {
            background: linear-gradient(135deg, #b91c1c 0%, #dc2626 100%);
            color: var(--white);
        }
        
        .mobile-menu-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 999;
        }
        
        .mobile-menu-overlay.active {
            display: block;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .header-content {
                padding: 1rem;
            }
            
            .logo img {
                height: 36px;
            }
            
            .nav-menu {
                display: none;
            }
            
            .mobile-menu-btn {
                display: block;
            }
            
            .header-actions {
                gap: 0.5rem;
            }
            
            .btn-header-login,
            .btn-header-emergency {
                display: none;
            }
            
            .btn-header-register {
                padding: 0.5rem 0.875rem;
                font-size: 0.8125rem;
                white-space: nowrap;
            }
            
            .hero-wrapper::before {
                background-size: 
                    40px 40px,
                    40px 40px,
                    50px 50px,
                    50px 50px;
                opacity: 0.6;
            }
            
            .hero-wrapper::after {
                opacity: 0.5;
            }
            
            .hero {
                padding: 120px 1rem 60px;
            }
            
            .hero-container {
                grid-template-columns: 1fr;
                gap: 3rem;
            }
            
            .hero-content::before {
                width: 80px;
                height: 80px;
                top: -10px;
                left: -10px;
            }
            
            
            .hero-content {
                text-align: center;
            }
            
            .hero-title {
                font-size: 2.5rem;
            }
            
            .hero-subtitle {
                font-size: 1.125rem;
            }
            
            .hero-cta {
                justify-content: center;
                flex-direction: column;
            }
            
            .hero-cta .btn-black,
            .hero-cta .btn-red {
                width: 100%;
                font-size: 20px;
                min-width: auto;
                height: 56px;
            }
            
            .hero-content {
                order: -1;
            }
            
            .hero-image-wrapper {
                order: 1;
            }
            
            .scrolling-text {
                padding: 0.5rem 0;
            }
            
            .scrolling-text-wrapper {
                animation: scroll-left 3s linear infinite;
            }
            
            .scrolling-text-item {
                font-size: 1.25rem;
                padding: 0 2rem;
            }
            
            .scrolling-text-item::after {
                margin-left: 2rem;
            }
            
            .section {
                padding: 4rem 1rem;
            }
            
            .section-title {
                font-size: 2rem;
            }
            
            .features-list {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }
            
            .feature-item {
                padding: 1.5rem;
            }
            
            .feature-icon {
                width: 56px;
                height: 56px;
                font-size: 1.25rem;
            }
            
            .feature-content h4 {
                font-size: 1.25rem;
            }
            
            .services-grid {
                grid-template-columns: 1fr;
            }
            
            .clients-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 1rem;
            }
            
            .clients-title {
                font-size: 1.5rem;
            }
            
            .cta-container {
                flex-direction: column;
                text-align: center;
            }
            
            .cta-content {
                text-align: center;
            }
            
            .cta-title {
                font-size: 1.75rem;
                text-align: center;
            }
            
            .cta-subtitle {
                text-align: center;
            }
            
            .cta-buttons {
                justify-content: center;
                width: 100%;
            }
            
            .cta-buttons .btn {
                flex: 1;
                min-width: 200px;
            }
            
            .whatsapp-button-wrapper {
                bottom: 1rem;
                right: 1rem;
            }
            
            .whatsapp-button {
                width: 56px;
                height: 56px;
                font-size: 1.5rem;
            }
            
            .whatsapp-tooltip {
                right: 70px;
                font-size: 0.8rem;
                padding: 8px 12px;
            }
            
            .whatsapp-tooltip::after {
                border-width: 6px;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <header class="header" id="header">
        <div class="header-content">
            <a href="<?= url('landing.php') ?>" class="logo">
                <?php
                try {
                    $logoSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'logo_path'");
                    if ($logoSetting && file_exists(ROOT_PATH . '/public/' . $logoSetting['setting_value'])) {
                        echo '<img src="' . urlWithCache($logoSetting['setting_value']) . '" alt="' . e($siteTitle) . '">';
                    } else {
                        echo '<span class="logo-text">' . e($siteTitle) . '</span>';
                    }
                } catch (Exception $e) {
                    echo '<span class="logo-text">' . e($siteTitle) . '</span>';
                }
                ?>
            </a>
            
            <nav>
                <ul class="nav-menu">
                    <li><a href="#services" class="nav-link">Hizmetler</a></li>
                    <li><a href="#features" class="nav-link">Özellikler</a></li>
                    <li><a href="<?= url('track-delivery.php') ?>" class="nav-link">Teslimat Sorgula</a></li>
                </ul>
            </nav>
            
            <div class="header-actions">
                <a href="<?= url('delivery-request.php') ?>" class="btn btn-red btn-header-emergency">
                    <i class="fas fa-bolt"></i> Acil Kurye
                </a>
                <a href="<?= url('login.php') ?>" class="btn btn-outline btn-header-login">Giriş Yap</a>
                <a href="<?= url('register.php') ?>" class="btn btn-primary btn-header-register">Kayıt Ol</a>
            </div>
            
            <button class="mobile-menu-btn" id="mobileMenuBtn">
                <i class="fas fa-bars" id="menuIcon"></i>
            </button>
        </div>
    </header>
    
    <!-- Mobile Menu Overlay -->
    <div class="mobile-menu-overlay" id="mobileMenuOverlay"></div>
    
    <!-- Mobile Menu Container -->
    <div class="mobile-menu-container" id="mobileMenuContainer">
        <div class="mobile-menu-header">
            <a href="<?= url('landing.php') ?>" class="logo">
                <?php
                try {
                    $logoSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'logo_path'");
                    if ($logoSetting && file_exists(ROOT_PATH . '/public/' . $logoSetting['setting_value'])) {
                        echo '<img src="' . urlWithCache($logoSetting['setting_value']) . '" alt="' . e($siteTitle) . '">';
                    } else {
                        echo '<span class="logo-text">' . e($siteTitle) . '</span>';
                    }
                } catch (Exception $e) {
                    echo '<span class="logo-text">' . e($siteTitle) . '</span>';
                }
                ?>
            </a>
            <button class="mobile-menu-close" id="mobileMenuClose">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <nav>
            <ul class="nav-menu">
                <li><a href="#services" class="nav-link">Hizmetler</a></li>
                <li><a href="#features" class="nav-link">Özellikler</a></li>
                <li><a href="<?= url('track-delivery.php') ?>" class="nav-link">Teslimat Sorgula</a></li>
            </ul>
        </nav>
        
        <div class="mobile-menu-footer">
            <a href="<?= url('track-delivery.php') ?>" class="btn btn-black">
                <i class="fas fa-search"></i> Teslimat Sorgula
            </a>
            <a href="<?= url('login.php') ?>" class="btn btn-outline">Giriş Yap</a>
            <a href="<?= url('register.php') ?>" class="btn btn-primary">Kayıt Ol</a>
            <a href="<?= url('delivery-request.php') ?>" class="btn btn-red">
                <i class="fas fa-bolt"></i> Acil Kurye Çağır
            </a>
        </div>
    </div>
    
    <!-- Hero Section -->
    <section class="hero-wrapper">
    <div class="hero">
        <div class="hero-container">
            <div class="hero-content">
                <span class="hero-subtitle-badge">30 Dakika'da Kapınızda</span>
                <h1 class="hero-title">İstanbul'da <strong>Acil Moto Kurye</strong> İhtiyacınıza Hızlı Çözüm</h1>
                <p class="hero-subtitle">Point Kurye, <strong>2008 yılından</strong> bu yana moto kurye sektöründe hızlı, güvenilir ve profesyonel teslimat çözümleri sunmaktadır.</p>
                <div class="hero-cta">
                    <a href="<?= url('delivery-request.php') ?>" class="btn btn-black">
                        <i class="fas fa-shipping-fast"></i> Teslimat Talebi Oluştur
                    </a>
                    <a href="<?= url('delivery-request.php') ?>" class="btn btn-red">
                        <i class="fas fa-bolt"></i> Acil Kurye Çağır
                    </a>
                </div>
            </div>
            
            <div class="hero-image-wrapper">
                <?php if ($heroImage): ?>
                    <img src="<?= urlWithCache($heroImage) ?>" alt="Hero">
                <?php else: ?>
                    <div class="hero-image-placeholder">
                        <i class="fas fa-image"></i>
                        <p>Hero Görseli</p>
                        <small style="font-size: 0.875rem; margin-top: 0.5rem;">Admin panelinden görsel yükleyebilirsiniz</small>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    </section>
    
    <!-- Scrolling Text Section -->
    <section class="scrolling-text">
        <div class="scrolling-text-wrapper">
            <div class="scrolling-text-item">Acil Teslimat</div>
            <div class="scrolling-text-item">Evrak Teslimatı</div>
            <div class="scrolling-text-item">E-Ticaret Teslimatı</div>
            <div class="scrolling-text-item">Kargo Teslimatı</div>
            <div class="scrolling-text-item">Aynı Gün Teslimat</div>
            <!-- Duplicate for seamless loop -->
            <div class="scrolling-text-item">Acil Teslimat</div>
            <div class="scrolling-text-item">Evrak Teslimatı</div>
            <div class="scrolling-text-item">E-Ticaret Teslimatı</div>
            <div class="scrolling-text-item">Kargo Teslimatı</div>
            <div class="scrolling-text-item">Aynı Gün Teslimat</div>
        </div>
    </section>
    
    <!-- Clients Section -->
    <section class="clients">
        <div class="clients-container">
            <h2 class="clients-title">Müşterilerimiz</h2>
            <div class="clients-grid">
                <?php for ($i = 1; $i <= 10; $i++): ?>
                    <div class="client-item">
                        <?php 
                        $clientImage = ${'clientImage' . $i};
                        if ($clientImage): 
                        ?>
                            <img src="<?= urlWithCache($clientImage) ?>" alt="Müşteri <?= $i ?>">
                        <?php else: ?>
                            <div class="client-placeholder">
                                <i class="fas fa-image"></i>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endfor; ?>
            </div>
        </div>
    </section>
    
    <!-- Services Section -->
    <section class="section" id="services">
        <div class="section-header">
            <h2 class="section-title">Hizmetlerimiz</h2>
            <p class="section-subtitle">İstanbul genelinde hızlı ve güvenilir teslimat çözümleri</p>
        </div>
        
        <div class="services-grid">
            <div class="service-card">
                <div class="service-card-content">
                    <?php if ($serviceImage1): ?>
                        <img src="<?= urlWithCache($serviceImage1) ?>" alt="Evrak Teslimatı" class="service-image">
                    <?php endif; ?>
                    <div class="service-icon">
                        <i class="fas fa-file-alt"></i>
                    </div>
                    <h3>Evrak Teslimatı</h3>
                    <p>Önemli belgelerinizi güvenli ve hızlı bir şekilde teslim ediyoruz. Evrak gönderileriniz için profesyonel çözüm.</p>
                </div>
                <a href="<?= url('delivery-request.php') ?>" class="btn btn-black btn-service">
                    <i class="fas fa-shipping-fast"></i> Hemen Kurye Çağır
                </a>
            </div>
            
            <div class="service-card">
                <div class="service-card-content">
                    <?php if ($serviceImage2): ?>
                        <img src="<?= urlWithCache($serviceImage2) ?>" alt="Kargo Teslimatı" class="service-image">
                    <?php endif; ?>
                    <div class="service-icon">
                        <i class="fas fa-box"></i>
                    </div>
                    <h3>Kargo Teslimatı</h3>
                    <p>Paket ve kargo gönderileriniz için güvenilir teslimat hizmeti. İstanbul genelinde hızlı ve güvenli kargo çözümleri.</p>
                </div>
                <a href="<?= url('delivery-request.php') ?>" class="btn btn-black btn-service">
                    <i class="fas fa-shipping-fast"></i> Hemen Kurye Çağır
                </a>
            </div>
            
            <div class="service-card">
                <div class="service-card-content">
                    <?php if ($serviceImage3): ?>
                        <img src="<?= urlWithCache($serviceImage3) ?>" alt="E-Ticaret Teslimatı" class="service-image">
                    <?php endif; ?>
                    <div class="service-icon">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                    <h3>E-Ticaret Teslimatı</h3>
                    <p>Online satış yapan işletmeler için özel teslimat çözümleri. Müşterilerinize hızlı ve güvenilir teslimat hizmeti sunun.</p>
                </div>
                <a href="<?= url('delivery-request.php') ?>" class="btn btn-black btn-service">
                    <i class="fas fa-shipping-fast"></i> Hemen Kurye Çağır
                </a>
            </div>
            
            <div class="service-card">
                <div class="service-card-content">
                    <?php if ($serviceImage4): ?>
                        <img src="<?= urlWithCache($serviceImage4) ?>" alt="Araçlı Kurye" class="service-image">
                    <?php endif; ?>
                    <div class="service-icon">
                        <i class="fas fa-car"></i>
                    </div>
                    <h3>Araçlı Kurye</h3>
                    <p>Büyük ve ağır paketler için araçlı kurye hizmeti. Daha geniş alan ve daha hızlı teslimat imkanı.</p>
                </div>
                <a href="<?= url('delivery-request.php') ?>" class="btn btn-black btn-service">
                    <i class="fas fa-shipping-fast"></i> Hemen Kurye Çağır
                </a>
            </div>
            
            <div class="service-card">
                <div class="service-card-content">
                    <?php if ($serviceImage5): ?>
                        <img src="<?= urlWithCache($serviceImage5) ?>" alt="Medikal Teslimat" class="service-image">
                    <?php endif; ?>
                    <div class="service-icon">
                        <i class="fas fa-heartbeat"></i>
                    </div>
                    <h3>Medikal Teslimat</h3>
                    <p>İlaç ve medikal ürünleriniz için özel teslimat hizmeti. Acil durumlar için 7/24 medikal teslimat çözümleri.</p>
                </div>
                <a href="<?= url('delivery-request.php') ?>" class="btn btn-black btn-service">
                    <i class="fas fa-shipping-fast"></i> Hemen Kurye Çağır
                </a>
            </div>
            
            <div class="service-card">
                <div class="service-card-content">
                    <?php if ($serviceImage6): ?>
                        <img src="<?= urlWithCache($serviceImage6) ?>" alt="Çiçek Teslimatı" class="service-image">
                    <?php endif; ?>
                    <div class="service-icon">
                        <i class="fas fa-seedling"></i>
                    </div>
                    <h3>Çiçek Teslimatı</h3>
                    <p>Özel günleriniz için taze çiçek teslimatı. Çiçeklerinizin tazeliğini koruyarak hızlı teslimat garantisi.</p>
                </div>
                <a href="<?= url('delivery-request.php') ?>" class="btn btn-black btn-service">
                    <i class="fas fa-shipping-fast"></i> Hemen Kurye Çağır
                </a>
            </div>
        </div>
    </section>
    
    <!-- Features Section -->
    <section class="section features-section" id="features">
        <div class="section-header">
            <h2 class="section-title">Neden Bizi Seçmelisiniz?</h2>
            <p class="section-subtitle">Profesyonel hizmet anlayışımız ve müşteri odaklı yaklaşımımızla fark yaratıyoruz</p>
        </div>
        
        <div class="features-grid">
            <div class="features-list">
                <div class="feature-item">
                    <div class="feature-icon">
                        <i class="fas fa-map-marker-alt"></i>
                    </div>
                    <div class="feature-content">
                        <h4>İstanbul Geneli Kapsama</h4>
                        <p>İstanbul'un tüm ilçelerine hızlı ve güvenilir teslimat hizmeti sunuyoruz.</p>
                    </div>
                </div>
                
                <div class="feature-item">
                    <div class="feature-icon">
                        <i class="fas fa-mobile-alt"></i>
                    </div>
                    <div class="feature-content">
                        <h4>Anlık Takip</h4>
                        <p>Teslimatınızın her adımını mobil uygulama veya web panelinden takip edebilirsiniz.</p>
                    </div>
                </div>
                
                <div class="feature-item">
                    <div class="feature-icon">
                        <i class="fas fa-headset"></i>
                    </div>
                    <div class="feature-content">
                        <h4>7/24 Destek</h4>
                        <p>Müşteri destek ekibimiz her zaman yanınızda. Sorularınız için bize ulaşabilirsiniz.</p>
                    </div>
                </div>
                
                <div class="feature-item">
                    <div class="feature-icon">
                        <i class="fas fa-dollar-sign"></i>
                    </div>
                    <div class="feature-content">
                        <h4>Uygun Fiyatlar</h4>
                        <p>Rekabetçi fiyatlarımız ve şeffaf ücretlendirme politikamız ile bütçenize uygun çözümler.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>
    
    <!-- CTA Section -->
    <section class="cta">
        <div class="cta-container">
            <div class="cta-content">
                <h2 class="cta-title">Daha Fazla Özellik İçin Üye Olun</h2>
                <p class="cta-subtitle">Üye olarak teslimat geçmişinizi takip edin,<br>adreslerinizi kaydedin ve daha hızlı teslimat talebi oluşturun.</p>
            </div>
            <div class="cta-buttons">
                <a href="<?= url('register.php') ?>" class="btn btn-white">
                    <i class="fas fa-user-plus"></i> Ücretsiz Üye Ol
                </a>
                <a href="<?= url('delivery-request.php') ?>" class="btn btn-white-outline">
                    <i class="fas fa-shipping-fast"></i> Üye Olmadan Devam Et
                </a>
            </div>
        </div>
    </section>
    
    <!-- Footer -->
    <footer class="footer">
        <div class="footer-container">
            <div class="footer-grid">
                <div class="footer-section">
                    <div class="footer-logo">
                        <?php
                        try {
                            $logoSetting = $db->fetchOne("SELECT setting_value FROM settings WHERE setting_key = 'logo_path'");
                            if ($logoSetting && file_exists(ROOT_PATH . '/public/' . $logoSetting['setting_value'])) {
                                echo '<img src="' . urlWithCache($logoSetting['setting_value']) . '" alt="' . e($siteTitle) . '">';
                            } else {
                                echo '<span class="footer-logo-text">' . e($siteTitle) . '</span>';
                            }
                        } catch (Exception $e) {
                            echo '<span class="footer-logo-text">' . e($siteTitle) . '</span>';
                        }
                        ?>
                    </div>
                    <p style="color: var(--black); font-size: 0.9375rem; line-height: 1.7; margin-top: 1rem;">
                        Point Kurye, <strong>2008 yılından</strong> bu yana moto kurye sektöründe hızlı, güvenilir ve profesyonel teslimat çözümleri sunmaktadır.
                    </p>
                </div>
                
                <div class="footer-section">
                    <h5>Hızlı Linkler</h5>
                    <ul>
                        <li><a href="#services">Hizmetler</a></li>
                        <li><a href="#features">Özellikler</a></li>
                        <li><a href="<?= url('track-delivery.php') ?>">Teslimat Sorgula</a></li>
                    </ul>
                </div>
                
                <div class="footer-section">
                    <h5>Hesap</h5>
                    <ul>
                        <li><a href="<?= url('login.php') ?>">Giriş Yap</a></li>
                        <li><a href="<?= url('register.php') ?>">Üye Ol</a></li>
                        <li><a href="<?= url('delivery-request.php') ?>">Teslimat Talebi</a></li>
                    </ul>
                </div>
                
                <div class="footer-section">
                    <h5>İletişim</h5>
                    <ul>
                        <li style="color: var(--black);"><i class="fas fa-phone me-2"></i> 0549 838 43 00</li>
                        <li style="color: var(--black);"><i class="fas fa-envelope me-2"></i> info@pointkurye.com</li>
                        <li style="color: var(--black); line-height: 1.6;"><i class="fas fa-map-marker-alt me-2"></i> Kasap Sokak, N:8/10 Kat:2<br><span style="padding-left: 1.5rem; display: inline-block;">Esentepe/Şişli</span></li>
                    </ul>
                </div>
            </div>
            
            <div class="footer-bottom">
                <div class="footer-bottom-content">
                    <div class="footer-legal-links">
                        <a href="<?= url('mesafeli-satis-sozlesmesi.php') ?>">Mesafeli Satış Sözleşmesi</a>
                        <span class="separator">|</span>
                        <a href="<?= url('kvkk-aydinlatma-metni.php') ?>">KVKK Aydınlatma Metni</a>
                        <span class="separator">|</span>
                        <a href="<?= url('iptal-iade-politikasi.php') ?>">İptal & İade Politikası</a>
                        <span class="separator">|</span>
                        <a href="<?= url('gizlilik-sozlesmesi.php') ?>">Gizlilik Sözleşmesi</a>
                    </div>
                    <div class="footer-payment-logos">
                        <?php if ($paymentLogo): ?>
                            <img src="<?= urlWithCache($paymentLogo) ?>" alt="Kredi Kartı Logoları">
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </footer>
    
    <!-- WhatsApp Button -->
    <?php if ($whatsappNumber): ?>
        <div class="whatsapp-button-wrapper">
            <a href="#" 
               class="whatsapp-button" 
               title="WhatsApp ile iletişime geçin"
               onclick="event.preventDefault(); openWhatsAppModal();">
                <i class="fab fa-whatsapp"></i>
                <span class="whatsapp-tooltip">WhatsApptan Kurye Çağır</span>
            </a>
        </div>
    <?php endif; ?>
    
    <!-- WhatsApp Kurye Çağırma Modal -->
    <div class="modal fade" id="whatsappCourierModal" tabindex="-1" aria-labelledby="whatsappCourierModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius: 20px; border: none; box-shadow: 0 10px 40px rgba(0,0,0,0.2);">
                <div class="modal-header" style="background: linear-gradient(135deg, #25D366 0%, #20BA5A 100%); border-radius: 20px 20px 0 0; border: none; padding: 1.5rem;">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <div style="width: 48px; height: 48px; background: rgba(255,255,255,0.2); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; color: white;">
                            <i class="fab fa-whatsapp"></i>
                        </div>
                        <div>
                            <h5 class="modal-title" style="color: white; font-weight: 700; margin: 0;">WhatsApptan Kurye Çağır</h5>
                            <p style="color: rgba(255,255,255,0.9); font-size: 0.875rem; margin: 4px 0 0 0;">Hızlıca kurye talep edin</p>
                        </div>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" style="padding: 2rem;">
                    <form id="whatsappCourierForm">
                        <div class="mb-3">
                            <label class="form-label" style="font-weight: 600; color: #1a1a1a;">
                                <i class="fas fa-user text-primary"></i> Ad Soyad <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control form-control-lg" id="wa_name" required 
                                   placeholder="Adınız ve soyadınız">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" style="font-weight: 600; color: #1a1a1a;">
                                <i class="fas fa-phone text-primary"></i> Telefon <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control form-control-lg" id="wa_phone" required 
                                   placeholder='Başında "0" olmadan yazınız' maxlength="10">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" style="font-weight: 600; color: #1a1a1a;">
                                <i class="fas fa-map-marker-alt text-primary"></i> Alım Adresi <span class="text-danger">*</span>
                            </label>
                            <textarea class="form-control" id="wa_pickup" rows="2" required 
                                      placeholder="Alım yapılacak adres"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" style="font-weight: 600; color: #1a1a1a;">
                                <i class="fas fa-map-pin text-primary"></i> Teslimat Adresi <span class="text-danger">*</span>
                            </label>
                            <textarea class="form-control" id="wa_delivery" rows="2" required 
                                      placeholder="Teslimat yapılacak adres"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" style="font-weight: 600; color: #1a1a1a;">
                                <i class="fas fa-comment text-primary"></i> Not (Opsiyonel)
                            </label>
                            <textarea class="form-control" id="wa_notes" rows="2" 
                                      placeholder="Ek bilgi veya notlarınız"></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer" style="border-top: 1px solid #e2e8f0; padding: 1.5rem 2rem;">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" style="border-radius: 12px; padding: 10px 20px;">
                        <i class="fas fa-times"></i> İptal
                    </button>
                    <button type="button" class="btn btn-success" onclick="sendWhatsAppMessage()" style="border-radius: 12px; padding: 10px 24px; background: #25D366; border-color: #25D366; font-weight: 600;">
                        <i class="fab fa-whatsapp"></i> WhatsApp'a Gönder
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <script>
    function openWhatsAppModal() {
        const modal = new bootstrap.Modal(document.getElementById('whatsappCourierModal'));
        modal.show();
    }
    
    function formatPhoneNumber(input) {
        const cursorPosition = input.selectionStart;
        const oldValue = input.value;
        let value = input.value.replace(/\D/g, '');
        
        if (value.length > 0 && value[0] === '0') {
            value = value.substring(1);
        }
        if (value.length > 10) {
            value = value.substring(0, 10);
        }
        
        let formatted = '';
        if (value.length > 0) {
            if (value.length <= 3) { formatted = value; }
            else if (value.length <= 6) { formatted = value.slice(0, 3) + ' ' + value.slice(3); }
            else if (value.length <= 8) { formatted = value.slice(0, 3) + ' ' + value.slice(3, 6) + ' ' + value.slice(6); }
            else { formatted = value.slice(0, 3) + ' ' + value.slice(3, 6) + ' ' + value.slice(6, 8) + ' ' + value.slice(8, 10); }
        }
        input.value = formatted;
        
        const newCursorPosition = cursorPosition + (formatted.length - oldValue.length);
        input.setSelectionRange(newCursorPosition, newCursorPosition);
    }
    
    function sendWhatsAppMessage() {
        const name = document.getElementById('wa_name').value.trim();
        const phone = document.getElementById('wa_phone').value.trim();
        const pickup = document.getElementById('wa_pickup').value.trim();
        const delivery = document.getElementById('wa_delivery').value.trim();
        const notes = document.getElementById('wa_notes').value.trim();
        
        if (!name || !phone || !pickup || !delivery) {
            alert('Lütfen tüm zorunlu alanları doldurun.');
            return;
        }
        
        const phoneClean = phone.replace(/\D/g, '');
        if (phoneClean.length !== 10) {
            alert('Lütfen geçerli bir telefon numarası girin.');
            return;
        }
        
        const whatsappNumber = '<?= preg_replace('/[^0-9]/', '', $whatsappNumber ?? '') ?>';
        if (!whatsappNumber) {
            alert('WhatsApp numarası bulunamadı.');
            return;
        }
        
        let message = `*Kurye Talebi*\n\n`;
        message += `*Ad Soyad:* ${name}\n`;
        message += `*Telefon:* ${phoneClean}\n`;
        message += `*Alım Adresi:* ${pickup}\n`;
        message += `*Teslimat Adresi:* ${delivery}\n`;
        if (notes) {
            message += `*Not:* ${notes}\n`;
        }
        
        const whatsappUrl = `https://wa.me/${whatsappNumber}?text=${encodeURIComponent(message)}`;
        window.open(whatsappUrl, '_blank');
        
        // Modal'ı kapat
        const modal = bootstrap.Modal.getInstance(document.getElementById('whatsappCourierModal'));
        modal.hide();
        
        // Formu temizle
        document.getElementById('whatsappCourierForm').reset();
    }
    
    // Telefon numarası formatlama
    document.addEventListener('DOMContentLoaded', function() {
        const phoneInput = document.getElementById('wa_phone');
        if (phoneInput) {
            phoneInput.addEventListener('input', function(e) {
                formatPhoneNumber(e.target);
            });
            
            phoneInput.addEventListener('keydown', function(e) {
                if (phoneInput.value === '' && e.key === '0') {
                    e.preventDefault();
                }
            });
            
            phoneInput.addEventListener('paste', function(e) {
                setTimeout(function() {
                    formatPhoneNumber(phoneInput);
                }, 10);
            });
        }
    });
    </script>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Mobile Menu Toggle
        const mobileMenuBtn = document.getElementById('mobileMenuBtn');
        const mobileMenuContainer = document.getElementById('mobileMenuContainer');
        const mobileMenuOverlay = document.getElementById('mobileMenuOverlay');
        const mobileMenuClose = document.getElementById('mobileMenuClose');
        const menuIcon = document.getElementById('menuIcon');
        const navMenu = document.querySelector('.nav-menu');
        
        function openMobileMenu() {
            mobileMenuContainer.classList.add('active');
            mobileMenuOverlay.classList.add('active');
            menuIcon.classList.remove('fa-bars');
            menuIcon.classList.add('fa-times');
            navMenu.classList.add('mobile-open');
            document.body.style.overflow = 'hidden';
        }
        
        function closeMobileMenu() {
            mobileMenuContainer.classList.remove('active');
            mobileMenuOverlay.classList.remove('active');
            menuIcon.classList.remove('fa-times');
            menuIcon.classList.add('fa-bars');
            navMenu.classList.remove('mobile-open');
            document.body.style.overflow = '';
        }
        
        if (mobileMenuBtn && mobileMenuContainer) {
            mobileMenuBtn.addEventListener('click', openMobileMenu);
            
            if (mobileMenuClose) {
                mobileMenuClose.addEventListener('click', closeMobileMenu);
            }
            
            mobileMenuOverlay.addEventListener('click', closeMobileMenu);
            
            // Close menu when clicking on nav links
            const navLinks = mobileMenuContainer.querySelectorAll('.nav-link');
            navLinks.forEach(link => {
                link.addEventListener('click', closeMobileMenu);
            });
        }
        
        // Header scroll effect
        window.addEventListener('scroll', function() {
            const header = document.getElementById('header');
            if (window.scrollY > 50) {
                header.classList.add('scrolled');
            } else {
                header.classList.remove('scrolled');
            }
        });
        
        // Smooth scroll
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    const headerHeight = document.getElementById('header').offsetHeight;
                    const targetPosition = target.offsetTop - headerHeight;
                    window.scrollTo({
                        top: targetPosition,
                        behavior: 'smooth'
                    });
                }
            });
        });
    </script>
</body>
</html>
