<?php
declare(strict_types=1);

class Admin_model
{
    private Menu_model $menu;
    private Sales_model $sales;

    public function __construct()
    {
        require_once __DIR__ . '/Menu_model.php';
        require_once __DIR__ . '/Sales_model.php';
        require_once __DIR__ . '/Dapur_model.php';
        $this->menu  = new Menu_model();
        $this->sales = new Sales_model();
    }

    public function user(): array
    {
        $u = Auth::user() ?? ['nama' => 'Admin', 'role' => 'admin'];
        $profil = db_one('SELECT name FROM pbl_restaurant_profile WHERE id = 1');
        return [
            'nama'      => $u['nama'],
            'peran'     => $u['role'] === 'admin' ? 'Admin Operasional' : (Auth::LABEL[$u['role']] ?? $u['role']),
            'lantai'    => (string) ($profil['name'] ?? APP_NAME),
            'shift'     => '',
            'panggilan' => (int) db_val("SELECT COUNT(*) FROM pbl_table_calls WHERE status = 'open'"),
        ];
    }

    /** Panggilan meja terbaru yang belum ditangani. */
    public function alert(): array
    {
        $c = db_one(
            "SELECT c.reason, c.note, c.created_at, t.table_number
               FROM pbl_table_calls c JOIN pbl_tables t ON t.id = c.table_id
              WHERE c.status = 'open' ORDER BY c.created_at DESC LIMIT 1"
        );
        if ($c === null) {
            return ['tag' => 'INFO', 'ago' => '-', 'meja' => '--', 'teks' => 'Tidak ada panggilan meja yang menunggu'];
        }
        $isi = ['help' => 'minta bantuan', 'bill' => 'minta bill', 'cash_payment' => 'ingin bayar tunai', 'card_payment' => 'bayar via debit (tunggu EDC)', 'other' => 'memanggil pelayan'];
        $mnt = intdiv(detik_sejak($c['created_at']), 60);
        return [
            'tag'  => 'PRIORITY',
            'ago'  => $mnt . ' mnt ago',
            'meja' => (string) $c['table_number'],
            'teks' => 'Meja ' . $c['table_number'] . ' ' . ($isi[$c['reason']] ?? 'memanggil pelayan') . ($c['note'] ? ' (' . $c['note'] . ')' : ''),
        ];
    }

    /** Angka ringkas lantai untuk kartu di atas denah (dihitung dari database, bukan angka tetap). */
    public function ringkasMeja(): array
    {
        $r = db_one(
            "SELECT COUNT(*) AS total,
                    COUNT(*) FILTER (WHERE t.status <> 'available') AS terisi,
                    COUNT(*) FILTER (WHERE t.status = 'available' AND NOT EXISTS (
                        SELECT 1 FROM pbl_orders o WHERE o.table_id = t.id AND o.status_order NOT IN ('completed', 'cancelled'))) AS kosong,
                    COUNT(*) FILTER (WHERE EXISTS (
                        SELECT 1 FROM pbl_orders o WHERE o.table_id = t.id AND o.status_order <> 'cancelled' AND o.payment_status IN ('unpaid', 'partial'))) AS bayar
               FROM pbl_tables t WHERE t.deleted_at IS NULL"
        );
        return ['total' => (int) $r['total'], 'terisi' => (int) $r['terisi'], 'kosong' => (int) $r['kosong'], 'bayar' => (int) $r['bayar']];
    }

    /** Daftar meja beserta kode unik untuk halaman QR Meja: [id, no, area, kursi, kode, kodeRaw] */
    public function kodeMeja(): array
    {
        return array_map(fn($t) => [
            'id' => (int) $t['id'], 'no' => (string) $t['table_number'], 'area' => (string) ($t['section'] ?? ''),
            'kursi' => (int) $t['capacity'], 'kode' => kode_meja((string) $t['unique_code']), 'raw' => (string) $t['unique_code'],
        ], db_all('SELECT id, table_number, section, capacity, unique_code FROM pbl_tables WHERE deleted_at IS NULL ORDER BY ' . urut_meja('pbl_tables')));
    }

