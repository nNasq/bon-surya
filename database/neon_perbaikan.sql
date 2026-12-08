-- =====================================================================
--  BON SURYA — PERBAIKAN DATABASE untuk alur "Pesan & Bayar" (Neon)
--  Aman dijalankan BERULANG dan tidak menghapus data. Jalankan SEKALI di
--  database Neon (SQL Editor Neon atau: psql "$DATABASE_URL" -f database/neon_perbaikan.sql)
--
--  Isi: memastikan semua tabel/kolom yang dipakai Cart_model::checkout() ada.
--  Bila salah satu kolom ini tidak ada di Neon, tunai / debit / QRIS semuanya
--  gagal dengan error 500 meskipun di komputer lokal (yang skemanya lebih lengkap) normal.
-- =====================================================================

-- 1) Voucher (dipakai kolom pbl_orders.voucher_*)
CREATE TABLE IF NOT EXISTS pbl_vouchers (
    id            SERIAL PRIMARY KEY,
    code          VARCHAR(30)   NOT NULL,
    name          VARCHAR(80)   NOT NULL DEFAULT '',
    discount_type VARCHAR(10)   NOT NULL DEFAULT 'percent' CHECK (discount_type IN ('percent', 'fixed')),
    value         INTEGER       NOT NULL CHECK (value > 0),
    max_discount  INTEGER       CHECK (max_discount IS NULL OR max_discount > 0),
    min_purchase  INTEGER       NOT NULL DEFAULT 0 CHECK (min_purchase >= 0),
    quota         INTEGER       CHECK (quota IS NULL OR quota > 0),
    used_count    INTEGER       NOT NULL DEFAULT 0 CHECK (used_count >= 0),
    starts_at     TIMESTAMP,
    ends_at       TIMESTAMP,
    is_active     BOOLEAN       NOT NULL DEFAULT TRUE,
    created_at    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_vouchers_code ON pbl_vouchers (upper(code));

-- 2) Kartu loyalty (dipakai kolom pbl_orders.lc_card_id)
CREATE TABLE IF NOT EXISTS pbl_lc_cards (
    id          SERIAL PRIMARY KEY,
    card_code   VARCHAR(20)  NOT NULL UNIQUE,
    name        VARCHAR(80)  NOT NULL DEFAULT '',
    phone       VARCHAR(20)  NOT NULL DEFAULT '',
    stamp_count INTEGER      NOT NULL DEFAULT 0 CHECK (stamp_count BETWEEN 0 AND 10),
    cycle       INTEGER      NOT NULL DEFAULT 1 CHECK (cycle >= 1),
    is_active   BOOLEAN      NOT NULL DEFAULT TRUE,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 3) Kolom pesanan
ALTER TABLE pbl_orders ADD COLUMN IF NOT EXISTS voucher_id       INTEGER REFERENCES pbl_vouchers (id) ON DELETE SET NULL;
ALTER TABLE pbl_orders ADD COLUMN IF NOT EXISTS voucher_code     VARCHAR(30);
ALTER TABLE pbl_orders ADD COLUMN IF NOT EXISTS voucher_discount INTEGER NOT NULL DEFAULT 0;
ALTER TABLE pbl_orders ADD COLUMN IF NOT EXISTS lc_card_id       INTEGER REFERENCES pbl_lc_cards (id);
ALTER TABLE pbl_orders ADD COLUMN IF NOT EXISTS cashier_id       INTEGER REFERENCES pbl_users (id) ON DELETE SET NULL;
ALTER TABLE pbl_orders ADD COLUMN IF NOT EXISTS discount         NUMERIC(12,2) NOT NULL DEFAULT 0;
ALTER TABLE pbl_orders ADD COLUMN IF NOT EXISTS pb1              NUMERIC(12,2) NOT NULL DEFAULT 0;
ALTER TABLE pbl_orders ADD COLUMN IF NOT EXISTS paid_at          TIMESTAMP NULL;
ALTER TABLE pbl_order_items ADD COLUMN IF NOT EXISTS station       VARCHAR(10) NOT NULL DEFAULT 'kitchen';
ALTER TABLE pbl_order_items ADD COLUMN IF NOT EXISTS item_status   VARCHAR(10) NOT NULL DEFAULT 'new';
ALTER TABLE pbl_order_items ADD COLUMN IF NOT EXISTS delivering_at TIMESTAMP NULL;
ALTER TABLE pbl_order_items ADD COLUMN IF NOT EXISTS notes         VARCHAR(255) NULL;
ALTER TABLE pbl_menu        ADD COLUMN IF NOT EXISTS stock_qty     INTEGER NULL;

