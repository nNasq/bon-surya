<?php
declare(strict_types=1);

class Midtrans
{
    private static function call(string $method, string $path, ?array $body = null): array
    {
        if (MIDTRANS_SERVER_KEY === '' || MIDTRANS_SERVER_KEY === 'ISI_SERVER_KEY_SANDBOX_DI_SINI') {
            throw new RuntimeException('Server key Midtrans belum diisi (environment variable MIDTRANS_SERVER_KEY)');
        }
        $ch = curl_init(MIDTRANS_BASE_URL . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Content-Type: application/json',
                'Authorization: Basic ' . base64_encode(MIDTRANS_SERVER_KEY . ':'),
            ],
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $res = curl_exec($ch);
        if ($res === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('Midtrans tidak terjangkau: ' . $err);
        }
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode((string) $res, true);
        if (!is_array($json)) {
            throw new RuntimeException('Midtrans membalas bukan JSON (HTTP ' . $http . '): ' . mb_substr(strip_tags((string) $res), 0, 200));
        }
        /* 401 = server key salah / tertukar sandbox<->production. Pesan Midtrans ikut dicatat supaya mudah dilacak di log. */
        if ($http === 401 || $http === 403) {
            throw new RuntimeException('Midtrans menolak server key (HTTP ' . $http . '): ' . ($json['status_message'] ?? $json['error_messages'][0] ?? 'tanpa pesan')
                . ' — pastikan MIDTRANS_SERVER_KEY & MIDTRANS_BASE_URL cocok (sandbox / production)');
        }
        return $json;
    }

    /** Buat QRIS. Mengembalikan ['url' => gambar QR, 'trx' => transaction_id]. */
    public static function buatQris(string $orderId, int $total, int $menit): array
    {
        $r = self::call('POST', '/v2/charge', [
            'payment_type'        => 'qris',
            'transaction_details' => ['order_id' => $orderId, 'gross_amount' => $total],
            'qris'                => ['acquirer' => 'gopay'],
            'custom_expiry'       => ['expiry_duration' => max(1, $menit), 'unit' => 'minute'],
        ]);
        foreach ($r['actions'] ?? [] as $a) {
            if (($a['name'] ?? '') === 'generate-qr-code') {
                return ['url' => (string) $a['url'], 'trx' => (string) ($r['transaction_id'] ?? '')];
            }
        }
        throw new RuntimeException('Gagal membuat QRIS: ' . ($r['status_message'] ?? 'respons tidak dikenal'));
    }

    public static function batal(string $orderId): array
    {
        return self::call('POST', '/v2/' . rawurlencode($orderId) . '/cancel');
    }

    /** Verifikasi notifikasi: SHA512(order_id + status_code + gross_amount + secret). */
    public static function signatureValid(array $n): bool
    {
        if (MIDTRANS_SIGNATURE_KEY === '') {
            return false;
        }
        $hit = hash('sha512', ($n['order_id'] ?? '') . ($n['status_code'] ?? '') . ($n['gross_amount'] ?? '') . MIDTRANS_SIGNATURE_KEY);
        return hash_equals($hit, (string) ($n['signature_key'] ?? ''));
    }

    /** Status transaksi: pending | settlement | expire | cancel | deny. */
    public static function status(string $orderId): array
    {
        return self::call('GET', '/v2/' . rawurlencode($orderId) . '/status');
    }
}