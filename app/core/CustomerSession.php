<?php
declare(strict_types=1);

/**
 * Sesi customer — tanpa login. Dibuat otomatis saat scan QR meja (/scan/{qr_token}).
 * Nomor meja diambil dari QR, kode sesi acak disimpan di pbl_customer_sessions.
 */
class CustomerSession
{
    private static bool $loaded = false;
    private static ?array $row = null;

    /**
     * Mulai (atau lanjutkan) sesi dari isi QR meja. Menerima kode unik meja (pbl_tables.unique_code,
     * yang tercetak di QR & stiker meja) atau token QR lama (qr_token) supaya QR yang sudah tercetak tetap jalan.
     * false bila kode tidak dikenal.
     */
    public static function start(string $kode): bool
    {
        $kode = normalisasi_kode($kode);
        if (!preg_match('/^[A-Z0-9]{6,40}$/', $kode)) {
            return false;
        }
        try {
            $table = db_one('SELECT id FROM pbl_tables WHERE (unique_code = ? OR upper(qr_token) = ?) AND deleted_at IS NULL', [$kode, $kode]);
        } catch (PDOException $ex) {
            /* kolom unique_code belum ada (kode_meja.sql belum dijalankan): pakai token lama */
            $table = db_one('SELECT id FROM pbl_tables WHERE upper(qr_token) = ? AND deleted_at IS NULL', [$kode]);
        }
        if ($table === null) {
            return false;
        }
        $tableId = (int) $table['id'];

        $cur = self::current();
        if ($cur !== null && $cur['table_id'] === $tableId) {
            return true;                                   // scan ulang meja yang sama: pakai sesi yang ada
        }

        $hours = max(1, (int) db_val('SELECT session_hours FROM pbl_restaurant_profile WHERE id = 1'));
        $code  = db_val(
            'INSERT INTO pbl_customer_sessions (table_id, expires_at)
             VALUES (?, CURRENT_TIMESTAMP + make_interval(hours => ?::int))
             RETURNING session_code',
            [$tableId, $hours]
        );

        /* Pindah meja / sesi baru: buang keranjang & pesanan lama supaya tidak terbawa */
        unset($_SESSION['cart'], $_SESSION['order'], $_SESSION['seq'], $_SESSION['ref']);
        session_regenerate_id(true);
        $_SESSION['cs_code'] = (string) $code;
        self::$loaded = false;
        self::$row    = null;
        return true;
    }

    /** Sesi customer yang masih berlaku, atau null. */
    public static function current(): ?array
    {
        if (self::$loaded) {
            return self::$row;
        }
        self::$loaded = true;

        $code = $_SESSION['cs_code'] ?? null;
        if (!is_string($code) || $code === '') {
            return self::$row = null;
        }
        $r = db_one(
            'SELECT cs.id, cs.session_code, cs.table_id, t.table_number, t.section
               FROM pbl_customer_sessions cs
               JOIN pbl_tables t ON t.id = cs.table_id
              WHERE cs.session_code = ? AND cs.ended_at IS NULL AND cs.expires_at > CURRENT_TIMESTAMP',
            [$code]
        );
        if ($r === null) {
            unset($_SESSION['cs_code']);
            return self::$row = null;
        }
        return self::$row = [
            'id'       => (int) $r['id'],
            'code'     => (string) $r['session_code'],
            'table_id' => (int) $r['table_id'],
            'table'    => (string) $r['table_number'],
            'section'  => (string) ($r['section'] ?? ''),
        ];
    }

    /** Pagar controller customer: tanpa sesi QR yang valid -> halaman "scan QR". */
    public static function wajib(): array
    {
        $c = self::current();
        if ($c === null) {
            redirect('scan');
        }
        return $c;
    }

    public static function id(): int        { return self::current()['id'] ?? 0; }
    public static function tableId(): int   { return self::current()['table_id'] ?? 0; }
    public static function tableNumber(): string  { return self::current()['table'] ?? ''; }
    public static function tableSection(): string { return self::current()['section'] ?? ''; }
}
