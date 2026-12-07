<?php
declare(strict_types=1);

class Cart extends Controller {
    public function index() {
        CustomerSession::wajib();
        $cartModel = $this->model('Cart_model');
        if ($cartModel->tunaiMenunggu() && !$cartModel->batalkanTunai()) {
            $cartModel->selesaikanTunai();       // sudah dilunasi kasir: lanjut ke Status
            redirect('status');
        }

        $lines   = $cartModel->lines();
        $perMenu = [];
        foreach ($lines as $l) {
            $perMenu[$l['mid']] = ($perMenu[$l['mid']] ?? 0) + 1;
        }

        $data = [
            'layout' => 'customer', 'bodyClass' => 'wide',
            'title' => 'Keranjang', 'css' => ['cart'], 'js' => ['cart'], 'active' => 'pesanan',
            'meja' => meja(), 'lines' => $lines, 'sum' => $cartModel->summary($lines), 'perMenu' => $perMenu,
            'topTitle' => 'Keranjang Pesanan', 'topBack' => url('home'),
        ];

        $this->view('templates/header', $data);
        $this->view('cart/index', $data);
        $this->view('templates/footer', $data);
    }

    /* Endpoint JSON keranjang: POST /cart/api  (dipakai js/pages/menu.js, detail.js, cart.js) */
    public function api() {
        header('Content-Type: application/json; charset=utf-8');

        if (CustomerSession::current() === null) {
            $this->fail(401, 'Sesi meja berakhir, scan ulang QR di meja');
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->fail(405, 'Metode tidak diizinkan');
        }
        if (!csrf_ok($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            $this->fail(403, 'Token tidak valid');
        }

        $cartModel = $this->model('Cart_model');
        $menuModel = $this->model('Menu_model');
        if ($cartModel->tunaiMenunggu() && !$cartModel->batalkanTunai()) {
            $cartModel->selesaikanTunai();       // pesanan tunai sudah dilunasi: keranjang baru dimulai dari kosong
        }

        $in     = json_decode((string) file_get_contents('php://input'), true) ?: [];
        $id     = (int) ($in['id'] ?? 0);
        $lid    = (string) ($in['line'] ?? '');
        $action = (string) ($in['action'] ?? '');

        if (!in_array($action, ['add', 'update', 'remove', 'dec'], true)) {
            $this->fail(422, 'Data tidak valid');
        }

        $r    = (int) ($in['r'] ?? 0);
        $a    = array_map('intval', (array) ($in['a'] ?? []));
        $note = (string) ($in['note'] ?? '');

        switch ($action) {
            case 'add':
                $qty = max(1, min(10, (int) ($in['qty'] ?? 1)));
                $lid = '';
                for ($n = 0; $n < $qty; $n++) {          // tiap porsi = satu baris keranjang
                    $one = $cartModel->add($id, $r, $a, $note);
                    if ($one === null) {
                        break;
                    }
                    $lid = $one;
                }
                if ($lid === '') {
                    $this->fail(422, 'Pilihan tidak valid atau keranjang penuh');
                }
                break;
            case 'update':
                if (!$cartModel->update($lid, $r, $a, $note)) {
                    $this->fail(422, 'Porsi tidak ditemukan atau pilihan tidak valid');
                }
                break;
            case 'remove':
                if (!$cartModel->remove($lid)) {
                    $this->fail(404, 'Porsi tidak ditemukan');
                }
                break;
            case 'dec':
                if ($menuModel->find($id) === null) {
                    $this->fail(404, 'Menu tidak ditemukan');
                }
                $cartModel->removeLast($id);
                break;
        }

        $s = $cartModel->summary();
        echo json_encode([
            'ok'       => true,
            'id'       => $id,
            'line'     => $lid,
            'qty'      => $id > 0 ? $cartModel->qty($id) : 0,
            'items'    => $s['items'],
            'total'    => $s['subtotal'],
            'totalFmt' => rp($s['subtotal']),
            'pajakFmt' => rp($s['pajak']),
            'grandFmt' => rp($s['total']),
        ]);
    }

    /* POST /cart/voucher {action: apply|remove, kode} — pasang / lepas kode voucher pada keranjang (JSON) */
    public function voucher() {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        if (CustomerSession::current() === null) {
            $this->fail(401, 'Sesi meja berakhir, scan ulang QR di meja');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->fail(405, 'Metode tidak diizinkan');
        }
        if (!csrf_ok($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            $this->fail(403, 'Token tidak valid, muat ulang halaman');
        }

        $cartModel = $this->model('Cart_model');
        if ($cartModel->tunaiMenunggu() && !$cartModel->batalkanTunai()) {
            $this->fail(409, 'Pesanan tunai Anda sudah dilunasi kasir');
        }

        $in     = json_decode((string) file_get_contents('php://input'), true) ?: [];
        $action = (string) ($in['action'] ?? 'apply');

        /* Batasi tebak-tebakan kode: maks. 10 percobaan salah per sesi per 5 menit */
        if ($action === 'apply') {
            $now = time();
            $_SESSION['voucher_try'] = array_values(array_filter((array) ($_SESSION['voucher_try'] ?? []), fn($t) => $t > $now - 300));
            if (count($_SESSION['voucher_try']) >= 10) {
                $this->fail(429, 'Terlalu banyak percobaan kode. Tunggu beberapa menit lalu coba lagi.');
            }
            $r = $cartModel->pasangVoucher((string) ($in['kode'] ?? ''));
            if (!$r['ok']) {
                $_SESSION['voucher_try'][] = $now;
                $this->fail(422, (string) $r['error']);
            }
        } elseif ($action === 'remove') {
            $cartModel->lepasVoucher();
        } else {
            $this->fail(422, 'Data tidak valid');
        }

        $s = $cartModel->summary();
        echo json_encode([
            'ok'       => true,
            'voucher'  => $s['voucher'],
            'diskonFmt' => rp($s['diskon']),
            'pajakFmt' => rp($s['pajak']),
            'grandFmt' => rp($s['total']),
        ]);
    }

    /* POST /cart/loyalty {action: apply|remove, kode} — pasang / lepas kartu loyalty pada pesanan (JSON) */
    public function loyalty() {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        if (CustomerSession::current() === null) {
            $this->fail(401, 'Sesi meja berakhir, scan ulang QR di meja');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->fail(405, 'Metode tidak diizinkan');
        }
        if (!csrf_ok($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            $this->fail(403, 'Token tidak valid, muat ulang halaman');
        }

        $cartModel = $this->model('Cart_model');
        if ($cartModel->tunaiMenunggu() && !$cartModel->batalkanTunai()) {
            $this->fail(409, 'Pesanan tunai Anda sudah dilunasi kasir');
        }

        $in     = json_decode((string) file_get_contents('php://input'), true) ?: [];
        $action = (string) ($in['action'] ?? 'apply');

        if ($action === 'apply') {
            /* Batasi tebak-tebakan kode: maks. 10 percobaan salah per sesi per 5 menit */
            $now = time();
            $_SESSION['loyalty_try'] = array_values(array_filter((array) ($_SESSION['loyalty_try'] ?? []), fn($t) => $t > $now - 300));
            if (count($_SESSION['loyalty_try']) >= 10) {
                $this->fail(429, 'Terlalu banyak percobaan kode. Tunggu beberapa menit lalu coba lagi.');
            }
            try {
                $r = $cartModel->pasangLoyalty((string) ($in['kode'] ?? ''));
            } catch (Throwable $ex) {
                error_log('[loyalty] ' . $ex->getMessage());
                $this->fail(503, 'Fitur loyalty card belum tersedia');
            }
            if (!$r['ok']) {
                $_SESSION['loyalty_try'][] = $now;
                $this->fail(422, (string) $r['error']);
            }
        } elseif ($action === 'remove') {
            $cartModel->lepasLoyalty();
        } else {
            $this->fail(422, 'Data tidak valid');
        }

        echo json_encode(['ok' => true, 'kartu' => $cartModel->loyalty()]);
    }

    private function fail(int $code, string $msg): never {
        http_response_code($code);
        echo json_encode(['ok' => false, 'error' => $msg]);
        exit;
    }
}