    /**
     * Tambah (id null) atau ubah meja. Kode unik / QR tidak berubah saat diedit, jadi QR yang sudah tercetak tetap berlaku.
     * Mengembalikan pesan galat atau null.
     */
    public function simpanMeja(?int $id, string $no, string $area, int $kursi): ?string
    {
        $no   = trim(preg_replace('/\s+/', ' ', $no));
        $area = trim(preg_replace('/\s+/', ' ', $area));
        if ($no === '' || mb_strlen($no) > 10) {
            return 'Nomor meja wajib diisi (maksimal 10 karakter)';
        }
        if (mb_strlen($area) > 30) {
            return 'Nama area maksimal 30 karakter';
        }
        if ($kursi < 1 || $kursi > 50) {
            return 'Jumlah kursi harus 1 sampai 50';
        }
        if ($id !== null && db_val('SELECT 1 FROM pbl_tables WHERE id = ? AND deleted_at IS NULL', [$id]) === null) {
            return 'Meja tidak ditemukan';
        }
        if (db_val('SELECT 1 FROM pbl_tables WHERE lower(table_number) = lower(?) AND deleted_at IS NULL AND id <> ?', [$no, (int) $id]) !== null) {
            return 'Meja ' . $no . ' sudah ada';
        }
        try {
            if ($id === null) {
                db_exec("INSERT INTO pbl_tables (table_number, section, capacity, status) VALUES (?, ?, ?, 'available')", [$no, $area !== '' ? $area : null, $kursi]);
            } else {
                db_exec('UPDATE pbl_tables SET table_number = ?, section = ?, capacity = ? WHERE id = ? AND deleted_at IS NULL', [$no, $area !== '' ? $area : null, $kursi, $id]);
            }
        } catch (PDOException $ex) {
            error_log('[simpanMeja] ' . $ex->getMessage());
            return 'Gagal menyimpan meja';
        }
        return null;
    }

    /** Arsipkan meja (tidak dibuang: riwayat pesanan tetap utuh). Ditolak bila masih ada pesanan berjalan. */
    public function arsipkanMeja(int $id): ?string
    {
        $t = db_one('SELECT table_number FROM pbl_tables WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($t === null) {
            return 'Meja tidak ditemukan';
        }
        if (db_val("SELECT 1 FROM pbl_orders WHERE table_id = ? AND status_order NOT IN ('completed', 'cancelled') LIMIT 1", [$id]) !== null) {
            return 'Meja ' . $t['table_number'] . ' masih punya pesanan yang berjalan. Selesaikan dulu sebelum dihapus.';
        }
        db_exec("UPDATE pbl_tables SET deleted_at = CURRENT_TIMESTAMP, status = 'available' WHERE id = ? AND deleted_at IS NULL", [$id]);
        return null;
    }

    /** Pulihkan meja dari arsip dengan kode QR yang sama. */
    public function pulihkanMeja(int $id): ?string
    {
        $t = db_one('SELECT table_number FROM pbl_tables WHERE id = ? AND deleted_at IS NOT NULL', [$id]);
        if ($t === null) {
            return 'Meja di arsip tidak ditemukan';
        }
        if (db_val('SELECT 1 FROM pbl_tables WHERE lower(table_number) = lower(?) AND deleted_at IS NULL', [$t['table_number']]) !== null) {
            return 'Tidak bisa dipulihkan: nomor meja ' . $t['table_number'] . ' sekarang dipakai meja lain';
        }
        db_exec("UPDATE pbl_tables SET deleted_at = NULL, status = 'available' WHERE id = ?", [$id]);
        return null;
    }

    /** Meja di arsip: [id, judul, info, dihapus] (siap untuk templates/arsip). */
    public function arsipMeja(): array
    {
        return array_map(fn($t) => [
            'id' => (int) $t['id'], 'judul' => 'Meja ' . $t['table_number'],
            'info' => trim(($t['section'] ?? '') . ' · ' . (int) $t['capacity'] . ' kursi', ' ·'), 'dihapus' => (string) $t['deleted_at'],
        ], db_all('SELECT id, table_number, section, capacity, deleted_at FROM pbl_tables WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC, id DESC'));
    }

