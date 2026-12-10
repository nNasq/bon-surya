-- Pembayaran QRIS Midtrans. Aman dijalankan berulang.
CREATE TABLE IF NOT EXISTS pbl_midtrans_payments (
    mt_order_id    VARCHAR(50)  PRIMARY KEY,
    order_id       INTEGER      NOT NULL REFERENCES pbl_orders (id) ON DELETE CASCADE,
    transaction_id VARCHAR(60),
    amount         INTEGER      NOT NULL CHECK (amount > 0),
    qr_url         TEXT         NOT NULL,
    status         VARCHAR(10)  NOT NULL DEFAULT 'pending',  -- pending | paid | expired | cancelled | refund
    expires_at     TIMESTAMP    NOT NULL,
    checked_at     TIMESTAMP,
    paid_at        TIMESTAMP,
    created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_midtrans_order ON pbl_midtrans_payments (order_id);
