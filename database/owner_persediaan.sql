-- =====================================================================
--  BON SURYA (PBL) — Fitur Owner: Manajemen Persediaan, Varian & Add-ons,
--  Monitoring Persediaan, dan hak akses per pengguna (checkbox).
--  Aman dijalankan berulang. Jalankan SETELAH schema.sql, additions.sql,
--  dan persediaan_admin.sql (urutan lain pun aman: tabel dibuat bila belum ada).
-- =====================================================================

-- 1) Stok minimum per menu (default 5 = nilai "kritis" lama, jadi perilaku lama tidak berubah)
ALTER TABLE pbl_menu ADD COLUMN IF NOT EXISTS min_stock INTEGER NOT NULL DEFAULT 5;
DO $$ BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'ck_menu_min_stock') THEN
        ALTER TABLE pbl_menu ADD CONSTRAINT ck_menu_min_stock CHECK (min_stock >= 0);
    END IF;
END $$;

-- 2) Riwayat stok: tambah sumber 'owner' & 'pesanan' (penjualan/pembatalan otomatis)
--    dan jenis kejadian 'minimum' (perubahan stok minimum)
CREATE TABLE IF NOT EXISTS pbl_stock_log (
    id          SERIAL PRIMARY KEY,
    menu_id     INTEGER     NOT NULL REFERENCES pbl_menu (id) ON DELETE CASCADE,
    old_qty     INTEGER,
    new_qty     INTEGER     NOT NULL CHECK (new_qty >= 0),
    source      VARCHAR(10) NOT NULL,
    changed_by  INTEGER,
    created_at  TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP
);
ALTER TABLE pbl_stock_log ADD COLUMN IF NOT EXISTS event       VARCHAR(10) NOT NULL DEFAULT 'stok';
ALTER TABLE pbl_stock_log ADD COLUMN IF NOT EXISTS reason      VARCHAR(20);
ALTER TABLE pbl_stock_log ADD COLUMN IF NOT EXISTS note        VARCHAR(200);
ALTER TABLE pbl_stock_log ADD COLUMN IF NOT EXISTS option_id   INTEGER REFERENCES pbl_options (id) ON DELETE SET NULL;
ALTER TABLE pbl_stock_log ADD COLUMN IF NOT EXISTS option_name VARCHAR(80);

DO $$
DECLARE r RECORD;
BEGIN
    -- buang CHECK lama pada kolom source (nama bawaan PostgreSQL / nama sendiri), lalu pasang yang baru
    FOR r IN SELECT conname FROM pg_constraint
              WHERE conrelid = 'pbl_stock_log'::regclass AND contype = 'c'
                AND (pg_get_constraintdef(oid) ILIKE '%source%' OR conname = 'ck_stock_log_event')
    LOOP
        EXECUTE format('ALTER TABLE pbl_stock_log DROP CONSTRAINT %I', r.conname);
    END LOOP;
    ALTER TABLE pbl_stock_log ADD CONSTRAINT ck_stock_log_source
        CHECK (source IN ('admin', 'dapur', 'owner', 'pesanan'));
    ALTER TABLE pbl_stock_log ADD CONSTRAINT ck_stock_log_event
        CHECK (event IN ('stok', 'tampil', 'sembunyi', 'opsi_on', 'opsi_off', 'minimum'));
END $$;

CREATE INDEX IF NOT EXISTS idx_stock_log_menu  ON pbl_stock_log (menu_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_stock_log_time  ON pbl_stock_log (created_at DESC);
CREATE INDEX IF NOT EXISTS idx_stock_log_event ON pbl_stock_log (event, new_qty);

-- 3) Hak akses PER PENGGUNA (checkbox di halaman Owner > Hak Akses).
--    Baris di sini MENIMPA pengaturan per peran (pbl_role_access). Tanpa baris = ikut peran.
CREATE TABLE IF NOT EXISTS pbl_user_access (
    user_id     INTEGER     NOT NULL REFERENCES pbl_users (id) ON DELETE CASCADE,
    permission  VARCHAR(40) NOT NULL,
    allowed     BOOLEAN     NOT NULL,
    updated_by  INTEGER,
    updated_at  TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, permission)
);

-- 4) Izin baru per peran. Nilai awal mengikuti 'kelola_menu_resep' supaya pengaturan lama tetap berlaku.
INSERT INTO pbl_role_access (role, permission, allowed)
SELECT r.role, p.permission,
       COALESCE((SELECT a.allowed FROM pbl_role_access a WHERE a.role = r.role AND a.permission = 'kelola_menu_resep'),
                r.role IN ('owner', 'admin'))
  FROM (VALUES ('owner'), ('admin'), ('kasir'), ('dapur'), ('pelayan')) AS r(role)
 CROSS JOIN (VALUES ('kelola_persediaan'), ('kelola_varian'), ('lihat_monitoring_stok')) AS p(permission)
 WHERE NOT EXISTS (SELECT 1 FROM pbl_role_access x WHERE x.role = r.role AND x.permission = p.permission);

-- Cek cepat
-- SELECT id, name, stock_qty, min_stock FROM pbl_menu ORDER BY sort_order;
-- SELECT * FROM pbl_role_access ORDER BY permission, role;
