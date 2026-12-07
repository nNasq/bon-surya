-- ============================================================================
--  Bon Surya — menu tambahan + foto menu
--  Jalankan di pgAdmin4: Query Tool → tempel seluruh isi file ini → Execute (F5).
--  Aman dijalankan berulang: menu yang namanya sudah ada tidak akan ditambahkan dua kali.
--
--  Pastikan file gambar (folder public/assets/img/) sudah ada di server.
--  Asumsi kategori: 1 = kopi & minuman, 2 = makanan utama, 3 = snack.
--  Harga & stok di bawah hanya usulan awal — silakan sesuaikan.
-- ============================================================================
BEGIN;

-- 1) Tambah 8 menu baru (sekaligus dengan fotonya)
INSERT INTO pbl_menu (category_id, name, description, price, original_price, is_favorite, stock_qty, sort_order, image)
SELECT v.category_id, v.name, v.description, v.price, v.original_price, v.is_favorite, v.stock_qty, v.sort_order, v.image
FROM (VALUES
    (1, 'Matcha Latte Dingin',   'Matcha hijau lembut berpadu susu segar dan es, manis seimbang dan menyegarkan',        28000, NULL::int,  TRUE,  25,  6, 'matcha-latte-dingin.jpg'),
    (1, 'Es Jeruk Peras Malang', 'Jeruk peras segar disajikan dingin dengan es batu, asam manisnya pas',                 16000, NULL::int,  FALSE, 35,  7, 'es-jeruk-peras-malang.jpg'),
    (1, 'Teh Jahe Hangat',       'Teh diseduh bersama jahe segar, hangat dan menenangkan di udara sejuk Malang',          15000, NULL::int,  FALSE, 30,  8, 'teh-jahe-hangat.jpg'),
    (2, 'Soto Ayam Lamongan',    'Soto kuning gurih dengan suwiran ayam, telur, dan taburan bawang goreng, disajikan hangat', 32000, NULL::int, TRUE,  20,  9, 'soto-ayam-lamongan.jpg'),
    (2, 'Mie Goreng Jawa',       'Mie goreng berbumbu manis gurih dengan telur mata sapi, sayuran, dan kerupuk',          30000, NULL::int,  FALSE, 20, 10, 'mie-goreng-jawa.jpg'),
    (3, 'Pisang Goreng Keju',    'Pisang goreng renyah dengan parutan keju dan susu kental manis',                        20000, 24000,      TRUE,  30, 11, 'pisang-goreng-keju.jpg'),
    (3, 'Kentang Goreng Crispy', 'Kentang goreng renyah bertabur bumbu gurih, teman ngopi yang pas',                      22000, NULL::int,  FALSE, 30, 12, 'kentang-goreng-crispy.jpg'),
    (3, 'Roti Bakar Cokelat Keju','Roti tebal dipanggang dengan lelehan cokelat dan parutan keju',                         23000, NULL::int,  FALSE, 25, 13, 'roti-bakar-cokelat-keju.jpg')
) AS v(category_id, name, description, price, original_price, is_favorite, stock_qty, sort_order, image)
WHERE NOT EXISTS (SELECT 1 FROM pbl_menu m WHERE m.name = v.name);

-- 2) Pasang foto ke semua menu (5 menu lama + 8 menu baru), dicocokkan lewat nama
UPDATE pbl_menu m
   SET image = v.image
  FROM (VALUES
    ('Kopi Susu Surya Gula Aren',   'kopi-susu-surya-gula-aren.jpg'),
    ('Nasi Goreng Bromo Rempah',    'nasi-goreng-bromo-rempah.jpg'),
    ('Cireng Krispi Sambal Rujak',  'cireng-krispi-sambal-rujak.jpg'),
    ('Surya Citrus Cold Brew',      'surya-citrus-cold-brew.jpg'),
    ('Croissant Butter Warm',       'croissant-butter-warm.jpg'),
    ('Matcha Latte Dingin',         'matcha-latte-dingin.jpg'),
    ('Es Jeruk Peras Malang',       'es-jeruk-peras-malang.jpg'),
    ('Teh Jahe Hangat',             'teh-jahe-hangat.jpg'),
    ('Soto Ayam Lamongan',          'soto-ayam-lamongan.jpg'),
    ('Mie Goreng Jawa',             'mie-goreng-jawa.jpg'),
    ('Pisang Goreng Keju',          'pisang-goreng-keju.jpg'),
    ('Kentang Goreng Crispy',       'kentang-goreng-crispy.jpg'),
    ('Roti Bakar Cokelat Keju',     'roti-bakar-cokelat-keju.jpg')
  ) AS v(name, image)
 WHERE m.name = v.name;

COMMIT;

-- 3) Cek hasil: semua menu harus punya foto (kolom image terisi)
SELECT m.id, m.name, c.name AS kategori, m.price, m.is_favorite, m.stock_qty, m.image
  FROM pbl_menu m
  JOIN pbl_categories c ON c.id = m.category_id
 ORDER BY m.sort_order, m.id;
