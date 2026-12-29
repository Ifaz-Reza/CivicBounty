<?php
require_once __DIR__ . '/includes/issues.php';
$me = require_role('Official', 'Admin');

// Officials see their own area. Admins can pick any area.
$areas  = q_all('SELECT area_id, area_name FROM area ORDER BY area_name');
$areaId = (int)($_GET['area'] ?? 0);
if ($me['role'] === 'Official' && $me['area_id']) $areaId = (int)$me['area_id'];
$status = $_GET['status'] ?? '';

$where  = "i.duplicate_of_issue_id IS NULL AND i.status NOT IN ('Verified Fixed','Removed')";
$params = [];
if ($areaId > 0)   { $where .= ' AND i.area_id = ?'; $params[] = $areaId; }
if ($status !== '') { $where .= ' AND i.status = ?'; $params[] = $status; }

$issues = q_all("SELECT i.issue_id, i.title, i.status, i.landmark, i.created_at, c.category_name, a.area_name,
                        DATEDIFF(NOW(), i.created_at) AS days_open
                 FROM issue i
                 JOIN category c ON c.category_id = i.category_id
                 JOIN area a ON a.area_id = i.area_id
                 WHERE $where
                 ORDER BY i.created_at ASC", $params);

$pageTitle = 'Official dashboard';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h4 mb-1">Official dashboard</h1>
<p class="text-muted small mb-3">
  <?= $me['role'] === 'Official' ? 'Your area: ' . e($me['area_name'] ?? 'not set') : 'Admin view' ?>
</p>

<form method="get" class="row g-2 mb-3">
  <?php if ($me['role'] === 'Admin'): ?>
  <div class="col-md-3"><select name="area" class="form-select">
    <option value="0">All areas</option>
    <?php foreach ($areas as $a): ?>
      <option value="<?= $a['area_id'] ?>" <?= $areaId == $a['area_id'] ? 'selected' : '' ?>><?= e($a['area_name']) ?></option>
    <?php endforeach; ?>
  </select></div>
  <?php endif; ?>
  <div class="col-md-3"><select name="status" class="form-select">
    <option value="">All open work</option>
    <?php foreach (['Open','Acknowledged','In Progress','Fixed (Pending Proof)','Reopened'] as $s): ?>
      <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e($s) ?></option>
    <?php endforeach; ?>
  </select></div>
  <div class="col-md-3"><button class="btn btn-warning">Filter</button>
    <a href="<?= e(url('official.php')) ?>" class="btn btn-outline-secondary">Reset</a></div>
</form>

<?php if (!$issues): ?>
  <div class="alert alert-info">No issues to work on right now.</div>
<?php else: ?>
  <div class="list-group">
    <?php foreach ($issues as $row):
      // CHANGE 4 (replaces the old "$next = next_staff_statuses(...)" line).
      // WHY: the dropdown used to list only forward moves. $options now holds forward AND backward moves.
      // Each choice has a 'back' flag (true for backward moves), so the form can label it and require a note.
      $options = [];
      foreach (next_staff_statuses($row['status']) as $s) $options[] = ['status' => $s, 'back' => false];
      foreach (prev_staff_statuses($row['status']) as $s) $options[] = ['status' => $s, 'back' => true];
  ?>
    <div class="list-group-item">
      <div class="d-flex justify-content-between flex-wrap gap-2">
        <div>
          <a href="<?= e(url('issue.php?id=' . $row['issue_id'])) ?>" class="fw-bold text-decoration-none">#<?= $row['issue_id'] ?> <?= e($row['title']) ?></a>
          <div class="small text-muted"><?= e($row['category_name']) ?> · <?= e($row['area_name']) ?> · near <?= e($row['landmark']) ?> · open <?= (int)$row['days_open'] ?> day(s)</div>
        </div>
        <div><?= status_badge($row['status']) ?></div>
      </div>

            <?php if ($options): ?>   <!-- CHANGE 5 (was "if ($next)"): show the form when there is any move, forward OR back -->
        <form method="post" action="<?= e(url('status.php')) ?>" class="row g-2 mt-2">
          <?= csrf_field() ?>
          <input type="hidden" name="issue_id" value="<?= $row['issue_id'] ?>">
          <input type="hidden" name="back" value="official.php">   <!-- this "back" means "return to the dashboard", not a status move -->

          <!-- Each option carries data-back="1" when it is a backward move.
               The onchange line makes the note box required whenever a backward option is selected,
               so the browser stops an empty note before the form is even sent. -->
          <div class="col-md-3"><select name="new_status" class="form-select form-select-sm"
                  onchange="this.form.note.required = this.selectedOptions[0].dataset.back === '1';">
            <?php foreach ($options as $o): ?>
              <option value="<?= e($o['status']) ?>" data-back="<?= $o['back'] ? '1' : '0' ?>"><?= $o['back'] ? '← Back to ' : '' ?><?= e($o['status']) ?></option>
            <?php endforeach; ?>
          </select></div>

          <!-- The note box starts as required when the FIRST choice is a backward move
               (for example Fixed (Pending Proof), which has no forward move for officials). -->
          <div class="col-md-6"><input name="note" class="form-control form-control-sm" maxlength="255"
                 placeholder="Note (required when moving back)" <?= $options[0]['back'] ? 'required' : '' ?>></div>
          <div class="col-md-3"><button class="btn btn-warning btn-sm w-100">Update status</button></div>
        </form>
      <?php else: ?>
        <div class="small text-muted mt-2">No action for you now. This waits for citizens' photo proof.</div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>