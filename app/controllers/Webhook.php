<?php
declare(strict_types=1);

/**
 * Penerima webhook dari luar. SENGAJA tanpa CustomerSession::wajib() / CSRF: pemanggilnya server Mutasiku,
 * bukan browser pelanggan. Keamanannya ada di verifikasi signature HMAC.
 *
 * URL untuk form pengajuan Mutasiku:  https://<domain-anda>/webhook/mutasiku
 */
class Webhook extends Controller
{
    /* POST /webhook/midtrans — Payment Notification URL di dashboard Midtrans */
    public function midtrans()
    {
        $n = json_decode((string) file_get_contents('php://input'), true);
        if (!is_post() || !is_array($n) || !Midtrans::signatureValid($n)) {
            $this->json(['received' => false], 403);
        }
        $mt = (string) $n['order_id'];
        if (db_val('SELECT 1 FROM pbl_midtrans_payments WHERE mt_order_id = ?', [$mt]) !== null) {
            $this->model('Qris_model')->sinkron($mt);   // gagal = HTTP 500, Midtrans akan mengirim ulang
        }
        $this->json(['received' => true]);
    }

    /* POST /webhook/mutasiku */
    public function mutasiku()
    {
        if (!is_post()) {
            $this->json(['received' => false, 'error' => 'Gunakan POST'], 405);
        }

        $raw = (string) file_get_contents('php://input');
        if (!Mutasiku::signatureValid($raw, $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? null)) {
            error_log('[Mutasiku] webhook ditolak: signature tidak valid');
            $this->json(['error' => 'Invalid signature'], 401);
        }

        $p     = json_decode($raw, true) ?: [];
        $event = (string) ($p['type'] ?? $p['event'] ?? '');
        $d     = is_array($p['data'] ?? null) ? $p['data'] : [];

        /* Hanya payment.completed yang melunasi pesanan. Event lain (payment.created dll) cukup dijawab 200. */
        if ($event === 'payment.completed' && ($d['status'] ?? '') === 'COMPLETED') {
            $order = (string) ($d['orderId'] ?? '');
            $nominal = (int) round((float) ($d['amount'] ?? 0));
            if ($order !== '' && !Mutasiku::tandaiLunas($order, $nominal)) {
                error_log('[Mutasiku] webhook diabaikan: order ' . $order . ' tidak dikenal atau nominal ' . $nominal . ' tidak cocok');
            }
        }

        $this->json(['received' => true]);
    }
}
