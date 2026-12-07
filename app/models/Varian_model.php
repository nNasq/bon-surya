<?php
declare(strict_types=1);

require_once __DIR__ . '/Stok_model.php';

/**
 * Varian (grup single) & add-on (grup multi) per menu. Struktur, nama, dan harga tambahan ditetapkan Owner;
 * Admin hanya mengatur KETERSEDIAAN (pbl_options.is_available) yang langsung dipakai di layar pelanggan.
 */
class Varian_model
{
    /**
     * [menu => [id, nama, kategori, groups => [id, nama, subtitle, jenis, opsi => [...]]]]
     * $semua = true menyertakan menu tanpa grup dan grup tanpa pilihan (untuk layar kelola Owner).
     */
    public function daftar(bool $semua = false): array
    {
        $j   = $semua ? 'LEFT JOIN' : 'JOIN';
        $out = [];
        foreach (db_all(
            "SELECT m.id AS mid, m.name AS mname, c.name AS kat, g.id AS gid, g.name AS gname, g.subtitle, g.kind,
                    o.id AS oid, o.name AS oname, o.description, o.extra_price, o.is_available
               FROM pbl_menu m
               JOIN pbl_categories c ON c.id = m.category_id
               $j pbl_option_groups g ON g.menu_id = m.id AND g.deleted_at IS NULL
               $j pbl_options o ON o.group_id = g.id AND o.deleted_at IS NULL
              WHERE m.deleted_at IS NULL
              ORDER BY m.sort_order, m.id, g.sort_order, g.id, o.sort_order, o.id"
        ) as $r) {
            $mid = (int) $r['mid'];
            $out[$mid] ??= ['id' => $mid, 'nama' => (string) $r['mname'], 'kategori' => (string) $r['kat'], 'groups' => []];
            if ($r['gid'] === null) {
                continue;
            }
            $gid = (int) $r['gid'];
            $out[$mid]['groups'][$gid] ??= [
                'id' => $gid, 'nama' => (string) $r['gname'], 'sub' => (string) ($r['subtitle'] ?? ''),
                'jenis' => $r['kind'] === 'single' ? 'varian' : 'addon', 'opsi' => [],
            ];
            if ($r['oid'] === null) {
                continue;
            }
            $out[$mid]['groups'][$gid]['opsi'][] = [
                'id' => (int) $r['oid'], 'nama' => (string) $r['oname'], 'desk' => (string) ($r['description'] ?? ''),
                'harga' => (int) $r['extra_price'], 'tersedia' => (bool) $r['is_available'],
            ];
        }
        return array_values(array_map(fn($m) => ['groups' => array_values($m['groups'])] + $m, $out));
    }

    /** [total opsi, nonaktif] */
    public function ringkas(): array
    {
        $r = db_one('SELECT COUNT(*) AS n, COUNT(*) FILTER (WHERE NOT o.is_available) AS mati FROM pbl_options o JOIN pbl_option_groups g ON g.id = o.group_id AND g.deleted_at IS NULL WHERE o.deleted_at IS NULL');
        return ['total' => (int) ($r['n'] ?? 0), 'nonaktif' => (int) ($r['mati'] ?? 0)];
    }

