<?php
declare(strict_types=1);

class Admin extends Controller {
    public function __construct() {
        Auth::requireRole(['owner', 'admin', 'dapur']);
    }

    private function meta(array $extra): array {
        return $extra + ['layout' => 'admin', 'bodyClass' => 'adm', 'css' => ['admin'], 'js' => ['admin']]
            + ['user' => $this->model('Admin_model')->user(), 'warnStok' => $this->model('Stok_model')->jumlahPeringatan()];
    }

    private function render(string $view, array $data): void {
        $this->view('templates/header', $data);
        $this->view($view, $data);
        $this->view('templates/footer', $data);
    }

    /* /admin — Data Menu */
    public function index() {
        $u = Auth::user();
        $editor = $u !== null && in_array($u['role'], ['owner', 'admin'], true);   // dapur hanya melihat daftar aktif
        $this->render('admin/index', $this->meta([
            'title' => 'Data Menu', 'active' => 'menu',
            'menu' => $this->model('Admin_model')->dataMenu(),
            'kategoriMenu' => $this->model('Admin_model')->kategori(),
            'menuApi' => ['simpan' => url('admin/simpanmenu'), 'hapus' => url('admin/hapusmenu'), 'foto' => url('admin/fotomenu'), 'img' => BASEURL . '/assets/img/'],
            'arsip' => $editor ? $this->model('Admin_model')->arsipMenu() : [],
            'arsipApi' => url('admin/menupulih'),
            'arsipBoleh' => $editor && Auth::izin('kelola_menu_resep'),
            'js' => ['admin', 'arsip'],
        ]));
    }

    /* Hanya owner/admin yang boleh mengubah data menu (dapur hanya melihat) */
    private function wajibEditor(string $izin = 'kelola_menu_resep'): void {
        $u = Auth::user();
        if ($u === null || !in_array($u['role'], ['owner', 'admin'], true)) {
            $this->json(['ok' => false, 'error' => 'Hanya admin atau owner yang boleh mengubah menu'], 403);
        }
        if (!Auth::izin($izin)) {
            $this->json(['ok' => false, 'error' => 'Owner menonaktifkan akses ini untuk akun Anda'], 403);
        }
    }

    /* POST /admin/simpanmenu {id?, nama, kategori, harga, cost, stok} — tambah/ubah menu di database */
    public function simpanmenu() {
        $this->wajibEditor();
        $in = $this->postJson();
        $id = (int) ($in['id'] ?? 0);
        [$menu, $err] = $this->model('Admin_model')->simpanMenu($id > 0 ? $id : null, $in);
        if ($err !== null) {
            $this->json(['ok' => false, 'error' => $err], 422);
        }
        $this->json(['ok' => true, 'menu' => $menu]);
    }

