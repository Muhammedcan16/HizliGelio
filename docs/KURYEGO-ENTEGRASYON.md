# KuryeGO × HızlıGelio Entegrasyon Planı

Bu doküman, KuryeGO mobil API’sinin incelenmesi ve HızlıGelio’da işletme kaydı + kurye çağırma sürecinin nasıl bağlanacağını özetler.

**API kaynağı:** `kuryego_mobil_uygulama_ic_in_api_listesi.md`  
**Base URL (canlı):** `https://kuryego.net/api/v1/`  
**Zaman dilimi:** `Europe/Istanbul`

---

## Hizmet bölgeleri (platform kurye)

Platform kurye butonları yalnızca işletmenin `il` değeri `config/kuryego.php` → `hizmet_iller` listesindeyse aktiftir.

- Liste dışı / boş liste → **Platform kurye çağır** deaktif
- Hover (`title`) + tıklanınca toast: bölgede KuryeGO kuryesi yok mesajı
- Kendi kurye seçeneği her zaman kullanılabilir
- Sunucu: `kurye_cagir` → `action=cagir` bölge dışıysa reddedilir

İl eklemek için `config/kuryego.php` içindeki `hizmet_iller` dizisine ekleyin (örn. `'ISTANBUL'`).

---


## 1. Mevcut durum (HızlıGelio)

| Parça | Durum |
|--------|--------|
| `config/kuryego.php` | Yerel/canlı API URL + DB köprüsü; `register_on_isletme_kayit` |
| `includes/kuryego.php` | HTTP + multipart register + sync + muhasebe |
| `pages/auth/isletme_kayit.php` | KuryeGO alanları + eşzamanlı `auth/register.php` |
| `pages/isletme/kurye_cagir.php` | KuryeGO delivery + senkron (hesap `active` olmalı) |
| `pages/yonetim/muhasebe.php?sekme=kuryego` | Kurye kazanç / kalan ödeme |
| `pages/yonetim/isletmeler.php` | Manuel KuryeGO bağlama (yedek) |
| `api/kuryego_sync.php` | Açık sipariş poll |

**Akış:** HG kayıt → KuryeGO `pending` → KuryeGO admin onay → HG’de kurye çağır (bölge aktifse) → süreç KuryeGO içinde, durum API/senkron ile HG’ye akar.

**Domain:** Aynı sunucu, farklı domain — yalnızca `config/kuryego.php` → `base_url` değişir
(örn. `https://kuryego.net/api/v1/`).

Hedef: Manuel alım/teslim yerine KuryeGO süreci; HG paneli tek yönetim noktası.

---

## 2. API’den çıkan mimari gerçek

KuryeGO, **platform master-key ile “senin adına işletme aç”** modeli sunmuyor.

Her işletmenin kendi **`isyeri`** hesabı vardır:

| HızlıGelio adımı | KuryeGO karşılığı |
|------------------|-------------------|
| İşletme kaydı | `POST auth/register.php` (`account_type=isyeri`) → genelde `status=pending` |
| Onay sonrası | Hesap **`active`** olmalı (sipariş / havuz için şart) |
| Kurye çağır | İşletme Bearer token ile `POST business/deliveries.php` |
| Kurye paketi aldı | Kurye app: `picked_up` → HG’de `yolda` |
| Teslim | Kurye app: `delivered` + `payment_method` → HG’de `teslim` |

### Kritik eksik: Webhook

Dokümanda **sunucuya webhook** yok. Durum güncellemesi mobil tarafta (kurye aksiyonları + FCM) dönüyor.

HG’nin otomatik güncellemesi için seçenekler:

1. **Polling** — `GET business/deliveries.php` / `GET sync.php` (cron, 30–60 sn)
2. KuryeGO’dan **webhook** talep etmek (tercih edilen uzun vadeli çözüm)

---

## 3. Kullanılacak başlıca uçlar

### Kimlik

- `POST auth/register.php` — işyeri kayıt (multipart)
- `POST auth/login.php` — token alma (`data.token`, ~90 gün)
- `POST auth/logout.php`
- `GET me.php`

### İşyeri teslimat

- `POST business/deliveries.php` — yeni kurye siparişi (**201**)
- `GET business/deliveries.php` — liste
- `GET business/deliveries.php?id={id}` — detay + events
- `POST business/delivery-cancel.php` — iptal (yalnızca `open`)
- `GET business/couriers-nearby.php`
- `GET business/courier-track.php?dr_id={id}`

### Ortak kurallar

```
Authorization: Bearer <token>
Content-Type: application/json
Accept: application/json
```

Kayıt / logo: `multipart/form-data`.

Yanıt: `{ "ok": true, "data": {} }` veya `{ "ok": false, "error": "...", "code": "..." }`.

### Teslimat status akışı (KuryeGO)

```
open → assigned → picked_up → delivered
iptal: cancelled (yalnızca open)
```

### Ödeme (KuryeGO `delivered` anında)

`payment_method` zorunlu: `nakit` | `iban` | `kredi_karti`  
(Eşdeğerler: `cash`→nakit; `online`/`kart`/`card`→kredi_karti)

Bu alan **müşteri → işyeri** ödemesidir. Kurye ücreti KuryeGO üzerinden ödenir.

---

## 4. Hedef uçtan uca akış

```
1) HG'de işletme kaydı
      ↓
2) Aynı anda KuryeGO auth/register (multipart, account_type=isyeri)
      ↓  entity_id + email + şifre HG'de saklanır
3) KuryeGO'da onay (pending → active)
      ↓
4) Müşteri siparişi → HG durum: hazirlaniyor
      ↓
5) Panel: Kurye çağır → login/token → POST business/deliveries.php
      ↓  kuryego_delivery_id kaydı
6) Poll/webhook: open → assigned → picked_up → delivered
      ↓
7) HG durum: yolda (picked_up) / teslim (delivered)
```

