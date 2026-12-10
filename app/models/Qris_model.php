<?php
declare(strict_types=1);

/* Satu-satunya tempat status QRIS Midtrans diterapkan ke pesanan (dipakai customer, kasir, dan webhook). */
class Qris_model
{
    public function __construct()
    {
        require_once __DIR__ . '/Loyalty_model.php';
    }

    /** QR aktif untuk pesanan; dibuat sekali saja. */
    public function qr(int $orderId, string $kode, int $total): array
    {
        $row = db_one("SELECT * FROM pbl_midtrans_payments WHERE order_id = ? AND status = 'pending'", [$orderId]);
        if ($row !== null) {
            return $row;
        }
        $mt = 'BS-' . $kode;
        $r  = Midtrans::buatQris($mt, $total, intdiv(BATAS_BAYAR, 60));
        db_exec(
            'INSERT INTO pbl_midtrans_payments (mt_order_id, order_id, transaction_id, amount, qr_url, expires_at)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$mt, $orderId, $r['trx'], $total, $r['url'], date('Y-m-d H:i:s', time() + BATAS_BAYAR)]
        );
        return ['qr_url' => $r['url'], 'amount' => $total, 'mt_order_id' => $mt];
    }

    /** Tanya Midtrans (sumber kebenaran) lalu terapkan hasilnya. Idempoten. */
    public function sinkron(string $mt): void
    {
        $s  = Midtrans::status($mt);
        $ts = (string) ($s['transaction_status'] ?? '');
        if (in_array($ts, ['expire', 'cancel', 'deny'], true)) {
            db_exec("UPDATE pbl_midtrans_payments SET status = 'expired' WHERE mt_order_id = ? AND status = 'pending'", [$mt]);
        }
        if (!in_array($ts, ['settlement', 'capture'], true)) {
            return;
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $p = db_one('SELECT * FROM pbl_midtrans_payments WHERE mt_order_id = ? FOR UPDATE', [$mt]);
            if ($p === null || in_array($p['status'], ['paid', 'refund'], true)) {
                $pdo->rollBack();
                return;
            }
            $oid = (int) $p['order_id'];
            $o   = db_one('SELECT payment_status, status_order, total_price, order_served_status FROM pbl_orders WHERE id = ? FOR UPDATE', [$oid]);
            $cocok = $o !== null && $o['payment_status'] === 'unpaid' && $o['status_order'] !== 'cancelled'
                && (int) round((float) ($s['gross_amount'] ?? 0)) === (int) $o['total_price'];

            if ($cocok) {
                db_exec(
                    "UPDATE pbl_orders SET payment_status = 'paid', paid_at = CURRENT_TIMESTAMP, status_order = ? WHERE id = ?",
                    [$o['order_served_status'] === 'served' ? 'completed' : $o['status_order'], $oid]
                );
                db_exec(
                    "UPDATE pbl_payments SET payment_method = 'qris', payment_category = 'online', amount_paid = ?, payment_status = 'paid',
                            paid_at = CURRENT_TIMESTAMP WHERE order_id = ? AND payment_status = 'pending'",
                    [(int) $p['amount'], $oid]
                );
                Loyalty_model::stampPesanan($oid);
            } else {
                error_log('[Midtrans] ' . $mt . ' terbayar tetapi pesanan batal/sudah lunas: perlu refund');
            }
            db_exec('UPDATE pbl_midtrans_payments SET status = ?, paid_at = CURRENT_TIMESTAMP WHERE mt_order_id = ?', [$cocok ? 'paid' : 'refund', $mt]);
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    /** Sinkron QR yang masih pending, paling sering tiap 3 detik per transaksi. */
    public function sinkronPending(?int $orderId = null): void
    {
        $rows = db_all(
            "UPDATE pbl_midtrans_payments SET checked_at = CURRENT_TIMESTAMP
              WHERE mt_order_id IN (SELECT mt_order_id FROM pbl_midtrans_payments
                     WHERE status = 'pending' AND (checked_at IS NULL OR checked_at < CURRENT_TIMESTAMP - INTERVAL '3 seconds')"
            . ($orderId !== null ? ' AND order_id = ?' : '') . "
                     ORDER BY checked_at NULLS FIRST LIMIT 5)
          RETURNING mt_order_id",
            $orderId !== null ? [$orderId] : []
        );
        foreach ($rows as $r) {
            try {
                $this->sinkron($r['mt_order_id']);
            } catch (Throwable $e) {
                error_log('[Midtrans] ' . $e->getMessage());
            }
        }
    }

    /** Matikan QR (ganti metode / dibayar di kasir). Dicek dulu: bila ternyata sudah dibayar, pembayaran diterapkan. */
    public function batalkanQr(int $orderId): void
    {
        foreach (db_all("SELECT mt_order_id FROM pbl_midtrans_payments WHERE order_id = ? AND status = 'pending'", [$orderId]) as $r) {
            try {
                $this->sinkron($r['mt_order_id']);
                if (db_val("SELECT 1 FROM pbl_midtrans_payments WHERE mt_order_id = ? AND status = 'pending'", [$r['mt_order_id']]) !== null) {
                    Midtrans::batal($r['mt_order_id']);
                    db_exec("UPDATE pbl_midtrans_payments SET status = 'cancelled' WHERE mt_order_id = ?", [$r['mt_order_id']]);
                }
            } catch (Throwable $e) {
                error_log('[Midtrans] batal: ' . $e->getMessage());
            }
        }
    }

    /** Pesanan yang QR-nya kedaluwarsa (mis. pelanggan menutup browser). */
    public function kedaluwarsa(): array
    {
        return array_map(fn($r) => (int) $r['order_id'], db_all(
            "SELECT p.order_id FROM pbl_midtrans_payments p JOIN pbl_orders o ON o.id = p.order_id
              WHERE p.status = 'expired' AND o.payment_status = 'unpaid' AND o.status_order <> 'cancelled'
                AND EXISTS (SELECT 1 FROM pbl_payments x WHERE x.order_id = o.id AND x.payment_method = 'qris' AND x.payment_status = 'pending')"
        ));
    }

    public function baruLunas(): array
    {
        return db_all(
            "SELECT o.order_code AS id, t.table_number AS meja, p.amount FROM pbl_midtrans_payments p
               JOIN pbl_orders o ON o.id = p.order_id LEFT JOIN pbl_tables t ON t.id = o.table_id
              WHERE p.status = 'paid' AND p.paid_at > CURRENT_TIMESTAMP - INTERVAL '5 minutes' ORDER BY p.paid_at DESC"
        );
    }

    /** Label & warna status transaksi QRIS untuk tampilan (admin, owner, kasir). */
    public static function labelStatus(string $s): array
    {
        return [
            'pending'   => ['Menunggu bayar', 'tp-amber'],
            'paid'      => ['Berhasil', 'tp-ok'],
            'expired'   => ['Kedaluwarsa', 'tp-grey'],
            'cancelled' => ['Dibatalkan', 'tp-grey'],
            'refund'    => ['Perlu refund', 'tp-red'],
        ][$s] ?? [$s, 'tp-grey'];
    }

    /** Transaksi QRIS terbaru (semua status), untuk halaman tracking admin/owner dan panel kasir. */
    public function tracking(int $limit = 50): array
    {
        return db_all(
            "SELECT p.mt_order_id, p.transaction_id, p.amount, p.status, p.created_at, p.expires_at, p.paid_at,
                    o.order_code, t.table_number AS meja
               FROM pbl_midtrans_payments p
               JOIN pbl_orders o ON o.id = p.order_id
               LEFT JOIN pbl_tables t ON t.id = o.table_id
              ORDER BY p.created_at DESC
              LIMIT " . max(1, min(200, $limit))
        );
    }

    /** Ringkasan 24 jam terakhir. */
    public function ringkasan(): array
    {
        $r = db_one(
            "SELECT COUNT(*) FILTER (WHERE status = 'paid')                       AS lunas_n,
                    COALESCE(SUM(amount) FILTER (WHERE status = 'paid'), 0)        AS lunas_rp,
                    COUNT(*) FILTER (WHERE status = 'pending')                     AS tunggu_n,
                    COALESCE(SUM(amount) FILTER (WHERE status = 'pending'), 0)     AS tunggu_rp,
                    COUNT(*) FILTER (WHERE status IN ('expired', 'cancelled'))     AS gagal_n,
                    COUNT(*) FILTER (WHERE status = 'refund')                      AS refund_n
               FROM pbl_midtrans_payments
              WHERE created_at > CURRENT_TIMESTAMP - INTERVAL '24 hours'"
        ) ?? [];
        return array_map('intval', $r + ['lunas_n' => 0, 'lunas_rp' => 0, 'tunggu_n' => 0, 'tunggu_rp' => 0, 'gagal_n' => 0, 'refund_n' => 0]);
    }

    /** Perbarui status transaksi yang masih pending (tanya Midtrans) lalu kembalikan data tracking. Dipakai endpoint polling. */
    public function trackingSegar(int $limit = 50): array
    {
        try {
            $this->sinkronPending();
        } catch (Throwable $e) {
            error_log('[Midtrans] tracking: ' . $e->getMessage());
        }
        return ['ringkasan' => $this->ringkasan(), 'rows' => $this->tracking($limit)];
    }
}
