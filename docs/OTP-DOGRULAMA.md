# HızlıGelio — E-posta / SMS Doğrulama (OTP) Rehberi

Bu belge, giriş ve üyelikte kullanılan **6 haneli doğrulama kodu** akışını, ücretsiz/ücretli seçenekleri ve canlıya alma adımlarını açıklar.

---

## 1. Akış özeti

1. Kullanıcı **e-posta veya telefon** + **şifre** girer.
2. Şifre doğruysa sistem 6 haneli bir kod üretir.
3. Kod seçilen kanala gönderilir:
   - E-posta seçildiyse → e-posta
   - Telefon seçildiyse → SMS
4. Popup’ta **Kodu gir** adımı açılır.
5. Kod doğruysa hesap doğrulanır ve **giriş tamamlanır**.

Aynı mantık **üye ol** sonrasında da çalışır: hesap oluşur → kod gider → onaylanınca oturum açılır.

| Ayar | Varsayılan | Açıklama |
|------|------------|----------|
| Kod uzunluğu | 6 hane | `config/otp.php` → `code_length` |
| Geçerlilik | 5 dakika | `ttl_seconds` = 300 |
| Yeniden gönderim | 60 sn | `resend_seconds` |
| Max deneme | 5 | `max_attempts` |

---

## 2. Ücretsiz gerçeklik

| Kanal | Sürdürülebilir ücretsiz? | Not |
|-------|-------------------------|-----|
| **E-posta** | Evet (limitli) | Log (tamamen ücretsiz) veya Brevo/Resend/SendGrid/Gmail günlük kota |
| **SMS** | Hayır | Gerçek SMS için kredi gerekir; geliştirmede `log` kullanılır |

---

## 3. E-posta seçenekleri

| Yol | Ücret | Ne yapar? | Ne zaman kullan? |
|-----|-------|-----------|------------------|
| **`log` sürücüsü** | Ücretsiz | Kodu `storage/otp.log` dosyasına yazar; `dev_show_code` açıksa ekranda da gösterir | Yerel geliştirme / MAMP |
| **Brevo / Resend / SendGrid** | Günlük ücretsiz kota | Gerçek e-posta gönderir | Test + canlı (düşük hacim) |
| **Gmail App Password** | Ücretsiz (kişisel) | Gmail SMTP ile gönderir | Kişisel test; yoğun üretim için önerilmez |
| **PHP `mail()`** | Sunucuya bağlı | `email.driver = mail` | Hosting `mail()` destekliyorsa |

### E-posta SMTP kurulumu

`config/otp.php` içinde:

```php
'email' => [
    'driver' => 'smtp', // log | smtp | mail
    'from_address' => 'noreply@senindomain.com',
    'from_name' => 'HızlıGelio',
    'smtp' => [
        'host' => 'smtp.brevo.com', // veya smtp.gmail.com / smtp.sendgrid.net
        'port' => 587,
        'encryption' => 'tls',
        'username' => 'SMTP_KULLANICI',
        'password' => 'SMTP_SIFRE_VEYA_API_KEY',
    ],
],
```

---

## 4. SMS seçenekleri

| Yol | Ücret | Ne yapar? | Ne zaman kullan? |
|-----|-------|-----------|------------------|
| **`log` sürücüsü** | Ücretsiz | SMS gitmez; kod `storage/otp.log` içine yazılır | Geliştirme |
| **Twilio trial** | Kısa süreli kredi | Gerçek SMS (trial bitince ücretli) | Deneme |
| **Netgsm** | Ücretli kredi | Türkiye için hazır sürücü (`sms.driver = netgsm`) | Canlı (TR) |

### Netgsm kurulumu

`config/otp.php` içinde:

```php
'sms' => [
    'driver' => 'netgsm', // log | netgsm
    'netgsm' => [
        'usercode' => 'NETGSM_KULLANICI',
        'password' => 'NETGSM_SIFRE',
        'msgheader' => 'ONAYLI_BASLIK',
        'endpoint' => 'https://api.netgsm.com.tr/sms/send/get',
    ],
],
```

> Not: Netgsm’de mesaj başlığının (`msgheader`) onaylı olması gerekir.

---

## 5. Dosya ve altyapı haritası

