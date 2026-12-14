<?php
declare(strict_types=1);

class Pelayan_model
{
    public function __construct()
    {
        require_once __DIR__ . '/Dapur_model.php';
    }

    /** Pesanan yang masih berjalan di sebuah meja (belum selesai / dibatalkan). */
    private const AKTIF = "o.status_order NOT IN ('completed', 'cancelled')";

    public function profil(): array
    {
        $nama  = (string) (Auth::user()['nama'] ?? 'Pelayan');
        $depan = explode(' ', trim($nama))[0] ?: 'Pelayan';
        $jam   = (int) date('G');
        return ['nama' => $depan, 'shift' => $jam < 12 ? 'pagi' : ($jam < 17 ? 'siang' : 'malam')];
    }

    /**
     * Denah meja. status: kosong | terisi | makan | terlambat | antar | bantuan
     * Diturunkan dari panggilan terbuka, item siap antar, dan umur pesanan — bukan hanya kolom pbl_tables.status.
     * 'manual' = status dasar yang bisa dipilih pelayan (kosong|terisi|makan) menurut kolom pbl_tables.status.
     */
    public function meja(): array
    {
        $aktif = self::AKTIF;
        $rows = db_all(
            "SELECT t.table_number, t.section, t.status, t.capacity, t.unique_code,
                    (SELECT o.customer_name FROM pbl_orders o WHERE o.table_id = t.id AND $aktif
                      ORDER BY o.created_at DESC LIMIT 1) AS nama,
                    (SELECT MIN(o.created_at) FROM pbl_orders o WHERE o.table_id = t.id AND $aktif) AS sejak,
                    (SELECT MIN(c.created_at) FROM pbl_table_calls c WHERE c.table_id = t.id AND c.status = 'open') AS panggil,
                    (SELECT MIN(i.ready_at) FROM pbl_order_items i JOIN pbl_orders o ON o.id = i.order_id
                      WHERE o.table_id = t.id AND $aktif AND i.item_status = 'ready') AS siap
               FROM pbl_tables t
              WHERE t.deleted_at IS NULL
              ORDER BY " . urut_meja('t')
        );

        $dasar = ['available' => 'kosong', 'occupied' => 'terisi', 'eating' => 'makan',
                  'delayed' => 'terlambat', 'ready_to_serve' => 'antar', 'needs_help' => 'bantuan'];
        $out = [];
        foreach ($rows as $r) {
            $status = $dasar[$r['status']] ?? 'terisi';
            $manual = in_array($status, ['kosong', 'terisi', 'makan'], true) ? $status : ($status === 'terlambat' ? 'terisi' : null);
            $detik  = detik_sejak($r['sejak']);
            if ($r['sejak'] !== null && in_array($status, ['kosong'], true)) {
                $status = 'terisi';                                  // ada pesanan walau status meja belum diperbarui
            }
            if ($r['sejak'] !== null && $detik >= Dapur_model::BATAS_TERLAMBAT && $status === 'terisi') {
                $status = 'terlambat';
            }
            if ($r['siap'] !== null) {
                $status = 'antar';
                $detik  = detik_sejak($r['siap']);
            }
            if ($r['panggil'] !== null) {
                $status = 'bantuan';
                $detik  = detik_sejak($r['panggil']);
            }
            $out[] = [
                'no' => (string) $r['table_number'], 'area' => trim((string) ($r['section'] ?? '')), 'status' => $status, 'kursi' => (int) $r['capacity'],
                'kode' => kode_meja((string) $r['unique_code']),
                'manual' => $manual, 'detik' => $status === 'kosong' ? 0 : $detik,
                'nama' => (string) ($r['nama'] ?? ''),
            ];
        }
        return $out;
    }

    /** Pesanan yang siap diantar. */
    public function antar(): array
    {
        $rows = db_all(
            "SELECT o.id, o.order_code, t.table_number, MIN(i.ready_at) AS siap,
                    BOOL_AND(i.delivering_at IS NOT NULL) AS diantar
               FROM pbl_orders o
               JOIN pbl_order_items i ON i.order_id = o.id AND i.item_status = 'ready'
               LEFT JOIN pbl_tables t ON t.id = o.table_id
              WHERE o.status_order <> 'cancelled'
              GROUP BY o.id, t.table_number
              ORDER BY siap"
        );
        if (!$rows) {
            return [];
        }
        $ids = array_map(fn($r) => (int) $r['id'], $rows);
        $items = [];
        foreach (db_all(
            "SELECT i.order_id, i.quantity, m.name AS menu_name FROM pbl_order_items i
               LEFT JOIN pbl_menu m ON m.id = i.menu_id
              WHERE i.order_id IN (" . db_in($ids) . ") AND i.item_status = 'ready' ORDER BY i.id",
            $ids
        ) as $it) {
            $items[(int) $it['order_id']][] = [(int) $it['quantity'], (string) $it['menu_name']];
        }
        return array_map(fn($r) => [
            'no' => (string) ($r['table_number'] ?? '-'), 'ref' => (string) $r['order_code'],
            'detik' => detik_sejak($r['siap']), 'items' => $items[(int) $r['id']] ?? [],
            'diantar' => filter_var($r['diantar'], FILTER_VALIDATE_BOOLEAN),
        ], $rows);
    }