    /** Denah meja per area untuk halaman Status Meja. */
    public function meja(): array
    {
        $tables = db_all('SELECT id, table_number, section, capacity, status FROM pbl_tables WHERE deleted_at IS NULL ORDER BY ' . urut_meja('pbl_tables'));

        $per = [];                                               // table_id => agregat pesanan aktif
        foreach (db_all(
            "SELECT o.table_id, o.total_price, o.payment_status, o.created_at,
                    COUNT(i.id) FILTER (WHERE i.item_status <> 'cancelled') AS n_all,
                    COUNT(i.id) FILTER (WHERE i.item_status = 'new')        AS n_new,
                    COUNT(i.id) FILTER (WHERE i.item_status = 'cooking')    AS n_cook,
                    COUNT(i.id) FILTER (WHERE i.item_status = 'served')     AS n_served,
                    COALESCE((SELECT SUM(p.amount_paid - p.change_amount) FROM pbl_payments p
                               WHERE p.order_id = o.id AND p.payment_status = 'paid'), 0) AS dibayar
               FROM pbl_orders o
               LEFT JOIN pbl_order_items i ON i.order_id = o.id
              WHERE o.table_id IS NOT NULL AND o.status_order NOT IN ('completed', 'cancelled')
              GROUP BY o.id"
        ) as $o) {
            $a = &$per[(int) $o['table_id']];
            $a ??= ['total' => 0, 'dibayar' => 0, 'all' => 0, 'new' => 0, 'cook' => 0, 'served' => 0, 'sejak' => $o['created_at'], 'partial' => false, 'lunas' => true];
            $a['total']   += (int) $o['total_price'];
            $a['dibayar'] += (int) $o['dibayar'];
            $a['all']     += (int) $o['n_all'];
            $a['new']     += (int) $o['n_new'];
            $a['cook']    += (int) $o['n_cook'];
            $a['served']  += (int) $o['n_served'];
            $a['sejak']    = min($a['sejak'], $o['created_at']);
            $a['partial']  = $a['partial'] || $o['payment_status'] === 'partial';
            $a['lunas']    = $a['lunas'] && $o['payment_status'] === 'paid';
            unset($a);
        }

        $call = [];
        foreach (db_all("SELECT table_id, MIN(created_at) AS t FROM pbl_table_calls WHERE status = 'open' GROUP BY table_id") as $c) {
            $call[(int) $c['table_id']] = $c['t'];
        }

        $areas = [];
        foreach ($tables as $t) {
            $id = (int) $t['id'];
            $sec = (string) ($t['section'] ?: 'Area Lain');
            $areas[$sec][] = $this->kartuMeja($t, $per[$id] ?? null, $call[$id] ?? null);
        }
        $out = [];
        foreach ($areas as $judul => $list) {
            $out[] = ['judul' => $judul, 'jumlah' => count($list) . ' Meja', 'ket' => '', 'meja' => $list];
        }
        return $out;
    }

    private function kartuMeja(array $t, ?array $a, ?string $panggil): array
    {
        $no  = (string) $t['table_number'];
        $kursi = (int) $t['capacity'] . ' Kursi';
        $base = ['no' => $no, 'ikon' => 'group'];

        if ($panggil !== null) {
            return $base + ['pill' => 'BANTUAN', 'warna' => 'red', 'action' => true,
                'info' => 'Memanggil pelayan • ' . intdiv(detik_sejak($panggil), 60) . ' mnt', 'linkcta' => 'Tanggapi panggilan meja',
                'amount' => $a ? rp($a['total']) : ''];
        }
        if ($a === null) {
            if (in_array($t['status'], ['occupied', 'eating', 'delayed', 'ready_to_serve', 'needs_help'], true)) {
                return $base + ['pill' => 'TERISI', 'warna' => 'pink', 'info' => $kursi, 'foot' => 'Belum ada pesanan'];
            }
            return $base + ['pill' => 'KOSONG', 'warna' => 'amber', 'idle' => true, 'info' => $kursi,
                'foot' => 'Siap Dibuka', 'footc' => 'ok', 'fi' => 'verified'];
        }

        $mnt  = intdiv(detik_sejak($a['sejak']), 60);
        $info = $a['all'] . ' Item • ' . $mnt . ' mnt';
        $tot  = rp($a['total']);

        if ($a['lunas'] && $a['served'] >= $a['all']) {
            return $base + ['pill' => 'LUNAS', 'warna' => 'grey', 'idle' => true, 'info' => $info, 'amount' => $tot, 'cta' => 'Siap Bersihkan Meja'];
        }
        if ($a['partial'] || ($a['dibayar'] > 0 && $a['dibayar'] < $a['total'])) {
            $pr = $a['total'] > 0 ? (int) round($a['dibayar'] / $a['total'] * 100) : 0;
            return $base + ['pill' => 'SPLIT BILL', 'warna' => 'pink', 'action' => true, 'info' => $info,
                'prog' => $pr, 'proglabel' => rp($a['dibayar']) . ' dibayar', 'amount' => $tot, 'progred' => true];
        }
        if ($a['new'] > 0 && $a['cook'] === 0 && $a['served'] === 0) {
            return $base + ['pill' => 'ORDER BARU', 'warna' => 'grey', 'info' => $info,
                'foot' => $a['new'] . ' Item Belum ACC Dapur', 'footc' => 'red', 'amount' => $tot];
        }
        if ($a['new'] + $a['cook'] > 0) {
            $selesai = $a['all'] - $a['new'] - $a['cook'];
            return $base + ['pill' => 'COOKING', 'warna' => 'pink', 'info' => $info,
                'prog' => $a['all'] > 0 ? (int) round($selesai / $a['all'] * 100) : 0, 'proglabel' => 'Progres: ' . $selesai . '/' . $a['all'] . ' Menu'];
        }
        if (!$a['lunas']) {
            return $base + ['pill' => 'BAYAR', 'warna' => 'red', 'info' => $info, 'foot' => 'Menunggu pembayaran',
                'footc' => 'red', 'amount' => $tot, 'big' => true];
        }
        return $base + ['pill' => 'MAKAN', 'warna' => 'pink', 'info' => $info, 'amount' => $tot];
    }

