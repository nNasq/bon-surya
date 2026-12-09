<?php
declare(strict_types=1);

class Status extends Controller {
    public function __construct() {
        /* Endpoint JSON dijawab 401 (bukan dialihkan ke halaman HTML) bila sesi meja habis */
        if (CustomerSession::current() === null && in_array(trim((string) ($_GET['url'] ?? ''), '/'), ['status/panggil', 'status/progres'], true)) {
            $this->json(['ok' => false, 'error' => 'Sesi meja berakhir, scan ulang QR di meja'], 401);
        }
        CustomerSession::wajib();
    }

    public function index() {
        $cartModel = $this->model('Cart_model');
        $order = $cartModel->order();
        $prog  = $order ? $cartModel->progress((int) $order['id']) : null;

        $data = [
            'layout' => 'customer', 'bodyClass' => 'wide cols',
            'title' => 'Status Pesanan', 'css' => ['status', 'menu'], 'js' => ['status'], 'active' => 'status',
            'meja' => meja(), 'order' => $order, 'prog' => $prog,
            'label' => ['qris' => 'QRIS', 'kartu' => 'Debit', 'tunai' => 'Tunai'],
        ];

        $this->view('templates/header', $data);
        $this->view('status/index', $data);
        $this->view('templates/footer', $data);
    }

    /* GET /status/struk — struk digital pesanan yang sudah LUNAS (bisa dicetak / disimpan sebagai PDF) */
    public function struk() {
        $cart  = $this->model('Cart_model');
        $order = $cart->order();
        $s     = $order ? $cart->struk((int) $order['id']) : null;
        if ($s === null || $s['bayar'] !== 'paid') {
            redirect('status');          // belum ada pesanan / belum lunas: struk belum tersedia
        }

        $data = [
            'layout' => 'customer', 'bodyClass' => '',
            'title' => 'Struk Digital', 'css' => ['status', 'struk'], 'js' => ['struk'], 'active' => 'status',
            's' => $s,
        ];
        $this->view('templates/header', $data);
        $this->view('status/struk', $data);
        $this->view('templates/footer', $data);
    }

    /* GET /status/split — kalkulator patungan untuk pesanan yang sudah masuk (keranjang sudah kosong, jadi data dari pesanan) */
    public function split() {
        $order = $this->model('Cart_model')->order();
        if ($order === null || empty($order['lines'])) {
            redirect('status');          // belum ada pesanan aktif
        }
        $sum   = $order['sum'];
        $lines = $order['lines'];

        $data = [
            'layout' => 'customer', 'bodyClass' => 'wide cols',
            'title' => 'Split Bill', 'css' => ['payment', 'split'], 'js' => ['split'], 'active' => 'status',
            'meja' => meja(), 'sum' => $sum,
            'splitData' => [
                'n' => 4, 'total' => $sum['total'], 'pajak' => PAJAK_SERVIS,
                'lines' => array_map(fn($l) => ['n' => $l['qty'] . '× ' . $l['m']['nama'], 'sum' => $l['sum']], $lines),
            ],
        ];

        $this->view('templates/header', $data);
        $this->view('status/split', $data);
        $this->view('templates/footer', $data);
    }

    /* GET /status/progres — dipolling status.js; halaman dimuat ulang bila tahap berubah */
    public function progres() {
        $order = $this->model('Cart_model')->order();
        $p = $order ? $this->model('Cart_model')->progress((int) $order['id']) : null;
        $this->json(['ok' => true, 'stage' => $p['stage'] ?? 0, 'bayar' => $p['bayar'] ?? '']);
    }

    /* POST /status/panggil {reason: help|bill|cash_payment} — pelanggan hanya memanggil PELAYAN */
    public function panggil() {
        $in = $this->postJson();
        $reason = in_array($in['reason'] ?? '', ['help', 'bill', 'cash_payment'], true) ? $in['reason'] : 'help';
        $cs = CustomerSession::current();

        if ((int) db_val("SELECT COUNT(*) FROM pbl_table_calls WHERE table_id = ? AND status = 'open'", [$cs['table_id']]) > 0) {
            $this->json(['ok' => true, 'dup' => true]);            // sudah ada panggilan terbuka: jangan menumpuk
        }
        $order = $this->model('Cart_model')->order();
        db_exec(
            'INSERT INTO pbl_table_calls (table_id, session_id, order_id, reason) VALUES (?, ?, ?, ?)',
            [$cs['table_id'], $cs['id'], $order ? (int) $order['id'] : null, $reason]
        );
        $this->json(['ok' => true, 'dup' => false]);
    }

    /* /status/paid?metode=qris&csrf=... — kirim pesanan (sementara, sebelum ada payment gateway) lalu ke Status.
     * Mengubah data lewat GET, jadi wajib membawa token CSRF supaya tidak bisa dipicu dari situs lain. */
    public function paid() {
        if (!csrf_ok($_GET['csrf'] ?? null)) {
            redirect('cart');
        }
        $metode = in_array($_GET['metode'] ?? '', ['qris', 'kartu', 'tunai'], true) ? $_GET['metode'] : 'qris';
        if ($metode === 'qris') {
            redirect('payment');         // QRIS hanya dilunasi lewat konfirmasi Mutasiku (payment/cek), tidak dari browser
        }
        /* QRIS hanya sah selama batas waktu; lewat itu pelanggan diarahkan ke halaman bayar untuk QRIS baru */
        if ($metode === 'qris' && (int) ($_SESSION['pay_until'] ?? 0) < time()) {
            redirect('payment');
        }
        $cartModel = $this->model('Cart_model');
        $menunggu = $cartModel->tunaiMenunggu();
        if ($menunggu !== null) {
            if (($menunggu['metode'] ?? '') === $metode) {
                $cartModel->selesaikanTunai();   // pesanan tunai/debit sudah tercatat: cukup lanjut ke Status
                redirect('status');
            }
            if (!$cartModel->batalkanTunai()) {  // ganti metode: batalkan dulu pesanan yang menunggu (kecuali sudah dilunasi)
                $cartModel->selesaikanTunai();
                redirect('status');
            }
        }
        if ($metode === 'kartu') {
            redirect('payment/debit');           // Debit selalu lewat halaman Bayar Debit (pending sampai dikonfirmasi)
        }
        if (!$cartModel->checkout($metode)) {
            redirect('checkout');        // voucher keburu tidak berlaku: kembali ke checkout dengan total terbaru
        }
        redirect('status');
    }
}
