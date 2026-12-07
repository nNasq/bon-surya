<?php
declare(strict_types=1);

/* Alamat dasar aplikasi (folder public). Otomatis mengikuti host & folder tempat aplikasi dijalankan,
 * mis. http://localhost/PBL_Frontend/public. Isi manual bila perlu, contoh:
 *   define('BASEURL', 'http://localhost/PBL_Frontend/public');
 */
(function (): void {
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? '') === '443';
    $dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    define('BASEURL', ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir);
    define('IS_HTTPS', $https);
})();

date_default_timezone_set('Asia/Jakarta');

const APP_NAME     = 'Bon Surya';
const APP_ADDRESS  = 'Jl. Bromo No.5A, Malang';
const PEMBULATAN   = 100;           // total tagihan dibulatkan ke kelipatan ini (isi 100 atau 500)
const PAJAK_SERVIS = 0.10;          // dipakai untuk tampilan keranjang (nilai resmi: pbl_restaurant_profile.pb1_percent)
const BATAS_BAYAR  = 5 * 60;

/* Info tambahan di struk digital. Ganti nilainya, atau isi lewat environment variable (WIFI_NAMA, WIFI_PASSWORD, LINK_KRITIK_SARAN).
 * Kosongkan salah satu untuk menyembunyikan barisnya di struk. */
define('WIFI_NAMA',        getenv('WIFI_NAMA')        !== false ? getenv('WIFI_NAMA')        : 'BonSurya-Guest');
define('WIFI_PASSWORD',    getenv('WIFI_PASSWORD')    !== false ? getenv('WIFI_PASSWORD')    : 'bonsurya2026');
define('LINK_KRITIK_SARAN', getenv('LINK_KRITIK_SARAN') !== false ? getenv('LINK_KRITIK_SARAN') : 'https://tally.so/r/2jPQPA');

/* Loyalty card: total pesanan (yang dibayar) minimal ini = 1 stamp; kartu penuh pada stamp ke-LOYALTY_STAMP_MAKS lalu siklus baru.
 * Reward per jumlah stamp (4, 6, 10) ada di tabel pbl_lc_rules dan bisa diubah admin. */
const LOYALTY_MIN_BELANJA = 350000;
const LOYALTY_STAMP_MAKS  = 10;

/* Target omzet (belum ada kolomnya di database) untuk halaman Analisis Penjualan admin */
const TARGET_HARIAN   = 6500000;
const TARGET_MINGGUAN = 45500000;
const TARGET_BULANAN  = 195000000;

/* Staf otomatis keluar bila tidak aktif selama ini (detik) */
const STAFF_IDLE = 8 * 3600;

/* Batas percobaan login gagal: MAKS per JENDELA detik (per username dan per IP) */
const LOGIN_MAKS    = 5;
const LOGIN_JENDELA = 15 * 60;

/* Mode pengembangan: aktif kecuali server diberi APP_ENV=production.
 * Di mode ini halaman login menampilkan akun contoh, /scan menampilkan daftar QR meja, dan error 500 menampilkan pesan asli. */
define('APP_DEBUG', getenv('APP_ENV') !== 'production');

/* PostgreSQL — bisa dioverride lewat environment variable (DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS) */
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '5432');
define('DB_NAME', getenv('DB_NAME') ?: 'bon_surya');
define('DB_USER', getenv('DB_USER') ?: 'postgres');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '12345678');
/* ===== MIDTRANS (payment gateway QRIS) ===== */
define('MIDTRANS_SERVER_KEY', getenv('MIDTRANS_SERVER_KEY') ?: 'SB-Mid-server-uD1rpvaHNaWamwxZ2bnydtxk');
//                                                              ^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^
//   >>> GANTI tulisan di atas dengan Server Key sandbox Anda, contoh: 'SB-Mid-server-AbCdEf123...'
define('MIDTRANS_BASE_URL', 'https://api.sandbox.midtrans.com');   // sandbox. Produksi nanti: https://api.midtrans.com