    public function stasiun(): array
    {
        return ['kitchen' => ['Dapur Utama', 'flame'], 'bar' => ['Bar & Minuman', 'cup']];
    }

    /**
     * Tiket KDS. state: timeout | process | new.
     * Item: [qty, nama, keterangan (opsi • catatan), stasiun, sudah siap?, sedang dimasak?]
     */
    public function tiket(): array
    {
        $orders = db_all(
            "SELECT o.id, o.created_at, t.table_number, u.full_name AS server
               FROM pbl_orders o
               LEFT JOIN pbl_tables t ON t.id = o.table_id
               LEFT JOIN pbl_users u  ON u.id = o.waiter_id
              WHERE o.status_order <> 'cancelled'
                AND EXISTS (SELECT 1 FROM pbl_order_items i WHERE i.order_id = o.id AND i.item_status IN ('new', 'cooking', 'ready'))
              ORDER BY o.created_at"
        );
        if (!$orders) {
            return [];
        }
        $ids = array_map(fn($o) => (int) $o['id'], $orders);
        $items = [];
        foreach (db_all(
            "SELECT i.order_id, i.quantity, MAX(m.name) AS menu_name, i.notes, i.station, i.item_status,
                    string_agg(oo.option_name, ' • ' ORDER BY oo.id) AS opts
               FROM pbl_order_items i
               LEFT JOIN pbl_menu m ON m.id = i.menu_id
               LEFT JOIN pbl_order_item_options oo ON oo.order_item_id = i.id
              WHERE i.order_id IN (" . db_in($ids) . ") AND i.item_status IN ('new', 'cooking', 'ready')
              GROUP BY i.id ORDER BY i.id",
            $ids
        ) as $it) {
            $ket = implode(' • ', array_filter([(string) $it['opts'], trim((string) $it['notes'])]));
            $items[(int) $it['order_id']][] = [
                (int) $it['quantity'], (string) $it['menu_name'], $ket, (string) $it['station'],
                $it['item_status'] === 'ready', $it['item_status'] === 'cooking',
            ];
        }

        $out = [];
        foreach ($orders as $o) {
            $rows   = $items[(int) $o['id']] ?? [];
            $detik  = detik_sejak($o['created_at']);
            $belum  = count(array_filter($rows, fn($r) => !$r[4]));
            $timeout = $belum > 0 && $detik >= Dapur_model::BATAS_TERLAMBAT;
            $proses  = (bool) array_filter($rows, fn($r) => $r[5]);
            $state   = $timeout ? 'timeout' : ($proses ? 'process' : 'new');
            $t = [
                'meja' => (string) ($o['table_number'] ?? '-'), 'state' => $state,
                'label' => ['timeout' => 'TIME OUT', 'process' => 'ON PROCESS', 'new' => 'NEW'][$state],
                'server' => (string) ($o['server'] ?: '—'), 'ago' => intdiv($detik, 60) . ' Mnt lalu', 'items' => $rows,
            ];
            if ($timeout) {
                $t['sla'] = true;
            }
            $out[] = $t;
        }
        return $out;
    }

    public function antri(): int
    {
        return count($this->tiket());
    }

    /** Stok menu. Menu tanpa pelacakan stok (stock_qty NULL) ditampilkan 99. */
    public function stok(): array
    {
        return array_map(fn($r) => [
            'id' => (int) $r['id'], 'nama' => (string) $r['name'], 'harga' => (int) $r['price'], 'foto' => (string) ($r['image'] ?? ''),
            'stok' => $r['stock_qty'] === null ? 99 : (int) $r['stock_qty'], 'kategori' => (string) $r['kategori'],
            'tampil' => (bool) $r['is_available'],
        ], db_all(
            'SELECT m.id, m.name, m.price, m.image, m.stock_qty, m.is_available, c.name AS kategori
               FROM pbl_menu m JOIN pbl_categories c ON c.id = m.category_id WHERE m.deleted_at IS NULL ORDER BY m.sort_order, m.id'
        ));
    }

