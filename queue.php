<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/issues.php';
require_once __DIR__ . '/includes/points.php';

$areaId     = (int)($_GET['area'] ?? 0);
$categoryId = (int)($_GET['category'] ?? 0);
$status     = $_GET['status'] ?? '';

// All open issues, ranked by priority score (highest first)
$where  = "i.duplicate_of_issue_id IS NULL";
$params = [];

if ($status === '') {
    $where = $where . " AND i.status NOT IN ('Verified Fixed', 'Removed')";
} else {
    $where = $where . " AND i.status = ?";
    $params[] = $status;
}

if ($areaId > 0) {
    $where = $where . " AND i.area_id = ?";
    $params[] = $areaId;
}

if ($categoryId > 0) {
    $where = $where . " AND i.category_id = ?";
    $params[] = $categoryId;
}

$issues = q_all("SELECT i.issue_id, i.title, i.status, i.landmark, c.category_name, a.area_name,
                        COALESCE(AVG(v.severity_score), 0) AS avg_severity,
                        COUNT(v.user_id)                   AS vote_count,
                        DATEDIFF(NOW(), i.created_at)      AS days_open,
                        ROUND(c.weight * (COALESCE(AVG(v.severity_score), 0) * 2
                                        + COUNT(v.user_id) * 0.5
                                        + DATEDIFF(NOW(), i.created_at) * 0.3), 2) AS priority_score
                 FROM issue i
                 JOIN category c ON c.category_id = i.category_id
                 JOIN area a ON a.area_id = i.area_id
                 LEFT JOIN votes_on v ON v.issue_id = i.issue_id
                 WHERE " . $where . "
                 GROUP BY i.issue_id, i.title, i.status, i.landmark, i.created_at, c.category_name, c.weight, a.area_name
                 ORDER BY priority_score DESC, i.created_at ASC", $params);

$areas      = q_all('SELECT area_id, area_name FROM area ORDER BY area_name');
$categories = q_all('SELECT category_id, category_name FROM category ORDER BY category_name');

$pageTitle = 'Priority Queue';
require __DIR__ . '/includes/header.php';

echo '<h1 class="h4 mb-3">Priority Queue</h1>';

echo '<form method="get" class="row g-2 mb-3">';

echo '<div class="col-md-3"><select name="area" class="form-select">';
echo '<option value="0">All areas</option>';
foreach ($areas as $a) {
    $selected = '';
    if ($areaId == $a['area_id']) {
        $selected = ' selected';
    }
    echo '<option value="' . $a['area_id'] . '"' . $selected . '>' . e($a['area_name']) . '</option>';
}
echo '</select></div>';

echo '<div class="col-md-3"><select name="category" class="form-select">';
echo '<option value="0">All categories</option>';
foreach ($categories as $c) {
    $selected = '';
    if ($categoryId == $c['category_id']) {
        $selected = ' selected';
    }
    echo '<option value="' . $c['category_id'] . '"' . $selected . '>' . e($c['category_name']) . '</option>';
}
echo '</select></div>';

echo '<div class="col-md-3"><select name="status" class="form-select">';
echo '<option value="">Active issues</option>';
foreach (ISSUE_STATUSES as $s) {
    $selected = '';
    if ($status === $s) {
        $selected = ' selected';
    }
    echo '<option value="' . e($s) . '"' . $selected . '>' . e($s) . '</option>';
}
echo '</select></div>';

echo '<div class="col-md-3"><button class="btn btn-warning">Filter</button> ';
echo '<a href="' . e(url('queue.php')) . '" class="btn btn-outline-secondary">Reset</a></div>';

echo '</form>';

if (!$issues) {
        echo '<div class="alert alert-info">No issues match these filters.</div>';
} else {
    echo '<div class="list-group">';
    $position = 1;

    foreach ($issues as $row) {
        echo '<a href="' . e(url('issue.php?id=' . $row['issue_id'])) . '" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">';
        echo '<div>';
        echo '<strong>' . $position . '. #' . $row['issue_id'] . ' ' . e($row['title']) . '</strong>';
        echo '<div class="small text-muted">' . e($row['category_name']) . ' · ' . e($row['area_name']) . ' · near ' . e($row['landmark']) . '</div>';
        echo '<div class="small">Severity ' . number_format((float)$row['avg_severity'], 1) . '/5 · ' . $row['vote_count'] . ' vote(s) · ' . $row['days_open'] . ' day(s) open</div>';
        echo '<div class="small">Bounty: ' . issue_bounty((int)$row['issue_id']) . ' points</div>'; //feature 5
        echo '</div>';
        echo '<div class="text-end">';
        echo status_badge($row['status']);
        echo '<div class="fw-bold mt-1">Score ' . $row['priority_score'] . '</div>';
        echo '</div>';
        echo '</a>';

        $position = $position + 1;
    }

    echo '</div>';
}

require __DIR__ . '/includes/footer.php';
