-- =====================================================================
--  BON SURYA (PBL) — Stok menu dibagi antara Admin (Data Menu) dan Dapur
--  Aman dijalankan berulang. Sumber stok TETAP satu: pbl_menu.stock_qty
--  (NULL = tidak dilacak, tampil 99). Tabel ini hanya mencatat riwayat
--  perubahan manual dari Admin / Dapur (pesanan pelanggan tidak dicatat).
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
CREATE INDEX IF NOT EXISTS idx_stock_log_menu ON pbl_stock_log (menu_id, created_at DESC);

-- Cek riwayat terbaru:
-- SELECT l.created_at, m.name, l.old_qty, l.new_qty, l.source, u.full_name
--   FROM pbl_stock_log l JOIN pbl_menu m ON m.id = l.menu_id LEFT JOIN pbl_users u ON u.id = l.changed_by
--  ORDER BY l.id DESC LIMIT 20;