    /* POST /admin/fotomenu (multipart: id, foto | hapus=1) — pasang/ganti/lepas foto menu */
    public function fotomenu() {
        $this->wajibEditor();
        if (!is_post()) {
            $this->json(['ok' => false, 'error' => 'Metode tidak diizinkan'], 405);
        }
        if (!csrf_ok($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            $this->json(['ok' => false, 'error' => 'Token tidak valid, muat ulang halaman'], 403);
        }
        [$foto, $err] = $this->model('Admin_model')->simpanFoto(
            (int) ($_POST['id'] ?? 0), $_FILES['foto'] ?? null, ($_POST['hapus'] ?? '') === '1'
        );
        if ($err !== null) {
            $this->json(['ok' => false, 'error' => $err], 422);
        }
        $this->json(['ok' => true, 'foto' => $foto]);
    }

    /* POST /admin/hapusmenu {id} — mengarsipkan menu (bukan menghapus permanen) */
    public function hapusmenu() {
        $this->wajibEditor();
        $in = $this->postJson();
        $err = $this->model('Admin_model')->hapusMenu((int) ($in['id'] ?? 0));
        if ($err !== null) {
            $this->json(['ok' => false, 'error' => $err], 422);
        }
        $this->json(['ok' => true]);
    }

    /* POST /admin/menupulih {id} — pulihkan menu dari arsip */
    public function menupulih() {
        $this->wajibEditor();
        $in = $this->postJson();
        $err = $this->model('Admin_model')->pulihkanMenu((int) ($in['id'] ?? 0));
        if ($err !== null) {
            $this->json(['ok' => false, 'error' => $err], 422);
        }
        $this->json(['ok' => true]);
    }

    /* /admin/sales — Analisis Penjualan */
    public function sales() {
        Auth::requireRole(['owner', 'admin']);
        Auth::wajibIzin('audit_laporan');
        $this->render('admin/sales', $this->meta([
            'title' => 'Analisis Penjualan', 'active' => 'analisis',
            'salesData' => $this->model('Admin_model')->penjualan(),
        ]));
    }

    /* /admin/promo — Harga & Diskon (GET tampil, POST simpan) */
    public function promo() {
        Auth::requireRole(['owner', 'admin']);
        $err = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $err = $this->simpanPromo();
        }

        $pricing = $this->model('Pricing_model');
        $set  = $pricing->load();
        $rows = $this->model('Menu_model')->all(false);

        $this->render('admin/promo', $this->meta([
            'title' => 'Harga & Diskon', 'crumb' => 'Promo & Reservasi', 'active' => 'promo',
            'err'   => $err,
            'set'   => $set,
            'rows'  => $rows,
            'ikutN' => count(array_filter($rows, fn($r) => !in_array((int) $r['id'], $set['tanpa_diskon'], true))),
        ]));
    }

    private function simpanPromo(): ?string {
        if (!hash_equals(csrf_token(), (string) ($_POST['csrf'] ?? ''))) {
            return 'Sesi tidak valid, muat ulang halaman lalu coba lagi.';
        }
        $pricing = $this->model('Pricing_model');
        $harga = [];
        $tanpa = [];
        foreach ($this->model('Menu_model')->raw(false) as $m) {
            $id = (int) $m['id'];
            $v  = (int) preg_replace('/\D/', '', (string) ($_POST['harga'][$id] ?? ''));
            if ($v > 0 && $v <= 10000000) {
                if ($v !== (int) $m['harga']) {
                    $harga[$id] = $v;           // hanya yang berubah dari harga di database
                }
            }
            if (empty($_POST['ikut'][$id])) {
                $tanpa[] = $id;
            }
        }

        // Validasi tanggal mulai & durasi
            $mulai = (string) ($_POST['mulai'] ?? '');
        $d = DateTime::createFromFormat('Y-m-d', $mulai);
        $mulai = ($d && $d->format('Y-m-d') === $mulai) ? $mulai : null;

        $durasi = max(0, min(365, (int) ($_POST['durasi'] ?? 0)));

        $hariBerlaku = array_values(array_unique(array_filter(
            array_map('intval', (array) ($_POST['hari'] ?? [])),
            fn($h) => $h >= 1 && $h <= 7
        )));
        // ------------------------------------------------------------- // 

        $ok = $pricing->save([
            'diskon_aktif'  => !empty($_POST['aktif']),
            'diskon_persen' => max(0, min(90, (int) ($_POST['persen'] ?? 0))),
            'harga'         => $harga,
            'tanpa_diskon'  => $tanpa,
            // baru:
            'mulai'         => $mulai,          // 'Y-m-d' atau null
            'durasi_hari'   => $durasi,         // int, 0 = tanpa batas
            'hari_berlaku'  => $hariBerlaku,    // array 1..7, 1=Senin, 7=Minggu, kosong = setiap hari
        ]);
        if ($ok) {
            redirect('admin/promo', ['ok' => 1]);
        }
        return 'Gagal menyimpan ke database. Coba lagi, atau periksa log server.';
    }

