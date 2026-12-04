<?php
require 'includes/bootstrap.php';
$user = require_login('change-password.php');
$tieuDe = 'Đổi mật khẩu';

if (empty($user['must_change_password'])) redirect('profile.php');
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $password = isset($_POST['new_password']) && is_string($_POST['new_password']) ? $_POST['new_password'] : '';
  $confirmation = isset($_POST['confirm_password']) && is_string($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
  if (strlen($password) < 8) $errors[] = 'Mật khẩu phải có ít nhất 8 ký tự.';
  if (strlen($password) > 72) $errors[] = 'Mật khẩu tối đa 72 ký tự.';
  if ($password !== $confirmation) $errors[] = 'Mật khẩu xác nhận không khớp.';
  if (!$errors) {
    db_run(
      'UPDATE users SET password = ?, must_change_password = 0 WHERE id = ?',
      [password_hash($password, PASSWORD_DEFAULT), (int)$user['id']]
    );
    session_regenerate_id(true);
    csrf_rotate();
    flash('ok', 'Đã đổi mật khẩu. Bạn có thể tiếp tục sử dụng tài khoản.');
    redirect($user['role'] === 'employee' ? 'employee/index.php' : 'index.php');
  }
}

include 'includes/header.php';
?>
<section class="container narrow">
  <h2 class="center">Đổi mật khẩu lần đầu</h2>
  <p class="flash info">Bạn cần tạo mật khẩu mới trước khi tiếp tục sử dụng tài khoản.</p>
  <?php foreach ($errors as $error): ?><p class="flash err"><?= e($error) ?></p><?php endforeach; ?>
  <form method="post" class="panel">
    <?= csrf_field() ?>
    <label for="new_password">Mật khẩu mới (ít nhất 8 ký tự)</label>
    <?= password_field('new_password', 'new_password', 'new-password', 'required minlength="8" maxlength="72" autofocus') ?>
    <label for="confirm_password">Nhập lại mật khẩu mới</label>
    <?= password_field('confirm_password', 'confirm_password', 'new-password', 'required minlength="8" maxlength="72"') ?>
    <button class="btn mt" type="submit">Đổi mật khẩu</button>
  </form>
</section>
<?php include 'includes/footer.php'; ?>
