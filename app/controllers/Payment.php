<?php
declare(strict_types=1);

class Payment extends Controller {
    public function __construct() {
        CustomerSession::wajib();
    }

    public function index() {
        $cartModel = $this->model('Cart_model');
        if ($cartModel->tunaiMenunggu() && !$cartModel->batalkanTunai()) {
            $cartModel->selesaikanTunai();       // sudah dilunasi kasir: lanjut ke Status
            redirect('status');
        }

        $cart = $cartModel->summary();
        if ($cart['items'] === 0) {
            redirect('home');
        }

        /* Batas bayar dihitung di server (bukan di browser) supaya tidak reset saat halaman dimuat ulang */
        if (empty($_SESSION['pay_until'])) {
            $_SESSION['pay_until'] = time() + BATAS_BAYAR;
        }
        $sisa = max(0, (int) $_SESSION['pay_until'] - time());
        if ($sisa === 0) {
            redirect('payment/gagal');   // waktu habis (mis. halaman dibuka lagi setelah kedaluwarsa)
        }

        /* QRIS dari Mutasiku: dibuat sekali per kode ref (kode ref baru = QRIS baru) */
        $kode = ltrim($cartModel->ref(), '#');
        $q = $_SESSION['qris'] ?? null;
        if (!$q || $q['ref'] !== $kode) {
            try {
                $r = Mutasiku::buatQris($kode, (int) $cart['total']);
                $_SESSION['qris'] = ['ref' => $kode, 'url' => $r['url'], 'payment_id' => $r['payment_id'], 'total' => $r['total'], 'cek_at' => 0];
            } catch (Throwable $e) {
                /* Mutasiku bermasalah (API key belum diisi / salah, gangguan jaringan): jangan jatuhkan halaman ke error 500,
                   catat penyebab aslinya di log dan kembalikan pelanggan ke checkout supaya bisa memilih Debit / Tunai. */
                error_log('[Mutasiku] gagal membuat QRIS: ' . $e->getMessage());
                unset($_SESSION['qris'], $_SESSION['pay_until']);
                $_SESSION['bayar_flash'] = 'QRIS sedang tidak bisa dipakai. Silakan pilih Kartu Debit atau Bayar Tunai.';
                redirect('checkout');
            }
        }

        $data = [
            'layout' => 'customer', 'bodyClass' => 'wide',   // tanpa 'cols': halaman ini sudah punya grid 2 kolom sendiri (.pay-layout)
            'title' => 'Pembayaran', 'css' => ['payment'], 'js' => ['payment'],
            'meja' => meja(), 'cart' => $cart, 'ref' => $cartModel->ref(), 'sisa' => $sisa,
            'qrUrl' => $_SESSION['qris']['url'], 'qrTotal' => (int) $_SESSION['qris']['total'], 'urlCek' => url('payment/cek'),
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

    /* GET /payment/cek — dipanggil browser tiap beberapa detik: cek status bayar (webhook Mutasiku), bila sudah dibayar buat pesanan LUNAS */
    public function cek() {
        $cartModel = $this->model('Cart_model');
        $order = $cartModel->order();

        if ($cartModel->summary()['items'] === 0) {              // sudah diproses oleh panggilan sebelumnya
            $this->json(['ok' => true, 'lunas' => $order !== null && ($order['metode'] ?? '') === 'qris', 'next' => url('status')]);
        }

        $kode = ltrim($cartModel->ref(), '#');
        $q = $_SESSION['qris'] ?? null;
        if (!$q || $q['ref'] !== $kode) {
            $this->json(['ok' => true, 'lunas' => false]);
        }

        /* Sumber utama: webhook Mutasiku (Webhook::mutasiku) yang menandai baris pembayaran 'paid'. */
        $lunas = false;
        try {
            $lunas = Mutasiku::sudahLunas($kode);
            /* Cadangan bila webhook terlambat/gagal: tanya status langsung, paling sering tiap 10 detik */
            if (!$lunas && time() - (int) ($q['cek_at'] ?? 0) >= 10) {
                $_SESSION['qris']['cek_at'] = time();
                $st = Mutasiku::status((string) ($q['payment_id'] ?? ''));
                if (in_array(strtoupper((string) ($st['status'] ?? '')), ['PAID', 'COMPLETED'], true)) {
                    $lunas = Mutasiku::tandaiLunas($kode, (int) round((float) ($st['amount'] ?? $st['totalAmount'] ?? 0)));
                }
            }
        } catch (Throwable $e) {
            error_log('[Mutasiku] ' . $e->getMessage());
            $this->json(['ok' => true, 'lunas' => false]);        // gangguan sesaat: coba lagi pada polling berikutnya
        }

        /* Nominal yang dibayar harus sama dengan total keranjang saat ini (seperti pemeriksaan gross_amount pada Midtrans dulu) */
        if ($lunas && (int) db_val('SELECT amount FROM pbl_mutasiku_payments WHERE order_code = ?', [$kode]) !== (int) $cartModel->summary()['total']) {
            error_log('[Mutasiku] order ' . $kode . ' lunas tetapi total keranjang berbeda dari nominal QRIS');
            $lunas = false;
        }
        if ($lunas) {
            if (!$cartModel->checkout('qris', false, true)) {
                $this->json(['ok' => true, 'lunas' => false]);
            }
            unset($_SESSION['qris']);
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