    /**
     * Panggilan meja yang masih terbuka. jenis: bantuan | bill | debit.
     * 'debit' = pelanggan memilih bayar Kartu Debit: pelayan/kasir harus ke meja membawa mesin EDC (ada 'ref' & 'total').
     */
    public function panggilan(): array
    {
        $teks = ['help' => 'Menunggu', 'other' => 'Menunggu', 'bill' => 'Minta bill', 'cash_payment' => 'Ingin bayar tunai', 'card_payment' => 'Bayar debit'];
        return array_map(fn($c) => [
            'id'    => (int) $c['id'],
            'jenis' => $c['reason'] === 'card_payment' ? 'debit' : (in_array($c['reason'], ['bill', 'cash_payment'], true) ? 'bill' : 'bantuan'),
            'no'    => (string) $c['table_number'],
            'detik' => detik_sejak($c['created_at']),
            'ket'   => (string) ($c['note'] ?: ($teks[$c['reason']] ?? 'Menunggu')),
            'ref'   => (string) ($c['order_code'] ?? ''),
            'total' => (int) ($c['total_price'] ?? 0),
        ], db_all(
            "SELECT c.id, c.reason, c.note, c.created_at, t.table_number, o.order_code, o.total_price
               FROM pbl_table_calls c
               JOIN pbl_tables t ON t.id = c.table_id
               LEFT JOIN pbl_orders o ON o.id = c.order_id
              WHERE c.status = 'open' ORDER BY c.created_at"
        ));
    }

    /**
     * Pelayan mengonfirmasi pembayaran DEBIT di meja (setelah pelanggan menggesek kartu di mesin EDC).
     * Hanya untuk pesanan yang memang menunggu pembayaran debit (dibuat pelanggan lewat halaman Bayar Debit);
     * pencatatan lunas memakai logika kasir yang sama (Kasir_model::bayar), jadi laporan, stamp loyalty, dan struk tetap konsisten.
     * Mengembalikan pesan galat, atau null bila berhasil.
     */
    public function konfirmasiDebit(string $kode): ?string
    {
        $o = db_one(
            "SELECT o.id FROM pbl_orders o
              WHERE o.order_code = ? AND o.payment_status = 'unpaid' AND o.status_order <> 'cancelled'
                AND EXISTS (SELECT 1 FROM pbl_payments p WHERE p.order_id = o.id AND p.payment_method = 'card' AND p.payment_status = 'pending')",
            [$kode]
        );
        if ($o === null) {
            return 'Pesanan debit tidak ditemukan, sudah dibayar, atau sudah dibatalkan pelanggan';
        }
        require_once __DIR__ . '/Kasir_model.php';
        $r = (new Kasir_model())->bayar($kode, 'Debit', 0, null, 0);
        return is_string($r) ? $r : null;
    }

    /** Ringkasan kerja hari ini untuk pelayan yang login. */
    public function ringkasan(): array
    {
        $me = Auth::id();
        $r = db_one(
            "SELECT
               (SELECT COUNT(*) FROM pbl_table_calls WHERE handled_by = ? AND handled_at >= CURRENT_DATE) AS ditangani,
               (SELECT COUNT(*) FROM pbl_orders WHERE waiter_id = ? AND order_served_status = 'served' AND updated_at >= CURRENT_DATE) AS diantar,
               (SELECT AVG(EXTRACT(EPOCH FROM (i.served_at - i.ready_at))) FROM pbl_order_items i JOIN pbl_orders o ON o.id = i.order_id
                 WHERE o.waiter_id = ? AND i.served_at >= CURRENT_DATE AND i.ready_at IS NOT NULL) AS rata,
               (SELECT COUNT(*) FROM pbl_table_calls WHERE created_at >= CURRENT_DATE) AS bantuan",
            [$me, $me, $me]
        );
        return ['ditangani' => (int) $r['ditangani'], 'diantar' => (int) $r['diantar'],
                'rataDetik' => (int) round((float) ($r['rata'] ?? 0)), 'bantuan' => (int) $r['bantuan']];
    }

    /** Semua data yang dipakai layar pelayan (dipakai halaman awal dan polling /pelayan/data). */
    public function bundel(): array
    {
        return ['tables' => $this->meja(), 'antar' => $this->antar(), 'alerts' => $this->panggilan(), 'sum' => $this->ringkasan()];
    }

    /** Status yang boleh dipilih pelayan secara manual (status lain diturunkan otomatis dari dapur / panggilan). */
    public const STATUS_MANUAL = ['kosong' => 'available', 'terisi' => 'occupied', 'makan' => 'eating'];

