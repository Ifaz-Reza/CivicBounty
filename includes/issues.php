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
    if (!in_array($new, next_staff_statuses($old), true))
        throw new RuntimeException('That status change is not allowed.');

    $db = pdo();
    $db->beginTransaction();
    try {
        $st = q('UPDATE issue SET status = ? WHERE issue_id = ? AND status = ?', [$new, $issueId, $old]);
        if ($st->rowCount() !== 1) throw new RuntimeException('Status was already changed. Refresh the page.');
        q('INSERT INTO status_history (old_status, new_status, note, changed_at, changed_by_user_id, issue_id) VALUES (?,?,?,NOW(),?,?)',
          [$old, $new, $note ?: null, $user['user_id'], $issueId]);
        if ($new === 'Acknowledged') { // for feature 5
            $reporterId = (int)q_val('SELECT reporter_user_id FROM issue WHERE issue_id = ?', [$issueId]);
            award_points($reporterId, $issueId, REPORT_POINTS, 'Report');
        } // feature 5 
        $db->commit();
    } catch (Throwable $t) {
        if ($db->inTransaction()) $db->rollBack();
        throw $t;
    }
}

//sayeeb
?>