<?php
declare(strict_types=1);

/* Login untuk kelima role staf: owner, admin, kasir, dapur, pelayan.
 * Satu form; peran dibaca dari database lalu diarahkan ke halaman masing-masing. */
class Login extends Controller {
    /* /login — GET tampil form, POST proses login */
    public function index() {
        header('Cache-Control: no-store');
        if (Auth::check()) {
            redirect(Auth::homeFor((string) Auth::role()));
        }

        $err      = null;
        $username = '';
        if (is_post()) {
            $username = mb_substr(trim((string) ($_POST['username'] ?? '')), 0, 100);
            if (!csrf_ok($_POST['csrf'] ?? null)) {
                $err = 'Sesi tidak valid, muat ulang halaman lalu coba lagi.';
            } else {
                $err = Auth::attempt($username, (string) ($_POST['password'] ?? ''));
                if ($err === null) {
                    redirect(Auth::homeFor((string) Auth::role()));
                }
            }
        }

        $data = [
            'layout' => 'login', 'bodyClass' => 'lg',
            'title' => 'Masuk Staf', 'css' => ['login'], 'js' => ['login'],
            'err' => $err, 'username' => $username,
            'keluar' => isset($_GET['keluar']),
            'peran' => [
                ['Owner',   'Laporan periode, persediaan, hak akses', 'owner'],
                ['Admin',   'Data menu, analisis penjualan, promo, meja', 'admin'],
                ['Kasir',   'Antrean pembayaran dan ringkasan shift',   'kasir'],
                ['Dapur',   'Antrean masak dan stok menu',              'dapur'],
                ['Pelayan', 'Denah meja, antar pesanan, panggilan meja', 'pelayan'],
            ],
            'akunDev' => APP_DEBUG ? [['owner', 'password123'], ['admin', 'password123'], ['kasir', 'password123'], ['dapur', 'password123'], ['pelayan', 'password123']] : [],
        ];

        $this->view('templates/header', $data);
        $this->view('login/index', $data);
        $this->view('templates/footer', $data);
    }

    /* POST /login/logout — keluar (wajib POST + token CSRF) */
    public function logout() {
        if (is_post() && csrf_ok($_POST['csrf'] ?? null)) {
            Auth::logout();
            redirect('login', ['keluar' => 1]);
        }
        redirect('login');
    }
}
