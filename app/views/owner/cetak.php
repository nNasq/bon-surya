<?php
/* Laporan siap cetak (A4). Mandiri: tanpa layout owner, supaya hasil cetak / PDF bersih. */
$maks = max(1, ...array_merge([1], array_column($L['rincian'], 1)));
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Laporan Penjualan <?= e($L['judul']) ?> — <?= e(APP_NAME) ?></title>
  <style>
    * { box-sizing: border-box; }
    body { margin: 0; background: #eee; color: #1c1c1c; font: 13px/1.45 "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Arial, sans-serif; }
    .bar { position: sticky; top: 0; z-index: 2; display: flex; gap: 10px; align-items: center; justify-content: space-between; flex-wrap: wrap; padding: 12px 20px; background: #3a2a27; color: #fff; }
    .bar b { font-size: 15px; }
    .bar div { display: flex; gap: 8px; }
    .bar button, .bar a { border: 0; border-radius: 10px; padding: 9px 16px; font: inherit; font-weight: 700; cursor: pointer; background: #cc4a00; color: #fff; text-decoration: none; }
    .bar a { background: #fff; color: #3a2a27; }
    .sheet { width: 210mm; max-width: 100%; margin: 18px auto; background: #fff; padding: 16mm 15mm; box-shadow: 0 4px 24px rgba(0, 0, 0, .15); }
    header.kop { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; border-bottom: 3px solid #a63a00; padding-bottom: 10px; margin-bottom: 14px; }
    .kop h1 { margin: 0; font-size: 20px; color: #a63a00; letter-spacing: .02em; }
    .kop h2 { margin: 2px 0 0; font-size: 15px; font-weight: 700; }
    .kop p { margin: 0; text-align: right; font-size: 12px; color: #555; }
    .kpi { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-bottom: 14px; }
    .kpi div { border: 1px solid #ddd; border-radius: 8px; padding: 8px 10px; }
    .kpi small { display: block; font-size: 10.5px; font-weight: 700; color: #777; letter-spacing: .05em; text-transform: uppercase; }
    .kpi b { display: block; margin-top: 2px; font-size: 16px; }
    h3 { margin: 16px 0 6px; font-size: 13.5px; color: #a63a00; text-transform: uppercase; letter-spacing: .04em; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 5px 8px; border-bottom: 1px solid #e6e6e6; text-align: left; vertical-align: middle; }
    th { background: #f8ece4; font-size: 11px; text-transform: uppercase; letter-spacing: .04em; border-bottom: 1px solid #d9b9a6; }
    td.r, th.r { text-align: right; font-variant-numeric: tabular-nums; }
    tfoot td { font-weight: 800; border-top: 2px solid #3a2a27; border-bottom: 0; }
    thead { display: table-header-group; }
    tr { break-inside: avoid; }
    .two { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    .bar-cell { width: 38%; }
    .bar-cell i { display: block; height: 8px; border-radius: 4px; background: #cc4a00; min-width: 1px; }
    .none { color: #777; font-style: italic; padding: 8px 0; }
    footer.ttd { display: flex; justify-content: space-between; margin-top: 26px; break-inside: avoid; }
    footer.ttd div { width: 200px; text-align: center; }
    footer.ttd span { display: block; height: 56px; }
    footer.ttd b { display: block; border-top: 1px solid #333; padding-top: 3px; }
    .cat { margin-top: 12px; font-size: 11px; color: #777; }
    @page { size: A4; margin: 12mm; }
    @media print {
      body { background: #fff; }
      .bar { display: none; }
      .sheet { width: auto; margin: 0; padding: 0; box-shadow: none; }
      * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
    @media (max-width: 640px) { .kpi { grid-template-columns: 1fr 1fr; } .two { grid-template-columns: 1fr; } .sheet { padding: 12px; } }
  </style>
</head>
<body>
  <div class="bar">
    <b>Pratinjau cetak — pilih "Simpan sebagai PDF" di dialog cetak bila ingin berkas PDF</b>
    <div><a href="<?= e(url('owner/report')) ?>">Kembali</a><button type="button" onclick="window.print()">Cetak / Simpan PDF</button></div>
  </div>

  <main class="sheet">
    <header class="kop">
      <div>
        <h1><?= e(strtoupper(APP_NAME)) ?></h1>
        <h2>Ringkasan Laporan &amp; Riwayat Penjualan</h2>
      </div>
      <p><b>Periode: <?= e($L['judul']) ?></b><br><?= e($L['rentang']) ?><br>Dicetak <?= e($L['dicetak']) ?></p>
    </header>

    <section class="kpi">
      <div><small>Total Pendapatan</small><b><?= e(rp($L['omzet'])) ?></b></div>
      <div><small>Total Transaksi</small><b><?= number_format($L['trx'], 0, ',', '.') ?> struk</b></div>
      <div><small>Rata-rata / Transaksi</small><b><?= e(rp($L['rata'])) ?></b></div>
      <div><small>vs Periode Lalu</small><b><?= e($L['naik']) ?></b></div>
    </section>

    <div class="two">
      <section>
        <h3>Per Metode Pembayaran</h3>
        <table>
          <thead><tr><th>Metode</th><th class="r">Transaksi</th><th class="r">Nominal</th></tr></thead>
          <tbody>
            <?php foreach ($L['kanal'] as [$nama, $rupiah, $n]): ?>
              <tr><td><?= e($nama) ?></td><td class="r"><?= (int) $n ?></td><td class="r"><?= e(rp($rupiah)) ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </section>
      <section>
        <h3>Per Kategori Menu</h3>
        <?php if ($L['kategori']): ?>
        <table>
          <thead><tr><th>Kategori</th><th class="r">Penjualan</th></tr></thead>
          <tbody>
            <?php foreach ($L['kategori'] as [$nama, $rupiah]): ?>
              <tr><td><?= e($nama) ?></td><td class="r"><?= e(rp($rupiah)) ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <?php else: ?><p class="none">Belum ada penjualan pada periode ini.</p><?php endif; ?>
      </section>
    </div>

    <?php if (count($L['rincian']) > 1): ?>
    <h3>Tren Penjualan <?= $L['kunci'] === 'tahun' ? 'per Bulan' : 'per Hari' ?></h3>
    <table>
      <thead><tr><th><?= $L['kunci'] === 'tahun' ? 'Bulan' : 'Tanggal' ?></th><th class="bar-cell"></th><th class="r">Pendapatan</th></tr></thead>
      <tbody>
        <?php foreach ($L['rincian'] as [$label, $rupiah]): ?>
          <tr><td><?= e($label) ?></td><td class="bar-cell"><i style="width:<?= (int) round($rupiah / $maks * 100) ?>%"></i></td><td class="r"><?= e(rp($rupiah)) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>

    <h3>Riwayat Transaksi (<?= count($L['trans']) ?>)</h3>
    <?php if ($L['trans']): ?>
    <table>
      <thead><tr><th>ID Struk</th><th>Waktu Bayar</th><th>Meja</th><th>Metode</th><th class="r">Total</th></tr></thead>
      <tbody>
        <?php foreach ($L['trans'] as [$id, $waktu, $mj, $metode, $total]): ?>
          <tr><td><b><?= e($id) ?></b></td><td><?= e($waktu) ?></td><td><?= e($mj) ?></td><td><?= e($metode) ?></td><td class="r"><?= e(rp($total)) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot><tr><td colspan="4">TOTAL</td><td class="r"><?= e(rp(array_sum(array_column($L['trans'], 4)))) ?></td></tr></tfoot>
    </table>
    <?php else: ?><p class="none">Tidak ada transaksi lunas pada periode ini.</p><?php endif; ?>
    <p class="cat">Hanya pesanan berstatus lunas. Total pendapatan sama dengan jumlah total pesanan lunas pada periode.</p>

    <footer class="ttd">
      <div><small>Dicetak oleh</small><span></span><b><?= e($L['oleh']) ?></b></div>
      <div><small>Mengetahui, Owner</small><span></span><b>&nbsp;</b></div>
    </footer>
  </main>
  <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 400); });</script>
</body>
</html>
