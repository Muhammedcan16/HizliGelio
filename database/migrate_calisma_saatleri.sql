-- İşletme çalışma gün/saatleri
-- Not: kolon zaten varsa hata verir; uygulama ensure_isletme_calisma_columns() ile de ekler.
ALTER TABLE isletmeler
  ADD COLUMN calisma_saatleri JSON NULL DEFAULT NULL AFTER aciklama,
  ADD COLUMN manuel_kapali TINYINT(1) NOT NULL DEFAULT 0 AFTER calisma_saatleri;
