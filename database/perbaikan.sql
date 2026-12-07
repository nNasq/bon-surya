-- =====================================================================
--  BON SURYA (PBL) — PERBAIKAN hak akses (aman dijalankan berulang)
--  Jalankan SETELAH schema.sql dan additions.sql.
-- =====================================================================

-- Pelayan TIDAK mengubah status masak (itu tugas dapur). Pelayan hanya mengantar pesanan yang
-- sudah ditandai siap oleh dapur. Di schema awal baris ini TRUE.
UPDATE pbl_role_access SET allowed = FALSE WHERE role = 'pelayan' AND permission = 'kds_status_masak';

-- Index untuk daftar "siap antar" dan polling layar pelayan/dapur
CREATE INDEX IF NOT EXISTS idx_items_order_status ON pbl_order_items (order_id, item_status);
