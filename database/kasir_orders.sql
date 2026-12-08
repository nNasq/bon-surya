-- Kasir: simpan kasir yang melunasi pesanan.
-- Kasir_model::bayar() menulis pbl_orders.cashier_id dan Cart_model::struk() membacanya,
-- tetapi kolomnya tidak ada di schema_lengkap.sql -> pembayaran gagal (HTTP 500).
-- Aman dijalankan berulang.
ALTER TABLE pbl_orders ADD COLUMN IF NOT EXISTS cashier_id INTEGER NULL REFERENCES pbl_users (id) ON DELETE SET NULL;
