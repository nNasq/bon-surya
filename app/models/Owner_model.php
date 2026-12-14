<?php
declare(strict_types=1);

class Owner_model
{
    private Kasir_model $kasir;
    private Pelayan_model $pelayan;
    private Admin_model $admin;
    private Sales_model $sales;

    public function __construct()
    {
        require_once __DIR__ . '/Kasir_model.php';
        require_once __DIR__ . '/Pelayan_model.php';
        require_once __DIR__ . '/Admin_model.php';
        require_once __DIR__ . '/Sales_model.php';
        $this->kasir   = new Kasir_model();
        $this->pelayan = new Pelayan_model();
        $this->admin   = new Admin_model();
        $this->sales   = new Sales_model();
    }

    public function user(): array
    {
        $nama = (string) (Auth::user()['nama'] ?? 'Owner');
        $ink  = '';
        foreach (array_slice(preg_split('/\s+/', trim($nama)) ?: [], 0, 2) as $w) {
            $ink .= mb_strtoupper(mb_substr($w, 0, 1));
        }
        return ['nama' => $nama, 'peran' => 'Executive Owner', 'inisial' => $ink ?: 'O'];
    }

    private static function naik(int $now, int $before): string
    {
        if ($before <= 0) {
            return $now > 0 ? '+100%' : '0%';
        }
        $p = ($now - $before) / $before * 100;
        return ($p >= 0 ? '+' : '') . number_format($p, 1, '.', '') . '%';
    }

    private static function rata(int $trx, float $jam): string
    {
        return 'Rerata ' . (int) round($trx / max(1.0, $jam)) . ' pesanan / jam';
    }

