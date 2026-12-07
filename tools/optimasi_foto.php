<?php
declare(strict_types=1);

/**
 * Kompres & seragamkan foto menu.
 *
 * Cara pakai (dari folder proyek bon-surya):
 *   1. Taruh foto asli (JPG/PNG/WebP) di folder  foto-mentah/
 *   2. php tools/optimasi_foto.php
 *   3. Hasilnya muncul di  public/assets/img/  (persegi, 800x800, JPG, di bawah 150 KB)
 *   4. Isi kolom "image" di tabel pbl_menu dengan nama file hasilnya (mis. kopi-susu.jpg)
 *
 * Opsi:  php tools/optimasi_foto.php [--sumber=foto-mentah] [--tujuan=public/assets/img] [--ukuran=800] [--maks-kb=150]
 */

if (PHP_SAPI !== 'cli') {
    exit("Jalankan lewat terminal: php tools/optimasi_foto.php\n");
}
foreach (['gd'] as $ext) {
    if (!extension_loaded($ext)) {
        exit("Ekstensi PHP '$ext' belum aktif. Aktifkan extension=gd di php.ini lalu coba lagi.\n");
    }
}

$root = dirname(__DIR__);
$opt  = ['sumber' => 'foto-mentah', 'tujuan' => 'public/assets/img', 'ukuran' => '800', 'maks-kb' => '150'];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([\w-]+)=(.+)$/', $a, $m) && isset($opt[$m[1]])) {
        $opt[$m[1]] = $m[2];
    }
}
$abs    = fn(string $p): string => preg_match('#^([a-zA-Z]:)?[\\\\/]#', $p) ? $p : $root . '/' . $p;
$sumber = rtrim($abs($opt['sumber']), '/\\');
$tujuan = rtrim($abs($opt['tujuan']), '/\\');
$sisi   = max(200, min(2000, (int) $opt['ukuran']));
$maks   = max(30, (int) $opt['maks-kb']) * 1024;

if (!is_dir($sumber)) {
    mkdir($sumber, 0775, true);
    exit("Folder '$sumber' baru dibuat. Taruh foto menu di sana, lalu jalankan lagi.\n");
}
if (!is_dir($tujuan) && !mkdir($tujuan, 0775, true)) {
    exit("Tidak bisa membuat folder tujuan: $tujuan\n");
}

function buka(string $file): ?GdImage
{
    return match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
        'jpg', 'jpeg' => @imagecreatefromjpeg($file) ?: null,
        'png'         => @imagecreatefrompng($file) ?: null,
        'webp'        => function_exists('imagecreatefromwebp') ? (@imagecreatefromwebp($file) ?: null) : null,
        default       => null,
    };
}

/* Foto dari HP sering menyimpan rotasi di EXIF: putar dulu supaya tidak miring */
function putarSesuaiExif(GdImage $im, string $file): GdImage
{
    if (!function_exists('exif_read_data') || !preg_match('/\.jpe?g$/i', $file)) {
        return $im;
    }
    $ex  = @exif_read_data($file);
    $ori = (int) ($ex['Orientation'] ?? 1);
    $der = [3 => 180, 6 => -90, 8 => 90][$ori] ?? 0;
    if ($der !== 0 && ($r = imagerotate($im, $der, 0))) {
        return $r;
    }
    return $im;
}

$nama = fn(string $f): string => trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(pathinfo($f, PATHINFO_FILENAME))), '-');

$files = array_values(array_filter(scandir($sumber) ?: [], fn($f) => preg_match('/\.(jpe?g|png|webp)$/i', $f)));
if (!$files) {
    exit("Tidak ada foto JPG/PNG/WebP di '$sumber'.\n");
}

printf("Memproses %d foto → %dx%d px, maks %d KB\n\n", count($files), $sisi, $sisi, intdiv($maks, 1024));
$ok = 0; $gagal = 0;
foreach ($files as $f) {
    $path = $sumber . '/' . $f;
    $im   = buka($path);
    if (!$im) {
        echo "  ✗ $f  (tidak bisa dibuka / format tidak didukung)\n";
        $gagal++;
        continue;
    }
    $im = putarSesuaiExif($im, $path);
    $w = imagesx($im); $h = imagesy($im);
    $s = min($w, $h);                                           // potong persegi dari tengah
    $kanvas = imagecreatetruecolor($sisi, $sisi);
    imagefill($kanvas, 0, 0, imagecolorallocate($kanvas, 255, 255, 255));   // latar putih untuk PNG transparan
    imagecopyresampled($kanvas, $im, 0, 0, intdiv($w - $s, 2), intdiv($h - $s, 2), $sisi, $sisi, $s, $s);
    imageinterlace($kanvas, true);

    $out = $tujuan . '/' . $nama($f) . '.jpg';
    $q = 82;
    do {                                                        // turunkan kualitas sampai muat di batas ukuran
        ob_start(); imagejpeg($kanvas, null, $q); $bin = (string) ob_get_clean();
        $q -= 4;
    } while (strlen($bin) > $maks && $q >= 55);
    file_put_contents($out, $bin);

    printf("  ✓ %-28s → %-24s %4d KB  (%s)\n", $f, basename($out), (int) ceil(strlen($bin) / 1024), strlen($bin) > $maks ? 'masih besar, kualitas minimum' : 'ok');
    $ok++;
}
printf("\nSelesai: %d berhasil, %d gagal.\nIsi kolom image di pbl_menu dengan nama file di atas, contoh:\n  UPDATE pbl_menu SET image = 'kopi-susu.jpg' WHERE name = 'Kopi Susu';\n", $ok, $gagal);