| Dosya / yol | Görev |
|-------------|--------|
| `config/otp.php` | Sürücü, SMTP, Netgsm, TTL, `dev_show_code` |
| `includes/otp.php` | Kod üretme, gönderme, doğrulama, log |
| `pages/auth/giris.php` | Şifre OK → OTP gönder → doğrulama adımı |
| `pages/auth/kayit.php` | Kayıt sonrası OTP |
| `pages/auth/otp_dogrula.php` | Kodu onayla / yeniden gönder |
| `includes/login_modal.php` | Popup: giriş / üye ol / **Kodu gir** |
| `storage/otp.log` | Geliştirme logu (gönderilen kodlar) |
| `dogrulama_kodlari` tablosu | Kod hash, hedef, süre, deneme sayısı |
| `kullanicilar.email_dogrulandi` | E-posta doğrulandı mı |
| `kullanicilar.telefon_dogrulandi` | Telefon doğrulandı mı |

---

## 6. Geliştirme vs canlı

### OTP şu an kapalı (geliştirme)

`config/otp.php` içinde:

```php
'enabled' => false,
```

Bu ayarda e-posta/SMS kodu **istenmez**; şifre doğruysa doğrudan giriş / kayıt tamamlanır.  
Altyapı duruyor; canlıda `'enabled' => true` yapman yeterli.

### OTP açıkken geliştirme ayarı

```php
'enabled' => true,
'dev_show_code' => true,
'email' => [ 'driver' => 'log', ... ],
'sms'   => [ 'driver' => 'log', ... ],
```

- Kod flash mesajında veya `storage/otp.log` içinde görünür.
- Gerçek e-posta / SMS gitmez → **maliyet yok**.

### Canlıya alma kontrol listesi

1. `enabled` → **`true`**
2. `dev_show_code` → **`false`**
3. E-posta: `email.driver` → **`smtp`** (+ host, kullanıcı, şifre)
4. SMS: `sms.driver` → **`netgsm`** (+ usercode, password, onaylı başlık)
5. `from_address` gerçek domain ile uyumlu olsun (spam’e düşmemek için)
6. `storage/` yazılabilir olsun; production’da log’u rotasyonla sınırlayın
7. HTTPS kullanın (oturum + form güvenliği)

---

## 7. Test senaryoları

### E-posta ile giriş (log sürücüsü)

1. Ana sayfa → **Giriş Yap**
2. E-posta: `musteri@hizligelio.test` · Şifre: `123456`
3. **Devam et** → Kod gönderilir
4. Kodu flash’tan veya `storage/otp.log` dosyasından oku
5. **Kodu gir** → onayla → giriş

### Telefon ile üyelik (log sürücüsü)

1. **Üye ol** → Telefon switch
2. `05xxxxxxxxx` + şifre
3. Kod `storage/otp.log` içinde `SMS → 05... | KOD=......` satırında
4. Popup’ta kodu gir → giriş

### SMTP / Netgsm smoke test

1. `config/otp.php` sürücülerini değiştir
2. Kendi gerçek e-posta / telefonunla bir kez dene
3. `storage/otp.log` satırında `SMTP OK` veya Netgsm cevap kodunu kontrol et

---

## 8. Güvenlik notları

- Veritabanında **düz kod saklanmaz**; `password_hash` ile hash tutulur.
- Süre dolunca ve max deneme aşılınca kod geçersiz sayılır.
- Yeniden gönderim için bekleme süresi vardır (spam / maliyet kontrolü).
- Canlıda `dev_show_code` asla açık bırakılmamalıdır.
- SMTP ve Netgsm şifrelerini git’e commit etmeyin; mümkünse ortam değişkeni kullanın.

---

## 9. Hızlı referans — `config/otp.php`

```php
return [
    'code_length' => 6,
    'ttl_seconds' => 300,
    'resend_seconds' => 60,
    'max_attempts' => 5,
    'dev_show_code' => true, // canlıda false

    'email' => [
        'driver' => 'log', // log | smtp | mail
        // ...
    ],

    'sms' => [
        'driver' => 'log', // log | netgsm
        // ...
    ],
];
```

---

*Belge, HızlıGelio OTP altyapısına göredir. Sürücü veya tablo değişirse bu dosyayı güncelleyin.*
