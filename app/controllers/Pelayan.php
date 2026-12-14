<?php
declare(strict_types=1);

/* Peran pelayan HANYA: melihat denah/status meja, mengubah status meja, mengantar pesanan yang sudah siap
 * dari dapur, menangani panggilan meja, dan mengonfirmasi pembayaran debit di meja (membawa mesin EDC). Pelayan tidak mengambil/meneruskan pesanan ke dapur
 * (pelanggan memesan sendiri lewat QR) dan tidak menambah meja (itu urusan admin). */
class Pelayan extends Controller {
    public function __construct() {
        Auth::requireRole(['owner', 'admin', 'pelayan']);
    }

    public function index() {
        $pelayan = $this->model('Pelayan_model');
        $plData  = $pelayan->bundel();

        $data = [
            'layout' => 'pelayan', 'bodyClass' => 'pl-body',
            'title' => 'Pelayan', 'css' => ['pelayan'], 'js' => ['live', 'pelayan'],
            'profil' => $pelayan->profil(), 'n' => $this->hitung($plData['tables']),
            'plData' => $plData + ['url' => [
                'data' => url('pelayan/data'), 'status' => url('pelayan/status'),
                'antar' => url('pelayan/antar'), 'mulai' => url('pelayan/mulai'), 'panggilan' => url('pelayan/panggilan'), 'debit' => url('pelayan/debit')
            ]],
        ];

        $this->view('templates/header', $data);
        $this->view('pelayan/index', $data);
        $this->view('templates/footer', $data);
    }

    /* GET /pelayan/data — dipanggil berkala oleh layar pelayan */
    public function data() {
        $this->json(['ok' => true] + $this->model('Pelayan_model')->bundel());
    }

    /* POST /pelayan/status {meja, status: kosong|terisi|makan} */
    public function status() {
        $in = $this->postJson();
        $err = $this->model('Pelayan_model')->ubahStatusMeja(trim((string) ($in['meja'] ?? '')), (string) ($in['status'] ?? ''));
        $this->hasil($err);
    }

    /* POST /pelayan/mulai {ref} — tandai pesanan siap sebagai "sedang diantar" */
    public function mulai() {
        $in = $this->postJson();
        $err = $this->model('Pelayan_model')->mulaiAntar(strtoupper(trim((string) ($in['ref'] ?? ''))));
        $this->hasil($err);
    }

    /* POST /pelayan/antar {ref} — antar pesanan yang sudah siap dari dapur */
    public function antar() {
        $in = $this->postJson();
        $err = $this->model('Pelayan_model')->antarPesanan(strtoupper(trim((string) ($in['ref'] ?? ''))));
        $this->hasil($err);
    }

    /* POST /pelayan/panggilan {id} — terima/selesaikan panggilan meja */
    public function panggilan() {
        $in = $this->postJson();
        $err = $this->model('Pelayan_model')->tanganiPanggilan((int) ($in['id'] ?? 0));
        $this->hasil($err);
    }

    /* POST /pelayan/debit {ref} — konfirmasi pembayaran debit di meja sudah berhasil (lunas) */
    public function debit() {
        $in = $this->postJson();
        $err = $this->model('Pelayan_model')->konfirmasiDebit(strtoupper(trim((string) ($in['ref'] ?? ''))));
        $this->hasil($err);
    }

    private function hasil(?string $err): never {
        if ($err !== null) {
            $this->json(['ok' => false, 'error' => $err], 422);
        }
        $this->json(['ok' => true] + $this->model('Pelayan_model')->bundel());
    }

    private function hitung(array $meja): array {
        $n = ['kosong' => 0, 'terisi' => 0, 'antar' => 0, 'bantuan' => 0];
        foreach ($meja as $t) {
            $n[in_array($t['status'], ['terisi', 'makan', 'terlambat'], true) ? 'terisi' : $t['status']]++;
        }
        return $n;
    }
}
