-- =====================================================================
--  BON SURYA (PBL) — Persediaan menu, varian & add-ons, monitoring (Admin)
--  Aman dijalankan berulang, urutan bebas (tabel dibuat bila belum ada).
--  Memperluas pbl_stock_log menjadi riwayat persediaan:
--    event  : stok | tampil | sembunyi | opsi_on | opsi_off
--    reason : kode alasan perubahan stok (restock, rusak, waste, koreksi, retur, lainnya, dapur, edit_menu, menu_baru)
--    note   : catatan bebas (wajib bila alasan = lainnya)
--  Ketersediaan varian/add-on memakai kolom pbl_options.is_available yang sudah ada.
-- =====================================================================
CREATE TABLE IF NOT EXISTS pbl_stock_log (
    id          SERIAL PRIMARY KEY,
    menu_id     INTEGER     NOT NULL REFERENCES pbl_menu (id) ON DELETE CASCADE,
    old_qty     INTEGER,
    new_qty     INTEGER     NOT NULL CHECK (new_qty >= 0),
    source      VARCHAR(10) NOT NULL CHECK (source IN ('admin', 'dapur')),
    changed_by  INTEGER,
    created_at  TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE pbl_stock_log ADD COLUMN IF NOT EXISTS event       VARCHAR(10) NOT NULL DEFAULT 'stok';
ALTER TABLE pbl_stock_log ADD COLUMN IF NOT EXISTS reason      VARCHAR(20);
ALTER TABLE pbl_stock_log ADD COLUMN IF NOT EXISTS note        VARCHAR(200);
ALTER TABLE pbl_stock_log ADD COLUMN IF NOT EXISTS option_id   INTEGER REFERENCES pbl_options (id) ON DELETE SET NULL;
ALTER TABLE pbl_stock_log ADD COLUMN IF NOT EXISTS option_name VARCHAR(80);

DO $$ BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'ck_stock_log_event') THEN
        ALTER TABLE pbl_stock_log ADD CONSTRAINT ck_stock_log_event
            CHECK (event IN ('stok', 'tampil', 'sembunyi', 'opsi_on', 'opsi_off'));
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS idx_stock_log_menu ON pbl_stock_log (menu_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_stock_log_time ON pbl_stock_log (created_at DESC);
CREATE INDEX IF NOT EXISTS idx_stock_log_event ON pbl_stock_log (event);

-- Hak akses admin untuk mengelola menu & persediaan mengikuti pengaturan Owner (pbl_role_access):
--   permission 'kelola_menu_resep'. Tanpa baris = admin diizinkan. Contoh mematikan:
--   UPDATE pbl_role_access SET allowed = FALSE WHERE role = 'admin' AND permission = 'kelola_menu_resep';
