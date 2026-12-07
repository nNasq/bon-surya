-- =====================================================================
--  BON SURYA (PBL) — Banner Promo dinamis (halaman "Pilih Menu" customer)
--  Jalankan SETELAH schema.sql (aman dijalankan berulang).
--
--  - Banner dikelola admin/owner di /admin/banner (tambah, ubah, urutkan, jadwalkan, aktif/nonaktif).
--  - Customer hanya melihat banner yang: is_active = TRUE dan sedang dalam masa tayang
--    (starts_at / ends_at boleh kosong = tanpa batas). Bila tidak ada banner aktif, bagian banner disembunyikan.
--  - Lebih dari satu banner aktif tampil sebagai carousel (geser / otomatis berganti).
-- =====================================================================

CREATE TABLE IF NOT EXISTS pbl_banners (
    id          SERIAL PRIMARY KEY,
    tag         VARCHAR(40)  NOT NULL DEFAULT '',          -- label kecil berwarna, mis. "PROMO JAM NGOPI"
    title       VARCHAR(100) NOT NULL,                     -- judul besar banner
    description VARCHAR(120) NOT NULL DEFAULT '',          -- keterangan singkat di bawah judul (opsional)
    note        VARCHAR(60)  NOT NULL DEFAULT '',          -- teks kecil di kanan atas, mis. "s/d 17:00 WIB"
    icon        VARCHAR(20)  NOT NULL DEFAULT 'cup',       -- ikon dekorasi (daftar di Banner_model::IKON)
    theme       VARCHAR(12)  NOT NULL DEFAULT 'merah'
                CHECK (theme IN ('merah', 'emas', 'hijau', 'cokelat')),
    sort_order  INTEGER      NOT NULL DEFAULT 0,           -- urutan tampil (kecil = paling depan)
    starts_at   TIMESTAMP    NULL,
    ends_at     TIMESTAMP    NULL,
    is_active   BOOLEAN      NOT NULL DEFAULT TRUE,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (ends_at IS NULL OR starts_at IS NULL OR ends_at > starts_at)
);
CREATE INDEX IF NOT EXISTS idx_banners_tampil ON pbl_banners (is_active, sort_order, id);

-- Banner awal = banner yang sebelumnya tertulis tetap di halaman menu (hanya diisi bila tabel masih kosong)
INSERT INTO pbl_banners (tag, title, note, icon, theme, sort_order)
SELECT 'PROMO JAM NGOPI', 'Diskon 15% Manual Brew & Toast', 's/d 17:00 WIB', 'cup', 'merah', 1
 WHERE NOT EXISTS (SELECT 1 FROM pbl_banners);

-- Izin baru "kelola_banner" mengikuti izin "kelola_menu_resep" selama belum diatur sendiri di Hak Akses Owner.
