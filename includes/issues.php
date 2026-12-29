<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/points.php';

const ISSUE_STATUSES = ['Open', 'Acknowledged', 'In Progress', 'Fixed (Pending Proof)', 'Verified Fixed', 'Reopened', 'Removed'];

//Start of Step 6
//Updating i needed  here while adding the map

function find_duplicate(int $categoryId, int $areaId, string $landmark): ?array
{
    $row = q_one("SELECT issue_id, duplicate_of_issue_id FROM issue
                  WHERE category_id = ? AND area_id = ? AND LOWER(trim(landmark)) = LOWER(trim(?))
                    AND status NOT IN ('Verified Fixed','Removed')
                  ORDER BY issue_id LIMIT 1", [$categoryId, $areaId, $landmark]);
    if (!$row) return null;

    $rootId = $row['duplicate_of_issue_id'] ?: $row['issue_id'];   
    return q_one('SELECT issue_id, title FROM issue WHERE issue_id = ?', [$rootId]);
}

//Still Have to Understand This Part
function create_issue_core(int $reporterId, array $d, array $photoPaths, ?int $duplicateOf = null): int {
    $db = pdo();
    $db->beginTransaction();    

    try{
        q('INSERT INTO issue (title, description, landmark, latitude, longitude, status, created_at, duplicate_of_issue_id, reporter_user_id, area_id, category_id) VALUES (?,?,?,?,?,?,NOW(),?,?,?,?)', [$d['title'], $d['description'], $d['landmark'], $d['latitude'], $d['longitude'], 'Open', $duplicateOf, $reporterId, $d['area_id'], $d['category_id']]);
        
        $id = (int)$db->lastInsertId();
        foreach ($photoPaths as $p) q('INSERT INTO issue_photo (file_path, uploaded_at, issue_id) VALUES (?,NOW(),?)', [$p, $id]);
        q('INSERT INTO status_history (old_status, new_status, note, changed_at, changed_by_user_id, issue_id) VALUES (NULL,?,?,NOW(),?,?)',
          ['Open', $duplicateOf ? 'Issue reported (duplicate of #' . $duplicateOf . ')' : 'Issue reported', $reporterId, $id]);
        $db->commit();
        return $id;
    } 
    catch (Throwable $t){
        if ($db->inTransaction()) $db->rollBack();
        throw $t;
    }
}
//End of Confusion

function validate_issue_input(array $in): array {
    $d = [
        'title'       => trim($in['title'] ?? ''),
        'description' => trim($in['description'] ?? ''),
        'landmark'    => trim($in['landmark'] ?? ''),
        'category_id' => (int)($in['category_id'] ?? 0),
        'area_id'     => (int)($in['area_id'] ?? 0),
        'latitude'    => $in['latitude'] ?? '',
        'longitude'   => $in['longitude'] ?? '',
    ];

    if ($d['title'] === '' || mb_strlen($d['title']) > 150) throw new RuntimeException('Please enter a short title (max 150 characters).');
    if ($d['description'] === '') throw new RuntimeException('Please describe the problem.');
    if ($d['landmark'] === '') throw new RuntimeException('Please enter a nearby landmark.');
    if (!$d['category_id'] || !q_one('SELECT 1 FROM category WHERE category_id = ?', [$d['category_id']])) throw new RuntimeException('Please choose a category.');
    
    $area = $d['area_id'] ? q_one('SELECT * FROM area WHERE area_id = ?', [$d['area_id']]) : null;
    if (!$area) throw new RuntimeException('Please choose an area.');

        $hasPin = $d['latitude'] !== '' && $d['longitude'] !== ''
           && is_numeric($d['latitude']) && is_numeric($d['longitude']);

    if (!$hasPin) {                       
        $d['latitude']  = $area['center_latitude'];
        $d['longitude'] = $area['center_longitude'];
    }

    $d['latitude']  = round((float)$d['latitude'], 6);
    $d['longitude'] = round((float)$d['longitude'], 6);

    if (abs($d['latitude']) > 90 || abs($d['longitude']) > 180) throw new RuntimeException('Invalid map position.');

    // A pin must be near the chosen area (stops fake far-away positions)
    $maxPinDistanceM = 10000;
    if ($hasPin && distance_m($d['latitude'], $d['longitude'],
                              (float)$area['center_latitude'], (float)$area['center_longitude']) > $maxPinDistanceM) {
        throw new RuntimeException('The pin is too far from the area you chose. Move it or change the area.');
    }
    return $d;
}

//sayeeb
const STATUS_MOVES = [
    'Open'                  => ['Acknowledged'],
    'Acknowledged'          => ['In Progress'],
    'In Progress'           => ['Fixed (Pending Proof)'],
    'Fixed (Pending Proof)' => ['Verified Fixed', 'Reopened'],
    'Verified Fixed'        => ['Reopened'],
    'Reopened'              => ['Acknowledged'],
];

// Statuses a staff member may set by hand. Verified Fixed and Reopened come from Feature 4.
const STAFF_CAN_SET = ['Acknowledged', 'In Progress', 'Fixed (Pending Proof)'];

function next_staff_statuses(string $current): array
{
    return array_values(array_intersect(STATUS_MOVES[$current] ?? [], STAFF_CAN_SET));
}

// CHANGE 1 (new code): the backward moves an official may make.
// WHY: STATUS_MOVES only describes forward moves, so "going back" was impossible. This list is the back-move version.
// Each status maps to the ONE status just before it. Verified Fixed, Reopened and Removed are left out on purpose:
// they come from the fix-proof feature or the admin, never by hand.
const STATUS_BACK = [
    'Acknowledged'          => ['Open'],
    'In Progress'           => ['Acknowledged'],
    'Fixed (Pending Proof)' => ['In Progress'],
];

// Returns the backward moves allowed from the current status (an empty list when there are none).
// Works like next_staff_statuses(), and official.php uses it to build the dropdown.
function prev_staff_statuses(string $current): array
{
    return STATUS_BACK[$current] ?? [];   // "?? []" means: a status that is not in the list above has no back move
}

function change_status(int $issueId, string $new, array $user, string $note): void
{
    if (!in_array($user['role'], ['Official', 'Admin'], true) || $user['status'] !== 'Active')
        throw new RuntimeException('You cannot change the status.');
    $note = trim($note);
    if (mb_strlen($note) > 255) throw new RuntimeException('Note is too long (max 255).');

    $issue = q_one('SELECT status, duplicate_of_issue_id FROM issue WHERE issue_id = ?', [$issueId]);
    if (!$issue) throw new RuntimeException('That issue does not exist.');
    if ($issue['duplicate_of_issue_id']) throw new RuntimeException('Update the original issue instead.');

        $old = $issue['status'];

    // CHANGE 2 (replaces the old "forward moves only" check).
    // WHY: the old check refused every move that was not one step forward. Now a move is accepted when it is
    // one step forward OR one step back, and we remember which one, because the points code below needs to know.
    $isForward = in_array($new, next_staff_statuses($old), true);
    $isBack    = in_array($new, prev_staff_statuses($old), true);
    if (!$isForward && !$isBack)
        throw new RuntimeException('That status change is not allowed.');

    // Going back needs a written reason, because status_history can never be edited or deleted afterwards.
    // $note was already trimmed near the top of this function, so '' means "nothing was written".
    if ($isBack && $note === '')
        throw new RuntimeException('Please write a note explaining why you are moving the issue back.');

    $db = pdo();
    $db->beginTransaction();
    try {
        $st = q('UPDATE issue SET status = ? WHERE issue_id = ? AND status = ?', [$new, $issueId, $old]);
        if ($st->rowCount() !== 1) throw new RuntimeException('Status was already changed. Refresh the page.');
        q('INSERT INTO status_history (old_status, new_status, note, changed_at, changed_by_user_id, issue_id) VALUES (?,?,?,NOW(),?,?)',
          [$old, $new, $note ?: null, $user['user_id'], $issueId]);
        // CHANGE 3 (replaces the old "if ($new === 'Acknowledged')" block, feature 5).
        // WHY: the old code only ever awarded points. Now the report points follow the status:
        // they are awarded when the issue is acknowledged, put on hold when it goes back to Open,
        // and released again when it is acknowledged a second time.

        // Part A: a FORWARD move to Acknowledged awards the report points.
        // "&& $isForward" matters: moving back from In Progress to Acknowledged must not touch points.
        if ($new === 'Acknowledged' && $isForward) {
            $reporterId = (int)q_val('SELECT reporter_user_id FROM issue WHERE issue_id = ?', [$issueId]);

            // Adds the +5 row. If the row already exists (a repeat), award_points() does nothing.
            award_points($reporterId, $issueId, REPORT_POINTS, 'Report');

            // If an earlier move back put these points on hold, release them by setting the row back to Awarded.
            // The WHERE limits it to this reporter, this issue, the 'Report' reason, and rows that are on hold.
            q("UPDATE point_transaction SET status = 'Awarded'
               WHERE user_id = ? AND issue_id = ? AND reason = 'Report' AND status = 'Held'",
              [$reporterId, $issueId]);
        }

        // Part B: moving back from Acknowledged to Open means the report is no longer acknowledged,
        // so its points go on hold. user_points() only adds up 'Awarded' rows, so the total drops by 5.
        // The row is kept (not deleted), so My Points still shows it as "5 held".
        if ($old === 'Acknowledged' && $new === 'Open') {
            $reporterId = (int)q_val('SELECT reporter_user_id FROM issue WHERE issue_id = ?', [$issueId]);
            q("UPDATE point_transaction SET status = 'Held'
               WHERE user_id = ? AND issue_id = ? AND reason = 'Report' AND status = 'Awarded'",
              [$reporterId, $issueId]);
        }
        $db->commit();
    } catch (Throwable $t) {
        if ($db->inTransaction()) $db->rollBack();
        throw $t;
    }
}

//sayeeb

// ---------- Admin moderation (step 13) ----------

// Removes an abusive issue: status becomes 'Removed' and a history row records who did it and why.
function remove_issue(int $issueId, array $admin, string $reason): void
{
    // The page already requires an Admin, but the function checks too, so it is safe if another page ever calls it.
    if ($admin['role'] !== 'Admin' || $admin['status'] !== 'Active')
        throw new RuntimeException('You cannot remove issues.');

    $reason = trim($reason);
    if ($reason === '') throw new RuntimeException('Please write a reason for removing this issue.');
    // status_history.note holds 255 characters, and the prefix below uses 18, so the reason may use up to 200.
    if (mb_strlen($reason) > 200) throw new RuntimeException('The reason is too long (max 200 characters).');

    // QUERY 1: read the issue's current status, which becomes old_status in the history row.
    $issue = q_one('SELECT status FROM issue WHERE issue_id = ?', [$issueId]);
    if (!$issue) throw new RuntimeException('That issue does not exist.');
    if ($issue['status'] === 'Removed') throw new RuntimeException('This issue is already removed.');
    $old = $issue['status'];

    $db = pdo();
    $db->beginTransaction();   // from here, nothing is saved for good until commit()
    try {
        // QUERY 2: set the issue to Removed and stamp the closing time.
        // "AND status = ?" makes sure the status is still what we read in QUERY 1.
        // If another person changed it in between, no row matches and rowCount() is 0.
        $st = q("UPDATE issue SET status = 'Removed', closed_at = NOW() WHERE issue_id = ? AND status = ?", [$issueId, $old]);
        if ($st->rowCount() !== 1) throw new RuntimeException('The issue was changed by someone else. Refresh the page and try again.');

        // QUERY 3: add the history row (this is what followers see as a notification).
        // old_status is the status before, new_status is 'Removed', and changed_by_user_id is this admin.
        q('INSERT INTO status_history (old_status, new_status, note, changed_at, changed_by_user_id, issue_id) VALUES (?,?,?,NOW(),?,?)',
          [$old, 'Removed', 'Removed by admin: ' . $reason, $admin['user_id'], $issueId]);

        $db->commit();   // both writes are saved together
    } catch (Throwable $t) {
        if ($db->inTransaction()) $db->rollBack();   // undo the first write if the second one failed
        throw $t;
    }
}

// Deletes one abusive photo: the database row first, then the file in uploads/.
function delete_issue_photo(int $photoId, array $admin): void
{
    if ($admin['role'] !== 'Admin' || $admin['status'] !== 'Active')
        throw new RuntimeException('You cannot delete photos.');

    // QUERY 4: find the photo, so we know its file and which issue it belongs to.
    $photo = q_one('SELECT photo_id, file_path, issue_id FROM issue_photo WHERE photo_id = ?', [$photoId]);
    if (!$photo) throw new RuntimeException('That photo does not exist.');

    // QUERY 5: how many photos does this issue have? Every report needs at least one,
    // so the last photo cannot be deleted. The admin should remove the whole issue instead.
    $count = (int)q_val('SELECT COUNT(*) FROM issue_photo WHERE issue_id = ?', [$photo['issue_id']]);
    if ($count <= 1) throw new RuntimeException('This is the only photo of the issue. Remove the issue instead.');

    // QUERY 6: delete the row. The database goes first on purpose: if deleting the file failed afterwards,
    // we would only have a harmless unused file. The other order could leave a row pointing at a missing image.
    q('DELETE FROM issue_photo WHERE photo_id = ?', [$photoId]);

    // Deletes the file from uploads/. This existing helper refuses any path outside uploads/.
    delete_upload($photo['file_path']);
}
?>