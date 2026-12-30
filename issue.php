  <?php
  require_once __DIR__ . '/includes/auth.php';
  require_once __DIR__ . '/includes/points.php';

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

  if (!$issue) {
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

  $original = $issue['duplicate_of_issue_id'] ? q_one('SELECT issue_id, title FROM issue WHERE issue_id = ?', [$issue['duplicate_of_issue_id']]) : null;
  $severity = q_one('SELECT COALESCE(AVG(severity_score), 0) AS avg_severity, COUNT(*) AS vote_count FROM votes_on WHERE issue_id = ?', [$id]);

  $pageTitle = '#' . $id . ' ' . $issue['title'];



  require __DIR__ . '/includes/header.php';
  ?>


  <div class="row g-4">
    <div class="col-lg-8">
      <div class="card cb-card mb-4">
        <div class="card-body">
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
          <?php
          echo '<hr>';
          if ($severity['vote_count'] == 0) {
            echo '<div class="small"><strong>Severity:</strong> no votes yet</div>';
          } else {
            echo '<div class="small"><strong>Severity:</strong> ' . number_format((float)$severity['avg_severity'], 1) . ' / 5 from ' . $severity['vote_count'] . ' vote(s)</div>';
          }
          ?>

          <?php
          if (!$issue['duplicate_of_issue_id'] && $issue['status'] !== 'Removed') { // feature 5
            echo '<div class="small"><strong>Bounty:</strong> ' . issue_bounty($id) . ' points</div>';
          } // feature 5 
          ?>

          <?php
          $myVote = null;
          if ($me) {
            $myVote = q_one('SELECT severity_score FROM votes_on WHERE user_id = ? AND issue_id = ?', [$me['user_id'], $id]);
          }

          $canVote = can_participate($me)
            && (int)$me['user_id'] !== (int)$issue['reporter_user_id']
            && !$issue['duplicate_of_issue_id']
            && !in_array($issue['status'], ['Verified Fixed', 'Removed'], true);

          if ($myVote) {
            echo '<div class="small text-muted mt-2">You voted ' . $myVote['severity_score'] . ' / 5 on this issue.</div>';
          } elseif ($canVote) {
            echo '<form method="post" action="' . e(url('vote.php')) . '" class="d-flex gap-2 align-items-center mt-2">';
            echo csrf_field();
            echo '<input type="hidden" name="issue_id" value="' . $id . '">';
            echo '<select name="severity" class="form-select w-auto" required>';
            echo '<option value="">Rate severity...</option>';
            for ($i = 1; $i <= 5; $i++) {
              echo '<option value="' . $i . '">' . $i . '</option>';
            }
            echo '</select>';
            echo '<button class="btn btn-warning btn-sm">Vote</button>';
            echo '</form>';
          } elseif (!$me) {
            echo '<div class="small text-muted mt-2"><a href="' . e(url('login.php')) . '">Sign in</a> to vote on this issue.</div>';
          }
          ?> <!--newly added for step 11, adds follow/unfollow button for citizens only-->
                    <?php
          //step 11: follow / unfollow
          if ($me && can_participate($me) && !$issue['duplicate_of_issue_id']) {
            $isFollowing = q_one('SELECT 1 FROM follows WHERE user_id = ? AND issue_id = ?', [$me['user_id'], $id]);

            echo '<form method="post" action="' . e(url('follow.php')) . '" class="mt-3 d-flex align-items-center gap-2">';
            echo csrf_field();
            echo '<input type="hidden" name="issue_id" value="' . $id . '">';
            if ($isFollowing) {
              echo '<input type="hidden" name="action" value="unfollow">';
              echo '<button class="btn btn-outline-secondary btn-sm">Unfollow</button>';
              echo '<span class="small text-muted">You will be notified when its status changes.</span>';
            } else {
              echo '<input type="hidden" name="action" value="follow">';
              echo '<button class="btn btn-outline-warning btn-sm">Follow</button>';
              echo '<span class="small text-muted">Get notified when its status changes.</span>';
            }
            echo '</form>';
          }
          ?>

          
          
        </div>
      </div>

      <?php require __DIR__ . '/includes/proof_panel.php'; ?>

      <div class="card cb-card">
        <div class="card-body">
          <h2 class="h6 mb-3">History</h2>
          <ul class="timeline mb-0">
            <?php foreach ($history as $h): ?>
              <li><?= $h['old_status'] ? e($h['old_status']) . ' → ' : '' ?><?= status_badge($h['new_status']) ?>
                <div class="small text-muted"><?= e($h['name']) ?> (<?= e($h['role']) ?>) · <?= fmt_dt($h['changed_at']) ?></div>
                <?php if ($h['note']): ?><div class="small">“<?= e($h['note']) ?>”</div><?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
    </div>
  </div>


  <?php require __DIR__ . '/includes/footer.php'; ?>