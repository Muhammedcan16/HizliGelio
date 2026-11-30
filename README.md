# HızlıGelio

> **Kapına hızlı gelsin.**

HızlıGelio, yerel işletmelerin menüsünü çevrimiçi sunup siparişleri yönetebildiği, müşterilerin ise yakınındaki işletmelerden dakikalar içinde sipariş verebildiği bir **yemek ve market sipariş platformu**dur. PHP ve MySQL ile geliştirilmiştir; ek bir çatı (framework) gerektirmez ve MAMP gibi standart bir yerel sunucu ortamında kolayca çalıştırılabilir.

Platform üç farklı kullanıcı rolünü tek bir altyapıda birleştirir:

| Rol | Kim için? | Temel amaç |
|-----|-----------|------------|
| **Müşteri** | Sipariş vermek isteyen son kullanıcı | Yakındaki işletmeleri keşfet, sepete ekle, sipariş ver ve takip et |
| **İşletme** | Restoran, market, kafe vb. esnaf | Menüsünü yönet, siparişleri hazırla, kampanya çıkar, kazancını izle |
| **Yönetici** | HızlıGelio operasyon ekibi | İşletmeleri onayla, kategorileri ve reklamları yönet, muhasebe ve destek süreçlerini takip et |

---

## İçindekiler