    /**
     * Aktif/nonaktifkan satu varian atau add-on. Varian (pilihan wajib) minimal satu harus tetap tersedia.
     * Mengembalikan ['id','tersedia','nama'] atau string galat.
     */
    public function setTersedia(int $id, bool $tersedia, ?string $catatan = null): array|string
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $o = db_one(
                'SELECT o.id, o.name, o.is_available, o.group_id, g.kind, g.menu_id, g.name AS gname, m.stock_qty
                   FROM pbl_options o
                   JOIN pbl_option_groups g ON g.id = o.group_id AND g.deleted_at IS NULL
                   JOIN pbl_menu m ON m.id = g.menu_id
                  WHERE o.id = ? AND o.deleted_at IS NULL FOR UPDATE OF o',
                [$id]
            );
            if ($o === null) {
                $pdo->rollBack();
                return 'Varian / add-on tidak ditemukan';
            }
            if (!$tersedia && $o['kind'] === 'single' && $o['is_available']) {
                $lain = (int) db_val('SELECT COUNT(*) FROM pbl_options WHERE group_id = ? AND is_available AND deleted_at IS NULL AND id <> ?', [(int) $o['group_id'], $id]);
                if ($lain === 0) {
                    $pdo->rollBack();
                    return 'Minimal satu varian "' . $o['gname'] . '" harus tersedia. Untuk menutup menu, sembunyikan menunya di halaman Persediaan.';
                }
            }
            if ((bool) $o['is_available'] !== $tersedia) {
                db_exec('UPDATE pbl_options SET is_available = ? WHERE id = ?', [$tersedia ? 'true' : 'false', $id]);
                $qty = $o['stock_qty'] === null ? Stok_model::TAK_TERLACAK : (int) $o['stock_qty'];
                Stok_model::catat((int) $o['menu_id'], $qty, $qty, Stok_model::sumber(), null, $catatan, $tersedia ? 'opsi_on' : 'opsi_off', $id, (string) $o['gname'] . ' · ' . $o['name']);
            }
            $pdo->commit();
            return ['id' => $id, 'tersedia' => $tersedia, 'nama' => (string) $o['name']];
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    /* ================= Kelola struktur (Owner) ================= */

    public const MAKS_HARGA = 1000000;

    /** [id => nama] menu, untuk pilihan di formulir. */
    public function menuPilihan(): array
    {
        $o = [];
        foreach (db_all('SELECT id, name FROM pbl_menu WHERE deleted_at IS NULL ORDER BY sort_order, id') as $r) {
            $o[(int) $r['id']] = (string) $r['name'];
        }
        return $o;
    }

    /** Tambah / ubah grup (jenis: varian = pilih 1, addon = boleh banyak). Mengembalikan null bila berhasil, atau galat. */
    public function simpanGrup(?int $id, int $menuId, string $nama, string $sub, string $jenis): ?string
    {
        $nama = trim($nama);
        $sub  = trim($sub);
        if ($nama === '' || mb_strlen($nama) > 60) {
            return 'Nama grup wajib diisi (maksimal 60 karakter)';
        }
        if (mb_strlen($sub) > 100) {
            return 'Keterangan maksimal 100 karakter';
        }
        if (!in_array($jenis, ['varian', 'addon'], true)) {
            return 'Jenis grup tidak dikenal';
        }
        $kind = $jenis === 'varian' ? 'single' : 'multi';

        if ($id === null) {
            if (db_val('SELECT 1 FROM pbl_menu WHERE id = ? AND deleted_at IS NULL', [$menuId]) === null) {
                return 'Menu tidak ditemukan';
            }
            if (db_val('SELECT 1 FROM pbl_option_groups WHERE menu_id = ? AND lower(name) = lower(?) AND deleted_at IS NULL', [$menuId, $nama]) !== null) {
                return 'Menu ini sudah punya grup bernama "' . $nama . '"';
            }
            db_exec(
                'INSERT INTO pbl_option_groups (menu_id, name, subtitle, kind, is_required, sort_order)
                 VALUES (?, ?, ?, ?, ?, COALESCE((SELECT MAX(sort_order) FROM pbl_option_groups WHERE menu_id = ?), 0) + 1)',
                [$menuId, $nama, $sub !== '' ? $sub : null, $kind, $kind === 'single' ? 'true' : 'false', $menuId]
            );
            return null;
        }

        $g = db_one('SELECT id, menu_id, kind FROM pbl_option_groups WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($g === null) {
            return 'Grup tidak ditemukan';
        }
        if (db_val('SELECT 1 FROM pbl_option_groups WHERE menu_id = ? AND lower(name) = lower(?) AND id <> ? AND deleted_at IS NULL', [(int) $g['menu_id'], $nama, $id]) !== null) {
            return 'Menu ini sudah punya grup bernama "' . $nama . '"';
        }
        db_exec('UPDATE pbl_option_groups SET name = ?, subtitle = ?, kind = ?, is_required = ? WHERE id = ?', [$nama, $sub !== '' ? $sub : null, $kind, $kind === 'single' ? 'true' : 'false', $id]);
        return null;
    }

