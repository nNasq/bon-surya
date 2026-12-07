-- =====================================================================
--  BON SURYA (PBL) — Kategori pembayaran kasir (aman dijalankan berulang)
--  Kategori: tunai | non_tunai (debit / EDC) | online (QRIS, e-wallet, transfer)
--  Kolom payment_method lama (cash / card / qris) TIDAK diubah, jadi laporan lama tetap jalan.
--  Pemetaan: cash -> tunai, card -> non_tunai, qris -> online.
-- =====================================================================
ALTER TABLE pbl_payments ADD COLUMN IF NOT EXISTS payment_category VARCHAR(10);

UPDATE pbl_payments SET payment_category = CASE payment_method
        WHEN 'cash' THEN 'tunai' WHEN 'card' THEN 'non_tunai' ELSE 'online' END
 WHERE payment_category IS NULL;

ALTER TABLE pbl_payments ALTER COLUMN payment_category SET NOT NULL;
ALTER TABLE pbl_payments ALTER COLUMN payment_category SET DEFAULT 'tunai';

DO $$ BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'ck_payments_category') THEN
        ALTER TABLE pbl_payments ADD CONSTRAINT ck_payments_category
            CHECK (payment_category IN ('tunai', 'non_tunai', 'online'));
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS idx_payments_category ON pbl_payments (payment_category, paid_at);

-- Cek hasil
SELECT payment_category, payment_method, COUNT(*) AS n FROM pbl_payments GROUP BY 1, 2 ORDER BY 1, 2;
