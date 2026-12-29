<?php
// admin_areas.php (Admin panel, areas)
// Lists areas, adds a new one, edits name, zone and map centre, and deletes areas that nothing uses.

require_once __DIR__ . '/includes/auth.php';   // shared code: database, sessions, helpers

// The lock: only a signed-in Admin gets past this line (others are sent to login or see a 403).
$admin = require_role('Admin');

if (is_post()) {
    csrf_check();   // rejects forms that did not come from our own pages
    $action = $_POST['action'] ?? '';   // 'add', 'update' or 'delete', set by a hidden field in each form

    try {
        // ---------- DELETE ----------
        // Handled first, because the delete form sends no name or coordinates to validate.
        if ($action === 'delete') {
            $id = (int)($_POST['area_id'] ?? 0);   // which area to delete

            // QUERY 1: does this area exist?
            // "SELECT 1" returns the number 1 for every matching row, and we only care whether a row came back.
            // q_one() returns that row, or null when no area has this id.
            if (!q_one('SELECT 1 FROM area WHERE area_id = ?', [$id]))
                throw new RuntimeException('That area does not exist.');

            // QUERY 2: how many issues are reported in this area?
            // COUNT(*) counts the matching rows. q_val() gives back that single number, and (int) makes it a whole number.
            // The issue table points at area through the foreign key issue.area_id, so any issue blocks the delete.
            $issuesUsing = (int)q_val('SELECT COUNT(*) FROM issue WHERE area_id = ?', [$id]);

            // QUERY 3: how many users have this area as their home or working area?
            // user.area_id is a foreign key too: citizens store their home area there, and officials their work area.
            // `user` has backticks because "user" is a reserved word in MySQL.
            $usersUsing  = (int)q_val('SELECT COUNT(*) FROM `user` WHERE area_id = ?', [$id]);

            // If either count is above 0, the database would refuse the delete with a raw error.
            // Checking first lets us show a clear message instead.
            if ($issuesUsing > 0 || $usersUsing > 0)
                throw new RuntimeException('This area is used by ' . $issuesUsing . ' issue(s) and ' . $usersUsing . ' user(s), so it cannot be deleted.');

            // QUERY 4: delete the one area. The WHERE limits it to a single row, so no other area is touched.
            q('DELETE FROM area WHERE area_id = ?', [$id]);
            flash('success', 'Area deleted.');
            redirect('admin_areas.php');   // stops here, so the add/update checks below never run
        }

        // ---------- ADD and UPDATE: read and check the form ----------
        // Read the four form boxes. trim() removes spaces at the start and end.
        $name   = trim($_POST['area_name'] ?? '');
        $zone   = trim($_POST['city_zone'] ?? '');
        $latRaw = trim($_POST['center_latitude'] ?? '');
        $lngRaw = trim($_POST['center_longitude'] ?? '');

        // Name and zone: required, and at most 80 characters (the size of the database columns).
        if ($name === '' || mb_strlen($name) > 80) throw new RuntimeException('Enter an area name (max 80 characters).');
        if ($zone === '' || mb_strlen($zone) > 80) throw new RuntimeException('Enter a city zone (max 80 characters).');

        // Coordinates: must be numbers within the real range of the Earth.
        // Latitude runs from -90 to 90, longitude from -180 to 180.
        if (!is_numeric($latRaw) || (float)$latRaw < -90 || (float)$latRaw > 90)
            throw new RuntimeException('Latitude must be a number between -90 and 90.');
        if (!is_numeric($lngRaw) || (float)$lngRaw < -180 || (float)$lngRaw > 180)
            throw new RuntimeException('Longitude must be a number between -180 and 180.');
        $lat = round((float)$latRaw, 6);   // the columns are DECIMAL(9,6): six places after the point
        $lng = round((float)$lngRaw, 6);

        if ($action === 'add') {
            // QUERY 5: is this name already taken?
            // area_name is UNIQUE in the database, so a repeat would crash with a raw error.
            // This check finds a row with the same name first, so we can show a friendly message.
            if (q_one('SELECT 1 FROM area WHERE area_name = ?', [$name]))
                throw new RuntimeException('An area with that name already exists.');

            // QUERY 6: insert a new row. The four ? marks are filled in safely, in order, from the list on the next line,
            // so nothing typed in the form can change the meaning of the query.
            // area_id is not listed because the database numbers it automatically (AUTO_INCREMENT).
            q('INSERT INTO area (area_name, city_zone, center_latitude, center_longitude) VALUES (?, ?, ?, ?)',
              [$name, $zone, $lat, $lng]);
            flash('success', 'Area added.');
        }
        elseif ($action === 'update') {
            $id = (int)($_POST['area_id'] ?? 0);   // which row is being edited

            // QUERY 7: does the area being edited still exist? (Someone could have deleted it in another tab.)
            if (!q_one('SELECT 1 FROM area WHERE area_id = ?', [$id]))
                throw new RuntimeException('That area does not exist.');

            // QUERY 8: is the new name used by a DIFFERENT area?
            // "area_id <> ?" means "area_id is not equal to". It skips the row being edited, so saving an area
            // without changing its name does not count as a duplicate of itself.
            if (q_one('SELECT 1 FROM area WHERE area_name = ? AND area_id <> ?', [$name, $id]))
                throw new RuntimeException('Another area already uses that name.');

            // QUERY 9: change the four values of ONE area. The WHERE area_id = ? at the end is essential:
            // without it, every area in the table would be overwritten.
            q('UPDATE area SET area_name = ?, city_zone = ?, center_latitude = ?, center_longitude = ? WHERE area_id = ?',
              [$name, $zone, $lat, $lng, $id]);
            flash('success', 'Area updated.');
        }
        else {
            throw new RuntimeException('Unknown action.');
        }
    }
    catch (RuntimeException $ex) {
        flash('danger', $ex->getMessage());   // shows the error in the red box at the top of the page
    }

    // Redirect after saving, so reloading the page does not submit the form again.
    redirect('admin_areas.php');
}

