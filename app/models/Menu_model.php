<?php
declare(strict_types=1);

class Menu_model
{
    private Pricing_model $pricing;

    public function __construct()
    {
        require_once __DIR__ . '/Pricing_model.php';
        $this->pricing = new Pricing_model();
    }

    /** Menu dengan harga/diskon dari Pricing_model. $tersedia=false -> termasuk menu yang disembunyikan (untuk admin). */
    public function all(bool $tersedia = true): array
    {
        return array_map([$this->pricing, 'apply'], $this->raw($tersedia));
    }

    public function raw(bool $tersedia = true): array
    {
        $where = $tersedia ? 'WHERE m.deleted_at IS NULL AND m.is_available AND (m.stock_qty IS NULL OR m.stock_qty > 0)' : 'WHERE m.deleted_at IS NULL';
        $rows = db_all(
            "SELECT m.id, m.name, m.description, m.price, m.original_price, m.is_favorite, m.image,
                    c.name AS kategori, c.station
               FROM pbl_menu m
               JOIN pbl_categories c ON c.id = m.category_id
               $where
              ORDER BY m.sort_order, m.id"
        );

        /* Ringkasan opsi per menu untuk kartu: pilihan single pertama + beberapa tambahan */
        $opsi = [];
        foreach (db_all(
            'SELECT g.menu_id, g.kind, o.name, o.extra_price
               FROM pbl_option_groups g
               JOIN pbl_options o ON o.group_id = g.id AND o.is_available AND o.deleted_at IS NULL
              WHERE g.deleted_at IS NULL
              ORDER BY g.menu_id, g.sort_order, o.sort_order, o.id'
        ) as $o) {
            $mid = (int) $o['menu_id'];
            $opsi[$mid] ??= ['single' => null, 'multi' => []];
            if ($o['kind'] === 'single') {
                $opsi[$mid]['single'] ??= $o['name'];
            } elseif (count($opsi[$mid]['multi']) < 2) {
                $k = intdiv((int) $o['extra_price'], 1000);
                $opsi[$mid]['multi'][] = $o['name'] . ($k > 0 ? ' (+' . $k . 'k)' : '');
            }
        }

        $out = [];
        foreach ($rows as $r) {
            $id    = (int) $r['id'];
            $parts = array_filter(array_merge([$opsi[$id]['single'] ?? null], $opsi[$id]['multi'] ?? []));
            $out[] = [
                'id'          => $id,
                'nama'        => (string) $r['name'],
                'deskripsi'   => (string) ($r['description'] ?? ''),
                'harga'       => (int) $r['price'],
                'harga_coret' => $r['original_price'] !== null ? (int) $r['original_price'] : null,
                'favorit'     => $r['is_favorite'] ? 1 : 0,
                'foto'        => (string) ($r['image'] ?? ''),
                'opsi'        => $parts ? 'Opsi: ' . implode(' • ', $parts) : '',
                'ikon_opsi'   => $parts ? ($r['station'] === 'bar' ? 'sliders' : 'utensils') : '',
                'kategori'    => (string) $r['kategori'],
                'station'     => (string) $r['station'],
            ];
        }
        return $out;
    }

    public function find(int $id): ?array
    {
        foreach ($this->all() as $m) {
            if ($m['id'] === $id) {
                return $m;
            }
        }
        return null;
    }

    /** Nama kategori yang punya menu tersedia (untuk chip di katalog). */
    public function kategori(): array
    {
        return array_values(array_unique(array_column($this->raw(), 'kategori')));
    }

    /**
     * Opsi menu. 'req' = grup single pertama (wajib pilih 1), 'add' = semua pilihan dari grup multi (tambahan).
     * Tiap pilihan: [nama, deskripsi, harga tambahan, id pbl_options]. Keranjang menyimpan INDEKS pilihan.
     */
    public function options(int $id): array
    {
        $rows = db_all(
            'SELECT g.id AS gid, g.name AS gname, g.subtitle, g.kind, o.id AS oid, o.name, o.description, o.extra_price
               FROM pbl_option_groups g
               JOIN pbl_options o ON o.group_id = g.id AND o.is_available AND o.deleted_at IS NULL
              WHERE g.menu_id = ? AND g.deleted_at IS NULL
              ORDER BY g.sort_order, g.id, o.sort_order, o.id',
            [$id]
        );

        $req = ['title' => 'Penyajian', 'sub' => 'Pilih 1', 'items' => [], 'gid' => 0];
        $reqSet = false;
        $add = [];
        foreach ($rows as $r) {
            $item = [(string) $r['name'], (string) ($r['description'] ?? ''), (int) $r['extra_price'], (int) $r['oid']];
            if ($r['kind'] === 'single') {
                if (!$reqSet) {
                    $req = ['title' => (string) $r['gname'], 'sub' => (string) ($r['subtitle'] ?? ''), 'items' => [], 'gid' => (int) $r['gid']];
                    $reqSet = true;
                }
                if ((int) $r['gid'] === $req['gid']) {
                    $req['items'][] = $item;
                }
            } else {
                $add[] = $item;
            }
        }
        if (!$req['items']) {
            $req['items'][] = ['Standar', 'Sesuai resep', 0, 0];
        }
        unset($req['gid']);

        return [
            'rating' => '4.9 (140+ ulasan)', 'waktu' => '10–15 mnt',
            'tags'   => ['Khas Malang', 'Disajikan Segar', 'Dine-In Favorit'],
            'req'    => $req,
            'add'    => $add,
        ];
    }
}
