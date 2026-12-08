<?php
declare(strict_types=1);

require_once 'core/Constants.php';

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
session_start();

require_once 'core/Database.php';
require_once 'core/Helpers.php';
require_once 'core/Auth.php';
require_once 'core/CustomerSession.php';
require_once 'core/App.php';
require_once 'core/Controller.php';
require_once 'core/Midtrans.php';

/* Error tak tertangani (mis. database mati) -> halaman 500 yang ramah, detail hanya di log */
set_exception_handler(function (Throwable $ex): void {
    error_log('[' . APP_NAME . '] ' . get_class($ex) . ': ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    /* Request dari fetch() (header CSRF / Accept JSON): balas JSON, bukan halaman HTML, supaya layar kasir/dapur/pelayan
       menampilkan pesan galat yang sebenarnya, bukan "Unexpected token '<'" */
    if (isset($_SERVER['HTTP_X_CSRF_TOKEN']) || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => APP_DEBUG ? $ex->getMessage() : 'Terjadi kesalahan di server, coba lagi'], JSON_UNESCAPED_UNICODE);
        return;
    }
    $detail = APP_DEBUG ? $ex->getMessage() : '';
    $title  = 'Terjadi kesalahan';
    $css    = ['menu'];
    $layout = 'customer';
    $bodyClass = 'wide';
    require __DIR__ . '/views/templates/header.php';
    require __DIR__ . '/views/errors/500.php';
    require __DIR__ . '/views/templates/footer.php';
});