    /**
     * Ubah status meja. Pelayan TIDAK menambah/menghapus meja, hanya mengubah status.
     * Mengembalikan pesan galat, atau null bila berhasil.
     */
    public function ubahStatusMeja(string $no, string $status): ?string
    {
        if (!isset(self::STATUS_MANUAL[$status])) {
            return 'Status tidak dikenal';
        }
        $t = db_one('SELECT id FROM pbl_tables WHERE table_number = ? AND deleted_at IS NULL', [$no]);
        if ($t === null) {
            return 'Meja tidak ditemukan';
        }
        $id = (int) $t['id'];

        if ($status === 'kosong') {
            $aktif = (int) db_val(
                "SELECT COUNT(*) FROM pbl_orders o WHERE o.table_id = ? AND " . self::AKTIF, [$id]
            );
            if ($aktif > 0) {
                return 'Meja ' . $no . ' masih punya pesanan yang belum selesai (diantar & dibayar)';
            }
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec('UPDATE pbl_tables SET status = ?, waiter_id = ? WHERE id = ?', [self::STATUS_MANUAL[$status], Auth::id(), $id]);
            if ($status === 'kosong') {
                /* Tamu pergi: akhiri sesi QR supaya pemindai lama tidak bisa memesan dari meja kosong */
                db_exec('UPDATE pbl_customer_sessions SET ended_at = CURRENT_TIMESTAMP WHERE table_id = ? AND ended_at IS NULL', [$id]);
                db_exec("UPDATE pbl_table_calls SET status = 'cancelled' WHERE table_id = ? AND status = 'open'", [$id]);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        return null;
    }

    /**
     * Tandai pesanan yang sudah siap sebagai "sedang diantar" (pelayan sudah membawanya dari dapur).
     * Mengembalikan pesan galat, atau null bila berhasil.
     */
    public function mulaiAntar(string $kode): ?string
    {
        $o = db_one('SELECT id FROM pbl_orders WHERE order_code = ?', [$kode]);
        if ($o === null) {
            return 'Pesanan tidak ditemukan';
        }
        $oid = (int) $o['id'];
        $n = db_exec(
            "UPDATE pbl_order_items SET delivering_at = CURRENT_TIMESTAMP
              WHERE order_id = ? AND item_status = 'ready' AND delivering_at IS NULL", [$oid]
        );
        if ($n === 0) {
            $siap = (int) db_val("SELECT COUNT(*) FROM pbl_order_items WHERE order_id = ? AND item_status = 'ready'", [$oid]);
            return $siap > 0 ? 'Pesanan ini sudah ditandai sedang diantar' : 'Belum ada hidangan yang ditandai siap oleh dapur';
        }
        db_exec('UPDATE pbl_orders SET waiter_id = ? WHERE id = ?', [Auth::id(), $oid]);
        return null;
    }

    /**
     * Antar pesanan yang SUDAH ditandai siap oleh dapur. Hanya item berstatus 'ready' yang bisa diantar,
     * jadi pelayan tidak bisa melompati dapur. Mengembalikan pesan galat, atau null bila berhasil.
     */
    public function antarPesanan(string $kode): ?string
    {
        $o = db_one('SELECT id, table_id, payment_status FROM pbl_orders WHERE order_code = ?', [$kode]);
        if ($o === null) {
            return 'Pesanan tidak ditemukan';
        }
        $oid = (int) $o['id'];

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $n = db_exec(
                "UPDATE pbl_order_items SET item_status = 'served', served_at = CURRENT_TIMESTAMP
                  WHERE order_id = ? AND item_status = 'ready'", [$oid]
            );
            if ($n === 0) {
                $pdo->rollBack();
                return 'Belum ada hidangan yang ditandai siap oleh dapur';
            }
            $sisa = (int) db_val(
                "SELECT COUNT(*) FROM pbl_order_items WHERE order_id = ? AND item_status NOT IN ('served', 'cancelled')", [$oid]
            );
            $semua = $sisa === 0;
            $selesai = $semua && $o['payment_status'] === 'paid';
            db_exec(
                "UPDATE pbl_orders SET waiter_id = ?, order_served_status = ?, status_order = ? WHERE id = ?",
                [Auth::id(), $semua ? 'served' : 'partial', $selesai ? 'completed' : ($semua ? 'served' : 'preparing'), $oid]
            );
            if ($o['table_id'] !== null) {
                $masihSiap = (int) db_val(
                    "SELECT COUNT(*) FROM pbl_order_items i JOIN pbl_orders x ON x.id = i.order_id
                      WHERE x.table_id = ? AND i.item_status = 'ready' AND x.status_order <> 'cancelled'", [(int) $o['table_id']]
                );
                if ($masihSiap === 0) {
                    db_exec("UPDATE pbl_tables SET status = 'eating' WHERE id = ? AND status IN ('occupied', 'ready_to_serve', 'delayed')", [(int) $o['table_id']]);
                }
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

    /** Tandai panggilan meja sudah ditangani oleh pelayan yang login. */
    public function tanganiPanggilan(int $id): ?string
    {
        $n = db_exec(
            "UPDATE pbl_table_calls SET status = 'handled', handled_by = ?, handled_at = CURRENT_TIMESTAMP
              WHERE id = ? AND status = 'open'", [Auth::id(), $id]
        );
        return $n === 1 ? null : 'Panggilan sudah ditangani atau tidak ditemukan';
    }
}