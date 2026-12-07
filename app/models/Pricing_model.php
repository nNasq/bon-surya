<?php
declare(strict_types=1);

/**
 * Harga & diskon dari PostgreSQL.
 *  - Harga dasar        : pbl_menu.price
 *  - Diskon persen utama: baris pertama pbl_promos bertipe 'percent' (id terkecil)
 *  - Menu yang ikut     : applies_to_all = TRUE -> semua menu; FALSE -> hanya menu di pbl_promo_menu
 * Bentuk array load() sama seperti dulu (diskon_aktif, diskon_persen, harga, tanpa_diskon) agar view admin tidak berubah.
 */
class Pricing_model
{
    private static ?array $cache = null;

    private function promo(): ?array
    {
        return db_one(
            "SELECT id, value, applies_to_all, is_active, starts_at, ends_at,
                    (is_active
                     AND (starts_at IS NULL OR starts_at <= CURRENT_TIMESTAMP)
                     AND (ends_at   IS NULL OR ends_at   >= CURRENT_TIMESTAMP)) AS berlaku
               FROM pbl_promos WHERE discount_type = 'percent' ORDER BY id LIMIT 1"
        );
    }

    public function load(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $d = ['diskon_aktif' => false, 'diskon_persen' => 0, 'harga' => [], 'tanpa_diskon' => [], 'promo_id' => 0];
        $p = $this->promo();
        if ($p !== null) {
            $d['promo_id']      = (int) $p['id'];
            $d['diskon_aktif']  = (bool) $p['berlaku'];
            $d['diskon_persen'] = max(0, min(90, (int) round((float) $p['value'])));

            $semua = array_map('intval', array_column(db_all('SELECT id FROM pbl_menu WHERE deleted_at IS NULL'), 'id'));
            if ($p['applies_to_all']) {
                $d['tanpa_diskon'] = [];
            } else {
                $ikut = array_map('intval', array_column(
                    db_all('SELECT menu_id FROM pbl_promo_menu WHERE promo_id = ?', [(int) $p['id']]), 'menu_id'));
                $d['tanpa_diskon'] = array_values(array_diff($semua, $ikut));
            }
        }
        return self::$cache = $d;
    }

    /** Simpan: harga[id] = harga dasar baru (hanya yang diubah), diskon_aktif/persen, tanpa_diskon[] = id yang dikecualikan. */
    public function save(array $d): bool
    {
        $pdo = db();
        try {
            $pdo->beginTransaction();

            foreach ((array) ($d['harga'] ?? []) as $id => $harga) {
                db_exec('UPDATE pbl_menu SET price = ? WHERE id = ?', [(int) $harga, (int) $id]);
            }

            $persen  = max(0, min(90, (int) ($d['diskon_persen'] ?? 0)));
            $aktif   = !empty($d['diskon_aktif']);
            $kecuali = array_map('intval', (array) ($d['tanpa_diskon'] ?? []));
            $semua   = array_map('intval', array_column(db_all('SELECT id FROM pbl_menu WHERE deleted_at IS NULL'), 'id'));
            $ikut    = array_values(array_diff($semua, $kecuali));

            $pid = (int) db_val("SELECT id FROM pbl_promos WHERE discount_type = 'percent' ORDER BY id LIMIT 1");
            $nilai = max(1, $persen);                       // kolom value wajib > 0; status nonaktif lewat is_active
            $semuaIkut = count($kecuali) === 0;
            $aktifSql = $aktif && $persen > 0 ? 'TRUE' : 'FALSE';
            if ($pid === 0) {
                $pid = (int) db_val(
                    "INSERT INTO pbl_promos (name, discount_type, value, applies_to_all, is_active)
                     VALUES ('Diskon Menu', 'percent', ?, " . ($semuaIkut ? 'TRUE' : 'FALSE') . ", $aktifSql) RETURNING id",
                    [$nilai]
                );
            } else {
                db_exec(
                    "UPDATE pbl_promos SET value = ?, applies_to_all = " . ($semuaIkut ? 'TRUE' : 'FALSE') . ", is_active = $aktifSql WHERE id = ?",
                    [$nilai, $pid]
                );
            }
            db_exec('DELETE FROM pbl_promo_menu WHERE promo_id = ?', [$pid]);
            if (!$semuaIkut) {
                foreach ($ikut as $mid) {
                    db_exec('INSERT INTO pbl_promo_menu (promo_id, menu_id) VALUES (?, ?)', [$pid, $mid]);
                }
            }

            $pdo->commit();
            self::$cache = null;
            return true;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Pricing_model::save — ' . $ex->getMessage());
            return false;
        }
    }

    public function promoBerlaku(array $set, ?DateTimeImmutable $now = null): bool {
    if (empty($set['diskon_aktif']) || ($set['diskon_persen'] ?? 0) <= 0) {
        return false;
    }
    $now = $now ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));

    // Batas hari (tanggal mulai + durasi)
    if (!empty($set['mulai'])) {
        $mulai = new DateTimeImmutable($set['mulai'] . ' 00:00:00', $now->getTimezone());
        if ($now < $mulai) return false;
        if (($set['durasi_hari'] ?? 0) > 0) {
            $akhir = $mulai->modify('+' . (int) $set['durasi_hari'] . ' days'); // eksklusif
            if ($now >= $akhir) return false;
        }
    }

    // Hari tertentu dalam seminggu
    if (!empty($set['hari_berlaku'])) {
        if (!in_array((int) $now->format('N'), $set['hari_berlaku'], true)) return false;
    }
    return true;
    }

    public function persen(): int
    {
        $s = $this->load();
        return $s['diskon_aktif'] ? (int) $s['diskon_persen'] : 0;
    }

    public function potong(int $harga, int $persen): int
    {
        return max(0, (int) (round($harga * (100 - $persen) / 100 / 100) * 100));
    }

    public function apply(array $m): array
    {
        $s    = $this->load();
        $id   = (int) $m['id'];
        $base = (int) $m['harga'];                          // harga dasar sudah dari pbl_menu.price
        $pct  = $this->persen();
        $ikut = !in_array($id, $s['tanpa_diskon'], true);

        $m['harga_dasar'] = $base;
        if ($pct > 0 && $ikut) {
            $m['harga_coret']   = $base;
            $m['harga']         = $this->potong($base, $pct);
            $m['diskon_persen'] = $pct;
        } else {
            $m['diskon_persen'] = 0;                        // harga_coret bawaan pbl_menu.original_price tetap dipakai
        }
        return $m;
    }
}