// ---------- LIST ----------
// QUERY 10: every area, plus two counts for each one.
// The two (SELECT COUNT(*) ...) parts are "subqueries": small queries that run once for every area row.
//   - issue_count: how many issues have issue.area_id equal to this area's area_id
//   - user_count:  how many users have user.area_id equal to this area's area_id
// "a" and "i" and "u" are short nicknames (aliases) for the tables, to keep the query short.
// ORDER BY a.area_name sorts the list alphabetically.
$areas = q_all('SELECT a.area_id, a.area_name, a.city_zone, a.center_latitude, a.center_longitude,
                       (SELECT COUNT(*) FROM issue i WHERE i.area_id = a.area_id)  AS issue_count,
                       (SELECT COUNT(*) FROM `user` u WHERE u.area_id = a.area_id) AS user_count
                FROM area a
                ORDER BY a.area_name');

$pageTitle = 'Manage areas';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 mb-0">Manage areas</h1>
  <a href="<?= e(url('admin.php')) ?>" class="btn btn-outline-secondary btn-sm">Back to admin panel</a>
</div>

<p class="text-muted small">
  The <strong>map centre</strong> is where the report form's map opens for this area. A reported pin must be within
  10 km of it, so use the real centre of the neighbourhood.
</p>

<!-- Add a new area -->
<div class="card cb-card mb-4">
  <div class="card-body">
    <h2 class="h6 mb-3">Add an area</h2>
    <form method="post" class="row g-2">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">   <!-- tells the page this form is for adding -->
      <div class="col-md-3"><input name="area_name" class="form-control" maxlength="80" placeholder="Area name" required></div>
      <div class="col-md-3"><input name="city_zone" class="form-control" maxlength="80" placeholder="City zone, e.g. North" required></div>
      <div class="col-md-2"><input name="center_latitude" class="form-control" type="number" step="0.000001" min="-90" max="90" placeholder="Latitude" required></div>
      <div class="col-md-2"><input name="center_longitude" class="form-control" type="number" step="0.000001" min="-180" max="180" placeholder="Longitude" required></div>
      <div class="col-md-2"><button class="btn btn-warning w-100">Add</button></div>
    </form>
  </div>
</div>

<!-- Existing areas: each one is its own small form -->
<div class="list-group">
  <?php foreach ($areas as $a): ?>
    <div class="list-group-item">
      <!-- Edit form: saves the name, zone and map centre of this one area -->
      <form method="post" class="row g-2 align-items-center">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="area_id" value="<?= (int)$a['area_id'] ?>">   <!-- which row to update -->
        <div class="col-md-3"><input name="area_name" class="form-control form-control-sm" maxlength="80" value="<?= e($a['area_name']) ?>" required></div>
        <div class="col-md-2"><input name="city_zone" class="form-control form-control-sm" maxlength="80" value="<?= e($a['city_zone']) ?>" required></div>
        <div class="col-md-2"><input name="center_latitude" class="form-control form-control-sm" type="number" step="0.000001" min="-90" max="90" value="<?= e($a['center_latitude']) ?>" required></div>
        <div class="col-md-2"><input name="center_longitude" class="form-control form-control-sm" type="number" step="0.000001" min="-180" max="180" value="<?= e($a['center_longitude']) ?>" required></div>
        <div class="col-md-1 small text-muted text-center"><?= (int)$a['issue_count'] ?> issue(s)<br><?= (int)$a['user_count'] ?> user(s)</div>
        <div class="col-md-2"><button class="btn btn-outline-warning btn-sm w-100">Save</button></div>
      </form>

      <?php if ((int)$a['issue_count'] === 0 && (int)$a['user_count'] === 0): ?>
        <!-- Only shown when no issue and no user uses this area. confirm() asks "are you sure?" before sending. -->
        <form method="post" class="mt-2" onsubmit="return confirm('Delete this area? This cannot be undone.');">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="area_id" value="<?= (int)$a['area_id'] ?>">
          <button class="btn btn-outline-danger btn-sm">Delete</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>