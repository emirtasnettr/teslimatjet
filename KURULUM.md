# MAMP Kurulum ve Sorun Giderme

## Hızlı Kurulum

### 1. Veritabanı Kurulumu
1. MAMP'i başlatın
2. "Start Servers" butonuna tıklayın
3. phpMyAdmin'e gidin: http://localhost:8888/phpMyAdmin
4. Sol menüden "New" tıklayın
5. Database name: `delivery_system`
6. Collation: `utf8mb4_unicode_ci`
7. "Create" tıklayın
8. Üst menüden "Import" sekmesine gidin
9. `database/schema.sql` dosyasını seçin
10. "Go" tıklayın

### 2. Proje Erişimi

**Seçenek 1: Direkt Public Klasörüne Erişim (ÖNERİLEN)**
```
http://localhost:8888/delivery-system/public/login.php
```

**Seçenek 2: Root'tan Erişim**
```
http://localhost:8888/delivery-system/public/
```

### 3. Test Sayfası
Sistem durumunu kontrol etmek için:
```
http://localhost:8888/delivery-system/public/test.php
```

## Sorun Giderme

### "Not Found" Hatası

**Çözüm 1: Direkt dosya yolunu kullanın**
- `http://localhost:8888/delivery-system/public/login.php` şeklinde direkt erişin

**Çözüm 2: MAMP Document Root'u kontrol edin**
- MAMP → Preferences → Web Server
- Document Root'un `/Applications/MAMP/htdocs` olduğundan emin olun

**Çözüm 3: mod_rewrite kontrolü**
- MAMP → Preferences → Web Server → Apache
- `mod_rewrite` modülünün aktif olduğundan emin olun

**Çözüm 4: .htaccess dosyasını kontrol edin**
- `delivery-system/public/.htaccess` dosyasının mevcut olduğundan emin olun

### Veritabanı Bağlantı Hatası

**config/database.php dosyasını kontrol edin:**
```php
'host' => 'localhost',
'port' => '8889',  // MAMP MySQL portu
'username' => 'root',
'password' => 'root',  // MAMP varsayılan şifresi
```

Eğer MAMP şifreniz farklıysa, bu dosyayı düzenleyin.

### Session Hatası

**Çözüm:** `uploads/` klasörünün yazılabilir olduğundan emin olun:
```bash
chmod -R 777 delivery-system/uploads
```

## Varsayılan Kullanıcı

- **E-posta:** admin@delivery.com
- **Şifre:** admin123

## Hızlı Test

1. Test sayfasını açın: `http://localhost:8888/delivery-system/public/test.php`
2. Database bağlantısının başarılı olduğunu kontrol edin
3. Login sayfasına gidin: `http://localhost:8888/delivery-system/public/login.php`
4. Admin bilgileriyle giriş yapın

## Notlar

- MAMP Apache portu genellikle `8888`'dir
- MAMP MySQL portu genellikle `8889`'dur
- Eğer portlar farklıysa, `config/config.php` ve `config/database.php` dosyalarını güncelleyin
