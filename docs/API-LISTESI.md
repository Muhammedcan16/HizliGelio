# HızlıGelio — Mobil API / Endpoint Listesi

Bu belge, native mobil uygulama bağlanırken kullanılacak endpoint’leri özetler.  
Baz adres: `{BASE}` = `https://alanadiniz.com/hizligelio` (lokal: `http://localhost:8888/hizligelio`)

> **Önemli mimari not:** Projede ayrı bir “mobile REST API” katmanı yok. Oturum **PHP session cookie** (`PHPSESSID`) ile yürür. Sepet, kupon, CSRF ve OTP durumu `$_SESSION` içindedir. Mobil istemci mutlaka **cookie jar** tutmalı ve çoğu POST’ta `csrf_token` göndermelidir.

---

## 1. Ortak kurallar

| Konu | Detay |
|------|--------|
| Karakter seti | UTF-8 |
| Para birimi | TRY |
| Zaman dilimi | Europe/Istanbul |
| Auth | Session cookie; roller: `musteri`, `isletme`, `yonetici` |
| CSRF | Form / JSON POST’larda `csrf_token` alanı. Token, oturum açılmış herhangi bir HTML sayfasından veya `csrf_field()` üreten yanıttan alınır. Uyuşmazlıkta çoğu API `419` döner. |
| Telefon formatı | `05xxxxxxxxx` (11 hane). Sunucu `normalize_phone()` ile normalize eder. |
| Giriş eşleşmesi | Müşteri girişi: **e-posta + telefon + şifre** aynı hesaba ait olmalı. |
| OTP | `config/otp.php` → `enabled`. Kapalıysa şifre sonrası doğrudan login. Açıkken kod **e-posta** ile gider (SMS kullanılmaz). |
| JSON isteği | `Accept: application/json` ve/veya `X-Requested-With: XMLHttpRequest` |
| Hata gövdesi (JSON) | Genelde `{ "ok": false, "message"|"error": "..." }` |

### CSRF alma (öneri)

1. `GET {BASE}/pages/musteri/index.php` (veya giriş sayfası) → cookie set edilir.  
2. HTML içinden `name="csrf_token"` value’sunu parse et **veya** ileride dedicated `GET /api/csrf.php` eklenmeli.  
3. Sonraki POST’larda aynı cookie + `csrf_token` gönder.

---

## 2. Hazır JSON API’ler (`/api`)

### 2.1 Lokasyon cascade

`GET {BASE}/api/lokasyon.php`

| Query | Değer |
|-------|--------|
| `tip` | `iller` \| `ilceler` \| `mahalleler` |
| `il` | `tip=ilceler` veya `mahalleler` için zorunlu |
| `ilce` | `tip=mahalleler` için zorunlu |

**Başarı**
```json
{ "ok": true, "data": ["Adana", "..."] }
```
`mahalleler` için `data` string listesidir.

**Hata:** `400` `{ "ok": false, "error": "..." }`

---

### 2.2 Ters geocode (lat/lon → adres)

`GET {BASE}/api/konum.php?lat=41.01&lon=28.97`

**Başarı (özet)**
```json
{
  "ok": true,
  "label": "Kadıköy, İstanbul",
  "label_full": "...",
  "mahalle": "...",
  "ilce": "...",
  "il": "...",
  "lat": 41.01,
  "lon": 28.97
}
```

**Hata:** `422` geçersiz koordinat · `502` dış servis

---

### 2.3 İndirim çarkı

`POST {BASE}/api/cark_cevir.php`  
**Auth:** `musteri` session  
**Body (form):** `csrf_token`

**Kazanma**
```json
{
  "ok": true,
  "win": true,
  "index": 2,
  "etiket": "%10",
  "kod": "HGXXXX",
  "tip": "yuzde",
  "deger": 10,
  "min_sepet": 100,
  "aciklama": "",
  "isletmeler": ["Demo Market"],
  "expires_at": "2026-11-18 12:00:00",
  "detay_url": "/hizligelio/pages/musteri/kupon.php?kod=...",
  "message": "..."
}
```