    /* /admin/voucher — Kode Voucher: admin mengatur kode, potongan, syarat, kuota & masa berlaku */
    public function voucher() {
        Auth::requireRole(['owner', 'admin']);
        $v = $this->model('Voucher_model');
        $rows = $v->semua();
        $this->render('admin/voucher', $this->meta([
            'title' => 'Kode Voucher', 'active' => 'voucher', 'css' => ['admin', 'voucher'], 'js' => ['admin', 'voucher', 'arsip'],
            'arsip' => $v->arsip(), 'arsipApi' => url('admin/voucherpulih'),
            'vcData' => [
                'items' => $rows, 'boleh' => Auth::izin('kelola_voucher'),
                'api' => ['simpan' => url('admin/vouchersimpan'), 'aktif' => url('admin/voucheraktif'), 'hapus' => url('admin/vouchershapus')],
            ],
            'ring' => [
                'aktif' => count(array_filter($rows, fn($r) => $r['status'] === 'aktif')),
                'total' => count($rows),
                'dipakai' => array_sum(array_column($rows, 'dipakai')),
                'potongan' => array_sum(array_column($rows, 'potongan')),
            ],
        ]));
    }

    /* POST /admin/vouchersimpan {id?, kode, nama, tipe: percent|fixed, nilai, maks?, min, kuota?, mulai?, selesai?, aktif} */
    public function vouchersimpan() {
        $this->wajibEditor('kelola_voucher');
        $in  = $this->postJson();
        $id  = (int) ($in['id'] ?? 0);
        $err = $this->model('Voucher_model')->simpan($id > 0 ? $id : null, $in);
        $err !== null ? $this->json(['ok' => false, 'error' => $err], 422) : $this->json(['ok' => true, 'items' => $this->model('Voucher_model')->semua()]);
    }

    /* POST /admin/voucheraktif {id, aktif: bool} */
    public function voucheraktif() {
        $this->wajibEditor('kelola_voucher');
        $in  = $this->postJson();
        $err = $this->model('Voucher_model')->setAktif((int) ($in['id'] ?? 0), !empty($in['aktif']));
        $err !== null ? $this->json(['ok' => false, 'error' => $err], 422) : $this->json(['ok' => true, 'items' => $this->model('Voucher_model')->semua()]);
    }

    /* POST /admin/voucherpulih {id} — pulihkan voucher dari arsip (kembali nonaktif) */
    public function voucherpulih() {
        $this->wajibEditor('kelola_voucher');
        $in  = $this->postJson();
        $err = $this->model('Voucher_model')->pulihkan((int) ($in['id'] ?? 0));
        $err !== null ? $this->json(['ok' => false, 'error' => $err], 422) : $this->json(['ok' => true]);
    }

    /* POST /admin/vouchershapus {id} — mengarsipkan voucher (juga yang sudah pernah dipakai) */
    public function vouchershapus() {
        $this->wajibEditor('kelola_voucher');
        $in  = $this->postJson();
        $err = $this->model('Voucher_model')->hapus((int) ($in['id'] ?? 0));
        $err !== null ? $this->json(['ok' => false, 'error' => $err], 422) : $this->json(['ok' => true, 'items' => $this->model('Voucher_model')->semua()]);
    }

    /* /admin/banner — Banner Promo: atur banner yang tampil di halaman Pilih Menu customer */
    public function banner() {
        Auth::requireRole(['owner', 'admin']);
        $m = $this->model('Banner_model');
        try {
            $items = $m->semua();
            $siap = true;
        } catch (Throwable $ex) {
            error_log('[banner] ' . $ex->getMessage());
            $items = [];
            $siap = false;                           // database/banner.sql belum dijalankan
        }
        $this->render('admin/banner', $this->meta([
            'title' => 'Banner Promo', 'active' => 'banner', 'css' => ['admin', 'promo', 'banner'], 'js' => ['admin', 'banner', 'arsip'],
            'siap' => $siap,
            'arsip' => $siap ? $m->arsip() : [], 'arsipApi' => url('admin/bannerpulih'),
            'bnData' => [
                'items' => $items, 'boleh' => Auth::izin('kelola_banner'),
                'ikon' => Banner_model::IKON, 'tema' => Banner_model::TEMA, 'maks' => Banner_model::MAKS_TOTAL, 'tampil' => Banner_model::MAKS_TAMPIL,
                'api' => [
                    'simpan' => url('admin/bannersimpan'), 'aktif' => url('admin/banneraktif'),
                    'hapus' => url('admin/bannerhapus'), 'geser' => url('admin/bannergeser'),
                ],
            ],
            'ring' => Banner_model::ringkas($items),
        ]));
    }

