<?php
declare(strict_types=1);

class Checkout extends Controller {
    public function __construct() {
        CustomerSession::wajib();
    }

    public function index() {
        $cartModel = $this->model('Cart_model');
        if ($cartModel->tunaiMenunggu() && !$cartModel->batalkanTunai()) {
            $cartModel->selesaikanTunai();       // sudah dilunasi kasir: lanjut ke Status
            redirect('status');
        }

        $meja  = meja();
        $lines = $cartModel->lines();
        $sum   = $cartModel->summary($lines);
        if ($sum['items'] === 0) {
            redirect('cart');
        }
        $metode = [
            ['qris', 'qr', 'QRIS Instant', 'GoPay, OVO, ShopeePay, BCA Mobile, dll', 'Instan'],
            ['kartu', 'card', 'Kartu Debit / Kredit', 'Mesin EDC dibawa pelayan ke Meja ' . $meja, ''],
            ['tunai', 'cash', 'Bayar Tunai', 'Selesaikan transaksi langsung di kasir resto', ''],
        ];
        /* QRIS butuh server key Midtrans. Bila belum diisi, jangan tawarkan QRIS supaya pelanggan tidak
           menabrak halaman error; metode pertama yang tersisa otomatis menjadi pilihan awal. */
        if (!Midtrans::tersedia()) {
            $metode = array_values(array_filter($metode, fn($m) => $m[0] !== 'qris'));
        }

        $flash = (string) ($_SESSION['voucher_flash'] ?? '');
        unset($_SESSION['voucher_flash']);
        $bayarPesan = (string) ($_SESSION['bayar_flash'] ?? '');
        unset($_SESSION['bayar_flash']);

        $data = [
            'layout' => 'customer', 'bodyClass' => 'wide cols',
            'title' => 'Checkout', 'css' => ['cart'], 'js' => ['cart'],
            'meja' => $meja, 'lines' => $lines, 'sum' => $sum, 'metode' => $metode,
            'kartu' => $cartModel->loyalty(),
            'bayarPesan' => $bayarPesan,
            'voucherPesan' => $flash !== '' ? $flash : (string) ($sum['voucher_gagal'] ?? ''),
            'topTitle' => 'Konfirmasi Checkout', 'topBack' => url('cart'),
        ];

        $this->view('templates/header', $data);
        $this->view('checkout/index', $data);
        $this->view('templates/footer', $data);
    }
}
