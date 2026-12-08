<?php
declare(strict_types=1);

/**
 * Foto menu hasil unggahan admin disimpan di PostgreSQL (tabel pbl_menu_images), bukan di disk,
 * karena disk Vercel hanya-baca. Foto bawaan (file di public/assets/img) tetap dilayani sebagai file statis.
 * URL tetap /assets/img/{nama}, jadi view & JavaScript tidak perlu diubah.
 */
final class MediaStore
{
    private const MIME = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public static function simpan(string $nama, string $biner): void
    {
        $ext  = strtolower(pathinfo($nama, PATHINFO_EXTENSION));
        $mime = self::MIME[$ext] ?? 'application/octet-stream';
        db_exec(
            "INSERT INTO pbl_menu_images (name, mime, data) VALUES (?, ?, decode(?, 'hex'))
             ON CONFLICT (name) DO UPDATE SET mime = EXCLUDED.mime, data = EXCLUDED.data",
            [$nama, $mime, bin2hex($biner)]
        );
    }

    public static function hapus(string $nama): void
    {
        db_exec('DELETE FROM pbl_menu_images WHERE name = ?', [$nama]);
    }

    /** Kirim gambar lalu berhenti (404 bila tidak ada). Nama file unik tiap unggahan -> aman di-cache lama. */
    public static function tampilkan(string $nama): never
    {
        $r = db_one("SELECT mime, encode(data, 'base64') AS b64 FROM pbl_menu_images WHERE name = ?", [$nama]);
        if ($r === null) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Foto tidak ditemukan';
            exit;
        }
        $bin = (string) base64_decode((string) $r['b64']);
        header('Content-Type: ' . $r['mime']);
        header('Content-Length: ' . strlen($bin));
        header('Cache-Control: public, max-age=31536000, s-maxage=31536000, immutable');
        header('X-Content-Type-Options: nosniff');
        echo $bin;
        exit;
    }
}
