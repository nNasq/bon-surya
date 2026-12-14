<?php
declare(strict_types=1);

class Owner extends Controller {
    public function __construct() {
        Auth::requireRole(['owner']);
    }

    private function meta(array $extra): array {
        return $extra + ['layout' => 'owner', 'bodyClass' => 'ow', 'css' => ['owner'], 'js' => ['owner']]
            + ['user' => $this->model('Owner_model')->user(), 'warnStok' => $this->model('Stok_model')->jumlahPeringatan()];
    }

    /* Halaman persediaan memakai gaya komponen admin (kartu, tabel, modal) + gaya khusus owner */
    private const CSS_STOK = ['admin', 'persediaan', 'owner', 'owner-stok'];

    private function render(string $view, array $data): void {
        $this->view('templates/header', $data);
        $this->view($view, $data);
        $this->view('templates/footer', $data);
    }

    /* /owner — beranda owner = Laporan & Riwayat Periode */
    public function index() {
        header('Location: ' . url('owner/report'));
        exit;
    }

    /* /owner/report — Laporan & Riwayat Periode */
    public function report() {
        $owner = $this->model('Owner_model');
        $this->render('owner/report', $this->meta([
            'title' => 'Laporan & Riwayat Periode', 'active' => 'laporan',
            'laporan' => $owner->laporan(), 'trx' => $owner->transaksi(),
        ]));
    }

    /* GET /owner/cetak?r=hari|minggu|bulan|tahun — halaman laporan siap cetak / simpan PDF */
    public function cetak() {
        $r = is_string($_GET['r'] ?? null) ? $_GET['r'] : 'hari';
        $L = $this->model('Owner_model')->cetak($r);
        $this->view('owner/cetak', ['L' => $L]);
    }

    /* /owner/qris — Tracking Pembayaran QRIS (Midtrans) */
    public function qris() {
        $t = $this->model('Qris_model')->trackingSegar();
        $this->render('owner/qris', $this->meta([
            'title' => 'Tracking QRIS', 'active' => 'qris', 'css' => ['admin', 'owner'], 'js' => ['owner', 'qris-track'],
            'ring' => $t['ringkasan'], 'rows' => $t['rows'], 'dataRoute' => 'owner/qrisdata',
        ]));
    }

    /* GET /owner/qrisdata — dipolling halaman tracking */
    public function qrisdata() {
        $t = $this->model('Qris_model')->trackingSegar();
        ob_start();
        partial('templates/qris_track', ['ring' => $t['ringkasan'], 'rows' => $t['rows']]);
        $this->json(['ok' => true, 'html' => (string) ob_get_clean()]);
    }

    /* /owner/access — Hak Akses & Kendali Sistem */
    public function access() {
        $owner = $this->model('Owner_model');
        $this->render('owner/access', $this->meta([
            'title' => 'Hak Akses & Kendali Sistem', 'active' => 'akses',
            'k' => $owner->kendali(), 'staf' => $owner->staf(), 'peran' => $owner->peran(),
            'css' => ['admin', 'owner', 'owner-stok'],
            'aksesApi' => [
                'aktif' => url('owner/stafaktif'), 'setPeran' => url('owner/stafperan'),
                'tambah' => url('owner/staftambah'), 'ubah' => url('owner/stafubah'),
            ],
            'peranStaf' => ['admin' => 'Admin Operasional', 'kasir' => 'Kasir', 'dapur' => 'Dapur', 'pelayan' => 'Waiters'],
        ]));
    }

    /* ---------- Manajemen Karyawan ---------- */

    /* POST /owner/stafaktif {user_id, aktif} — centang aktif / nonaktif karyawan */
    public function stafaktif() {
        $in  = $this->postJson();
        $m   = $this->model('Owner_model');
        $err = $m->setAktif((int) ($in['user_id'] ?? 0), !empty($in['aktif']));
        $err !== null ? $this->json(['ok' => false, 'error' => $err], 422) : $this->json(['ok' => true] + $m->hitungAkun());
    }

    /* POST /owner/stafperan {user_id, role} — tetapkan peran login karyawan */
    public function stafperan() {
        $in  = $this->postJson();
        $err = $this->model('Owner_model')->setPeran((int) ($in['user_id'] ?? 0), (string) ($in['role'] ?? ''));
        $err !== null ? $this->json(['ok' => false, 'error' => $err], 422) : $this->json(['ok' => true]);
    }

    /* POST /owner/staftambah {nama, username, password, role} */
    public function staftambah() {
        $in  = $this->postJson();
        $err = $this->model('Owner_model')->tambahStaf((string) ($in['nama'] ?? ''), (string) ($in['username'] ?? ''), (string) ($in['password'] ?? ''), (string) ($in['role'] ?? ''));
        $err !== null ? $this->json(['ok' => false, 'error' => $err], 422) : $this->json(['ok' => true]);
    }

