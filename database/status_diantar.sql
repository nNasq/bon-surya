-- =====================================================================
--  BON SURYA (PBL) — status "Sedang diantar" untuk pesanan
--  Aman dijalankan berulang. Jalankan sekali di database bon_surya.
--  Hidangan yang sudah siap (item_status = 'ready') dan delivering_at terisi
--  berarti pelayan sudah mengambilnya dan sedang menuju meja.
-- =====================================================================
ALTER TABLE pbl_order_items ADD COLUMN IF NOT EXISTS delivering_at TIMESTAMP NULL;
