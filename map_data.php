<?php
require_once __DIR__ . '/includes/map.php';

header('Content-Type: application/json; charset=utf-8');

$rows = map_issues((int)($_GET['area'] ?? 0), (int)($_GET['category'] ?? 0));

$out = [];
foreach ($rows as $r) {
    $out[] = [
        'id'         => (int)$r['issue_id'],
        'title'      => $r['title'],
        'status'     => $r['status'],
        'landmark'   => $r['landmark'],
        'category'   => $r['category_name'],
        'area'       => $r['area_name'],
        'lat'        => (float)$r['latitude'],
        'lng'        => (float)$r['longitude'],
        'severity'   => round((float)$r['avg_severity'], 2),
        'votes'      => (int)$r['vote_count'],
        'duplicates' => (int)$r['duplicate_count'],
    ];
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);