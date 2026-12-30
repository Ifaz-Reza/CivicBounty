<?php
require_once __DIR__ . '/helpers.php';

// How many verified fixes a user has (Held points do not count)
function verified_fix_count(int $userId, ?string $category = null): int
{
    $sql = "SELECT COUNT(*) FROM point_transaction p
            JOIN issue i    ON i.issue_id = p.issue_id
            JOIN category c ON c.category_id = i.category_id
            WHERE p.user_id = ? AND p.reason = 'Verified Fix' AND p.status = 'Awarded'";
    $params = [$userId];

    if ($category !== null) {
        $sql .= ' AND c.category_name = ?';
        $params[] = $category;
    }
    return (int)q_val($sql, $params);
}

// Give every badge the user has reached. A repeat does nothing.
function check_badges(int $userId): void
{
    $counts = [
        'Verified Fixes' => verified_fix_count($userId),
        'Pothole Fixes'  => verified_fix_count($userId, 'Pothole'),
        'Manhole Fixes'  => verified_fix_count($userId, 'Open Manhole'),
        'Light Fixes'    => verified_fix_count($userId, 'Streetlight Not Working'),
        'Garbage Fixes'  => verified_fix_count($userId, 'Overflowing Garbage Bin'),
        'Waterlog Fixes' => verified_fix_count($userId, 'Waterlogging'),
        'Valid Reports'  => (int)q_val("SELECT COUNT(*) FROM point_transaction
                                        WHERE user_id = ? AND reason = 'Report' AND status = 'Awarded'", [$userId]),
    ];

    foreach (q_all('SELECT badge_id, threshold_type, threshold_value FROM badge') as $b) {
        if (($counts[$b['threshold_type']] ?? 0) >= $b['threshold_value']) {
            q('INSERT INTO earns_badge (user_id, badge_id) VALUES (?,?)
               ON DUPLICATE KEY UPDATE user_id = user_id', [$userId, $b['badge_id']]);
        }
    }
}

// The badges a user has earned
function user_badges(int $userId): array
{
    return q_all('SELECT b.badge_name, b.description, e.earned_at
                  FROM earns_badge e
                  JOIN badge b ON b.badge_id = e.badge_id
                  WHERE e.user_id = ?
                  ORDER BY e.earned_at, b.badge_id', [$userId]);
}