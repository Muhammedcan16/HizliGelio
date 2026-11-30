-- Sipariş durumu: beklemede kaldırıldı (yeni sipariş = hazirlaniyor)
-- Kurye çağrı / alım / teslim zaman damgaları
-- teslimat_modu: platform (KuryeGO) | kendi (işletme kuryesi)

ALTER TABLE siparisler
  MODIFY COLUMN durum ENUM('beklemede', 'hazirlaniyor', 'yolda', 'teslim', 'iptal')
    NOT NULL DEFAULT 'hazirlaniyor';

ALTER TABLE siparisler
  ADD COLUMN IF NOT EXISTS teslimat_modu VARCHAR(20) NULL DEFAULT NULL AFTER durum,
  ADD COLUMN IF NOT EXISTS kurye_cagrildi_at TIMESTAMP NULL DEFAULT NULL AFTER teslimat_modu,
  ADD COLUMN IF NOT EXISTS kurye_alindi_at TIMESTAMP NULL DEFAULT NULL AFTER kurye_cagrildi_at,
  ADD COLUMN IF NOT EXISTS kurye_teslim_at TIMESTAMP NULL DEFAULT NULL AFTER kurye_alindi_at;

UPDATE siparisler SET durum = 'hazirlaniyor' WHERE durum = 'beklemede';
