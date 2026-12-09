<?php
declare(strict_types=1);

require_once __DIR__ . '/core/Constants.php';
require_once __DIR__ . '/core/Database.php';
require_once __DIR__ . '/core/Helpers.php';
require_once __DIR__ . '/core/DbSession.php';
require_once __DIR__ . '/core/Auth.php';
require_once __DIR__ . '/core/CustomerSession.php';
require_once __DIR__ . '/core/App.php';
require_once __DIR__ . '/core/Controller.php';
require_once __DIR__ . '/core/Midtrans.php';
require_once __DIR__ . '/core/Mutasiku.php';
require_once __DIR__ . '/core/MediaStore.php';

/* Error tak tertangani (mis. database mati) -> halaman 500 yang ramah, detail hanya di log */
set_exception_handler(function (Throwable $ex): void {
    /* Kode galat pendek: tampil di layar & ikut tercatat di log (Vercel > Logs), jadi penyebab asli mudah dicari tanpa membuka detail ke pengunjung */
    $errId = strtoupper(bin2hex(random_bytes(3)));
    if (isset($GLOBALS['__db_first_error'])) { error_log('[' . APP_NAME . '] #' . $errId . ' kegagalan pertama: ' . $GLOBALS['__db_first_error']); }
    error_log('[' . APP_NAME . '] #' . $errId . ' ' . ($_SERVER['REQUEST_METHOD'] ?? '-') . ' ' . ($_SERVER['REQUEST_URI'] ?? '-') . ' → '
        . get_class($ex) . ': ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    /* Request dari fetch() (header CSRF / Accept JSON): balas JSON, bukan halaman HTML, supaya layar kasir/dapur/pelayan
       menampilkan pesan galat yang sebenarnya, bukan "Unexpected token '<'" */
    if (isset($_SERVER['HTTP_X_CSRF_TOKEN']) || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => (APP_DEBUG || SHOW_ERROR_DETAIL) ? $ex->getMessage() : 'Terjadi kesalahan di server, coba lagi (kode ' . $errId . ')'], JSON_UNESCAPED_UNICODE);
        return;
    }
    $detail = (APP_DEBUG || SHOW_ERROR_DETAIL) ? get_class($ex) . ': ' . $ex->getMessage() . ' @ ' . basename($ex->getFile()) . ':' . $ex->getLine() . (isset($GLOBALS['__db_first_error']) ? "\nKEGAGALAN PERTAMA: " . $GLOBALS['__db_first_error'] : '') : '';
    $title  = 'Terjadi kesalahan';
    $css    = ['menu'];
    $layout = 'customer';
    $bodyClass = 'wide';
    require __DIR__ . '/views/templates/header.php';
    require __DIR__ . '/views/errors/500.php';
    require __DIR__ . '/views/templates/footer.php';
});

/* Session aman: cookie HttpOnly + SameSite, hanya lewat HTTPS bila situs memakai HTTPS */
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => IS_HTTPS,
    'httponly' => true,
    'samesite' => 'Lax',
]);

/* Di Vercel (atau SESSION_DRIVER=db) sesi disimpan di PostgreSQL, bukan di file lokal */
if (SESSION_DB) {
    $ttl = STAFF_IDLE + 3600;
    ini_set('session.gc_maxlifetime', (string) $ttl);
    session_set_save_handler(new DbSession($ttl), true);
}
session_start();
