-- =====================================================================
--  BON SURYA (PBL) — Hapus kolom pbl_order_items.menu_name
--  Nama menu kini diambil dari pbl_menu.name lewat pbl_order_items.menu_id.
--  Aman dijalankan berulang. Jalankan SETELAH kode PHP terbaru terpasang.
-- =====================================================================
ALTER TABLE pbl_order_items DROP COLUMN IF EXISTS menu_name;
