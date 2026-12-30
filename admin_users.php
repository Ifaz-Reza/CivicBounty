<?php
// admin_users.php (Admin panel, users)
// Lists users with filters and search, and lets an Admin suspend or reactivate a Citizen.

require_once __DIR__ . '/includes/auth.php';   // shared code: database, sessions, helpers

// The lock: only a signed-in Admin gets past this line (others are sent to login or see a 403).
$admin = require_role('Admin');

if (is_post()) {
    csrf_check();   // rejects forms that did not come from our own pages
    $action = $_POST['action'] ?? '';        // 'suspend' or 'reactivate', set by a hidden field in each form
    $id     = (int)($_POST['user_id'] ?? 0); // which user the button belongs to

    try {
        // QUERY 1: load the user being changed (only the columns we need).
        // q_one() returns that one row, or null when no user has this id.
        $target = q_one('SELECT user_id, name, role, status FROM `user` WHERE user_id = ?', [$id]);
        if (!$target) throw new RuntimeException('That user does not exist.');

        // Only Citizens can be suspended. This also stops an admin from locking out
        // an official, another admin, or themselves.
        // CHANGE: officials can now be suspended too. Admins are still excluded, so an admin can never be locked out.
        if (!in_array($target['role'], ['Citizen', 'Official'], true))
            throw new RuntimeException('Only citizen and official accounts can be suspended or reactivated.');

        if ($action === 'suspend') {
            // QUERY 2: set this one citizen to Suspended.
            // The WHERE has three conditions: the right user, still a Citizen, and currently Active.
            // Without the WHERE, every user in the table would be suspended.
            q("UPDATE `user` SET status = 'Suspended' WHERE user_id = ? AND role IN ('Citizen', 'Official') AND status = 'Active'", [$id]);
            flash('success', $target['name'] . ' is now suspended.');
        }
        elseif ($action === 'reactivate') {
            // QUERY 3: the reverse. Set this one citizen back to Active.
            q("UPDATE `user` SET status = 'Active' WHERE user_id = ? AND role IN ('Citizen', 'Official') AND status = 'Suspended'", [$id]);
            flash('success', $target['name'] . ' is active again.');
        }
        else {
            throw new RuntimeException('Unknown action.');
        }
    }
    catch (RuntimeException $ex) {
        flash('danger', $ex->getMessage());   // shows the error in the red box at the top of the page
    }

    // Redirect after saving, so reloading the page does not submit the form again.
    redirect('admin_users.php');
}

// ---------- FILTERS (from the address bar) ----------
$role   = $_GET['role'] ?? '';     // '' means all roles
$status = $_GET['status'] ?? '';   // '' means all statuses
$search = trim($_GET['q'] ?? '');  // text typed in the search box

// Only accept values we know. Anything else is ignored, so nothing odd can reach the query.
if (!in_array($role, ['Citizen', 'Official', 'Admin'], true))  $role = '';
if (!in_array($status, ['Active', 'Suspended'], true))         $status = '';

// Build the WHERE part step by step. "1=1" is always true, so every extra condition can start with AND.
$where  = '1=1';
$params = [];
if ($role !== '')   { $where .= ' AND u.role = ?';   $params[] = $role; }
if ($status !== '') { $where .= ' AND u.status = ?'; $params[] = $status; }
if ($search !== '') {
    // LIKE '%text%' matches the text anywhere in the name or the email.
    $where .= ' AND (u.name LIKE ? OR u.email LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

// QUERY 4: the list of users.
// LEFT JOIN area keeps users who have no area (admins), which a normal JOIN would hide.
// The (SELECT COUNT(*) ...) subquery counts, for each user, how many issues they reported.
// ORDER BY puts Admins first, then Officials, then Citizens (FIELD gives each role a position),
// and sorts by name inside each role. LIMIT 200 keeps the page short if there are many users.
$users = q_all("SELECT u.user_id, u.name, u.email, u.role, u.status, u.joined_date, a.area_name,
                       (SELECT COUNT(*) FROM issue i WHERE i.reporter_user_id = u.user_id) AS report_count
                FROM `user` u
                LEFT JOIN area a ON a.area_id = u.area_id
                WHERE $where
                ORDER BY FIELD(u.role, 'Admin', 'Official', 'Citizen'), u.name
                LIMIT 200", $params);

$pageTitle = 'Manage users';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 mb-0">Manage users</h1>
  <a href="<?= e(url('admin.php')) ?>" class="btn btn-outline-secondary btn-sm">Back to admin panel</a>
</div>

<p class="text-muted small">
  A suspended citizen can still sign in and browse, but cannot report, vote or follow issues.
  Only citizen accounts can be suspended.
</p>

<!-- Filter and search form. It uses GET, so the choices appear in the address bar. -->
<form method="get" class="row g-2 mb-3">
  <div class="col-md-3"><select name="role" class="form-select">
    <option value="">All roles</option>
    <?php foreach (['Citizen', 'Official', 'Admin'] as $r): ?>
      <option value="<?= e($r) ?>" <?= $role === $r ? 'selected' : '' ?>><?= e($r) ?></option>
    <?php endforeach; ?>
  </select></div>
  <div class="col-md-3"><select name="status" class="form-select">
    <option value="">All statuses</option>
    <?php foreach (['Active', 'Suspended'] as $s): ?>
      <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e($s) ?></option>
    <?php endforeach; ?>
  </select></div>
  <div class="col-md-3"><input name="q" class="form-control" placeholder="Search name or email" value="<?= e($search) ?>"></div>
  <div class="col-md-3"><button class="btn btn-warning">Filter</button>
    <a href="<?= e(url('admin_users.php')) ?>" class="btn btn-outline-secondary">Reset</a></div>
</form>

<?php if (!$users): ?>
  <div class="alert alert-info">No users match these filters.</div>
<?php else: ?>
  <div class="table-responsive">
    <table class="table table-hover align-middle">
      <tr><th>Name</th><th>Email</th><th>Role</th><th>Area</th><th>Joined</th><th>Reports</th><th>Status</th><th></th></tr>
      <?php foreach ($users as $u): ?>
        <tr>
          <td><?= e($u['name']) ?></td>
          <td class="small"><?= e($u['email']) ?></td>
          <td><?= e($u['role']) ?></td>
          <td class="small"><?= e($u['area_name'] ?? '—') ?></td>
          <td class="small text-muted"><?= e($u['joined_date']) ?></td>
          <td><?= (int)$u['report_count'] ?></td>
          <td>
            <?php if ($u['status'] === 'Suspended'): ?>
              <span class="badge bg-danger">Suspended</span>
            <?php else: ?>
              <span class="badge bg-success">Active</span>
            <?php endif; ?>
          </td>
            <td class="text-center">
            <?php if (in_array($u['role'], ['Citizen', 'Official'], true)): ?>   <!-- CHANGE: officials get a button too; admin rows still show a dash -->
              <!-- One small form per citizen. The button does the opposite of the current status. -->
              <form method="post" class="d-inline"
                    onsubmit="return confirm('<?= $u['status'] === 'Active' ? 'Suspend' : 'Reactivate' ?> this account?');">
                <?= csrf_field() ?>
                <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">   <!-- which user -->
                <?php if ($u['status'] === 'Active'): ?>
                  <input type="hidden" name="action" value="suspend">
                  <button class="btn btn-outline-danger btn-sm">Suspend</button>
                <?php else: ?>
                  <input type="hidden" name="action" value="reactivate">
                  <button class="btn btn-outline-success btn-sm">Reactivate</button>
                <?php endif; ?>
              </form>
            <?php else: ?>
              <span class="d-block text-center small text-muted">—</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>