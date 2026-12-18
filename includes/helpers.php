<?php
require_once __DIR__ . '/db.php';

//Server remembers you using sessions.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

// urls
function url(string $path = ''): string { return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/'); }
function redirect(string $path): never { header('Location: ' . url($path)); exit; }

// Shows msg to users
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function take_flashes(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }


// form protection
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
    return $_SESSION['csrf'];
}

function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }

function csrf_check(): void {
    $ok = isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string)$_POST['csrf']);
    if (!$ok) { http_response_code(400); exit('Invalid security token. Go back, refresh the page and try again.'); }
}

function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }


function render_flashes(): string{
    $out = '';
    foreach (take_flashes() as [$type, $msg]) {
        $out .= '<div class="alert alert-' . e($type) . ' alert-dismissible fade show">' . e($msg)
              . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
    return $out;
}


//Start of step 6

//d of 2 issues in map
function distance_m(float $lat1, float $lon1, float $lat2, float $lon2): float {
    $R = 6371000;
    $x1 = deg2rad($lat1);
    $x2 = deg2rad($lat2);

    $dx = $x2 - $x1;
    $dy = deg2rad($lon2 - $lon1);

    $a = sin($dx / 2) ** 2 + cos($x1) * cos($x2) * (sin($dy / 2) ** 2);

    return 2 * $R * asin(min(1.0, sqrt($a)));
}


//photo upload check
function save_upload(array $file, string $subdir): string{
    if(isset($file['error'])){
        $errorCode = $file['error'];
    }
    else{
        $errorCode = UPLOAD_ERR_NO_FILE;
    }

    if ($errorCode !== UPLOAD_ERR_OK){
        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('Please choose a photo.');
        } else {
            throw new RuntimeException('Upload failed (code ' . $errorCode . ').');
        }
    }

    if ($file['size'] > UPLOAD_MAX_BYTES) {
        $maxMb = UPLOAD_MAX_BYTES / 1048576;
        throw new RuntimeException('Photo is too large (max ' . $maxMb . ' MB).');
    }

    $info = @getimagesize($file['tmp_name']);
    $allowedTypes = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG  => 'png', IMAGETYPE_WEBP => 'webp',];

    if ($info === false){
        throw new RuntimeException('Only JPG, PNG or WebP images are allowed.');
    }

    $imageType = $info[2];
    if (!isset($allowedTypes[$imageType])) {
        throw new RuntimeException('Only JPG, PNG or WebP images are allowed.');
    }

    $dir = __DIR__ . '/../uploads/' . $subdir;

    if (!is_dir($dir)){
        $created = mkdir($dir, 0775, true);
        if ($created === false) {
            throw new RuntimeException('Cannot create upload folder.');
        }
    }

    $extension = $allowedTypes[$imageType];
    $randomName = bin2hex(random_bytes(12));
    $fileName = $randomName . '.' . $extension;//eg: random4nrjn.png
    $destination = $dir . '/' . $fileName;

    $moved = move_uploaded_file($file['tmp_name'], $destination);
    if ($moved === false) {
        throw new RuntimeException('Could not save the photo.');
    }

    return 'uploads/' . $subdir . '/' . $fileName;
    
    
}


function delete_upload(string $relPath): void{
    if (strpos($relPath, 'uploads/') !== 0 || strpos($relPath, '..') !== false) return;
    $full = __DIR__ . '/../' . $relPath;
     if (is_file($full)){ 
        @unlink($full);
    }
}   

//End of step 6


// A coloured label for a status
function status_badge(string $s): string
{
    $map = ['Open' => 'danger', 'Acknowledged' => 'warning text-dark', 'In Progress' => 'info text-dark',
            'Fixed (Pending Proof)' => 'primary', 'Verified Fixed' => 'success', 'Reopened' => 'dark', 'Removed' => 'secondary'];
    return '<span class="badge bg-' . ($map[$s] ?? 'secondary') . '">' . e($s) . '</span>';
}

// "17 Dec 2026, 13:05" from a database date, or a dash if empty
function fmt_dt(?string $d): string { return $d ? date('d M Y, H:i', strtotime($d)) : '—'; }



