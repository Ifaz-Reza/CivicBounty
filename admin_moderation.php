<?php
// admin_moderation.php (Admin panel, moderation)
// Finds issues, removes abusive ones (with a reason), and deletes abusive photos.

require_once __DIR__ . '/includes/issues.php';   // shared code, plus remove_issue() and delete_issue_photo()

// The lock: only a signed-in Admin gets past this line (others are sent to login or see a 403).
$admin = require_role('Admin');

if (is_post()) {
    csrf_check();   // rejects forms that did not come from our own pages
    $action = $_POST['action'] ?? '';   // 'remove_issue' or 'delete_photo', set by a hidden field in each form

    try {
        if ($action === 'remove_issue') {
            $issueId = (int)($_POST['issue_id'] ?? 0);
            remove_issue($issueId, $admin, $_POST['reason'] ?? '');   // does the transaction (see includes/issues.php)
            flash('success', 'Issue #' . $issueId . ' was removed.');
        }
        elseif ($action === 'delete_photo') {
            delete_issue_photo((int)($_POST['photo_id'] ?? 0), $admin);
            flash('success', 'Photo deleted.');
        }
        else {
            throw new RuntimeException('Unknown action.');
        }
    }
    catch (RuntimeException $ex) {
        flash('danger', $ex->getMessage());   // shows the error in the red box at the top of the page
    }

    // Redirect after saving, so reloading the page does not submit the form again.
    redirect('admin_moderation.php');
}

// ---------- FILTERS (from the address bar) ----------
$status = $_GET['status'] ?? '';     // '' means all statuses
$search = trim($_GET['q'] ?? '');    // text or an issue number typed in the search box
if (!in_array($status, ISSUE_STATUSES, true)) $status = '';   // ignore anything that is not a real status

// Build the WHERE part step by step. "1=1" is always true, so every extra condition can start with AND.
$where  = '1=1';
$params = [];
if ($status !== '') { $where .= ' AND i.status = ?'; $params[] = $status; }
if ($search !== '') {
    // Matches the title anywhere, OR the exact issue number. (int)"abc" is 0, which matches no issue.
    $where .= ' AND (i.title LIKE ? OR i.issue_id = ?)';
    $params[] = '%' . $search . '%';
    $params[] = (int)$search;
}

// QUERY 7: the list of issues, newest first, at most 50.
// Each JOIN adds the readable name for an id: category name, area name and the reporter's name.
// All issues are listed, including duplicates and already removed ones, so the admin sees everything.
$issues = q_all("SELECT i.issue_id, i.title, i.status, i.duplicate_of_issue_id, i.created_at,
                        c.category_name, a.area_name, u.name AS reporter_name
                 FROM issue i
                 JOIN category c ON c.category_id = i.category_id
                 JOIN area a     ON a.area_id = i.area_id
                 JOIN `user` u   ON u.user_id = i.reporter_user_id
                 WHERE $where
                 ORDER BY i.created_at DESC, i.issue_id DESC
                 LIMIT 50", $params);

// QUERY 8: the photos of ALL listed issues, in ONE query (instead of one query per issue).
// IN (?,?,?) matches any of the issue ids. We build one ? for each id, then pass the ids as the values.
// Then we group the rows by issue id, so each issue can show its own photos.
$photosByIssue = [];
if ($issues) {
    $ids   = array_column($issues, 'issue_id');                 // [12, 11, 9, ...]
    $marks = implode(',', array_fill(0, count($ids), '?'));     // "?,?,?"
    foreach (q_all("SELECT photo_id, issue_id, file_path FROM issue_photo
                    WHERE issue_id IN ($marks) ORDER BY photo_id", $ids) as $p) {
        $photosByIssue[$p['issue_id']][] = $p;
    }
}

$pageTitle = 'Moderation';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 mb-0">Moderation</h1>
  <a href="<?= e(url('admin.php')) ?>" class="btn btn-outline-secondary btn-sm">Back to admin panel</a>
</div>

<p class="text-muted small">
  Removing an issue hides it from the queue, the map and the official dashboard, closes voting, and tells its followers.
  A removed issue cannot be restored from the site. A photo can be deleted only if the issue has another photo left.
</p>

<!-- Filter and search form. It uses GET, so the choices appear in the address bar. -->
<form method="get" class="row g-2 mb-3">
  <div class="col-md-4"><select name="status" class="form-select">
    <option value="">All statuses</option>
    <?php foreach (ISSUE_STATUSES as $s): ?>
      <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e($s) ?></option>
    <?php endforeach; ?>
  </select></div>
  <div class="col-md-5"><input name="q" class="form-control" placeholder="Search title or issue number" value="<?= e($search) ?>"></div>
  <div class="col-md-3"><button class="btn btn-warning">Filter</button>
    <a href="<?= e(url('admin_moderation.php')) ?>" class="btn btn-outline-secondary">Reset</a></div>
</form>

<?php if (!$issues): ?>
  <div class="alert alert-info">No issues match these filters.</div>
<?php else: ?>
  <div class="list-group">
    <?php foreach ($issues as $row): $photos = $photosByIssue[$row['issue_id']] ?? []; ?>
      <div class="list-group-item">
        <div class="d-flex justify-content-between flex-wrap gap-2">
          <div>
            <a href="<?= e(url('issue.php?id=' . $row['issue_id'])) ?>" class="fw-bold text-decoration-none">#<?= (int)$row['issue_id'] ?> <?= e($row['title']) ?></a>
            <div class="small text-muted">
              <?= e($row['category_name']) ?> · <?= e($row['area_name']) ?> · reported by <?= e($row['reporter_name']) ?> · <?= fmt_dt($row['created_at']) ?>
              <?php if ($row['duplicate_of_issue_id']): ?> · duplicate of #<?= (int)$row['duplicate_of_issue_id'] ?><?php endif; ?>
            </div>
          </div>
          <div><?= status_badge($row['status']) ?></div>
        </div>

        <!-- Photos: each has its own Delete button, shown only when the issue has more than one photo -->
        <div class="d-flex flex-wrap gap-3 mt-2">
          <?php foreach ($photos as $p): ?>
            <div class="text-center">
              <img src="<?= e(url($p['file_path'])) ?>" alt="issue photo" class="rounded" style="height:80px;width:auto;">
              <?php if (count($photos) > 1): ?>
                <form method="post" class="mt-1" onsubmit="return confirm('Delete this photo? This cannot be undone.');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_photo">
                  <input type="hidden" name="photo_id" value="<?= (int)$p['photo_id'] ?>">   <!-- which photo -->
                  <button class="btn btn-outline-danger btn-sm py-0">Delete photo</button>
                </form>
              <?php else: ?>
                <div class="small text-muted">only photo</div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>

        <?php if ($row['status'] !== 'Removed'): ?>
          <!-- Remove form: the reason is required and is written into the history -->
          <form method="post" class="row g-2 mt-2" onsubmit="return confirm('Remove this issue? This cannot be undone from the site.');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="remove_issue">
            <input type="hidden" name="issue_id" value="<?= (int)$row['issue_id'] ?>">   <!-- which issue -->
            <div class="col-md-9"><input name="reason" class="form-control form-control-sm" maxlength="200" placeholder="Reason for removal (required)" required></div>
            <div class="col-md-3"><button class="btn btn-danger btn-sm w-100">Remove issue</button></div>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>