    /** Laporan per periode. Batang: hari/minggu = omzet 7 hari terakhir (jt), bulan = per minggu (jt), tahun = per bulan (miliar). */
    public function laporan(): array
    {
        $S     = fn(DateTimeInterface $d) => Sales_model::ts($d);
        $today = new DateTimeImmutable('today');
        $besok = $today->modify('+1 day');
        $nama  = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

        /* 7 hari terakhir */
        $mulai7 = $today->modify('-6 days');
        $hari   = $this->sales->perHari($S($mulai7), $S($besok));
        $bars7 = []; $label7 = [];
        for ($d = $mulai7; $d < $besok; $d = $d->modify('+1 day')) {
            $bars7[]  = round(($hari[$d->format('Y-m-d')] ?? 0) / 1000000, 1);
            $label7[] = $nama[(int) $d->format('w')];
        }

        [$oH, $tH]   = $this->sales->ringkas($S($today), $S($besok));
        [$oK]        = $this->sales->ringkas($S($today->modify('-1 day')), $S($today));
        [$oM, $tM]   = $this->sales->ringkas($S($mulai7), $S($besok));
        [$oMp]       = $this->sales->ringkas($S($today->modify('-13 days')), $S($mulai7));
        $jamBuka     = (float) max(1, (int) date('G') - 7);          // asumsi buka sekitar 07.00

        /* bulan ini per minggu */
        $awalB = $today->modify('first day of this month');
        $akhirB = $awalB->modify('+1 month');
        $mg = [1 => 0, 2 => 0, 3 => 0, 4 => 0];
        foreach ($this->sales->perHari($S($awalB), $S($akhirB)) as $tgl => $v) {
            $mg[min(4, intdiv((int) substr($tgl, 8, 2) - 1, 7) + 1)] += $v;
        }
        [$oB, $tB]  = $this->sales->ringkas($S($awalB), $S($akhirB));
        [$oBp]      = $this->sales->ringkas($S($awalB->modify('-1 month')), $S($awalB));
        $hariBulan  = max(1, (int) $today->format('j'));

        /* tahun ini per bulan */
        $tahun = (int) $today->format('Y');
        $bln   = $this->sales->perBulan($tahun);
        $barsT = [];
        for ($m = 1; $m <= 12; $m++) {
            $barsT[] = round(($bln[$m] ?? 0) / 1000000000, 2);
        }
        $awalT = new DateTimeImmutable($tahun . '-01-01');
        [$oT, $tT] = $this->sales->ringkas($S($awalT), $S($awalT->modify('+1 year')));
        $awalTp = $awalT->modify('-1 year');
        [$oTp]  = $this->sales->ringkas($S($awalTp), $S($awalT));

        return [
            'hari'   => ['omzet' => $oH, 'naik' => self::naik($oH, $oK), 'trx' => $tH, 'rata' => self::rata($tH, $jamBuka), 'bars' => $bars7, 'label' => $label7],
            'minggu' => ['omzet' => $oM, 'naik' => self::naik($oM, $oMp), 'trx' => $tM, 'rata' => self::rata($tM, 7 * 14), 'bars' => $bars7, 'label' => $label7],
            'bulan'  => ['omzet' => $oB, 'naik' => self::naik($oB, $oBp), 'trx' => $tB, 'rata' => self::rata($tB, $hariBulan * 14), 'bars' => array_map(fn($v) => round($v / 1000000, 1), array_values($mg)), 'label' => ['Mg 1', 'Mg 2', 'Mg 3', 'Mg 4']],
            'tahun'  => ['omzet' => $oT, 'naik' => self::naik($oT, $oTp), 'trx' => $tT, 'rata' => self::rata($tT, max(1, (int) $today->format('z') + 1) * 14.0), 'bars' => $barsT, 'label' => ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des']],
        ];
    }

    /** 5 transaksi lunas terbaru: [ref, jam, meja, metode, total] */
    public function transaksi(): array
    {
        $nama = ['qris' => label_metode('qris'), 'card' => label_metode('card'), 'cash' => label_metode('cash')];
        return array_map(fn($r) => [
            '#' . $r['order_code'], date('H:i', (int) strtotime($r['paid_at'])) . ' WIB',
            'Meja ' . ($r['table_number'] ?? '-'), $nama[$r['payment_method']] ?? $r['payment_method'], (int) $r['amount'],
        ], db_all(
            "SELECT o.order_code, t.table_number, p.payment_method, (p.amount_paid - p.change_amount) AS amount, p.paid_at
               FROM pbl_payments p
               JOIN pbl_orders o ON o.id = p.order_id
               LEFT JOIN pbl_tables t ON t.id = o.table_id
              WHERE p.payment_status = 'paid'
              ORDER BY p.paid_at DESC LIMIT 5"
        ));
    }

    public const PERIODE = ['hari' => 'Hari Ini', 'minggu' => '7 Hari Terakhir', 'bulan' => 'Bulan Ini', 'tahun' => 'Tahun Ini'];

    /** Data lengkap untuk cetak laporan satu periode (hari|minggu|bulan|tahun): ringkasan, kanal bayar, kategori, rincian per hari, semua transaksi lunas. */
    public function cetak(string $r): array
    {
        $r     = isset(self::PERIODE[$r]) ? $r : 'hari';
        $today = new DateTimeImmutable('today');
        $besok = $today->modify('+1 day');
        $bulan = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $tgl   = fn(DateTimeInterface $d) => (int) $d->format('j') . ' ' . $bulan[(int) $d->format('n') - 1] . ' ' . $d->format('Y');

        switch ($r) {
            case 'minggu': $dari = $today->modify('-6 days');                $sampai = $besok;                       $lalu = $dari->modify('-7 days'); break;
            case 'bulan':  $dari = $today->modify('first day of this month'); $sampai = $dari->modify('+1 month');    $lalu = $dari->modify('-1 month'); break;
            case 'tahun':  $dari = new DateTimeImmutable($today->format('Y') . '-01-01'); $sampai = $dari->modify('+1 year'); $lalu = $dari->modify('-1 year'); break;
            default:       $dari = $today;                                    $sampai = $besok;                       $lalu = $today->modify('-1 day');
        }
        $akhirTampil = $sampai->modify('-1 day');
        $S = fn(DateTimeInterface $d) => Sales_model::ts($d);

        [$omzet, $trx] = $this->sales->ringkas($S($dari), $S($sampai));
        [$omzetLalu]   = $this->sales->ringkas($S($lalu), $S($dari));

        /* rincian per hari (tahun: per bulan) */
        $rincian = [];
        if ($r === 'tahun') {
            $bln = $this->sales->perBulan((int) $dari->format('Y'));
            foreach ($bulan as $i => $nm) {
                if (isset($bln[$i + 1])) {
                    $rincian[] = [$nm, $bln[$i + 1]];
                }
            }
        } else {
            $hari = $this->sales->perHari($S($dari), $S($sampai));
            for ($d = $dari; $d < $sampai; $d = $d->modify('+1 day')) {
                $rincian[] = [$tgl($d), $hari[$d->format('Y-m-d')] ?? 0];
            }
        }

        $trans = array_map(fn($x) => [
            '#' . $x['order_code'], date('d/m/Y H:i', (int) strtotime($x['paid_at'])),
            $x['table_number'] !== null ? 'Meja ' . $x['table_number'] : '-',
            implode(' + ', array_map('label_metode', array_filter(explode(',', (string) $x['metode'])))) ?: '-',
            (int) $x['total_price'],
        ], db_all(
            "SELECT o.order_code, o.paid_at, o.total_price, t.table_number,
                    (SELECT string_agg(DISTINCT p.payment_method, ',') FROM pbl_payments p WHERE p.order_id = o.id AND p.payment_status = 'paid') AS metode
               FROM pbl_orders o LEFT JOIN pbl_tables t ON t.id = o.table_id
              WHERE o.payment_status = 'paid' AND o.paid_at >= ? AND o.paid_at < ?
              ORDER BY o.paid_at DESC LIMIT 5000",
            [$S($dari), $S($sampai)]
        ));

        return [
            'kunci' => $r, 'judul' => self::PERIODE[$r],
            'rentang' => $dari == $akhirTampil ? $tgl($dari) : $tgl($dari) . ' – ' . $tgl($akhirTampil),
            'omzet' => $omzet, 'trx' => $trx, 'rata' => $trx > 0 ? intdiv($omzet, $trx) : 0, 'naik' => self::naik($omzet, $omzetLalu),
            'kanal' => $this->sales->kanal($S($dari), $S($sampai)), 'kategori' => $this->sales->kategori($S($dari), $S($sampai)),
            'rincian' => $rincian, 'trans' => $trans,
            'dicetak' => date('d/m/Y H:i') . ' WIB', 'oleh' => (string) (Auth::user()['nama'] ?? 'Owner'),
        ];
    }

    /** Daftar staf (selain owner) dari pbl_users. */
    public function staf(): array
    {
        $kode  = ['admin' => 'STF', 'kasir' => 'KSR', 'dapur' => 'KDN', 'pelayan' => 'FLR'];
        $tugas = [
            'admin'   => 'Supervisi operasional harian, menu, promo, dan analisis penjualan',
            'kasir'   => 'Menangani pembayaran, split bill, dan tutup shift',
            'dapur'   => 'Mengelola tiket masak (KDS) dan ketersediaan stok menu',
            'pelayan' => 'Mengantar pesanan dan menanggapi panggilan meja',
        ];
        $label = ['admin' => 'Admin Operasional', 'kasir' => 'Kasir', 'dapur' => 'Dapur', 'pelayan' => 'Waiters'];

        return array_map(function ($u) use ($kode, $tugas, $label) {
            $aktif = (bool) $u['is_active'];
            $row = [
                'id' => (int) $u['id'], 'nama' => (string) $u['full_name'], 'username' => (string) $u['username'], 'aktif' => $aktif, 'kode' => $kode[$u['role']] . '-' . str_pad((string) $u['id'], 3, '0', STR_PAD_LEFT),
                'peran' => $u['role'] === 'pelayan' ? 'waiters' : (string) $u['role'], 'role' => (string) $u['role'],
                'label' => $label[$u['role']], 'tugas' => $aktif ? $tugas[$u['role']] : 'Akun dinonaktifkan, akses sistem ditangguhkan',
                'online' => $aktif && $u['masuk'] !== null && (time() - (int) strtotime($u['masuk'])) < STAFF_IDLE,
            ];
            if (!$aktif) {
                $row['nonaktif'] = true;
            }
            return $row;
        }, db_all(
            "SELECT id, username, full_name, role, is_active, last_login_at AS masuk
               FROM pbl_users WHERE role <> 'owner'
              ORDER BY CASE role WHEN 'admin' THEN 1 WHEN 'kasir' THEN 2 WHEN 'dapur' THEN 3 ELSE 4 END, full_name"
        ));
    }

    public function peran(): array
    {
        return ['admin' => 'Admin Operasional', 'kasir' => 'Kasir', 'dapur' => 'Dapur', 'waiters' => 'Waiters'];
    }

    public function kendali(): array
    {
        $a = db_one('SELECT COUNT(*) FILTER (WHERE is_active) AS aktif, COUNT(*) FILTER (WHERE NOT is_active) AS mati FROM pbl_users');
        /* Staf (selain owner) yang login dalam masa sesi STAFF_IDLE: sama dengan penanda "online" di tabel karyawan */
        $s = db_one(
            "SELECT COUNT(*) FILTER (WHERE last_login_at > CURRENT_TIMESTAMP - make_interval(secs => ?::int)) AS online,
                    COUNT(*) FILTER (WHERE last_login_at IS NULL) AS baru,
                    COUNT(*) AS total
               FROM pbl_users WHERE is_active AND role <> 'owner'",
            [STAFF_IDLE]
        );
        return [
            'akun' => $a['aktif'] . ' Akun', 'akunKet' => $a['mati'] . ' akun nonaktif',
            'online' => $s['online'] . ' Staf', 'onlineKet' => 'dari ' . $s['total'] . ' staf aktif',
            'baru' => $s['baru'] . ' Akun', 'baruKet' => 'staf aktif yang belum pernah login',
        ];
    }

    /** kunci => [label, ikon, sudah diberlakukan di controller?] */
    public const IZIN = [
        'audit_laporan'         => ['Audit Finansial & Laporan', 'home', true],
        'override_diskon_void'  => ['Override Diskon & Void Struk', 'basket', false],
        'kelola_menu_resep'     => ['Kelola Menu & Resep HPP', 'book', true],
        'kelola_persediaan'     => ['Kelola Persediaan (stok menu)', 'box', true],
        'kelola_varian'         => ['Atur Ketersediaan Varian & Add-ons', 'sliders', true],
        'lihat_monitoring_stok' => ['Lihat Monitoring Stok', 'eye', true],
        'kelola_voucher'        => ['Kelola Kode Voucher', 'tag', true],
        'kelola_loyalty'        => ['Kelola Loyalty Card (stamp & reward)', 'star', true],
        'kelola_banner'         => ['Kelola Banner Promo (halaman menu)', 'gift', true],
        'kasir_tutup_shift'     => ['Kasir & Tutup Shift Harian', 'register', false],
        'kds_status_masak'      => ['KDS Dapur & Status Antrean Masak', 'pot', true],
    ];


    /** Peran yang boleh ditetapkan owner ke karyawan (owner sendiri tidak bisa dibuat/diubah lewat sini). */
    public const PERAN_STAF = ['admin', 'kasir', 'dapur', 'pelayan'];

    /** Ringkasan jumlah akun, dipakai untuk menyegarkan kartu statistik tanpa memuat ulang halaman. */
    public function hitungAkun(): array
    {
        $a = db_one('SELECT COUNT(*) FILTER (WHERE is_active) AS aktif, COUNT(*) FILTER (WHERE NOT is_active) AS mati FROM pbl_users');
        return ['akun' => $a['aktif'] . ' Akun', 'akunKet' => $a['mati'] . ' akun nonaktif'];
    }

    /** Aktifkan / nonaktifkan akun karyawan. Berlaku langsung: Auth membaca ulang is_active di setiap request. */
    public function setAktif(int $userId, bool $aktif): ?string
    {
        $u = db_one('SELECT id, role FROM pbl_users WHERE id = ?', [$userId]);
        if ($u === null) {
            return 'Karyawan tidak ditemukan';
        }
        if ($u['role'] === 'owner' || $userId === Auth::id()) {
            return 'Akun owner tidak bisa dinonaktifkan';
        }
        db_exec('UPDATE pbl_users SET is_active = ? WHERE id = ?', [$aktif ? 'true' : 'false', $userId]);
        return null;
    }

    /** Tetapkan peran karyawan. Izin khusus per pengguna tetap dipertahankan; izin lain mengikuti peran baru. */
    public function setPeran(int $userId, string $role): ?string
    {
        if (!in_array($role, self::PERAN_STAF, true)) {
            return 'Peran tidak dikenal';
        }
        $u = db_one('SELECT id, role FROM pbl_users WHERE id = ?', [$userId]);
        if ($u === null) {
            return 'Karyawan tidak ditemukan';
        }
        if ($u['role'] === 'owner' || $userId === Auth::id()) {
            return 'Peran owner tidak bisa diubah';
        }
        db_exec('UPDATE pbl_users SET role = ? WHERE id = ?', [$role, $userId]);
        return null;
    }

    /** Tambah karyawan baru. Mengembalikan null bila berhasil, atau pesan galat. */
    public function tambahStaf(string $nama, string $username, string $password, string $role): ?string
    {
        $nama     = trim($nama);
        $username = strtolower(trim($username));
        if (mb_strlen($nama) < 2 || mb_strlen($nama) > 100) {
            return 'Nama lengkap 2–100 karakter';
        }
        if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
            return 'Username 3–50 karakter: huruf kecil, angka, titik, strip, atau garis bawah';
        }
        if (strlen($password) < 8 || strlen($password) > 200) {
            return 'Kata sandi minimal 8 karakter';
        }
        if (!in_array($role, self::PERAN_STAF, true)) {
            return 'Pilih peran karyawan';
        }
        if (db_val('SELECT 1 FROM pbl_users WHERE lower(username) = ?', [$username]) !== null) {
            return 'Username sudah dipakai';
        }
        db_exec(
            'INSERT INTO pbl_users (username, password, full_name, role, is_active) VALUES (?, ?, ?, ?, true)',
            [$username, password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]), $nama, $role]
        );
        return null;
    }

    /** Ubah nama & peran karyawan; kata sandi diganti hanya bila diisi. */
    public function ubahStaf(int $userId, string $nama, string $role, string $password): ?string
    {
        $nama = trim($nama);
        if (mb_strlen($nama) < 2 || mb_strlen($nama) > 100) {
            return 'Nama lengkap 2–100 karakter';
        }
        if ($password !== '' && (strlen($password) < 8 || strlen($password) > 200)) {
            return 'Kata sandi baru minimal 8 karakter';
        }
        $err = $this->setPeran($userId, $role);
        if ($err !== null) {
            return $err;
        }
        db_exec('UPDATE pbl_users SET full_name = ? WHERE id = ?', [$nama, $userId]);
        if ($password !== '') {
            db_exec('UPDATE pbl_users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]), $userId]);
        }
        return null;
    }
}
