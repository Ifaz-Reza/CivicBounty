<?php
require_once __DIR__ . '/includes/auth.php';

$user = require_role('Citizen');

// Changes on followed issues, made after the user followed
$notes = q_all("SELECT i.issue_id, i.title, h.old_status, h.new_status, h.note, h.changed_at,
                       u.name AS changed_by,
                       (h.changed_at > f.last_seen_at) AS is_unread
                FROM follows f
                JOIN status_history h ON h.issue_id = f.issue_id
                JOIN issue i          ON i.issue_id = f.issue_id
                JOIN `user` u         ON u.user_id = h.changed_by_user_id
                WHERE f.user_id = ?
                  AND h.old_status IS NOT NULL
                  AND h.changed_at > f.followed_at
                ORDER BY h.changed_at DESC, h.history_id DESC
                LIMIT 50", [$user['user_id']]);

// The user has now seen everything, so the unread count goes back to 0
q('UPDATE follows SET last_seen_at = NOW() WHERE user_id = ?', [$user['user_id']]);

$pageTitle = 'Notifications';
require __DIR__ . '/includes/header.php';

echo '<h1 class="h4 mb-3">Notifications</h1>';

if (!$notes) {
    echo '<div class="alert alert-info">No notifications yet. Follow an issue and you will see its status changes here. ';
    echo '<a href="' . e(url('queue.php')) . '">Browse the Priority Queue</a></div>';
} else {
    echo '<div class="list-group">';

    foreach ($notes as $n) {
        $class = 'list-group-item list-group-item-action';
        if ($n['is_unread']) {
            $class = $class . ' border-warning border-2';
        }

        echo '<a href="' . e(url('issue.php?id=' . $n['issue_id'])) . '" class="' . $class . '">';
        echo '<div class="d-flex justify-content-between flex-wrap gap-2">';
        echo '<strong>#' . $n['issue_id'] . ' ' . e($n['title']) . '</strong>';
        if ($n['is_unread']) {
            echo '<span class="badge bg-warning text-dark">New</span>';
        }
        echo '</div>';
        echo '<div class="mt-1">' . status_badge($n['old_status']) . ' → ' . status_badge($n['new_status']) . '</div>';
        if ($n['note']) {
            echo '<div class="small">“' . e($n['note']) . '”</div>';
        }
        echo '<div class="small text-muted">' . e($n['changed_by']) . ' · ' . fmt_dt($n['changed_at']) . '</div>';
        echo '</a>';
    }

    echo '</div>';
}

require __DIR__ . '/includes/footer.php';