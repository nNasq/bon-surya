<?php
declare(strict_types=1);

require_once __DIR__ . '/Loyalty_model.php';

class Kasir_model
{
    /** Tagihan yang belum lunas (unpaid / partial). */
    public function antrean(): array
    {
        $orders = db_all(
            "SELECT o.id, o.order_code, o.order_type, o.customer_name, o.subtotal, o.discount, o.voucher_code, o.voucher_discount, o.payment_status, t.table_number
               FROM pbl_orders o
               LEFT JOIN pbl_tables t ON t.id = o.table_id
              WHERE o.payment_status IN ('unpaid', 'partial') AND o.status_order <> 'cancelled'
              ORDER BY o.created_at"
        );
        if (!$orders) {
            return [];
        }
        $ids = array_map(fn($o) => (int) $o['id'], $orders);
        $in  = db_in($ids);
        $kartu = (new Loyalty_model())->untukAntrean($ids);      // kartu loyalty yang terpasang pada pesanan

        /* Pesanan yang dipilih pelanggan bayar via Debit dan belum dikonfirmasi: pelayan/kasir harus ke meja membawa EDC */
        $debit = [];
        foreach (db_all(
            "SELECT DISTINCT order_id FROM pbl_payments WHERE order_id IN ($in) AND payment_method = 'card' AND payment_status = 'pending'",
            $ids
        ) as $d) {
            $debit[(int) $d['order_id']] = true;
        }

        $qr = [];
        foreach (db_all("SELECT order_id FROM pbl_payments WHERE order_id IN ($in) AND payment_method = 'qris' AND payment_status = 'pending'", $ids) as $d) {
            $qr[(int) $d['order_id']] = true;
        }

        $bayar = [];
        foreach (db_all(
            "SELECT order_id, COUNT(*) AS n, SUM(amount_paid - change_amount) AS s
               FROM pbl_payments WHERE order_id IN ($in) AND payment_status = 'paid' GROUP BY order_id",
            $ids
        ) as $p) {
            $bayar[(int) $p['order_id']] = [(int) $p['n'], (int) $p['s']];
        }

        $items = [];
        $semuaSiap = [];
        foreach (db_all(
            "SELECT i.order_id, i.quantity, MAX(m.name) AS menu_name, i.price, i.notes, i.item_status,
                    COALESCE(SUM(oo.extra_price), 0) AS extra,
                    string_agg(oo.option_name, ', ' ORDER BY oo.id) AS opts
               FROM pbl_order_items i
               LEFT JOIN pbl_menu m ON m.id = i.menu_id
               LEFT JOIN pbl_order_item_options oo ON oo.order_item_id = i.id
              WHERE i.order_id IN ($in) AND i.item_status <> 'cancelled'
              GROUP BY i.id
              ORDER BY i.id",
            $ids
        ) as $it) {
            $oid  = (int) $it['order_id'];
            $note = implode(' • ', array_filter([(string) $it['opts'], trim((string) $it['notes'])]));
            $items[$oid][] = [(int) $it['quantity'], (string) $it['menu_name'], (int) $it['price'] + (int) $it['extra'], $note];
            $semuaSiap[$oid] = ($semuaSiap[$oid] ?? true) && in_array($it['item_status'], ['ready', 'served'], true);
        }

        $out = [];
        foreach ($orders as $o) {
            $id = (int) $o['id'];
            [$k, $dibayar] = $bayar[$id] ?? [0, 0];
            $sebagian = $o['payment_status'] === 'partial';
            $minta  = isset($debit[$id]) && !$sebagian;                 // menunggu konfirmasi debit di meja
            $status = $sebagian ? 'sebagian' : ($minta ? 'debit' : (isset($qr[$id]) ? 'qris' : (($semuaSiap[$id] ?? false) ? 'siap' : 'masak')));
            $sub = (int) $o['subtotal'];
            $vDisc = min((int) $o['voucher_discount'], $sub);                 // potongan voucher customer (tetap)
            $manual = max(0, (int) $o['discount'] - $vDisc);                   // sisanya = diskon tambahan dari kasir
            $out[] = [
                'id'        => (string) $o['order_code'],
                'meja'      => (string) ($o['table_number'] ?? '-'),
                'tipe'      => $o['order_type'] === 'takeaway' ? 'Bawa pulang' : 'Makan di tempat',
                'pelanggan' => (string) ($o['customer_name'] ?: 'Tamu Meja ' . ($o['table_number'] ?? '-')),
                'status'    => $status,
                'tone'      => ['siap' => 'yellow', 'masak' => 'orange', 'sebagian' => 'red', 'debit' => 'blue', 'qris' => 'orange'][$status],
                'debit'     => $minta,
                'dibayar'   => $dibayar,
                'diskon'    => $sub > 0 ? (int) round($manual / $sub * 100) : 0,       // persen diskon tambahan kasir
                'voucher'   => $vDisc > 0 ? ['kode' => (string) $o['voucher_code'], 'nominal' => $vDisc] : null,
                /* Jumlah pembagi split tidak disimpan di schema; n = perkiraan minimal (pembayar berikutnya) */
                'split'     => $sebagian && $k > 0 ? ['k' => $k, 'n' => $k + 1] : null,
                'items'     => $items[$id] ?? [],
                'loyalty'   => $kartu[$id] ?? null,
            ];
        }
        return $out;
    }