    /** Transaksi lunas hari ini. */
    public function transaksi(): array
    {
        $nama = ['qris' => label_metode('qris'), 'card' => label_metode('card'), 'cash' => label_metode('cash')];
        return array_map(fn($r) => [
            'ref' => '#' . $r['order_code'], 'meja' => (string) ($r['table_number'] ?? '-'),
            'metode' => $nama[$r['payment_method']] ?? $r['payment_method'],
            'total' => (int) $r['amount'], 'jam' => date('H:i', (int) strtotime($r['paid_at'])),
        ], db_all(
            "SELECT o.order_code, t.table_number, p.payment_method, (p.amount_paid - p.change_amount) AS amount, p.paid_at
               FROM pbl_payments p
               JOIN pbl_orders o ON o.id = p.order_id
               LEFT JOIN pbl_tables t ON t.id = o.table_id
              WHERE p.payment_status = 'paid' AND p.paid_at >= CURRENT_DATE
              ORDER BY p.paid_at DESC LIMIT 100"
        ));
    }

    public function perJam(): array
    {
        $jam = [];
        for ($h = 7; $h <= 14; $h++) {
            $jam[sprintf('%02d', $h)] = 0;
        }
        foreach ($this->transaksi() as $t) {
            $k = substr($t['jam'], 0, 2);
            if (isset($jam[$k])) {
                $jam[$k] += $t['total'];
            }
        }
        return $jam;
    }

    /** 5 menu terlaris 30 hari terakhir: [[nama, jumlah porsi]] */
    public function terlaris(): array
    {
        return array_map(fn($r) => [(string) $r['menu_name'], (int) $r['q']], db_all(
            "SELECT m.name AS menu_name, SUM(i.quantity) AS q
               FROM pbl_order_items i JOIN pbl_orders o ON o.id = i.order_id
               JOIN pbl_menu m ON m.id = i.menu_id
              WHERE o.status_order <> 'cancelled' AND i.item_status <> 'cancelled' AND o.created_at >= CURRENT_DATE - INTERVAL '30 days'
              GROUP BY m.name ORDER BY q DESC, m.name LIMIT 5"
        ));
    }

    /** Nama semua kategori menu (urut tampil). */
    public function kategori(): array
    {
        return array_map('strval', array_column(db_all('SELECT name FROM pbl_categories ORDER BY sort_order, id'), 'name'));
    }

    /** Data menu lengkap (termasuk HPP dari pbl_menu.cost_price). $id diisi -> hanya satu menu. */
    public function dataMenu(?int $id = null): array
    {
        return array_map(fn($r) => [
            'id' => (int) $r['id'], 'nama' => (string) $r['name'], 'kategori' => (string) $r['kategori'],
            'harga' => (int) $r['price'], 'cost' => (int) $r['cost_price'], 'stok' => $r['stock_qty'] === null ? 99 : (int) $r['stock_qty'],
            'foto' => (string) ($r['image'] ?? ''),
        ], db_all(
            'SELECT m.id, m.name, m.price, m.cost_price, m.stock_qty, m.image, c.name AS kategori
               FROM pbl_menu m JOIN pbl_categories c ON c.id = m.category_id
              WHERE m.deleted_at IS NULL'
            . ($id !== null ? ' AND m.id = ?' : '') . ' ORDER BY m.sort_order, m.id',
            $id !== null ? [$id] : []
        ));
    }

