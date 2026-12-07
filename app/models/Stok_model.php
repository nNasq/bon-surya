<?php
declare(strict_types=1);

/**
 * Stok menu — SATU sumber (pbl_menu.stock_qty) yang dipakai Admin (Data Menu), Dapur, dan customer.
 * stock_qty NULL = stok tidak dilacak (ditampilkan 99). Stok 0 = habis: menu otomatis hilang dari customer.
 */
class Stok_model
{
    public const KRITIS       = 5;      // <= ini dianggap kritis (sama dengan layar Data Menu admin)
    public const TAK_TERLACAK = 99;
    public const MAKS         = 9999;

    /** Status stok. $min = stok minimum menu itu (pbl_menu.min_stock); bawaan KRITIS. */
    public static function status(int $n, int $min = self::KRITIS): string
    {
        return $n <= 0 ? 'out' : ($n <= $min ? 'low' : 'ok');
    }

    /** Sumber perubahan manual: owner bila yang login owner, selain itu admin. */
    public static function sumber(): string
    {
        return Auth::role() === 'owner' ? 'owner' : 'admin';
    }

    /** Semua menu beserta stoknya (urutan sama dengan Data Menu). */
    public function daftar(): array
    {
        return array_map(fn($r) => [
            'id' => (int) $r['id'], 'nama' => (string) $r['name'], 'kategori' => (string) $r['kategori'],
            'stok' => $r['stock_qty'] === null ? self::TAK_TERLACAK : (int) $r['stock_qty'],
            'min' => (int) $r['min_stock'],
            'status' => self::status($r['stock_qty'] === null ? self::TAK_TERLACAK : (int) $r['stock_qty'], (int) $r['min_stock']),
        ], db_all(
            'SELECT m.id, m.name, m.stock_qty, m.min_stock, c.name AS kategori
               FROM pbl_menu m JOIN pbl_categories c ON c.id = m.category_id
              WHERE m.deleted_at IS NULL
              ORDER BY m.sort_order, m.id'
        ));
    }

    /** Kode alasan => label. */
    public const ALASAN = [
        'restock'   => 'Restock / belanja bahan',
        'retur'     => 'Retur / pesanan dibatalkan',
        'rusak'     => 'Rusak / basi',
        'waste'     => 'Terbuang / waste produksi',
        'koreksi'   => 'Koreksi stok opname',
        'lainnya'   => 'Lainnya (isi catatan)',
        'dapur'     => 'Update dari dapur',
        'edit_menu' => 'Edit data menu',
        'menu_baru' => 'Menu baru',
        'terjual'   => 'Terjual (pesanan pelanggan)',
    ];

    /** Alasan yang boleh dipilih admin per jenis penyesuaian. */
    public const ALASAN_MODE = [
        'tambah'  => ['restock', 'retur', 'koreksi', 'lainnya'],
        'kurangi' => ['rusak', 'waste', 'koreksi', 'lainnya'],
        'set'     => ['koreksi', 'restock', 'lainnya'],
    ];

    public const EVENT = [
        'stok' => 'Stok', 'tampil' => 'Ditampilkan', 'sembunyi' => 'Disembunyikan',
        'opsi_on' => 'Varian/add-on aktif', 'opsi_off' => 'Varian/add-on nonaktif',
        'minimum' => 'Stok minimum',
    ];

    public const SUMBER = ['admin' => 'Admin', 'dapur' => 'Dapur', 'owner' => 'Owner', 'pesanan' => 'Pesanan'];

