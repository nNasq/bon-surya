<?php
$layout = $layout ?? 'customer';
$js     = $js ?? [];

if ($layout === 'admin') { partial('templates/admin_close'); }
if ($layout === 'owner') { partial('templates/owner_close'); }
?>
  <script src="<?= e(asset('js/icons.js')) ?>"></script>
  <script src="<?= e(asset('js/bootstrap.bundle.min.js')) ?>"></script>
<?php foreach ($js as $j): ?>
  <script src="<?= e(asset('js/pages/' . $j . '.js')) ?>"></script>
<?php endforeach; ?>
</body>
</html>
