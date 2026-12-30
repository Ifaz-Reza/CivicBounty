<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/points.php';

const PROOFS_NEEDED = 2;                         
const STATUS_PENDING_PROOF = 'Fixed (Pending Proof)';


// Every proof ever uploaded for an issue, newest first, with its vote counts.
function issue_proofs(int $issueId): array
{
    return q_all("SELECT p.*, u.name AS submitter_name,
                    (SELECT COUNT(*) FROM proof_review r WHERE r.proof_id = p.proof_id AND r.verdict = 'Confirm') AS confirms,
                    (SELECT COUNT(*) FROM proof_review r WHERE r.proof_id = p.proof_id AND r.verdict = 'Dispute') AS disputes
                  FROM fix_proof p
                  JOIN `user` u ON u.user_id = p.submitter_user_id
                  WHERE p.issue_id = ?
                  ORDER BY p.proof_id DESC", [$issueId]);
}

// 'Confirm', 'Dispute', or null if this user has not reviewed the proof yet.
function my_review(int $proofId, int $userId): ?string
{
    $v = q_val('SELECT verdict FROM proof_review WHERE proof_id = ? AND user_id = ?', [$proofId, $userId]);
    return $v === null ? null : (string)$v;
}

// Rule 1: upload an AFTER FIXING photo 

function submit_proof(int $issueId, array $user, array $file): int
{
    if (!can_participate($user)) throw new RuntimeException('Only active citizens can upload proof.');

    $db = pdo();
    $db->beginTransaction();
    $path = null;
    try {
        // FOR UPDATE locks this issue row until commit, so two uploads cannot race each other.
        $issue = q_one('SELECT status, duplicate_of_issue_id FROM issue WHERE issue_id = ? FOR UPDATE', [$issueId]);
        if (!$issue) throw new RuntimeException('That issue does not exist.');
        if ($issue['duplicate_of_issue_id']) throw new RuntimeException('Upload proof on the original issue instead.');
        if ($issue['status'] !== STATUS_PENDING_PROOF)
            throw new RuntimeException('Proof can only be uploaded while the issue is "Fixed (Pending Proof)".');
        if (q_one("SELECT proof_id FROM fix_proof WHERE issue_id = ? AND status = 'Pending'", [$issueId]))
            throw new RuntimeException('A proof is already waiting for confirmation.');

        $path = save_upload($file, 'proofs');   
        q('INSERT INTO fix_proof (file_path, uploaded_at, issue_id, submitter_user_id) VALUES (?,NOW(),?,?)',
          [$path, $issueId, $user['user_id']]);
        $id = (int)$db->lastInsertId();
        $db->commit();
        return $id;
    } catch (Throwable $t) {
        if ($db->inTransaction()) $db->rollBack();

        if ($path) delete_upload($path);       
        throw $t;
    }
}

// Rules 2, 3, 4: confirm or dispute

// Moves the issue out of "Fixed (Pending Proof)" and writes the history row.
function move_issue_for_proof(int $issueId, string $new, array $user, string $note): void
{
    $st = q("UPDATE issue
             SET status = ?, closed_at = CASE WHEN ? = 'Verified Fixed' THEN NOW() ELSE NULL END
             WHERE issue_id = ? AND status = ?", [$new, $new, $issueId, STATUS_PENDING_PROOF]);
    if ($st->rowCount() !== 1) throw new RuntimeException('The issue status changed. Refresh the page.');

    q('INSERT INTO status_history (old_status, new_status, note, changed_at, changed_by_user_id, issue_id) VALUES (?,?,?,NOW(),?,?)',
      [STATUS_PENDING_PROOF, $new, $note, $user['user_id'], $issueId]);
}

// Returns 'recorded', 'verified' or 'reopened' so the page can show the right message.
function review_proof(int $proofId, array $user, string $verdict): string
{
    if (!can_participate($user)) throw new RuntimeException('Only active citizens can review proof.');
    if (!in_array($verdict, ['Confirm', 'Dispute'], true)) throw new RuntimeException('Invalid choice.');

    $db = pdo();
    $db->beginTransaction();

    try {
        // Lock the proof, then its issue. Everyone reviewing the same proof now takes turns.
        $proof = q_one('SELECT * FROM fix_proof WHERE proof_id = ? FOR UPDATE', [$proofId]);
        if (!$proof) throw new RuntimeException('That proof does not exist.');
        if ($proof['status'] !== 'Pending') throw new RuntimeException('This proof has already been decided.');
        if ((int)$proof['submitter_user_id'] === (int)$user['user_id'])
            throw new RuntimeException('You cannot review your own proof.');           // rule: no self-confirming

        $issueId = (int)$proof['issue_id'];
        $issue = q_one('SELECT status FROM issue WHERE issue_id = ? FOR UPDATE', [$issueId]);
        if (!$issue || $issue['status'] !== STATUS_PENDING_PROOF)
            throw new RuntimeException('This issue is no longer waiting for proof.');

        if (q_one('SELECT 1 FROM proof_review WHERE proof_id = ? AND user_id = ?', [$proofId, $user['user_id']]))
            throw new RuntimeException('You have already reviewed this proof.');

        q('INSERT INTO proof_review (proof_id, user_id, verdict, reviewed_at) VALUES (?,?,?,NOW())',
          [$proofId, $user['user_id'], $verdict]);

        $outcome = 'recorded';
        if ($verdict === 'Dispute') {                                                  // rule: a dispute reopens the issue
            q("UPDATE fix_proof SET status = 'Rejected' WHERE proof_id = ?", [$proofId]);
            move_issue_for_proof($issueId, 'Reopened', $user, 'Fix proof disputed. Issue reopened.');
            $outcome = 'reopened';
        } else {
            $confirmers = q_all("SELECT user_id FROM proof_review WHERE proof_id = ? AND verdict = 'Confirm'", [$proofId]);
            if (count($confirmers) >= PROOFS_NEEDED) {                                 // rule: at least 2 different users
                q("UPDATE fix_proof SET status = 'Verified' WHERE proof_id = ?", [$proofId]);
                move_issue_for_proof($issueId, 'Verified Fixed', $user, 'Fix confirmed by ' . count($confirmers) . ' users.');
                pay_verified_fix($issueId, (int)$proof['submitter_user_id'], array_column($confirmers, 'user_id'));
                $outcome = 'verified';
            }
        }
        $db->commit();
        return $outcome;
    } catch (Throwable $t) {
        if ($db->inTransaction()) $db->rollBack();
        throw $t;
    }
}