    /**
     * Tambah menu baru ($id null) atau ubah menu ($id terisi) di pbl_menu.
     * Mengembalikan [baris menu, null] bila berhasil, atau [null, pesan galat].
     */
    public function simpanMenu(?int $id, array $in): array
    {
        $nama  = trim((string) ($in['nama'] ?? ''));
        $kat   = (string) ($in['kategori'] ?? '');
        $harga = (int) ($in['harga'] ?? 0);
        $cost  = (int) ($in['cost'] ?? 0);
        $stok  = (int) ($in['stok'] ?? 0);

        if ($nama === '' || mb_strlen($nama) > 60) {
            return [null, 'Nama menu wajib diisi (maksimal 60 karakter)'];
        }
        if ($harga < 1 || $harga > 10000000) {
            return [null, 'Harga harus antara Rp 1 dan Rp 10.000.000'];
        }
        if ($cost < 0 || $cost > 10000000) {
            return [null, 'Food cost tidak valid'];
        }
        if ($stok < 0 || $stok > 9999) {
            return [null, 'Stok harus antara 0 dan 9999 porsi'];
        }
        $catId = db_val('SELECT id FROM pbl_categories WHERE name = ?', [$kat]);
        if ($catId === null) {
            return [null, 'Kategori tidak ditemukan'];
        }
        if (db_val('SELECT 1 FROM pbl_menu WHERE lower(name) = lower(?) AND id <> ? AND deleted_at IS NULL', [$nama, $id ?? 0]) !== null) {
            return [null, 'Sudah ada menu dengan nama "' . $nama . '"'];
        }

        if ($id !== null) {
            $lama = db_one('SELECT stock_qty FROM pbl_menu WHERE id = ? AND deleted_at IS NULL', [$id]);
            if ($lama === null) {
                return [null, 'Menu tidak ditemukan'];
            }
            /* stock_qty NULL = stok tidak dilacak (tampil 99): bila tetap 99, jangan diubah jadi angka */
            $qty = ($lama['stock_qty'] === null && $stok === 99) ? null : $stok;
            db_exec(
                'UPDATE pbl_menu SET category_id = ?, name = ?, price = ?, cost_price = ?, stock_qty = ? WHERE id = ?',
                [(int) $catId, $nama, $harga, $cost, $qty, $id]
            );
            require_once __DIR__ . '/Stok_model.php';
            Stok_model::catat($id, $lama['stock_qty'] === null ? Stok_model::TAK_TERLACAK : (int) $lama['stock_qty'], $qty ?? Stok_model::TAK_TERLACAK, 'admin', 'edit_menu');
        } else {
            $id = (int) db_val(
                'INSERT INTO pbl_menu (category_id, name, price, cost_price, stock_qty, is_available, sort_order)
                 VALUES (?, ?, ?, ?, ?, TRUE, COALESCE((SELECT MAX(sort_order) FROM pbl_menu), 0) + 1)
                 RETURNING id',
                [(int) $catId, $nama, $harga, $cost, $stok]
            );
            require_once __DIR__ . '/Stok_model.php';
            Stok_model::catat($id, null, $stok, 'admin', 'menu_baru');
        }
        return [$this->dataMenu($id)[0] ?? null, null];
    }


    /**
     * Foto menu (tampil di halaman customer: pilih menu, detail, keranjang).
     * $f = entri $_FILES (atau null), $hapus = true -> lepas foto. Foto baru disimpan di database (MediaStore, tabel
     * pbl_menu_images) sebagai menu-{id}-{acak}.jpg, karena disk Vercel hanya-baca. Nama selalu baru supaya cache
     * browser/CDN tidak memakai foto lama. Foto bawaan (file statis di public/assets/img) tidak pernah dihapus.
     * Mengembalikan [nama file ('' bila dilepas), null] atau [null, pesan galat].
     */
    public function simpanFoto(int $id, ?array $f, bool $hapus): array
    {
        $lama = db_one('SELECT image FROM pbl_menu WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($lama === null) {
            return [null, 'Menu tidak ditemukan'];
        }
        $hapusLama = function () use ($lama): void {
            $n = (string) ($lama['image'] ?? '');
            if (preg_match('/^menu-[A-Za-z0-9_-]+\.(jpg|png|webp)$/', $n)) {
                MediaStore::hapus($n);               // hanya baris di database; file statis bawaan tidak tersentuh
            }
        };

        if ($hapus) {
            db_exec('UPDATE pbl_menu SET image = NULL WHERE id = ?', [$id]);
            $hapusLama();
            return ['', null];
        }

        $err = (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK) {
            return [null, match ($err) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran foto melebihi batas server (maksimal 4 MB)',
                UPLOAD_ERR_NO_FILE => 'Pilih foto terlebih dulu',
                default => 'Foto gagal diunggah (kode ' . $err . ')',
            }];
        }
        $tmp = (string) $f['tmp_name'];
        if (!is_uploaded_file($tmp) || (int) $f['size'] > 4 * 1024 * 1024) {   // batas body request Vercel = 4,5 MB
            return [null, 'Foto tidak valid atau lebih dari 4 MB'];
        }
        $info = @getimagesize($tmp);                       // isi file yang dicek, bukan nama/ekstensi dari browser
        $tipe = $info[2] ?? null;
        $ok = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
        if ($info === false || !isset($ok[$tipe])) {
            return [null, 'Format foto harus JPG, PNG, atau WebP'];
        }

