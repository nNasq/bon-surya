<?php
/* Untuk server bawaan PHP (tanpa Apache/.htaccess):
 *   php -S localhost:8000 -t public public/router.php
 */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path !== '/' && is_file(__DIR__ . $path)) {
    return false;               // file statis (css, js, gambar) dilayani langsung
}
$_GET['url'] = trim((string) $path, '/');
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/index.php';
