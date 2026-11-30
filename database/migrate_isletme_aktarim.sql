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
