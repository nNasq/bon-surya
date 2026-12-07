<?php
declare(strict_types=1);

/**
 * Banner promo di halaman Pilih Menu (customer).
 *  - Customer : aktifUntukCustomer() — hanya banner aktif yang sedang dalam masa tayang.
 *  - Admin    : /admin/banner — tambah, ubah, urutkan, jadwalkan, aktif/nonaktif, hapus.
 * Tabel: pbl_banners (lihat database/banner.sql).
 */
class Banner_model
{
    /** Ikon dekorasi yang boleh dipilih (semuanya ada di public/js/icons.js). */
    public const IKON = ['cup', 'utensils', 'flame', 'snow', 'gift', 'star', 'tag', 'heart', 'bolt', 'clock', 'bag', 'cloche', 'smile'];

    /** Tema warna: kunci => label. Gaya tiap tema ada di public/css/pages/promo.css (.promo--kunci). */
    public const TEMA = ['merah' => 'Merah', 'emas' => 'Emas', 'hijau' => 'Hijau', 'cokelat' => 'Cokelat'];

    public const MAKS_TOTAL   = 20;   // batas jumlah banner tersimpan
    public const MAKS_TAMPIL  = 6;    // batas banner yang ditampilkan ke customer

    private const KOLOM = 'id, tag, title, description, note, icon, theme, sort_order, starts_at, ends_at, is_active';

    /** Banner bawaan bila tabel belum dibuat (database/banner.sql belum dijalankan) — sama dengan tampilan lama. */
    public static function bawaan(): array
    {
        return [['id' => 0, 'tag' => 'PROMO JAM NGOPI', 'judul' => 'Diskon 15% Manual Brew & Toast', 'deskripsi' => '',
                 'note' => 's/d 17:00 WIB', 'ikon' => 'cup', 'tema' => 'merah']];
    }

    /** Banner untuk customer: aktif + dalam masa tayang, urut sesuai pengaturan admin. */
    public function aktifUntukCustomer(): array
    {
        $rows = db_all(
            'SELECT ' . self::KOLOM . ' FROM pbl_banners
              WHERE is_active AND deleted_at IS NULL
                AND (starts_at IS NULL OR starts_at <= CURRENT_TIMESTAMP)
                AND (ends_at   IS NULL OR ends_at   >= CURRENT_TIMESTAMP)
              ORDER BY sort_order, id LIMIT ' . self::MAKS_TAMPIL
        );
        return array_map(fn(array $r) => $this->bentuk($r), $rows);
    }

