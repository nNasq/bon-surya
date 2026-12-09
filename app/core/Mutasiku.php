<?php
declare(strict_types=1);

/**
 * Payment gateway QRIS lewat Mutasiku (https://mutasiku.co.id/api-docs).
 *
 * Alur:
 *  1. Payment::index() memanggil Mutasiku::buatQris() -> dapat gambar QR + id pembayaran, dicatat di pbl_mutasiku_payments.
 *  2. Pelanggan membayar. Mutasiku memanggil POST /webhook/mutasiku (controller Webhook) -> baris itu ditandai 'paid'.
 *  3. Browser pelanggan tetap polling /payment/cek; server membaca baris tadi dan, bila lunas, membuat pesanan LUNAS.
 *     Bila webhook terlambat, cek() juga menanyakan status langsung ke Mutasiku sebagai cadangan.
 */
class Mutasiku
{
    private static function call(string $method, string $path, ?array $body = null): array
    {
        if (MUTASIKU_API_KEY === '' || MUTASIKU_WALLET_ID === '') {
            throw new RuntimeException('MUTASIKU_API_KEY / MUTASIKU_WALLET_ID belum diisi (environment variable)');
        }
        $ch = curl_init(MUTASIKU_BASE_URL . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Content-Type: application/json',
                'x-api-key: ' . MUTASIKU_API_KEY,
            ],
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $res = curl_exec($ch);
        if ($res === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('Mutasiku tidak terjangkau: ' . $err);
        }
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode((string) $res, true);
        if (!is_array($json)) {
            throw new RuntimeException('Mutasiku membalas bukan JSON (HTTP ' . $http . '): ' . mb_substr(strip_tags((string) $res), 0, 200));
        }
        if ($http >= 400 || ($json['status'] ?? '') === 'error') {
            throw new RuntimeException('Mutasiku menolak (HTTP ' . $http . '): ' . ($json['error'] ?? $json['message'] ?? 'tanpa pesan'));
        }
        return $json['data'] ?? [];
    }

    /**
     * Buat QRIS dinamis untuk satu pesanan dan catat di database.
     * Mengembalikan ['url' => gambar QR, 'payment_id' => ..., 'total' => nominal yang harus dibayar pelanggan].
     * Mutasiku menambahkan kode unik ke nominal, jadi 'total' bisa sedikit lebih besar dari $nominal.
     */
    public static function buatQris(string $orderCode, int $nominal): array
    {
        $d = self::call('POST', '/payments', [
            'amount'          => $nominal,
            'walletAccountId' => MUTASIKU_WALLET_ID,
            'redirectUrl'     => url('status'),
            'orderId'         => $orderCode,
            'type'            => 'QRIS-DYNAMIC',
        ]);
        $url = (string) ($d['qrisImage'] ?? '');
        $pid = (string) ($d['id'] ?? '');
        if ($url === '' || $pid === '') {
            throw new RuntimeException('Gagal membuat QRIS: respons Mutasiku tidak lengkap');
        }
        $total = (int) ($d['totalAmount'] ?? $nominal);

        db_run(
            "INSERT INTO pbl_mutasiku_payments (order_code, payment_id, amount, total_amount, status, expires_at)
             VALUES (?, ?, ?, ?, 'pending', ?)
             ON CONFLICT (order_code) DO UPDATE
               SET payment_id = EXCLUDED.payment_id, amount = EXCLUDED.amount, total_amount = EXCLUDED.total_amount,
                   status = 'pending', paid_at = NULL, expires_at = EXCLUDED.expires_at",
            [$orderCode, $pid, $nominal, $total, !empty($d['expiresAt']) ? date('Y-m-d H:i:s', strtotime((string) $d['expiresAt'])) : null]
        );
        return ['url' => $url, 'payment_id' => $pid, 'total' => $total];
    }

    /** Status pembayaran dari Mutasiku (cadangan bila webhook belum masuk). */
    public static function status(string $paymentId): array
    {
        return self::call('GET', '/payments/status/' . rawurlencode($paymentId));
    }

    /** Apakah pesanan dengan kode ini sudah ditandai lunas di database (oleh webhook atau cadangan polling)? */
    public static function sudahLunas(string $orderCode): bool
    {
        return db_val("SELECT 1 FROM pbl_mutasiku_payments WHERE order_code = ? AND status = 'paid'", [$orderCode]) !== null;
    }

