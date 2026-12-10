<?php
declare(strict_types=1);

class Payment extends Controller {
    public function __construct() {
        CustomerSession::wajib();
    }

    public function index() {
        $cartModel = $this->model('Cart_model');
        $qris      = $this->model('Qris_model');

        $order = $cartModel->tunaiMenunggu();
        if ($order !== null && ($order['metode'] ?? '') !== 'qris') {
            if (!$cartModel->batalkanTunai()) {
                $cartModel->selesaikanTunai();
                redirect('status');
            }
            $order = null;
        }
        if ($order === null) {
            if ($cartModel->summary()['items'] === 0) {
                redirect('home');
            }
            $_SESSION['pay_until'] = time() + BATAS_BAYAR;
            $cartModel->checkout('qris', true);          // pesanan BELUM LUNAS: langsung terlihat di kasir
            if ($cartModel->tunaiMenunggu() === null) {
                redirect('checkout');
            }
            redirect('payment');
        }
        if (($cartModel->progress((int) $order['id'])['bayar'] ?? '') === 'paid') {
            $cartModel->selesaikanTunai();
            redirect('status');
        }
        $sisa = max(0, (int) ($_SESSION['pay_until'] ?? 0) - time());
        if ($sisa === 0) {
            redirect('payment/gagal');
        }

        try {
            $q = $qris->qr((int) $order['id'], ltrim($order['ref'], '#'), (int) $order['sum']['total']);
        } catch (Throwable $e) {
            error_log('[Midtrans] gagal membuat QRIS: ' . $e->getMessage());
            $cartModel->batalkanTunai();
            unset($_SESSION['pay_until']);
            $_SESSION['bayar_flash'] = 'QRIS sedang tidak bisa dipakai. Silakan pilih Kartu Debit atau Bayar Tunai.';
            redirect('checkout');
        }

        $data = [
            'layout' => 'customer', 'bodyClass' => 'wide',
            'title' => 'Pembayaran', 'css' => ['payment'], 'js' => ['payment'],
            'meja' => meja(), 'cart' => $order['sum'], 'ref' => $order['ref'], 'sisa' => $sisa,
            'qrUrl' => $q['qr_url'], 'qrTotal' => (int) $q['amount'], 'urlCek' => url('payment/cek'),
        ];

        $this->view('templates/header', $data);
        $this->view('payment/index', $data);
        $this->view('templates/footer', $data);
    }

    /**
     * GET /payment/tunai — pelanggan memilih Bayar Tunai.
     * Pesanan LANGSUNG dicatat (belum lunas) supaya muncul di antrean kasir dengan kode ref yang ditampilkan di sini.
     * Dapur baru memprosesnya setelah kasir menandai lunas. Pelanggan bisa membatalkan dengan mengganti metode.
     */
    public function tunai() {
        $cartModel = $this->model('Cart_model');

        $order = $cartModel->tunaiMenunggu();
        if ($order !== null && ($order['metode'] ?? '') !== 'tunai') {
            if (!$cartModel->batalkanTunai()) {      // ganti dari Debit ke Tunai: batalkan pesanan debit (kecuali sudah dilunasi)
                $cartModel->selesaikanTunai();
                redirect('status');
            }
            $order = null;
        }
        if ($order === null) {
            if ($cartModel->summary()['items'] === 0) {
                redirect('home');
            }
            $cartModel->checkout('tunai', true);
            if ($cartModel->tunaiMenunggu() === null) {
                redirect('checkout');            // gagal membuat pesanan
            }
            redirect('payment/tunai');           // PRG: muat ulang halaman tidak membuat pesanan ganda
        }

        $csrf = csrf_token();
        $data = [
            'layout' => 'customer', 'bodyClass' => 'wide',
            'title' => 'Bayar Tunai', 'css' => ['payment', 'tunai'], 'js' => ['tunai'],
            'meja' => meja(), 'cart' => $order['sum'], 'ref' => $order['ref'],
            'urlLanjut' => url('status/paid', ['metode' => 'tunai', 'csrf' => $csrf]),
            'urlKartu'  => url('payment/debit'),
            'urlCek'    => url('status/progres'),
        ];

        $this->view('templates/header', $data);
        $this->view('payment/tunai', $data);
        $this->view('templates/footer', $data);
    }

    /**
     * GET /payment/debit — pelanggan memilih Kartu Debit.
     * Pesanan LANGSUNG dicatat dengan status BELUM LUNAS (pending) dan sebuah panggilan meja 'card_payment' dibuat,
     * sehingga pelayan & kasir mendapat notifikasi "Meja X bayar debit" lalu datang ke meja membawa mesin EDC.
     * Dapur baru memprosesnya setelah pelayan/kasir mengonfirmasi lunas. Pelanggan bisa membatalkan dengan mengganti metode.
     */
    public function debit() {
        $cartModel = $this->model('Cart_model');

        $order = $cartModel->tunaiMenunggu();
        if ($order !== null && ($order['metode'] ?? '') !== 'kartu') {
            if (!$cartModel->batalkanTunai()) {      // ganti dari Tunai ke Debit: batalkan pesanan tunai (kecuali sudah dilunasi)
                $cartModel->selesaikanTunai();
                redirect('status');
            }
            $order = null;
        }
        if ($order === null) {
            if ($cartModel->summary()['items'] === 0) {
                redirect('home');
            }
            $cartModel->checkout('kartu', true);
            if ($cartModel->tunaiMenunggu() === null) {
                redirect('checkout');            // gagal membuat pesanan (mis. voucher tidak berlaku)
            }
            redirect('payment/debit');           // PRG: muat ulang halaman tidak membuat pesanan ganda
        }

        $csrf = csrf_token();
        $data = [
            'layout' => 'customer', 'bodyClass' => 'wide',
            'title' => 'Bayar Debit', 'css' => ['payment', 'tunai'], 'js' => ['tunai'],
            'meja' => meja(), 'cart' => $order['sum'], 'ref' => $order['ref'],
            'urlLanjut' => url('status/paid', ['metode' => 'kartu', 'csrf' => $csrf]),
            'urlTunai'  => url('payment/tunai'),
            'urlCek'    => url('status/progres'),
        ];

        $this->view('templates/header', $data);
        $this->view('payment/debit', $data);
        $this->view('templates/footer', $data);
    }

