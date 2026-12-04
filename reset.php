<?php
require 'includes/bootstrap.php';
$tieuDe = 'Đặt lại mật khẩu';
if (current_user()) redirect('profile.php');
ensure_reset_table();

$token = $_SERVER['REQUEST_METHOD'] === 'POST'
  ? (isset($_POST['token']) && is_string($_POST['token']) ? $_POST['token'] : '')
  : (isset($_GET['token']) && is_string($_GET['token']) ? $_GET['token'] : '');

$user = null;
if (login_is_locked('reset')) {
  $khoa = true;
} else {
  $khoa = false;
  $user = reset_find($token);
  if (!$user) login_record_failure('reset');   // chống dò token
}

$loi = [];
if ($user && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $new  = isset($_POST['new_password']) && is_string($_POST['new_password']) ? $_POST['new_password'] : '';
  $new2 = isset($_POST['new_password2']) && is_string($_POST['new_password2']) ? $_POST['new_password2'] : '';
  if (strlen($new) < 8)   $loi[] = 'Mật khẩu mới phải có ít nhất 8 ký tự.';
  if (strlen($new) > 72)  $loi[] = 'Mật khẩu mới tối đa 72 ký tự.';
  if ($new !== $new2)     $loi[] = 'Mật khẩu xác nhận không khớp.';
  if (!$loi) {
    db_run('UPDATE users SET password = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
    db_run('DELETE FROM password_resets WHERE user_id = ?', [$user['id']]);   // token dùng một lần
    db_run('DELETE FROM account_locks WHERE user_id = ?', [$user['id']]);     // mở khóa tài khoản
    login_clear_failures($user['username']);                                  // và xóa đếm lần sai
    login_clear_failures($user['email']);
    session_regenerate_id(true);
    csrf_rotate();
    flash('ok', 'Đặt lại mật khẩu thành công. Hãy đăng nhập bằng mật khẩu mới.');
    redirect('login.php');
  }
}

include 'includes/header.php';
?>
<section class="container narrow">
  <h2 class="center">Đặt lại mật khẩu</h2>
  <?php if (!$user): ?>
    <p class="flash err"><?= $khoa ? 'Quá nhiều lần thử không hợp lệ. Vui lòng thử lại sau 15 phút.' : 'Liên kết không hợp lệ hoặc đã hết hạn.' ?></p>
    <p class="center mt"><a href="<?= e(url('forgot.php')) ?>">Yêu cầu liên kết mới</a></p>
  <?php else: ?>
    <?php foreach ($loi as $m): ?><p class="flash err"><?= e($m) ?></p><?php endforeach; ?>
    <form method="post" class="panel">
      <?= csrf_field() ?>
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <p>Đặt mật khẩu mới cho tài khoản <b><?= e($user['username']) ?></b>.</p>
      <label for="np">Mật khẩu mới</label>
      <?= password_field('np', 'new_password', 'new-password', 'required minlength="8" maxlength="72" autofocus') ?>
      <label for="np2">Nhập lại mật khẩu mới</label>
      <?= password_field('np2', 'new_password2', 'new-password', 'required minlength="8" maxlength="72"') ?>
      <button class="btn mt" type="submit">Đổi mật khẩu</button>
    </form>
  <?php endif; ?>
</section>
<?php include 'includes/footer.php'; ?>
