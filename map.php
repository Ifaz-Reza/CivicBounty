<?php
require_once __DIR__ . '/includes/map.php';

$areas      = q_all('SELECT area_id, area_name FROM area ORDER BY area_name');
$categories = q_all('SELECT category_id, category_name FROM category ORDER BY category_name');

$pageTitle    = 'Issue map';
$useMap       = true;
$extraScripts = ['assets/js/map.js'];
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
  <div>
    <h1 class="h4 mb-1">Issue map</h1>
    <div class="text-muted small" id="mapCount">Loading…</div>
  </div>
  <div class="d-flex gap-2">
    <select id="fArea" class="form-select form-select-sm">
      <option value="0">All areas</option>
      <?php foreach ($areas as $a): ?><option value="<?= $a['area_id'] ?>"><?= e($a['area_name']) ?></option><?php endforeach; ?>
    </select>
    <select id="fCategory" class="form-select form-select-sm">
      <option value="0">All categories</option>
      <?php foreach ($categories as $c): ?><option value="<?= $c['category_id'] ?>"><?= e($c['category_name']) ?></option><?php endforeach; ?>
    </select>
  </div>
</div>

<div class="border rounded-3 bg-white p-1">
  <div id="issueMap"
       data-endpoint="<?= e(url('map_data.php')) ?>"
       data-issue-url="<?= e(url('issue.php?id=')) ?>">
  </div>
</div>

<div id="mapLegend" class="d-flex flex-wrap gap-3 small mt-3"></div>
<?php require __DIR__ . '/includes/footer.php'; ?>