        $kode  = bin2hex(random_bytes(4));
        $nama  = 'menu-' . $id . '-' . $kode . '.' . $ok[$tipe];
        $biner = null;

        /* Bila GD tersedia: perkecil ke JPEG. (Runtime Vercel tidak menyertakan GD; di sana foto sudah diperkecil
           oleh browser sebelum diunggah — lihat perkecil() di public/js/pages/admin.js — jadi disimpan apa adanya.) */
        if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
            $src = @imagecreatefromstring((string) file_get_contents($tmp));
            if ($src !== false) {
                $w = imagesx($src);
                $h = imagesy($src);
                $maks = 1000;                              // sisi terpanjang; cukup tajam untuk kartu menu & detail
                $r = min(1, $maks / max($w, $h));
                $nw = max(1, (int) round($w * $r));
                $nh = max(1, (int) round($h * $r));
                $dst = imagecreatetruecolor($nw, $nh);
                imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));   // PNG transparan -> latar putih
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
                ob_start();
                $selesai = imagejpeg($dst, null, 85);
                $hasil = (string) ob_get_clean();
                imagedestroy($src);
                imagedestroy($dst);
                if ($selesai && $hasil !== '') {
                    $biner = $hasil;
                    $nama  = 'menu-' . $id . '-' . $kode . '.jpg';
                }
            }
        }
        if ($biner === null) {
            $biner = (string) file_get_contents($tmp);
        }
        if ($biner === '') {
            return [null, 'Foto gagal dibaca di server'];
        }

        MediaStore::simpan($nama, $biner);
        db_exec('UPDATE pbl_menu SET image = ? WHERE id = ?', [$nama, $id]);
        $hapusLama();
        return [$nama, null];
    }

    /**
     * "Hapus" menu = ARSIPKAN. Baris tidak dibuang: hanya diberi deleted_at dan disembunyikan,
     * sehingga riwayat pesanan/stok tetap utuh dan menu masih bisa dilihat & dipulihkan di Arsip.
     */
    public function hapusMenu(int $id): ?string
    {
        $n = db_exec('UPDATE pbl_menu SET deleted_at = CURRENT_TIMESTAMP, is_available = FALSE WHERE id = ? AND deleted_at IS NULL', [$id]);
        return $n > 0 ? null : 'Menu tidak ditemukan';
    }

    /** Pulihkan menu dari arsip. Menu kembali ke daftar tetapi tetap DISEMBUNYIKAN dari pelanggan sampai ditampilkan lagi. */
    public function pulihkanMenu(int $id): ?string
    {
        $m = db_one('SELECT id, name FROM pbl_menu WHERE id = ? AND deleted_at IS NOT NULL', [$id]);
        if ($m === null) {
            return 'Menu di arsip tidak ditemukan';
        }
        if (db_val('SELECT 1 FROM pbl_menu WHERE lower(name) = lower(?) AND deleted_at IS NULL', [$m['name']]) !== null) {
            return 'Sudah ada menu aktif bernama "' . $m['name'] . '". Ubah nama menu itu dulu sebelum memulihkan.';
        }
        db_exec('UPDATE pbl_menu SET deleted_at = NULL WHERE id = ?', [$id]);
        return null;
    }

    /** Daftar menu di arsip: [id, nama, kategori, harga, dihapus]. */
    public function arsipMenu(): array
    {
        return array_map(fn($r) => [
            'id' => (int) $r['id'], 'nama' => (string) $r['name'], 'kategori' => (string) $r['kategori'],
            'harga' => (int) $r['price'], 'dihapus' => (string) $r['deleted_at'],
        ], db_all(
            'SELECT m.id, m.name, m.price, m.deleted_at, c.name AS kategori
               FROM pbl_menu m JOIN pbl_categories c ON c.id = m.category_id
              WHERE m.deleted_at IS NOT NULL ORDER BY m.deleted_at DESC, m.id DESC'
        ));
    }

    /** Analisis penjualan: hari ini / 7 hari terakhir / bulan ini. */
    public function penjualan(): array
    {
        $now   = new DateTimeImmutable('today');
        $besok = $now->modify('+1 day');
        $S = fn(DateTimeInterface $d) => Sales_model::ts($d);

        $awalBulan  = $now->modify('first day of this month');
        $bulanDepan = $awalBulan->modify('+1 month');
        $bulanLalu  = $awalBulan->modify('-1 month');

        $okup = [(int) db_val("SELECT COUNT(*) FROM pbl_tables WHERE status <> 'available' AND deleted_at IS NULL"), (int) db_val('SELECT COUNT(*) FROM pbl_tables WHERE deleted_at IS NULL')];

        $periode = [
            'hari'   => ['Hari Ini', $now, $besok, $now->modify('-1 day'), $now, 'kemarin', 'Target Harian', TARGET_HARIAN],
            'minggu' => ['7 Hari Terakhir', $now->modify('-6 days'), $besok, $now->modify('-13 days'), $now->modify('-6 days'), '7 hari sebelumnya', 'Target 7 Hari', TARGET_MINGGUAN],
            'bulan'  => ['Bulan Ini', $awalBulan, $bulanDepan, $bulanLalu, $awalBulan, 'bulan lalu', 'Target Bulanan', TARGET_BULANAN],
        ];

        $out = [];
        foreach ($periode as $k => [$label, $a, $b, $pa, $pb, $bl, $tl, $target]) {
            [$omzet, $trx] = $this->sales->ringkas($S($a), $S($b));
            [$banding]     = $this->sales->ringkas($S($pa), $S($pb));
            $out[$k] = [
                'label' => $label, 'omzet' => $omzet, 'banding' => $banding, 'bandingLabel' => $bl,
                'targetLabel' => $tl, 'target' => $target, 'trx' => $trx, 'okupansi' => $okup,
                'kanal' => $this->sales->kanal($S($a), $S($b)),
                'bars' => $this->bars($k, $a, $b),
                'kategori' => $this->sales->kategori($S($a), $S($b)),
            ];
        }
        return $out;
    }

    /** Batang grafik: [label, rupiah, tag] */
    private function bars(string $k, DateTimeImmutable $a, DateTimeImmutable $b): array
    {
        $S = fn(DateTimeInterface $d) => Sales_model::ts($d);
        $bars = [];
        if ($k === 'hari') {
            $jam = $this->sales->perJam($S($a), $S($b));
            $max = max([1] + $jam);
            for ($h = 10; $h <= 21; $h++) {
                $v = $jam[$h] ?? 0;
                $ramai = $v > 0 && $v >= 0.6 * $max;
                $tag = $ramai ? ($h >= 11 && $h <= 14 ? 'LUNCH RUSH' : ($h >= 17 ? 'DINNER RUSH' : '')) : '';
                $bars[] = [sprintf('%02d:00', $h), $v, $tag];
            }
        } elseif ($k === 'minggu') {
            $hari = $this->sales->perHari($S($a), $S($b));
            $nama = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
            for ($d = $a; $d < $b; $d = $d->modify('+1 day')) {
                $n = $nama[(int) $d->format('w')];
                $bars[] = [$n, $hari[$d->format('Y-m-d')] ?? 0, in_array($n, ['Jum', 'Sab'], true) ? 'AKHIR PEKAN' : ''];
            }
        } else {
            $minggu = [1 => 0, 2 => 0, 3 => 0, 4 => 0];
            foreach ($this->sales->perHari($S($a), $S($b)) as $tgl => $v) {
                $minggu[min(4, intdiv((int) substr($tgl, 8, 2) - 1, 7) + 1)] += $v;
            }
            foreach ($minggu as $i => $v) {
                $bars[] = ['Mgg ' . $i, $v, ''];
            }
        }
        return $bars;
    }

    /** Tagihan menunggu pembayaran. */
    public function menunggu(): array
    {
        $nama = ['qris' => label_metode('qris'), 'card' => label_metode('card'), 'cash' => label_metode('cash')];
        return array_map(function ($r) use ($nama) {
            $sebagian = $r['payment_status'] === 'partial';
            return [
                'ref' => '#' . $r['order_code'], 'meja' => (string) ($r['table_number'] ?? '-'), 'total' => (int) $r['total_price'],
                'metode' => $sebagian ? 'Split Bill' : ($nama[$r['metode']] ?? 'Tunai'),
                'ket' => $sebagian ? 'Sebagian sudah dibayar' : ($r['metode'] === 'cash' ? 'Menunggu di kasir' : 'Menunggu konfirmasi'),
            ];
        }, db_all(
            "SELECT o.order_code, o.total_price, o.payment_status, t.table_number,
                    (SELECT p.payment_method FROM pbl_payments p WHERE p.order_id = o.id ORDER BY p.id DESC LIMIT 1) AS metode
               FROM pbl_orders o LEFT JOIN pbl_tables t ON t.id = o.table_id
              WHERE o.payment_status IN ('unpaid', 'partial') AND o.status_order <> 'cancelled'
              ORDER BY o.created_at DESC LIMIT 50"
        ));
    }
}