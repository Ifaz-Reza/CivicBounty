<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/points.php';

$user = require_role('Citizen');
check_badges((int)$user['user_id']);
$badges = user_badges((int)$user['user_id']);
$rows = q_all('SELECT p.*, i.title FROM point_transaction p
               JOIN issue i ON i.issue_id = p.issue_id
               WHERE p.user_id = ? ORDER BY p.created_at DESC, p.txn_id DESC', [$user['user_id']]);

// count awarded entries of each type
$count = ['Report' => 0, 'Verified Fix' => 0, 'Confirmation' => 0];
foreach ($rows as $r) {
    if ($r['status'] === 'Awarded') $count[$r['reason']]++;
}

$cards = [
    'Total points'   => user_points((int)$user['user_id']),
    'Valid reports'  => $count['Report'],
    'Verified fixes' => $count['Verified Fix'],
    'Confirmations'  => $count['Confirmation'],
];

$pageTitle = 'My Points';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h4 mb-1">My Points</h1>
<p class="text-muted">Keep it up, <?= e($user['name']) ?>. Every point helps fix your city.</p>

<div class="row g-3 mb-4">
  <?php foreach ($cards as $label => $value): ?>
    <div class="col-6 col-md-3">
      <div class="card cb-card text-center h-100">
        <div class="card-body">
          <div class="display-6 fw-bold text-success"><?= $value ?></div>
          <div class="small text-muted"><?= $label ?></div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="card cb-card">
      <div class="card-body">
        <h2 class="h6 mb-3">Points history</h2>
        <?php if (!$rows): ?>
          <p class="text-muted mb-2">You have no points yet.</p>
          <a class="btn btn-warning btn-sm" href="<?= e(url('report.php')) ?>">Report your first issue</a>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <tr><th>Issue</th><th>Reason</th><th>Date</th><th class="text-end">Points</th></tr>
              <?php foreach ($rows as $r): ?>
                <tr>
                  <td><a href="<?= e(url('issue.php?id=' . $r['issue_id'])) ?>">#<?= $r['issue_id'] ?> <?= e($r['title']) ?></a></td>
                  <td><?= e($r['reason']) ?></td>
                  <td class="small text-muted"><?= fmt_dt($r['created_at']) ?></td>
                  <td class="text-end">
                    <?php if ($r['status'] === 'Held'): ?>
                      <span class="badge bg-secondary"><?= $r['points'] ?> held</span>
                    <?php else: ?>
                      <span class="badge bg-success">+<?= $r['points'] ?></span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-4">
        <div class="card cb-card mb-4">
      <div class="card-body">
        <h2 class="h6 mb-3">My badges</h2>
        <?php if (!$badges): ?>
          <p class="text-muted mb-0">No badges yet.</p>
        <?php endif; ?>
        <?php foreach ($badges as $b): ?>
          <div class="mb-2">
            <span class="badge bg-warning text-dark"><?= e($b['badge_name']) ?></span>
            <div class="small text-muted"><?= e($b['description']) ?> · <?= fmt_dt($b['earned_at']) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="card cb-card">
      <div class="card-body">
        <h2 class="h6 mb-3">How to earn points</h2>
        <p class="mb-2"><strong>+<?= REPORT_POINTS ?></strong> when your report is acknowledged</p>
        <p class="mb-2"><strong>+<?= CONFIRM_POINTS ?></strong> for confirming a fix</p>
        <p class="mb-3"><strong>Bounty</strong> when your fix proof is verified</p>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php';