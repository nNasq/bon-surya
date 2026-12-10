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

    /* ================= SIMULASI QRIS (SANDBOX SAJA) =================
     * Simulator Midtrans (simulator.sandbox.midtrans.com) hanyalah halaman web: tempel URL gambar QR -> pilih penerbit -> Bayar.
     * Fungsi di bawah menjalankan langkah-langkah itu dari SERVER (cookie dipertahankan, formulir diisi otomatis),
     * sehingga pelanggan tidak perlu pindah ke halaman Midtrans. Transaksinya tetap benar-benar di-settle di Midtrans,
     * jadi "Total Transaction Amount" di dashboard sandbox ikut bertambah.
     * Keberhasilan SELALU diverifikasi lewat API status (bukan dari isi halaman simulator). */
    private const SIM_HOST = 'https://simulator.sandbox.midtrans.com';

    public static function modeSandbox(): bool
    {
        return str_contains(MIDTRANS_BASE_URL, 'sandbox');
    }

    /** Satu request HTTP ke simulator, cookie disimpan di $jar. Mengembalikan [kode http, isi, url akhir]. */
    private static function simHttp(string $method, string $url, array $fields, string $jar): array
    {
        $ch = curl_init($url);
        $opt = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_COOKIEJAR      => $jar,
            CURLOPT_COOKIEFILE     => $jar,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124 Safari/537.36',
            CURLOPT_HTTPHEADER     => ['Accept: text/html,application/xhtml+xml'],
        ];
        if ($method === 'POST') {
            $opt[CURLOPT_POST]       = true;
            $opt[CURLOPT_POSTFIELDS] = http_build_query($fields);
        } elseif ($fields) {
            $opt[CURLOPT_URL] = $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($fields);
        }
        curl_setopt_array($ch, $opt);
        $body = curl_exec($ch);
        if ($body === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('Simulator Midtrans tidak terjangkau: ' . $err);
        }
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $eff  = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);
        return [$http, (string) $body, $eff];
    }

    /** Ubah URL relatif (action formulir / href) menjadi absolut terhadap halaman yang sedang dibuka. */
    private static function simAbsolut(string $href, string $halaman): string
    {
        if ($href === '') {
            return $halaman;
        }
        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }
        $u = parse_url($halaman) ?: [];
        $origin = ($u['scheme'] ?? 'https') . '://' . ($u['host'] ?? '') . (isset($u['port']) ? ':' . $u['port'] : '');
        if ($href[0] === '/') {
            return $origin . $href;
        }
        if ($href[0] === '?') {
            return $origin . ($u['path'] ?? '/') . $href;
        }
        $dir = preg_replace('#/[^/]*$#', '/', (string) ($u['path'] ?? '/'));
        return $origin . $dir . $href;
    }

    /**
     * Daftar tindakan yang bisa diklik di halaman simulator: tombol submit tiap formulir + tautan di badan halaman.
     * Navigasi header/sidebar/footer dilewati. Tiap item: ['label', 'method', 'url', 'fields'].
     */
    private static function simAksi(string $html, string $halaman): array
    {
        if (trim($html) === '') {
            return [];
        }
        $prev = libxml_use_internal_errors(true);
        $doc  = new DOMDocument();
        $doc->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $xp = new DOMXPath($doc);
        $diluar = 'not(ancestor::header) and not(ancestor::nav) and not(ancestor::footer) and not(ancestor::select)';
        $out = [];

        foreach ($xp->query("//form[$diluar]") as $form) {
            /** @var DOMElement $form */
            $base = [];
            foreach ($xp->query('.//input[@name]|.//select[@name]|.//textarea[@name]', $form) as $f) {
                /** @var DOMElement $f */
                $tag = strtolower($f->tagName);
                $typ = strtolower($f->getAttribute('type'));
                $nm  = $f->getAttribute('name');
                if (in_array($typ, ['submit', 'button', 'image', 'reset', 'file'], true)) {
                    continue;
                }
                if (in_array($typ, ['checkbox', 'radio'], true) && !$f->hasAttribute('checked')) {
                    continue;
                }
                if ($tag === 'select') {
                    $v = '';
                    foreach ($xp->query('.//option', $f) as $i => $op) {
                        if ($i === 0 || $op->hasAttribute('selected')) {
                            $v = $op->getAttribute('value') !== '' || $op->hasAttribute('value') ? $op->getAttribute('value') : trim($op->textContent);
                        }
                    }
                } elseif ($tag === 'textarea') {
                    $v = $f->textContent;
                } else {
                    $v = $f->getAttribute('value');
                }
                if ($v === '' && (in_array($typ, ['password', 'tel', 'number'], true) || preg_match('/pin|otp/i', $nm))) {
                    $v = '123456';       // PIN/OTP simulator sandbox
                }
                $base[$nm] = $v;
            }
            $method = strtoupper($form->getAttribute('method') ?: 'GET') === 'POST' ? 'POST' : 'GET';
            $url    = self::simAbsolut($form->getAttribute('action'), $halaman);

            $tombol = $xp->query('.//button[not(@type) or @type="submit"]|.//input[@type="submit"]', $form);
            if ($tombol->length === 0) {
                $out[] = ['label' => '', 'method' => $method, 'url' => $url, 'fields' => $base];
                continue;
            }
            foreach ($tombol as $b) {
                /** @var DOMElement $b */
                $label  = trim($b->tagName === 'input' ? $b->getAttribute('value') : preg_replace('/\s+/', ' ', $b->textContent));
                $fields = $base;
                if ($b->getAttribute('name') !== '') {
                    $fields[$b->getAttribute('name')] = $b->getAttribute('value');
                }
                $out[] = ['label' => $label, 'method' => $method, 'url' => $url, 'fields' => $fields, 'form' => $form->getAttribute('id')];
            }
        }

        $host = parse_url(self::SIM_HOST, PHP_URL_HOST);
        foreach ($xp->query("//a[@href][$diluar]") as $a) {
            /** @var DOMElement $a */
            $href = trim($a->getAttribute('href'));
            if ($href === '' || $href[0] === '#' || stripos($href, 'javascript:') === 0 || stripos($href, 'mailto:') === 0) {
                continue;
            }
            $abs = self::simAbsolut($href, $halaman);
            if (parse_url($abs, PHP_URL_HOST) !== $host) {
                continue;
            }
            $out[] = ['label' => trim(preg_replace('/\s+/', ' ', $a->textContent)) . ' ' . $a->getAttribute('title'), 'method' => 'GET', 'url' => $abs, 'fields' => []];
        }
        return $out;
    }

    /** Pilih tindakan paling masuk akal untuk "membayar": hindari batal/tolak, utamakan GoPay lalu tombol Bayar. */
    private static function simPilih(array $aksi, array $sudah): ?array
    {
        $tolak = '/cancel|batal|deny|decline|tolak|gagal|fail|expire|kedaluwarsa|kadaluarsa|back|kembali|pending|tutup|close|reset/i';
        $best = null;
        $bestSkor = 0;
        foreach ($aksi as $a) {
            $kunci = $a['method'] . ' ' . $a['url'] . ' ' . $a['label'];
            if (isset($sudah[$kunci]) || preg_match($tolak, $a['label'])) {
                continue;
            }
            $skor = 1;
            if (preg_match('/gopay|go-pay/i', $a['label'])) {
                $skor += 30;
            }
            if (preg_match('/\b(pay|bayar|konfirmasi|confirm|lanjut|continue|submit|ok|setuju|scan|proceed)\b/i', $a['label'])) {
                $skor += 10;
            }
            if (preg_match('/shopee|dana|ovo|linkaja|bca|mandiri|bni|bri|jenius|issuer|penerbit/i', $a['label'])) {
                $skor += 5;
            }
            if ($skor > $bestSkor) {
                $best = $a;
                $bestSkor = $skor;
            }
        }
        return $best;
    }

    private static function sudahLunas(string $mtOrderId): bool
    {
        try {
            $ts = (string) (self::status($mtOrderId)['transaction_status'] ?? '');
        } catch (Throwable $e) {
            return false;
        }
        return in_array($ts, ['settlement', 'capture'], true);
    }

    /**
     * Bayar QRIS sandbox lewat simulator Midtrans tanpa membuka halamannya.
     * Mengembalikan true bila Midtrans mengonfirmasi transaksi berstatus settlement.
     */
    public static function simulasiQris(string $qrUrl, string $mtOrderId): bool
    {
        if (!self::modeSandbox()) {
            throw new RuntimeException('Simulasi pembayaran hanya tersedia di mode sandbox');
        }
        if (self::sudahLunas($mtOrderId)) {
            return true;
        }

        $jar = tempnam(sys_get_temp_dir(), 'mtsim');
        $sudah = [];
        $jejak = [];
        try {
            /* Langkah 1: buka formulir "Scan QR", isi URL QR, kirim */
            [, $html, $eff] = self::simHttp('GET', self::SIM_HOST . '/v2/qris/index', [], $jar);
            $kirim = null;
            foreach (self::simAksi($html, $eff) as $a) {
                if (array_key_exists('qrCodeUrl', $a['fields'])) {
                    $a['fields']['qrCodeUrl'] = $qrUrl;
                    $kirim = $a;
                    break;
                }
            }
            $kirim ??= ['label' => 'scan', 'method' => 'POST', 'url' => self::SIM_HOST . '/v2/qris/payment', 'fields' => ['qrCodeUrl' => $qrUrl]];

            /* Langkah berikutnya: ikuti halaman simulator (pilih penerbit -> Bayar) maksimal 6 kali */
            for ($i = 1; $i <= 6; $i++) {
                $sudah[$kirim['method'] . ' ' . $kirim['url'] . ' ' . $kirim['label']] = true;
                [$http, $html, $eff] = self::simHttp($kirim['method'], $kirim['url'], $kirim['fields'], $jar);
                $jejak[] = $i . ':' . $kirim['method'] . ' ' . parse_url($kirim['url'], PHP_URL_PATH) . ' [' . $kirim['label'] . '] -> HTTP ' . $http;
                if ($i >= 2 && self::sudahLunas($mtOrderId)) {
                    return true;
                }
                $kirim = self::simPilih(self::simAksi($html, $eff), $sudah);
                if ($kirim === null) {
                    $jejak[] = 'berhenti: ' . mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('#<(script|style)\b.*?</\1>#is', '', $html)))), 0, 240);
                    break;
                }
            }

            /* Settlement di sandbox kadang tertunda sebentar: cek beberapa kali */
            for ($k = 0; $k < 4; $k++) {
                if (self::sudahLunas($mtOrderId)) {
                    return true;
                }
                usleep(700000);
            }
            error_log('[Midtrans] simulasi tidak menghasilkan settlement untuk ' . $mtOrderId . ' | ' . implode(' | ', $jejak));
            return false;
        } finally {
            @unlink($jar);
        }
    }
}
