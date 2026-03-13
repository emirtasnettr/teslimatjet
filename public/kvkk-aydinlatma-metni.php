<?php
require_once dirname(__DIR__) . '/config/config.php';

$pageTitle = 'KVKK Aydınlatma Metni';
require_once dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-10 col-xl-8">
        <div class="card content-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-shield-alt me-2"></i> KVKK Aydınlatma Metni</h5>
                <a href="<?= url('landing.php') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-home me-1"></i> Ana Sayfa
                </a>
            </div>
            <div class="card-body">
                <div class="legal-content">
                    <h4>1. VERİ SORUMLUSU</h4>
                    <p>
                        <strong>Ünvan:</strong> Point Kurye<br>
                        <strong>Adres:</strong> Kasap Sokak, N:8/10 Kat:2, Esentepe/Şişli, İstanbul<br>
                        <strong>Telefon:</strong> 0549 838 43 00<br>
                        <strong>E-posta:</strong> info@pointkurye.com
                    </p>
                    
                    <h4>2. TOPLANAN KİŞİSEL VERİLER</h4>
                    <p>Point Kurye, hizmet sunumu için aşağıdaki kişisel verileri toplamaktadır:</p>
                    <ul>
                        <li><strong>Kimlik Verileri:</strong> Ad, soyad</li>
                        <li><strong>İletişim Verileri:</strong> Telefon numarası, e-posta adresi, adres bilgisi</li>
                        <li><strong>Müşteri İşlem Verileri:</strong> Teslimat talepleri, ödeme bilgileri</li>
                        <li><strong>İşlem Güvenliği Verileri:</strong> IP adresi, çerez bilgileri</li>
                    </ul>
                    
                    <h4>3. KİŞİSEL VERİLERİN İŞLENME AMAÇLARI</h4>
                    <p>Toplanan kişisel veriler aşağıdaki amaçlarla işlenmektedir:</p>
                    <ul>
                        <li>Teslimat hizmetlerinin sunulması</li>
                        <li>Müşteri iletişiminin sağlanması</li>
                        <li>Ödeme işlemlerinin gerçekleştirilmesi</li>
                        <li>Yasal yükümlülüklerin yerine getirilmesi</li>
                        <li>Hizmet kalitesinin iyileştirilmesi</li>
                    </ul>
                    
                    <h4>4. KİŞİSEL VERİLERİN İŞLENME HUKUKİ SEBEPLERİ</h4>
                    <p>Kişisel verileriniz, 6698 sayılı Kişisel Verilerin Korunması Kanunu'nun 5. ve 6. maddelerinde belirtilen aşağıdaki hukuki sebeplere dayanılarak işlenmektedir:</p>
                    <ul>
                        <li>Açık rıza</li>
                        <li>Sözleşmenin kurulması veya ifası ile doğrudan doğruya ilgili olması</li>
                        <li>Yasal yükümlülüğün yerine getirilmesi</li>
                        <li>Meşru menfaatlerimiz</li>
                    </ul>
                    
                    <h4>5. KİŞİSEL VERİLERİN AKTARILMASI</h4>
                    <p>Kişisel verileriniz, yalnızca hizmet sunumu için gerekli olan durumlarda ve yasal zorunluluklar çerçevesinde üçüncü kişilerle paylaşılabilir:</p>
                    <ul>
                        <li>Kurye hizmeti sağlayıcıları</li>
                        <li>Ödeme hizmet sağlayıcıları</li>
                        <li>Yasal merciler (mahkeme kararı, savcılık talebi vb.)</li>
                    </ul>
                    
                    <h4>6. KİŞİSEL VERİLERİN SAKLANMA SÜRESİ</h4>
                    <p>Kişisel verileriniz, hizmet sunumu süresince ve yasal saklama süreleri boyunca saklanmaktadır. Yasal saklama süreleri sona erdiğinde, verileriniz silinir, yok edilir veya anonim hale getirilir.</p>
                    
                    <h4>7. VERİ SAHİBİNİN HAKLARI</h4>
                    <p>6698 sayılı KVKK'nın 11. maddesi uyarınca, kişisel verilerinizle ilgili olarak aşağıdaki haklara sahipsiniz:</p>
                    <ul>
                        <li>Kişisel verilerinizin işlenip işlenmediğini öğrenme</li>
                        <li>İşlenmişse buna ilişkin bilgi talep etme</li>
                        <li>İşlenme amacını ve bunların amacına uygun kullanılıp kullanılmadığını öğrenme</li>
                        <li>Yurt içinde veya yurt dışında aktarıldığı üçüncü kişileri bilme</li>
                        <li>Eksik veya yanlış işlenmişse düzeltilmesini isteme</li>
                        <li>İşlenmesini gerektiren sebeplerin ortadan kalkması halinde silinmesini veya yok edilmesini isteme</li>
                        <li>Düzeltme, silme, yok etme işlemlerinin aktarıldığı üçüncü kişilere bildirilmesini isteme</li>
                        <li>İşlenen verilerin münhasıran otomatik sistemler ile analiz edilmesi suretiyle aleyhinize bir sonucun ortaya çıkmasına itiraz etme</li>
                        <li>Kanuna aykırı işleme nedeniyle zarara uğramanız halinde zararın giderilmesini talep etme</li>
                    </ul>
                    
                    <h4>8. BAŞVURU YÖNTEMİ</h4>
                    <p>KVKK kapsamındaki haklarınızı kullanmak için:</p>
                    <p>
                        <strong>E-posta:</strong> info@pointkurye.com<br>
                        <strong>Adres:</strong> Kasap Sokak, N:8/10 Kat:2, Esentepe/Şişli, İstanbul<br>
                        <strong>Telefon:</strong> 0549 838 43 00
                    </p>
                    <p>Başvurularınız, en geç 30 gün içinde yanıtlanacaktır.</p>
                    
                    <h4>9. ÇEREZLER</h4>
                    <p>Web sitemizde, kullanıcı deneyimini iyileştirmek için çerezler kullanılmaktadır. Çerez politikamız hakkında detaylı bilgi için Gizlilik Sözleşmesi sayfasını ziyaret edebilirsiniz.</p>
                    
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
