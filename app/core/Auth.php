<?php
declare(strict_types=1);

/**
 * Autentikasi staf (owner, admin, kasir, dapur, pelayan) lewat tabel pbl_users.
 * Customer TIDAK memakai kelas ini — lihat CustomerSession.
 *
 * Peran selalu dibaca ulang dari database di setiap request, jadi akun yang
 * dinonaktifkan atau diganti perannya langsung berlaku tanpa menunggu logout.
 */
class Auth
{
    public const ROLES = ['owner', 'admin', 'kasir', 'dapur', 'pelayan'];

    /** Halaman utama tiap peran setelah login. */
    private const HOME = [
        'owner'   => 'owner/report',
        'admin'   => 'admin',
        'kasir'   => 'kasir',
        'dapur'   => 'dapur',
        'pelayan' => 'pelayan',
    ];

    public const LABEL = [
        'owner'   => 'Owner',
        'admin'   => 'Admin',
        'kasir'   => 'Kasir',
        'dapur'   => 'Dapur',
        'pelayan' => 'Pelayan',
    ];

    private static bool $loaded = false;
    private static ?array $user = null;

    public static function homeFor(string $role): string
    {
        return self::HOME[$role] ?? 'login';
    }

    /** Staf yang sedang login: ['id','username','nama','role'] atau null. */
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;

        $s = $_SESSION['staff'] ?? null;
        if (!is_array($s) || !isset($s['id'], $s['seen'])) {
            return self::$user = null;
        }
        if (time() - (int) $s['seen'] > STAFF_IDLE) {
            self::clear();
            return self::$user = null;
        }
        $row = db_one(
            'SELECT id, username, full_name, role, is_active FROM pbl_users WHERE id = ?',
            [(int) $s['id']]
        );
        if ($row === null || !$row['is_active'] || !in_array($row['role'], self::ROLES, true)) {
            self::clear();
            return self::$user = null;
        }
        $_SESSION['staff']['seen'] = time();
        return self::$user = [
            'id'       => (int) $row['id'],
            'username' => (string) $row['username'],
            'nama'     => (string) $row['full_name'],
            'role'     => (string) $row['role'],
        ];
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function role(): ?string
    {
        return self::user()['role'] ?? null;
    }

    public static function id(): int
    {
        return self::user()['id'] ?? 0;
    }