**Kaçırma:** `{ "ok": true, "win": false, "index", "etiket", "message" }`  
**Zaten çevrilmiş / ödül yok:** `{ "ok": false, "message" }`  
**401:** `{ "ok": false, "message", "auth": true }`

---

### 2.4 KuryeGO senkron (cron / admin)

`GET {BASE}/api/kuryego_sync.php`  
**Auth:** `?key=` veya header `X-Sync-Key` (= `config/kuryego.php` → `sync_key`) **veya** `yonetici` session  
**Query:** `limit` (varsayılan 40)

```json
{ "ok": true, "data": { /* sync sonucu */ } }
```

---

## 3. Kimlik doğrulama

Tüm yollar HTML redirect dönebilir. Mobil için WebView veya ileride JSON wrapper gerekir. Cookie + CSRF şart.

| Endpoint | Method | Body | Sonuç |
|----------|--------|------|--------|
| `/pages/auth/giris.php` | POST | `csrf_token`, `email`, `telefon`, `sifre`, opsiyonel `return_to`, `from_modal=1` | OTP kapalı → login + redirect. OTP açık → `/otp_dogrula` veya `?auth=verify` |
| `/pages/auth/kayit.php` | POST | `csrf_token`, `ad`, `email`, `telefon`, `il`, `ilce`, `mahalle`, `adres`, `sifre`, `sifre2` | Müşteri oluşturur; OTP veya login |
| `/pages/auth/otp_dogrula.php` | POST | `csrf_token`, `action`=`verify`\|`resend`, `otp_id`, `otp_kod` | Doğrulama sonrası session |
| `/pages/auth/cikis.php` | GET | — | Session temizler |
| `/pages/auth/isletme_kayit.php` | POST | multipart: işletme alanları + `logo` | `isletme` kullanıcısı (`durum=beklemede`) |
| `/pages/isletme/giris.php` | GET | — | Müşteri anasayfaya `?auth=login` yönlendirir |
| `/pages/yonetim/giris.php` | POST | `login` (e-posta veya telefon), `sifre`, `csrf_token` | Yönetici paneli |
| `/pages/yonetim/giris.php?sayac=1` | GET | — | **JSON:** `{ "isletme": n, "musteri": n }` |
| `/pages/yonetim/cikis.php` | GET | — | Yönetici çıkış |

**Session user alanları (özet):** `id`, `ad`, `email`, `rol`, `telefon`, `adres`, `il`, `ilce`, `mahalle`

---

## 4. Müşteri — katalog (HTML GET)

JSON liste API’si yok; native için scrape/WebView veya yeni endpoint gerekir.

| Path | Query | Açıklama |
|------|-------|----------|
| `/pages/musteri/index.php` | `kategori`, `q`, `siralama`, `hizli`, `odeme`, `min_sepet`, `fiyat` | İşletme listesi |
| `/pages/musteri/isletme.php` | `id` (zorunlu), `onizleme=1` | Menü |
| `/pages/musteri/urun.php` | `id` | Ürün detay |
| `/pages/musteri/siparislerim.php` | `f`=`tumu`\|`aktif`\|`gecmis` | Siparişler (**musteri**) |
| `/pages/musteri/kupon.php` | `kod` | Kupon detay (**musteri**) |
| `/pages/musteri/sepet.php` | — | Sepet UI (**musteri**) |

---

## 5. Müşteri — sepet & sipariş (JSON destekli / form)

### 5.1 Sepete ekle — JSON

`POST {BASE}/pages/musteri/sepet_ekle.php`  
**Auth:** `musteri`  
**Header:** `Accept: application/json` (veya XHR)  
**Body:** `csrf_token`, `urun_id`, `adet`, seçenekler (`secenek[]` veya `secenek_grup_*`), opsiyonel `return_to`

**Başarı**
```json
{
  "ok": true,
  "message": "...",
  "cart_count": 3,
  "redirect": null,
  "product": { /* varsa */ }
}
```

**Başka işletme kilidi:** `ok: false`, `redirect` → sepet `?cart_lock=1`

---

### 5.2 Sepet güncelle — JSON

