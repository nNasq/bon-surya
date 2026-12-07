<?php
declare(strict_types=1);

/** Agregasi penjualan (pesanan berstatus bayar 'paid') — dipakai Admin_model dan Owner_model. */
class Sales_model
{
    /** [omzet, jumlah transaksi] untuk rentang [$from, $to). */
    public function ringkas(string $from, string $to): array
    {
        $r = db_one(
            "SELECT COALESCE(SUM(total_price), 0) AS omzet, COUNT(*) AS trx
               FROM pbl_orders WHERE payment_status = 'paid' AND paid_at >= ? AND paid_at < ?",
            [$from, $to]
        );
        return [(int) $r['omzet'], (int) $r['trx']];
    }

    /** 'Y-m-d' => omzet */
    public function perHari(string $from, string $to): array
    {
        $out = [];
        foreach (db_all(
            "SELECT to_char(paid_at, 'YYYY-MM-DD') AS d, SUM(total_price) AS s
               FROM pbl_orders WHERE payment_status = 'paid' AND paid_at >= ? AND paid_at < ? GROUP BY 1",
            [$from, $to]
        ) as $r) {
            $out[$r['d']] = (int) $r['s'];
        }
        return $out;
    }

    /** jam (0-23) => omzet */
    public function perJam(string $from, string $to): array
    {
        $out = [];
        foreach (db_all(
            "SELECT date_part('hour', paid_at)::int AS h, SUM(total_price) AS s
               FROM pbl_orders WHERE payment_status = 'paid' AND paid_at >= ? AND paid_at < ? GROUP BY 1",
            [$from, $to]
        ) as $r) {
            $out[(int) $r['h']] = (int) $r['s'];
        }
        return $out;
    }

    /** bulan (1-12) => omzet untuk satu tahun */
    public function perBulan(int $tahun): array
    {
        $out = [];
        foreach (db_all(
            "SELECT date_part('month', paid_at)::int AS m, SUM(total_price) AS s
               FROM pbl_orders WHERE payment_status = 'paid' AND date_part('year', paid_at) = ? GROUP BY 1",
            [$tahun]
        ) as $r) {
            $out[(int) $r['m']] = (int) $r['s'];
        }
        return $out;
    }

    /** Per kanal bayar: [['QRIS', jumlah rupiah, jumlah transaksi], ['EDC', ...], ['Tunai', ...]] */
    public function kanal(string $from, string $to): array
    {
        $acc = ['qris' => [0, 0], 'card' => [0, 0], 'cash' => [0, 0]];
        foreach (db_all(
            "SELECT payment_method AS m, SUM(amount_paid - change_amount) AS s, COUNT(*) AS n
               FROM pbl_payments WHERE payment_status = 'paid' AND paid_at >= ? AND paid_at < ? GROUP BY 1",
            [$from, $to]
        ) as $r) {
            $acc[$r['m']] = [(int) $r['s'], (int) $r['n']];
        }
        return [[label_metode('qris'), $acc['qris'][0], $acc['qris'][1]], [label_metode('card'), $acc['card'][0], $acc['card'][1]], [label_metode('cash'), $acc['cash'][0], $acc['cash'][1]]];
    }

    /** Omzet per kategori menu: [[nama kategori, rupiah], ...] terbesar dulu. */
    public function kategori(string $from, string $to): array
    {
        $out = [];
        foreach (db_all(
            "SELECT c.name,
                    SUM(i.quantity * (i.price + COALESCE((SELECT SUM(x.extra_price) FROM pbl_order_item_options x WHERE x.order_item_id = i.id), 0))) AS s
               FROM pbl_order_items i
               JOIN pbl_orders o     ON o.id = i.order_id
               JOIN pbl_menu m       ON m.id = i.menu_id
               JOIN pbl_categories c ON c.id = m.category_id
              WHERE o.payment_status = 'paid' AND o.paid_at >= ? AND o.paid_at < ? AND i.item_status <> 'cancelled'
              GROUP BY c.name ORDER BY s DESC",
            [$from, $to]
        ) as $r) {
            $out[] = [(string) $r['name'], (int) $r['s']];
        }
        return $out;
    }

    /** Format timestamp untuk parameter SQL. */
    public static function ts(DateTimeInterface $d): string
    {
        return $d->format('Y-m-d H:i:s');
    }
}
