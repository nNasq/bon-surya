<?php
declare(strict_types=1);

/**
 * Penyimpanan sesi PHP di PostgreSQL (tabel pbl_sessions, lihat database/neon.sql).
 * Wajib di Vercel: tiap request bisa dijalankan di instance berbeda dan disk-nya tidak permanen,
 * jadi sesi berbasis file (bawaan PHP) akan hilang -> login/keranjang/CSRF gagal.
 */
final class DbSession implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    /** Perpanjang masa berlaku sesi di DB paling sering sekali per ini (detik), supaya polling tidak menulis DB terus. */
    private const REFRESH_MIN = 300;

    private ?array $cache = null;   // hasil SELECT dari validateId(), dipakai ulang oleh read()

    public function __construct(private int $ttl) {}

    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }

    private function fetch(string $id): ?array
    {
        $r = db_one('SELECT data FROM pbl_sessions WHERE id = ? AND expires_at > now()', [$id]);
        return $this->cache = ($r === null ? null : ['id' => $id, 'data' => (string) $r['data']]);
    }

    public function validateId(string $id): bool
    {
        return $this->fetch($id) !== null;
    }

    public function read(string $id): string|false
    {
        $r = ($this->cache['id'] ?? null) === $id ? $this->cache : $this->fetch($id);
        $this->cache = null;
        return $r === null ? '' : (string) base64_decode($r['data']);
    }

    public function write(string $id, string $data): bool
    {
        db_exec(
            'INSERT INTO pbl_sessions (id, data, expires_at, updated_at)
             VALUES (?, ?, now() + make_interval(secs => ?::int), now())
             ON CONFLICT (id) DO UPDATE
               SET data = EXCLUDED.data, expires_at = EXCLUDED.expires_at, updated_at = now()',
            [$id, base64_encode($data), $this->ttl]
        );
        return true;
    }

    /** Dipanggil PHP bila isi sesi tidak berubah (lazy_write). */
    public function updateTimestamp(string $id, string $data): bool
    {
        db_exec(
            'UPDATE pbl_sessions
                SET expires_at = now() + make_interval(secs => ?::int), updated_at = now()
              WHERE id = ? AND updated_at < now() - make_interval(secs => ?::int)',
            [$this->ttl, $id, self::REFRESH_MIN]
        );
        return true;
    }

    public function destroy(string $id): bool
    {
        db_exec('DELETE FROM pbl_sessions WHERE id = ?', [$id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return db_exec('DELETE FROM pbl_sessions WHERE expires_at < now()');
    }
}
