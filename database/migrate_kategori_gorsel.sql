-- Kategori vitrin görseli (admin panelinden yüklenir)
ALTER TABLE kategoriler
  ADD COLUMN gorsel VARCHAR(500) NULL DEFAULT NULL AFTER aciklama;
