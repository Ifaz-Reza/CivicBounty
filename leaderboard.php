<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/badges.php';

$periods = ['week' => 'Weekly', 'month' => 'Monthly', 'all' => 'All-time'];
$period  = $_GET['period'] ?? 'all';
if (!isset($periods[$period])) $period = 'all';

// Held points never count. Weekly = last 7 days, monthly = last 30 days.
$where = "p.status = 'Awarded'";
if ($period === 'week')  $where .= ' AND p.created_at >= NOW() - INTERVAL 7 DAY';
if ($period === 'month') $where .= ' AND p.created_at >= NOW() - INTERVAL 30 DAY';

// Clicked area (0 = all areas)
$areaId = (int)($_GET['area'] ?? 0);
$area = $areaId ? q_one('SELECT area_name FROM area WHERE area_id = ?', [$areaId]) : null;
if (!$area) $areaId = 0;

$userWhere = $where;
if ($areaId) $userWhere .= " AND u.area_id = $areaId";

$users = q_all("SELECT u.user_id, u.name, a.area_name,
                       SUM(p.points) AS points,
                       SUM(p.reason = 'Verified Fix') AS fixes,
                       SUM(p.reason = 'Report') AS reports
                FROM point_transaction p
                JOIN `user` u ON u.user_id = p.user_id
                LEFT JOIN area a ON a.area_id = u.area_id
                WHERE $userWhere
                GROUP BY u.user_id, u.name, a.area_name
                ORDER BY points DESC, fixes DESC, u.name
                LIMIT 20");

// An area's score comes from the issues it contains
$areas = q_all("SELECT a.area_id, a.area_name,
                       SUM(p.points) AS points,
                       SUM(p.reason = 'Verified Fix') AS fixes,
                       SUM(p.reason = 'Report') AS reports
                FROM point_transaction p
                JOIN issue i ON i.issue_id = p.issue_id
                JOIN area a ON a.area_id = i.area_id
                WHERE $where
                GROUP BY a.area_id, a.area_name
                ORDER BY points DESC, fixes DESC, a.area_name");

// Badges of each user
// Save any badges the listed citizens have earned
foreach ($users as $u) check_badges((int)$u['user_id']);
$badgeMap = [];
foreach (q_all('SELECT e.user_id, b.badge_name, b.threshold_type, b.threshold_value FROM earns_badge e
                JOIN badge b ON b.badge_id = e.badge_id
                ORDER BY b.threshold_value DESC, b.badge_id') as $r) {
    $type = $r['threshold_type'];
    // Fixes and reports: one slot each, so only the highest is kept
    $key = in_array($type, ['Verified Fixes', 'Valid Reports'], true) ? $type : $r['badge_name'];
    $badgeMap[$r['user_id']][$key] ??= $r;
}

$icons = ['Verified Fixes' => '🔧', 'Valid Reports' => '📣', 'Pothole Fixes' => '🚧', 'Manhole Fixes' => '🕳️',
          'Light Fixes' => '💡', 'Garbage Fixes' => '🗑️', 'Waterlog Fixes' => '🌊'];
$tiers = [1 => 'iron', 5 => 'silver', 20 => 'gold', 35 => 'platinum', 50 => 'diamond'];
$stars = ['iron' => 1, 'silver' => 2, 'gold' => 3, 'platinum' => 4, 'diamond' => 5, 'special' => 1];

$pageTitle = 'Leaderboard';
require __DIR__ . '/includes/header.php';
?>
<style>
  .who { display: inline-block; position: relative; cursor: pointer; text-decoration: underline dotted; }
  .badge-box { display: none; grid-template-columns: repeat(3, 1fr); gap: 8px; width: 320px; padding: 10px;
    border-radius: 12px; background: #fff; color: #1c2430; box-shadow: 0 8px 24px rgba(0,0,0,.25); }
  .who:hover .badge-box, .who:focus .badge-box { display: grid; }
  @media (min-width: 992px) {
    .table-responsive { overflow: visible; }
    .badge-box { position: absolute; left: 100%; top: -8px; z-index: 20; }
  }

  .medal-card { position: relative; overflow: hidden; border-radius: 12px; padding: 2px; }
  .medal-card::before { content: ""; position: absolute; inset: -60%;
    background: conic-gradient(var(--dark), var(--light), var(--mid), var(--dark), var(--light), var(--mid), var(--dark));
    animation: spin 6s linear infinite; }
  @keyframes spin { to { transform: rotate(360deg); } }
  .inner { position: relative; height: 100%; border-radius: 10px; padding: 8px 4px; text-align: center; color: #fff;
    font-size: 11px; line-height: 1.2; background: linear-gradient(170deg, #1c2430, #0f141b); }
  .emblem { width: 42px; height: 48px; margin: 0 auto 4px; padding: 3px; background: var(--light);
    clip-path: polygon(50% 0, 100% 18%, 92% 70%, 50% 100%, 8% 70%, 0 18%); }
  .emblem div { width: 100%; height: 100%; display: grid; place-items: center; font-size: 17px;
    background: linear-gradient(145deg, var(--light), var(--mid) 50%, var(--dark));
    clip-path: polygon(50% 0, 100% 18%, 92% 70%, 50% 100%, 8% 70%, 0 18%); }
  .stars { color: var(--light); font-size: 10px; letter-spacing: 1px; }
  .iron     { --light: #d9dde1; --mid: #6e747c; --dark: #3a3f45; }
  .silver   { --light: #f4f7fa; --mid: #aab4be; --dark: #66717d; }
  .gold     { --light: #fff1b8; --mid: #e6b422; --dark: #96700a; }
  .platinum { --light: #dcfbf6; --mid: #4fb3a9; --dark: #23746d; }
  .diamond  { --light: #e0edff; --mid: #5b8cff; --dark: #2d4fb8; }
  .special  { --light: #efe3ff; --mid: #8e5bd0; --dark: #552c91; }
</style>

<h1 class="h4 mb-3">Neighbourhood Leaderboard</h1>

<div class="mb-3">
  <?php foreach ($periods as $key => $label): ?>
    <a class="btn btn-sm <?= $period === $key ? 'btn-warning' : 'btn-outline-secondary' ?>"
       href="<?= e(url('leaderboard.php?period=' . $key . '&area=' . $areaId)) ?>"><?= $label ?></a>
  <?php endforeach; ?>
</div>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="card cb-card"><div class="card-body">
      <h2 class="h6 mb-3">Top users<?= $area ? ' in ' . e($area['area_name']) : '' ?></h2>
      <?php if ($area): ?>
        <p><a href="<?= e(url('leaderboard.php?period=' . $period)) ?>">Show all areas</a></p>
      <?php endif; ?>
      <?php if (!$users): ?>
        <p class="text-muted mb-0">No points in this period yet.</p>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <tr><th>#</th><th>Name</th><th>Area</th><th class="text-end">Points</th><th class="text-end">Verified fixes</th><th class="text-end">Valid reports</th></tr>
            <?php foreach ($users as $n => $row): ?>
              <?php $mine = $badgeMap[$row['user_id']] ?? []; ?>
              <tr>
                <td><?= $n + 1 ?></td>
                <td>
                  <div class="who" tabindex="0"><?= e($row['name']) ?>
                    <div class="badge-box">
                      <?php if (!$mine): ?><span>No badges yet</span><?php endif; ?>
                      <?php foreach ($mine as $b):
                        $general = in_array($b['threshold_type'], ['Verified Fixes', 'Valid Reports'], true);
                        $tier = $general ? ($tiers[$b['threshold_value']] ?? 'special') : 'special'; ?>
                        <div class="medal-card <?= $tier ?>">
                          <div class="inner">
                            <div class="emblem"><div><?= $icons[$b['threshold_type']] ?? '🏙️' ?></div></div>
                            <div class="stars"><?= str_repeat('★', $stars[$tier]) ?></div>
                            <div><?= e($b['badge_name']) ?></div>
                          </div>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </div>
                </td>
                <td><?= e($row['area_name'] ?? '—') ?></td>
                <td class="text-end"><?= (int)$row['points'] ?></td>
                <td class="text-end"><?= (int)$row['fixes'] ?></td>
                <td class="text-end"><?= (int)$row['reports'] ?></td>
              </tr>
            <?php endforeach; ?>
          </table>
        </div>
      <?php endif; ?>
    </div></div>
  </div>

  <div class="col-lg-5">
    <div class="card cb-card"><div class="card-body">
      <h2 class="h6 mb-3">Top areas</h2>
      <?php if (!$areas): ?>
        <p class="text-muted mb-0">No points in this period yet.</p>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <tr><th>#</th><th>Area</th><th class="text-end">Points</th><th class="text-end">Verified fixes</th><th class="text-end">Valid reports</th></tr>
            <?php foreach ($areas as $n => $row): ?>
              <tr>
                <td><?= $n + 1 ?></td>
                <td><a href="<?= e(url('leaderboard.php?period=' . $period . '&area=' . $row['area_id'])) ?>"><?= e($row['area_name']) ?></a></td>
                <td class="text-end"><?= (int)$row['points'] ?></td>
                <td class="text-end"><?= (int)$row['fixes'] ?></td>
                <td class="text-end"><?= (int)$row['reports'] ?></td>
              </tr>
            <?php endforeach; ?>
          </table>
        </div>
      <?php endif; ?>
    </div></div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>