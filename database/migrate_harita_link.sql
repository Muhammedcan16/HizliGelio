-- İşletme Google Maps / harita linki
-- Not: kolon zaten varsa hata verir; uygulama ensure_isletme_harita_link_column() ile de ekler.
ALTER TABLE isletmeler
  ADD COLUMN harita_link VARCHAR(500) NULL DEFAULT NULL AFTER adres;