    private function balasBanner(?string $err): never {
        if ($err !== null) {
            $this->json(['ok' => false, 'error' => $err], 422);
        }
        $this->json(['ok' => true, 'items' => $this->model('Banner_model')->semua()]);
    }

    /* POST /admin/bannersimpan {id?, tag, judul, deskripsi, note, ikon, tema, mulai?, selesai?, aktif} */
    public function bannersimpan() {
        $this->wajibEditor('kelola_banner');
        $in = $this->postJson();
        $id = (int) ($in['id'] ?? 0);
        $this->balasBanner($this->model('Banner_model')->simpan($id > 0 ? $id : null, $in));
    }

    /* POST /admin/banneraktif {id, aktif: bool} */
    public function banneraktif() {
        $this->wajibEditor('kelola_banner');
        $in = $this->postJson();
        $this->balasBanner($this->model('Banner_model')->setAktif((int) ($in['id'] ?? 0), !empty($in['aktif'])));
    }

    /* POST /admin/bannerhapus {id} — mengarsipkan banner */
    public function bannerhapus() {
        $this->wajibEditor('kelola_banner');
        $in = $this->postJson();
        $this->balasBanner($this->model('Banner_model')->hapus((int) ($in['id'] ?? 0)));
    }

    /* POST /admin/bannerpulih {id} — pulihkan banner dari arsip (kembali nonaktif) */
    public function bannerpulih() {
        $this->wajibEditor('kelola_banner');
        $in = $this->postJson();
        $err = $this->model('Banner_model')->pulihkan((int) ($in['id'] ?? 0));
        $err !== null ? $this->json(['ok' => false, 'error' => $err], 422) : $this->json(['ok' => true]);
    }

    /* POST /admin/bannergeser {id, arah: naik|turun} — ubah urutan tampil */
    public function bannergeser() {
        $this->wajibEditor('kelola_banner');
        $in = $this->postJson();
        $arah = ($in['arah'] ?? '') === 'turun' ? 'turun' : 'naik';
        $this->balasBanner($this->model('Banner_model')->geser((int) ($in['id'] ?? 0), $arah));
    }

    /* /admin/loyalty — Loyalty Card: pantau stamp & reward tiap kartu */
    public function loyalty() {
        Auth::requireRole(['owner', 'admin']);
        $m = $this->model('Loyalty_model');
        try {
            $kartu = $m->semua();
            $aturan = $m->aturanUntukAdmin();
            $siap = true;
        } catch (Throwable $ex) {
            error_log('[loyalty] ' . $ex->getMessage());
            $kartu = [];
            $aturan = [];
            $siap = false;                           // database/loyalty.sql belum dijalankan
        }
        $this->render('admin/loyalty', $this->meta([
            'title' => 'Loyalty Card', 'active' => 'loyalty', 'css' => ['admin', 'voucher', 'loyalty'], 'js' => ['admin', 'loyalty'],
            'siap' => $siap,
            'lyData' => [
                'items' => $kartu, 'aturan' => $aturan, 'boleh' => Auth::izin('kelola_loyalty'),
                'maks' => LOYALTY_STAMP_MAKS, 'min' => LOYALTY_MIN_BELANJA,
                'api' => [
                    'simpan' => url('admin/loyaltysimpan'), 'klaim' => url('admin/loyaltyklaim'), 'stamp' => url('admin/loyaltystamp'),
                    'aturan' => url('admin/loyaltyaturan'), 'detail' => url('admin/loyaltydetail'),
                ],
            ],
            'ring' => Loyalty_model::statistik($kartu),
        ]));
    }

    /* GET /admin/loyaltydetail/{id} — riwayat stamp & reward satu kartu */
    public function loyaltydetail($id = 0) {
        Auth::requireRole(['owner', 'admin']);
        $d = $this->model('Loyalty_model')->detail((int) $id);
        $d === null ? $this->json(['ok' => false, 'error' => 'Kartu tidak ditemukan'], 404) : $this->json(['ok' => true] + $d);
    }