    /**
     * Tandai lunas. Idempoten: event yang terkirim dua kali tidak berefek ganda.
     * $dibayar = nominal yang dilaporkan Mutasiku; harus berada di antara nominal pesanan dan nominal + kode unik,
     * supaya event dengan nominal ganjil tidak bisa melunasi pesanan lain.
     * Mengembalikan true bila baris ditemukan dan nominalnya wajar.
     */
    public static function tandaiLunas(string $orderCode, int $dibayar): bool
    {
        $row = db_one('SELECT amount, total_amount FROM pbl_mutasiku_payments WHERE order_code = ?', [$orderCode]);
        if ($row === null) {
            return false;
        }
        $min = (int) $row['amount'];
        $max = max((int) $row['total_amount'], $min) + 999;
        if ($dibayar < $min || $dibayar > $max) {
            return false;
        }
        db_run("UPDATE pbl_mutasiku_payments SET status = 'paid', paid_at = CURRENT_TIMESTAMP WHERE order_code = ? AND status <> 'paid'", [$orderCode]);
        return true;
    }

    /**
     * Cek signature webhook. Mutasiku menghitung HMAC-SHA256 (hex) dari JSON.stringify(payload.data) dengan secret webhook.
     * JSON hasil json_encode PHP bisa berbeda tipis dari JSON.stringify (escape "/", unicode, angka desimal), jadi yang
     * dihitung adalah potongan teks "data" apa adanya dari body mentah; json_encode hanya dipakai sebagai kandidat kedua.
     */
    public static function signatureValid(string $rawBody, ?string $signature): bool
    {
        if (MUTASIKU_WEBHOOK_SECRET === '' || $signature === null || $signature === '') {
            return false;
        }
        $kandidat = [];
        $mentah = self::potonganData($rawBody);
        if ($mentah !== null) {
            $kandidat[] = $mentah;
        }
        $arr = json_decode($rawBody, true);
        if (is_array($arr) && isset($arr['data'])) {
            $kandidat[] = json_encode($arr['data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $kandidat[] = json_encode($arr['data']);
        }
        foreach ($kandidat as $k) {
            if (hash_equals(hash_hmac('sha256', (string) $k, MUTASIKU_WEBHOOK_SECRET), strtolower(trim($signature)))) {
                return true;
            }
        }
        return false;
    }

    /** Ambil teks nilai kunci "data" di level teratas JSON (objek/array), persis seperti di body. */
    private static function potonganData(string $json): ?string
    {
        $n = strlen($json);
        $depth = 0;
        $i = 0;
        while ($i < $n) {
            $c = $json[$i];
            if ($c === '"') {                                   // baca string utuh
                $j = $i + 1;
                while ($j < $n && $json[$j] !== '"') {
                    $j += $json[$j] === '\\' ? 2 : 1;
                }
                $teks = substr($json, $i + 1, $j - $i - 1);
                if ($depth === 1 && $teks === 'data') {
                    $k = $j + 1;
                    while ($k < $n && ctype_space($json[$k])) { $k++; }
                    if (($json[$k] ?? '') !== ':') {            // itu nilai string, bukan kunci
                        $i = $j + 1;
                        continue;
                    }
                    $k++;
                    while ($k < $n && ctype_space($json[$k])) { $k++; }
                    if (($json[$k] ?? '') !== '{' && ($json[$k] ?? '') !== '[') {
                        return null;
                    }
                    $mulai = $k;
                    $d = 0;
                    for (; $k < $n; $k++) {
                        $ch = $json[$k];
                        if ($ch === '"') {
                            $k++;
                            while ($k < $n && $json[$k] !== '"') {
                                $k += $json[$k] === '\\' ? 2 : 1;
                            }
                        } elseif ($ch === '{' || $ch === '[') {
                            $d++;
                        } elseif ($ch === '}' || $ch === ']') {
                            $d--;
                            if ($d === 0) {
                                return substr($json, $mulai, $k - $mulai + 1);
                            }
                        }
                    }
                    return null;
                }
                $i = $j + 1;
                continue;
            }
            if ($c === '{' || $c === '[') { $depth++; }
            elseif ($c === '}' || $c === ']') { $depth--; }
            $i++;
        }
        return null;
    }
}
