<?php
require_once __DIR__ . '/auth.php';
$me = current_user();
$pageTitle = $pageTitle ?? 'CivicBounty';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> · CivicBounty</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
<?php if (!empty($useMap)): ?><link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"><?php endif; ?>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark cb-nav">
  <div class="container">
    <a class="navbar-brand fw-bold" href="<?= e(url('index.php')) ?>">◆ CivicBounty</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav me-auto">
        <!-- we will add more menu links here in later steps -->
         <li class="nav-item"><a class="nav-link" href="<?= e(url('issue.php')) ?>">Issues</a></li>
                 <li class="nav-item"><a class="nav-link" href="<?= e(url('queue.php')) ?>">Priority Queue</a></li>
                 <li class="nav-item"><a class="nav-link" href="<?= e(url('map.php')) ?>">Map</a></li>
                 <li class="nav-item"><a class="nav-link" href="<?= e(url('leaderboard.php')) ?>">Leaderboard</a></li>
        <?php if ($me && $me['role'] === 'Citizen'): ?>
            <li class="nav-item"><a class="nav-link" href="<?= e(url('report.php')) ?>">Report an issue</a></li>
            <li class="nav-item"><a class="nav-link" href="<?= e(url('points.php')) ?>">My Points</a></li>
                        <?php
            // step 11: unread notification count
            $unread = (int)q_val('SELECT COUNT(*) FROM follows f
                                  JOIN status_history h ON h.issue_id = f.issue_id
                                  WHERE f.user_id = ?
                                    AND h.old_status IS NOT NULL
                                    AND h.changed_at > f.last_seen_at', [$me['user_id']]);
            ?>
            <li class="nav-item"><a class="nav-link" href="<?= e(url('notifications.php')) ?>">Notifications<?php if ($unread > 0): ?> <span class="badge bg-warning text-dark"><?= $unread ?></span><?php endif; ?></a></li>
        <?php endif; ?>
                <?php if ($me && in_array($me['role'], ['Official', 'Admin'], true)): ?> <!-- sayeeb-->
            <li class="nav-item"><a class="nav-link" href="<?= e(url('official.php')) ?>">Dashboard</a></li>   <!-- sayeeb-->
        <?php endif; ?>
                <!-- Step 13: link to the admin panel. Shown to Admins only, so Officials and Citizens never see it. -->
        <?php if ($me && $me['role'] === 'Admin'): ?>
            <li class="nav-item"><a class="nav-link" href="<?= e(url('admin.php')) ?>">Admin panel</a></li>
        <?php endif; ?>
      </ul>
      <ul class="navbar-nav align-items-lg-center">
        <?php if ($me): ?>
          <li class="nav-item"><span class="nav-link"><?= e($me['name']) ?> <small class="text-white-50">(<?= e($me['role']) ?>)</small></span></li>
          <li class="nav-item"><a class="nav-link" href="<?= e(url('logout.php')) ?>">Sign out</a></li>
        <?php else: ?>
          <li class="nav-item"><a class="nav-link" href="<?= e(url('login.php')) ?>">Sign in</a></li>
          <li class="nav-item"><a class="btn btn-warning btn-sm ms-lg-2" href="<?= e(url('register.php')) ?>">Join</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>
<main class="container py-4">
<?= render_flashes() ?>