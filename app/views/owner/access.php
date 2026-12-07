<section class="ow-head">
  <h1>Pusat Kendali Sistem &amp; Manajemen Hak Akses (Super Admin)</h1>
</section>

<section class="ow-stats ow-stats--3">
  <article class="ow-card ow-stat"><div><small>STAF AKTIF TEROTORISASI</small><p class="ow-big" id="stAkun"><?= e($k['akun']) ?></p><span id="stAkunKet"><?= e($k['akunKet']) ?></span></div><span class="ow-ic"><i data-ico="group"></i></span></article>
  <article class="ow-card ow-stat"><div><small>STAF SEDANG ONLINE</small><p class="ow-big is-hot"><?= e($k['online']) ?></p><span><?= e($k['onlineKet']) ?></span></div><span class="ow-ic"><i data-ico="eye"></i></span></article>
  <article class="ow-card ow-stat"><div><small>BELUM PERNAH LOGIN</small><p class="ow-big"><?= e($k['baru']) ?></p><span><?= e($k['baruKet']) ?></span></div><span class="ow-ic"><i data-ico="lock"></i></span></article>
</section>

<section class="ow-card ow-wrap">
  <div class="ow-box ow-box--head">
    <span class="ow-ic"><i data-ico="group"></i></span>
    <div><h2>Tabel Manajemen Karyawan</h2><p>Kelola data staf, peran akses, dan penempatan cabang restoran secara efisien.</p></div>
    <button class="ow-btn" id="btnTambah"><i data-ico="plus"></i> Tambah Karyawan</button>
  </div>

  <div class="ow-box ow-filter">
    <label class="ow-search"><i data-ico="search"></i><input type="search" id="stCari" placeholder="Cari staf atau NIK..."></label>
    <select id="stPeran" aria-label="Filter peran">
      <option value="">Semua Peran</option>
      <?php foreach ($peran as $kk => $label): ?><option value="<?= e($kk) ?>"><?= e($label) ?></option><?php endforeach; ?>
    </select>
  </div>

  <div class="ow-tablebox">
    <div class="ow-scroll">
      <table id="stTabel">
        <thead><tr><th>KARYAWAN</th><th>PERAN LOGIN</th><th class="c">AKTIF</th><th>KETERANGAN &amp; TUGAS</th><th class="r">AKSI</th></tr></thead>
        <tbody>
          <?php foreach ($staf as $s):
              $ini = strtoupper(implode('', array_map(fn($w) => $w[0], array_slice(explode(' ', $s['nama']), 0, 2)))); ?>
            <tr data-uid="<?= (int) $s['id'] ?>" data-nama="<?= e($s['nama']) ?>" data-role="<?= e($s['role']) ?>" data-peran="<?= e($s['peran']) ?>" data-cari="<?= e(strtolower($s['nama'] . ' ' . $s['kode'] . ' ' . $s['username'])) ?>">
              <td><span class="ow-av<?= !empty($s['nonaktif']) ? ' is-off' : '' ?>"><?= e($ini) ?><i class="<?= $s['online'] ? 'on' : '' ?>"></i></span><span><b><?= e($s['nama']) ?></b><small><?= e($s['kode']) ?> · @<?= e($s['username']) ?></small></span></td>
              <td>
                <select class="ow-rolesel" data-peran-sel aria-label="Peran login <?= e($s['nama']) ?>">
                  <?php foreach ($peranStaf as $rk => $rl): ?><option value="<?= e($rk) ?>"<?= $s['role'] === $rk ? ' selected' : '' ?>><?= e($rl) ?></option><?php endforeach; ?>
                </select>
              </td>
              <td class="c"><label class="ow-cb" title="Akun aktif — hilangkan centang untuk menonaktifkan"><input type="checkbox" data-aktif<?= $s['aktif'] ? ' checked' : '' ?> aria-label="Akun <?= e($s['nama']) ?> aktif"><span></span></label></td>
              <td data-ket><?= e($s['tugas']) ?></td>
              <td class="r"><button class="ow-mini" type="button" data-edit>Edit</button></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <footer class="ow-pager ow-pager--wide"><span>Menampilkan <b id="stJumlah"><?= count($staf) ?></b> dari <b><?= count($staf) ?></b> karyawan terdaftar</span></footer>
  </div>

</section>

<dialog class="ow-dlg" id="stDialog" aria-labelledby="stDlgJudul">
  <form method="dialog" id="stForm" autocomplete="off">
    <h2 id="stDlgJudul">Tambah Karyawan</h2>
    <input type="hidden" id="stId" value="">
    <label class="ow-fld"><span>Nama lengkap</span><input id="stNama" type="text" maxlength="100" required></label>
    <label class="ow-fld" id="stUserWrap"><span>Username</span><input id="stUser" type="text" maxlength="50" autocapitalize="none" spellcheck="false" placeholder="mis. budi.kasir"></label>
    <label class="ow-fld"><span>Peran login</span>
      <select id="stRole" required>
        <?php foreach ($peranStaf as $rk => $rl): ?><option value="<?= e($rk) ?>"><?= e($rl) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label class="ow-fld"><span id="stPassLabel">Kata sandi</span><input id="stPass" type="password" maxlength="200" autocomplete="new-password" placeholder="Minimal 8 karakter"></label>
    <p class="ow-dlg-err" id="stErr" role="alert" hidden></p>
    <div class="ow-dlg-act">
      <button type="button" class="ow-btn ow-btn--soft" id="stBatal">Batal</button>
      <button type="submit" class="ow-btn" id="stSimpan">Simpan</button>
    </div>
  </form>
</dialog>
<script type="application/json" id="aksesApi"><?= json_encode($aksesApi, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
