-- =====================================================================
--  BON SURYA (PBL) — ARSIP MEJA (soft delete) untuk Admin > QR Meja
--  Meja yang "dihapus" hanya diberi tanda deleted_at: hilang dari QR Meja, denah,
--  layar pelayan, dan tidak bisa discan pelanggan, tetapi riwayat pesanan tetap utuh
--  dan meja bisa dipulihkan dari bagian ARSIP. Aman dijalankan berulang.
-- =====================================================================
ALTER TABLE pbl_tables ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP NULL;

-- Nomor meja cukup unik di antara meja AKTIF, supaya nomor meja yang diarsipkan boleh dipakai lagi.
ALTER TABLE pbl_tables DROP CONSTRAINT IF EXISTS pbl_tables_table_number_key;
CREATE UNIQUE INDEX IF NOT EXISTS uq_tables_number_aktif ON pbl_tables (table_number) WHERE deleted_at IS NULL;
CREATE INDEX IF NOT EXISTS idx_tables_deleted ON pbl_tables (deleted_at) WHERE deleted_at IS NOT NULL;
