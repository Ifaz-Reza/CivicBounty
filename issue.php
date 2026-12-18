<?php
require_once __DIR__ . '/includes/auth.php';

$id = (int)($_GET['id'] ?? 0);


//this will show all issues for now just for presentaion of the projects we can chnge this to a priority queue later when it is made
if ($id === 0) {
    $issues = q_all('SELECT i.issue_id, i.title, i.status, i.landmark, i.created_at, c.category_name, a.area_name
                     FROM issue i
                     JOIN category c ON c.category_id = i.category_id
                     JOIN area a ON a.area_id = i.area_id
                     ORDER BY i.created_at DESC');
    $pageTitle = 'All Issues';
    require __DIR__ . '/includes/header.php';
    ?>
    <h1 class="h4 mb-3">All Issues</h1>
    <?php if (!$issues): ?>
      <div class="alert alert-info">No issues reported yet.</div>
    <?php else: ?>
      <div class="list-group">
        <?php foreach ($issues as $row): ?>
          <a href="<?= e(url('issue.php?id=' . $row['issue_id'])) ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
            <div>
              <strong>#<?= $row['issue_id'] ?> <?= e($row['title']) ?></strong>
              <div class="small text-muted"><?= e($row['category_name']) ?> · <?= e($row['area_name']) ?> · near <?= e($row['landmark']) ?> · <?= fmt_dt($row['created_at']) ?></div>
            </div>
            <?= status_badge($row['status']) ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif;
    require __DIR__ . '/includes/footer.php';
    exit;
}

$issue = q_one('SELECT i.*, c.category_name, a.area_name, u.name AS reporter_name
                FROM issue i
                JOIN category c ON c.category_id = i.category_id
                JOIN area a ON a.area_id = i.area_id
                JOIN `user` u ON u.user_id = i.reporter_user_id
                WHERE i.issue_id = ?', [$id]);

if (!$issue){
    http_response_code(404);
    $pageTitle = 'Not found';
    require __DIR__ . '/includes/header.php';
    echo '<div class="alert alert-warning">Issue not found.</div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$photos  = q_all('SELECT * FROM issue_photo WHERE issue_id = ? ORDER BY photo_id', [$id]);
$history = q_all('SELECT h.*, u.name, u.role FROM status_history h JOIN `user` u ON u.user_id = h.changed_by_user_id
                  WHERE h.issue_id = ? ORDER BY h.changed_at DESC, h.history_id DESC', [$id]);

$original = $issue['duplicate_of_issue_id']? q_one('SELECT issue_id, title FROM issue WHERE issue_id = ?', [$issue['duplicate_of_issue_id']]) : null;

$pageTitle = '#' . $id . ' ' . $issue['title'];



require __DIR__ . '/includes/header.php';
?>


<div class="row g-4">
  <div class="col-lg-8">
    <div class="card cb-card mb-4"><div class="card-body">
      <div class="d-flex justify-content-between flex-wrap gap-2">
        <h1 class="h4 mb-1">#<?= $id ?> <?= e($issue['title']) ?></h1>
        <div><?= status_badge($issue['status']) ?></div>
      </div>
      <div class="text-muted small mb-3"><?= e($issue['category_name']) ?> · <?= e($issue['area_name']) ?> · near <?= e($issue['landmark']) ?><br>
        Reported by <?= e($issue['reporter_name']) ?>, <?= fmt_dt($issue['created_at']) ?>
    </div>
      <?php if ($original): ?>
        <div class="alert alert-info py-2 small">This report is a duplicate of <a href="<?= e(url('issue.php?id=' . $original['issue_id'])) ?>">#<?= $original['issue_id'] ?> <?= e($original['title']) ?></a>.</div>
      <?php endif; ?>
      <p><?= nl2br(e($issue['description'])) ?></p>
      <?php if ($photos): ?><div class="row g-2">
        <?php foreach ($photos as $p): ?><div class="col-sm-4"><img class="issue-photo" src="<?= e(url($p['file_path'])) ?>" alt="issue photo"></div><?php endforeach; ?>
      </div><?php endif; ?>
    </div>
</div>

    <div class="card cb-card"><div class="card-body">
      <h2 class="h6 mb-3">History</h2>
      <ul class="timeline mb-0">
        <?php foreach ($history as $h): ?>
          <li><?= $h['old_status'] ? e($h['old_status']) . ' → ' : '' ?><?= status_badge($h['new_status']) ?>
            <div class="small text-muted"><?= e($h['name']) ?> (<?= e($h['role']) ?>) · <?= fmt_dt($h['changed_at']) ?></div>
            <?php if ($h['note']): ?><div class="small">“<?= e($h['note']) ?>”</div><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
</div>
  </div>
</div>
            
  
<?php require __DIR__ . '/includes/footer.php'; ?>