`POST {BASE}/pages/musteri/sepet.php`  
**Auth:** `musteri`  
**Body:** `csrf_token`, `action=guncelle`, `cart_key`, `adet`, `ajax=1` (veya Accept JSON)

**Yanıt alanları:** `ok`, `removed`, `adet`, `unit_price`, `line_total`, `ara_toplam`, `liste_toplam`, `kampanya_indirim`, `indirim`, `odenecek`, `cart_count`, `empty`, `kupon_aktif`

Diğer `action` değerleri (çoğunlukla redirect):

| action | Ek alanlar |
|--------|------------|
| `sil` | `cart_key` |
| `temizle` | — |
| `kupon_uygula` | `kupon_kodu` |
| `kupon_kaldir` | — |
| `temizle_ve_gec` | başka işletmeye geçiş |

---

### 5.3 Sipariş oluştur — form (JSON yok)

`POST {BASE}/pages/musteri/siparis_olustur.php`  
**Auth:** `musteri`

| Alan | Değer |
|------|--------|
| `csrf_token` | zorunlu |
| `adres_modu` | `kayitli` \| `yeni` |
| `adres_id` | kayitli |
| `il`, `ilce`, `mahalle`, `adres_detay` | yeni |
| `adres_kaydet`, `takma_ad` | opsiyonel |
| `odeme_yontemi` | `nakit` \| `kapida_pos` \| `kredi_karti` |
| Kart | `odeme_modu`, `kart_id` veya `kart_no`, `kart_sahibi`, `kart_skt`, `kart_cvv` (+ opsiyonel kaydet) |
| `notlar` | opsiyonel |

Başarı → `/pages/musteri/siparislerim.php`  
Sipariş başlangıç durumu: `hazirlaniyor`

**Sipariş durumları:** `beklemede` · `hazirlaniyor` · `yolda` · `teslim` · `iptal`

---

### 5.4 Sipariş iletişim — JSON

`POST {BASE}/pages/musteri/siparis_iletisim.php`  
**Auth:** `musteri`  
**Body:** `csrf_token`, `siparis_id`, `konu`, `notlar` (≤400)

`konu` örnekleri: `gecikme`, `eksik`, `yanlis`, `adres`, `odeme`, `iptal`, `diger`

```json
{ "ok": true, "kanal": "offline", "message": "..." }
```
veya
```json
{ "ok": true, "kanal": "restoran", "isletme": "...", "telefon": "05...", "message": "..." }
```

---

### 5.5 Adres / kart / ayar / yorum

| Path | Method | Auth | Body özeti | Yanıt |
|------|--------|------|------------|--------|
| `/pages/musteri/adres_islem.php` | POST | musteri | `action`=`ekle`\|`sil`\|`varsayilan` + adres alanları | Redirect settings |
| `/pages/musteri/kart_sil.php` | POST | musteri | `csrf_token`, `id` | Redirect |
| `/pages/musteri/ayarlar_guncelle.php` | POST | musteri | `ad`, `email`, `telefon`; e-posta/telefon değişince `mevcut_sifre`; opsiyonel yeni şifre | Redirect |
| `/pages/musteri/yorum_ekle.php` | POST | musteri | `siparis_id`, `yildiz` 1–5, `yorum` | Yalnızca `teslim` sipariş; sipariş başı 1 yorum |

---

## 6. İşletme paneli

### 6.1 JSON

| Path | Method | Auth | Yanıt |
|------|--------|------|--------|
| `/pages/isletme/siparisler.php?bildirim=1` | GET | isletme | `{ "ids": [1,2,...] }` — `hazirlaniyor`/`beklemede` (polling, ~8 sn) |
| `/pages/isletme/onizleme_kapat.php` | GET | isletme | `{ "ok": true }` |

### 6.2 Form POST (CSRF + isletme)

