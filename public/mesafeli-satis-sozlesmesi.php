<?php
require_once dirname(__DIR__) . '/config/config.php';

$pageTitle = 'Mesafeli Satış Sözleşmesi';
require_once dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-10 col-xl-8">
        <div class="card content-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-file-contract me-2"></i> Mesafeli Satış Sözleşmesi</h5>
                <a href="<?= url('landing.php') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-home me-1"></i> Ana Sayfa
                </a>
            </div>
            <div class="card-body">
                <div class="legal-content">
                    <h4>1. TARAFLAR</h4>
                    <p><strong>SATICI:</strong></p>
                    <p>
                        <strong>Ünvan:</strong> Point Kurye<br>
                        <strong>Adres:</strong> Kasap Sokak, N:8/10 Kat:2, Esentepe/Şişli, İstanbul<br>
                        <strong>Telefon:</strong> 0549 838 43 00<br>
                        <strong>E-posta:</strong> info@pointkurye.com
                    </p>
                    
                    <h4>2. KONU</h4>
                    <p>Bu sözleşme, Point Kurye tarafından sunulan moto kurye teslimat hizmetlerinin uzaktan satışına ilişkin hak ve yükümlülükleri düzenlemektedir.</p>
                    
                    <h4>3. HİZMETİN KONUSU</h4>
                    <p>Point Kurye, İstanbul genelinde evrak, paket ve kargo teslimat hizmetleri sunmaktadır. Hizmet kapsamı:</p>
                    <ul>
                        <li>Evrak Teslimatı</li>
                        <li>Kargo Teslimatı</li>
                        <li>E-Ticaret Teslimatı</li>
                        <li>Araçlı Kurye</li>
                        <li>Medikal Teslimat</li>
                        <li>Çiçek Teslimatı</li>
                    </ul>
                    
                    <h4>4. FİYAT VE ÖDEME</h4>
                    <p>Hizmet ücretleri teslimat mesafesi, teslimat tipi ve ek hizmetlere göre belirlenmektedir. Ücretler, teslimat talebi oluşturulurken müşteriye bildirilir ve onayı alınır.</p>
                    <p>Ödeme yöntemleri: Havale/EFT, Kredi Kartı/Banka Kartı (yakında)</p>
                    
                    <h4>5. TESLİMAT</h4>
                    <p>Teslimat süresi, seçilen teslimat tipine göre değişmektedir:</p>
                    <ul>
                        <li>Standart Teslimat: ~180 dakika</li>
                        <li>Hızlı Teslimat: ~90 dakika</li>
                        <li>Acil Teslimat: ~60 dakika</li>
                    </ul>
                    <p>Teslimat, müşterinin belirttiği adrese yapılır. Teslimat sırasında alıcı bulunamazsa, kurye ile iletişime geçilerek yeniden teslimat planlanır.</p>
                    
                    <h4>6. CAYMA HAKKI</h4>
                    <p>Müşteri, teslimat talebi oluşturulduktan sonra ve kurye gönderi almadan önce cayma hakkını kullanabilir. Cayma durumunda, ödenen ücret iade edilir.</p>
                    <p>Kurye gönderiyi aldıktan sonra cayma hakkı kullanılamaz. Ancak müşteri, teslimat iptali için Point Kurye ile iletişime geçebilir.</p>
                    
                    <h4>7. SORUMLULUK</h4>
                    <p>Point Kurye, teslimat sırasında oluşabilecek gecikmelerden veya hasarlardan sorumludur. Ancak müşterinin belirttiği yanlış adres bilgisi nedeniyle oluşan gecikmelerden Point Kurye sorumlu değildir.</p>
                    
                    <h4>8. İLETİŞİM</h4>
                    <p>Her türlü soru, şikayet ve önerileriniz için:</p>
                    <p>
                        <strong>Telefon:</strong> 0549 838 43 00<br>
                        <strong>E-posta:</strong> info@pointkurye.com<br>
                        <strong>Adres:</strong> Kasap Sokak, N:8/10 Kat:2, Esentepe/Şişli, İstanbul
                    </p>
                    
                    <h4>9. YÜRÜRLÜK</h4>
                    <p>Bu sözleşme, teslimat talebi oluşturulduğu anda yürürlüğe girer ve taraflar arasındaki hukuki ilişkiyi düzenler.</p>
                    
                    <p class="text-muted mt-4"><small>Son Güncelleme: <?= date('d.m.Y') ?></small></p>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.legal-content {
    line-height: 1.8;
    color: #333;
}

.legal-content h4 {
    color: #1a1a1a;
    font-weight: 700;
    margin-top: 2rem;
    margin-bottom: 1rem;
    font-size: 1.25rem;
}

.legal-content h4:first-child {
    margin-top: 0;
}

.legal-content ul {
    margin: 1rem 0;
    padding-left: 1.5rem;
}

.legal-content ul li {
    margin-bottom: 0.5rem;
}

.legal-content p {
    margin-bottom: 1rem;
}
</style>

<?php require_once dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
