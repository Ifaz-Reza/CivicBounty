<?php
// admin.php (Admin panel, dashboard)
// Summary page for Admins. The other admin pages will be linked from here as they are built.

// Loads the shared code: database functions, sessions, login checks, the e() and url() helpers.
require_once __DIR__ . '/includes/auth.php';

// The lock for this page. A visitor who is not signed in is sent to the login page,
// and a Citizen or Official gets a 403 message. Only an Admin gets past this line.
$admin = require_role('Admin');

// Numbers for the summary cards. q_val() returns the first column of the first row,
// and (int) turns it into a whole number.
$counts = [
    'Citizens'      => (int)q_val("SELECT COUNT(*) FROM `user` WHERE role = 'Citizen'"),
    'Officials'     => (int)q_val("SELECT COUNT(*) FROM `user` WHERE role = 'Official'"),
    // Same rule as the priority queue: not finished, not removed, and not a duplicate report.
    'Active issues' => (int)q_val("SELECT COUNT(*) FROM issue
                                   WHERE status NOT IN ('Verified Fixed', 'Removed')
                                     AND duplicate_of_issue_id IS NULL"),
    'Categories'    => (int)q_val('SELECT COUNT(*) FROM category'),
    'Areas'         => (int)q_val('SELECT COUNT(*) FROM area'),
];

$pageTitle = 'Admin panel';                // header.php shows this in the browser tab
require __DIR__ . '/includes/header.php';  // prints the menu bar and sets $me
?>

<h1 class="h4 mb-1">Admin panel</h1>
<p class="text-muted small mb-4">Signed in as <?= e($admin['name']) ?>.</p>

<div class="row g-3 mb-4">
  <?php foreach ($counts as $label => $value): ?>
    <!-- One card per entry in $counts. To add a card later, add one line to the list above. -->
    <div class="col-6 col-md-4">
      <div class="card cb-card text-center h-100">
        <div class="card-body">
          <div class="display-6 fw-bold text-success"><?= $value ?></div>
          <div class="small text-muted"><?= e($label) ?></div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<!-- Links to the management pages. More are added here as each page is built. -->
<div class="d-flex flex-wrap gap-2">
  <a href="<?= e(url('admin_categories.php')) ?>" class="btn btn-warning">Manage categories</a>
  <a href="<?= e(url('admin_areas.php')) ?>" class="btn btn-warning">Manage areas</a>
  <a href="<?= e(url('admin_users.php')) ?>" class="btn btn-warning">Manage users</a>
  <a href="<?= e(url('admin_moderation.php')) ?>" class="btn btn-warning">Moderation</a>
  <a href="<?= e(url('admin_officials.php')) ?>" class="btn btn-warning">Create official</a>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>