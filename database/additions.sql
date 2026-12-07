-- =====================================================================
--  BON SURYA (PBL) — TAMBAHAN schema PostgreSQL untuk fitur login & model
--  Jalankan SETELAH schema.sql PostgreSQL Anda (aman dijalankan berulang).
--  Jalankan lagi bila Anda menjalankan ulang schema.sql, karena schema.sql
--  menghapus & membuat ulang pbl_menu.
-- =====================================================================

-- 1. Pembatas percobaan login (anti tebak kata sandi), dipakai Auth::attempt()
CREATE TABLE IF NOT EXISTS pbl_login_attempts (
    id           SERIAL PRIMARY KEY,
    username     VARCHAR(100) NOT NULL,
    ip           VARCHAR(45)  NOT NULL DEFAULT '',
    attempted_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_login_attempts_time ON pbl_login_attempts (attempted_at);
CREATE INDEX IF NOT EXISTS idx_login_attempts_user ON pbl_login_attempts (lower(username));
CREATE INDEX IF NOT EXISTS idx_login_attempts_ip   ON pbl_login_attempts (ip);

-- 2. HPP (harga pokok) per menu, dipakai halaman Data Menu admin
ALTER TABLE pbl_menu ADD COLUMN IF NOT EXISTS cost_price NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (cost_price >= 0);

-- 3. Daftar URL QR untuk dicetak per meja (ganti domain sesuai server Anda):
--    SELECT table_number, 'https://DOMAIN-ANDA/scan/qr/' || qr_token AS url_qr FROM pbl_tables ORDER BY table_number;
