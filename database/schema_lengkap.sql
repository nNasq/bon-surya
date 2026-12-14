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
