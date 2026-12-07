<?php
declare(strict_types=1);

/**
 * Loyalty card (stamp).
 *  - Kartu punya kode (mis. BS-K7M2QX). Customer memasukkannya di Checkout, atau kasir memasangnya pada pesanan.
 *  - Saat pesanan LUNAS dan total >= LOYALTY_MIN_BELANJA, kartu mendapat 1 stamp (satu pesanan hanya satu kali).
 *  - Stamp ke-4, ke-6 dan ke-10 otomatis menghasilkan reward (aturan di pbl_lc_rules); admin menandai reward "diklaim".
 *  - Kartu penuh (10 stamp) tetap tampil penuh sampai stamp berikutnya, lalu siklus baru dimulai dari 1.
 * Tabel: lihat database/loyalty.sql.
 */
class Loyalty_model
{
    private const KOLOM = 'id, card_code, name, phone, stamp_count, cycle, is_active, created_at';

    /** Rapikan kode dari input: huruf besar, hanya A-Z 0-9 - */
    public static function normal(string $kode): string
    {
        return substr(strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', trim($kode)) ?? ''), 0, 20);
    }

    public function byCode(string $kode): ?array
    {
        $kode = self::normal($kode);
        return $kode === '' ? null : db_one('SELECT ' . self::KOLOM . ' FROM pbl_lc_cards WHERE card_code = ?', [$kode]);
    }

    public function find(int $id): ?array
    {
        return db_one('SELECT ' . self::KOLOM . ' FROM pbl_lc_cards WHERE id = ?', [$id]);
    }

    /** Aturan reward: [jumlah stamp => nama reward], urut naik. */
    public static function aturan(): array
    {
        $out = [];
        foreach (db_all('SELECT milestone, reward_name FROM pbl_lc_rules ORDER BY milestone') as $r) {
            $out[(int) $r['milestone']] = (string) $r['reward_name'];
        }
        return $out;
    }

    /* ------------------------- Ringkasan kartu (dipakai customer, kasir, admin) ------------------------- */

    /**
     * Ringkasan satu kartu: stamp berjalan, reward yang menunggu, dan stamp berikutnya yang memberi reward.
     * Aman dipakai untuk customer/kasir (tanpa data pribadi selain nama depan).
     */
    public function ringkas(array $c): array
    {
        $stamp = (int) $c['stamp_count'];
        $menunggu = db_all(
            "SELECT id, milestone, reward_name FROM pbl_lc_rewards WHERE card_id = ? AND status = 'available' ORDER BY id",
            [(int) $c['id']]
        );
        $aturan = self::aturan();
        $berikut = null;                                         // [stamp ke-, nama reward, sisa stamp]
        $dari = $stamp >= LOYALTY_STAMP_MAKS ? 0 : $stamp;       // kartu penuh: yang berikutnya siklus baru
        foreach ($aturan as $m => $nama) {
            if ($m > $dari) {
                $berikut = ['stamp' => $m, 'reward' => $nama, 'sisa' => $m - $dari];
                break;
            }
        }
        return [
            'id'    => (int) $c['id'],
            'kode'  => (string) $c['card_code'],
            'nama'  => (string) $c['name'],
            'stamp' => $stamp,
            'maks'  => LOYALTY_STAMP_MAKS,
            'siklus' => (int) $c['cycle'],
            'aktif' => (bool) $c['is_active'],
            'reward' => array_map(fn($r) => ['id' => (int) $r['id'], 'stamp' => (int) $r['milestone'], 'nama' => (string) $r['reward_name']], $menunggu),
            'berikut' => $berikut,
        ];
    }

    /** Ringkasan kartu yang terpasang pada pesanan-pesanan di antrean kasir: [order_id => ringkasan]. */
    public function untukAntrean(array $orderIds): array
    {
        if (!$orderIds) {
            return [];
        }
        try {
            $rows = db_all(
                'SELECT o.id AS order_id, c.id, c.card_code, c.name, c.phone, c.stamp_count, c.cycle, c.is_active, c.created_at
                   FROM pbl_orders o JOIN pbl_lc_cards c ON c.id = o.lc_card_id
                  WHERE o.id IN (' . db_in($orderIds) . ')',
                array_values($orderIds)
            );
        } catch (Throwable $ex) {
            return [];                    // loyalty.sql belum dijalankan: antrean kasir tetap jalan
        }
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['order_id']] = $this->ringkas($r);
        }
        return $out;
    }

    /* ------------------------- Memberi stamp ------------------------- */

    /**
     * Beri stamp untuk pesanan yang BARU SAJA lunas (panggil di dalam transaksi pembayaran, setelah pbl_orders
     * ditandai 'paid' dan total_price final). Tidak pernah menggagalkan pembayaran: galat apa pun hanya dicatat ke log.
     *
     * Mengembalikan null bila pesanan tidak memakai kartu / sudah pernah diberi stamp, atau
     *   ['ok' => false, 'alasan' => ..., 'kode' => ...]   kartu terpasang tetapi tidak mendapat stamp, atau
     *   ['ok' => true, 'kode', 'nama', 'stamp' => no, 'siklus', 'reward' => ?string, 'penuh' => bool].
     */
    public static function stampPesanan(int $orderId): ?array
    {
        $pdo = db();
        $own = !$pdo->inTransaction();
        try {
            $own ? $pdo->beginTransaction() : db_exec('SAVEPOINT loyalty_stamp');
            $r = self::proses($orderId);
            $own ? $pdo->commit() : db_exec('RELEASE SAVEPOINT loyalty_stamp');
            return $r;
        } catch (Throwable $ex) {
            error_log('[loyalty] gagal memberi stamp untuk pesanan ' . $orderId . ': ' . $ex->getMessage());
            try {
                $own ? $pdo->rollBack() : db_exec('ROLLBACK TO SAVEPOINT loyalty_stamp');
            } catch (Throwable $e2) {
                /* abaikan */
            }
            return null;
        }
    }

    private static function proses(int $orderId): ?array
    {
        $o = db_one('SELECT id, total_price, payment_status, lc_card_id FROM pbl_orders WHERE id = ?', [$orderId]);
        if ($o === null || $o['lc_card_id'] === null || $o['payment_status'] !== 'paid') {
            return null;
        }
        if (db_val('SELECT 1 FROM pbl_lc_stamps WHERE order_id = ?', [$orderId]) !== null) {
            return null;                                          // sudah pernah diberi stamp
        }
        $c = db_one(
            'SELECT id, card_code, name, stamp_count, cycle, is_active FROM pbl_lc_cards WHERE id = ? FOR UPDATE',
            [(int) $o['lc_card_id']]
        );
        if ($c === null) {
            return null;
        }
        $kode  = (string) $c['card_code'];
        $total = (int) round((float) $o['total_price']);
        if (!$c['is_active']) {
            return ['ok' => false, 'alasan' => 'Kartu ' . $kode . ' sedang nonaktif, stamp tidak diberikan', 'kode' => $kode];
        }
        if ($total < LOYALTY_MIN_BELANJA) {
            return ['ok' => false, 'alasan' => 'Total ' . rp($total) . ' belum mencapai ' . rp(LOYALTY_MIN_BELANJA) . ', stamp tidak diberikan', 'kode' => $kode];
        }

        $siklus = (int) $c['cycle'];
        $n      = (int) $c['stamp_count'];
        if ($n >= LOYALTY_STAMP_MAKS) {                           // kartu sebelumnya penuh: mulai kartu baru
            $siklus++;
            $n = 0;
        }
        $n++;

        $stampId = db_val(
            'INSERT INTO pbl_lc_stamps (card_id, order_id, cycle, stamp_no, order_total) VALUES (?, ?, ?, ?, ?)
             ON CONFLICT (order_id) DO NOTHING RETURNING id',
            [(int) $c['id'], $orderId, $siklus, $n, $total]
        );
        if ($stampId === null) {
            return null;
        }
        db_exec('UPDATE pbl_lc_cards SET stamp_count = ?, cycle = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?', [$n, $siklus, (int) $c['id']]);

        $reward = db_val('SELECT reward_name FROM pbl_lc_rules WHERE milestone = ?', [$n]);
        if ($reward !== null) {
            db_exec(
                'INSERT INTO pbl_lc_rewards (card_id, cycle, milestone, reward_name) VALUES (?, ?, ?, ?)
                 ON CONFLICT (card_id, cycle, milestone) DO NOTHING',
                [(int) $c['id'], $siklus, $n, (string) $reward]
            );
        }
        return ['ok' => true, 'kode' => $kode, 'nama' => (string) $c['name'], 'stamp' => $n, 'siklus' => $siklus,
                'reward' => $reward !== null ? (string) $reward : null, 'penuh' => $n >= LOYALTY_STAMP_MAKS];
    }

    /** Kalimat singkat untuk kasir setelah pembayaran lunas. */
    public static function pesanKasir(?array $r): ?string
    {
        if ($r === null) {
            return null;
        }
        if (!$r['ok']) {
            return (string) $r['alasan'];
        }
        $t = 'Stamp ke-' . $r['stamp'] . '/' . LOYALTY_STAMP_MAKS . ' untuk kartu ' . $r['kode'];
        if ($r['reward'] !== null) {
            $t .= ' — REWARD: ' . $r['reward'] . '!';
        }
        return $t;
    }

    /** Catat kartu pada pesanan yang baru dibuat (checkout customer). Gagal pun tidak menggagalkan pesanan. */
    public function lekat(int $orderId, int $cardId): void
    {
        try {
            db_exec('SAVEPOINT loyalty_lekat');
            db_exec('UPDATE pbl_orders SET lc_card_id = ? WHERE id = ?', [$cardId, $orderId]);
            db_exec('RELEASE SAVEPOINT loyalty_lekat');
        } catch (Throwable $ex) {
            error_log('[loyalty] gagal memasang kartu pada pesanan ' . $orderId . ': ' . $ex->getMessage());
            try {
                db_exec('ROLLBACK TO SAVEPOINT loyalty_lekat');
            } catch (Throwable $e2) {
                /* abaikan */
            }
        }
    }

    /**
     * Kasir memasang ($kartu != '') atau melepas ($kartu === '') kartu pada pesanan di antrean.
     * Mengembalikan ['ok' => true, 'kartu' => ringkasan|null] atau string galat.
     */
    public function pasangDiKasir(string $kodePesanan, string $kartu): array|string
    {
        $o = db_one('SELECT id, payment_status, status_order FROM pbl_orders WHERE order_code = ?', [$kodePesanan]);
        if ($o === null || $o['status_order'] === 'cancelled') {
            return 'Pesanan tidak ditemukan';
        }
        if ($o['payment_status'] === 'paid') {
            return 'Pesanan sudah lunas, kartu tidak bisa diubah dari kasir';
        }
        if ($kartu === '') {
            db_exec('UPDATE pbl_orders SET lc_card_id = NULL WHERE id = ?', [(int) $o['id']]);
            return ['ok' => true, 'kartu' => null];
        }
        $c = $this->byCode($kartu);
        if ($c === null) {
            return 'Kartu loyalty tidak ditemukan';
        }
        if (!$c['is_active']) {
            return 'Kartu ini sedang nonaktif';
        }
        db_exec('UPDATE pbl_orders SET lc_card_id = ? WHERE id = ?', [(int) $c['id'], (int) $o['id']]);
        return ['ok' => true, 'kartu' => $this->ringkas($c)];
    }

    /* ------------------------- Admin ------------------------- */

    public function semua(): array
    {
        $rows = db_all(
            'SELECT c.id, c.card_code, c.name, c.phone, c.stamp_count, c.cycle, c.is_active, c.created_at,
                    (SELECT COUNT(*) FROM pbl_lc_stamps s WHERE s.card_id = c.id) AS total_stamp,
                    (SELECT COALESCE(SUM(s.order_total), 0) FROM pbl_lc_stamps s WHERE s.card_id = c.id) AS total_belanja,
                    (SELECT MAX(s.created_at) FROM pbl_lc_stamps s WHERE s.card_id = c.id) AS terakhir,
                    (SELECT COUNT(*) FROM pbl_lc_rewards r WHERE r.card_id = c.id AND r.status = \'claimed\') AS reward_klaim
               FROM pbl_lc_cards c ORDER BY c.id DESC'
        );
        $menunggu = [];
        foreach (db_all("SELECT id, card_id, cycle, milestone, reward_name FROM pbl_lc_rewards WHERE status = 'available' ORDER BY id") as $r) {
            $menunggu[(int) $r['card_id']][] = ['id' => (int) $r['id'], 'stamp' => (int) $r['milestone'], 'siklus' => (int) $r['cycle'], 'nama' => (string) $r['reward_name']];
        }
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $out[] = [
                'id' => $id, 'kode' => (string) $r['card_code'], 'nama' => (string) $r['name'], 'hp' => (string) $r['phone'],
                'stamp' => (int) $r['stamp_count'], 'siklus' => (int) $r['cycle'], 'aktif' => (bool) $r['is_active'],
                'totalStamp' => (int) $r['total_stamp'], 'totalBelanja' => (int) round((float) $r['total_belanja']),
                'terakhir' => $r['terakhir'] !== null ? date('c', strtotime((string) $r['terakhir'])) : null,
                'dibuat' => date('c', strtotime((string) $r['created_at'])),
                'menunggu' => $menunggu[$id] ?? [], 'diklaim' => (int) $r['reward_klaim'],
            ];
        }
        return $out;
    }

    /** Angka ringkasan untuk kartu statistik di halaman admin. */
    public static function statistik(array $kartu): array
    {
        return [
            'aktif'    => count(array_filter($kartu, fn($k) => $k['aktif'])),
            'total'    => count($kartu),
            'stamp'    => array_sum(array_column($kartu, 'totalStamp')),
            'menunggu' => array_sum(array_map(fn($k) => count($k['menunggu']), $kartu)),
            'diklaim'  => array_sum(array_column($kartu, 'diklaim')),
        ];
    }

    /** Riwayat stamp & reward satu kartu (untuk panel detail). */
    public function detail(int $id): ?array
    {
        $c = $this->find($id);
        if ($c === null) {
            return null;
        }
        $stamp = [];
        foreach (db_all(
            "SELECT s.stamp_no, s.cycle, s.order_total, s.created_at, o.order_code, t.table_number
               FROM pbl_lc_stamps s
               JOIN pbl_orders o ON o.id = s.order_id
               LEFT JOIN pbl_tables t ON t.id = o.table_id
              WHERE s.card_id = ? ORDER BY s.id DESC LIMIT 60",
            [$id]
        ) as $s) {
            $stamp[] = ['no' => (int) $s['stamp_no'], 'siklus' => (int) $s['cycle'], 'total' => (int) round((float) $s['order_total']),
                        'waktu' => date('c', strtotime((string) $s['created_at'])), 'pesanan' => (string) $s['order_code'], 'meja' => (string) ($s['table_number'] ?? '-')];
        }
        $reward = [];
        foreach (db_all(
            "SELECT r.id, r.cycle, r.milestone, r.reward_name, r.status, r.claimed_at, u.full_name AS petugas
               FROM pbl_lc_rewards r LEFT JOIN pbl_users u ON u.id = r.claimed_by
              WHERE r.card_id = ? ORDER BY r.id DESC",
            [$id]
        ) as $r) {
            $reward[] = ['id' => (int) $r['id'], 'siklus' => (int) $r['cycle'], 'stamp' => (int) $r['milestone'], 'nama' => (string) $r['reward_name'],
                         'status' => (string) $r['status'], 'petugas' => (string) ($r['petugas'] ?? ''),
                         'waktu' => $r['claimed_at'] !== null ? date('c', strtotime((string) $r['claimed_at'])) : null];
        }
        return ['stamp' => $stamp, 'reward' => $reward];
    }

    public function aturanUntukAdmin(): array
    {
        $out = [];
        foreach (self::aturan() as $m => $nama) {
            $out[] = ['stamp' => $m, 'nama' => $nama];
        }
        return $out;
    }

    /** Kode kartu baru yang belum dipakai, mis. BS-K7M2QX. */
    private function kodeBaru(): string
    {
        for ($i = 0; $i < 10; $i++) {
            $kode = 'BS-' . random_code(6);
            if (db_val('SELECT 1 FROM pbl_lc_cards WHERE card_code = ?', [$kode]) === null) {
                return $kode;
            }
        }
        throw new RuntimeException('Gagal membuat kode kartu unik');
    }

    /** Tambah (id null) atau ubah kartu. Mengembalikan string galat atau null bila sukses. */
    public function simpan(?int $id, array $in): ?string
    {
        $nama  = mb_substr(trim(strip_tags((string) ($in['nama'] ?? ''))), 0, 80);
        $hp    = substr(preg_replace('/[^0-9+]/', '', (string) ($in['hp'] ?? '')) ?? '', 0, 20);
        $aktif = !array_key_exists('aktif', $in) || !empty($in['aktif']);

        if ($id === null) {
            db_exec('INSERT INTO pbl_lc_cards (card_code, name, phone, is_active) VALUES (?, ?, ?, ?)', [$this->kodeBaru(), $nama, $hp, $aktif ? 't' : 'f']);
            return null;
        }
        return db_exec(
            'UPDATE pbl_lc_cards SET name = ?, phone = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            [$nama, $hp, $aktif ? 't' : 'f', $id]
        ) > 0 ? null : 'Kartu tidak ditemukan';
    }

    /** Tandai reward sudah diambil customer. Mengembalikan string galat atau null. */
    public function klaim(int $rewardId, int $userId): ?string
    {
        $ok = db_val(
            "UPDATE pbl_lc_rewards SET status = 'claimed', claimed_by = ?, claimed_at = CURRENT_TIMESTAMP
              WHERE id = ? AND status = 'available' RETURNING id",
            [$userId > 0 ? $userId : null, $rewardId]
        );
        return $ok !== null ? null : 'Reward tidak ditemukan atau sudah diklaim';
    }

    /** Ubah nama reward untuk stamp ke-4, ke-6 dan ke-10. Reward yang sudah didapat customer tidak ikut berubah. */
    public function simpanAturan(array $in): ?string
    {
        $baru = [];
        foreach ((array) ($in['reward'] ?? []) as $m => $nama) {
            $m    = (int) $m;
            $nama = mb_substr(trim(strip_tags((string) $nama)), 0, 80);
            if ($m < 1 || $m > LOYALTY_STAMP_MAKS) {
                return 'Jumlah stamp tidak valid';
            }
            if ($nama === '') {
                return 'Nama reward stamp ke-' . $m . ' tidak boleh kosong';
            }
            $baru[$m] = $nama;
        }
        foreach ($baru as $m => $nama) {
            db_exec(
                'INSERT INTO pbl_lc_rules (milestone, reward_name) VALUES (?, ?)
                 ON CONFLICT (milestone) DO UPDATE SET reward_name = EXCLUDED.reward_name',
                [$m, $nama]
            );
        }
        return null;
    }

    /**
     * Beri stamp manual dari halaman admin untuk pesanan yang SUDAH lunas tetapi kartunya belum dipasang
     * (mis. customer lupa menunjukkan kartu). Syarat sama dengan stamp otomatis.
     */
    public function stampManual(int $cardId, string $kodePesanan): array|string
    {
        $kodePesanan = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', ltrim(trim($kodePesanan), '#')) ?? '');
        if ($kodePesanan === '') {
            return 'Isi kode pesanan (mis. dari struk)';
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $o = db_one('SELECT id, total_price, payment_status, status_order, lc_card_id FROM pbl_orders WHERE order_code = ? FOR UPDATE', [$kodePesanan]);
            $galat = null;
            if ($o === null || $o['status_order'] === 'cancelled') {
                $galat = 'Pesanan ' . $kodePesanan . ' tidak ditemukan';
            } elseif ($o['payment_status'] !== 'paid') {
                $galat = 'Pesanan belum lunas, stamp hanya untuk pesanan lunas';
            } elseif ((int) round((float) $o['total_price']) < LOYALTY_MIN_BELANJA) {
                $galat = 'Total pesanan ' . rp((int) round((float) $o['total_price'])) . ' belum mencapai ' . rp(LOYALTY_MIN_BELANJA);
            } elseif (db_val('SELECT 1 FROM pbl_lc_stamps WHERE order_id = ?', [(int) $o['id']]) !== null) {
                $galat = 'Pesanan ini sudah pernah diberi stamp';
            } elseif ($o['lc_card_id'] !== null && (int) $o['lc_card_id'] !== $cardId) {
                $galat = 'Pesanan ini terpasang pada kartu lain';
            }
            $c = $galat === null ? $this->find($cardId) : null;
            if ($galat === null && ($c === null || !$c['is_active'])) {
                $galat = $c === null ? 'Kartu tidak ditemukan' : 'Kartu ini sedang nonaktif';
            }
            if ($galat !== null) {
                $pdo->rollBack();
                return $galat;
            }
            db_exec('UPDATE pbl_orders SET lc_card_id = ? WHERE id = ?', [$cardId, (int) $o['id']]);
            $r = self::proses((int) $o['id']);
            if ($r === null || !$r['ok']) {
                $pdo->rollBack();
                return $r['alasan'] ?? 'Stamp tidak dapat diberikan';
            }
            $pdo->commit();
            return $r;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }
}