    /**
     * "Hapus" grup = ARSIPKAN grup beserta pilihannya. Pilihan di dalamnya tidak diubah satu per satu,
     * jadi saat grup dipulihkan semuanya kembali seperti semula.
     */
    public function hapusGrup(int $id): ?string
    {
        $n = db_exec('UPDATE pbl_option_groups SET deleted_at = CURRENT_TIMESTAMP WHERE id = ? AND deleted_at IS NULL', [$id]);
        return $n > 0 ? null : 'Grup tidak ditemukan';
    }

    /** Pulihkan grup dari arsip (bersama pilihannya yang aktif). */
    public function pulihkanGrup(int $id): ?string
    {
        $g = db_one(
            'SELECT g.id, g.menu_id, g.name, m.deleted_at AS menu_dihapus
               FROM pbl_option_groups g JOIN pbl_menu m ON m.id = g.menu_id
              WHERE g.id = ? AND g.deleted_at IS NOT NULL',
            [$id]
        );
        if ($g === null) {
            return 'Grup di arsip tidak ditemukan';
        }
        if ($g['menu_dihapus'] !== null) {
            return 'Menu induk grup ini masih di arsip. Pulihkan menunya terlebih dahulu.';
        }
        if (db_val('SELECT 1 FROM pbl_option_groups WHERE menu_id = ? AND lower(name) = lower(?) AND deleted_at IS NULL', [(int) $g['menu_id'], $g['name']]) !== null) {
            return 'Menu ini sudah punya grup aktif bernama "' . $g['name'] . '". Ubah nama grup itu dulu sebelum memulihkan.';
        }
        db_exec('UPDATE pbl_option_groups SET deleted_at = NULL WHERE id = ?', [$id]);
        return null;
    }

    /** Tambah / ubah satu varian atau add-on (nama, deskripsi, harga tambahan). */
    public function simpanOpsi(?int $id, int $groupId, string $nama, string $desk, int $harga): ?string
    {
        $nama = trim($nama);
        $desk = trim($desk);
        if ($nama === '' || mb_strlen($nama) > 60) {
            return 'Nama wajib diisi (maksimal 60 karakter)';
        }
        if (mb_strlen($desk) > 120) {
            return 'Deskripsi maksimal 120 karakter';
        }
        if ($harga < 0 || $harga > self::MAKS_HARGA) {
            return 'Harga tambahan harus antara Rp 0 dan Rp ' . number_format(self::MAKS_HARGA, 0, ',', '.');
        }

        if ($id === null) {
            if (db_val('SELECT 1 FROM pbl_option_groups WHERE id = ? AND deleted_at IS NULL', [$groupId]) === null) {
                return 'Grup tidak ditemukan';
            }
            if (db_val('SELECT 1 FROM pbl_options WHERE group_id = ? AND lower(name) = lower(?) AND deleted_at IS NULL', [$groupId, $nama]) !== null) {
                return 'Sudah ada pilihan bernama "' . $nama . '" di grup ini';
            }
            db_exec(
                'INSERT INTO pbl_options (group_id, name, description, extra_price, is_available, sort_order)
                 VALUES (?, ?, ?, ?, TRUE, COALESCE((SELECT MAX(sort_order) FROM pbl_options WHERE group_id = ?), 0) + 1)',
                [$groupId, $nama, $desk !== '' ? $desk : null, $harga, $groupId]
            );
            return null;
        }

        $o = db_one('SELECT id, group_id FROM pbl_options WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($o === null) {
            return 'Pilihan tidak ditemukan';
        }
        if (db_val('SELECT 1 FROM pbl_options WHERE group_id = ? AND lower(name) = lower(?) AND id <> ? AND deleted_at IS NULL', [(int) $o['group_id'], $nama, $id]) !== null) {
            return 'Sudah ada pilihan bernama "' . $nama . '" di grup ini';
        }
        db_exec('UPDATE pbl_options SET name = ?, description = ?, extra_price = ? WHERE id = ?', [$nama, $desk !== '' ? $desk : null, $harga, $id]);
        return null;
    }

