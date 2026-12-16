<?php

declare(strict_types=1);

class Cart_model
{
    private Menu_model $menu;

    public function __construct()
    {
        require_once __DIR__ . '/Menu_model.php';
        require_once __DIR__ . '/Stok_model.php';
        require_once __DIR__ . '/Voucher_model.php';
        require_once __DIR__ . '/Loyalty_model.php';
        $this->menu = new Menu_model();
        $this->seedDemo();
    }

    public function seedDemo(): void
    {
        /* Buang keranjang berformat lama (bukan array) bila ada */
        foreach ($_SESSION['cart'] ?? [] as $l) {
            if (!is_array($l)) {
                unset($_SESSION['cart'], $_SESSION['opt']);
                break;
            }
        }
    }

    private function validId(string $lid): bool
    {
        return (bool) preg_match('/^L\d+$/', $lid);
    }

    public function qty(int $mid): int
    {
        $n = 0;
        foreach ($_SESSION['cart'] ?? [] as $l) {
            if ((int) $l['mid'] === $mid) {
                $n++;
            }
        }
        return $n;
    }

    private function build(int $mid, int $r, array $a, string $note): ?array
    {
        if ($this->menu->find($mid) === null) {
            return null;
        }
        $o = $this->menu->options($mid);
        if (!isset($o['req']['items'][$r])) {
            return null;
        }
        $label  = [$o['req']['items'][$r][0]];
        $extra  = (int) $o['req']['items'][$r][2];
        $picked = [];
        foreach (array_unique($a) as $i) {
            if (isset($o['add'][$i])) {
                $label[] = $o['add'][$i][0] . ' (+' . intdiv((int) $o['add'][$i][2], 1000) . 'k)';
                $extra  += (int) $o['add'][$i][2];
                $picked[] = (int) $i;
            }
        }
        return [
            'mid' => $mid,
            'r' => $r,
            'a' => $picked,
            'extra' => $extra,
            'label' => implode(' • ', $label),
            'note'  => mb_substr(trim(strip_tags($note)), 0, 100),
        ];
    }

    public function add(int $mid, int $r, array $a, string $note): ?string
    {
        $row = $this->build($mid, $r, $a, $note);
        if ($row === null || $this->items() >= 99) {
            return null;
        }
        $_SESSION['seq'] = (int) ($_SESSION['seq'] ?? 0) + 1;
        $lid = 'L' . $_SESSION['seq'];
        $_SESSION['cart'][$lid] = $row;
        return $lid;
    }

    public function update(string $lid, int $r, array $a, string $note): bool
    {
        if (!$this->validId($lid) || !isset($_SESSION['cart'][$lid])) {
            return false;
        }
        $row = $this->build((int) $_SESSION['cart'][$lid]['mid'], $r, $a, $note);
        if ($row === null) {
            return false;
        }
        $_SESSION['cart'][$lid] = $row;
        return true;
    }

    public function remove(string $lid): bool
    {
        if (!$this->validId($lid) || !isset($_SESSION['cart'][$lid])) {
            return false;
        }
        unset($_SESSION['cart'][$lid]);
        return true;
    }

    public function removeLast(int $mid): void
    {
        $cart = $_SESSION['cart'] ?? [];
        foreach (array_reverse(array_keys($cart)) as $lid) {
            if ((int) $cart[$lid]['mid'] === $mid) {
                unset($_SESSION['cart'][$lid]);
                return;
            }
        }
    }

    public function items(): int
    {
        return count($_SESSION['cart'] ?? []);
    }

    public function line(string $lid): ?array
    {
        foreach ($this->lines() as $l) {
            if ($l['lid'] === $lid) {
                return $l;
            }
        }
        return null;
    }