    /** Awal periode shift: shift terbuka milik user yang login, atau awal hari ini. */
    private function sejak(): string
    {
        $buka = db_val(
            'SELECT opened_at FROM pbl_cashier_shifts WHERE cashier_id = ? AND closed_at IS NULL ORDER BY opened_at DESC LIMIT 1',
            [Auth::id()]
        );
        return $buka !== null ? (string) $buka : date('Y-m-d 00:00:00');
    }

    /** Ringkasan kas per metode sejak shift dibuka. */
    public function shift(): array
    {
        $acc = ['Tunai' => 0, 'Debit' => 0, 'Online' => 0];
        $map = [];
        foreach (kategori_bayar() as $via => [, $kat]) {
            $map[$kat] = $via;
        }
        foreach (db_all(
            "SELECT payment_category AS k, SUM(amount_paid - change_amount) AS s
               FROM pbl_payments WHERE payment_status = 'paid' AND paid_at >= ? GROUP BY 1",
            [$this->sejak()]
        ) as $r) {
            $acc[$map[$r['k']] ?? 'Online'] = (int) $r['s'];
        }
        return $acc;
    }

    /** Jumlah pesanan lunas sejak shift dibuka. */
    public function lunas(): int
    {
        return (int) db_val(
            "SELECT COUNT(*) FROM pbl_orders WHERE payment_status = 'paid' AND paid_at >= ?",
            [$this->sejak()]
        );
    }

