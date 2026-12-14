-- =====================================================================
--  BON SURYA — RESET TOTAL DATABASE (Neon)
--  !!! MENGHAPUS SEMUA tabel & data di schema public, lalu membuat ulang
--  skema lengkap + data awal. Jalankan SEKALI di Neon SQL Editor
--  (tempel seluruh isi file ini -> Run). Aman diulang (selalu mulai dari nol).
--
--  Hasil akhir:
--    * 5 akun staf (owner, admin, kasir, dapur, pelayan) — kata sandi: password123
--    * 10 meja (kode QR unik dibuat otomatis), 13 menu + foto, kategori, banner,
--      voucher, aturan loyalty, hak akses peran
--    * tabel sesi PHP (pbl_sessions) & foto unggahan (pbl_menu_images), zona waktu WIB
-- =====================================================================

-- 0) HAPUS SEMUANYA
DROP SCHEMA IF EXISTS public CASCADE;
CREATE SCHEMA public;
GRANT ALL ON SCHEMA public TO public;
SET search_path TO public;


-- =====================================================================
-- 1) SKEMA LENGKAP (schema_lengkap.sql)
-- =====================================================================
-- =====================================================================
--  BON SURYA (PBL) — SKEMA DATABASE LENGKAP (PostgreSQL)
--  Kondisi: kolom pbl_order_items.menu_name SUDAH DIHAPUS.
--  Tidak ada tabel "Group Orders" di skema ini (memang tidak ada di kode).
--
--  PENTING: schema.sql asli tidak ada di zip. Tabel INTI (users, menu, orders,
--  order_items, payments, tables, dst.) disusun ulang dari query di app/, jadi
--  tipe data & constraint-nya adalah perkiraan. Tabel tambahan (banner, loyalty,
--  voucher, persediaan, akses, login attempts) disalin dari database/*.sql.
--  Untuk DATABASE BARU/KOSONG: jalankan seluruh file ini sekali.
--  Untuk database yang sudah berjalan: JANGAN dijalankan; pakai
--  database/hapus_menu_name.sql saja.
-- =====================================================================
BEGIN;

-- ---------------------------------------------------------------------
-- Fungsi kode acak (dipakai kode meja)
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION pbl_random_code(len INTEGER) RETURNS TEXT AS $$
DECLARE
    chars CONSTANT TEXT := 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';   -- tanpa 0/O, 1/I/L
    out   TEXT := '';
BEGIN
    FOR i IN 1..len LOOP
        out := out || substr(chars, 1 + floor(random() * length(chars))::int, 1);
    END LOOP;
    RETURN out;
END $$ LANGUAGE plpgsql VOLATILE;

-- ---------------------------------------------------------------------
-- Profil restoran & pengguna
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pbl_restaurant_profile (
    id            INTEGER      PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    session_hours INTEGER      NOT NULL DEFAULT 3 CHECK (session_hours >= 1),
    pb1_percent   NUMERIC(5,2) NOT NULL DEFAULT 10
);
INSERT INTO pbl_restaurant_profile (id, name) VALUES (1, 'RM Bon Surya') ON CONFLICT (id) DO NOTHING;

CREATE TABLE IF NOT EXISTS pbl_users (
    id            SERIAL PRIMARY KEY,
    username      VARCHAR(50)  NOT NULL UNIQUE,
    password      VARCHAR(255) NOT NULL,
    full_name     VARCHAR(100) NOT NULL,
    role          VARCHAR(10)  NOT NULL CHECK (role IN ('owner', 'admin', 'kasir', 'dapur', 'pelayan')),
    is_active     BOOLEAN      NOT NULL DEFAULT TRUE,
    last_login_at TIMESTAMP    NULL,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS pbl_role_access (
    role       VARCHAR(10) NOT NULL,
    permission VARCHAR(40) NOT NULL,
    allowed    BOOLEAN     NOT NULL DEFAULT FALSE,
    PRIMARY KEY (role, permission)
);

CREATE TABLE IF NOT EXISTS pbl_user_access (
    user_id     INTEGER     NOT NULL REFERENCES pbl_users (id) ON DELETE CASCADE,
    permission  VARCHAR(40) NOT NULL,
    allowed     BOOLEAN     NOT NULL,
    updated_by  INTEGER,
    updated_at  TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, permission)
);

-- Hak akses bawaan (perkiraan — sesuaikan di halaman Owner > Hak Akses)
INSERT INTO pbl_role_access (role, permission, allowed)
SELECT r.role, p.permission,
       CASE WHEN r.role IN ('owner', 'admin') THEN TRUE
            WHEN r.role = 'kasir'   AND p.permission = 'kasir_tutup_shift'  THEN TRUE
            WHEN r.role = 'dapur'   AND p.permission = 'kds_status_masak'   THEN TRUE
            ELSE FALSE END
  FROM (VALUES ('owner'), ('admin'), ('kasir'), ('dapur'), ('pelayan')) AS r(role)
 CROSS JOIN (VALUES ('kds_status_masak'), ('kasir_tutup_shift'), ('kelola_banner'), ('kelola_loyalty'),
                    ('kelola_menu_resep'), ('kelola_persediaan'), ('kelola_varian'), ('kelola_voucher'),
                    ('lihat_monitoring_stok')) AS p(permission)
ON CONFLICT (role, permission) DO NOTHING;

CREATE TABLE IF NOT EXISTS pbl_login_attempts (
    id           SERIAL PRIMARY KEY,
    username     VARCHAR(100) NOT NULL,
    ip           VARCHAR(45)  NOT NULL DEFAULT '',
    attempted_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_login_attempts_time ON pbl_login_attempts (attempted_at);
CREATE INDEX IF NOT EXISTS idx_login_attempts_user ON pbl_login_attempts (lower(username));
CREATE INDEX IF NOT EXISTS idx_login_attempts_ip   ON pbl_login_attempts (ip);

-- ---------------------------------------------------------------------
-- Menu, varian & add-on
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pbl_categories (
    id         SERIAL PRIMARY KEY,
    name       VARCHAR(60) NOT NULL,
    station    VARCHAR(10) NOT NULL DEFAULT 'kitchen' CHECK (station IN ('kitchen', 'bar')),
    sort_order INTEGER     NOT NULL DEFAULT 0
);
INSERT INTO pbl_categories (id, name, station, sort_order)
SELECT * FROM (VALUES (1, 'Kopi & Minuman', 'bar', 1), (2, 'Makanan Utama', 'kitchen', 2), (3, 'Snack', 'kitchen', 3)) AS v(id, name, station, sort_order)
 WHERE NOT EXISTS (SELECT 1 FROM pbl_categories);
SELECT setval(pg_get_serial_sequence('pbl_categories', 'id'), GREATEST((SELECT MAX(id) FROM pbl_categories), 1));

CREATE TABLE IF NOT EXISTS pbl_menu (
    id             SERIAL PRIMARY KEY,
    category_id    INTEGER       NOT NULL REFERENCES pbl_categories (id),
    name           VARCHAR(100)  NOT NULL,
    description    TEXT          NULL,
    price          NUMERIC(12,2) NOT NULL CHECK (price >= 0),
    original_price NUMERIC(12,2) NULL,
    cost_price     NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (cost_price >= 0),
    stock_qty      INTEGER       NULL CHECK (stock_qty IS NULL OR stock_qty >= 0),   -- NULL = tidak dilacak
    min_stock      INTEGER       NOT NULL DEFAULT 5 CONSTRAINT ck_menu_min_stock CHECK (min_stock >= 0),
    is_available   BOOLEAN       NOT NULL DEFAULT TRUE,
    is_favorite    BOOLEAN       NOT NULL DEFAULT FALSE,
    sort_order     INTEGER       NOT NULL DEFAULT 0,
    image          VARCHAR(255)  NULL,
    deleted_at     TIMESTAMP     NULL,
    created_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_menu_deleted ON pbl_menu (deleted_at) WHERE deleted_at IS NOT NULL;

CREATE TABLE IF NOT EXISTS pbl_option_groups (
    id          SERIAL PRIMARY KEY,
    menu_id     INTEGER      NOT NULL REFERENCES pbl_menu (id) ON DELETE CASCADE,
    name        VARCHAR(80)  NOT NULL,
    subtitle    VARCHAR(120) NULL,
    kind        VARCHAR(10)  NOT NULL DEFAULT 'single' CHECK (kind IN ('single', 'multi')),   -- single = varian, multi = add-on
    is_required BOOLEAN      NOT NULL DEFAULT FALSE,
    sort_order  INTEGER      NOT NULL DEFAULT 0,
    deleted_at  TIMESTAMP    NULL
);

CREATE TABLE IF NOT EXISTS pbl_options (
    id           SERIAL PRIMARY KEY,
    group_id     INTEGER       NOT NULL REFERENCES pbl_option_groups (id) ON DELETE CASCADE,
    name         VARCHAR(80)   NOT NULL,
    description  VARCHAR(160)  NULL,
    extra_price  NUMERIC(12,2) NOT NULL DEFAULT 0,
    is_available BOOLEAN       NOT NULL DEFAULT TRUE,
    sort_order   INTEGER       NOT NULL DEFAULT 0,
    deleted_at   TIMESTAMP     NULL
);

CREATE TABLE IF NOT EXISTS pbl_promos (
    id             SERIAL PRIMARY KEY,
    name           VARCHAR(80)   NOT NULL,
    discount_type  VARCHAR(10)   NOT NULL DEFAULT 'percent',
    value          NUMERIC(12,2) NOT NULL,
    applies_to_all BOOLEAN       NOT NULL DEFAULT FALSE,
    is_active      BOOLEAN       NOT NULL DEFAULT TRUE
);
CREATE TABLE IF NOT EXISTS pbl_promo_menu (
    promo_id INTEGER NOT NULL REFERENCES pbl_promos (id) ON DELETE CASCADE,
    menu_id  INTEGER NOT NULL REFERENCES pbl_menu (id)   ON DELETE CASCADE,
    PRIMARY KEY (promo_id, menu_id)
);

-- ---------------------------------------------------------------------
-- Meja, sesi pelanggan, panggilan pelayan
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pbl_tables (
    id           SERIAL PRIMARY KEY,
    table_number VARCHAR(10) NOT NULL,
    section      VARCHAR(30) NULL,
    capacity     INTEGER     NOT NULL DEFAULT 4 CHECK (capacity > 0),
    status       VARCHAR(20) NOT NULL DEFAULT 'available',       -- available | occupied | ready_to_serve | eating | delayed
    waiter_id    INTEGER     NULL REFERENCES pbl_users (id) ON DELETE SET NULL,
    qr_token     VARCHAR(64) NULL UNIQUE,                        -- cadangan untuk QR lama
    unique_code  VARCHAR(12) NOT NULL DEFAULT pbl_random_code(8) CONSTRAINT pbl_tables_unique_code_key UNIQUE,
    deleted_at   TIMESTAMP   NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_tables_number_aktif ON pbl_tables (table_number) WHERE deleted_at IS NULL;

CREATE TABLE IF NOT EXISTS pbl_customer_sessions (
    id           SERIAL PRIMARY KEY,
    session_code VARCHAR(64) NOT NULL UNIQUE DEFAULT md5(random()::text || clock_timestamp()::text),
    table_id     INTEGER     NOT NULL REFERENCES pbl_tables (id) ON DELETE CASCADE,
    expires_at   TIMESTAMP   NOT NULL,
    ended_at     TIMESTAMP   NULL,
    created_at   TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ---------------------------------------------------------------------
-- Voucher & loyalty card (disalin dari voucher.sql, loyalty.sql, banner.sql)
-- ---------------------------------------------------------------------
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
    updated_at    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at    TIMESTAMP     NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_vouchers_code ON pbl_vouchers (upper(code)) WHERE deleted_at IS NULL;
CREATE INDEX IF NOT EXISTS idx_vouchers_deleted ON pbl_vouchers (deleted_at) WHERE deleted_at IS NOT NULL;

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

-- ---------------------------------------------------------------------
-- Pesanan & pembayaran
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pbl_cashier_shifts (
    id         SERIAL PRIMARY KEY,
    cashier_id INTEGER   NOT NULL REFERENCES pbl_users (id),
    opened_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    closed_at  TIMESTAMP NULL
);

CREATE TABLE IF NOT EXISTS pbl_orders (
    id                  SERIAL PRIMARY KEY,
    order_code          VARCHAR(30)   NOT NULL UNIQUE,
    session_id          INTEGER       NULL REFERENCES pbl_customer_sessions (id) ON DELETE SET NULL,
    table_id            INTEGER       NULL REFERENCES pbl_tables (id) ON DELETE SET NULL,
    waiter_id           INTEGER       NULL REFERENCES pbl_users (id) ON DELETE SET NULL,
    cashier_id          INTEGER       NULL REFERENCES pbl_users (id) ON DELETE SET NULL,   -- kasir yang melunasi (dipakai Kasir_model::bayar)
    customer_name       VARCHAR(80)   NULL,
    order_type          VARCHAR(10)   NOT NULL DEFAULT 'dine_in',
    subtotal            NUMERIC(12,2) NOT NULL DEFAULT 0,
    discount            NUMERIC(12,2) NOT NULL DEFAULT 0,
    pb1                 NUMERIC(12,2) NOT NULL DEFAULT 0,
    total_price         NUMERIC(12,2) NOT NULL DEFAULT 0,
    status_order        VARCHAR(15)   NOT NULL DEFAULT 'confirmed',
    order_served_status VARCHAR(15)   NOT NULL DEFAULT 'not_served',
    payment_status      VARCHAR(10)   NOT NULL DEFAULT 'unpaid',
    paid_at             TIMESTAMP     NULL,
    voucher_id          INTEGER       REFERENCES pbl_vouchers (id) ON DELETE SET NULL,
    voucher_code        VARCHAR(30),
    voucher_discount    INTEGER       NOT NULL DEFAULT 0 CHECK (voucher_discount >= 0),
    lc_card_id          INTEGER       NULL REFERENCES pbl_lc_cards (id),
    created_at          TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_orders_table   ON pbl_orders (table_id, status_order);
CREATE INDEX IF NOT EXISTS idx_orders_created ON pbl_orders (created_at);
CREATE INDEX IF NOT EXISTS idx_orders_voucher ON pbl_orders (voucher_id);

CREATE TABLE IF NOT EXISTS pbl_order_items (
    id            SERIAL PRIMARY KEY,
    order_id      INTEGER       NOT NULL REFERENCES pbl_orders (id) ON DELETE CASCADE,
    menu_id       INTEGER       NULL REFERENCES pbl_menu (id) ON DELETE SET NULL,   -- nama menu diambil dari pbl_menu.name
    quantity      INTEGER       NOT NULL DEFAULT 1 CHECK (quantity > 0),
    price         NUMERIC(12,2) NOT NULL,
    notes         VARCHAR(255)  NULL,
    station       VARCHAR(10)   NOT NULL DEFAULT 'kitchen',
    item_status   VARCHAR(10)   NOT NULL DEFAULT 'new',
    started_at    TIMESTAMP     NULL,
    ready_at      TIMESTAMP     NULL,
    delivering_at TIMESTAMP     NULL,
    served_at     TIMESTAMP     NULL,
    created_at    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_items_order_status ON pbl_order_items (order_id, item_status);

CREATE TABLE IF NOT EXISTS pbl_order_item_options (
    id            SERIAL PRIMARY KEY,
    order_item_id INTEGER       NOT NULL REFERENCES pbl_order_items (id) ON DELETE CASCADE,
    option_id     INTEGER       NULL REFERENCES pbl_options (id) ON DELETE SET NULL,
    option_name   VARCHAR(80)   NOT NULL,
    extra_price   NUMERIC(12,2) NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS pbl_payments (
    id               SERIAL PRIMARY KEY,
    order_id         INTEGER       NOT NULL REFERENCES pbl_orders (id) ON DELETE CASCADE,
    cashier_id       INTEGER       NULL REFERENCES pbl_users (id) ON DELETE SET NULL,
    shift_id         INTEGER       NULL REFERENCES pbl_cashier_shifts (id) ON DELETE SET NULL,
    payment_method   VARCHAR(10)   NOT NULL,                       -- cash | card | qris
    payment_category VARCHAR(10)   NOT NULL DEFAULT 'tunai'
                     CONSTRAINT ck_payments_category CHECK (payment_category IN ('tunai', 'non_tunai', 'online')),
    amount_paid      NUMERIC(12,2) NOT NULL DEFAULT 0,
    change_amount    NUMERIC(12,2) NOT NULL DEFAULT 0,
    payment_status   VARCHAR(10)   NOT NULL DEFAULT 'pending',
    paid_at          TIMESTAMP     NULL
);
CREATE INDEX IF NOT EXISTS idx_payments_category ON pbl_payments (payment_category, paid_at);

CREATE TABLE IF NOT EXISTS pbl_table_calls (
    id         SERIAL PRIMARY KEY,
    table_id   INTEGER      NOT NULL REFERENCES pbl_tables (id) ON DELETE CASCADE,
    session_id INTEGER      NULL REFERENCES pbl_customer_sessions (id) ON DELETE SET NULL,
    order_id   INTEGER      NULL REFERENCES pbl_orders (id) ON DELETE SET NULL,
    reason     VARCHAR(20)  NOT NULL,
    note       VARCHAR(200) NULL,
    status     VARCHAR(10)  NOT NULL DEFAULT 'open',                -- open | handled | cancelled
    handled_by INTEGER      NULL REFERENCES pbl_users (id) ON DELETE SET NULL,
    handled_at TIMESTAMP    NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ---------------------------------------------------------------------
-- Loyalty (lanjutan), persediaan & banner
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pbl_lc_rules (
    milestone   INTEGER      PRIMARY KEY CHECK (milestone BETWEEN 1 AND 10),
    reward_name VARCHAR(80)  NOT NULL
);
INSERT INTO pbl_lc_rules (milestone, reward_name) VALUES
    (4,  'Gratis 1 minuman'),
    (6,  'Gratis 1 makanan'),
    (10, 'Gratis 1 makanan + 1 minuman')
ON CONFLICT (milestone) DO NOTHING;

CREATE TABLE IF NOT EXISTS pbl_lc_stamps (
    id          SERIAL PRIMARY KEY,
    card_id     INTEGER      NOT NULL REFERENCES pbl_lc_cards(id) ON DELETE CASCADE,
    order_id    INTEGER      NOT NULL UNIQUE REFERENCES pbl_orders(id),
    cycle       INTEGER      NOT NULL,
    stamp_no    INTEGER      NOT NULL CHECK (stamp_no BETWEEN 1 AND 10),
    order_total NUMERIC(12,2) NOT NULL DEFAULT 0,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_lc_stamps_card ON pbl_lc_stamps (card_id, id);

CREATE TABLE IF NOT EXISTS pbl_lc_rewards (
    id          SERIAL PRIMARY KEY,
    card_id     INTEGER      NOT NULL REFERENCES pbl_lc_cards(id) ON DELETE CASCADE,
    cycle       INTEGER      NOT NULL,
    milestone   INTEGER      NOT NULL,
    reward_name VARCHAR(80)  NOT NULL,
    status      VARCHAR(10)  NOT NULL DEFAULT 'available' CHECK (status IN ('available', 'claimed')),
    claimed_by  INTEGER      NULL REFERENCES pbl_users(id),
    claimed_at  TIMESTAMP    NULL,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (card_id, cycle, milestone)
);
CREATE INDEX IF NOT EXISTS idx_lc_rewards_status ON pbl_lc_rewards (status);

CREATE TABLE IF NOT EXISTS pbl_stock_log (
    id          SERIAL PRIMARY KEY,
    menu_id     INTEGER     NOT NULL REFERENCES pbl_menu (id) ON DELETE CASCADE,
    old_qty     INTEGER,
    new_qty     INTEGER     NOT NULL CHECK (new_qty >= 0),
    source      VARCHAR(10) NOT NULL CONSTRAINT ck_stock_log_source CHECK (source IN ('admin', 'dapur', 'owner', 'pesanan')),
    changed_by  INTEGER,
    event       VARCHAR(10) NOT NULL DEFAULT 'stok'
                CONSTRAINT ck_stock_log_event CHECK (event IN ('stok', 'tampil', 'sembunyi', 'opsi_on', 'opsi_off', 'minimum')),
    reason      VARCHAR(20),
    note        VARCHAR(200),
    option_id   INTEGER REFERENCES pbl_options (id) ON DELETE SET NULL,
    option_name VARCHAR(80),
    created_at  TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_stock_log_menu  ON pbl_stock_log (menu_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_stock_log_time  ON pbl_stock_log (created_at DESC);
CREATE INDEX IF NOT EXISTS idx_stock_log_event ON pbl_stock_log (event, new_qty);

CREATE TABLE IF NOT EXISTS pbl_banners (
    id          SERIAL PRIMARY KEY,
    tag         VARCHAR(40)  NOT NULL DEFAULT '',
    title       VARCHAR(100) NOT NULL,
    description VARCHAR(120) NOT NULL DEFAULT '',
    note        VARCHAR(60)  NOT NULL DEFAULT '',
    icon        VARCHAR(20)  NOT NULL DEFAULT 'cup',
    theme       VARCHAR(12)  NOT NULL DEFAULT 'merah' CHECK (theme IN ('merah', 'emas', 'hijau', 'cokelat')),
    sort_order  INTEGER      NOT NULL DEFAULT 0,
    starts_at   TIMESTAMP    NULL,
    ends_at     TIMESTAMP    NULL,
    is_active   BOOLEAN      NOT NULL DEFAULT TRUE,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at  TIMESTAMP    NULL,
    CHECK (ends_at IS NULL OR starts_at IS NULL OR ends_at > starts_at)
);
CREATE INDEX IF NOT EXISTS idx_banners_tampil  ON pbl_banners (is_active, sort_order, id);
CREATE INDEX IF NOT EXISTS idx_banners_deleted ON pbl_banners (deleted_at) WHERE deleted_at IS NOT NULL;

-- Data contoh bawaan (sama seperti di banner.sql & voucher.sql)
INSERT INTO pbl_banners (tag, title, note, icon, theme, sort_order)
SELECT 'PROMO JAM NGOPI', 'Diskon 15% Manual Brew & Toast', 's/d 17:00 WIB', 'cup', 'merah', 1
 WHERE NOT EXISTS (SELECT 1 FROM pbl_banners);
INSERT INTO pbl_vouchers (code, name, discount_type, value, max_discount, min_purchase, quota)
SELECT 'HEMAT10', 'Diskon 10% maks. Rp 20.000', 'percent', 10, 20000, 50000, NULL
 WHERE NOT EXISTS (SELECT 1 FROM pbl_vouchers WHERE upper(code) = 'HEMAT10');
INSERT INTO pbl_vouchers (code, name, discount_type, value, max_discount, min_purchase, quota)
SELECT 'POTONG15K', 'Potongan Rp 15.000', 'fixed', 15000, NULL, 100000, 100
 WHERE NOT EXISTS (SELECT 1 FROM pbl_vouchers WHERE upper(code) = 'POTONG15K');

COMMIT;

-- =====================================================================
-- 2) DATA AWAL: akun staf, meja, 5 menu (data_awal.sql)
-- =====================================================================
-- =====================================================================
--  BON SURYA — DATA AWAL (akun staf, meja, 5 menu pertama)
--  Dijalankan di Neon SQL Editor SETELAH schema_lengkap.sql.
--  Aman dijalankan berulang (tidak membuat data ganda).
--
--  >>> WAJIB: ganti tulisan password123 di bawah (1 tempat saja)
--      dengan kata sandi yang kuat sebelum menekan Run. <<<
-- =====================================================================
BEGIN;

CREATE EXTENSION IF NOT EXISTS pgcrypto;

-- 1) Akun staf: owner, admin, kasir, dapur, pelayan (semua memakai kata sandi yang sama dulu;
--    ganti satu per satu lewat halaman Owner setelah login pertama).
INSERT INTO pbl_users (username, password, full_name, role)
SELECT v.username, crypt(pw.p, gen_salt('bf', 10)), v.full_name, v.role
  FROM (SELECT 'password123'::text AS p) AS pw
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

-- =====================================================================
-- 3) MENU TAMBAHAN + FOTO (menu_tambahan.sql)
-- =====================================================================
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

-- =====================================================================
-- 4) KHUSUS NEON: sesi PHP, foto unggahan, zona waktu (neon.sql)
-- =====================================================================
-- =====================================================================
--  BON SURYA — tambahan database khusus hosting Vercel + Neon
--  Aman dijalankan berulang. Jalankan SEKALI di database Neon
--  (setelah skema/data aplikasi sudah ada):
--      psql "$DATABASE_URL_DIRECT" -f database/neon.sql
-- =====================================================================

-- 1) Sesi PHP (login staf, keranjang, token CSRF). Disk Vercel tidak permanen,
--    jadi sesi disimpan di sini (app/core/DbSession.php).
CREATE TABLE IF NOT EXISTS pbl_sessions (
    id         VARCHAR(128) PRIMARY KEY,
    data       TEXT         NOT NULL,
    expires_at TIMESTAMP    NOT NULL,
    updated_at TIMESTAMP    NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS pbl_sessions_expires_idx ON pbl_sessions (expires_at);

-- 2) Foto menu hasil unggahan admin (app/core/MediaStore.php).
--    Foto bawaan di public/assets/img tetap file statis.
CREATE TABLE IF NOT EXISTS pbl_menu_images (
    name       VARCHAR(80) PRIMARY KEY,
    mime       VARCHAR(30) NOT NULL,
    data       BYTEA       NOT NULL,
    created_at TIMESTAMP   NOT NULL DEFAULT now()
);

-- 3) Zona waktu database = WIB. Kolom TIMESTAMP (tanpa zona) + CURRENT_TIMESTAMP bergantung pada ini;
--    tanpa ini jam di struk/laporan bisa selisih 7 jam karena server Neon memakai UTC.
DO $$
BEGIN
    EXECUTE format('ALTER DATABASE %I SET timezone TO %L', current_database(), 'Asia/Jakarta');
END $$;

-- =====================================================================
-- 5) PASTIKAN KOLOM/TABEL LENGKAP (neon_perbaikan.sql, aman diulang)
-- =====================================================================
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

-- =====================================================================
-- 6) CEK HASIL
-- =====================================================================
SELECT 'users' AS tabel, count(*) FROM pbl_users
UNION ALL SELECT 'meja', count(*) FROM pbl_tables
UNION ALL SELECT 'menu', count(*) FROM pbl_menu
UNION ALL SELECT 'kategori', count(*) FROM pbl_categories
UNION ALL SELECT 'voucher', count(*) FROM pbl_vouchers
UNION ALL SELECT 'banner', count(*) FROM pbl_banners;
