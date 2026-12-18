<?php
require_once __DIR__ . '/includes/auth.php';
if (current_user()) redirect('index.php');

if (is_post()) {
    csrf_check();
    $uid = attempt_login($_POST['email'] ?? '', $_POST['password'] ?? '');
    if ($uid) {
        login_user($uid);
        redirect('index.php');
    }
    flash('danger', 'Wrong email or password.');
}
$pageTitle = 'Sign in';
require __DIR__ . '/includes/header.php';
?>




<div class="row justify-content-center"><div class="col-md-6 col-lg-4">
  <div class="card cb-card"><div class="card-body p-4">
    <h1 class="h4 mb-3">Sign in</h1>
    <form method="post"><?= csrf_field() ?>
      <div class="mb-3"><label class="form-label">Email</label><input type="email" class="form-control" name="email" required autofocus></div>
      <div class="mb-3"><label class="form-label">Password</label><input type="password" class="form-control" name="password" required></div>
      <button class="btn btn-warning w-100">Sign in</button>
    </form>
    <p class="small text-center mt-3 mb-0">New here? <a href="<?= e(url('register.php')) ?>">Create an account</a></p>
  </div></div>
</div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>