---

## 5. Alan eşlemesi (işletme kaydı)

| KuryeGO alanı | HG alanı | Not |
|---------------|----------|-----|
| `company_name` | `isletme_adi` | Doğrudan |
| `tax_number` (10 hane) | `vergi_no` | Şu an opsiyonel → **zorunlu + doğrulama** |
| `owner_tc` (11 hane) | — | **Forma eklenmeli** |
| `owner_first_name` / `owner_last_name` | `yetkili_ad` | Ad–soyad ayrılmalı |
| `owner_email` | `email` | |
| `password` (min 6) | kayıt şifresi | Aynı veya sistem üretimi |
| `phone_mobile` | `telefon` | |
| `address` | il + ilçe + mahalle + adres | Tek string birleştir |
| `company_logo` | `logo` | Opsiyonel multipart |

### Sipariş → delivery body

| KuryeGO | Kaynak |
|---------|--------|
| `delivery_city` | Sipariş / adres il |
| `delivery_district` | İlçe |
| `delivery_neighborhood` | Mahalle |
| `delivery_street` / `delivery_address` | Detay adres |
| `customer_phone` | Müşteri telefon |
| `package_note` | Ürün özeti |
| `package_quantity` | 1–3 |
| `pickup_address` | Boş bırakılırsa işletme adresi kullanılır |

### Ödeme map (HG → KuryeGO delivered)

| HG `odeme_yontemi` | KuryeGO `payment_method` |
|--------------------|--------------------------|
| `nakit` | `nakit` |
| `kart` / `kredi_karti` | `kredi_karti` |
| `kapida_pos` | Netleştirilecek (`kredi_karti` önerisi) |

---

## 6. Veritabanı eklemeleri (öneri)

### `isletmeler`

- `kuryego_entity_id` — KuryeGO işyeri id
- `kuryego_email`
- `kuryego_password_enc` — şifreli saklama
- `kuryego_token`
- `kuryego_token_expires`
- `kuryego_status` — `pending` | `active` | `suspended` | `error`
- `owner_tc` (veya ayrı kolon) — kayıt için

### `siparisler`

- `kuryego_delivery_id`
- Mevcut: `kurye_cagrildi_at`, `kurye_alindi_at`, `kurye_teslim_at`
- İsteğe bağlı: `kuryego_status` (`open` / `assigned` / `picked_up` / `delivered` / `cancelled`)

---

## 7. Kod yapısı (öneri)

| Dosya | Görev |
|-------|--------|
| `config/kuryego.php` | Base URL, timeout, mock flag |
| `includes/kuryego.php` | HTTP client: register, login, createDelivery, getDelivery, cancel, sync |
| `pages/auth/isletme_kayit.php` | Kayıt sonrası KuryeGO register hook |
| `pages/isletme/kurye_cagir.php` | `cagir` → createDelivery; alım/teslim poll’dan |
| `api/kuryego_sync.php` veya cron | Durum senkronu |
| Local | `KURYEGO_MOCK=1` ile sahte create + sahte status |

Token: login sonrası cache; süre bitince yenile (~90 gün).

---

## 8. Karar bekleyen konular

Kodlamadan önce netleştirilmeli:

1. **Onay:** KuryeGO `pending` → `active` dönüşümünü kim yapar? (KuryeGO admin / HG yönetim / otomatik)
2. **Şifre:** KuryeGO’ya HG şifresi mi, sistem üretsin mi (işletme görmesin)?
3. **Webhook vs polling:** Webhook istenecek mi, yoksa 30–60 sn poll yeterli mi?
4. **Mevcut işletmeler:** Eski kayıtlar için “KuryeGO’ya bağla” aksiyonu?
5. **Sandbox / test:** Canlı dışında test ortamı veya test hesabı var mı?
6. **TC + vergi no:** Kayıt formuna hemen ekleniyor mu?
7. **Kapıda POS** → KuryeGO `payment_method` eşlemesi

---

## 9. Uygulama sırası (kararlar sonrası)

1. `includes/kuryego.php` + `config/kuryego.php` client
2. İşletme kayıt formuna TC / vergi no + register hook
3. `kurye_cagir` → `POST business/deliveries.php`
4. Sync / poll job → `picked_up` / `delivered` → HG durum
5. Local mock mode (API yokken geliştirme)
6. (Opsiyonel) İptal, canlı konum, yakın kuryeler UI

---

## 10. Referans: mobil bağlama sırası (API dokümanı)

1. Base URL: `https://kuryego.net/api/v1/`
2. Login → Bearer token sakla
3. FCM (`push/fcm.php`) — mobil uygulama; HG sunucu için zorunlu değil
4. `sync.php` + listeler
5. İşyeri: adres API → `POST business/deliveries.php`
6. Kurye: pool → claim → location → picked_up → delivered + payment_method

Hata olursa: HTTP + `code` + path paylaşılmalı.

---

## 11. İlgili HG dosyaları

- `pages/isletme/kurye_cagir.php` — kurye çağırma UI
- `pages/isletme/siparisler.php` — sipariş listesi / iptal
- `pages/auth/isletme_kayit.php` — işletme kaydı
- `database/schema.sql` — `isletmeler`, `siparisler`
- `database/migrate_siparis_kurye.sql` — kurye zaman damgaları

---

*Son güncelleme: planlama notları — uygulama kararlar netleştikten sonra başlar.*