-- 4) Pembayaran: kategori (tunai | non_tunai | online)
ALTER TABLE pbl_payments ADD COLUMN IF NOT EXISTS payment_category VARCHAR(10);
UPDATE pbl_payments SET payment_category = CASE payment_method
        WHEN 'cash' THEN 'tunai' WHEN 'card' THEN 'non_tunai' ELSE 'online' END
 WHERE payment_category IS NULL;
ALTER TABLE pbl_payments ALTER COLUMN payment_category SET DEFAULT 'tunai';
ALTER TABLE pbl_payments ALTER COLUMN payment_category SET NOT NULL;
ALTER TABLE pbl_payments ADD COLUMN IF NOT EXISTS change_amount NUMERIC(12,2) NOT NULL DEFAULT 0;

-- 5) Panggilan meja (notifikasi "Meja X bayar debit" ke pelayan & kasir)
CREATE TABLE IF NOT EXISTS pbl_table_calls (
    id         SERIAL PRIMARY KEY,
    table_id   INTEGER      NOT NULL REFERENCES pbl_tables (id) ON DELETE CASCADE,
    session_id INTEGER      NULL REFERENCES pbl_customer_sessions (id) ON DELETE SET NULL,
    order_id   INTEGER      NULL REFERENCES pbl_orders (id) ON DELETE SET NULL,
    reason     VARCHAR(20)  NOT NULL,
    note       VARCHAR(200) NULL,
    status     VARCHAR(10)  NOT NULL DEFAULT 'open',
    handled_by INTEGER      NULL REFERENCES pbl_users (id) ON DELETE SET NULL,
    handled_at TIMESTAMP    NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 6) Riwayat stok (kegagalan di sini tidak membatalkan pesanan, tapi dilengkapi supaya laporan stok keluar tercatat)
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
ALTER TABLE pbl_stock_log ADD COLUMN IF NOT EXISTS option_id   INTEGER;
ALTER TABLE pbl_stock_log ADD COLUMN IF NOT EXISTS option_name VARCHAR(80);
DO $$
DECLARE c TEXT;
BEGIN
    -- constraint lama hanya mengizinkan source 'admin' & 'dapur' -> longgarkan agar 'owner' & 'pesanan' diterima
    FOR c IN SELECT conname FROM pg_constraint
              WHERE conrelid = 'pbl_stock_log'::regclass AND contype = 'c' AND pg_get_constraintdef(oid) ILIKE '%source%'
    LOOP
        EXECUTE format('ALTER TABLE pbl_stock_log DROP CONSTRAINT %I', c);
    END LOOP;
    ALTER TABLE pbl_stock_log ADD CONSTRAINT ck_stock_log_source CHECK (source IN ('admin', 'dapur', 'owner', 'pesanan'));
END $$;

-- 7) Sesi PHP (wajib di Vercel) — sama dengan neon.sql
CREATE TABLE IF NOT EXISTS pbl_sessions (
    id         VARCHAR(128) PRIMARY KEY,
    data       TEXT         NOT NULL,
    expires_at TIMESTAMP    NOT NULL,
    updated_at TIMESTAMP    NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS pbl_sessions_expires_idx ON pbl_sessions (expires_at);

-- 8) Cek cepat: semua baris di bawah harus 'ada'
SELECT 'pbl_orders.' || c AS kolom,
       CASE WHEN EXISTS (SELECT 1 FROM information_schema.columns
                          WHERE table_name = 'pbl_orders' AND column_name = c) THEN 'ada' ELSE 'TIDAK ADA' END AS status
  FROM unnest(ARRAY['order_code','session_id','table_id','order_type','subtotal','discount','pb1','total_price','status_order',
                    'payment_status','paid_at','voucher_id','voucher_code','voucher_discount','lc_card_id','cashier_id']) AS c;