    /**
     * Catat satu pembayaran (penuh atau satu bagian split) dan simpan diskon bila diubah kasir.
     * Nilai uang SELALU dihitung ulang di server dari subtotal pesanan — angka dari browser tidak dipercaya.
     * $via: Tunai|Debit|Online (kategori pembayaran). $bagian: nominal yang dibayar sekarang (null = seluruh sisa). $diterima: uang tunai diterima.
     * Mengembalikan ['lunas' => bool, 'kembalian' => int] atau string galat.
     */
    public function bayar(string $kode, string $via, int $diskonPct, ?int $bagian, int $diterima): array|string
    {
        $via = ['QRIS' => 'Online', 'Kartu' => 'Debit'][$via] ?? $via;   // nama lama tetap diterima
        $kat = kategori_bayar()[$via] ?? null;
        if ($kat === null) {
            return 'Kategori pembayaran tidak dikenal';
        }
        [$metode, $kategori] = $kat;
        $diskonPct = max(0, min(100, $diskonPct));

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $o = db_one(
                "SELECT id, subtotal, voucher_discount, payment_status, order_served_status, status_order
                   FROM pbl_orders WHERE order_code = ? FOR UPDATE", [$kode]
            );
            if ($o === null || $o['status_order'] === 'cancelled') {
                $pdo->rollBack();
                return 'Pesanan tidak ditemukan';
            }
            if ($o['payment_status'] === 'paid') {
                $pdo->rollBack();
                return 'Pesanan ini sudah lunas';
            }
            $oid = (int) $o['id'];

            $sub   = (int) $o['subtotal'];
            /* Diskon = voucher customer (tetap) + diskon tambahan kasir (persen dari subtotal), tidak melebihi subtotal */
            $disc  = min($sub, (int) $o['voucher_discount'] + (int) round($sub * $diskonPct / 100));
            $pb1   = (int) round(($sub - $disc) * PAJAK_SERVIS);
            $total = bulatkan($sub - $disc + $pb1);

            $sudah = (int) db_val("SELECT COALESCE(SUM(amount_paid - change_amount), 0) FROM pbl_payments WHERE order_id = ? AND payment_status = 'paid'", [$oid]);
            $sisa  = $total - $sudah;
            if ($sisa <= 0) {
                $pdo->rollBack();
                return 'Pesanan ini sudah lunas';
            }
            $nominal = $bagian === null ? $sisa : $bagian;
            if ($nominal <= 0 || $nominal > $sisa) {
                $pdo->rollBack();
                return 'Nominal pembayaran tidak valid';
            }
            $kembali = 0;
            $terima  = $nominal;
            if ($metode === 'cash') {
                if ($diterima < $nominal) {
                    $pdo->rollBack();
                    return 'Uang diterima kurang ' . rp($nominal - $diterima);
                }
                $terima  = $diterima;
                $kembali = $diterima - $nominal;
            }

            $shift = db_val('SELECT id FROM pbl_cashier_shifts WHERE cashier_id = ? AND closed_at IS NULL ORDER BY opened_at DESC LIMIT 1', [Auth::id()]);
            /* Pakai baris 'pending' yang dibuat saat checkout (jika ada) supaya tidak ada baris ganda */
            $pend = db_val("SELECT id FROM pbl_payments WHERE order_id = ? AND payment_status = 'pending' ORDER BY id LIMIT 1", [$oid]);
            if ($pend !== null) {
                db_exec(
                    "UPDATE pbl_payments SET payment_method = ?, payment_category = ?, amount_paid = ?, change_amount = ?, payment_status = 'paid',
                            cashier_id = ?, shift_id = ?, paid_at = CURRENT_TIMESTAMP WHERE id = ?",
                    [$metode, $kategori, $terima, $kembali, Auth::id(), $shift, (int) $pend]
                );
                $pid = (int) $pend;
            } else {
                $pid = (int) db_val(
                    "INSERT INTO pbl_payments (order_id, cashier_id, shift_id, payment_method, payment_category, amount_paid, change_amount, payment_status, paid_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'paid', CURRENT_TIMESTAMP) RETURNING id",
                    [$oid, Auth::id(), $shift, $metode, $kategori, $terima, $kembali]
                );
            }

            $lunas = $nominal === $sisa;
            if ($lunas) {
                $selesai = $o['order_served_status'] === 'served';
                db_exec(
                    "UPDATE pbl_orders SET discount = ?, pb1 = ?, total_price = ?, payment_status = 'paid', paid_at = CURRENT_TIMESTAMP,
                            cashier_id = ?, status_order = ? WHERE id = ?",
                    [$disc, $pb1, $total, Auth::id(), $selesai ? 'completed' : $o['status_order'], $oid]
                );
            } else {
                db_exec("UPDATE pbl_orders SET discount = ?, pb1 = ?, total_price = ?, payment_status = 'partial', cashier_id = ? WHERE id = ?",
                        [$disc, $pb1, $total, Auth::id(), $oid]);
            }
            if ($lunas) {
                /* Notifikasi "meja bayar debit" selesai: pembayaran sudah dikonfirmasi (oleh kasir atau pelayan) */
                db_exec(
                    "UPDATE pbl_table_calls SET status = 'handled', handled_by = ?, handled_at = CURRENT_TIMESTAMP
                      WHERE order_id = ? AND reason = 'card_payment' AND status = 'open'",
                    [Auth::id(), $oid]
                );
            }
            /* Loyalty card: pesanan lunas yang memakai kartu dan totalnya >= batas mendapat 1 stamp (tidak pernah menggagalkan pembayaran) */
            $stamp = $lunas ? Loyalty_model::pesanKasir(Loyalty_model::stampPesanan($oid)) : null;
            $pdo->commit();
            return ['lunas' => $lunas, 'kembalian' => $kembali, 'kode' => $kode, 'pid' => $pid, 'stamp' => $stamp];
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    /**
     * Data struk checker untuk SATU pembayaran (penuh atau satu bagian split).
     * Isi sengaja ringkas: daftar item untuk dicek, total, dan kategori pembayaran.
     */
    public function struk(string $kode, int $pid): ?array
    {
        $o = db_one(
            "SELECT o.id, o.order_code, o.order_type, o.customer_name, o.total_price, o.payment_status, o.created_at, t.table_number
               FROM pbl_orders o LEFT JOIN pbl_tables t ON t.id = o.table_id
              WHERE o.order_code = ?", [$kode]
        );
        if ($o === null) {
            return null;
        }
        $oid = (int) $o['id'];
        $p = db_one(
            "SELECT p.id, p.payment_method, p.payment_category, p.amount_paid, p.change_amount, p.paid_at, u.full_name AS kasir
               FROM pbl_payments p LEFT JOIN pbl_users u ON u.id = p.cashier_id
              WHERE p.id = ? AND p.order_id = ? AND p.payment_status = 'paid'", [$pid, $oid]
        );
        if ($p === null) {
            return null;
        }

        $items = [];
        foreach (db_all(
            "SELECT MAX(m.name) AS menu_name, i.quantity, i.notes, STRING_AGG(oo.option_name, ', ' ORDER BY oo.id) AS opts
               FROM pbl_order_items i
               LEFT JOIN pbl_menu m ON m.id = i.menu_id
               LEFT JOIN pbl_order_item_options oo ON oo.order_item_id = i.id
              WHERE i.order_id = ? AND i.item_status <> 'cancelled'
              GROUP BY i.id ORDER BY i.id", [$oid]
        ) as $r) {
            $note = implode(' • ', array_filter([(string) $r['opts'], trim((string) $r['notes'])]));
            $key  = $r['menu_name'] . '|' . $note;
            $items[$key] ??= ['nama' => (string) $r['menu_name'], 'note' => $note, 'qty' => 0];
            $items[$key]['qty'] += (int) $r['quantity'];
        }

        $urut = (int) db_val("SELECT COUNT(*) FROM pbl_payments WHERE order_id = ? AND payment_status = 'paid' AND id <= ?", [$oid, $pid]);
        $sudah = (int) db_val("SELECT COALESCE(SUM(amount_paid - change_amount), 0) FROM pbl_payments WHERE order_id = ? AND payment_status = 'paid'", [$oid]);
        $total = (int) $o['total_price'];

        return [
            'kode' => (string) $o['order_code'], 'meja' => (string) ($o['table_number'] ?? '-'),
            'tipe' => $o['order_type'] === 'takeaway' ? 'Bawa pulang' : 'Makan di tempat',
            'waktu' => strtotime((string) $p['paid_at']), 'kasir' => (string) ($p['kasir'] ?? '-'),
            'items' => array_values($items),
            'kategori' => label_metode((string) $p['payment_method']),
            'nominal' => (int) $p['amount_paid'] - (int) $p['change_amount'],
            'diterima' => (int) $p['amount_paid'], 'kembali' => (int) $p['change_amount'],
            'tunai' => $p['payment_method'] === 'cash',
            'total' => $total, 'sisa' => max(0, $total - $sudah),
            'lunas' => $o['payment_status'] === 'paid', 'bagian' => $urut,
        ];
    }
}