    /* POST /owner/stafubah {user_id, nama, role, password?} */
    public function stafubah() {
        $in  = $this->postJson();
        $err = $this->model('Owner_model')->ubahStaf((int) ($in['user_id'] ?? 0), (string) ($in['nama'] ?? ''), (string) ($in['role'] ?? ''), (string) ($in['password'] ?? ''));
        $err !== null ? $this->json(['ok' => false, 'error' => $err], 422) : $this->json(['ok' => true]);
    }

    /* ---------- Manajemen Persediaan ---------- */

    /* /owner/persediaan — seluruh stok, stok minimum, peringatan, riwayat pergerakan terbaru */
    public function persediaan() {
        $stok = $this->model('Stok_model');
        $this->render('owner/persediaan', $this->meta([
            'title' => 'Manajemen Persediaan', 'active' => 'persediaan', 'css' => self::CSS_STOK, 'js' => ['owner', 'owner-stok'],
            'ring' => $stok->ringkas(), 'peringatan' => $stok->peringatan(), 'terbaru' => $stok->riwayatTerbaru(8),
            'psData' => [
                'items' => $stok->persediaan(), 'boleh' => true,
                'alasan' => array_map(fn($ks) => array_map(fn($k) => [$k, Stok_model::ALASAN[$k]], $ks), Stok_model::ALASAN_MODE),
                'maks' => Stok_model::MAKS,
                'api' => ['ubah' => url('owner/stokubah'), 'tampil' => url('owner/stoktampil'), 'minimum' => url('owner/stokmin')],
            ],
        ]));
    }

    /* POST /owner/stokubah {id, mode: tambah|kurangi|set, qty, alasan, catatan} */
    public function stokubah() {
        $in = $this->postJson();
        $r = $this->model('Stok_model')->sesuaikan(
            (int) ($in['id'] ?? 0), (string) ($in['mode'] ?? ''), (int) ($in['qty'] ?? -1),
            (string) ($in['alasan'] ?? ''), isset($in['catatan']) ? (string) $in['catatan'] : null
        );
        is_string($r) ? $this->json(['ok' => false, 'error' => $r], 422) : $this->json(['ok' => true, 'menu' => $r]);
    }

    /* POST /owner/stoktampil {id, tampil: bool} */
    public function stoktampil() {
        $in = $this->postJson();
        $r = $this->model('Stok_model')->setTampil((int) ($in['id'] ?? 0), !empty($in['tampil']));
        is_string($r) ? $this->json(['ok' => false, 'error' => $r], 422) : $this->json(['ok' => true, 'menu' => $r]);
    }

    /* POST /owner/stokmin {id, min} — tentukan stok minimum */
    public function stokmin() {
        $in = $this->postJson();
        $r = $this->model('Stok_model')->setMinimum((int) ($in['id'] ?? 0), (int) ($in['min'] ?? -1));
        is_string($r) ? $this->json(['ok' => false, 'error' => $r], 422) : $this->json(['ok' => true, 'menu' => $r]);
    }

    /* ---------- Varian & Add-ons ---------- */

    /* /owner/varian — atur varian, add-on, harga tambahan, ketersediaan */
    public function varian() {
        $v = $this->model('Varian_model');
        $this->render('owner/varian', $this->meta([
            'title' => 'Varian & Add-ons', 'active' => 'varian', 'css' => self::CSS_STOK, 'js' => ['owner', 'owner-stok', 'arsip'],
            'ring' => $v->ringkas(),
            'arsipGrup' => $v->arsipGrup(), 'arsipOpsi' => $v->arsipOpsi(),
            'arsipApiGrup' => url('owner/grupPulih'), 'arsipApiOpsi' => url('owner/opsipulih'),
            'vrData' => [
                'menus' => $v->daftar(true), 'menuPilihan' => $v->menuPilihan(), 'maksHarga' => Varian_model::MAKS_HARGA,
                'api' => [
                    'grup' => url('owner/grupsimpan'), 'grupHapus' => url('owner/grupHapus'),
                    'opsi' => url('owner/opsisimpan'), 'opsiHapus' => url('owner/opsihapus'), 'ubah' => url('owner/opsiubah'),
                ],
            ],
        ]));
    }

    /* Balasan standar: data varian terbaru atau galat */
    private function balasVarian(?string $err): never {
        if ($err !== null) {
            $this->json(['ok' => false, 'error' => $err], 422);
        }
        $v = $this->model('Varian_model');
        $this->json(['ok' => true, 'menus' => $v->daftar(true), 'ring' => $v->ringkas()]);
    }

    /* POST /owner/grupsimpan {id?, menu_id, nama, sub, jenis: varian|addon} */
    public function grupsimpan() {
        $in = $this->postJson();
        $id = (int) ($in['id'] ?? 0);
        $this->balasVarian($this->model('Varian_model')->simpanGrup(
            $id > 0 ? $id : null, (int) ($in['menu_id'] ?? 0), (string) ($in['nama'] ?? ''), (string) ($in['sub'] ?? ''), (string) ($in['jenis'] ?? '')
        ));
    }

