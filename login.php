<?php
require_once __DIR__ . '/includes/auth.php';
if (current_user()) redirect('index.php');

if (is_post()) {
    csrf_check();
    $uid = attempt_login($_POST['email'] ?? '', $_POST['password'] ?? '');
//     if ($uid) {
//         login_user($uid);
//         redirect('index.php');
//     }$php = Get-ChildItem "$env:LOCALAPPDATA\Microsoft\WinGet\Packages" -Filter php.exe -Recurse -ErrorAction SilentlyContinue |
//   Select-Object -First 1 -ExpandProperty FullName
// $ini = Join-Path (Split-Path $php) "php.ini"
// $php; $ini
//     flash('danger', 'Wrong email or password.');
// }   (OLD CODE THAT ONLY HAD CITIZEN - ADMIN AND OFFICIAL ADDED LATER BY SAYEEB[ PREVIOUSLY DONE BY IFAZ])
    $as = $_POST['as'] ?? 'Citizen';//sayeeb
    if ($uid) {
        $role = q_val('SELECT role FROM `user` WHERE user_id = ?', [$uid]);
        $allowed = $as === 'Official' ? ['Official', 'Admin'] : ['Citizen'];
        $staffOk = $as !== 'Official' || is_staff_email($_POST['email'] ?? '');
        if ($staffOk && in_array($role, $allowed, true)) {
            login_user($uid);
            redirect($as === 'Official' ? 'official.php' : 'index.php');
        }
        flash('danger', 'This account cannot sign in with that option.');
    } 
  else {
    flash('danger', 'Wrong email or password.');
  }
}//sayeeb
$pageTitle = 'Sign in';
require __DIR__ . '/includes/header.php';
?>




<div class="row justify-content-center"><div class="col-md-6 col-lg-4">
  <div class="card cb-card"><div class="card-body p-4">
    <h1 class="h4 mb-3">Sign in</h1>
    <form method="post"><?= csrf_field() ?>
      <div class="mb-3">
        <label class="form-label">Sign in as</label>  <!--sayeeb-->
        <select name="as" class="form-select">
          <option value="Citizen">Citizen</option>
          <option value="Official">Official / Admin</option>
        </select>
      </div> <!--sayeeb-->
      <div class="mb-3"><label class="form-label">Email</label><input type="email" class="form-control" name="email" required autofocus></div>
      <div class="mb-3"><label class="form-label">Password</label><input type="password" class="form-control" name="password" required></div>
      <button class="btn btn-warning w-100">Sign in</button>
    </form>
    <p class="small text-center mt-3 mb-0">New here? <a href="<?= e(url('register.php')) ?>">Create an account</a></p>
  </div></div>
</div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>