    private function balasLoyalty(?string $err): never {
        if ($err !== null) {
            $this->json(['ok' => false, 'error' => $err], 422);
        }
        $this->json(['ok' => true, 'items' => $this->model('Loyalty_model')->semua()]);
    }

    /* POST /admin/loyaltysimpan {id?, nama, hp, aktif} — buat kartu baru (kode dibuat otomatis) atau ubah data kartu */
    public function loyaltysimpan() {
        $this->wajibEditor('kelola_loyalty');
        $in = $this->postJson();
        $id = (int) ($in['id'] ?? 0);
        $this->balasLoyalty($this->model('Loyalty_model')->simpan($id > 0 ? $id : null, $in));
    }

    /* POST /admin/loyaltyklaim {id} — tandai reward sudah diambil customer */
    public function loyaltyklaim() {
        $this->wajibEditor('kelola_loyalty');
        $in = $this->postJson();
        $this->balasLoyalty($this->model('Loyalty_model')->klaim((int) ($in['id'] ?? 0), Auth::id()));
    }

    /* POST /admin/loyaltystamp {id kartu, pesanan} — stamp manual untuk pesanan lunas yang kartunya belum terpasang */
    public function loyaltystamp() {
        $this->wajibEditor('kelola_loyalty');
        $in = $this->postJson();
        $r = $this->model('Loyalty_model')->stampManual((int) ($in['id'] ?? 0), (string) ($in['pesanan'] ?? ''));
        is_string($r) ? $this->json(['ok' => false, 'error' => $r], 422)
                      : $this->json(['ok' => true, 'hasil' => Loyalty_model::pesanKasir($r), 'items' => $this->model('Loyalty_model')->semua()]);
    }

    /* POST /admin/loyaltyaturan {reward: {"4": "...", "6": "...", "10": "..."}} — ubah nama reward per jumlah stamp */
    public function loyaltyaturan() {
        $this->wajibEditor('kelola_loyalty');
        $in = $this->postJson();
        $err = $this->model('Loyalty_model')->simpanAturan($in);
        $err !== null ? $this->json(['ok' => false, 'error' => $err], 422)
                      : $this->json(['ok' => true, 'aturan' => $this->model('Loyalty_model')->aturanUntukAdmin()]);
    }

    /* /admin/tables — Status Meja */
    public function tables() {
        Auth::requireRole(['owner', 'admin']);
        $admin = $this->model('Admin_model');
        $this->render('admin/tables', $this->meta([
            'title' => 'Status Meja', 'active' => 'status',
            'al' => $admin->alert(), 'areaMeja' => $admin->meja(), 'antri' => $admin->antri(),
            'ring' => $admin->ringkasMeja(), 'laris' => $admin->terlaris()[0] ?? null,
        ]));
    }

    /* /admin/qr — QR Meja: kode unik tiap meja diubah menjadi QR yang bisa dicetak */
    public function qr() {
        Auth::requireRole(['owner', 'admin']);
        $meja = array_map(fn($t) => $t + ['url' => url('scan/qr/' . $t['raw'])], $this->model('Admin_model')->kodeMeja());
        $this->render('admin/qr', $this->meta([
            'title' => 'QR Meja', 'active' => 'qr',
            'css' => ['admin', 'qrmeja'], 'js' => ['admin', 'qrcode', 'qrmeja', 'arsip'],
            'meja' => $meja, 'bolehTambah' => Auth::izin('kelola_meja'),
            'arsip' => $this->model('Admin_model')->arsipMeja(), 'arsipApi' => url('admin/mejapulih'),
            'areaMeja' => array_values(array_unique(array_filter(array_column($meja, 'area')))),
        ]));
    }

    /* POST /admin/mejasimpan {id?, no, area, kursi} — tambah (tanpa id) atau ubah meja */
    public function mejasimpan() {
        $this->wajibEditor('kelola_meja');
        $in  = $this->postJson();
        $id  = (int) ($in['id'] ?? 0);
        $err = $this->model('Admin_model')->simpanMeja($id > 0 ? $id : null, (string) ($in['no'] ?? ''), (string) ($in['area'] ?? ''), (int) ($in['kursi'] ?? 0));
        $err !== null ? $this->json(['ok' => false, 'error' => $err], 422) : $this->json(['ok' => true]);
    }

