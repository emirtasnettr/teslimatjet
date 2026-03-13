# Muhasebe Uzmanı Rolü Kurulum Kılavuzu

## Kurulum Adımları

### 1. Veritabanı Migration'ını Çalıştırın

Migration dosyasını phpMyAdmin veya MySQL komut satırından çalıştırın:

```sql
-- Dosya: database/migrations/add_accountant_role.sql
```

Veya otomatik kurulum scriptini kullanın:

```
http://your-domain.com/setup-accountant.php?confirm=yes
```

### 2. Muhasebe Uzmanı Kullanıcısı Oluşturma

Otomatik script ile:
- `setup-accountant.php?confirm=yes` - Sadece Muhasebe Uzmanı için
- `setup-accounts.php?confirm=yes` - Tüm roller için (Admin, Kurye, Müşteri, Muhasebe Uzmanı)

Manuel olarak:
```sql
INSERT INTO users (email, password, role, full_name, phone, is_active) 
VALUES ('muhasebe@pointhub.com.tr', '$2y$10$...', 'accountant', 'Muhasebe Uzmanı', '5551234567', 1);
```

## Giriş Bilgileri

**E-posta:** muhasebe@pointhub.com.tr  
**Şifre:** muhasebe123

## Özellikler

### 1. Fatura Kesilmeyi Bekleyenler
- Teslim edilmiş ve fatura eklenmemiş siparişler listelenir
- Müşteri bazında gruplandırılmış görünüm
- Checkbox ile çoklu seçim
- Müşteri bazında "Tümünü Seç" özelliği
- Farklı müşterilerden sipariş seçildiğinde uyarı gösterilir

### 2. Fatura Ekle
- Seçilen siparişlerin önizlemesi
- Müşteri bilgileri ve toplam tutar gösterimi
- PDF dosya yükleme
- Fatura numarası girişi
- Tek veya çoklu sipariş için fatura oluşturma
- **Önemli:** Toplu fatura sadece aynı müşterinin siparişleri için kesilebilir

### 3. Kesilen Faturalar
- Tüm kesilen faturaların listesi
- Fatura numarası, müşteri, tutar, tarih bilgileri
- İlgili sipariş sayısı gösterimi
- Fatura indirme linki
- Fatura detay modal'ı (ilgili siparişlerle birlikte)

## Veritabanı Yapısı

### Yeni Tablo: invoice_deliveries
Fatura-sipariş ilişkisini tutar:
- `invoice_id` - Fatura ID
- `delivery_id` - Teslimat ID
- `created_at` - Oluşturulma tarihi

### Güncellenen Tablolar

**users:**
- `role` enum'a `'accountant'` eklendi

**invoices:**
- `total_amount` alanı eklendi (fatura toplam tutarı)

## Kullanım Senaryoları

### Senaryo 1: Tek Siparişe Fatura Ekleme
1. "Fatura Kesilmeyi Bekleyenler" sayfasına gidin
2. Bir sipariş seçin
3. "Fatura Ekle" butonuna tıklayın
4. Fatura bilgilerini girin ve PDF yükleyin
5. Kaydedin

### Senaryo 2: Aynı Müşterinin Birden Fazla Siparişine Toplu Fatura
1. "Fatura Kesilmeyi Bekleyenler" sayfasına gidin
2. Aynı müşterinin birden fazla siparişini seçin
3. "Fatura Ekle" butonuna tıklayın
4. Fatura bilgilerini girin ve PDF yükleyin
5. Kaydedin - Tüm seçili siparişler tek faturaya bağlanır

### Senaryo 3: Farklı Müşterilerden Sipariş Seçme
- Sistem otomatik olarak uyarı gösterir
- Toplu fatura sadece aynı müşterinin siparişleri için kesilebilir
- Farklı müşterilerden sipariş seçildiğinde işlem engellenir

## Notlar

- Fatura dosyaları `public/uploads/invoices/` klasörüne kaydedilir
- Sadece PDF formatı kabul edilir
- Maksimum dosya boyutu: 10MB
- Fatura-sipariş ilişkisi `invoice_deliveries` tablosunda tutulur
- Bir sipariş birden fazla faturaya bağlanamaz (UNIQUE constraint)
