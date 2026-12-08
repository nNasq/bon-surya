-- =====================================================================
--  BON SURYA (PBL) — tambah kolom jumlah kursi pada tabel meja
--  Aman dijalankan berulang. Dipakai halaman Admin > QR Meja, Admin > Meja, dan layar Pelayan.
-- =====================================================================
ALTER TABLE pbl_tables ADD COLUMN IF NOT EXISTS capacity INTEGER NOT NULL DEFAULT 4;

DO $$
BEGIN
    ALTER TABLE pbl_tables ADD CONSTRAINT ck_tables_capacity CHECK (capacity > 0);
EXCEPTION WHEN duplicate_object THEN NULL;
END $$;
