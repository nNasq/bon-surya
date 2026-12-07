<?php
declare(strict_types=1);

/**
 * Kode voucher (potongan harga).
 *  - Customer memasukkan kode di halaman Checkout; potongan dihitung dari subtotal pesanan (sebelum PB1).
 *  - Admin/owner mengatur voucher di /admin/voucher.
 * Tabel: pbl_vouchers (lihat database/voucher.sql). Pemakaian dicatat di pbl_orders.voucher_*.
 */
class Voucher_model
{
    private const KOLOM = 'id, code, name, discount_type, value, max_discount, min_purchase, quota, used_count,
                           starts_at, ends_at, is_active, created_at';

    /** Rapikan kode dari input: huruf besar, hanya A-Z 0-9 - _ */
    public static function normal(string $kode): string
    {
        return substr(strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim($kode)) ?? ''), 0, 30);
    }

    public function byCode(string $kode): ?array
    {
        $kode = self::normal($kode);
        return $kode === '' ? null : db_one('SELECT ' . self::KOLOM . ' FROM pbl_vouchers WHERE upper(code) = ? AND deleted_at IS NULL', [$kode]);
    }

    public function find(int $id): ?array
    {
        return db_one('SELECT ' . self::KOLOM . ' FROM pbl_vouchers WHERE id = ? AND deleted_at IS NULL', [$id]);
    }

    /**
     * Cek voucher terhadap subtotal. Mengembalikan ['ok' => true, 'voucher' => baris, 'diskon' => int]
     * atau ['ok' => false, 'error' => pesan untuk customer].
     */
    public function cek(string $kode, int $subtotal): array
    {
        $v = $this->byCode($kode);
        if ($v === null) {
            return ['ok' => false, 'error' => 'Kode voucher tidak ditemukan'];
        }
        if (!$v['is_active']) {
            return ['ok' => false, 'error' => 'Voucher ini sedang tidak aktif'];
        }
        $sekarang = time();
        if ($v['starts_at'] !== null && strtotime((string) $v['starts_at']) > $sekarang) {
            return ['ok' => false, 'error' => 'Voucher ini belum berlaku (mulai ' . date('d/m/Y H:i', strtotime((string) $v['starts_at'])) . ')'];
        }
        if ($v['ends_at'] !== null && strtotime((string) $v['ends_at']) < $sekarang) {
            return ['ok' => false, 'error' => 'Voucher ini sudah kedaluwarsa'];
        }
        if ($v['quota'] !== null && (int) $v['used_count'] >= (int) $v['quota']) {
            return ['ok' => false, 'error' => 'Kuota voucher ini sudah habis'];
        }
        if ($subtotal < (int) $v['min_purchase']) {
            return ['ok' => false, 'error' => 'Minimal belanja ' . rp((int) $v['min_purchase']) . ' untuk memakai voucher ini'];
        }
        $diskon = self::hitung($v, $subtotal);
        if ($diskon <= 0) {
            return ['ok' => false, 'error' => 'Voucher tidak memberi potongan pada pesanan ini'];
        }
        return ['ok' => true, 'voucher' => $v, 'diskon' => $diskon];
    }

    /** Besar potongan (rupiah, bulat) — tidak pernah melebihi subtotal. */
    public static function hitung(array $v, int $subtotal): int
    {
        if ($v['discount_type'] === 'percent') {
            $d = (int) round($subtotal * (int) $v['value'] / 100);
            if ($v['max_discount'] !== null) {
                $d = min($d, (int) $v['max_discount']);
            }
        } else {
            $d = (int) $v['value'];
        }
        return max(0, min($d, $subtotal));
    }

    /**
     * Ambil satu kuota pemakaian secara atomik (dipanggil di dalam transaksi checkout).
     * false bila voucher sudah tidak bisa dipakai (nonaktif / habis / kedaluwarsa).
     */
    public function klaim(int $id): bool
    {
        return db_val(
            'UPDATE pbl_vouchers SET used_count = used_count + 1
              WHERE id = ? AND is_active
                AND (quota IS NULL OR used_count < quota)
                AND (starts_at IS NULL OR starts_at <= CURRENT_TIMESTAMP)
                AND (ends_at   IS NULL OR ends_at   >= CURRENT_TIMESTAMP)
          RETURNING id',
            [$id]
        ) !== null;
    }

    /** Kembalikan kuota bila pesanan dibatalkan. */
    public static function kembalikan(int $id): void
    {
        db_exec('UPDATE pbl_vouchers SET used_count = GREATEST(used_count - 1, 0) WHERE id = ?', [$id]);
    }

    /* ------------------------- Admin ------------------------- */

    public function semua(): array
    {
        $rows = db_all(
            "SELECT v.id, v.code, v.name, v.discount_type, v.value, v.max_discount, v.min_purchase, v.quota, v.used_count,
                    v.starts_at, v.ends_at, v.is_active,
                    COALESCE((SELECT SUM(o.voucher_discount) FROM pbl_orders o
                               WHERE o.voucher_id = v.id AND o.status_order <> 'cancelled'), 0) AS total_potongan
               FROM pbl_vouchers v WHERE v.deleted_at IS NULL ORDER BY v.is_active DESC, v.id DESC"
        );
        $now = time();
        $out = [];
        foreach ($rows as $r) {
            $mulai   = $r['starts_at'] !== null ? strtotime((string) $r['starts_at']) : null;
            $selesai = $r['ends_at'] !== null ? strtotime((string) $r['ends_at']) : null;
            $habis   = $r['quota'] !== null && (int) $r['used_count'] >= (int) $r['quota'];
            $status  = !$r['is_active'] ? 'nonaktif'
                     : ($selesai !== null && $selesai < $now ? 'kedaluwarsa'
                     : ($mulai !== null && $mulai > $now ? 'terjadwal'
                     : ($habis ? 'habis' : 'aktif')));
            $out[] = [
                'id' => (int) $r['id'], 'kode' => (string) $r['code'], 'nama' => (string) $r['name'],
                'tipe' => (string) $r['discount_type'], 'nilai' => (int) $r['value'],
                'maks' => $r['max_discount'] !== null ? (int) $r['max_discount'] : null,
                'min' => (int) $r['min_purchase'],
                'kuota' => $r['quota'] !== null ? (int) $r['quota'] : null, 'dipakai' => (int) $r['used_count'],
                'mulai' => $mulai !== null ? date('Y-m-d\TH:i', $mulai) : '',
                'selesai' => $selesai !== null ? date('Y-m-d\TH:i', $selesai) : '',
                'aktif' => (bool) $r['is_active'], 'status' => $status, 'potongan' => (int) $r['total_potongan'],
            ];
        }
        return $out;
    }

    /** Simpan (tambah bila $id null, ubah bila ada). Mengembalikan string galat atau null bila sukses. */
    public function simpan(?int $id, array $in): ?string
    {
        $kode  = self::normal((string) ($in['kode'] ?? ''));
        $nama  = mb_substr(trim(strip_tags((string) ($in['nama'] ?? ''))), 0, 80);
        $tipe  = ($in['tipe'] ?? '') === 'fixed' ? 'fixed' : 'percent';
        $nilai = (int) ($in['nilai'] ?? 0);
        $maks  = ($in['maks'] ?? '') === '' || $in['maks'] === null ? null : (int) $in['maks'];
        $min   = max(0, (int) ($in['min'] ?? 0));
        $kuota = ($in['kuota'] ?? '') === '' || $in['kuota'] === null ? null : (int) $in['kuota'];
        $mulai = $this->waktu($in['mulai'] ?? null);
        $akhir = $this->waktu($in['selesai'] ?? null);
        $aktif = !empty($in['aktif']);

        if (strlen($kode) < 3) {
            return 'Kode voucher minimal 3 karakter (huruf, angka, - atau _)';
        }
        if ($tipe === 'percent' && ($nilai < 1 || $nilai > 100)) {
            return 'Persentase diskon harus 1–100';
        }
        if ($tipe === 'fixed' && ($nilai < 100 || $nilai > 100000000)) {
            return 'Nominal potongan minimal Rp 100';
        }
        if ($tipe !== 'percent') {
            $maks = null;
        } elseif ($maks !== null && $maks < 100) {
            return 'Batas maksimal potongan minimal Rp 100 (kosongkan bila tanpa batas)';
        }
        if ($kuota !== null && $kuota < 1) {
            return 'Kuota minimal 1 (kosongkan bila tanpa batas)';
        }
        if ($mulai === false || $akhir === false) {
            return 'Format tanggal tidak valid';
        }
        if ($mulai !== null && $akhir !== null && strtotime($akhir) <= strtotime($mulai)) {
            return 'Tanggal berakhir harus setelah tanggal mulai';
        }

        $dobel = db_val('SELECT id FROM pbl_vouchers WHERE upper(code) = ? AND id <> ? AND deleted_at IS NULL', [$kode, (int) $id]);
        if ($dobel !== null) {
            return 'Kode "' . $kode . '" sudah dipakai voucher lain';
        }

        if ($id === null) {
            db_exec(
                'INSERT INTO pbl_vouchers (code, name, discount_type, value, max_discount, min_purchase, quota, starts_at, ends_at, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$kode, $nama, $tipe, $nilai, $maks, $min, $kuota, $mulai, $akhir, $aktif ? 't' : 'f']
            );
            return null;
        }
        $lama = $this->find($id);
        if ($lama === null) {
            return 'Voucher tidak ditemukan';
        }
        if ($kuota !== null && $kuota < (int) $lama['used_count']) {
            return 'Kuota tidak boleh di bawah jumlah yang sudah terpakai (' . (int) $lama['used_count'] . ')';
        }
        db_exec(
            'UPDATE pbl_vouchers SET code = ?, name = ?, discount_type = ?, value = ?, max_discount = ?, min_purchase = ?, quota = ?,
                    starts_at = ?, ends_at = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            [$kode, $nama, $tipe, $nilai, $maks, $min, $kuota, $mulai, $akhir, $aktif ? 't' : 'f', $id]
        );
        return null;
    }

    public function setAktif(int $id, bool $aktif): ?string
    {
        return db_exec('UPDATE pbl_vouchers SET is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND deleted_at IS NULL', [$aktif ? 't' : 'f', $id]) > 0
            ? null : 'Voucher tidak ditemukan';
    }

    /** "Hapus" voucher = ARSIPKAN (juga untuk voucher yang sudah pernah dipakai; riwayat pesanan tetap utuh). */
    public function hapus(int $id): ?string
    {
        $n = db_exec('UPDATE pbl_vouchers SET deleted_at = CURRENT_TIMESTAMP, is_active = FALSE, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND deleted_at IS NULL', [$id]);
        return $n > 0 ? null : 'Voucher tidak ditemukan';
    }

    /** Pulihkan dari arsip. Voucher kembali NONAKTIF; admin mengaktifkannya sendiri. */
    public function pulihkan(int $id): ?string
    {
        $v = db_one('SELECT id, code FROM pbl_vouchers WHERE id = ? AND deleted_at IS NOT NULL', [$id]);
        if ($v === null) {
            return 'Voucher di arsip tidak ditemukan';
        }
        if (db_val('SELECT 1 FROM pbl_vouchers WHERE upper(code) = upper(?) AND deleted_at IS NULL', [$v['code']]) !== null) {
            return 'Kode "' . $v['code'] . '" sudah dipakai voucher aktif lain, jadi belum bisa dipulihkan.';
        }
        db_exec('UPDATE pbl_vouchers SET deleted_at = NULL, is_active = FALSE, updated_at = CURRENT_TIMESTAMP WHERE id = ?', [$id]);
        return null;
    }

    /** Voucher di arsip: [id, kode, nama, dipakai, dihapus]. */
    public function arsip(): array
    {
        return array_map(fn($r) => [
            'id' => (int) $r['id'], 'kode' => (string) $r['code'], 'nama' => (string) $r['name'],
            'dipakai' => (int) $r['used_count'], 'dihapus' => (string) $r['deleted_at'],
        ], db_all('SELECT id, code, name, used_count, deleted_at FROM pbl_vouchers WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC, id DESC'));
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
