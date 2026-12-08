<?php
declare(strict_types=1);

require_once __DIR__ . '/Stok_model.php';

class Dapur_model
{
    public const BATAS_TERLAMBAT = 5 * 60;
    public const RATA_MENIT = 11;           // cadangan bila belum ada data hari ini

    /** Antrean pesanan yang item-nya belum diantar. status: baru | masak | siap */
    public function antrean(): array
    {
        $orders = db_all(
            "SELECT o.id, o.order_code, o.order_type, o.created_at, t.table_number
               FROM pbl_orders o
               LEFT JOIN pbl_tables t ON t.id = o.table_id
              WHERE o.status_order <> 'cancelled'
                AND NOT (o.payment_status = 'unpaid' AND EXISTS (SELECT 1 FROM pbl_payments p
                          WHERE p.order_id = o.id AND p.payment_method IN ('cash', 'card') AND p.payment_status = 'pending'))
                AND EXISTS (SELECT 1 FROM pbl_order_items i
                             WHERE i.order_id = o.id AND i.item_status IN ('new', 'cooking', 'ready'))
              ORDER BY o.created_at"
        );
        if (!$orders) {
            return [];
        }
        $ids = array_map(fn($o) => (int) $o['id'], $orders);
        $items = [];
        foreach (db_all(
            "SELECT i.order_id, i.quantity, MAX(m.name) AS menu_name, i.notes, i.item_status, i.started_at, i.ready_at,
                    string_agg(oo.option_name, ', ' ORDER BY oo.id) AS opts,
                    MAX(m.stock_qty) AS stok, MAX(m.min_stock) AS minstok
               FROM pbl_order_items i
               LEFT JOIN pbl_order_item_options oo ON oo.order_item_id = i.id
               LEFT JOIN pbl_menu m ON m.id = i.menu_id
              WHERE i.order_id IN (" . db_in($ids) . ") AND i.item_status IN ('new', 'cooking', 'ready')
              GROUP BY i.id
              ORDER BY i.id",
            $ids
        ) as $it) {
            $items[(int) $it['order_id']][] = $it;
        }

        $out = [];
        foreach ($orders as $o) {
            $rows = $items[(int) $o['id']] ?? [];
            $st   = array_column($rows, 'item_status');
            $status = in_array('cooking', $st, true) ? 'masak' : (in_array('new', $st, true) ? 'baru' : 'siap');

            $acuan = $o['created_at'];
            if ($status === 'masak') {
                $mulai = array_filter(array_column($rows, 'started_at'));
                $acuan = $mulai ? min($mulai) : $acuan;
            } elseif ($status === 'siap') {
                $siap  = array_filter(array_column($rows, 'ready_at'));
                $acuan = $siap ? max($siap) : $acuan;
            }

            $out[] = [
                'id'      => (string) $o['order_code'],
                'meja'    => (string) ($o['table_number'] ?? '-'),
                'tipe'    => $o['order_type'] === 'takeaway' ? 'Bawa pulang' : 'Makan di tempat',
                'status'  => $status,
                'detik'   => detik_sejak((string) $acuan),
                /* [qty, nama, opsi pilihan pelanggan, catatan khusus item ini, sisa stok bila kritis/habis (selain itu null)] */
                'items'   => array_map(fn($r) => [(int) $r['quantity'], (string) $r['menu_name'],
                                                  (string) ($r['opts'] ?? ''), trim((string) $r['notes']),
                                                  $r['stok'] !== null && (int) $r['stok'] <= (int) ($r['minstok'] ?? Stok_model::KRITIS) ? (int) $r['stok'] : null], $rows),
            ];
        }
        return $out;
    }

    /** Rata-rata menit dari mulai masak sampai siap (hari ini); cadangan RATA_MENIT. */
    public function rataMenit(): int
    {
        $s = db_val(
            "SELECT AVG(EXTRACT(EPOCH FROM (ready_at - started_at)))
               FROM pbl_order_items
              WHERE started_at IS NOT NULL AND ready_at IS NOT NULL AND ready_at >= CURRENT_DATE"
        );
        return $s === null ? self::RATA_MENIT : max(1, (int) round((float) $s / 60));
    }

    /**
     * Majukan satu pesanan di layar dapur: baru -> dimasak -> siap. Dapur TIDAK mengantar;
     * setelah 'siap', pesanan muncul di layar pelayan untuk diantar.
     * Mengembalikan pesan galat, atau null bila berhasil.
     */
    public function maju(string $kode): ?string
    {
        $o = db_one("SELECT id, table_id, status_order FROM pbl_orders WHERE order_code = ?", [$kode]);
        if ($o === null || in_array($o['status_order'], ['cancelled', 'completed'], true)) {
            return 'Pesanan tidak ditemukan';
        }
        $oid = (int) $o['id'];

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $masak = (int) db_val("SELECT COUNT(*) FROM pbl_order_items WHERE order_id = ? AND item_status = 'cooking'", [$oid]);
            if ($masak > 0) {
                db_exec("UPDATE pbl_order_items SET item_status = 'ready', ready_at = CURRENT_TIMESTAMP WHERE order_id = ? AND item_status = 'cooking'", [$oid]);
                $belum = (int) db_val("SELECT COUNT(*) FROM pbl_order_items WHERE order_id = ? AND item_status IN ('new', 'cooking')", [$oid]);
                if ($belum === 0) {
                    db_exec("UPDATE pbl_orders SET status_order = 'ready' WHERE id = ?", [$oid]);
                }
                if ($o['table_id'] !== null) {
                    db_exec("UPDATE pbl_tables SET status = 'ready_to_serve' WHERE id = ? AND status IN ('occupied', 'eating', 'delayed')", [(int) $o['table_id']]);
                }
            } elseif ((int) db_val("SELECT COUNT(*) FROM pbl_order_items WHERE order_id = ? AND item_status = 'new'", [$oid]) > 0) {
                db_exec("UPDATE pbl_order_items SET item_status = 'cooking', started_at = CURRENT_TIMESTAMP WHERE order_id = ? AND item_status = 'new'", [$oid]);
                db_exec("UPDATE pbl_orders SET status_order = 'preparing' WHERE id = ?", [$oid]);
            } else {
                $pdo->rollBack();
                return 'Tidak ada hidangan yang perlu diproses (sudah siap — tunggu pelayan mengantar)';
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
        return null;
    }
}
