<?php
require_once __DIR__ . '/includes/auth.php';
if (current_user()) redirect('index.php');

$areas = q_all('SELECT area_id, area_name, city_zone FROM area ORDER BY area_name');

if (is_post()) {
    csrf_check();
    try {
        if (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) throw new RuntimeException('Passwords do not match.');
        $uid = register_citizen($_POST['name'] ?? '', $_POST['email'] ?? '', $_POST['password'] ?? '', (int)($_POST['area_id'] ?? 0));
        login_user($uid);
        flash('success', 'Welcome to CivicBounty!');
        redirect('index.php');
    } 
    catch (RuntimeException $ex) {
        flash('danger', $ex->getMessage());
    }
}
$pageTitle = 'Join';
require __DIR__ . '/includes/header.php';
?>


<div class="row justify-content-center"><div class="col-md-6 col-lg-5">
  <div class="card cb-card"><div class="card-body p-4">
    <h1 class="h4 mb-3">Create a citizen account</h1>
    <form method="post"><?= csrf_field() ?>
      <div class="mb-3"><label class="form-label">Full name</label><input class="form-control" name="name" value="<?= e($_POST['name'] ?? '') ?>" required maxlength="100"></div>
      <div class="mb-3"><label class="form-label">Email</label><input type="email" class="form-control" name="email" value="<?= e($_POST['email'] ?? '') ?>" required></div>
      <div class="mb-3"><label class="form-label">Home area</label>
        <select class="form-select" name="area_id" required><option value="">Choose…</option>
          <?php foreach ($areas as $a): ?><option value="<?= $a['area_id'] ?>"><?= e($a['area_name']) ?> (<?= e($a['city_zone']) ?>)</option><?php endforeach; ?>
        </select>
        <div class="form-text">Only people living in an area can upload fix proof for it.</div></div>
      <div class="row">
        <div class="col"><label class="form-label">Password</label><input type="password" class="form-control" name="password" minlength="6" required></div>
        <div class="col"><label class="form-label">Repeat</label><input type="password" class="form-control" name="password2" minlength="6" required></div>
      </div>
      <button class="btn btn-warning w-100 mt-4">Create account</button>
    </form>
    <p class="small text-center mt-3 mb-0">Already a member? <a href="<?= e(url('login.php')) ?>">Sign in</a></p>
  </div></div>
</div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>