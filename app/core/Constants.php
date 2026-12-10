<?php
declare(strict_types=1);

/* Alamat dasar aplikasi (folder public). Otomatis mengikuti host & folder tempat aplikasi dijalankan,
 * mis. http://localhost/PBL_Frontend/public. Isi manual bila perlu, contoh:
 *   define('BASEURL', 'http://localhost/PBL_Frontend/public');
 */
(function (): void {
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? '') === '443';
    /* Di Vercel, TLS diakhiri di edge: skema asli dikirim lewat header X-Forwarded-Proto */
    if (getenv('VERCEL') && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        $https = true;
    }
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

/* Mode pengembangan: aktif kecuali server diberi APP_ENV=production.
 * Di mode ini halaman login menampilkan akun contoh, /scan menampilkan daftar QR meja, dan error 500 menampilkan pesan asli. */
define('APP_DEBUG', getenv('APP_ENV') !== 'production' && !getenv('VERCEL'));   // di Vercel selalu mode produksi

/* Sesi di database (wajib di Vercel; lokal tetap pakai file kecuali SESSION_DRIVER=db) */
define('SESSION_DB', getenv('SESSION_DRIVER') === 'db' || (bool) getenv('VERCEL'));

/* PostgreSQL / Neon.
 * Cara utama : DATABASE_URL (connection string Neon, pakai yang "pooled"), contoh
 *              postgresql://user:pass@ep-xxxx-pooler.ap-southeast-1.aws.neon.tech/neondb?sslmode=require
 * Cara lokal : DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS */
(function (): void {
    $url = getenv('DATABASE_URL') ?: (getenv('POSTGRES_URL') ?: '');
    $u   = $url !== '' ? (parse_url($url) ?: []) : [];
    $q   = [];
    parse_str((string) ($u['query'] ?? ''), $q);
    $host = (string) ($u['host'] ?? (getenv('DB_HOST') ?: '127.0.0.1'));

    define('DB_HOST', $host);
    define('DB_PORT', (string) ($u['port'] ?? (getenv('DB_PORT') ?: '5432')));
    define('DB_NAME', isset($u['path']) ? rawurldecode(ltrim($u['path'], '/')) : (getenv('DB_NAME') ?: 'bon_surya'));
    define('DB_USER', isset($u['user']) ? rawurldecode($u['user']) : (getenv('DB_USER') ?: 'postgres'));
    define('DB_PASS', isset($u['pass']) ? rawurldecode($u['pass']) : (getenv('DB_PASS') !== false ? getenv('DB_PASS') : '12345678'));
    /* Neon wajib SSL. Lokal (127.0.0.1) tanpa SSL. */
    define('DB_SSLMODE', (string) ($q['sslmode'] ?? (getenv('DB_SSLMODE') ?: (str_ends_with($host, 'neon.tech') ? 'require' : ''))));
})();

/* ===== MIDTRANS (payment gateway QRIS) ===== */
define('MIDTRANS_SERVER_KEY', trim((string) getenv('MIDTRANS_SERVER_KEY')));   // isi lewat environment variable, jangan ditulis di kode
define('MIDTRANS_BASE_URL', rtrim(trim((string) getenv('MIDTRANS_BASE_URL')) ?: 'https://api.sandbox.midtrans.com', '/'));   // sandbox. Produksi: https://api.midtrans.com

/* Kunci verifikasi webhook. Akun baru/yang sudah ganti key punya Signature Secret Key terpisah; bila kosong dipakai Server Key. */
define('MIDTRANS_SIGNATURE_KEY', trim((string) getenv('MIDTRANS_SIGNATURE_KEY')) ?: MIDTRANS_SERVER_KEY);

/* ===== MUTASIKU (payment gateway QRIS) — semuanya lewat environment variable di Vercel, jangan ditulis di kode =====
 * MUTASIKU_API_KEY         : API key dari dashboard Mutasiku
 * MUTASIKU_WALLET_ID       : walletAccountId (UUID akun wallet untuk gateway)
 * MUTASIKU_WEBHOOK_SECRET  : secret webhook (untuk memverifikasi signature di /webhook/mutasiku) */
define('MUTASIKU_API_KEY', trim((string) getenv('MUTASIKU_API_KEY')));
define('MUTASIKU_WALLET_ID', trim((string) getenv('MUTASIKU_WALLET_ID')));
define('MUTASIKU_WEBHOOK_SECRET', trim((string) getenv('MUTASIKU_WEBHOOK_SECRET')));
define('MUTASIKU_BASE_URL', 'https://mutasiku.co.id/api/v1');

/* Diagnosa sementara: isi environment variable SHOW_ERROR_DETAIL=1 di Vercel agar halaman error menampilkan pesan aslinya.
 * Gunakan hanya untuk mencari penyebab error, lalu HAPUS variabelnya (pesan error bisa membocorkan struktur database). */
define('SHOW_ERROR_DETAIL', getenv('SHOW_ERROR_DETAIL') === '1');
