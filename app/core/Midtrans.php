<?php
declare(strict_types=1);

class Midtrans
{
    /** True bila server key sudah diisi (environment variable MIDTRANS_SERVER_KEY). */
    public static function tersedia(): bool
    {
        return MIDTRANS_SERVER_KEY !== '' && MIDTRANS_SERVER_KEY !== 'ISI_SERVER_KEY_SANDBOX_DI_SINI';
    }

    private static function call(string $method, string $path, ?array $body = null): array
    {
        if (MIDTRANS_SERVER_KEY === '' || MIDTRANS_SERVER_KEY === 'ISI_SERVER_KEY_SANDBOX_DI_SINI') {
            throw new RuntimeException('Server key Midtrans belum diisi (environment variable MIDTRANS_SERVER_KEY)');
        }
        $ch = curl_init(MIDTRANS_BASE_URL . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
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
        curl_close($ch);
        return json_decode((string) $res, true) ?: [];
    }

    /** Buat QRIS untuk satu pesanan. Mengembalikan URL gambar QR (PNG) dari Midtrans. */
    public static function buatQris(string $orderId, int $total, int $menit): string
    {
        $r = self::call('POST', '/v2/charge', [
            'payment_type'        => 'qris',
            'transaction_details' => ['order_id' => $orderId, 'gross_amount' => $total],
            'qris'                => ['acquirer' => 'gopay'],
            'custom_expiry'       => ['expiry_duration' => max(1, $menit), 'unit' => 'minute'],
        ]);
        foreach ($r['actions'] ?? [] as $a) {
            if (($a['name'] ?? '') === 'generate-qr-code') {
                return (string) $a['url'];
            }
        }
        throw new RuntimeException('Gagal membuat QRIS: ' . ($r['status_message'] ?? 'respons tidak dikenal'));
    }

    /** Status transaksi: pending | settlement | expire | cancel | deny. */
    public static function status(string $orderId): array
    {
        return self::call('GET', '/v2/' . rawurlencode($orderId) . '/status');
    }
}