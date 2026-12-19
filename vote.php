<?php
require_once __DIR__ . '/includes/auth.php';

$user = require_role('Citizen');

if (!is_post()) {
    redirect('queue.php');
}

csrf_check();

$issueId  = (int)($_POST['issue_id'] ?? 0);
$severity = (int)($_POST['severity'] ?? 0);

try {
    
    if (!can_participate($user)) throw new RuntimeException('Your account is suspended and cannot vote.');
    if ($severity < 1 || $severity > 5) throw new RuntimeException('Severity must be between 1 and 5.');

    $issue = q_one('SELECT issue_id, status, reporter_user_id, duplicate_of_issue_id FROM issue WHERE issue_id = ?', [$issueId]);
    if (!$issue) throw new RuntimeException('That issue does not exist.');
    if ((int)$issue['reporter_user_id'] === (int)$user['user_id']) throw new RuntimeException('You cannot vote on your own report.');
    if ($issue['duplicate_of_issue_id']) throw new RuntimeException('This is a duplicate report. Please vote on the original issue.');
    if (in_array($issue['status'], ['Verified Fixed', 'Removed'], true)) throw new RuntimeException('Voting is closed for this issue.');

    $already = q_one('SELECT 1 FROM votes_on WHERE user_id = ? AND issue_id = ?', [$user['user_id'], $issueId]);
    if ($already) throw new RuntimeException('You have already voted on this issue.');

    
    q('INSERT INTO votes_on (user_id, issue_id, severity_score) VALUES (?, ?, ?)', [$user['user_id'], $issueId, $severity]);
    flash('success', 'Your vote has been recorded.');
}
catch (RuntimeException $ex) {
    flash('danger', $ex->getMessage());
}

redirect('issue.php?id=' . $issueId);