    /** "Hapus" satu pilihan = ARSIPKAN. Grup varian (pilih 1) wajib menyisakan minimal satu pilihan tersedia. */
    public function hapusOpsi(int $id): ?string
    {
        $o = db_one(
            'SELECT o.id, o.group_id, o.is_available, g.kind, g.name AS gname
               FROM pbl_options o JOIN pbl_option_groups g ON g.id = o.group_id AND g.deleted_at IS NULL
              WHERE o.id = ? AND o.deleted_at IS NULL',
            [$id]
        );
        if ($o === null) {
            return 'Pilihan tidak ditemukan';
        }
        if ($o['kind'] === 'single') {
            $lain = (int) db_val('SELECT COUNT(*) FROM pbl_options WHERE group_id = ? AND is_available AND deleted_at IS NULL AND id <> ?', [(int) $o['group_id'], $id]);
            if ($lain === 0) {
                return 'Grup varian "' . $o['gname'] . '" harus menyisakan minimal satu pilihan yang tersedia. Arsipkan grupnya bila memang tidak dipakai.';
            }
        }
        db_exec('UPDATE pbl_options SET deleted_at = CURRENT_TIMESTAMP WHERE id = ?', [$id]);
        return null;
    }

    /** Pulihkan satu pilihan dari arsip. */
    public function pulihkanOpsi(int $id): ?string
    {
        $o = db_one(
            'SELECT o.id, o.group_id, o.name, g.deleted_at AS grup_dihapus
               FROM pbl_options o JOIN pbl_option_groups g ON g.id = o.group_id
              WHERE o.id = ? AND o.deleted_at IS NOT NULL',
            [$id]
        );
        if ($o === null) {
            return 'Pilihan di arsip tidak ditemukan';
        }
        if ($o['grup_dihapus'] !== null) {
            return 'Grup pilihan ini masih di arsip. Pulihkan grupnya terlebih dahulu.';
        }
        if (db_val('SELECT 1 FROM pbl_options WHERE group_id = ? AND lower(name) = lower(?) AND deleted_at IS NULL', [(int) $o['group_id'], $o['name']]) !== null) {
            return 'Grup ini sudah punya pilihan aktif bernama "' . $o['name'] . '". Ubah nama pilihan itu dulu sebelum memulihkan.';
        }
        db_exec('UPDATE pbl_options SET deleted_at = NULL WHERE id = ?', [$id]);
        return null;
    }

    /** Grup di arsip: [id, nama, menu, jenis, jumlah pilihan, dihapus]. */
    public function arsipGrup(): array
    {
        return array_map(fn($r) => [
            'id' => (int) $r['id'], 'nama' => (string) $r['name'], 'menu' => (string) $r['menu'],
            'jenis' => $r['kind'] === 'single' ? 'Varian' : 'Add-on', 'jumlah' => (int) $r['n'], 'dihapus' => (string) $r['deleted_at'],
        ], db_all(
            'SELECT g.id, g.name, g.kind, g.deleted_at, m.name AS menu,
                    (SELECT COUNT(*) FROM pbl_options o WHERE o.group_id = g.id AND o.deleted_at IS NULL) AS n
               FROM pbl_option_groups g JOIN pbl_menu m ON m.id = g.menu_id
              WHERE g.deleted_at IS NOT NULL ORDER BY g.deleted_at DESC, g.id DESC'
        ));
    }

    /** Pilihan di arsip (yang grupnya masih aktif): [id, nama, grup, menu, harga, dihapus]. */
    public function arsipOpsi(): array
    {
        return array_map(fn($r) => [
            'id' => (int) $r['id'], 'nama' => (string) $r['name'], 'grup' => (string) $r['grup'], 'menu' => (string) $r['menu'],
            'harga' => (int) $r['extra_price'], 'dihapus' => (string) $r['deleted_at'],
        ], db_all(
            'SELECT o.id, o.name, o.extra_price, o.deleted_at, g.name AS grup, m.name AS menu
               FROM pbl_options o
               JOIN pbl_option_groups g ON g.id = o.group_id AND g.deleted_at IS NULL
               JOIN pbl_menu m ON m.id = g.menu_id
              WHERE o.deleted_at IS NOT NULL ORDER BY o.deleted_at DESC, o.id DESC'
        ));
    }
}
