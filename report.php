<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/issues.php';

$useMap       = true;
$extraScripts = ['assets/js/report-map.js']; //importing 

$userType = require_role('Citizen');
if (!can_participate($userType)) { 
    flash('danger', 'Your account is suspended and cannot report issues.'); redirect('index.php'); 
}

$areas = q_all('SELECT * FROM area ORDER BY area_name');
$categories  = q_all('SELECT * FROM category ORDER BY category_name');
$old = $_POST ?: ['area_id' => $userType['area_id']];

if (is_post()) {
    csrf_check();
    $saved = [];                                   
    try {
        $d = validate_issue_input($_POST);
        
        $files = [];
        foreach (($_FILES['photos']['name'] ?? []) as $k => $_) {
            if ($_FILES['photos']['error'][$k] === UPLOAD_ERR_NO_FILE) continue;
            $files[] = [
                'name'     => $_FILES['photos']['name'][$k],
                'tmp_name' => $_FILES['photos']['tmp_name'][$k],
                'error'    => $_FILES['photos']['error'][$k],
                'size'     => $_FILES['photos']['size'][$k],
            ];
        }

        if (!$files) throw new RuntimeException('Please attach at least one photo of the problem.');
        if (count($files) > 3) throw new RuntimeException('You can attach up to 3 photos.');

        if (empty($_POST['not_duplicate'])){
            $dup = find_duplicate($d['category_id'], $d['area_id'], $d['landmark']);
        } 
        else{
            $dup = null;
        }

        foreach ($files as $f) $saved[] = save_upload($f, 'issues');
        $id = create_issue_core((int)$userType['user_id'], $d, $saved, $dup ? (int)$dup['issue_id'] : null);

        if ($dup) {
            flash('info', 'This problem was already reported (#' . $dup['issue_id'] . '), so your report was added to it.');
            redirect('issue.php?id=' . $dup['issue_id']);
        }
        flash('success', 'Issue reported. An official will review it.');
        redirect('issue.php?id=' . $id);
    } 
    catch (RuntimeException $ex) {
        foreach ($saved as $p) delete_upload($p);  
        flash('danger', $ex->getMessage());
    }
}

$pageTitle = 'Report an issue';
require __DIR__ . '/includes/header.php';
?>


<div class="row justify-content-center"><div class="col-lg-9">
<div class="card cb-card"><div class="card-body p-4">
  <h1 class="h4 mb-1">Report An Issue</h1>
  <p class="text-muted small">New reports always start as <strong>Open</strong>. If the same problem (same category, area and landmark) was already reported, yours is added to it.</p>
  <form method="post" enctype="multipart/form-data"><?= csrf_field() ?>
    <div class="row g-3">
      <div class="col-12"><label class="form-label">Title</label>
        <input class="form-control" name="title" maxlength="150" value="<?= e($old['title'] ?? '') ?>" required placeholder="e.g. Deep pothole near the bus stop"></div>
      <div class="col-md-6"><label class="form-label">Category</label>
        <select class="form-select" name="category_id" required><option value="">Choose…</option>
          <?php foreach ($categories as $c): ?><option value="<?= $c['category_id'] ?>" <?= ($old['category_id'] ?? '') == $c['category_id'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="col-md-6"><label class="form-label">Area</label>
        <select class="form-select" name="area_id" id="area_id" required><option value="">Choose…</option>
          <?php foreach ($areas as $a): ?><option value="<?= $a['area_id'] ?>" data-lat="<?= e($a['center_latitude']) ?>" data-lng="<?= e($a['center_longitude']) ?>" <?= ($old['area_id'] ?? '') == $a['area_id'] ? 'selected' : '' ?>><?= e($a['area_name']) ?> (<?= e($a['city_zone']) ?>)</option><?php endforeach; ?>
        </select>
    </div>
      <div class="col-12"><label class="form-label">Landmark</label>
        <input class="form-control" name="landmark" maxlength="150" value="<?= e($old['landmark'] ?? '') ?>" required placeholder="Nearest landmark, e.g. in front of City Bank"></div>
        <div class="col-12">
          <label class="form-label">Pin the exact spot <span class="text-muted small">(click the map)</span></label>
          <div id="pickmap"></div>
          <input type="hidden" name="latitude" id="latitude" value="<?= e($old['latitude'] ?? '') ?>">
          <input type="hidden" name="longitude" id="longitude" value="<?= e($old['longitude'] ?? '') ?>">
        </div>
      <div class="col-12"><label class="form-label">Note / description</label>
        <textarea class="form-control" name="description" rows="3" required><?= e($old['description'] ?? '') ?></textarea></div>
      <div class="col-12"><label class="form-label">Photo(s) of the problem (1 to 3, JPG/PNG/WebP, max <?= UPLOAD_MAX_BYTES / 1048576 ?> MB each)</label>
        <input type="file" class="form-control" name="photos[]" accept="image/*" multiple required></div>
      <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="not_duplicate" value="1" id="nd">
        <label class="form-check-label small" for="nd">This is a different problem. Don't add it to an existing report.</label></div>
    </div>
    <button class="btn btn-warning mt-4">Submit Report</button>
  </form>
</div>
</div>
</div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>