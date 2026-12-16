<?php
require_once __DIR__ . '/includes/auth.php';
$pageTitle = 'Home';
require __DIR__ . '/includes/header.php';
?>


<div class="cb-hero mb-4">
  <h1 class="display-6 fw-bold">Fix the city. Earn the bounty.</h1>
  <p class="lead mb-4">Report neighbourhood problems, vote on how serious they are, and earn points when you prove a fix with a photo your neighbours confirm.</p>
  <?php if (!$me): ?>
    <a href="<?= e(url('register.php')) ?>" class="btn btn-warning btn-lg me-2">Join CivicBounty</a>
  <?php else: ?>
    <p class="mb-0">Welcome back, <strong><?= e($me['name']) ?></strong> · <?= e($me['area_name'] ?? 'no area') ?></p>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>