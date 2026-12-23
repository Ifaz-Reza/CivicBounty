<?php
require_once __DIR__ . '/includes/auth.php';

$user = require_role('Citizen');

if (!is_post()) {
    redirect('queue.php');
}

csrf_check();

$issueId = (int)($_POST['issue_id'] ?? 0);
$action  = $_POST['action'] ?? '';

try {
    if (!can_participate($user)) throw new RuntimeException('Your account is suspended and cannot follow issues.');

    $issue = q_one('SELECT issue_id, duplicate_of_issue_id FROM issue WHERE issue_id = ?', [$issueId]);
    if (!$issue) throw new RuntimeException('That issue does not exist.');

    if ($action === 'follow') {
        if ($issue['duplicate_of_issue_id']) throw new RuntimeException('This is a duplicate report. Please follow the original issue.');

        $already = q_one('SELECT 1 FROM follows WHERE user_id = ? AND issue_id = ?', [$user['user_id'], $issueId]);
        if ($already) throw new RuntimeException('You already follow this issue.');

        q('INSERT INTO follows (user_id, issue_id) VALUES (?, ?)', [$user['user_id'], $issueId]);
        flash('success', 'You are now following this issue.');
    }
    elseif ($action === 'unfollow') {
        q('DELETE FROM follows WHERE user_id = ? AND issue_id = ?', [$user['user_id'], $issueId]);
        flash('success', 'You stopped following this issue.');
    }
    else {
        throw new RuntimeException('Unknown action.');
    }
}
catch (RuntimeException $ex) {
    flash('danger', $ex->getMessage());
}

redirect('issue.php?id=' . $issueId);