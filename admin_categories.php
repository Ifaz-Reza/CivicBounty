<?php
// admin_categories.php (Admin panel, categories)
// Lists categories, adds a new one, and edits the name, weight and base bounty of existing ones.

require_once __DIR__ . '/includes/auth.php';   // shared code: database, sessions, helpers

// The lock: only a signed-in Admin gets past this line (others are sent to login or see a 403).
$admin = require_role('Admin');

if (is_post()) {
    csrf_check();   // rejects forms that did not come from our own pages
    $action = $_POST['action'] ?? '';   // 'add' or 'update', set by a hidden field in each form
            // Delete: handled first, because the delete form sends no name, weight or bounty to validate.
        if ($action === 'delete') {
            $id = (int)($_POST['category_id'] ?? 0);   // which category to delete

            if (!q_one('SELECT 1 FROM category WHERE category_id = ?', [$id]))
                throw new RuntimeException('That category does not exist.');

            // Count the issues that use this category. The foreign key would refuse the delete anyway,
            // but checking first gives a clear message instead of a database error.
            $used = (int)q_val('SELECT COUNT(*) FROM issue WHERE category_id = ?', [$id]);
            if ($used > 0)
                throw new RuntimeException('This category is used by ' . $used . ' issue(s), so it cannot be deleted.');

            q('DELETE FROM category WHERE category_id = ?', [$id]);
            flash('success', 'Category deleted.');
            redirect('admin_categories.php');   // stops here, so the add/update checks below never run
        }

    try {
        // Read the three form boxes. trim() removes spaces at the start and end.
        $name      = trim($_POST['category_name'] ?? '');
        $weightRaw = trim($_POST['weight'] ?? '');
        $bountyRaw = trim($_POST['base_bounty'] ?? '');

        // Name: required, and at most 80 characters (the size of the database column).
        if ($name === '' || mb_strlen($name) > 80) throw new RuntimeException('Enter a category name (max 80 characters).');

        // Weight: the column is DECIMAL(4,2), so the largest value it can hold is 99.99.
        // is_numeric() rejects text such as "abc", and the other checks keep it positive and in range.
        if (!is_numeric($weightRaw) || (float)$weightRaw <= 0 || (float)$weightRaw > 99.99)
            throw new RuntimeException('Weight must be a number greater than 0 and at most 99.99.');
        $weight = round((float)$weightRaw, 2);   // keep two decimal places, as the column does

        // Base bounty: must be a whole number. FILTER_VALIDATE_INT returns false for "1.5" or "abc".
        if (filter_var($bountyRaw, FILTER_VALIDATE_INT) === false || (int)$bountyRaw < 0 || (int)$bountyRaw > 100000)
            throw new RuntimeException('Base bounty must be a whole number from 0 to 100000.');
        $bounty = (int)$bountyRaw;

        if ($action === 'add') {
            // category_name is UNIQUE in the database. Checking first gives a friendly message
            // instead of a raw database error.
            if (q_one('SELECT 1 FROM category WHERE category_name = ?', [$name]))
                throw new RuntimeException('A category with that name already exists.');

            q('INSERT INTO category (category_name, weight, base_bounty) VALUES (?, ?, ?)', [$name, $weight, $bounty]);
            flash('success', 'Category added.');
        }
        elseif ($action === 'update') {
            $id = (int)($_POST['category_id'] ?? 0);   // which row is being edited

            if (!q_one('SELECT 1 FROM category WHERE category_id = ?', [$id]))
                throw new RuntimeException('That category does not exist.');

            // The name may stay the same, so the duplicate check skips this row itself (category_id <> ?).
            if (q_one('SELECT 1 FROM category WHERE category_name = ? AND category_id <> ?', [$name, $id]))
                throw new RuntimeException('Another category already uses that name.');

            q('UPDATE category SET category_name = ?, weight = ?, base_bounty = ? WHERE category_id = ?',
              [$name, $weight, $bounty, $id]);
            flash('success', 'Category updated.');
        }
        else {
            throw new RuntimeException('Unknown action.');
        }
    }
    catch (RuntimeException $ex) {
        flash('danger', $ex->getMessage());   // shows the error in the red box at the top of the page
    }

    // Redirect after saving, so reloading the page does not submit the form again.
    redirect('admin_categories.php');
}

// All categories, each with the number of issues that use it (shown so the admin sees the impact of a change).
$categories = q_all('SELECT c.category_id, c.category_name, c.weight, c.base_bounty,
                            (SELECT COUNT(*) FROM issue i WHERE i.category_id = c.category_id) AS issue_count
                     FROM category c
                     ORDER BY c.category_name');

$pageTitle = 'Manage categories';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 mb-0">Manage categories</h1>
  <a href="<?= e(url('admin.php')) ?>" class="btn btn-outline-secondary btn-sm">Back to admin panel</a>
</div>

<p class="text-muted small">
  <strong>Weight</strong> multiplies an issue's priority score in the Priority Queue.
  <strong>Base bounty</strong> is the starting number of points for fixing an issue of this type.
</p>

<!-- Add a new category -->
<div class="card cb-card mb-4">
  <div class="card-body">
    <h2 class="h6 mb-3">Add a category</h2>
    <form method="post" class="row g-2">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">   <!-- tells the page this form is for adding -->
      <div class="col-md-5"><input name="category_name" class="form-control" maxlength="80" placeholder="Category name" required></div>
      <div class="col-md-3"><input name="weight" class="form-control" type="number" step="0.01" min="0.01" max="99.99" placeholder="Weight, e.g. 1.50" required></div>
      <div class="col-md-2"><input name="base_bounty" class="form-control" type="number" step="1" min="0" placeholder="Base bounty" required></div>
      <div class="col-md-2"><button class="btn btn-warning w-100">Add</button></div>
    </form>
  </div>
</div>

<!-- Existing categories: each one is its own small form -->
<div class="list-group">
  <?php foreach ($categories as $c): ?>
    <div class="list-group-item">
      <!-- Edit form: saves the name, weight and base bounty of this one category -->
      <form method="post" class="row g-2 align-items-center">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="category_id" value="<?= (int)$c['category_id'] ?>">   <!-- which row to update -->
        <div class="col-md-5"><input name="category_name" class="form-control form-control-sm" maxlength="80" value="<?= e($c['category_name']) ?>" required></div>
        <div class="col-md-2"><input name="weight" class="form-control form-control-sm" type="number" step="0.01" min="0.01" max="99.99" value="<?= e($c['weight']) ?>" required></div>
        <div class="col-md-2"><input name="base_bounty" class="form-control form-control-sm" type="number" step="1" min="0" value="<?= (int)$c['base_bounty'] ?>" required></div>
        <div class="col-md-1 small text-muted text-center"><?= (int)$c['issue_count'] ?> issue(s)</div>
        <div class="col-md-2"><button class="btn btn-outline-warning btn-sm w-100">Save</button></div>
      </form>

      <?php if ((int)$c['issue_count'] === 0): ?>
        <!-- Only shown when no issue uses this category. confirm() asks "are you sure?" before sending. -->
        <form method="post" class="mt-2" onsubmit="return confirm('Delete this category? This cannot be undone.');">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="category_id" value="<?= (int)$c['category_id'] ?>">
          <button class="btn btn-outline-danger btn-sm">Delete</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>