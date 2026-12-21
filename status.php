<?php
require_once __DIR__ . '/includes/issues.php';
$user = require_role('Official', 'Admin');
if (!is_post()) redirect('official.php');
csrf_check();
$id = (int)($_POST['issue_id'] ?? 0);
try {
    change_status($id, $_POST['new_status'] ?? '', $user, $_POST['note'] ?? '');
    flash('success', 'Status updated.');
} catch (RuntimeException $ex) {
    flash('danger', $ex->getMessage());
}
redirect(($_POST['back'] ?? '') === 'official.php' ? 'official.php' : 'issue.php?id=' . $id);