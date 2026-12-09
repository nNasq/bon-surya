-- =====================================================================
--  BON SURYA (PBL) — Pembayaran QRIS lewat Mutasiku
--  Menyimpan status tiap QRIS yang dibuat, diperbarui oleh webhook /webhook/mutasiku.
--  Aman dijalankan berulang.
-- =====================================================================

CREATE TABLE IF NOT EXISTS pbl_mutasiku_payments (
    order_code   VARCHAR(20)  PRIMARY KEY,                      -- kode ref pesanan (tanpa '#'), dikirim ke Mutasiku sebagai orderId
    payment_id   VARCHAR(60)  NOT NULL,                         -- id pembayaran dari Mutasiku
    amount       INTEGER      NOT NULL CHECK (amount > 0),      -- total pesanan
    total_amount INTEGER      NOT NULL CHECK (total_amount > 0),-- yang harus dibayar pelanggan (amount + kode unik)
    status       VARCHAR(10)  NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'paid')),
    paid_at      TIMESTAMP,
    expires_at   TIMESTAMP,
    created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
