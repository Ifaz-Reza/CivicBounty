<?php
require_once __DIR__ . '/helpers.php';

function is_staff_email(string $email): bool
{
    return str_ends_with(strtolower(trim($email)), '@civicbounty.gov');
}


function current_user(): ?array {
    static $cache = false;
    if ($cache !== false) return $cache;
    $cache = null;
    if (!empty($_SESSION['uid'])) {
        $cache = q_one('SELECT u.*, a.area_name FROM `user` u LEFT JOIN area a ON a.area_id = u.area_id WHERE u.user_id = ?', [$_SESSION['uid']]);
        if (!$cache) unset($_SESSION['uid']);
    }
    return $cache;
}

// login signin processes

function require_login(): array {
    $u = current_user();
    if (!$u) { flash('danger', 'Please sign in first.'); redirect('login.php'); }
    return $u;
}

function login_user(int $uid): void { session_regenerate_id(true); $_SESSION['uid'] = $uid; }

function logout_user(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
}

// registrations process
function register_citizen(string $name, string $email, string $password, int $areaId): int
{
    $name = trim($name);
    $email = strtolower(trim($email));
    if ($name === '' || mb_strlen($name) > 100) throw new RuntimeException('Please enter your name.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Please enter a valid email address.');
    if (is_staff_email($email)) throw new RuntimeException('This email domain is reserved for staff.');//sayeeb
    if (strlen($password) < 6) throw new RuntimeException('Password must be at least 6 characters.');
    if (!q_one('SELECT area_id FROM area WHERE area_id = ?', [$areaId])) throw new RuntimeException('Please choose your home area.');
    if (q_one('SELECT user_id FROM `user` WHERE email = ?', [$email])) throw new RuntimeException('That email is already registered.');

    q('INSERT INTO `user` (name, email, password_hash, role, joined_date, status, area_id) VALUES (?,?,?,?,CURDATE(),?,?)',
      [$name, $email, password_hash($password, PASSWORD_DEFAULT), 'Citizen', 'Active', $areaId]);
    return (int)pdo()->lastInsertId();
}

// Check an email and password. Returns the user id if correct, otherwise null.
function attempt_login(string $email, string $password): ?int {
    $u = q_one('SELECT user_id, password_hash FROM `user` WHERE email = ?', [strtolower(trim($email))]);
    if ($u && password_verify($password, $u['password_hash'])) return (int)$u['user_id'];
    return null;
}



// Use at the top of a page only certain roles may open (e.g. require_role('Citizen'))
function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) { http_response_code(403); exit('403: you do not have access to this page.'); }
    return $u;
}

// Only active citizens may report, vote and verify. Suspended accounts may only browse.
function can_participate(?array $u): bool { return $u && $u['role'] === 'Citizen' && $u['status'] === 'Active'; }