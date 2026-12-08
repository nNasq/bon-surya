<?php
declare(strict_types=1);

/** Koneksi PostgreSQL (PDO), dibuat sekali per request. Cocok untuk Neon pooled (PgBouncer mode transaksi).
 *
 *  PENTING: ATTR_EMULATE_PREPARES = true. Dengan prepared statement sungguhan, pdo_pgsql mengirim
 *  "DEALLOCATE pdo_stmt_xxx" saat objek statement dibuang (hasilnya diabaikan, tanpa exception). Lewat PgBouncer
 *  perintah itu bisa gagal; bila terjadi DI DALAM transaksi, transaksi langsung berstatus aborted tanpa ada galat
 *  yang terlihat, lalu query berikutnya gagal dengan SQLSTATE 25P02 ("current transaction is aborted").
 *  Gejalanya: hanya alur bertransaksi (pembayaran tunai/debit) yang error di Neon, sedangkan di lokal normal.
 *  Dengan emulasi, parameter disisipkan di sisi klien sehingga tidak ada PREPARE/DEALLOCATE sama sekali. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'pgsql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';connect_timeout=10'
             . (DB_SSLMODE !== '' ? ';sslmode=' . DB_SSLMODE : '');
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => true,
        ]);
        $pdo->exec("SET TIME ZONE 'Asia/Jakarta'");
    }
    return $pdo;
}

/** Jalankan query; kegagalan PERTAMA (penyebab asli, bukan efek susulan 25P02) dicatat supaya tetap terlihat
 *  meski ada kode yang menelan exception di dalam transaksi. Ditampilkan di halaman error saat SHOW_ERROR_DETAIL=1. */
function db_run(string $sql, array $params = []): PDOStatement
{
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
        return $st;
    } catch (PDOException $e) {
        if (!isset($GLOBALS['__db_first_error']) && !str_contains($e->getMessage(), '25P02')) {
            $GLOBALS['__db_first_error'] = $e->getMessage() . ' || SQL: ' . preg_replace('/\s+/', ' ', mb_substr($sql, 0, 300));
        }
        throw $e;
    }
}

/** Ambil banyak baris. */
function db_all(string $sql, array $params = []): array
{
    $st = db_run($sql, $params);
    return $st->fetchAll();
}

/** Ambil satu baris (atau null). */
function db_one(string $sql, array $params = []): ?array
{
    $st = db_run($sql, $params);
    $r = $st->fetch();
    return $r === false ? null : $r;
}

/** Ambil satu nilai (kolom pertama baris pertama), atau null. */
function db_val(string $sql, array $params = []): mixed
{
    $st = db_run($sql, $params);
    $v = $st->fetchColumn();
    return $v === false ? null : $v;
}

/** Jalankan INSERT/UPDATE/DELETE, kembalikan jumlah baris terpengaruh. */
function db_exec(string $sql, array $params = []): int
{
    $st = db_run($sql, $params);
    return $st->rowCount();
}

/** Placeholder untuk klausa IN: db_in([1,2,3]) -> '?,?,?' */
function db_in(array $values): string
{
    return implode(',', array_fill(0, max(1, count($values)), '?'));
}
