<?php
/**
 * Pintu masuk Vercel (serverless). Semua request yang bukan file statis di /public
 * (css, js, assets) diarahkan ke sini oleh vercel.json, lalu diteruskan ke aplikasi
 * yang sama persis dengan public/index.php.
 */
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (str_starts_with($path, '/api/index.php')) {
    $path = substr($path, strlen('/api/index.php'));
}
$_GET['url'] = trim($path, '/');            // sama seperti public/router.php
$_SERVER['SCRIPT_NAME'] = '/index.php';     // BASEURL = root domain

require __DIR__ . '/../public/index.php';
