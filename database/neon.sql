-- =====================================================================
--  BON SURYA — tambahan database khusus hosting Vercel + Neon
--  Aman dijalankan berulang. Jalankan SEKALI di database Neon
--  (setelah skema/data aplikasi sudah ada):
--      psql "$DATABASE_URL_DIRECT" -f database/neon.sql
-- =====================================================================

-- 1) Sesi PHP (login staf, keranjang, token CSRF). Disk Vercel tidak permanen,
--    jadi sesi disimpan di sini (app/core/DbSession.php).
CREATE TABLE IF NOT EXISTS pbl_sessions (
    id         VARCHAR(128) PRIMARY KEY,
    data       TEXT         NOT NULL,
    expires_at TIMESTAMP    NOT NULL,
    updated_at TIMESTAMP    NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS pbl_sessions_expires_idx ON pbl_sessions (expires_at);

-- 2) Foto menu hasil unggahan admin (app/core/MediaStore.php).
--    Foto bawaan di public/assets/img tetap file statis.
CREATE TABLE IF NOT EXISTS pbl_menu_images (
    name       VARCHAR(80) PRIMARY KEY,
    mime       VARCHAR(30) NOT NULL,
    data       BYTEA       NOT NULL,
    created_at TIMESTAMP   NOT NULL DEFAULT now()
);

-- 3) Zona waktu database = WIB. Kolom TIMESTAMP (tanpa zona) + CURRENT_TIMESTAMP bergantung pada ini;
--    tanpa ini jam di struk/laporan bisa selisih 7 jam karena server Neon memakai UTC.
DO $$
BEGIN
    EXECUTE format('ALTER DATABASE %I SET timezone TO %L', current_database(), 'Asia/Jakarta');
END $$;
