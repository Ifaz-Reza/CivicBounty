<?php
// admin_officials.php (Admin panel, create official accounts)
// An Admin creates an Official account here. Officials cannot register themselves,
// because register_citizen() refuses staff emails.

require_once __DIR__ . '/includes/auth.php';   // shared code: database, sessions, helpers, is_staff_email()

// The lock: only a signed-in Admin gets past this line (others are sent to login or see a 403).
$admin = require_role('Admin');

if (is_post()) {
    csrf_check();   // rejects forms that did not come from our own pages

    try {
        // Read the form boxes. trim() removes spaces at the start and end.
        // The email is lower-cased, because login compares it in lower case.
        // The password is NOT trimmed, because spaces can be a real part of a password.
        $name       = trim($_POST['name'] ?? '');
        $email      = strtolower(trim($_POST['email'] ?? ''));
        $department = trim($_POST['department'] ?? '');
        $areaId     = (int)($_POST['area_id'] ?? 0);
        $password   = $_POST['password'] ?? '';
        $password2  = $_POST['password2'] ?? '';

        // Name: required, at most 100 characters (the size of the database column).
        if ($name === '' || mb_strlen($name) > 100) throw new RuntimeException('Enter a name (max 100 characters).');

        // Email: must look like an email, fit the column, and end with @civicbounty.gov.
        // is_staff_email() is the same function login.php uses, so the two rules can never disagree.
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150)
            throw new RuntimeException('Enter a valid email address.');
        if (!is_staff_email($email))
            throw new RuntimeException('An official email must end with @civicbounty.gov, or the account could not sign in.');

        if (mb_strlen($department) > 100) throw new RuntimeException('Department is too long (max 100 characters).');

        // Password: the same minimum as the citizen sign-up page, typed twice.
        if (strlen($password) < 6) throw new RuntimeException('Password must be at least 6 characters.');
        if ($password !== $password2) throw new RuntimeException('Passwords do not match.');

        // QUERY 1: does the chosen area exist? "SELECT 1" returns a row when it does, and null when it does not.
        if (!q_one('SELECT 1 FROM area WHERE area_id = ?', [$areaId]))
            throw new RuntimeException('Please choose the official\'s area.');

        // QUERY 2: is the email already used by any account? email is UNIQUE in the database,
        // so a repeat would crash with a raw error. This check shows a friendly message instead.
        if (q_one('SELECT 1 FROM `user` WHERE email = ?', [$email]))
            throw new RuntimeException('That email is already registered.');

        // QUERY 3: create the account.
        // - password_hash() scrambles the password, so the real one is never stored.
        // - The role is the fixed text 'Official', never taken from the form, so the form cannot create an Admin.
        // - CURDATE() fills joined_date with today's date, and the status starts as 'Active'.
        // - An empty department is stored as NULL (empty) instead of an empty text.
        q("INSERT INTO `user` (name, email, password_hash, role, department, joined_date, status, area_id)
           VALUES (?, ?, ?, 'Official', ?, CURDATE(), 'Active', ?)",
          [$name, $email, password_hash($password, PASSWORD_DEFAULT), $department === '' ? null : $department, $areaId]);

        flash('success', 'Official account created for ' . $name . '.');
        redirect('admin_officials.php');   // after a success, reload the page so a refresh cannot submit the form twice
    }
    catch (RuntimeException $ex) {
        // No redirect on an error: the page below is drawn again with the boxes still filled in from $_POST.
        flash('danger', $ex->getMessage());
    }
}

// QUERY 4: all current officials with their area name.
// LEFT JOIN keeps an official even if their area is empty, which a plain JOIN would hide.
$officials = q_all("SELECT u.user_id, u.name, u.email, u.department, u.status, u.joined_date, a.area_name
                    FROM `user` u
                    LEFT JOIN area a ON a.area_id = u.area_id
                    WHERE u.role = 'Official'
                    ORDER BY u.name");

// QUERY 5: the areas for the dropdown.
$areas = q_all('SELECT area_id, area_name FROM area ORDER BY area_name');

$pageTitle = 'Create official';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 mb-0">Official accounts</h1>
  <a href="<?= e(url('admin.php')) ?>" class="btn btn-outline-secondary btn-sm">Back to admin panel</a>
</div>

<p class="text-muted small">
  Officials cannot register themselves. Create the account here, then give the official their email and password.
  They sign in with <strong>Official / Admin</strong> selected, and see only the issues of their area.
</p>

<!-- Create form. value="..." refills a box after an error, so nothing has to be typed again. -->
<div class="card cb-card mb-4">
  <div class="card-body">
    <h2 class="h6 mb-3">Create an official</h2>
    <form method="post" class="row g-2">
      <?= csrf_field() ?>
      <div class="col-md-4"><input name="name" class="form-control" maxlength="100" placeholder="Full name" value="<?= e($_POST['name'] ?? '') ?>" required></div>
      <div class="col-md-4"><input name="email" type="email" class="form-control" maxlength="150" placeholder="name@civicbounty.gov" value="<?= e($_POST['email'] ?? '') ?>" required></div>
      <div class="col-md-4"><input name="department" class="form-control" maxlength="100" placeholder="Department, e.g. Roads (optional)" value="<?= e($_POST['department'] ?? '') ?>"></div>
      <div class="col-md-4"><select name="area_id" class="form-select" required>
        <option value="">Area...</option>
        <?php foreach ($areas as $a): ?>
          <option value="<?= (int)$a['area_id'] ?>" <?= ((int)($_POST['area_id'] ?? 0)) === (int)$a['area_id'] ? 'selected' : '' ?>><?= e($a['area_name']) ?></option>
        <?php endforeach; ?>
      </select></div>
      <!-- The password boxes are never refilled after an error, so the password is not sent back to the browser. -->
      <div class="col-md-4"><input name="password" type="password" class="form-control" minlength="6" placeholder="Password (min 6)" required></div>
      <div class="col-md-4"><input name="password2" type="password" class="form-control" minlength="6" placeholder="Repeat password" required></div>
      <div class="col-12"><button class="btn btn-warning">Create official</button></div>
    </form>
  </div>
</div>

<!-- Existing officials -->
<?php if (!$officials): ?>
  <div class="alert alert-info">No official accounts yet.</div>
<?php else: ?>
  <div class="table-responsive">
    <table class="table table-hover align-middle">
      <tr><th>Name</th><th>Email</th><th>Department</th><th>Area</th><th>Joined</th><th>Status</th></tr>
      <?php foreach ($officials as $o): ?>
        <tr>
          <td><?= e($o['name']) ?></td>
          <td class="small"><?= e($o['email']) ?></td>
          <td class="small"><?= e($o['department'] ?? '—') ?></td>
          <td class="small"><?= e($o['area_name'] ?? '—') ?></td>
          <td class="small text-muted"><?= e($o['joined_date']) ?></td>
          <td><span class="badge bg-<?= $o['status'] === 'Active' ? 'success' : 'danger' ?>"><?= e($o['status']) ?></span></td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>