-- =====================================================================
--  BON SURYA (PBL) — ARSIP (soft delete) untuk fitur "hapus" Admin & Owner
--  Data yang "dihapus" tidak lagi dibuang dari database: hanya diberi tanda
--  deleted_at, hilang dari daftar aktif / layar pelanggan, tetapi masih bisa
--  dilihat di bagian ARSIP dan dipulihkan. Aman dijalankan berulang.
--  Jalankan SETELAH voucher.sql, banner.sql, dan skema utama.
-- =====================================================================

ALTER TABLE pbl_menu          ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP NULL;
ALTER TABLE pbl_vouchers      ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP NULL;
ALTER TABLE pbl_banners       ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP NULL;
ALTER TABLE pbl_option_groups ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP NULL;
ALTER TABLE pbl_options       ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP NULL;

-- Kode voucher hanya harus unik di antara voucher yang AKTIF (belum diarsipkan),
-- supaya kode lama boleh dipakai ulang tanpa menyentuh voucher yang diarsipkan.
DROP INDEX IF EXISTS uq_vouchers_code;
CREATE UNIQUE INDEX IF NOT EXISTS uq_vouchers_code ON pbl_vouchers (upper(code)) WHERE deleted_at IS NULL;

-- Mempercepat daftar arsip
CREATE INDEX IF NOT EXISTS idx_menu_deleted    ON pbl_menu     (deleted_at) WHERE deleted_at IS NOT NULL;
CREATE INDEX IF NOT EXISTS idx_vouchers_deleted ON pbl_vouchers (deleted_at) WHERE deleted_at IS NOT NULL;
CREATE INDEX IF NOT EXISTS idx_banners_deleted  ON pbl_banners  (deleted_at) WHERE deleted_at IS NOT NULL;
