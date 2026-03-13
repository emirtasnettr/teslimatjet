<?php
require_once dirname(__DIR__) . '/config/config.php';

$pageTitle = 'Gizlilik Sözleşmesi';
require_once dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-10 col-xl-8">
        <div class="card content-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-lock me-2"></i> Gizlilik Sözleşmesi</h5>
                <a href="<?= url('landing.php') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-home me-1"></i> Ana Sayfa
                </a>
            </div>
            <div class="card-body">
                <div class="legal-content">
                    <h4>1. GİZLİLİK POLİTİKAMIZ</h4>
                    <p>Point Kurye olarak, müşterilerimizin kişisel bilgilerinin gizliliğini korumayı ve güvenliğini sağlamayı taahhüt ediyoruz. Bu gizlilik sözleşmesi, web sitemizi kullandığınızda veya hizmetlerimizden yararlandığınızda toplanan bilgilerin nasıl kullanıldığını açıklamaktadır.</p>
                    
                    <h4>2. TOPLANAN BİLGİLER</h4>
                    <p><strong>Kişisel Bilgiler:</strong></p>
                    <ul>
                        <li>Ad, soyad</li>
                        <li>Telefon numarası</li>
                        <li>E-posta adresi</li>
                        <li>Adres bilgileri</li>
                        <li>Ödeme bilgileri (güvenli ödeme sistemleri üzerinden)</li>
                    </ul>
                    
                    <p><strong>Teknik Bilgiler:</strong></p>
                    <ul>
                        <li>IP adresi</li>
                        <li>Tarayıcı türü ve versiyonu</li>
                        <li>İşletim sistemi</li>
                        <li>Çerez bilgileri</li>
                        <li>Sayfa görüntüleme istatistikleri</li>
                    </ul>
                    
                    <h4>3. BİLGİLERİN KULLANIM AMAÇLARI</h4>
                    <p>Toplanan bilgiler aşağıdaki amaçlarla kullanılmaktadır:</p>
                    <ul>
                        <li>Teslimat hizmetlerinin sunulması</li>
                        <li>Müşteri iletişiminin sağlanması</li>
                        <li>Ödeme işlemlerinin gerçekleştirilmesi</li>
                        <li>Hizmet kalitesinin iyileştirilmesi</li>
                        <li>Yasal yükümlülüklerin yerine getirilmesi</li>
                        <li>Güvenlik ve dolandırıcılık önleme</li>
                        <li>Pazarlama faaliyetleri (izin verilmesi halinde)</li>
                    </ul>
                    
                    <h4>4. BİLGİ PAYLAŞIMI</h4>
                    <p>Kişisel bilgileriniz, aşağıdaki durumlar dışında üçüncü kişilerle paylaşılmaz:</p>
                    <ul>
                        <li>Hizmet sunumu için gerekli olan kurye ve lojistik firmaları</li>
                        <li>Ödeme işlemleri için ödeme hizmet sağlayıcıları</li>
                        <li>Yasal zorunluluklar (mahkeme kararı, savcılık talebi vb.)</li>
                        <li>Açık rızanızın bulunduğu durumlar</li>
                    </ul>
                    
                    <h4>5. VERİ GÜVENLİĞİ</h4>
                    <p>Point Kurye, kişisel bilgilerinizin güvenliğini sağlamak için:</p>
                    <ul>
                        <li>SSL sertifikası ile şifreli bağlantı kullanmaktadır</li>
                        <li>Güvenli sunucular ve veritabanları kullanmaktadır</li>
                        <li>Düzenli güvenlik güncellemeleri yapmaktadır</li>
                        <li>Erişim kontrolleri ve yetkilendirme sistemleri uygulamaktadır</li>
                    </ul>
                    
                    <h4>6. ÇEREZLER (COOKIES)</h4>
                    <p>Web sitemizde, kullanıcı deneyimini iyileştirmek için çerezler kullanılmaktadır:</p>
                    <ul>
                        <li><strong>Zorunlu Çerezler:</strong> Site işlevselliği için gerekli</li>
                        <li><strong>Analitik Çerezler:</strong> Site kullanım istatistikleri için</li>
                        <li><strong>Tercih Çerezleri:</strong> Kullanıcı tercihlerini hatırlamak için</li>
                    </ul>
                    <p>Tarayıcı ayarlarınızdan çerezleri yönetebilirsiniz. Ancak bazı çerezler devre dışı bırakıldığında sitenin bazı özellikleri çalışmayabilir.</p>
                    
                    <h4>7. VERİ SAKLANMA SÜRESİ</h4>
                    <p>Kişisel bilgileriniz, hizmet sunumu süresince ve yasal saklama süreleri boyunca saklanmaktadır. Yasal saklama süreleri sona erdiğinde, bilgileriniz güvenli bir şekilde silinir veya anonim hale getirilir.</p>
                    
                    <h4>8. HAKLARINIZ</h4>
                    <p>Kişisel verilerinizle ilgili olarak:</p>
                    <ul>
                        <li>Bilgilerinize erişim talep etme</li>
                        <li>Yanlış bilgilerin düzeltilmesini isteme</li>
                        <li>Bilgilerinizin silinmesini isteme</li>
                        <li>Veri işlemeye itiraz etme</li>
                        <li>Verilerinizin aktarılmasını isteme</li>
                    </ul>
                    <p>Bu haklarınızı kullanmak için bizimle iletişime geçebilirsiniz.</p>
                    
                    <h4>9. ÇOCUKLARIN GİZLİLİĞİ</h4>
                    <p>Hizmetlerimiz 18 yaş altındaki kişilere yönelik değildir. 18 yaş altındaki kişilerden bilerek kişisel bilgi toplamıyoruz.</p>
                    
                    <h4>10. DEĞİŞİKLİKLER</h4>
                    <p>Bu gizlilik sözleşmesi, Point Kurye tarafından güncellenebilir. Önemli değişiklikler web sitemizde duyurulur ve güncellenmiş sözleşme yayınlandığı tarihte yürürlüğe girer.</p>
                    
                    <h4>11. İLETİŞİM</h4>
                    <p>Gizlilik ile ilgili sorularınız için:</p>
                    <p>
                        <strong>Telefon:</strong> 0549 838 43 00<br>
                        <strong>E-posta:</strong> info@pointkurye.com<br>
                        <strong>Adres:</strong> Kasap Sokak, N:8/10 Kat:2, Esentepe/Şişli, İstanbul
                    </p>
                    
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