    /** Satu baris database -> bentuk yang dipakai view/JS (ikon & tema selalu valid). */
    private function bentuk(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'tag' => (string) $r['tag'], 'judul' => (string) $r['title'],
            'deskripsi' => (string) $r['description'], 'note' => (string) $r['note'],
            'ikon' => in_array($r['icon'], self::IKON, true) ? (string) $r['icon'] : 'cup',
            'tema' => isset(self::TEMA[$r['theme']]) ? (string) $r['theme'] : 'merah',
        ];
    }

    public function find(int $id): ?array
    {
        return db_one('SELECT ' . self::KOLOM . ' FROM pbl_banners WHERE id = ? AND deleted_at IS NULL', [$id]);
    }

    /* ------------------------- Admin ------------------------- */

    public function semua(): array
    {
        $rows = db_all('SELECT ' . self::KOLOM . ' FROM pbl_banners WHERE deleted_at IS NULL ORDER BY sort_order, id');
        $now  = time();
        $out  = [];
        foreach ($rows as $r) {
            $mulai   = $r['starts_at'] !== null ? strtotime((string) $r['starts_at']) : null;
            $selesai = $r['ends_at'] !== null ? strtotime((string) $r['ends_at']) : null;
            $status  = !$r['is_active'] ? 'nonaktif'
                     : ($selesai !== null && $selesai < $now ? 'kedaluwarsa'
                     : ($mulai !== null && $mulai > $now ? 'terjadwal' : 'tayang'));
            $out[] = $this->bentuk($r) + [
                'mulai' => $mulai !== null ? date('Y-m-d\TH:i', $mulai) : '',
                'selesai' => $selesai !== null ? date('Y-m-d\TH:i', $selesai) : '',
                'aktif' => (bool) $r['is_active'], 'status' => $status,
            ];
        }
        return $out;
    }

    /** Ringkasan untuk kartu statistik admin. */
    public static function ringkas(array $items): array
    {
        $n = fn(string $s) => count(array_filter($items, fn($b) => $b['status'] === $s));
        return ['tayang' => $n('tayang'), 'terjadwal' => $n('terjadwal'), 'nonaktif' => $n('nonaktif') + $n('kedaluwarsa'), 'total' => count($items)];
    }

    /** Simpan (tambah bila $id null, ubah bila ada). Mengembalikan string galat atau null bila sukses. */
    public function simpan(?int $id, array $in): ?string
    {
        $teks  = fn(string $k, int $maks): string => mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($in[$k] ?? ''))) ?? ''), 0, $maks);
        $tag   = $teks('tag', 40);
        $judul = $teks('judul', 100);
        $desk  = $teks('deskripsi', 120);
        $note  = $teks('note', 60);
        $ikon  = (string) ($in['ikon'] ?? 'cup');
        $tema  = (string) ($in['tema'] ?? 'merah');
        $mulai = $this->waktu($in['mulai'] ?? null);
        $akhir = $this->waktu($in['selesai'] ?? null);
        $aktif = !empty($in['aktif']);

        if ($judul === '') {
            return 'Judul banner wajib diisi';
        }
        if (!in_array($ikon, self::IKON, true)) {
            return 'Ikon tidak valid';
        }
        if (!isset(self::TEMA[$tema])) {
            return 'Tema warna tidak valid';
        }
        if ($mulai === false || $akhir === false) {
            return 'Format tanggal tidak valid';
        }
        if ($mulai !== null && $akhir !== null && strtotime($akhir) <= strtotime($mulai)) {
            return 'Tanggal berakhir harus setelah tanggal mulai';
        }

        if ($id === null) {
            if ((int) db_val('SELECT COUNT(*) FROM pbl_banners WHERE deleted_at IS NULL') >= self::MAKS_TOTAL) {
                return 'Maksimal ' . self::MAKS_TOTAL . ' banner. Arsipkan banner lama yang sudah tidak dipakai.';
            }
            db_exec(
                'INSERT INTO pbl_banners (tag, title, description, note, icon, theme, sort_order, starts_at, ends_at, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, (SELECT COALESCE(MAX(sort_order), 0) + 1 FROM pbl_banners), ?, ?, ?)',
                [$tag, $judul, $desk, $note, $ikon, $tema, $mulai, $akhir, $aktif ? 't' : 'f']
            );
            return null;
        }
        if ($this->find($id) === null) {
            return 'Banner tidak ditemukan';
        }
        db_exec(
            'UPDATE pbl_banners SET tag = ?, title = ?, description = ?, note = ?, icon = ?, theme = ?,
                    starts_at = ?, ends_at = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            [$tag, $judul, $desk, $note, $ikon, $tema, $mulai, $akhir, $aktif ? 't' : 'f', $id]
        );
        return null;
    }

    public function setAktif(int $id, bool $aktif): ?string
    {
        return db_exec('UPDATE pbl_banners SET is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND deleted_at IS NULL', [$aktif ? 't' : 'f', $id]) > 0
            ? null : 'Banner tidak ditemukan';
    }

    /** "Hapus" banner = ARSIPKAN: hilang dari daftar aktif & layar pelanggan, masih bisa dilihat/dipulihkan di Arsip. */
    public function hapus(int $id): ?string
    {
        $n = db_exec('UPDATE pbl_banners SET deleted_at = CURRENT_TIMESTAMP, is_active = FALSE, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND deleted_at IS NULL', [$id]);
        return $n > 0 ? null : 'Banner tidak ditemukan';
    }

    /** Pulihkan dari arsip: kembali NONAKTIF dan di urutan paling belakang. */
    public function pulihkan(int $id): ?string
    {
        if (db_val('SELECT 1 FROM pbl_banners WHERE id = ? AND deleted_at IS NOT NULL', [$id]) === null) {
            return 'Banner di arsip tidak ditemukan';
        }
        if ((int) db_val('SELECT COUNT(*) FROM pbl_banners WHERE deleted_at IS NULL') >= self::MAKS_TOTAL) {
            return 'Maksimal ' . self::MAKS_TOTAL . ' banner. Arsipkan banner lain dulu sebelum memulihkan.';
        }
        db_exec(
            'UPDATE pbl_banners SET deleted_at = NULL, is_active = FALSE, updated_at = CURRENT_TIMESTAMP,
                    sort_order = (SELECT COALESCE(MAX(sort_order), 0) + 1 FROM pbl_banners WHERE deleted_at IS NULL) WHERE id = ?',
            [$id]
        );
        return null;
    }

    /** Banner di arsip: [id, judul, tag, dihapus]. */
    public function arsip(): array
    {
        return array_map(fn($r) => [
            'id' => (int) $r['id'], 'judul' => (string) $r['title'], 'tag' => (string) $r['tag'], 'dihapus' => (string) $r['deleted_at'],
        ], db_all('SELECT id, title, tag, deleted_at FROM pbl_banners WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC, id DESC'));
    }

    /** Geser urutan satu langkah: $arah 'naik' (lebih depan) atau 'turun'. */
    public function geser(int $id, string $arah): ?string
    {
        $ids = array_map('intval', array_column(db_all('SELECT id FROM pbl_banners WHERE deleted_at IS NULL ORDER BY sort_order, id'), 'id'));
        $i = array_search($id, $ids, true);
        if ($i === false) {
            return 'Banner tidak ditemukan';
        }
        $j = $arah === 'naik' ? $i - 1 : $i + 1;
        if ($j < 0 || $j >= count($ids)) {
            return null;                                   // sudah di ujung, tidak ada yang berubah
        }
        [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        $pdo = db();
        $pdo->beginTransaction();
        try {
            foreach ($ids as $n => $bid) {
                db_exec('UPDATE pbl_banners SET sort_order = ? WHERE id = ?', [$n + 1, $bid]);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            error_log('[banner] ' . $ex->getMessage());
            return 'Gagal mengubah urutan banner';
        }
        return null;
    }

    /** Terima "2026-12-31T23:59" dari input datetime-local. null = kosong, false = tidak valid. */
    private function waktu(mixed $v): string|null|false
    {
        $v = trim((string) ($v ?? ''));
        if ($v === '') {
            return null;
        }
        $t = strtotime(str_replace('T', ' ', $v));
        return $t === false ? false : date('Y-m-d H:i:s', $t);
    }
}
