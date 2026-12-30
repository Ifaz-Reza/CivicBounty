<?php
require_once __DIR__ . '/includes/proofs.php';
require_once __DIR__ . '/includes/ai_check.php';

if (!is_post()) redirect('index.php');
csrf_check();
$me = require_login();

$issueId = (int)($_POST['issue_id'] ?? 0);
$action  = $_POST['action'] ?? '';

try {
    if ($action === 'upload') {
        $proofId = submit_proof($issueId, $me, $_FILES['photo'] ?? []);
        ai_check_proof($proofId);
        
        flash('success', 'Proof uploaded. Two other citizens must now confirm it.');
    } elseif ($action === 'confirm' || $action === 'dispute') {
        $outcome = review_proof((int)($_POST['proof_id'] ?? 0), $me, $action === 'confirm' ? 'Confirm' : 'Dispute');
        if ($outcome === 'verified')      flash('success', 'Fix verified! The issue is now Verified Fixed and points were awarded.');
        elseif ($outcome === 'reopened')  flash('warning', 'Proof disputed. The issue has been reopened.');
        else                              flash('success', 'Your confirmation was recorded.');
    } else {
        throw new RuntimeException('Unknown action.');
    }
} catch (RuntimeException $e) {
    flash('danger', $e->getMessage());                 // our own rule messages are safe to show
} catch (Throwable $t) {
    flash('danger', 'Something went wrong. Please try again.');   // database errors stay hidden
}

redirect('issue.php?id=' . $issueId);