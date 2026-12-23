<?php
require_once __DIR__ . '/auth.php';

// Active, original (non-duplicate) issues with their severity from the votes.
function map_issues(int $areaId = 0, int $categoryId = 0): array
{
    $where  = "i.duplicate_of_issue_id IS NULL AND i.status NOT IN ('Verified Fixed','Removed')";
    $params = [];
    if ($areaId > 0)     { $where .= ' AND i.area_id = ?';     $params[] = $areaId; }
    if ($categoryId > 0) { $where .= ' AND i.category_id = ?'; $params[] = $categoryId; }

    return q_all("SELECT i.issue_id, i.title, i.status, i.landmark, i.latitude, i.longitude,
                         c.category_name, a.area_name,
                         COALESCE(AVG(v.severity_score), 0) AS avg_severity,
                         COUNT(v.user_id) AS vote_count,
                         (SELECT COUNT(*) FROM issue d WHERE d.duplicate_of_issue_id = i.issue_id) AS duplicate_count
                  FROM issue i
                  JOIN category c ON c.category_id = i.category_id
                  JOIN area a ON a.area_id = i.area_id
                  LEFT JOIN votes_on v ON v.issue_id = i.issue_id
                  WHERE $where
                  GROUP BY i.issue_id, i.title, i.status, i.landmark, i.latitude, i.longitude, c.category_name, a.area_name", $params);
}