| Path | action / not |
|------|----------------|
| `/pages/isletme/siparisler.php` | `iptal`, `kendi_kurye`, `yola_cikti`, `teslim` + `id` |
| `/pages/isletme/kurye_cagir.php` | `cagir`, `sync`, `alindi`, `teslim` (platform kurye / KuryeGO) |
| `/pages/isletme/urunler.php` | `ekle`, `guncelle`, `sil`, `tasi` |
| `/pages/isletme/kategoriler.php` | `ekle`, `guncelle`, `sil`, `tasi` |
| `/pages/isletme/kampanyalar.php` | vitrin / indirim / kupon aksiyonları |
| `/pages/isletme/yorumlar.php` | `cevap`, `cevap_sil` |
| `/pages/isletme/ayarlar_guncelle.php` | profil, logo, harita, şifre |
| `/pages/isletme/platform_odeme.php` | `borc_ode` |
| `/pages/isletme/destek.php` | `mesaj` ≤2000 |

GET paneller: `index`, `siparisler`, `urunler`, `kategoriler`, `kampanyalar`, `yorumlar`, `kurye_cagir`, `muhasebe`, `platform_odeme`, `destek`

---

## 7. Yönetim paneli

| Path | Method | Not |
|------|--------|-----|
| `/pages/yonetim/site_onizleme.php` | GET | Önizleme başlat → müşteri index; `?kapat=1` → **204** |
| `/pages/yonetim/index.php` | POST | Çark ödülleri: `cark_ekle` / `cark_guncelle` / `cark_sil` |
| `/pages/yonetim/isletmeler.php` | POST | `durum`, `oranlar`, `kuryego_bagla`, `kuryego_kullanim` |
| `/pages/yonetim/musteriler.php` | POST | `hesap_durum` aktif/askida |
| `/pages/yonetim/kategoriler.php` | POST | `ekle`, `guncelle` |
| `/pages/yonetim/reklamlar.php` | POST | `ekle`, `guncelle`, `sil` (+ görsel upload) |
| `/pages/yonetim/muhasebe.php` | POST | `aktarim_kaydet`, `onayla`, `reddedildi` |
| `/pages/yonetim/destek.php` | POST | `isletme_id`, `mesaj` |
| `/pages/yonetim/ayarlar_guncelle.php` | POST | Yönetici profil/şifre |
| `/api/kuryego_sync.php` | GET | Bkz. §2.4 |

---

## 8. Mobil müşteri uygulaması — öncelik sırası

Native uygulama için **önce bağlanması gereken** yüzey:

1. Session + CSRF bootstrap  
2. `giris` / `kayit` / `otp_dogrula` / `cikis`  
3. `api/lokasyon.php` + `api/konum.php`  
4. Katalog (şimdilik HTML veya yeni REST)  
5. `sepet_ekle` + `sepet` (`guncelle` / kupon)  
6. `siparis_olustur`  
7. Sipariş listesi / takip (şimdilik HTML; JSON önerilir)  
8. `adres_islem`, `ayarlar_guncelle`, `siparis_iletisim`, `yorum_ekle`  
9. `api/cark_cevir.php`

### Eksik / önerilen yeni API’ler (henüz yok)

Mobil ekibin işini kolaylaştırmak için ileride eklenebilir:

| Öneri | Açıklama |
|-------|----------|
| `GET /api/csrf.php` | `{ token }` |
| `POST /api/auth/login.php` | JSON login + user |
| `GET /api/isletmeler.php` | Filtreli işletme listesi |
| `GET /api/isletme/{id}.php` | Menü + ürünler |
| `GET /api/siparisler.php` | Sipariş listesi + durum |
| `POST /api/siparis.php` | Sipariş oluştur (JSON) |
| Bearer / refresh token | Cookie yerine mobil-native auth |

---

## 9. İlgili dosyalar

| Dosya | Konu |
|-------|------|
| `config/app.php` | `base_url`, marka, muhasebe oranları |
| `config/otp.php` | OTP aç/kapa ve sürücüler |
| `config/kuryego.php` | KuryeGO + `sync_key` |
| `docs/OTP-DOGRULAMA.md` | OTP kanal detayı |
| `docs/KURYEGO-ENTEGRASYON.md` | Kurye entegrasyonu |
| `includes/auth.php` | Session / rol |
| `includes/helpers.php` | CSRF, sepet, telefon, fiyat |

---

*Son güncelleme: proje kod tabanına göre hazırlanmıştır. Endpoint eklenince bu dosya güncellenmelidir.*