    public function lines(): array
    {
        $rows = [];
        $nth  = [];
        foreach ($_SESSION['cart'] ?? [] as $lid => $c) {
            $m = $this->menu->find((int) $c['mid']);
            if ($m === null) {
                continue;
            }
            $mid = (int) $m['id'];
            $nth[$mid] = ($nth[$mid] ?? 0) + 1;
            $unit = (int) $m['harga'] + (int) $c['extra'];
            $rows[] = [
                'lid' => (string) $lid,
                'm' => $m,
                'mid' => $mid,
                'no' => $nth[$mid],
                'qty' => 1,
                'unit' => $unit,
                'sum' => $unit,
                'label' => $c['label'] ?: (string) $m['opsi'],
                'note' => $c['note'],
                'r' => (int) $c['r'],
                'a' => $c['a'],
            ];
        }
        return $rows;
    }

    public function summary(?array $lines = null): array
    {
        $items = 0;
        $subtotal = 0;
        foreach ($lines ?? $this->lines() as $l) {
            $items += $l['qty'];
            $subtotal += $l['sum'];
        }

        /* Voucher (bila ada) divalidasi ulang tiap kali: isi keranjang / masa berlaku / kuota bisa berubah */
        $diskon  = 0;
        $voucher = null;
        $gagal   = null;
        $kode    = (string) ($_SESSION['voucher'] ?? '');
        if ($kode !== '' && $subtotal > 0) {
            $r = (new Voucher_model())->cek($kode, $subtotal);
            if ($r['ok']) {
                $diskon  = (int) $r['diskon'];
                $voucher = ['id' => (int) $r['voucher']['id'], 'kode' => (string) $r['voucher']['code'], 'nama' => (string) $r['voucher']['name']];
            } else {
                $gagal = (string) $r['error'];
            }
        }

        $pajak = (int) round(($subtotal - $diskon) * PAJAK_SERVIS);   // PB1 dihitung setelah diskon (sama dengan kasir)
        $total = bulatkan($subtotal - $diskon + $pajak);              // total akhir selalu kelipatan PEMBULATAN
        return [
            'items' => $items,
            'subtotal' => $subtotal,
            'diskon' => $diskon,
            'voucher' => $voucher,
            'voucher_gagal' => $gagal,
            'pajak' => $pajak,
            'pembulatan' => $total - ($subtotal - $diskon + $pajak),
            'total' => $total
        ];
    }

    /** Pakai kode voucher pada keranjang. Mengembalikan ['ok' => bool, 'error'? , 'voucher'? , 'diskon'?]. */
    public function pasangVoucher(string $kode): array
    {
        $sub = $this->summary()['subtotal'];
        if ($sub <= 0) {
            return ['ok' => false, 'error' => 'Keranjang masih kosong'];
        }
        $r = (new Voucher_model())->cek($kode, $sub);
        if (!$r['ok']) {
            return $r;
        }
        $_SESSION['voucher'] = Voucher_model::normal($kode);
        return ['ok' => true, 'diskon' => $r['diskon'], 'voucher' => $r['voucher']];
    }

    public function lepasVoucher(): void
    {
        unset($_SESSION['voucher']);
    }

    /* ---------- Loyalty card ---------- */

