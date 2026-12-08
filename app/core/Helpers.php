<?php
declare(strict_types=1);

/** Format rupiah: 22000 -> "Rp 22.000" */
/** Bulatkan total ke kelipatan terdekat PEMBULATAN (mis. 105.640 -> 105.600). Dipakai semua perhitungan total. */
function bulatkan(int $n): int
{
    return (int) (round($n / PEMBULATAN) * PEMBULATAN);
}

/** Teks selisih pembulatan, mis. "+ Rp 30" atau "− Rp 40". */
function rp_selisih(int $n): string
{
    return ($n > 0 ? '+ ' : '− ') . rp(abs($n));
}

function rp(int $n): string
{
    return 'Rp ' . number_format($n, 0, ',', '.');
}

/** Escape output HTML */
function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** File statis di folder public: asset('css/style.css') */
function asset(string $path): string
{
    $path = ltrim($path, '/');
    $file = dirname(__DIR__, 2) . '/public/' . $path;
    $v = is_file($file) ? '?v=' . filemtime($file) : '';   // browser memuat ulang bila file berubah
    return BASEURL . '/' . $path . $v;
}

/** URL halaman: url('menu/detail/3', ['from' => 'cart']) -> BASEURL/menu/detail/3?from=cart */
function url(string $path = 'home', array $query = []): string
{
    return BASEURL . '/' . ltrim($path, '/') . ($query ? '?' . http_build_query($query) : '');
}

function redirect(string $path, array $query = []): never
{
    header('Location: ' . url($path, $query));
    exit;
}

/** Sisipkan potongan view: partial('templates/page_top', [...]) */
function partial(string $name, array $vars = []): void
{
    extract($vars, EXTR_SKIP);
    include __DIR__ . '/../views/' . $name . '.php';
}

/** Nomor meja milik sesi customer (dari QR). '' bila belum scan. */
function meja(): string
{
    return CustomerSession::tableNumber();
}

/** Area meja (mis. 'Area Indoor AC') dari database. */
function meja_area(): string
{
    return CustomerSession::tableSection();
}

/** Token CSRF untuk form & request API */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

/** Cek token CSRF yang dikirim klien. */
function csrf_ok(?string $sent): bool
{
    return is_string($sent) && $sent !== '' && hash_equals(csrf_token(), $sent);
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Kode acak huruf besar + angka tanpa 0/O/1/I — sama dengan pbl_random_code() di database. */
function random_code(int $len = 8): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $max   = strlen($chars) - 1;
    $out   = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $chars[random_int(0, $max)];
    }
    return $out;
}

/** IP klien. Di Vercel, REMOTE_ADDR adalah proxy; header X-Real-IP diisi/ditimpa oleh Vercel sehingga bisa dipercaya. */
function client_ip(): string
{
    if (getenv('VERCEL') && !empty($_SERVER['HTTP_X_REAL_IP'])) {
        return substr((string) $_SERVER['HTTP_X_REAL_IP'], 0, 45);
    }
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/** Selisih detik sejak timestamp PostgreSQL (string) sampai sekarang. */
function detik_sejak(?string $ts): int
{
    return $ts === null || $ts === '' ? 0 : max(0, time() - (int) strtotime($ts));
}

/**
 * Kategori pembayaran kasir. Kunci = nilai "via" dari layar kasir.
 * [kolom payment_method, kolom payment_category, label tampilan]
 */
function kategori_bayar(): array
{
    return [
        'Tunai'  => ['cash', 'tunai',     'Tunai'],
        'Debit'  => ['card', 'non_tunai', 'Non Tunai (Debit)'],
        'Online' => ['qris', 'online',    'Online'],
    ];
}

/** Label kategori dari nilai kolom payment_method (cash/card/qris). */
function label_metode(?string $metode): string
{
    foreach (kategori_bayar() as [$m, , $label]) {
        if ($m === $metode) {
            return $label;
        }
    }
    return (string) $metode;
}

/** Nilai payment_category dari kolom payment_method (cash/card/qris). */
function kategori_dari_metode(string $metode): string
{
    foreach (kategori_bayar() as [$m, $k]) {
        if ($m === $metode) {
            return $k;
        }
    }
    return 'online';
}

/**
 * Urutan meja untuk ORDER BY: per area (Indoor, lalu Outdoor, lalu lainnya), lalu nomor meja secara numerik
 * (1, 2, 3 ... 10, bukan 1, 10, 2 ...). $a = alias tabel pbl_tables.
 */
function urut_meja(string $a = 't'): string
{
    return "CASE WHEN $a.section ILIKE '%indoor%' THEN 0 WHEN $a.section ILIKE '%outdoor%' THEN 1 ELSE 2 END, $a.section, "
         . "NULLIF(regexp_replace($a.table_number, '\\D', '', 'g'), '')::bigint NULLS LAST, $a.table_number";
}

/** Kode unik meja untuk ditampilkan: ABCDEFGH -> ABCD-EFGH */
function kode_meja(string $kode): string
{
    $k = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $kode));
    return strlen($k) === 8 ? substr($k, 0, 4) . '-' . substr($k, 4) : $k;
}

/** Rapikan kode yang diketik orang: buang spasi/strip, huruf besar. */
function normalisasi_kode(string $kode): string
{
    return strtoupper(preg_replace('/[\s\-]+/', '', $kode));
}