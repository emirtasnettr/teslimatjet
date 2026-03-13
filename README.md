# PHP Delivery System - Teslimat/Kurye Yönetim Sistemi

3 taraflı teslimat yönetim sistemi: Operasyon Merkezi (Admin), Müşteri ve Kurye panelleri.

## 🚀 Kurulum (MAMP)

### 1. Veritabanı Kurulumu

1. MAMP'i başlatın
2. phpMyAdmin'e gidin (http://localhost:8888/phpMyAdmin)
3. Yeni veritabanı oluşturun: `delivery_system`
4. `database/schema.sql` dosyasını içe aktarın

### 2. Proje Klasörünü Kopyalama

```bash
# Projeyi MAMP htdocs klasörüne kopyalayın
cp -r delivery-system /Applications/MAMP/htdocs/
```

### 3. Veritabanı Ayarları

`config/database.php` dosyasını kontrol edin:

```php
'host' => 'localhost',
'port' => '8889',  // MAMP MySQL portu
'username' => 'root',
'password' => 'root',  // MAMP varsayılan şifresi
```

### 4. URL Yapılandırması

`config/config.php` dosyasında BASE_URL'i kontrol edin:

```php
define('BASE_URL', 'http://localhost:8888/delivery-system/public');
```

### 5. Klasör İzinleri

```bash
chmod -R 755 delivery-system
chmod -R 777 delivery-system/uploads
```

## 📋 Varsayılan Kullanıcılar

### Admin
- **E-posta:** admin@delivery.com
- **Şifre:** admin123

## 🎯 Özellikler

### Operasyon Merkezi (Admin)
- ✅ İstanbul ilçe bazlı teslimat ücretleri tanımlama
- ✅ Teslimatları drag & drop ile kuryelere atama
- ✅ Kurye ve müşteri yönetimi
- ✅ Müşteri kredi/bakiye yönetimi
- ✅ Teslimat durum takibi
- ✅ Fatura yükleme

### Müşteri Paneli
- ✅ Kayıt türü seçimi (Bireysel, Kurumsal, vb.)
- ✅ Çoklu adres yönetimi
- ✅ Yeni teslimat oluşturma
- ✅ Kredi paket başvurusu
- ✅ Teslimat takibi
- ✅ Fatura görüntüleme

### Kurye Paneli
- ✅ Atanan teslimatları görme
- ✅ Teslimat durumu güncelleme
- ✅ İş havuzundan teslimat alma
- ✅ Kazanç takibi
- ✅ Banka hesabı yönetimi

## 🛠️ Teknolojiler

- **Backend:** PHP 7.4+ (Saf PHP, PDO)
- **Veritabanı:** MySQL 5.7+
- **Frontend:** HTML5, CSS3, JavaScript (Vanilla)
- **UI Framework:** Bootstrap 5
- **İkonlar:** Font Awesome 6
- **Drag & Drop:** SortableJS

## 📁 Klasör Yapısı

```
delivery-system/
├── app/
│   ├── controllers/
│   ├── models/          # Veritabanı modelleri
│   ├── views/           # PHP view dosyaları
│   │   ├── admin/       # Admin paneli sayfaları
│   │   ├── customer/    # Müşteri paneli sayfaları
│   │   ├── courier/     # Kurye paneli sayfaları
│   │   └── layouts/     # Header/Footer
│   ├── helpers/         # Yardımcı fonksiyonlar
│   └── middleware/      # Auth ve Role middleware
├── public/
│   ├── assets/
│   │   ├── css/
│   │   ├── js/
│   │   └── images/
│   └── index.php        # Ana giriş noktası
├── config/
│   ├── database.php     # Veritabanı ayarları
│   └── config.php       # Genel ayarlar
├── database/
│   └── schema.sql       # Veritabanı şeması
└── uploads/             # Yüklenen dosyalar
    └── invoices/        # Faturalar
```

## 🔐 Güvenlik

- ✅ PDO Prepared Statements (SQL Injection koruması)
- ✅ XSS koruması (htmlspecialchars)
- ✅ CSRF token koruması
- ✅ Session tabanlı kimlik doğrulama
- ✅ Rol bazlı yetkilendirme

## 📝 Notlar

- MAMP kullanıyorsanız MySQL portu genellikle `8889`'dur
- Apache portu genellikle `8888`'dir
- Veritabanı şifresi varsayılan olarak `root`'tur
- Production'a geçerken `config/config.php` içindeki hata raporlamayı kapatın

## 🐛 Sorun Giderme

### Veritabanı bağlantı hatası
- MAMP'in çalıştığından emin olun
- `config/database.php` dosyasındaki port ve şifre bilgilerini kontrol edin

### Sayfa bulunamadı hatası
- `.htaccess` dosyasının mevcut olduğundan emin olun
- Apache mod_rewrite modülünün aktif olduğunu kontrol edin

### Dosya yükleme hatası
- `uploads/` klasörünün yazılabilir olduğundan emin olun
- Klasör izinlerini kontrol edin

## 📞 Destek

Sorularınız için issue açabilirsiniz.