    /* POST /admin/mejahapus {id} — arsipkan meja */
    public function mejahapus() {
        $this->wajibEditor('kelola_meja');
        $in  = $this->postJson();
        $err = $this->model('Admin_model')->arsipkanMeja((int) ($in['id'] ?? 0));
        $err !== null ? $this->json(['ok' => false, 'error' => $err], 422) : $this->json(['ok' => true]);
    }

    /* POST /admin/mejapulih {id} — pulihkan meja dari arsip */
    public function mejapulih() {
        $this->wajibEditor('kelola_meja');
        $in  = $this->postJson();
        $err = $this->model('Admin_model')->pulihkanMeja((int) ($in['id'] ?? 0));
        $err !== null ? $this->json(['ok' => false, 'error' => $err], 422) : $this->json(['ok' => true]);
    }

    /* /admin/kds — KDS / Dapur */
    public function kds() {
        Auth::requireRole(['owner', 'admin']);
        $admin   = $this->model('Admin_model');
        $tiket   = $admin->tiket();
        $stasiun = $admin->stasiun();
        $menuProses = 0;
        $sla  = 0;
        $sisa = ['all' => 0];
        foreach ($stasiun as $k => $_) {
            $sisa[$k] = 0;
        }
        foreach ($tiket as $t) {
            $sla += !empty($t['sla']) ? 1 : 0;
            foreach ($t['items'] as $it) {
                $menuProses += $it[0];
                if (!$it[4]) {
                    $sisa['all']++;
                    $sisa[$it[3]]++;
                }
            }
        }
        $this->render('admin/kds', $this->meta([
            'title' => 'KDS / Dapur', 'active' => 'kds',
            'tiket' => $tiket, 'stasiun' => $stasiun, 'menuProses' => $menuProses, 'sla' => $sla, 'sisa' => $sisa,
        ]));
    }

    /* /admin/cashier — Kasir & Rekap */
    public function cashier() {
        Auth::requireRole(['owner', 'admin']);
        $admin  = $this->model('Admin_model');
        $trx    = $admin->transaksi();
        $metode = [];
        foreach ($trx as $t) {
            $metode[$t['metode']] = ($metode[$t['metode']] ?? 0) + $t['total'];
        }
        arsort($metode);
        $this->render('admin/cashier', $this->meta([
            'title' => 'Kasir & Rekap', 'active' => 'kasir',
            'trx' => $trx, 'tunggu' => $admin->menunggu(), 'pendapatan' => array_sum(array_column($trx, 'total')), 'metode' => $metode,
        ]));
    }

    /* /admin/qris — Tracking Pembayaran QRIS (Midtrans) */
    public function qris() {
        Auth::requireRole(['owner', 'admin']);
        $t = $this->model('Qris_model')->trackingSegar();
        $this->render('admin/qris', $this->meta([
            'title' => 'Tracking QRIS', 'active' => 'qris', 'js' => ['admin', 'qris-track'],
            'ring' => $t['ringkasan'], 'rows' => $t['rows'], 'dataRoute' => 'admin/qrisdata',
        ]));
    }

    /* GET /admin/qrisdata — dipolling halaman tracking: HTML terbaru */
    public function qrisdata() {
        Auth::requireRole(['owner', 'admin']);
        $t = $this->model('Qris_model')->trackingSegar();
        ob_start();
        partial('templates/qris_track', ['ring' => $t['ringkasan'], 'rows' => $t['rows']]);
        $this->json(['ok' => true, 'html' => (string) ob_get_clean()]);
    }

    /* ---------- Persediaan menu, varian & add-ons, monitoring ---------- */