    /* POST /owner/grupHapus {id} — mengarsipkan grup beserta pilihannya */
    public function grupHapus() {
        $in = $this->postJson();
        $this->balasVarian($this->model('Varian_model')->hapusGrup((int) ($in['id'] ?? 0)));
    }

    /* POST /owner/grupPulih {id} — pulihkan grup dari arsip */
    public function grupPulih() {
        $in  = $this->postJson();
        $err = $this->model('Varian_model')->pulihkanGrup((int) ($in['id'] ?? 0));
        $err !== null ? $this->json(['ok' => false, 'error' => $err], 422) : $this->json(['ok' => true]);
    }

    /* POST /owner/opsipulih {id} — pulihkan pilihan dari arsip */
    public function opsipulih() {
        $in  = $this->postJson();
        $err = $this->model('Varian_model')->pulihkanOpsi((int) ($in['id'] ?? 0));
        $err !== null ? $this->json(['ok' => false, 'error' => $err], 422) : $this->json(['ok' => true]);
    }

    /* POST /owner/opsisimpan {id?, group_id, nama, desk, harga} */
    public function opsisimpan() {
        $in = $this->postJson();
        $id = (int) ($in['id'] ?? 0);
        $this->balasVarian($this->model('Varian_model')->simpanOpsi(
            $id > 0 ? $id : null, (int) ($in['group_id'] ?? 0), (string) ($in['nama'] ?? ''), (string) ($in['desk'] ?? ''), (int) ($in['harga'] ?? -1)
        ));
    }

    /* POST /owner/opsihapus {id} — mengarsipkan satu pilihan */
    public function opsihapus() {
        $in = $this->postJson();
        $this->balasVarian($this->model('Varian_model')->hapusOpsi((int) ($in['id'] ?? 0)));
    }

    /* POST /owner/opsiubah {id, tersedia: bool} — aktif/nonaktif */
    public function opsiubah() {
        $in = $this->postJson();
        $r = $this->model('Varian_model')->setTersedia((int) ($in['id'] ?? 0), !empty($in['tersedia']));
        is_string($r) ? $this->json(['ok' => false, 'error' => $r], 422) : $this->balasVarian(null);
    }

    /* ---------- Monitoring Persediaan ---------- */

    /* Periode laporan dari query string; bawaan 30 hari terakhir */
    private function periodeStok(): array {
        require_once __DIR__ . '/../models/Stok_model.php';
        $dari   = Stok_model::tgl(is_string($_GET['dari'] ?? null) ? $_GET['dari'] : null, date('Y-m-d', strtotime('-29 days')));
        $sampai = Stok_model::tgl(is_string($_GET['sampai'] ?? null) ? $_GET['sampai'] : null, date('Y-m-d'));
        return $dari > $sampai ? [$sampai, $dari] : [$dari, $sampai];
    }

    /* /owner/monitoring — ringkasan, notifikasi, stok masuk/keluar, menu sering habis, riwayat */
    public function monitoring() {
        $stok = $this->model('Stok_model');
        [$dari, $sampai] = $this->periodeStok();
        $str  = fn(string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
        $f    = ['menu' => (int) $str('menu'), 'event' => $str('event'), 'source' => $str('source'), 'dari' => $dari, 'sampai' => $sampai];
        $per  = 20;
        $hal  = max(1, (int) $str('hal'));
        $r    = $stok->riwayat($f, $per, ($hal - 1) * $per);
        $this->render('owner/monitoring', $this->meta([
            'title' => 'Monitoring Persediaan', 'active' => 'monitoring', 'css' => self::CSS_STOK,
            'ring' => $stok->ringkas(), 'varian' => $this->model('Varian_model')->ringkas(),
            'peringatan' => $stok->peringatan(), 'namaMenu' => $stok->namaMenu(),
            'arus' => $stok->laporanArus($dari, $sampai), 'habis' => $stok->menuSeringHabis($dari, $sampai, 10),
            'f' => $f, 'dari' => $dari, 'sampai' => $sampai,
            'rows' => $r['rows'], 'total' => $r['total'], 'hal' => $hal, 'halMaks' => max(1, (int) ceil($r['total'] / $per)),
        ]));
    }

    /* /owner/eksporstok?dari=&sampai= — unduh laporan stok masuk/keluar (CSV) */
    public function eksporstok() {
        [$dari, $sampai] = $this->periodeStok();
        $a = $this->model('Stok_model')->laporanArus($dari, $sampai);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="stok-masuk-keluar_' . $dari . '_' . $sampai . '.csv"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Menu', 'Kategori', 'Stok sekarang', 'Masuk', 'Terjual', 'Keluar lain', 'Selisih bersih']);
        foreach ($a['rows'] as $x) {
            fputcsv($out, [$x['nama'], $x['kategori'], $x['stok'], $x['masuk'], $x['terjual'], $x['lain'], $x['bersih']]);
        }
        fputcsv($out, ['TOTAL', '', '', $a['total']['masuk'], $a['total']['terjual'], $a['total']['lain'], $a['total']['bersih']]);
        fclose($out);
        exit;
    }
}