    /**
     * Coba login. Mengembalikan null bila berhasil, atau pesan galat untuk ditampilkan.
     */
    public static function attempt(string $username, string $password): ?string
    {
        $username = trim($username);
        if ($username === '' || $password === '' || strlen($username) > 100 || strlen($password) > 200) {
            return 'Isi username dan kata sandi.';
        }

        $ip = client_ip();
        db_exec("DELETE FROM pbl_login_attempts WHERE attempted_at < CURRENT_TIMESTAMP - INTERVAL '1 day'");
        $gagal = (int) db_val(
            'SELECT COUNT(*) FROM pbl_login_attempts
              WHERE attempted_at > CURRENT_TIMESTAMP - make_interval(secs => ?::int)
                AND (lower(username) = lower(?) OR ip = ?)',
            [LOGIN_JENDELA, $username, $ip]
        );
        if ($gagal >= LOGIN_MAKS) {
            return 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . intdiv(LOGIN_JENDELA, 60) . ' menit.';
        }

        $row = db_one(
            'SELECT id, password, role, is_active FROM pbl_users WHERE username = ?',
            [$username]
        );

        /* Selalu jalankan password_verify agar waktu respons tidak membocorkan apakah username ada */
        $hash = $row['password'] ?? password_hash('dummy-' . random_code(8), PASSWORD_BCRYPT);
        $ok   = password_verify($password, $hash) && $row !== null;

        if (!$ok) {
            db_exec('INSERT INTO pbl_login_attempts (username, ip) VALUES (?, ?)', [mb_substr($username, 0, 100), $ip]);
            return 'Username atau kata sandi salah.';
        }
        if (!$row['is_active'] || !in_array($row['role'], self::ROLES, true)) {
            return 'Akun ini dinonaktifkan. Hubungi owner.';
        }

        if (password_needs_rehash($row['password'], PASSWORD_BCRYPT, ['cost' => 10])) {
            db_exec('UPDATE pbl_users SET password = ? WHERE id = ?',
                [password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]), (int) $row['id']]);
        }
        db_exec('DELETE FROM pbl_login_attempts WHERE lower(username) = lower(?) OR ip = ?', [$username, $ip]);
        db_exec('UPDATE pbl_users SET last_login_at = CURRENT_TIMESTAMP WHERE id = ?', [(int) $row['id']]);

        session_regenerate_id(true);
        unset($_SESSION['csrf']);
        $_SESSION['staff'] = ['id' => (int) $row['id'], 'seen' => time()];
        self::$loaded = false;
        self::$user   = null;
        return null;
    }

    public static function logout(): void
    {
        self::clear();
        session_regenerate_id(true);
        unset($_SESSION['csrf']);
    }

    private static function clear(): void
    {
        unset($_SESSION['staff']);
        self::$loaded = true;
        self::$user   = null;
    }

    /**
     * Pagar controller: hanya peran di $roles yang boleh lanjut.
     * Belum login -> halaman login. Salah peran -> 403.
     */
    public static function requireRole(array $roles): array
    {
        header('Cache-Control: no-store');
        $u = self::user();
        if ($u === null) {
            redirect('login');
        }
        if (!in_array($u['role'], $roles, true)) {
            self::deny($u);
        }
        return $u;
    }

    /** Pagar halaman: bila izin (atur Owner > Hak Akses) dimatikan untuk pengguna ini -> halaman "Akses ditolak". */
    public static function wajibIzin(string $permission): void
    {
        $u = self::user();
        if ($u === null || !self::izin($permission)) {
            self::deny($u ?? ['role' => 'customer']);
        }
    }

    private static function deny(array $u): never
    {
        http_response_code(403);
        $title     = 'Akses ditolak';
        $css       = ['menu'];
        $layout    = 'customer';
        $bodyClass = 'wide';
        $role      = $u['role'];
        $home      = self::homeFor($role);
        require __DIR__ . '/../views/templates/header.php';
        require __DIR__ . '/../views/errors/403.php';
        require __DIR__ . '/../views/templates/footer.php';
        exit;
    }

    /** Izin baru yang, bila belum punya baris sendiri, mengikuti izin lama yang setara. */
    private const IZIN_INDUK = [
        'kelola_persediaan'     => 'kelola_menu_resep',
        'kelola_varian'         => 'kelola_menu_resep',
        'lihat_monitoring_stok' => 'kelola_menu_resep',
        'kelola_voucher'        => 'kelola_menu_resep',
        'kelola_loyalty'        => 'kelola_menu_resep',
        'kelola_banner'         => 'kelola_menu_resep',
    ];

    /**
     * Izin sesuai pengaturan Owner. Owner selalu diizinkan. Urutan: (1) pengaturan per pengguna
     * (pbl_user_access), (2) pengaturan per peran (pbl_role_access), (3) bawaan: admin diizinkan,
     * peran lain tidak.
     */
    public static function izin(string $permission): bool
    {
        $u = self::user();
        if ($u === null) {
            return false;
        }
        return self::izinUntuk($u['id'], $u['role'], $permission);
    }

    /** Izin efektif untuk pengguna tertentu (dipakai halaman Hak Akses Owner). */
    public static function izinUntuk(int $userId, string $role, string $permission): bool
    {
        if ($role === 'owner') {
            return true;
        }
        $o = self::overrideUser($userId, $permission);
        if ($o !== null) {
            return $o;
        }
        return self::izinPeran($role, $permission);
    }

    /** Izin menurut peran saja (tanpa pengaturan per pengguna). */
    public static function izinPeran(string $role, string $permission): bool
    {
        if ($role === 'owner') {
            return true;
        }
        $v = db_val('SELECT allowed FROM pbl_role_access WHERE role = ? AND permission = ?', [$role, $permission]);
        if ($v === null && isset(self::IZIN_INDUK[$permission])) {
            return self::izinPeran($role, self::IZIN_INDUK[$permission]);
        }
        return $v === null ? $role === 'admin' : (bool) $v;
    }

    /** Pengaturan khusus pengguna: true / false, atau null bila mengikuti peran. */
    public static function overrideUser(int $userId, string $permission): ?bool
    {
        try {
            $v = db_val('SELECT allowed FROM pbl_user_access WHERE user_id = ? AND permission = ?', [$userId, $permission]);
        } catch (PDOException $ex) {
            return null;            // tabel belum dibuat (owner_persediaan.sql belum dijalankan)
        }
        return $v === null ? null : (bool) $v;
    }
}
