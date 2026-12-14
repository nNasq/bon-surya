<?php
declare(strict_types=1);

/* Dapur: melihat antrean, mulai masak, tandai siap. Mengantar ke pelanggan adalah tugas pelayan. */
class Dapur extends Controller {
    public function __construct() {
        Auth::requireRole(['owner', 'admin', 'dapur']);
    }

    private function bundel(): array {
        $dapur = $this->model('Dapur_model');
        return ['orders' => $dapur->antrean(), 'batas' => Dapur_model::BATAS_TERLAMBAT, 'rata' => $dapur->rataMenit(),
                'stok' => $this->model('Stok_model')->daftar(), 'kritis' => Stok_model::KRITIS];
    }

    public function index() {
        $dpData = $this->bundel();
        $n = ['baru' => 0, 'masak' => 0, 'siap' => 0];
        foreach ($dpData['orders'] as $o) {
            $n[$o['status']]++;
        }

        $data = [
            'layout' => 'dapur', 'bodyClass' => 'dp-body',
            'title' => 'Dapur', 'css' => ['dapur'], 'js' => ['live', 'dapur'],
            'n' => $n, 'rataMenit' => $dpData['rata'],
            'dpData' => $dpData + ['url' => ['data' => url('dapur/data'), 'maju' => url('dapur/maju'), 'stok' => url('dapur/stok')]],
        ];

        $this->view('templates/header', $data);
        $this->view('dapur/index', $data);
        $this->view('templates/footer', $data);
    }

    /* GET /dapur/data — dipanggil berkala oleh layar dapur */
    public function data() {
        $this->json(['ok' => true] + $this->bundel());
    }

    /* POST /dapur/maju {id: kode pesanan} */
    public function maju() {
        if (!Auth::izin('kds_status_masak')) {
            $this->json(['ok' => false, 'error' => 'Owner menonaktifkan akses ubah status masak untuk akun Anda'], 403);
        }
        $in  = $this->postJson();
        $err = $this->model('Dapur_model')->maju(strtoupper(trim((string) ($in['id'] ?? ''))));
        if ($err !== null) {
            $this->json(['ok' => false, 'error' => $err], 422);
        }
        $this->json(['ok' => true] + $this->bundel());
    }

    /* POST /dapur/stok {id, stok} atau {id, delta} — ubah stok menu; angka yang sama dengan Data Menu admin */
    public function stok() {
        $in = $this->postJson();
        $stok  = isset($in['stok'])  ? (int) $in['stok']  : null;
        $delta = isset($in['delta']) ? (int) $in['delta'] : null;
        if ($stok === null && $delta === null) {
            $this->json(['ok' => false, 'error' => 'Isi stok atau perubahan stok'], 422);
        }
        $r = $this->model('Stok_model')->ubah((int) ($in['id'] ?? 0), $stok, $delta, 'dapur');
        if (is_string($r)) {
            $this->json(['ok' => false, 'error' => $r], 422);
        }
        $this->json(['ok' => true, 'menu' => $r] + $this->bundel());
    }
}
