<?php
require_once __DIR__ . '/proofs.php';

$panelIssueId = (int)($id ?? ($_GET['id'] ?? 0));
$panelUser    = current_user();
$panelStatus  = (string)q_val('SELECT status FROM issue WHERE issue_id = ?', [$panelIssueId]);
$panelProofs  = issue_proofs($panelIssueId);
$canAct       = can_participate($panelUser);

$hasPending = false;
foreach ($panelProofs as $p) { if ($p['status'] === 'Pending') $hasPending = true; }

//only show the card when it is relevant.
if ($panelStatus === STATUS_PENDING_PROOF || $panelProofs):
?>



<!--HTML starts-->
<div class="cb-card p-4 mt-4">
  <h2 class="h5 mb-3">Fix verification</h2>

  <?php if ($panelStatus === STATUS_PENDING_PROOF && !$hasPending): ?>
    <p class="text-muted">An official marked this issue as fixed. Upload an "after" photo so other citizens can confirm it.</p>
    <?php if ($canAct): ?>
      <form method="post" action="<?= e(url('proof_action.php')) ?>" enctype="multipart/form-data" class="mb-3">
        <?= csrf_field() ?>
        <input type="hidden" name="issue_id" value="<?= $panelIssueId ?>">
        <input type="hidden" name="action" value="upload">
        <div class="mb-2"><input type="file" name="photo" class="form-control" accept="image/jpeg,image/png,image/webp" required></div>
        <button class="btn btn-warning">Upload proof</button>
      </form>
    <?php else: ?>
      <p class="small">Sign in with an active citizen account to upload proof.</p>
    <?php endif; ?>
  <?php endif; ?>

  <?php foreach ($panelProofs as $p):
      $mine      = $panelUser && (int)$panelUser['user_id'] === (int)$p['submitter_user_id'];
      $myVerdict = $panelUser ? my_review((int)$p['proof_id'], (int)$panelUser['user_id']) : null;
      $badge     = ['Pending' => 'warning text-dark', 'Verified' => 'success', 'Rejected' => 'danger'][$p['status']];
  ?>
    <div class="border rounded-3 p-3 mb-3">
      <img src="<?= e(url($p['file_path'])) ?>" alt="After-fix proof" class="issue-photo mb-2">
      <div class="small mb-2">
        Uploaded by <strong><?= e($p['submitter_name']) ?></strong> on <?= e(fmt_dt($p['uploaded_at'])) ?>
        <span class="badge bg-<?= $badge ?> ms-1"><?= e($p['status']) ?></span>
      </div>
      <div class="small text-muted mb-2">
        <?= (int)$p['confirms'] ?> of <?= PROOFS_NEEDED ?> confirmations · <?= (int)$p['disputes'] ?> dispute(s)
      </div>
    

      <!--AI-->
      <?php if (!empty($p['ai_verdict'])): ?>
  <div class="alert alert-secondary py-2 small">
    <strong>AI check (advice only):</strong> <?= e($p['ai_verdict']) ?>. <?= e($p['ai_reason']) ?>
  </div>
<?php endif; ?>

      <?php if ($p['status'] === 'Pending' && $canAct): ?>
        <?php if ($mine): ?>
          <span class="small text-muted">This is your proof. Other citizens must confirm it.</span>
        <?php elseif ($myVerdict): ?>
          <span class="small text-muted">You already <?= $myVerdict === 'Confirm' ? 'confirmed' : 'disputed' ?> this proof.</span>
        <?php else: ?>
          <form method="post" action="<?= e(url('proof_action.php')) ?>" class="d-flex gap-2">
            <?= csrf_field() ?>
            <input type="hidden" name="issue_id" value="<?= $panelIssueId ?>">
            <input type="hidden" name="proof_id" value="<?= (int)$p['proof_id'] ?>">
            <button name="action" value="confirm" class="btn btn-sm btn-warning">Confirm it is fixed</button>
            <button name="action" value="dispute" class="btn btn-sm btn-outline-secondary"
                    onclick="return confirm('Dispute this proof? The issue will be reopened.')">Dispute</button>
          </form>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>