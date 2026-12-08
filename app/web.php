<?php
/* Logika pintu masuk web. Dipakai oleh api/index.php (Vercel) dan public/index.php (lokal/Apache).
 * Ditaruh di luar /public supaya tidak pernah dilayani sebagai file statis di Vercel. */

/* Foto menu unggahan admin disimpan di database (disk Vercel hanya-baca). Foto bawaan tetap file statis
 * dan tidak sampai ke sini. Dilayani sebelum sesi dimulai supaya respons bisa di-cache CDN (tanpa Set-Cookie). */
$__path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (preg_match('#/assets/img/(menu-[A-Za-z0-9_-]+\.(?:jpg|png|webp))$#', $__path, $__m)) {
    require_once __DIR__ . '/core/Constants.php';
    require_once __DIR__ . '/core/Database.php';
    require_once __DIR__ . '/core/MediaStore.php';
    MediaStore::tampilkan($__m[1]);
}

require_once __DIR__ . '/init.php';
$app = new App();
