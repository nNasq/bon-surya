-- =====================================================================
--  BON SURYA (PBL) — Fitur KODE VOUCHER
--  Aman dijalankan berulang.
-- =====================================================================

CREATE TABLE IF NOT EXISTS pbl_vouchers (
    id            SERIAL PRIMARY KEY,
    code          VARCHAR(30)   NOT NULL,                       -- disimpan HURUF BESAR, tanpa spasi
    name          VARCHAR(80)   NOT NULL DEFAULT '',            -- keterangan untuk admin / ditampilkan ke customer
    discount_type VARCHAR(10)   NOT NULL DEFAULT 'percent' CHECK (discount_type IN ('percent', 'fixed')),
    value         INTEGER       NOT NULL CHECK (value > 0),     -- persen (1-100) atau nominal rupiah
    max_discount  INTEGER       CHECK (max_discount IS NULL OR max_discount > 0),   -- batas potongan (khusus persen), NULL = tanpa batas
    min_purchase  INTEGER       NOT NULL DEFAULT 0 CHECK (min_purchase >= 0),       -- minimal subtotal pesanan
    quota         INTEGER       CHECK (quota IS NULL OR quota > 0),                 -- total pemakaian maksimal, NULL = tanpa batas
    used_count    INTEGER       NOT NULL DEFAULT 0 CHECK (used_count >= 0),
    starts_at     TIMESTAMP,                                    -- NULL = langsung berlaku
    ends_at       TIMESTAMP,                                    -- NULL = tanpa batas akhir
    is_active     BOOLEAN       NOT NULL DEFAULT TRUE,
    created_at    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_vouchers_code ON pbl_vouchers (upper(code));

-- Catatan voucher yang dipakai pada pesanan
ALTER TABLE pbl_orders ADD COLUMN IF NOT EXISTS voucher_id       INTEGER REFERENCES pbl_vouchers (id) ON DELETE SET NULL;
ALTER TABLE pbl_orders ADD COLUMN IF NOT EXISTS voucher_code     VARCHAR(30);
ALTER TABLE pbl_orders ADD COLUMN IF NOT EXISTS voucher_discount INTEGER NOT NULL DEFAULT 0 CHECK (voucher_discount >= 0);
CREATE INDEX IF NOT EXISTS idx_orders_voucher ON pbl_orders (voucher_id);

-- Contoh voucher (hapus bagian ini bila tidak perlu)
INSERT INTO pbl_vouchers (code, name, discount_type, value, max_discount, min_purchase, quota)
SELECT 'HEMAT10', 'Diskon 10% maks. Rp 20.000', 'percent', 10, 20000, 50000, NULL
WHERE NOT EXISTS (SELECT 1 FROM pbl_vouchers WHERE upper(code) = 'HEMAT10');

INSERT INTO pbl_vouchers (code, name, discount_type, value, max_discount, min_purchase, quota)
SELECT 'POTONG15K', 'Potongan Rp 15.000', 'fixed', 15000, NULL, 100000, 100
WHERE NOT EXISTS (SELECT 1 FROM pbl_vouchers WHERE upper(code) = 'POTONG15K');