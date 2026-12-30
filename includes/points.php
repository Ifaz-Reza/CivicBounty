<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/badges.php';

const REPORT_POINTS = 5;
const CONFIRM_POINTS = 3;

// 1. Calculate: base + severity (max 5) + 1 per 3 days open (max 5)
function issue_bounty(int $issueId): int
{
    $row = q_one('SELECT c.base_bounty,
                    DATEDIFF(COALESCE(i.closed_at, NOW()), i.created_at) AS days_open,
                    (SELECT COALESCE(AVG(severity_score), 0) FROM votes_on v WHERE v.issue_id = i.issue_id) AS severity
                  FROM issue i
                  JOIN category c ON c.category_id = i.category_id
                  WHERE i.issue_id = ?', [$issueId]);
    if (!$row) return 0;

    return (int)($row['base_bounty'] + round($row['severity']) + min(intdiv((int)$row['days_open'], 3), 5));
}

// 2. Award: adds one row, and a repeat does nothing
function award_points(int $userId, int $issueId, int $points, string $reason): void
{
    q('INSERT INTO point_transaction (points, reason, user_id, issue_id) VALUES (?,?,?,?)
       ON DUPLICATE KEY UPDATE txn_id = txn_id', [$points, $reason, $userId, $issueId]);
}

// 3. Pay: called by feature 4 when an issue becomes Verified Fixed
function pay_verified_fix(int $issueId, int $submitterId, array $confirmerIds): void
{
    $db = pdo();
    $ownTransaction = !$db->inTransaction();
    if ($ownTransaction) $db->beginTransaction();

    try {
        q('SELECT issue_id FROM issue WHERE issue_id = ? FOR UPDATE', [$issueId]);
        $paid = q_one("SELECT txn_id FROM point_transaction WHERE issue_id = ? AND reason = 'Verified Fix' FOR UPDATE", [$issueId]);

        if (!$paid) {
            award_points($submitterId, $issueId, issue_bounty($issueId), 'Verified Fix');
            foreach ($confirmerIds as $id) {
                if ((int)$id !== $submitterId) award_points((int)$id, $issueId, CONFIRM_POINTS, 'Confirmation');
                
            }
            check_badges($submitterId);            
        }
        if ($ownTransaction) $db->commit();
    } catch (Throwable $t) {
        if ($ownTransaction && $db->inTransaction()) $db->rollBack();
        throw $t;
    }
}

// 4. Total: Held points do not count
function user_points(int $userId): int
{
    return (int)q_val("SELECT COALESCE(SUM(points), 0) FROM point_transaction
                       WHERE user_id = ? AND status = 'Awarded'", [$userId]);
}