    /** Catat satu kejadian persediaan ke pbl_stock_log (perubahan stok, tampil/sembunyi, atau varian/add-on). */
    public static function catat(
        int $menuId, ?int $lama, int $baru, string $sumber, ?string $alasan = null, ?string $catatan = null,
        string $event = 'stok', ?int $opsiId = null, ?string $opsiNama = null
    ): void {
        if (($event === 'stok' || $event === 'minimum') && $lama === $baru) {
            return;
        }
        db_exec(
            'INSERT INTO pbl_stock_log (menu_id, old_qty, new_qty, source, changed_by, event, reason, note, option_id, option_name)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$menuId, $lama, $baru, $sumber, $sumber === 'pesanan' ? null : (Auth::id() ?: null), $event, $alasan,
             $catatan !== null && $catatan !== '' ? mb_substr($catatan, 0, 200) : null, $opsiId,
             $opsiNama !== null ? mb_substr($opsiNama, 0, 80) : null]
        );
    }

    /**
     * Seperti catat(), tapi kegagalan mencatat riwayat TIDAK membatalkan transaksi pemanggil
     * (dipakai saat pelanggan memesan / membatalkan: pesanan lebih penting daripada log stok).
     */
    public static function catatAman(
        int $menuId, ?int $lama, int $baru, string $sumber, ?string $alasan = null, ?string $catatan = null
    ): void {
        $pdo = db();
        $tx  = $pdo->inTransaction();
        try {
            if ($tx) {
                db_exec('SAVEPOINT stok_log');
            }
            self::catat($menuId, $lama, $baru, $sumber, $alasan, $catatan);
            if ($tx) {
                db_exec('RELEASE SAVEPOINT stok_log');
            }
        } catch (PDOException $ex) {
            if ($tx) {
                db_exec('ROLLBACK TO SAVEPOINT stok_log');
            }
            error_log('[' . APP_NAME . '] Gagal mencatat riwayat stok: ' . $ex->getMessage());
        }
    }

    /**
     * Ubah stok satu menu: isi $stok (nilai baru) ATAU $delta (tambah/kurang). Dikunci per baris supaya
     * tidak bertabrakan dengan pesanan pelanggan. Mengembalikan baris menu baru, atau string galat.
     */
    public function ubah(int $id, ?int $stok, ?int $delta, string $sumber, string $alasan = 'dapur', ?string $catatan = null): array|string
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $m = db_one('SELECT id, name, stock_qty, min_stock, is_available FROM pbl_menu WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
            if ($m === null) {
                $pdo->rollBack();
                return 'Menu tidak ditemukan';
            }
            $lama = $m['stock_qty'] === null ? self::TAK_TERLACAK : (int) $m['stock_qty'];
            $baru = max(0, $stok !== null ? $stok : $lama + (int) $delta);
            if ($baru > self::MAKS) {
                $pdo->rollBack();
                return 'Stok maksimal ' . self::MAKS . ' porsi';
            }
            if ($baru !== $lama || $m['stock_qty'] === null) {
                db_exec('UPDATE pbl_menu SET stock_qty = ? WHERE id = ?', [$baru, $id]);
                self::catat($id, $lama, $baru, $sumber, $alasan, $catatan);
            }
            $pdo->commit();
            return ['id' => $id, 'nama' => (string) $m['name'], 'stok' => $baru, 'status' => self::status($baru, (int) $m['min_stock']), 'tampil' => (bool) $m['is_available'], 'min' => (int) $m['min_stock']];
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    /**
     * Penyesuaian stok oleh admin: tambah | kurangi | set, wajib dengan alasan (dan catatan bila "lainnya").
     * Mengembalikan baris menu baru, atau string galat.
     */
    public function sesuaikan(int $id, string $mode, int $qty, string $alasan, ?string $catatan): array|string
    {
        if (!isset(self::ALASAN_MODE[$mode])) {
            return 'Jenis penyesuaian tidak dikenal';
        }
        if (!in_array($alasan, self::ALASAN_MODE[$mode], true)) {
            return 'Pilih alasan perubahan stok';
        }
        $catatan = trim((string) $catatan);
        if ($alasan === 'lainnya' && $catatan === '') {
            return 'Catatan wajib diisi bila alasan "Lainnya"';
        }
        if (mb_strlen($catatan) > 200) {
            return 'Catatan maksimal 200 karakter';
        }
        if ($qty < ($mode === 'set' ? 0 : 1) || $qty > self::MAKS) {
            return $mode === 'set' ? 'Stok harus antara 0 dan ' . self::MAKS : 'Jumlah harus antara 1 dan ' . self::MAKS;
        }
        if ($mode === 'kurangi') {
            $sisa = db_val('SELECT stock_qty FROM pbl_menu WHERE id = ?', [$id]);
            if ($sisa !== null && $qty > (int) $sisa) {
                return 'Pengurangan melebihi stok (sisa ' . (int) $sisa . ' porsi)';
            }
        }
        return $this->ubah($id, $mode === 'set' ? $qty : null, $mode === 'tambah' ? $qty : ($mode === 'kurangi' ? -$qty : null), self::sumber(), $alasan, $catatan);
    }

    /** Tampilkan / sembunyikan menu dari pelanggan (pbl_menu.is_available). Dicatat di riwayat. */
    public function setTampil(int $id, bool $tampil, ?string $catatan = null): array|string
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $m = db_one('SELECT id, name, stock_qty, min_stock, is_available FROM pbl_menu WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
            if ($m === null) {
                $pdo->rollBack();
                return 'Menu tidak ditemukan';
            }
            $qty = $m['stock_qty'] === null ? self::TAK_TERLACAK : (int) $m['stock_qty'];
            if ((bool) $m['is_available'] !== $tampil) {
                db_exec('UPDATE pbl_menu SET is_available = ? WHERE id = ?', [$tampil ? 'true' : 'false', $id]);
                self::catat($id, $qty, $qty, self::sumber(), null, $catatan, $tampil ? 'tampil' : 'sembunyi');
            }
            $pdo->commit();
            return ['id' => $id, 'nama' => (string) $m['name'], 'stok' => $qty, 'status' => self::status($qty, (int) $m['min_stock']), 'tampil' => $tampil, 'min' => (int) $m['min_stock']];
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    /** Daftar persediaan lengkap untuk halaman Admin. */
    public function persediaan(): array
    {
        return array_map(function ($r) {
            $n = $r['stock_qty'] === null ? self::TAK_TERLACAK : (int) $r['stock_qty'];
            return [
                'id' => (int) $r['id'], 'nama' => (string) $r['name'], 'kategori' => (string) $r['kategori'],
                'stok' => $n, 'min' => (int) $r['min_stock'], 'status' => self::status($n, (int) $r['min_stock']), 'tampil' => (bool) $r['is_available'],
                'dilacak' => $r['stock_qty'] !== null,
                'terakhir' => $r['terakhir'] ? date('d/m H:i', (int) strtotime((string) $r['terakhir'])) : null,
            ];
        }, db_all(
            "SELECT m.id, m.name, m.stock_qty, m.min_stock, m.is_available, c.name AS kategori,
                    (SELECT MAX(l.created_at) FROM pbl_stock_log l WHERE l.menu_id = m.id AND l.event IN ('stok', 'tampil', 'sembunyi')) AS terakhir
               FROM pbl_menu m JOIN pbl_categories c ON c.id = m.category_id
              WHERE m.deleted_at IS NULL
              ORDER BY m.sort_order, m.id"
        ));
    }

    /** Hitungan ringkas: total, aman, kritis, habis, disembunyikan. */
    public function ringkas(): array
    {
        $r = db_one(
            "SELECT COUNT(*) AS total,
                    COUNT(*) FILTER (WHERE COALESCE(stock_qty, 99) <= 0) AS habis,
                    COUNT(*) FILTER (WHERE COALESCE(stock_qty, 99) > 0 AND COALESCE(stock_qty, 99) <= min_stock) AS kritis,
                    COUNT(*) FILTER (WHERE COALESCE(stock_qty, 99) > min_stock AND COALESCE(stock_qty, 99) > 0) AS aman,
                    COUNT(*) FILTER (WHERE NOT is_available) AS sembunyi
               FROM pbl_menu WHERE deleted_at IS NULL"
        );
        return array_map('intval', $r ?? []);
    }

    /** Jumlah menu kritis + habis (lencana notifikasi). */
    public function jumlahPeringatan(): int
    {
        try {
            return (int) db_val('SELECT COUNT(*) FROM pbl_menu WHERE deleted_at IS NULL AND stock_qty IS NOT NULL AND stock_qty <= min_stock');
        } catch (PDOException $ex) {
            /* kolom min_stock belum ada (owner_persediaan.sql belum dijalankan): pakai batas bawaan */
            return (int) db_val('SELECT COUNT(*) FROM pbl_menu WHERE deleted_at IS NULL AND stock_qty IS NOT NULL AND stock_qty <= ' . self::KRITIS);
        }
    }

    /** Menu yang stoknya menipis / habis, yang paling sedikit lebih dulu. */
    public function peringatan(): array
    {
        return array_map(fn($r) => [
            'id' => (int) $r['id'], 'nama' => (string) $r['name'], 'kategori' => (string) $r['kategori'],
            'stok' => (int) $r['stock_qty'], 'min' => (int) $r['min_stock'], 'status' => self::status((int) $r['stock_qty'], (int) $r['min_stock']), 'tampil' => (bool) $r['is_available'],
        ], db_all(
            'SELECT m.id, m.name, m.stock_qty, m.min_stock, m.is_available, c.name AS kategori
               FROM pbl_menu m JOIN pbl_categories c ON c.id = m.category_id
              WHERE m.deleted_at IS NULL AND m.stock_qty IS NOT NULL AND m.stock_qty <= m.min_stock
              ORDER BY m.stock_qty, m.sort_order, m.id'
        ));
    }

    /** Riwayat persediaan dengan filter: menu, event, source, dari, sampai (YYYY-MM-DD). */
    public function riwayat(array $f, int $limit, int $offset): array
    {
        $w = [];
        $p = [];
        if (!empty($f['menu'])) {
            $w[] = 'l.menu_id = ?';
            $p[] = (int) $f['menu'];
        }
        if (!empty($f['event']) && isset(self::EVENT[$f['event']])) {
            $w[] = 'l.event = ?';
            $p[] = $f['event'];
        }
        if (!empty($f['source']) && isset(self::SUMBER[$f['source']])) {
            $w[] = 'l.source = ?';
            $p[] = $f['source'];
        }
        if (!empty($f['dari']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['dari'])) {
            $w[] = 'l.created_at >= ?';
            $p[] = $f['dari'] . ' 00:00:00';
        }
        if (!empty($f['sampai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['sampai'])) {
            $w[] = "l.created_at < (?::date + INTERVAL '1 day')";
            $p[] = $f['sampai'];
        }
        $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
        $total = (int) db_val("SELECT COUNT(*) FROM pbl_stock_log l $where", $p);
        $rows = array_map(function ($r) {
            $lama = $r['old_qty'] === null ? null : (int) $r['old_qty'];
            $baru = (int) $r['new_qty'];
            return [
                'waktu' => date('d/m/Y H:i', (int) strtotime((string) $r['created_at'])),
                'menu' => (string) $r['menu'], 'opsi' => (string) ($r['option_name'] ?? ''),
                'event' => (string) $r['event'], 'jenis' => self::EVENT[$r['event']] ?? (string) $r['event'],
                'lama' => $lama, 'baru' => $baru, 'selisih' => $lama === null ? null : $baru - $lama,
                'alasan' => self::ALASAN[$r['reason']] ?? (string) ($r['reason'] ?? ''), 'catatan' => (string) ($r['note'] ?? ''),
                'oleh' => (string) ($r['oleh'] ?? '—'), 'sumber' => (string) $r['source'],
                'sumberLabel' => self::SUMBER[$r['source']] ?? (string) $r['source'],
            ];
        }, db_all(
            "SELECT l.*, m.name AS menu, u.full_name AS oleh
               FROM pbl_stock_log l JOIN pbl_menu m ON m.id = l.menu_id LEFT JOIN pbl_users u ON u.id = l.changed_by
               $where ORDER BY l.id DESC LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset,
            $p
        ));
        return ['rows' => $rows, 'total' => $total];
    }

    /** Tentukan stok minimum satu menu (batas "menipis"). Dicatat di riwayat (event 'minimum'). */
    public function setMinimum(int $id, int $min): array|string
    {
        if ($min < 0 || $min > self::MAKS) {
            return 'Stok minimum harus antara 0 dan ' . self::MAKS;
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $m = db_one('SELECT id, name, stock_qty, min_stock, is_available FROM pbl_menu WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
            if ($m === null) {
                $pdo->rollBack();
                return 'Menu tidak ditemukan';
            }
            $lama = (int) $m['min_stock'];
            if ($lama !== $min) {
                db_exec('UPDATE pbl_menu SET min_stock = ? WHERE id = ?', [$min, $id]);
                self::catat($id, $lama, $min, self::sumber(), null, null, 'minimum');
            }
            $pdo->commit();
            $qty = $m['stock_qty'] === null ? self::TAK_TERLACAK : (int) $m['stock_qty'];
            return ['id' => $id, 'nama' => (string) $m['name'], 'stok' => $qty, 'min' => $min, 'status' => self::status($qty, $min), 'tampil' => (bool) $m['is_available']];
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    /** Pagar tanggal YYYY-MM-DD; selain itu pakai $bawaan. */
    public static function tgl(?string $v, string $bawaan): string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : $bawaan;
    }

    /**
     * Laporan stok masuk / keluar per menu pada periode [dari, sampai] (YYYY-MM-DD, inklusif).
     * masuk = penambahan stok (restock, retur, koreksi naik); terjual = berkurang karena pesanan;
     * keluar lain = berkurang karena rusak, waste, koreksi turun, dsb.
     * Mengembalikan ['rows' => [...], 'total' => ['masuk','terjual','lain','bersih']].
     */
    public function laporanArus(string $dari, string $sampai): array
    {
        $rows = array_map(function ($r) {
            $masuk = (int) $r['masuk'];
            $terjual = (int) $r['terjual'];
            $lain = (int) $r['lain'];
            $n = $r['stock_qty'] === null ? self::TAK_TERLACAK : (int) $r['stock_qty'];
            return [
                'id' => (int) $r['id'], 'nama' => (string) $r['name'], 'kategori' => (string) $r['kategori'],
                'stok' => $n, 'status' => self::status($n, (int) $r['min_stock']),
                'masuk' => $masuk, 'terjual' => $terjual, 'lain' => $lain, 'bersih' => $masuk - $terjual - $lain,
            ];
        }, db_all(
            "SELECT m.id, m.name, m.stock_qty, m.min_stock, c.name AS kategori,
                    COALESCE(SUM(l.new_qty - l.old_qty) FILTER (WHERE l.new_qty > l.old_qty), 0) AS masuk,
                    COALESCE(SUM(l.old_qty - l.new_qty) FILTER (WHERE l.new_qty < l.old_qty AND l.reason = 'terjual'), 0) AS terjual,
                    COALESCE(SUM(l.old_qty - l.new_qty) FILTER (WHERE l.new_qty < l.old_qty AND COALESCE(l.reason, '') <> 'terjual'), 0) AS lain
               FROM pbl_menu m
               JOIN pbl_categories c ON c.id = m.category_id
               LEFT JOIN pbl_stock_log l
                      ON l.menu_id = m.id AND l.event = 'stok' AND l.old_qty IS NOT NULL
                     AND COALESCE(l.reason, '') <> 'menu_baru'
                     AND l.created_at >= ? AND l.created_at < (?::date + INTERVAL '1 day')
              WHERE m.deleted_at IS NULL
              GROUP BY m.id, c.name
              ORDER BY m.sort_order, m.id",
            [$dari . ' 00:00:00', $sampai]
        ));
        $t = ['masuk' => 0, 'terjual' => 0, 'lain' => 0, 'bersih' => 0];
        foreach ($rows as $r) {
            foreach ($t as $k => $_) {
                $t[$k] += $r[$k];
            }
        }
        return ['rows' => $rows, 'total' => $t];
    }

    /** Menu yang paling sering habis (stok turun ke 0) pada periode, paling sering dulu. */
    public function menuSeringHabis(string $dari, string $sampai, int $limit = 10): array
    {
        return array_map(fn($r) => [
            'id' => (int) $r['id'], 'nama' => (string) $r['name'], 'kategori' => (string) $r['kategori'],
            'kali' => (int) $r['kali'], 'habisSekarang' => $r['stock_qty'] !== null && (int) $r['stock_qty'] <= 0,
            'terakhir' => date('d/m/Y H:i', (int) strtotime((string) $r['terakhir'])),
        ], db_all(
            "SELECT m.id, m.name, m.stock_qty, c.name AS kategori, COUNT(l.id) AS kali, MAX(l.created_at) AS terakhir
               FROM pbl_stock_log l
               JOIN pbl_menu m ON m.id = l.menu_id
               JOIN pbl_categories c ON c.id = m.category_id
              WHERE l.event = 'stok' AND l.new_qty = 0 AND COALESCE(l.old_qty, 0) > 0
                AND l.created_at >= ? AND l.created_at < (?::date + INTERVAL '1 day')
              GROUP BY m.id, c.name
              ORDER BY kali DESC, terakhir DESC
              LIMIT " . (int) $limit,
            [$dari . ' 00:00:00', $sampai]
        ));
    }

    /** Beberapa catatan riwayat terbaru (untuk panel ringkas di halaman Persediaan). */
    public function riwayatTerbaru(int $n = 8): array
    {
        return $this->riwayat([], $n, 0)['rows'];
    }

    /** [id => nama] semua menu (untuk filter riwayat). */
    public function namaMenu(): array
    {
        $o = [];
        foreach (db_all('SELECT id, name FROM pbl_menu WHERE deleted_at IS NULL ORDER BY name') as $r) {
            $o[(int) $r['id']] = (string) $r['name'];
        }
        return $o;
    }
}
