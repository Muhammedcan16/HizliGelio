CREATE DATABASE IF NOT EXISTS hizligelio
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE hizligelio;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS yorumlar;
DROP TABLE IF EXISTS siparis_kalemleri;
DROP TABLE IF EXISTS siparisler;
DROP TABLE IF EXISTS urun_secenekleri;
DROP TABLE IF EXISTS urun_secenek_gruplari;
DROP TABLE IF EXISTS urunler;
DROP TABLE IF EXISTS kategoriler;
DROP TABLE IF EXISTS musteri_kartlar;
DROP TABLE IF EXISTS musteri_adresler;
DROP TABLE IF EXISTS isletmeler;
DROP TABLE IF EXISTS kullanicilar;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE kullanicilar (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ad VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  telefon VARCHAR(20) DEFAULT NULL,
  UNIQUE KEY uniq_kullanici_telefon (telefon),
  email_dogrulandi TINYINT(1) NOT NULL DEFAULT 0,
  telefon_dogrulandi TINYINT(1) NOT NULL DEFAULT 0,
  sifre VARCHAR(255) NOT NULL,
  rol ENUM('musteri', 'isletme', 'yonetici') NOT NULL DEFAULT 'musteri',
  adres TEXT DEFAULT NULL,
  il VARCHAR(50) DEFAULT NULL,
  ilce VARCHAR(80) DEFAULT NULL,
  mahalle VARCHAR(120) DEFAULT NULL,
  hesap_durum ENUM('aktif','askida') NOT NULL DEFAULT 'aktif',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE isletmeler (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kullanici_id INT UNSIGNED NOT NULL UNIQUE,
  isletme_adi VARCHAR(150) NOT NULL,
  isletme_turu VARCHAR(80) NOT NULL,
  yetkili_ad VARCHAR(100) NOT NULL,
  vergi_no VARCHAR(20) DEFAULT NULL,
  vergi_dairesi VARCHAR(100) DEFAULT NULL,
  aciklama TEXT DEFAULT NULL,
  calisma_saatleri JSON NULL DEFAULT NULL,
  manuel_kapali TINYINT(1) NOT NULL DEFAULT 0,
  logo VARCHAR(500) DEFAULT NULL,
  durum ENUM('beklemede', 'aktif', 'pasif') NOT NULL DEFAULT 'aktif',
  il VARCHAR(50) NOT NULL,
  ilce VARCHAR(80) NOT NULL,
  mahalle VARCHAR(120) NOT NULL,
  adres TEXT DEFAULT NULL,
  harita_link VARCHAR(500) DEFAULT NULL,
  komisyon_orani DECIMAL(5,4) NOT NULL DEFAULT 0.1000,
  odeme_kesinti_orani DECIMAL(5,4) NOT NULL DEFAULT 0.0250,
  kurye_ucreti DECIMAL(10,2) NOT NULL DEFAULT 29.90,
  kuryego_entity_id INT UNSIGNED NULL DEFAULT NULL,
  kuryego_email VARCHAR(190) NULL DEFAULT NULL,
  kuryego_password_enc TEXT NULL DEFAULT NULL,
  kuryego_token TEXT NULL DEFAULT NULL,
  kuryego_token_expires DATETIME NULL DEFAULT NULL,
  kuryego_status VARCHAR(40) NULL DEFAULT NULL,
  owner_tc VARCHAR(11) NULL DEFAULT NULL,
  owner_first_name VARCHAR(80) NULL DEFAULT NULL,
  owner_last_name VARCHAR(80) NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_isletme_kullanici
    FOREIGN KEY (kullanici_id) REFERENCES kullanicilar(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kategoriler (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ad VARCHAR(100) NOT NULL,
  aciklama VARCHAR(255) DEFAULT NULL,
  gorsel VARCHAR(500) DEFAULT NULL,
  sira INT NOT NULL DEFAULT 0,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE urunler (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  isletme_id INT UNSIGNED NOT NULL,
  kategori_id INT UNSIGNED NOT NULL,
  ad VARCHAR(150) NOT NULL,
  aciklama TEXT DEFAULT NULL,
  fiyat DECIMAL(10,2) NOT NULL,
  kampanya_fiyat DECIMAL(10,2) DEFAULT NULL,
  stok INT NOT NULL DEFAULT 0,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  sira INT NOT NULL DEFAULT 0,
  gorsel VARCHAR(500) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_urun_isletme
    FOREIGN KEY (isletme_id) REFERENCES isletmeler(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_urun_kategori
    FOREIGN KEY (kategori_id) REFERENCES kategoriler(id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE siparisler (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  musteri_id INT UNSIGNED NOT NULL,
  isletme_id INT UNSIGNED NOT NULL,
  durum ENUM('beklemede', 'hazirlaniyor', 'yolda', 'teslim', 'iptal') NOT NULL DEFAULT 'hazirlaniyor',
  teslimat_modu VARCHAR(20) NULL DEFAULT NULL COMMENT 'platform|kendi',
  kurye_cagrildi_at TIMESTAMP NULL DEFAULT NULL,
  kurye_alindi_at TIMESTAMP NULL DEFAULT NULL,
  kurye_teslim_at TIMESTAMP NULL DEFAULT NULL,
  kuryego_delivery_id INT UNSIGNED NULL DEFAULT NULL,
  kuryego_status VARCHAR(40) NULL DEFAULT NULL,
  kuryego_courier_id INT UNSIGNED NULL DEFAULT NULL,
  kuryego_courier_name VARCHAR(160) NULL DEFAULT NULL,
  kuryego_courier_phone VARCHAR(40) NULL DEFAULT NULL,
  kuryego_courier_earning DECIMAL(10,2) NULL DEFAULT NULL,
  kuryego_business_fee DECIMAL(10,2) NULL DEFAULT NULL,
  kuryego_synced_at DATETIME NULL DEFAULT NULL,
  toplam DECIMAL(10,2) NOT NULL DEFAULT 0,
  teslimat_adresi TEXT NOT NULL,
  notlar TEXT DEFAULT NULL,
  iptal_gerekce VARCHAR(500) NULL DEFAULT NULL,
  odeme_yontemi VARCHAR(20) NOT NULL DEFAULT 'kart',
  kart_son4 CHAR(4) DEFAULT NULL,
  kupon_kodu VARCHAR(24) DEFAULT NULL,
  indirim_tutari DECIMAL(10,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_siparis_musteri
    FOREIGN KEY (musteri_id) REFERENCES kullanicilar(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_siparis_isletme
    FOREIGN KEY (isletme_id) REFERENCES isletmeler(id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE siparis_kalemleri (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  siparis_id INT UNSIGNED NOT NULL,
  urun_id INT UNSIGNED NOT NULL,
  urun_adi VARCHAR(150) NOT NULL,
  adet INT NOT NULL DEFAULT 1,
  birim_fiyat DECIMAL(10,2) NOT NULL,
  secenekler TEXT DEFAULT NULL,
  CONSTRAINT fk_kalem_siparis
    FOREIGN KEY (siparis_id) REFERENCES siparisler(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_kalem_urun
    FOREIGN KEY (urun_id) REFERENCES urunler(id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE yorumlar (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  siparis_id INT UNSIGNED NOT NULL UNIQUE,
  musteri_id INT UNSIGNED NOT NULL,
  isletme_id INT UNSIGNED NOT NULL,
  yildiz TINYINT UNSIGNED NOT NULL,
  yorum TEXT DEFAULT NULL,
  cevap TEXT DEFAULT NULL,
  cevap_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_yorum_siparis
    FOREIGN KEY (siparis_id) REFERENCES siparisler(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_yorum_musteri
    FOREIGN KEY (musteri_id) REFERENCES kullanicilar(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_yorum_isletme
    FOREIGN KEY (isletme_id) REFERENCES isletmeler(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT chk_yildiz CHECK (yildiz BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE urun_secenek_gruplari (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  urun_id INT UNSIGNED NOT NULL,
  baslik VARCHAR(120) NOT NULL,
  tip ENUM('tek','cok') NOT NULL DEFAULT 'cok',
  zorunlu TINYINT(1) NOT NULL DEFAULT 0,
  sira INT NOT NULL DEFAULT 0,
  CONSTRAINT fk_secenek_grup_urun
    FOREIGN KEY (urun_id) REFERENCES urunler(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  KEY idx_secenek_grup_urun (urun_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE urun_secenekleri (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  grup_id INT UNSIGNED NOT NULL,
  ad VARCHAR(120) NOT NULL,
  fiyat_farki DECIMAL(10,2) NOT NULL DEFAULT 0,
  sira INT NOT NULL DEFAULT 0,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_secenek_grup
    FOREIGN KEY (grup_id) REFERENCES urun_secenek_gruplari(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  KEY idx_secenek_grup (grup_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE musteri_adresler (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  musteri_id INT UNSIGNED NOT NULL,
  takma_ad VARCHAR(80) NOT NULL,
  il VARCHAR(50) NOT NULL,
  ilce VARCHAR(80) NOT NULL,
  mahalle VARCHAR(120) NOT NULL,
  adres_detay TEXT NOT NULL,
  varsayilan TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_adres_musteri
    FOREIGN KEY (musteri_id) REFERENCES kullanicilar(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  KEY idx_adres_musteri (musteri_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE musteri_kartlar (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  musteri_id INT UNSIGNED NOT NULL,
  takma_ad VARCHAR(80) NOT NULL DEFAULT 'Kartım',
  kart_sahibi VARCHAR(120) NOT NULL,
  son4 CHAR(4) NOT NULL,
  marka VARCHAR(20) NOT NULL DEFAULT 'kart',
  son_kullanma_ay TINYINT UNSIGNED NOT NULL,
  son_kullanma_yil SMALLINT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_kart_musteri
    FOREIGN KEY (musteri_id) REFERENCES kullanicilar(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  KEY idx_kart_musteri (musteri_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Demo hesaplar (şifre: 123456)
INSERT INTO kullanicilar (ad, email, telefon, sifre, rol, adres, il, ilce, mahalle) VALUES
('Demo Müşteri', 'musteri@hizligelio.test', '05551112233', '$2y$12$TWElLryYzYwkeYA.2AOx1usliGgcVgTDZmhMYiT/3MRUoMPr61vtq', 'musteri', 'Atatürk Cad. No:12', 'BURSA', 'Nilüfer', 'Esentepe'),
('Demo İşletme', 'isletme@hizligelio.test', '05554445566', '$2y$12$TWElLryYzYwkeYA.2AOx1usliGgcVgTDZmhMYiT/3MRUoMPr61vtq', 'isletme', NULL, NULL, NULL, NULL),
('Burger House', 'burger@hizligelio.test', '05556667788', '$2y$12$TWElLryYzYwkeYA.2AOx1usliGgcVgTDZmhMYiT/3MRUoMPr61vtq', 'isletme', NULL, NULL, NULL, NULL),
('Pizza Roma', 'pizza@hizligelio.test', '05557778899', '$2y$12$TWElLryYzYwkeYA.2AOx1usliGgcVgTDZmhMYiT/3MRUoMPr61vtq', 'isletme', NULL, NULL, NULL, NULL),
('HızlıGelio Yönetici', 'yonetici@hizligelio.test', '05550001122', '$2y$12$TWElLryYzYwkeYA.2AOx1usliGgcVgTDZmhMYiT/3MRUoMPr61vtq', 'yonetici', NULL, NULL, NULL, NULL);

INSERT INTO isletmeler (kullanici_id, isletme_adi, isletme_turu, yetkili_ad, aciklama, il, ilce, mahalle, adres)
SELECT id, 'Demo Market', 'Market', 'Demo İşletme', 'Günlük ihtiyaçlar kapına gelsin', 'BURSA', 'Nilüfer', 'Esentepe', 'Örnek Cad. No:1'
FROM kullanicilar WHERE email = 'isletme@hizligelio.test';

INSERT INTO isletmeler (kullanici_id, isletme_adi, isletme_turu, yetkili_ad, aciklama, il, ilce, mahalle, adres)
SELECT id, 'Burger House', 'Restoran', 'Burger House', 'El yapımı burgerler', 'BURSA', 'Osmangazi', 'Soğanlı', 'Burger Sok. No:7'
FROM kullanicilar WHERE email = 'burger@hizligelio.test';

INSERT INTO isletmeler (kullanici_id, isletme_adi, isletme_turu, yetkili_ad, aciklama, il, ilce, mahalle, adres)
SELECT id, 'Pizza Roma', 'Restoran', 'Pizza Roma', 'Fırından sıcak pizza', 'BURSA', 'Nilüfer', 'Üçevler', 'Roma Cad. No:12'
FROM kullanicilar WHERE email = 'pizza@hizligelio.test';

INSERT INTO kategoriler (ad, aciklama, sira) VALUES
('İçecekler', 'Soğuk ve sıcak içecekler', 1),
('Atıştırmalık', 'Cips, kuruyemiş ve daha fazlası', 2),
('Temel Gıda', 'Mutfak ihtiyaçları', 3),
('Tatlı', 'Tatlı krizi çözümleri', 4),
('Burger', 'Hamburger ve sandviç', 5),
('Pizza', 'Fırından sıcak pizza', 6),
('Kebap', 'Izgara ve kebap çeşitleri', 7),
('Döner', 'Döner ve dürüm', 8);

-- Demo Market ürünleri
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 1, 'Su 0.5L', 'Doğal kaynak suyu', 8.50, 100 FROM isletmeler i WHERE i.isletme_adi = 'Demo Market';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 1, 'Kola 330ml', 'Soğuk kutu kola', 25.00, 80 FROM isletmeler i WHERE i.isletme_adi = 'Demo Market';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 1, 'Ayran 200ml', 'Taze ayran', 15.00, 60 FROM isletmeler i WHERE i.isletme_adi = 'Demo Market';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 2, 'Patates Cipsi', 'Klasik boy', 35.00, 50 FROM isletmeler i WHERE i.isletme_adi = 'Demo Market';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 2, 'Karışık Kuruyemiş', '200g paket', 75.00, 40 FROM isletmeler i WHERE i.isletme_adi = 'Demo Market';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 2, 'Çikolatalı Gofret', 'Çift katlı', 18.00, 90 FROM isletmeler i WHERE i.isletme_adi = 'Demo Market';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 3, 'Ekmek', 'Taze fırın ekmeği', 12.00, 30 FROM isletmeler i WHERE i.isletme_adi = 'Demo Market';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 3, 'Yumurta 10''lu', 'Günlük yumurta', 55.00, 25 FROM isletmeler i WHERE i.isletme_adi = 'Demo Market';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 3, 'Süt 1L', 'Tam yağlı süt', 42.00, 35 FROM isletmeler i WHERE i.isletme_adi = 'Demo Market';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 4, 'Profiterol', 'Porsiyonluk', 65.00, 20 FROM isletmeler i WHERE i.isletme_adi = 'Demo Market';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 4, 'Cheesecake Dilim', 'Frambuazlı', 85.00, 15 FROM isletmeler i WHERE i.isletme_adi = 'Demo Market';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 4, 'Dondurma Külah', 'Vanilya', 30.00, 45 FROM isletmeler i WHERE i.isletme_adi = 'Demo Market';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 7, 'Adana Kebap', 'Acılı porsiyon', 280.00, 20 FROM isletmeler i WHERE i.isletme_adi = 'Demo Market';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 8, 'Et Döner Dürüm', 'Lavaş içinde', 170.00, 40 FROM isletmeler i WHERE i.isletme_adi = 'Demo Market';

-- Burger House
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 5, 'Klasik Burger', 'Et, marul, domates', 145.00, 40 FROM isletmeler i WHERE i.isletme_adi = 'Burger House';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 5, 'Cheeseburger', 'Çift cheddar', 165.00, 35 FROM isletmeler i WHERE i.isletme_adi = 'Burger House';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 1, 'Milkshake', 'Çikolatalı', 75.00, 25 FROM isletmeler i WHERE i.isletme_adi = 'Burger House';

-- Pizza Roma
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 6, 'Karışık Pizza', 'Orta boy', 220.00, 25 FROM isletmeler i WHERE i.isletme_adi = 'Pizza Roma';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 6, 'Margarita', 'Mozzarella & fesleğen', 190.00, 30 FROM isletmeler i WHERE i.isletme_adi = 'Pizza Roma';
INSERT INTO urunler (isletme_id, kategori_id, ad, aciklama, fiyat, stok)
SELECT i.id, 1, 'Gazoz', 'Cam şişe', 20.00, 40 FROM isletmeler i WHERE i.isletme_adi = 'Pizza Roma';

-- Demo müşteri varsayılan adresi
INSERT INTO musteri_adresler (musteri_id, takma_ad, il, ilce, mahalle, adres_detay, varsayilan)
SELECT id, 'Ev', 'BURSA', 'Nilüfer', 'Esentepe', 'Atatürk Cad. No:12', 1
FROM kullanicilar WHERE email = 'musteri@hizligelio.test';

-- Örnek ürün seçenekleri
INSERT INTO urun_secenek_gruplari (urun_id, baslik, tip, zorunlu, sira)
SELECT id, 'İstemezsen çıkar', 'cok', 0, 1 FROM urunler WHERE ad = 'Klasik Burger' LIMIT 1;
INSERT INTO urun_secenekleri (grup_id, ad, fiyat_farki, sira)
SELECT g.id, v.ad, v.fiyat, v.sira
FROM urun_secenek_gruplari g
JOIN urunler u ON u.id = g.urun_id AND u.ad = 'Klasik Burger'
JOIN (
  SELECT 'Soğan olmasın' AS ad, 0 AS fiyat, 1 AS sira UNION ALL
  SELECT 'Turşu olmasın', 0, 2 UNION ALL
  SELECT 'Marul olmasın', 0, 3 UNION ALL
  SELECT 'Domates olmasın', 0, 4
) v
WHERE g.baslik = 'İstemezsen çıkar';

INSERT INTO urun_secenek_gruplari (urun_id, baslik, tip, zorunlu, sira)
SELECT id, 'Ekstralar', 'cok', 0, 2 FROM urunler WHERE ad = 'Klasik Burger' LIMIT 1;
INSERT INTO urun_secenekleri (grup_id, ad, fiyat_farki, sira)
SELECT g.id, v.ad, v.fiyat, v.sira
FROM urun_secenek_gruplari g
JOIN urunler u ON u.id = g.urun_id AND u.ad = 'Klasik Burger'
JOIN (
  SELECT 'Ekstra cheddar' AS ad, 20.00 AS fiyat, 1 AS sira UNION ALL
  SELECT 'Ekstra köfte', 45.00, 2 UNION ALL
  SELECT 'Bacon', 30.00, 3
) v
WHERE g.baslik = 'Ekstralar';

INSERT INTO urun_secenek_gruplari (urun_id, baslik, tip, zorunlu, sira)
SELECT id, 'Pişirme', 'tek', 1, 3 FROM urunler WHERE ad = 'Klasik Burger' LIMIT 1;
INSERT INTO urun_secenekleri (grup_id, ad, fiyat_farki, sira)
SELECT g.id, v.ad, v.fiyat, v.sira
FROM urun_secenek_gruplari g
JOIN urunler u ON u.id = g.urun_id AND u.ad = 'Klasik Burger'
JOIN (
  SELECT 'Orta' AS ad, 0 AS fiyat, 1 AS sira UNION ALL
  SELECT 'İyi pişmiş', 0, 2
) v
WHERE g.baslik = 'Pişirme';

-- İndirim çarkı / kuponlar
CREATE TABLE IF NOT EXISTS kupon_oduller (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  etiket VARCHAR(40) NOT NULL,
  tip ENUM('yuzde','tutar','bos') NOT NULL DEFAULT 'yuzde',
  deger DECIMAL(10,2) NOT NULL DEFAULT 0,
  min_sepet DECIMAL(10,2) NOT NULL DEFAULT 150.00,
  isletme_ids JSON DEFAULT NULL,
  aciklama TEXT DEFAULT NULL,
  renk VARCHAR(20) NOT NULL DEFAULT '#ff6a00',
  agirlik INT NOT NULL DEFAULT 1,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  sira INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS musteri_kuponlar (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  musteri_id INT UNSIGNED NOT NULL,
  odul_id INT UNSIGNED NOT NULL,
  kod VARCHAR(24) NOT NULL,
  etiket VARCHAR(40) NOT NULL,
  tip ENUM('yuzde','tutar') NOT NULL,
  deger DECIMAL(10,2) NOT NULL,
  min_sepet DECIMAL(10,2) NOT NULL DEFAULT 0,
  isletme_ids JSON DEFAULT NULL,
  aciklama TEXT DEFAULT NULL,
  kullanildi TINYINT(1) NOT NULL DEFAULT 0,
  siparis_id INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  UNIQUE KEY uq_musteri_kupon_kod (kod),
  KEY idx_musteri_kupon_user (musteri_id, kullanildi),
  CONSTRAINT fk_mk_musteri FOREIGN KEY (musteri_id) REFERENCES kullanicilar(id) ON DELETE CASCADE,
  CONSTRAINT fk_mk_odul FOREIGN KEY (odul_id) REFERENCES kupon_oduller(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO kupon_oduller (etiket, tip, deger, min_sepet, isletme_ids, aciklama, renk, agirlik, sira) VALUES
('%10', 'yuzde', 10, 150.00, NULL, 'Tüm işletmelerde geçerlidir. Minimum sepet tutarı 150 ₺.', '#ff6a00', 3, 1),
('50₺', 'tutar', 50, 200.00, JSON_ARRAY(2), 'Yalnızca Burger House siparişlerinde geçerlidir. Minimum sepet 200 ₺.', '#1a1a1a', 2, 2),
('%15', 'yuzde', 15, 200.00, NULL, 'Tüm işletmelerde geçerlidir. Minimum sepet tutarı 200 ₺.', '#ff8c33', 2, 3),
('100₺', 'tutar', 100, 350.00, JSON_ARRAY(3), 'Yalnızca Pizza Roma siparişlerinde geçerlidir. Minimum sepet 350 ₺.', '#ff4500', 1, 4),
('%20', 'yuzde', 20, 250.00, NULL, 'Tüm işletmelerde geçerlidir. Minimum sepet tutarı 250 ₺.', '#ffb347', 2, 5),
('75₺', 'tutar', 75, 250.00, JSON_ARRAY(1), 'Yalnızca Demo Market siparişlerinde geçerlidir. Minimum sepet 250 ₺.', '#333333', 2, 6),
('%25', 'yuzde', 25, 300.00, JSON_ARRAY(2,3), 'Burger House ve Pizza Roma siparişlerinde geçerlidir. Minimum sepet 300 ₺.', '#ff6a00', 1, 7),
('Tekrar', 'bos', 0, 0, NULL, 'Bu dilimde ödül yok. Yarın tekrar dene!', '#e8e8e8', 2, 8);

-- İşletme kendi kupon tanımları
CREATE TABLE IF NOT EXISTS isletme_kuponlari (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  isletme_id INT UNSIGNED NOT NULL,
  kod VARCHAR(24) NOT NULL,
  etiket VARCHAR(80) NOT NULL,
  tip ENUM('yuzde','tutar') NOT NULL DEFAULT 'yuzde',
  deger DECIMAL(10,2) NOT NULL,
  min_sepet DECIMAL(10,2) NOT NULL DEFAULT 0,
  kullanim_limiti INT UNSIGNED NULL DEFAULT NULL,
  kullanim_sayisi INT UNSIGNED NOT NULL DEFAULT 0,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_isletme_kupon_kod (kod),
  KEY idx_isletme_kupon (isletme_id, aktif),
  CONSTRAINT fk_isletme_kupon_biz FOREIGN KEY (isletme_id) REFERENCES isletmeler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- İşletme kampanya şeridi
CREATE TABLE IF NOT EXISTS isletme_kampanyalar (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  isletme_id INT UNSIGNED NOT NULL,
  baslik VARCHAR(120) NOT NULL,
  aciklama VARCHAR(200) DEFAULT NULL,
  badge VARCHAR(40) NOT NULL DEFAULT 'İndirim',
  renk VARCHAR(20) NOT NULL DEFAULT '#ff6a00',
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  sira INT NOT NULL DEFAULT 0,
  baslangic DATE DEFAULT NULL,
  bitis DATE DEFAULT NULL,
  kapsam ENUM('hepsi','secili') NOT NULL DEFAULT 'hepsi',
  indirim_tip ENUM('yuzde','tutar') NOT NULL DEFAULT 'yuzde',
  indirim_deger DECIMAL(10,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_kampanya_isletme FOREIGN KEY (isletme_id) REFERENCES isletmeler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS isletme_kampanya_urunleri (
  kampanya_id INT UNSIGNED NOT NULL,
  urun_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (kampanya_id, urun_id),
  CONSTRAINT fk_ku_kampanya FOREIGN KEY (kampanya_id) REFERENCES isletme_kampanyalar(id) ON DELETE CASCADE,
  CONSTRAINT fk_ku_urun FOREIGN KEY (urun_id) REFERENCES urunler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS isletme_indirimler (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  isletme_id INT UNSIGNED NOT NULL,
  baslik VARCHAR(120) NOT NULL,
  tip ENUM('yuzde','tutar') NOT NULL DEFAULT 'yuzde',
  deger DECIMAL(10,2) NOT NULL,
  kapsam ENUM('hepsi','secili') NOT NULL DEFAULT 'hepsi',
  baslangic DATE DEFAULT NULL,
  bitis DATE DEFAULT NULL,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_indirim_isletme (isletme_id, aktif),
  CONSTRAINT fk_indirim_isletme FOREIGN KEY (isletme_id) REFERENCES isletmeler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS isletme_indirim_urunleri (
  indirim_id INT UNSIGNED NOT NULL,
  urun_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (indirim_id, urun_id),
  CONSTRAINT fk_iu_indirim FOREIGN KEY (indirim_id) REFERENCES isletme_indirimler(id) ON DELETE CASCADE,
  CONSTRAINT fk_iu_urun FOREIGN KEY (urun_id) REFERENCES urunler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO isletme_kampanyalar (isletme_id, baslik, aciklama, badge, renk, sira) VALUES
(2, 'Burger House', 'Cheeseburger menülerde özel fırsat', '%15', '#1a1a1a', 1),
(3, 'Pizza Roma', '2. pizzada büyük indirim', '2. Pizza', '#ff4500', 2),
(1, 'Demo Market', 'İçeceklerde kampanya', '%20', '#ff6a00', 3),
(2, 'Burger House', 'Milkshake yan ürünlerde indirim', '75₺', '#333333', 4),
(3, 'Pizza Roma', 'Margarita + içecek seti', 'Set', '#ff8c33', 5);

-- OTP doğrulama kodları
CREATE TABLE IF NOT EXISTS dogrulama_kodlari (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kanal ENUM('email','sms') NOT NULL,
  hedef VARCHAR(180) NOT NULL,
  kod_hash VARCHAR(255) NOT NULL,
  amac ENUM('giris','kayit','genel') NOT NULL DEFAULT 'giris',
  kullanici_id INT UNSIGNED DEFAULT NULL,
  deneme INT UNSIGNED NOT NULL DEFAULT 0,
  max_deneme INT UNSIGNED NOT NULL DEFAULT 5,
  kullanildi TINYINT(1) NOT NULL DEFAULT 0,
  payload_json JSON DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  KEY idx_otp_hedef (kanal, hedef, kullanildi),
  KEY idx_otp_user (kullanici_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- İşletme muhasebe (gelir / gider)
CREATE TABLE IF NOT EXISTS isletme_muhasebe (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  isletme_id INT UNSIGNED NOT NULL,
  tip ENUM('gelir','gider') NOT NULL,
  kategori VARCHAR(80) NOT NULL DEFAULT 'Genel',
  aciklama VARCHAR(255) DEFAULT NULL,
  tutar DECIMAL(12,2) NOT NULL,
  islem_tarihi DATE NOT NULL,
  siparis_id INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_muhasebe_isletme (isletme_id, islem_tarihi),
  KEY idx_muhasebe_tip (isletme_id, tip),
  CONSTRAINT fk_muhasebe_isletme FOREIGN KEY (isletme_id) REFERENCES isletmeler(id) ON DELETE CASCADE,
  CONSTRAINT fk_muhasebe_siparis FOREIGN KEY (siparis_id) REFERENCES siparisler(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- İşletme platform borç ödemeleri (nakit/kapıda POS komisyon + platform kurye)
CREATE TABLE IF NOT EXISTS isletme_borc_odemeleri (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  isletme_id INT UNSIGNED NOT NULL,
  tutar DECIMAL(12,2) NOT NULL,
  yontem VARCHAR(40) NOT NULL,
  referans VARCHAR(120) DEFAULT NULL,
  notlar VARCHAR(255) DEFAULT NULL,
  durum ENUM('beklemede', 'onaylandi', 'reddedildi') NOT NULL DEFAULT 'onaylandi',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_borc_odeme_isletme (isletme_id, created_at),
  KEY idx_borc_odeme_durum (isletme_id, durum),
  CONSTRAINT fk_borc_odeme_isletme FOREIGN KEY (isletme_id) REFERENCES isletmeler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Platform → işletme online kart kazancı aktarımları
CREATE TABLE IF NOT EXISTS isletme_odeme_aktarimlari (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  isletme_id INT UNSIGNED NOT NULL,
  tutar DECIMAL(12,2) NOT NULL,
  yontem VARCHAR(40) NOT NULL DEFAULT 'havale_eft',
  referans VARCHAR(120) DEFAULT NULL,
  notlar VARCHAR(255) DEFAULT NULL,
  durum ENUM('beklemede', 'onaylandi', 'reddedildi') NOT NULL DEFAULT 'onaylandi',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_aktarim_isletme (isletme_id, created_at),
  KEY idx_aktarim_durum (isletme_id, durum),
  CONSTRAINT fk_aktarim_isletme FOREIGN KEY (isletme_id) REFERENCES isletmeler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Müşteri aktif sipariş iletişim talepleri
CREATE TABLE IF NOT EXISTS siparis_iletisim (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  siparis_id INT UNSIGNED NOT NULL,
  musteri_id INT UNSIGNED NOT NULL,
  konu VARCHAR(40) NOT NULL,
  notlar VARCHAR(400) DEFAULT NULL,
  kanal ENUM('offline','restoran') NOT NULL DEFAULT 'offline',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_siparis_iletisim (siparis_id, created_at),
  CONSTRAINT fk_si_siparis FOREIGN KEY (siparis_id) REFERENCES siparisler(id) ON DELETE CASCADE,
  CONSTRAINT fk_si_musteri FOREIGN KEY (musteri_id) REFERENCES kullanicilar(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- İşletme destek mesajlaşması
CREATE TABLE IF NOT EXISTS isletme_destek_mesajlari (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  isletme_id INT UNSIGNED NOT NULL,
  gonderen ENUM('isletme','destek') NOT NULL,
  kullanici_id INT UNSIGNED NOT NULL,
  mesaj TEXT NOT NULL,
  okundu TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_destek_isletme (isletme_id, created_at),
  KEY idx_destek_okunmamis (isletme_id, gonderen, okundu),
  CONSTRAINT fk_destek_isletme FOREIGN KEY (isletme_id) REFERENCES isletmeler(id) ON DELETE CASCADE,
  CONSTRAINT fk_destek_kullanici FOREIGN KEY (kullanici_id) REFERENCES kullanicilar(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- İşletme paneli anasayfa reklam alanları (1–4)
CREATE TABLE IF NOT EXISTS isletme_panel_reklamlar (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  alan TINYINT UNSIGNED NOT NULL,
  baslik VARCHAR(120) NOT NULL,
  aciklama VARCHAR(255) DEFAULT NULL,
  gorsel_url VARCHAR(500) DEFAULT NULL,
  link_url VARCHAR(500) DEFAULT NULL,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  sira INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_panel_reklam_alan (alan, aktif, sira),
  CONSTRAINT chk_panel_reklam_alan CHECK (alan BETWEEN 1 AND 4)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
