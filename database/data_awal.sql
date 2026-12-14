-- =====================================================================
--  BON SURYA — DATA AWAL (akun staf, meja, 5 menu pertama)
--  Dijalankan di Neon SQL Editor SETELAH schema_lengkap.sql.
--  Aman dijalankan berulang (tidak membuat data ganda).
--
--  >>> WAJIB: ganti tulisan GANTI_PASSWORD_INI di bawah (1 tempat saja)
--      dengan kata sandi yang kuat sebelum menekan Run. <<<
-- =====================================================================
BEGIN;

CREATE EXTENSION IF NOT EXISTS pgcrypto;

-- 1) Akun staf: owner, admin, kasir, dapur, pelayan (semua memakai kata sandi yang sama dulu;
--    ganti satu per satu lewat halaman Owner setelah login pertama).
INSERT INTO pbl_users (username, password, full_name, role)
SELECT v.username, crypt(pw.p, gen_salt('bf', 10)), v.full_name, v.role
  FROM (SELECT 'GANTI_PASSWORD_INI'::text AS p) AS pw
 CROSS JOIN (VALUES
        ('owner',   'Owner Bon Surya', 'owner'),
        ('admin',   'Admin',           'admin'),
        ('kasir',   'Kasir',           'kasir'),
        ('dapur',   'Dapur',           'dapur'),
        ('pelayan', 'Pelayan',         'pelayan')
 ) AS v(username, full_name, role)
ON CONFLICT (username) DO NOTHING;

-- 2) Meja (silakan ubah/tambah nanti di halaman admin). Kode unik untuk QR dibuat otomatis.
INSERT INTO pbl_tables (table_number, section, capacity, status)
VALUES ('1', 'Area Indoor AC', 4, 'available'), ('2', 'Area Indoor AC', 4, 'available'),
       ('3', 'Area Indoor AC', 4, 'available'), ('4', 'Area Indoor AC', 4, 'available'),
       ('5', 'Area Indoor AC', 6, 'available'), ('6', 'Area Indoor AC', 6, 'available'),
       ('7', 'Area Outdoor',   4, 'available'), ('8', 'Area Outdoor',   4, 'available'),
       ('9', 'Area Outdoor',   4, 'available'), ('10','Area Outdoor',   4, 'available')
ON CONFLICT (table_number) WHERE deleted_at IS NULL DO NOTHING;

-- 3) Lima menu pertama (menu_tambahan.sql akan menambah 8 menu lain dan memasang semua foto).
--    Kategori: 1 = Kopi & Minuman, 2 = Makanan Utama, 3 = Snack.
INSERT INTO pbl_menu (category_id, name, description, price, original_price, is_favorite, stock_qty, sort_order)
SELECT v.category_id, v.name, v.description, v.price, v.original_price, v.is_favorite, v.stock_qty, v.sort_order
FROM (VALUES
    (1, 'Kopi Susu Surya Gula Aren',  'Espresso, susu segar, dan gula aren khas Surya',                 25000, NULL::int, TRUE,  40, 1),
    (1, 'Surya Citrus Cold Brew',     'Cold brew dengan sentuhan jeruk, segar dan ringan',              28000, NULL::int, TRUE,  30, 2),
    (2, 'Nasi Goreng Bromo Rempah',   'Nasi goreng berbumbu rempah dengan telur dan kerupuk',           32000, NULL::int, TRUE,  25, 3),
    (3, 'Cireng Krispi Sambal Rujak', 'Cireng renyah disajikan dengan sambal rujak',                    18000, NULL::int, FALSE, 30, 4),
    (3, 'Croissant Butter Warm',      'Croissant mentega hangat, renyah di luar lembut di dalam',       24000, NULL::int, FALSE, 20, 5)
) AS v(category_id, name, description, price, original_price, is_favorite, stock_qty, sort_order)
WHERE NOT EXISTS (SELECT 1 FROM pbl_menu m WHERE m.name = v.name);

COMMIT;

-- Cek hasil
SELECT 'users' AS tabel, count(*) FROM pbl_users
UNION ALL SELECT 'meja', count(*) FROM pbl_tables
UNION ALL SELECT 'menu', count(*) FROM pbl_menu;
