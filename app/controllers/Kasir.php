<?php
declare(strict_types=1);

class Kasir extends Controller {
    public function __construct() {
        Auth::requireRole(['owner', 'admin', 'kasir']);
    }

    public function index() {
        $kasir   = $this->model('Kasir_model');
        $antrean = $kasir->antrean();
        $shift   = $kasir->shift();
        $kas     = array_sum($shift);

        $data = [
            'layout' => 'kasir', 'bodyClass' => 'ks-body',
            'title' => 'Kasir', 'css' => ['kasir'], 'js' => ['live', 'kasir'],
            'antrean' => $antrean,
            'split'   => count(array_filter($antrean, fn($o) => $o['split'] !== null)),
            'lunas'   => $kasir->lunas(),
            'kasJt'   => rtrim(rtrim(number_format($kas / 1000000, 2, ',', ''), '0'), ','),
            'ksData'  => ['orders' => $antrean, 'shift' => $shift, 'lunas' => $kasir->lunas(), 'pajak' => PAJAK_SERVIS, 'bulat' => PEMBULATAN, 'bayar' => url('kasir/bayar'), 'data' => url('kasir/data'), 'struk' => url('kasir/struk'), 'loyalty' => url('kasir/loyalty'), 'minLoyalty' => LOYALTY_MIN_BELANJA],
        ];

        $this->view('templates/header', $data);
        $this->view('kasir/index', $data);
        $this->view('templates/footer', $data);
    }

    /* GET /kasir/data — dipanggil berkala oleh layar kasir: antrean terbaru (pesanan debit baru muncul + notifikasi) */
    public function data() {
        $kasir = $this->model('Kasir_model');
        $qrisLunas = [];
        try {
            $qris = $this->model('Qris_model');
            $qris->sinkronPending();
            foreach ($qris->kedaluwarsa() as $oid) {
                $this->model('Cart_model')->batalkanPesanan($oid, null);
            }
            $qrisLunas = $qris->baruLunas();
        } catch (Throwable $e) {
            error_log('[Midtrans] kasir: ' . $e->getMessage());
        }
        $this->json(['ok' => true, 'orders' => $kasir->antrean(), 'shift' => $kasir->shift(), 'lunas' => $kasir->lunas(), 'qrisLunas' => $qrisLunas, 'qrisTrack' => $this->qrisTrack()]);
    }

    /* Transaksi QRIS terbaru untuk panel tracking di layar kasir */
    private function qrisTrack(): array {
        try {
            $out = [];
            foreach ($this->model('Qris_model')->tracking(8) as $r) {
                [$lbl, $cls] = Qris_model::labelStatus((string) $r['status']);
                $out[] = [
                    'id' => (string) $r['mt_order_id'], 'meja' => (string) ($r['meja'] ?? '-'), 'ref' => (string) $r['order_code'],
                    'amount' => (int) $r['amount'], 'status' => (string) $r['status'], 'label' => $lbl,
                    'jam' => date('H:i:s', strtotime((string) ($r['paid_at'] ?: $r['created_at']))),
                ];
            }
            return $out;
        } catch (Throwable $e) {
            error_log('[Midtrans] kasir tracking: ' . $e->getMessage());
            return [];
        }
    }

    /* POST /kasir/bayar {id, via: Tunai|Debit|Online, diskon, bagian?, diterima} */
    public function bayar() {
        $in = $this->postJson();
        $r = $this->model('Kasir_model')->bayar(
            strtoupper(trim((string) ($in['id'] ?? ''))), (string) ($in['via'] ?? ''), (int) ($in['diskon'] ?? 0),
            isset($in['bagian']) ? (int) $in['bagian'] : null, (int) ($in['diterima'] ?? 0)
        );
        if (is_string($r)) {
            $this->json(['ok' => false, 'error' => $r], 422);
        }
        $qris = $this->model('Qris_model');
        try {   // dibayar di kasir: QR yang masih aktif dimatikan agar pelanggan tidak membayar dua kali
            $oid = (int) db_val('SELECT id FROM pbl_orders WHERE order_code = ?', [strtoupper(trim((string) $in['id']))]);
            $qris->batalkanQr($oid);
        } catch (Throwable $e) {
            error_log('[Midtrans] ' . $e->getMessage());
        }
        $this->json(['ok' => true] + $r);
    }

    /* POST /kasir/loyalty {id, kartu} — pasang kartu loyalty pada pesanan (kartu kosong = lepas) */
    public function loyalty() {
        $in = $this->postJson();
        try {
            $r = $this->model('Loyalty_model')->pasangDiKasir(
                strtoupper(trim((string) ($in['id'] ?? ''))),
                Loyalty_model::normal((string) ($in['kartu'] ?? ''))
            );
        } catch (Throwable $ex) {
            error_log('[loyalty] ' . $ex->getMessage());
            $this->json(['ok' => false, 'error' => 'Fitur loyalty card belum siap (jalankan database/loyalty.sql)'], 503);
        }
        is_string($r) ? $this->json(['ok' => false, 'error' => $r], 422) : $this->json($r);
    }

    /* GET /kasir/struk/{kode}/{id pembayaran}[?cetak=1] — struk checker (ringkas, 80 mm). */
    public function struk($kode = '', $pid = 0) {
        $s = $this->model('Kasir_model')->struk(strtoupper(trim((string) $kode)), (int) $pid);
        if ($s === null) {
            http_response_code(404);
            exit('Struk tidak ditemukan');
        }
        $cetak = ($_GET['cetak'] ?? '') === '1';
        $this->view('kasir/struk', ['s' => $s, 'cetak' => $cetak]);
    }
}
