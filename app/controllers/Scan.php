<?php
declare(strict_types=1);

/* Alur customer: scan QR meja -> sesi dibuat otomatis (kode acak + nomor meja dari QR).
 *   /scan/qr/{kode}      dari QR di meja; {kode} = kode unik meja (pbl_tables.unique_code), token lama tetap diterima
 *   /scan/kode?kode=...  isi manual kode meja (bila kamera/QR bermasalah)
 *   /scan                halaman petunjuk bila sesi belum ada / sudah habis */
class Scan extends Controller {
    public function index() {
        if (CustomerSession::current() !== null) {
            redirect('home');
        }
        $this->tampil(false);
    }

    public function qr($token = '') {
        if (CustomerSession::start((string) $token)) {
            redirect('home');
        }
        http_response_code(404);
        $this->tampil(true);
    }

    /* GET /scan/kode?kode=ABCD-EFGH — masuk dengan mengetik kode unik yang tercetak di meja */
    public function kode() {
        $in = is_string($_GET['kode'] ?? null) ? $_GET['kode'] : '';
        $gagal = (int) ($_SESSION['kode_gagal'] ?? 0);
        $sejak = (int) ($_SESSION['kode_gagal_sejak'] ?? 0);
        if ($gagal >= 8 && time() - $sejak < 300) {
            http_response_code(429);
            $this->tampil(true, 'Terlalu banyak percobaan. Tunggu beberapa menit atau minta bantuan pelayan.');
            return;
        }
        if (CustomerSession::start($in)) {
            unset($_SESSION['kode_gagal'], $_SESSION['kode_gagal_sejak']);
            redirect('home');
        }
        $_SESSION['kode_gagal'] = $gagal + 1;
        $_SESSION['kode_gagal_sejak'] = $gagal === 0 ? time() : $sejak;
        http_response_code(404);
        $this->tampil(true, 'Kode meja tidak ditemukan. Periksa kembali kode yang tercetak di meja.');
    }

    private function tampil(bool $salah, ?string $pesan = null): void {
        $meja = [];
        if (APP_DEBUG) {
            foreach (db_all('SELECT t.table_number, t.section, t.unique_code FROM pbl_tables t WHERE t.deleted_at IS NULL ORDER BY ' . urut_meja('t')) as $t) {
                $meja[] = [$t['table_number'], (string) $t['section'], url('scan/qr/' . $t['unique_code']), kode_meja((string) $t['unique_code'])];
            }
        }
        $data = [
            'layout' => 'customer', 'bodyClass' => 'wide',
            'title' => 'Scan QR Meja', 'css' => ['menu'],
            'salah' => $salah, 'pesan' => $pesan, 'meja' => $meja,
        ];
        $this->view('templates/header', $data);
        $this->view('scan/index', $data);
        $this->view('templates/footer', $data);
    }
}