    /* /admin/persediaan — tambah / kurangi / sesuaikan stok, tampil-sembunyi menu, catat alasan */
    public function persediaan() {
        Auth::requireRole(['owner', 'admin']);
        $stok = $this->model('Stok_model');
        $this->render('admin/persediaan', $this->meta([
            'title' => 'Persediaan Menu', 'active' => 'persediaan', 'css' => ['admin', 'persediaan'], 'js' => ['admin', 'persediaan'],
            'psData' => [
                'items' => $stok->persediaan(), 'boleh' => Auth::izin('kelola_persediaan'),
                'alasan' => array_map(fn($ks) => array_map(fn($k) => [$k, Stok_model::ALASAN[$k]], $ks), Stok_model::ALASAN_MODE),
                'kritis' => Stok_model::KRITIS,
                'api' => ['ubah' => url('admin/stokubah'), 'tampil' => url('admin/stoktampil')],
            ],
        ]));
    }

    /* POST /admin/stokubah {id, mode: tambah|kurangi|set, qty, alasan, catatan} */
    public function stokubah() {
        $this->wajibEditor('kelola_persediaan');
        $in = $this->postJson();
        $r = $this->model('Stok_model')->sesuaikan(
            (int) ($in['id'] ?? 0), (string) ($in['mode'] ?? ''), (int) ($in['qty'] ?? -1),
            (string) ($in['alasan'] ?? ''), isset($in['catatan']) ? (string) $in['catatan'] : null
        );
        is_string($r) ? $this->json(['ok' => false, 'error' => $r], 422) : $this->json(['ok' => true, 'menu' => $r]);
    }

    /* POST /admin/stoktampil {id, tampil: bool} */
    public function stoktampil() {
        $this->wajibEditor('kelola_persediaan');
        $in = $this->postJson();
        $r = $this->model('Stok_model')->setTampil((int) ($in['id'] ?? 0), !empty($in['tampil']));
        is_string($r) ? $this->json(['ok' => false, 'error' => $r], 422) : $this->json(['ok' => true, 'menu' => $r]);
    }

    /* /admin/varian — ketersediaan varian & add-ons (struktur & harga ditetapkan Owner) */
    public function varian() {
        Auth::requireRole(['owner', 'admin']);
        $v = $this->model('Varian_model');
        $this->render('admin/varian', $this->meta([
            'title' => 'Varian & Add-ons', 'active' => 'varian', 'css' => ['admin', 'persediaan'], 'js' => ['admin', 'persediaan'],
            'vrData' => ['menus' => $v->daftar(), 'boleh' => Auth::izin('kelola_varian'), 'api' => ['ubah' => url('admin/opsiubah')]],
            'ring' => $v->ringkas(),
        ]));
    }

    /* POST /admin/opsiubah {id, tersedia: bool} */
    public function opsiubah() {
        $this->wajibEditor('kelola_varian');
        $in = $this->postJson();
        $r = $this->model('Varian_model')->setTersedia((int) ($in['id'] ?? 0), !empty($in['tersedia']));
        is_string($r) ? $this->json(['ok' => false, 'error' => $r], 422) : $this->json(['ok' => true, 'opsi' => $r]);
    }

    /* /admin/monitoring — ringkasan, notifikasi stok menipis/habis, riwayat perubahan */
    public function monitoring() {
        Auth::requireRole(['owner', 'admin']);
        Auth::wajibIzin('lihat_monitoring_stok');
        $stok = $this->model('Stok_model');
        $str  = fn(string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
        $f    = ['menu' => (int) $str('menu'), 'event' => $str('event'), 'source' => $str('source'), 'dari' => $str('dari'), 'sampai' => $str('sampai')];
        $per  = 20;
        $hal  = max(1, (int) $str('hal'));
        $r    = $stok->riwayat($f, $per, ($hal - 1) * $per);
        $this->render('admin/monitoring', $this->meta([
            'title' => 'Monitoring Stok', 'active' => 'monitoring', 'css' => ['admin', 'persediaan'],
            'ring' => $stok->ringkas(), 'varian' => $this->model('Varian_model')->ringkas(),
            'peringatan' => $stok->peringatan(), 'namaMenu' => $stok->namaMenu(),
            'f' => $f, 'rows' => $r['rows'], 'total' => $r['total'], 'hal' => $hal, 'halMaks' => max(1, (int) ceil($r['total'] / $per)),
        ]));
    }
}