-- =====================================================================
--  BON SURYA (PBL) — Loyalty Card (stamp) untuk PostgreSQL
--  Jalankan SETELAH schema.sql (aman dijalankan berulang). Nama tabel memakai awalan pbl_lc_ agar tidak bentrok dengan tabel lain.
--
--  Aturan:
--   - Satu pesanan LUNAS dengan total >= LOYALTY_MIN_BELANJA (app/core/Constants.php, Rp 350.000)
--     yang dikaitkan ke satu kartu = 1 stamp.
--   - Reward otomatis muncul saat stamp ke-4, ke-6 dan ke-10 (nama reward bisa diubah admin).
--   - Kartu penuh 10 stamp -> stamp berikutnya memulai siklus baru (stamp kembali ke 1).
-- =====================================================================

-- 1. Kartu loyalty. card_code = kode yang dimasukkan customer / kasir (mis. BS-K7M2QX)
CREATE TABLE IF NOT EXISTS pbl_lc_cards (
    id          SERIAL PRIMARY KEY,
    card_code   VARCHAR(20)  NOT NULL UNIQUE,
    name        VARCHAR(80)  NOT NULL DEFAULT '',
    phone       VARCHAR(20)  NOT NULL DEFAULT '',
    stamp_count INTEGER      NOT NULL DEFAULT 0 CHECK (stamp_count BETWEEN 0 AND 10),   -- stamp pada siklus berjalan
    cycle       INTEGER      NOT NULL DEFAULT 1 CHECK (cycle >= 1),                      -- siklus kartu ke-berapa
    is_active   BOOLEAN      NOT NULL DEFAULT TRUE,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- 2. Aturan reward per jumlah stamp (milestone)
CREATE TABLE IF NOT EXISTS pbl_lc_rules (
    milestone   INTEGER      PRIMARY KEY CHECK (milestone BETWEEN 1 AND 10),
    reward_name VARCHAR(80)  NOT NULL
);
INSERT INTO pbl_lc_rules (milestone, reward_name) VALUES
    (4,  'Gratis 1 minuman'),
    (6,  'Gratis 1 makanan'),
    (10, 'Gratis 1 makanan + 1 minuman')
ON CONFLICT (milestone) DO NOTHING;

-- 3. Riwayat stamp. UNIQUE(order_id): satu pesanan hanya bisa memberi stamp satu kali.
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

-- 4. Reward yang didapat customer. status: available (belum diambil) | claimed (sudah diambil)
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

-- 5. Kartu yang dipasang pada pesanan (oleh customer di checkout atau kasir)
ALTER TABLE pbl_orders ADD COLUMN IF NOT EXISTS lc_card_id INTEGER NULL REFERENCES pbl_lc_cards(id);