    /** Kartu loyalty yang dipasang customer pada keranjang (ringkasan), atau null. Divalidasi ulang tiap dipanggil. */
    public function loyalty(): ?array
    {
        $id = (int) ($_SESSION['loyalty'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        try {
            $m = new Loyalty_model();
            $c = $m->find($id);
            if ($c === null || !$c['is_active']) {
                unset($_SESSION['loyalty']);
                return null;
            }
            return $m->ringkas($c);
        } catch (Throwable $ex) {
            unset($_SESSION['loyalty']);     // loyalty.sql belum dijalankan
            return null;
        }
    }

    /** Pasang kartu loyalty pada keranjang. Mengembalikan ['ok' => true, 'kartu' => ringkasan] atau ['ok' => false, 'error' => ...]. */
    public function pasangLoyalty(string $kode): array
    {
        $m = new Loyalty_model();
        $c = $m->byCode($kode);
        if ($c === null) {
            return ['ok' => false, 'error' => 'Kode kartu loyalty tidak ditemukan'];
        }
        if (!$c['is_active']) {
            return ['ok' => false, 'error' => 'Kartu loyalty ini sedang tidak aktif'];
        }
        $_SESSION['loyalty'] = (int) $c['id'];
        return ['ok' => true, 'kartu' => $m->ringkas($c)];
    }

    public function lepasLoyalty(): void
    {
        unset($_SESSION['loyalty']);
    }

    /** Nomor pesanan acak huruf+angka (sama dengan pbl_orders.order_code). Dibuat sekali per keranjang. */
    public function ref(): string
    {
        if (empty($_SESSION['ref'])) {
            $_SESSION['ref'] = random_code(8);
        }
        return '#' . $_SESSION['ref'];
    }

    /**
     * Simpan keranjang sebagai pesanan di PostgreSQL (pbl_orders + items + opsi + pembayaran),
     * lalu kosongkan keranjang. Nomor meja & sesi diambil dari sesi customer (QR).
     *
     * CATATAN: QRIS lunas hanya bila gateway (Mutasiku) sudah mengonfirmasi ($terbayar). Tunai dan Kartu Debit
     * SELALU 'pending' sampai kasir/pelayan mengonfirmasi (juga di mode pengembangan). Pesanan Debit otomatis
     * membuat panggilan meja (reason 'card_payment') supaya pelayan/kasir tahu harus ke meja membawa mesin EDC.
     *
     * $tahan = true (halaman "Bayar Tunai"): pesanan langsung tercatat supaya muncul di antrean kasir, tetapi
     * keranjang & kode ref TIDAK dikosongkan. Dengan begitu pelanggan masih bisa mengganti metode pembayaran
     * (pesanan dibatalkan lewat batalkanTunai()). Dapur baru melihat pesanan setelah kasir menandainya lunas.
     *
     * Mengembalikan false bila voucher yang dipakai ternyata sudah tidak berlaku (kuota habis dll.) saat checkout:
     * pesanan TIDAK dibuat, voucher dilepas, dan pesan galat disimpan di $_SESSION['voucher_flash'].
     */
    public function checkout(string $metode, bool $tahan = false, bool $terbayar = false): bool
    {
        $cs    = CustomerSession::current();
        $lines = $this->lines();
        if ($cs === null || !$lines) {
            return true;
        }
        $sum   = $this->summary($lines);
        /* Kode ref harus unik di pbl_orders. Pesanan tunai yang dibatalkan tetap menyimpan barisnya, jadi kode lama
           tidak boleh dipakai lagi (mis. pelanggan ganti metode lalu memilih metode lain): buat kode baru. */
        while (db_one('SELECT 1 FROM pbl_orders WHERE order_code = ?', [substr($this->ref(), 1)]) !== null) {
            unset($_SESSION['ref']);
        }
        $code  = substr($this->ref(), 1);
        /* Hanya QRIS yang boleh langsung lunas (setelah Mutasiku mengonfirmasi). Kartu Debit menunggu konfirmasi pelayan/kasir. */
        $lunas = $terbayar;
        $metodeDb = ['qris' => 'qris', 'kartu' => 'card', 'tunai' => 'cash'][$metode] ?? 'qris';

        $pdo = db();
        $logStok = [];     // riwayat stok ditulis SETELAH commit (di luar transaksi) supaya kegagalannya tak bisa merusak pesanan
        try {
            $pdo->beginTransaction();

            $v = $sum['voucher'];
            if ($v !== null && !(new Voucher_model())->klaim((int) $v['id'])) {
                $pdo->rollBack();                       // kuota keburu habis / voucher dinonaktifkan
                unset($_SESSION['voucher']);
                $_SESSION['voucher_flash'] = 'Voucher ' . $v['kode'] . ' sudah tidak berlaku, jadi dilepas dari pesanan. Periksa total terbaru lalu lanjutkan.';
                return false;
            }

            $orderId = (int) db_val(
                "INSERT INTO pbl_orders (order_code, session_id, table_id, order_type, subtotal, discount, pb1, total_price,
                                         status_order, payment_status, paid_at, voucher_id, voucher_code, voucher_discount)
                 VALUES (?, ?, ?, 'dine_in', ?, ?, ?, ?, 'confirmed', ?, " . ($lunas ? 'CURRENT_TIMESTAMP' : 'NULL') . ', ?, ?, ?)
                 RETURNING id',
                [
                    $code,
                    $cs['id'],
                    $cs['table_id'],
                    $sum['subtotal'],
                    $sum['diskon'],
                    $sum['pajak'],
                    $sum['total'],
                    $lunas ? 'paid' : 'unpaid',
                    $v !== null ? $v['id'] : null,
                    $v !== null ? $v['kode'] : null,
                    $sum['diskon']
                ]
            );

            if (!empty($_SESSION['loyalty'])) {
                (new Loyalty_model())->lekat($orderId, (int) $_SESSION['loyalty']);   // kartu loyalty customer dicatat pada pesanan
            }

            foreach ($lines as $l) {
                $m   = $l['m'];
                $mid = (int) $m['id'];
                $o   = $this->menu->options($mid);

                $itemId = (int) db_val(
                    'INSERT INTO pbl_order_items (order_id, menu_id, quantity, price, notes, station)
                     VALUES (?, ?, 1, ?, ?, ?) RETURNING id',
                    [$orderId, $mid, (int) $m['harga'], $l['note'] !== '' ? $l['note'] : null, $m['station'] ?? 'kitchen']
                );

                $picked = [];
                if (isset($o['req']['items'][$l['r']])) {
                    $picked[] = $o['req']['items'][$l['r']];
                }
                foreach ($l['a'] as $i) {
                    if (isset($o['add'][$i])) {
                        $picked[] = $o['add'][$i];
                    }
                }
                foreach ($picked as $op) {
                    db_exec(
                        'INSERT INTO pbl_order_item_options (order_item_id, option_id, option_name, extra_price) VALUES (?, ?, ?, ?)',
                        [$itemId, $op[3] > 0 ? $op[3] : null, $op[0], (int) $op[2]]
                    );
                }

                $sisa = db_val('UPDATE pbl_menu SET stock_qty = GREATEST(stock_qty - 1, 0) WHERE id = ? AND stock_qty IS NOT NULL RETURNING stock_qty', [$mid]);
                if ($sisa !== null) {
                    $logStok[] = [$mid, (int) $sisa + 1, (int) $sisa];   // dicatat untuk laporan stok keluar, setelah commit
                }
            }

            db_exec(
                'INSERT INTO pbl_payments (order_id, payment_method, payment_category, amount_paid, payment_status, paid_at)
                 VALUES (?, ?, ?, ?, ?, ' . ($lunas ? 'CURRENT_TIMESTAMP' : 'NULL') . ')',
                [$orderId, $metodeDb, kategori_dari_metode($metodeDb), $lunas ? $sum['total'] : 0, $lunas ? 'paid' : 'pending']
            );
            db_exec("UPDATE pbl_tables SET status = 'occupied' WHERE id = ? AND status = 'available'", [$cs['table_id']]);

            if ($metode === 'kartu' && !$lunas) {
                /* Notifikasi ke pelayan & kasir: meja ini memilih Debit, datangi meja membawa mesin EDC */
                db_exec(
                    "INSERT INTO pbl_table_calls (table_id, session_id, order_id, reason) VALUES (?, ?, ?, 'card_payment')",
                    [$cs['table_id'], $cs['id'], $orderId]
                );
            }

            if ($lunas && !empty($_SESSION['loyalty'])) {
                Loyalty_model::stampPesanan($orderId);          // pesanan langsung lunas (mode pengembangan): stamp dicatat sekarang
            }

            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }

        foreach ($logStok as [$mid, $lama, $baru]) {
            Stok_model::catatAman($mid, $lama, $baru, 'pesanan', 'terjual');
        }

        if ($tahan) {
            $_SESSION['order_prev'] = $_SESSION['order'] ?? null;     // dipulihkan bila pesanan tunai dibatalkan
        }
        $_SESSION['order'] = [
            'id' => $orderId,
            'lines' => $lines,
            'sum' => $sum,
            'ref' => '#' . $code,
            'metode' => $metode,
            'jam' => date('H:i')
        ] + ($tahan ? ['menunggu' => true] : []);
        if (!$tahan) {
            $_SESSION['cart'] = [];
            unset($_SESSION['ref'], $_SESSION['pay_until'], $_SESSION['voucher'], $_SESSION['loyalty']);
        }
        return true;
    }

    /**
     * Pesanan tunai ATAU debit yang sedang menunggu pelunasan (dibuat dari halaman Bayar Tunai / Bayar Debit).
     * Jenisnya ada di $hasil['metode'] ('tunai' | 'kartu').
     * Mengembalikan data pesanan sesi, atau null bila tidak ada / sudah dibatalkan.
     */
    public function tunaiMenunggu(): ?array
    {
        $o = $_SESSION['order'] ?? null;
        if (!$o || empty($o['menunggu'])) {
            return null;
        }
        $row = db_one('SELECT status_order FROM pbl_orders WHERE id = ? AND session_id = ?', [(int) $o['id'], CustomerSession::id()]);
        if ($row === null || $row['status_order'] === 'cancelled') {
            unset($_SESSION['order']['menunggu']);
            $this->pulihkanOrderLama();
            return null;
        }
        return $o;
    }

    /* Pelanggan lanjut ke Status (atau kasir sudah menerima uang): keranjang dikosongkan, pesanan resmi berjalan */
    public function selesaikanTunai(): void
    {
        unset($_SESSION['order']['menunggu'], $_SESSION['order_prev']);
        $_SESSION['cart'] = [];
        unset($_SESSION['ref'], $_SESSION['pay_until'], $_SESSION['voucher'], $_SESSION['loyalty']);
    }

    /**
     * Batalkan pesanan tunai yang belum dibayar (pelanggan ganti metode / mengubah pesanan).
     * Stok dikembalikan, pesanan hilang dari antrean kasir, keranjang & kode ref tetap sehingga pelanggan bisa lanjut.
     * Pesanan yang sudah dilunasi kasir TIDAK dibatalkan: pelanggan diarahkan ke Status oleh pemanggil.
     */
    public function batalkanTunai(): bool
    {
        $o = $_SESSION['order'] ?? null;
        if (!$o || empty($o['menunggu'])) {
            return false;
        }
        $oid = (int) $o['id'];
        if (($o['metode'] ?? '') === 'qris') {
            require_once __DIR__ . '/Qris_model.php';
            (new Qris_model())->batalkanQr($oid);
        }
        if (!$this->batalkanPesanan($oid, CustomerSession::id())) {
            return false;
        }

        unset($_SESSION['order']['menunggu']);
        unset($_SESSION['ref']);          // kode pesanan yang dibatalkan tidak dipakai lagi; pesanan berikutnya mendapat kode baru
        $this->pulihkanOrderLama();
        return true;
    }

    /** Batalkan pesanan belum dibayar tanpa bergantung pada sesi browser ($sid null = dipanggil sistem). */
    public function batalkanPesanan(int $oid, ?int $sid): bool
    {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $row = db_one('SELECT payment_status, status_order, table_id, voucher_id FROM pbl_orders WHERE id = ? AND session_id = COALESCE(CAST(? AS INTEGER), session_id) FOR UPDATE', [$oid, $sid]);
            if ($row !== null && $row['payment_status'] === 'unpaid' && $row['status_order'] !== 'cancelled') {
                $kembali = db_all(
                    'UPDATE pbl_menu m SET stock_qty = m.stock_qty + c.n
                       FROM (SELECT menu_id, COUNT(*) AS n FROM pbl_order_items WHERE order_id = ? GROUP BY menu_id) c
                      WHERE m.id = c.menu_id AND m.stock_qty IS NOT NULL
                  RETURNING m.id, m.stock_qty, c.n',
                    [$oid]
                );
                foreach ($kembali as $kb) {
                    Stok_model::catatAman((int) $kb['id'], (int) $kb['stock_qty'] - (int) $kb['n'], (int) $kb['stock_qty'], 'pesanan', 'retur');
                }
                db_exec("UPDATE pbl_order_items SET item_status = 'cancelled' WHERE order_id = ?", [$oid]);
                db_exec("UPDATE pbl_orders SET status_order = 'cancelled' WHERE id = ?", [$oid]);
                db_exec("UPDATE pbl_table_calls SET status = 'cancelled' WHERE order_id = ? AND reason = 'card_payment' AND status = 'open'", [$oid]);   // notif debit ke pelayan/kasir dicabut
                if ($row['voucher_id'] !== null) {
                    Voucher_model::kembalikan((int) $row['voucher_id']);       // kuota voucher dikembalikan
                }
                db_exec(
                    "UPDATE pbl_tables SET status = 'available'
                      WHERE id = ? AND status = 'occupied'
                        AND NOT EXISTS (SELECT 1 FROM pbl_orders x WHERE x.table_id = pbl_tables.id AND x.status_order NOT IN ('completed', 'cancelled'))",
                    [(int) $row['table_id']]
                );
            } elseif ($row !== null && $row['payment_status'] !== 'unpaid') {
                $pdo->rollBack();
                return false;                    // sudah dibayar / dibayar sebagian di kasir: jangan dibatalkan
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
        return true;
    }

    private function pulihkanOrderLama(): void
    {
        if (!empty($_SESSION['order_prev'])) {
            $_SESSION['order'] = $_SESSION['order_prev'];
        } else {
            unset($_SESSION['order']);
        }
        unset($_SESSION['order_prev']);
    }

    public function order(): ?array
    {
        return $_SESSION['order'] ?? null;
    }

    /**
     * Data struk digital, dibaca dari database (angka final dari kasir: diskon, PB1, total) — bukan dari sesi.
     * Hanya untuk pesanan milik sesi meja ini. null bila tidak ditemukan.
     */
    public function struk(int $orderId): ?array
    {
        $o = db_one(
            'SELECT o.order_code, o.created_at, o.paid_at, o.subtotal, o.discount, o.voucher_code, o.voucher_discount, o.pb1, o.total_price, o.payment_status, t.table_number,
                    k.full_name AS kasir
               FROM pbl_orders o
               LEFT JOIN pbl_tables t ON t.id = o.table_id
               LEFT JOIN pbl_users  k ON k.id = o.cashier_id
              WHERE o.id = ? AND o.session_id = ?',
            [$orderId, CustomerSession::id()]
        );
        if ($o === null) {
            return null;
        }

        /* Satu baris database = 1 porsi; porsi identik (menu, opsi, catatan, harga) digabung jadi qty */
        $lines = [];
        foreach (
            db_all(
                "SELECT i.id, MAX(m.name) AS menu_name, i.price, i.notes,
                    COALESCE(SUM(oo.extra_price), 0) AS extra, STRING_AGG(oo.option_name, ', ') AS opsi
               FROM pbl_order_items i
               LEFT JOIN pbl_menu m ON m.id = i.menu_id
               LEFT JOIN pbl_order_item_options oo ON oo.order_item_id = i.id
              WHERE i.order_id = ? AND i.item_status <> 'cancelled'
              GROUP BY i.id ORDER BY i.id",
                [$orderId]
            ) as $r
        ) {
            $unit = (int) $r['price'] + (int) $r['extra'];
            $key  = $r['menu_name'] . '|' . $r['opsi'] . '|' . $r['notes'] . '|' . $unit;
            $lines[$key] ??= [
                'nama' => (string) $r['menu_name'],
                'opsi' => (string) ($r['opsi'] ?? ''),
                'note' => (string) ($r['notes'] ?? ''),
                'unit' => $unit,
                'qty' => 0
            ];
            $lines[$key]['qty']++;
        }

        $label = ['cash' => 'Tunai', 'qris' => 'QRIS', 'card' => 'Kartu Debit'];
        $bayar = [];
        foreach (
            db_all(
                "SELECT payment_method, amount_paid, change_amount FROM pbl_payments
              WHERE order_id = ? AND payment_status = 'paid' ORDER BY id",
                [$orderId]
            ) as $p
        ) {
            $bayar[] = [
                'via' => $label[$p['payment_method']] ?? (string) $p['payment_method'],
                'nominal' => (int) $p['amount_paid'] - (int) $p['change_amount'],
                'diterima' => (int) $p['amount_paid'],
                'kembali' => (int) $p['change_amount']
            ];
        }

        return [
            'kode' => (string) $o['order_code'],
            'kasir' => (string) ($o['kasir'] ?? ''),
            'meja' => (string) ($o['table_number'] ?? '-'),
            'dibuat' => strtotime((string) $o['created_at']),
            'lunasPada' => $o['paid_at'] ? strtotime((string) $o['paid_at']) : null,
            'subtotal' => (int) $o['subtotal'],
            'diskon' => (int) ($o['discount'] ?? 0),
            'voucher' => (string) ($o['voucher_code'] ?? ''),
            'voucherDiskon' => (int) ($o['voucher_discount'] ?? 0),
            'pajak' => (int) $o['pb1'],
            'total' => (int) $o['total_price'],
            'bayar' => (string) $o['payment_status'],
            'lines' => array_values($lines),
            'pembayaran' => $bayar,
        ];
    }

    /**
     * Posisi pesanan di dapur/pelayan, dibaca dari database (bukan tebakan).
     * stage: 1 = diterima/dimasak, 2 = siap diantar, 3 = sudah diantar. 'bayar' = payment_status pesanan.
     */
    public function progress(int $orderId): ?array
    {
        $o = db_one('SELECT payment_status, status_order FROM pbl_orders WHERE id = ? AND session_id = ?', [$orderId, CustomerSession::id()]);
        if ($o === null) {
            return null;
        }
        $c = ['new' => 0, 'cooking' => 0, 'ready' => 0, 'served' => 0];
        $jalan = 0;   // hidangan siap yang sudah dibawa pelayan (sedang diantar)
        foreach (db_all("SELECT item_status, COUNT(*) AS n, COUNT(delivering_at) AS jalan FROM pbl_order_items WHERE order_id = ? AND item_status <> 'cancelled' GROUP BY 1", [$orderId]) as $r) {
            $c[$r['item_status']] = (int) $r['n'];
            if ($r['item_status'] === 'ready') {
                $jalan = (int) $r['jalan'];
            }
        }
        /* 1 dimasak · 2 siap diantar · 3 sedang diantar · 4 selesai */
        $stage = ($c['new'] + $c['cooking'] + $c['ready'] === 0 && $c['served'] > 0) ? 4
            : ($c['ready'] > 0 && $c['new'] + $c['cooking'] === 0 ? ($jalan === $c['ready'] ? 3 : 2) : 1);
        return ['stage' => $stage, 'masak' => $c['cooking'] > 0, 'bayar' => (string) $o['payment_status'], 'batal' => $o['status_order'] === 'cancelled'];
    }
}