- [Neden HızlıGelio?](#neden-hızlıgelio)
- [Özellikler](#özellikler)
- [Teknik mimari](#teknik-mimari)
- [Kurulum (MAMP)](#kurulum-mamp)
- [Yapılandırma](#yapılandırma)
- [Demo hesaplar](#demo-hesaplar)
- [Klasör yapısı](#klasör-yapısı)
- [Kurye entegrasyonu (KuryeGO)](#kurye-entegrasyonu-kuryego)
- [Güvenlik notları](#güvenlik-notları)
- [Dokümantasyon](#dokümantasyon)
- [Katkıda bulunma](#katkıda-bulunma)
- [Lisans](#lisans)
- [İletişim](#iletişim)

---

## Neden HızlıGelio?

**Müşteri için**
- Adres bazlı arama: il, ilçe ve mahalleye göre yakındaki işletmeleri görürsün.
- Sepet tek işletmeyle sınırlıdır; karışık siparişler yerine net ve hatasız bir akış sunulur.
- Her işletmenin çalışma saatleri görünür; kapalı bir işletmeden sipariş vermeye çalışırsan açılış saatini ve kalan süreyi görürsün.
- Kayıtlı adresler, kayıtlı kartlar, kupon ve çark ödülleri ile sipariş deneyimi kişiselleştirilir.

**İşletme için**
- Tek panelden menü, kategori, kampanya, sipariş ve yorumları yönetirsin.
- Haftalık çalışma saatlerini belirlersin; saatin dışında sistem siparişleri otomatik olarak kapatır.
- Muhasebe ekranında gelir, komisyon, ödeme kesintisi ve kurye giderlerini gün, hafta ve ay bazında görürsün.
- Müşteri yorumlarına doğrudan cevap verebilir, platform destek ekibiyle mesajlaşabilirsin.

**Yönetici için**
- İşletmelerin durumunu (aktif, pasif, beklemede) yönetirsin.
- Anasayfadaki reklam alanlarını ve kategori görsellerini düzenlersin.
- Komisyon oranları, kurye ücreti ve işletme borç/ödeme süreçlerini izlersin.
- Sitenin vitrinini, işletme vitrinlerini ve kurumsal sayfaları önizleyebilirsin.

---

## Özellikler

### Müşteri deneyimi
- **Konum ve adres:** İl / ilçe / mahalle seçici, birden fazla adres kaydı, varsayılan adres ve başlıkta hızlı adres değiştirme.
- **Keşif:** İl bazlı filtre, kategori ve ürün araması, kampanyalı işletmeler, puana veya ilçeye göre sıralama.
- **İşletme sayfası:** Logo, açıklama, çalışma saatleri, harita bağlantısı, kategori bazlı menü ve **işletmenin kendi menüsünde arama**.
- **Ürün detayı:** Seçenek grupları (tek seçim / çoklu seçim), ek ücretler ve adet seçimi.
- **Sepet ve sipariş:** Tek işletmeden sipariş kuralı, stok kontrolü, minimum sepet tutarı, kupon ve indirim uygulaması.
- **Ödeme seçenekleri:** Nakit, kapıda POS ve kayıtlı kart ile kredi kartı seçenekleri arayüzde hazırdır. Canlı ödeme sağlayıcısı entegrasyonu ayrıca yapılandırılmalıdır.
- **Sipariş takibi:** Hazırlanıyor, yolda, teslim edildi ve iptal durumlarının canlı takibi; iptal gerekçesi kaydı.
- **Yorum ve puanlama:** Müşteriler işletmelere puan ve yorum bırakabilir.
- **Kayıt ve giriş:** E-posta veya telefonla giriş, doğrulama kodu (OTP) akışı, hesap ayarları ve şifre değişimi.
- **Çark çevir:** Kupon ödüllü şans çarkı.

### İşletme paneli
- **Anasayfa:** Aylık gelir/gider/net özeti, hazırlanan sipariş sayısı, puan ve yorum istatistikleri.
- **Çalışma gün ve saatleri:** Gün bazında açılış-kapanış saati; gece yarısını aşan vardiyalar; geçici olarak «şu an kapalıyım» seçeneği.
- **Siparişler:** Durum sekmeleri (tümü, hazırlanıyor, yolda, teslim, iptal), günlük / haftalık / aylık görünüm, tarih seçici.
- **Menü ve ürünler:** Kategori ve ürün yönetimi, görsel yükleme, stok, seçenek grupları (ek malzeme, boyut vb.).
- **Kampanyalar:** Yüzde veya tutar bazlı indirimler, tarih aralığı, belirli ürünlere veya tüm menüye uygulama.
- **Kurye çağırma:** Platform kuryesi veya kendi kuryen ile teslimat seçimi (bölge uygunluğuna göre).
- **Muhasebe:** Dönemsel kazanç dökümü, komisyon ve kesinti hesapları, platform borç ödemesi.
- **Yorumlar ve destek:** Müşteri yorumlarına yanıt, HızlıGelio destek ekibiyle mesajlaşma.
- **Vitrin önizleme:** Müşterinin göreceği işletme sayfasını panelden görüntüleme.

### Yönetici paneli
- İşletme yönetimi (onay, durum, komisyon ve kurye ayarları)
- Müşteri ve sipariş listeleri
- Kategori ve anasayfa reklam alanları
- Muhasebe, işletme ödemeleri ve alınacak ödemeler
- Destek mesajları ve site ayarları
- Site vitrini önizlemesi

### Kurumsal sayfalar
Hakkımızda, sıkça sorulan sorular, yardım merkezi, kullanım koşulları, gizlilik politikası, çerez politikası, aydınlatma metni, iletişim ve uygulama indirme sayfaları hazır gelir.

### Mobil uyumluluk
Müşteri arayüzü, işletme paneli ve formlar telefon ekranları için optimize edilmiştir (responsive düzen, dokunmatik dostu butonlar, alt sayfa tarzı menüler).

---

## Teknik mimari

| Katman | Teknoloji |
|--------|-----------|
| Sunucu tarafı | PHP 8.x (`declare(strict_types=1)`), PDO |
| Veritabanı | MySQL / MariaDB (utf8mb4, 25 tablo) |
| Arayüz | Saf HTML, CSS ve JavaScript (framework yok) |
| Yerel geliştirme | MAMP (Apache + MySQL) |
| Oturum | PHP session, CSRF koruması |

**Öne çıkan teknik kararlar**

- **Framework bağımsızlık:** Tüm sayfalar doğrudan PHP ile yazılmıştır; kurulum ve bakım kolaydır.
- **Şema güncellemeleri:** Yeni kolonlar (ör. çalışma saatleri, harita linki, iptal gerekçesi) hem `database/schema.sql` içinde hem de uygulama açılışında otomatik kontrol edilen `ensure_*` yardımcılarında tanımlıdır. Eski kurulumlar bu sayede kırılmadan güncellenir.
- **Tek kaynaklı işletme durumu:** İşletmenin açık/kapalı durumu tek bir yardımcı fonksiyondan (`isletme_acik_mi`) hesaplanır; sepete ekleme, sipariş oluşturma ve listeleme aynı kuralı kullanır.
- **Konum verisi:** Türkiye il / ilçe / mahalle verisi `data/il-ilce-mahalle.json` dosyasından okunur ve `api/lokasyon.php` üzerinden servis edilir.
- **Doğrulama (OTP):** E-posta ve SMS sürücüleri (`log`, `smtp`, `mail`, `netgsm`) yapılandırılabilir. Geliştirme modunda doğrulama kapalıdır.

---

## Kurulum (MAMP)

### Gereksinimler
- MAMP (macOS / Windows) veya eşdeğer bir Apache + PHP 8.x + MySQL ortamı
- Modern bir tarayıcı

### Adımlar

1. **Projeyi yerleştirin.** Repoyu MAMP'ın `htdocs` klasörüne klonlayın:
   ```bash
   cd /Applications/MAMP/htdocs
   git clone <bu-repo-adresi> hizligelio
   ```

2. **Sunucuyu başlatın.** MAMP'ta Apache ve MySQL servislerini çalıştırın.

3. **Veritabanını oluşturun.** phpMyAdmin üzerinden `database/schema.sql` dosyasını içe aktarın. Dosya `hizligelio` veritabanını ve tüm tabloları oluşturur, demo verileri de ekler.

4. **Veritabanı bağlantısını kontrol edin.** `config/database.php` dosyasında MAMP'ınızın port ve kullanıcı bilgilerini girin:
   - MAMP varsayılan MySQL portu genellikle `8889`'dur.
   - Varsayılan kullanıcı / şifre genellikle `root` / `root`'tur.

5. **Uygulamayı açın.** Tarayıcıda şu adresi açın:
   ```
   http://localhost:8888/hizligelio/
   ```

> **İpucu:** Adres ve port sizin MAMP ayarlarınıza göre değişebilir. Ana sayfa `config/app.php` içindeki `base_url` değerine göre çalışır.

---

## Yapılandırma

Ayarların çoğu `config/` klasöründe bulunur:

| Dosya | İçerik |
|-------|--------|
| `config/app.php` | Uygulama adı, `base_url`, saat dilimi (`Europe/Istanbul`), para birimi, muhasebe varsayılanları (komisyon, ödeme kesintisi, kurye ücreti) |
| `config/database.php` | MySQL host, port, veritabanı adı, kullanıcı ve şifre |
| `config/otp.php` | Doğrulama kodu süresi, deneme sayısı, e-posta ve SMS sürücüleri |
| `config/kuryego.php` | Kurye entegrasyonu ayarları (bkz. [Kurye entegrasyonu](#kurye-entegrasyonu-kuryego)) |

**Canlıya almadan önce mutlaka:**
- Veritabanı, SMTP ve SMS servislerine ait şifreleri değiştirin ve bu bilgileri repoda tutmayın.
- Muhasebe bölümündeki banka / IBAN bilgilerini kendi hesabınızla değiştirin.
- Doğrulama kodu gösterimini (`dev_show_code`) kapatın ve OTP'yi etkinleştirin.
- Yükleme klasörlerinde (`uploads/`) PHP çalıştırılmasını engelleyen `.htaccess` kuralının aktif olduğunu doğrulayın.

---

## Demo hesaplar

Veritabanı kurulduktan sonra aşağıdaki hesaplarla sistemi deneyebilirsiniz. **Bu hesaplar yalnızca yerel geliştirme içindir**; canlı ortamda silin veya şifrelerini değiştirin.

| Rol | E-posta | Şifre |
|-----|---------|-------|
| Müşteri | `musteri@hizligelio.test` | `123456` |
| İşletme | `isletme@hizligelio.test` | `123456` |
| İşletme (ek) | `burger@hizligelio.test`, `pizza@hizligelio.test` | `123456` |

Örnek veride yönetici hesabı bulunmaz. Yönetici paneline erişmek için yerel veritabanınızda `rol = 'yonetici'` olan bir kullanıcı oluşturmanız gerekir.

---

## Klasör yapısı

```
hizligelio/
├── api/             Konum, çark, kurye senkronu gibi JSON/yardımcı uç noktalar
├── assets/          CSS, JavaScript ve görseller
├── config/          Uygulama, veritabanı, OTP ve kurye ayarları
├── data/            Türkiye il / ilçe / mahalle verisi
├── database/        schema.sql ve migrate_*.sql dosyaları
├── docs/            Teknik dokümantasyon (API listesi, OTP akışı)
├── includes/        Bootstrap, kimlik doğrulama, yardımcılar, header / footer
├── pages/
│   ├── auth/        Giriş, kayıt, doğrulama, çıkış
│   ├── musteri/     Keşif, işletme, sepet, sipariş, adres ve hesap sayfaları
│   ├── isletme/     İşletme paneli (özet, siparişler, menü, kampanya, muhasebe)
│   ├── yonetim/     Yönetici paneli
│   └── kurumsal/    Kurumsal ve yasal sayfalar
├── storage/         Geliştirme logları (üretimde dışarıda tutulmalı)
└── uploads/         Ürün, logo ve kategori görselleri
```

Şema değişikliklerini takip etmek için `database/migrate_*.sql` dosyaları kullanılır; ilgili kolonlar uygulama tarafından da otomatik kontrol edilir.

---

## Kurye entegrasyonu (KuryeGO)

HızlıGelio, platform kuryesi için **KuryeGO** ile çalışacak şekilde tasarlanmıştır. İşletme, siparişini hazırlayıp «kurye çağır» dediğinde teslimat KuryeGO tarafında oluşturulur ve sipariş durumu senkronize edilir.

> **Önemli:** KuryeGO entegrasyonu, KuryeGO tarafında ayrı bir işyeri hesabı, API erişimi ve anahtar tanımlanmasını gerektirir. Bu bilgiler herkese açık olarak paylaşılmaz.
>
> Entegrasyonu kendi ortamınızda çalıştırmak veya HızlıGelio ile kurye hizmeti bağlamak istiyorsanız **KuryeGO yazılım ekibiyle iletişime geçmeniz** gerekir. Erişim ve test ortamı bilgileri için: **[KuryeGO iletişim bilgisi — buraya eklenecek]**

Entegrasyon kapalıyken de sistem çalışır: işletmeler kendi kuryesiyle teslimat yapabilir ve platform kurye seçeneği gizlenir.

Platform kuryesi yalnızca KuryeGO'nun hizmet verdiği illerde aktiftir; bölge dışında kalan işletmelere sistem bunu açıkça bildirir.

---

## Güvenlik notları

- Şifreler `password_hash` ile saklanır.
- Form gönderimlerinde CSRF token doğrulaması kullanılır.
- Veritabanı erişimi PDO ile yapılır; sorgularda hazırlanmış ifadeler (prepared statements) tercih edilir.
- `uploads/` klasöründe PHP çalıştırmayı engelleyen bir `.htaccess` kuralı bulunur.
- Bu proje geliştirme aşamasındadır; canlıya almadan önce bağımsız bir güvenlik incelemesi yapılması önerilir.

Güvenlik açığı bildirmek için lütfen açık bir issue yerine [İletişim](#iletişim) bölümündeki kanalı kullanın.

---

## Dokümantasyon

| Dosya | İçerik |
|-------|--------|
| [`docs/API-LISTESI.md`](docs/API-LISTESI.md) | Uç noktalar, form gönderimleri ve yanıt biçimleri |
| [`docs/OTP-DOGRULAMA.md`](docs/OTP-DOGRULAMA.md) | Doğrulama kodu akışı ve sürücü ayarları |

---

## Katkıda bulunma

1. Repoyu fork'layın ve yeni bir dal açın: `git checkout -b ozellik/harika-ozellik`
2. Değişikliklerinizi yapın ve PHP sözdizimini kontrol edin: `php -l dosya.php`
3. Şema değişikliği varsa hem `database/schema.sql` hem de ilgili `migrate_*.sql` dosyasını güncelleyin.
4. Commit mesajlarını açık yazın ve bir Pull Request açın.

Hata bildirimleri ve öneriler için issue açabilirsiniz. Lütfen yeniden üretme adımlarını ve ekran görüntüsünü ekleyin.

---

## Lisans

Bu proje henüz bir lisansla yayınlanmamıştır. Lisans seçimi yapılana kadar tüm hakları proje sahibine aittir.

---

## İletişim

- **Proje sahibi:** Muhammedcan
- **İletişim:** [e-posta veya web adresi buraya eklenecek]
- **Kurye entegrasyonu:** [KuryeGO iletişim bilgisi buraya eklenecek]

---

<p align="center">
  <strong>HızlıGelio</strong> · Kapına hızlı gelsin.
</p>
