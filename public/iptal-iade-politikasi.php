<?php
require_once dirname(__DIR__) . '/config/config.php';

$pageTitle = 'İptal & İade Politikası';
require_once dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-10 col-xl-8">
        <div class="card content-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-undo me-2"></i> İptal & İade Politikası</h5>
                <a href="<?= url('landing.php') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-home me-1"></i> Ana Sayfa
                </a>
            </div>
            <div class="card-body">
                <div class="legal-content">
                    <h4>1. İPTAL HAKKI</h4>
                    <p><strong>Kurye Gönderiyi Almadan Önce:</strong></p>
                    <p>Teslimat talebi oluşturulduktan sonra ve kurye gönderiyi almadan önce, müşteri herhangi bir gerekçe göstermeksizin talebi iptal edebilir. Bu durumda ödenen ücret tam olarak iade edilir.</p>
                    
                    <p><strong>Kurye Gönderiyi Aldıktan Sonra:</strong></p>
                    <p>Kurye gönderiyi aldıktan sonra iptal talebi, ancak gönderi henüz teslim edilmediyse değerlendirilir. Bu durumda:</p>
                    <ul>
                        <li>Gönderi kuryeye geri iade edilir</li>
                        <li>İptal işlemi için ek ücret talep edilebilir</li>
                        <li>Ödenen ücretin bir kısmı iade edilebilir</li>
                    </ul>
                    
                    <h4>2. İPTAL TALEBİ NASIL YAPILIR?</h4>
                    <p>İptal talebi aşağıdaki yöntemlerle yapılabilir:</p>
                    <ul>
                        <li><strong>Telefon:</strong> 0549 838 43 00</li>
                        <li><strong>E-posta:</strong> info@pointkurye.com</li>
                        <li><strong>Müşteri Paneli:</strong> Giriş yaparak teslimat talebinizi iptal edebilirsiniz</li>
                    </ul>
                    <p>İptal talebiniz en geç 24 saat içinde değerlendirilir ve size bilgi verilir.</p>
                    
                    <h4>3. İADE KOŞULLARI</h4>
                    <p><strong>Tam İade:</strong></p>
                    <ul>
                        <li>Kurye gönderiyi almadan önce iptal edilen talepler</li>
                        <li>Point Kurye'nin hatası nedeniyle gerçekleşmeyen teslimatlar</li>
                        <li>Yanlış adres bilgisi verilmesi durumunda (Point Kurye'nin hatası değilse geçerli değildir)</li>
                    </ul>
                    
                    <p><strong>Kısmi İade:</strong></p>
                    <ul>
                        <li>Kurye gönderiyi aldıktan sonra iptal edilen talepler</li>
                        <li>Müşteri kaynaklı gecikmeler nedeniyle oluşan ek maliyetler</li>
                    </ul>
                    
                    <p><strong>İade Edilmeyen Durumlar:</strong></p>
                    <ul>
                        <li>Teslimat tamamlandıktan sonra yapılan iptal talepleri</li>
                        <li>Müşterinin yanlış adres bilgisi vermesi nedeniyle oluşan ek maliyetler</li>
                        <li>Müşterinin belirttiği kişiye teslimat yapıldığı halde yapılmadığı iddiası</li>
                    </ul>
                    
                    <h4>4. İADE SÜRECİ</h4>
                    <p>İade talebiniz onaylandıktan sonra:</p>
                    <ol>
                        <li>İade tutarı, ödeme yönteminize göre 3-5 iş günü içinde hesabınıza yansıtılır</li>
                        <li>Havale/EFT ile ödeme yaptıysanız, belirttiğiniz hesap bilgilerine iade yapılır</li>
                        <li>Kredi kartı ile ödeme yaptıysanız, kartınıza geri yükleme yapılır</li>
                    </ol>
                    
                    <h4>5. HASARLI VEYA EKSİK TESLİMAT</h4>
                    <p>Gönderiniz hasarlı veya eksik teslim edildiyse:</p>
                    <ul>
                        <li>En geç 24 saat içinde bizimle iletişime geçin</li>
                        <li>Hasar/eksiklik fotoğrafları ile belgelendirin</li>
                        <li>Durum değerlendirildikten sonra gerekli iade veya tazminat işlemi yapılır</li>
                    </ul>
                    
                    <h4>6. İLETİŞİM</h4>
                    <p>İptal ve iade işlemleri ile ilgili sorularınız için:</p>
                    <p>
                        <strong>Telefon:</strong> 0549 838 43 00<br>
                        <strong>E-posta:</strong> info@pointkurye.com<br>
                        <strong>Adres:</strong> Kasap Sokak, N:8/10 Kat:2, Esentepe/Şişli, İstanbul
                    </p>
                    
                    <h4>7. DEĞİŞİKLİKLER</h4>
                    <p>Bu politika, Point Kurye tarafından güncellenebilir. Güncellemeler web sitemizde yayınlandığı tarihte yürürlüğe girer.</p>
                    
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

.legal-content ul, .legal-content ol {
    margin: 1rem 0;
    padding-left: 1.5rem;
}

.legal-content ul li, .legal-content ol li {
    margin-bottom: 0.5rem;
}

.legal-content p {
    margin-bottom: 1rem;
}
</style>

<?php require_once dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