    /**
     * GET /payment/gagal — pembayaran QRIS gagal karena batas waktu habis.
     * Sesi TIDAK dihapus: nomor meja dan isi keranjang tetap, pelanggan tinggal memilih langkah berikutnya.
     */
    public function gagal() {
        $cartModel = $this->model('Cart_model');
        $until = (int) ($_SESSION['pay_until'] ?? 0);
        $o = $cartModel->tunaiMenunggu();
        if ($o !== null && ($o['metode'] ?? '') === 'qris' && $until > 0 && $until <= time() && !$cartModel->batalkanTunai()) {
            $cartModel->selesaikanTunai();       // ternyata dibayar di detik terakhir
            redirect('status');
        }
        $cart = $cartModel->summary();
        if ($cart['items'] === 0) {
            redirect('home');
        }
        $until = (int) ($_SESSION['pay_until'] ?? 0);
        if ($until === 0 || $until > time()) {
            redirect('payment');         // belum ada / belum kedaluwarsa: tidak ada yang gagal
        }

        $data = [
            'layout' => 'customer', 'bodyClass' => '',
            'title' => 'Pembayaran Gagal', 'css' => ['payment'], 'js' => [],
            'meja' => meja(), 'cart' => $cart, 'ref' => $cartModel->ref(),
            'urlBaru'  => url('payment/perbarui', ['csrf' => csrf_token()]),
            'urlTunai' => url('payment/tunai'),
        ];
        $this->view('templates/header', $data);
        $this->view('payment/gagal', $data);
        $this->view('templates/footer', $data);
    }

    /**
     * POST /payment/simulasi — HANYA sandbox. Tombol "Simulasi Bayar": server menjalankan simulator Midtrans di belakang layar
     * (pelanggan tidak pindah halaman), transaksi benar-benar settlement di Midtrans, lalu pesanan dilunasi lewat jalur
     * yang sama dengan pembayaran asli (Qris_model::sinkron) dan pelanggan diarahkan ke live tracking (/status).
     */
    public function simulasi() {
        $this->postJson();
        if (!Midtrans::modeSandbox()) {
            $this->json(['ok' => false, 'error' => 'Simulasi hanya tersedia di mode sandbox'], 403);
        }
        $cartModel = $this->model('Cart_model');
        $order = $cartModel->order();
        if ($order === null || ($order['metode'] ?? '') !== 'qris') {
            $this->json(['ok' => false, 'error' => 'Tidak ada pesanan QRIS yang menunggu pembayaran'], 409);
        }
        $oid = (int) $order['id'];
        $qris = $this->model('Qris_model');

        $row = db_one("SELECT mt_order_id, qr_url FROM pbl_midtrans_payments WHERE order_id = ? AND status = 'pending' ORDER BY created_at DESC LIMIT 1", [$oid]);
        if ($row !== null) {
            try {
                Midtrans::simulasiQris((string) $row['qr_url'], (string) $row['mt_order_id']);
                $qris->sinkron((string) $row['mt_order_id']);
            } catch (Throwable $e) {
                error_log('[Midtrans] simulasi: ' . $e->getMessage());
                $this->json(['ok' => false, 'error' => 'Simulasi gagal: ' . $e->getMessage()], 502);
            }
        }
        if (($cartModel->progress($oid)['bayar'] ?? '') !== 'paid') {
            $this->json(['ok' => false, 'error' => 'Simulator Midtrans belum mengonfirmasi pembayaran. Coba lagi, atau pakai simulator manual di bawah.'], 502);
        }
        if (!empty($order['menunggu'])) {
            $cartModel->selesaikanTunai();
        }
        $this->json(['ok' => true, 'next' => url('status')]);
    }

    /* GET /payment/cek — dipolling halaman QRIS tiap 3 detik */
    public function cek() {
        $cartModel = $this->model('Cart_model');
        $order = $cartModel->order();
        if ($order === null || ($order['metode'] ?? '') !== 'qris') {
            $this->json(['ok' => true, 'lunas' => false]);
        }
        $this->model('Qris_model')->sinkronPending((int) $order['id']);
        $lunas = ($cartModel->progress((int) $order['id'])['bayar'] ?? '') === 'paid';
        if ($lunas && !empty($order['menunggu'])) {
            $cartModel->selesaikanTunai();
        }
        $this->json(['ok' => true, 'lunas' => $lunas, 'next' => url('status')]);
    }

    /* GET /payment/perbarui?csrf=... — waktu habis: QRIS lama hangus, buat QRIS baru (kode ref baru + batas waktu baru) */
    public function perbarui() {
        if (!csrf_ok($_GET['csrf'] ?? null)) {
            redirect('checkout');
        }
        unset($_SESSION['ref'], $_SESSION['pay_until'], $_SESSION['qris']);
        redirect('payment');
    }
}
