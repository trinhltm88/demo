<?php
require 'includes/bootstrap.php';
$tieuDe = 'Đăng nhập';
$redirectTo = safe_path($_GET['redirect'] ?? ($_POST['redirect'] ?? ''), 'index.php');

$existingUser = current_user();
if ($existingUser) redirect(!empty($existingUser['must_change_password']) ? 'change-password.php' : $redirectTo);
ensure_reset_table();   // tạo bảng password_resets / account_locks nếu chưa có

// Cùng một câu cho mọi trường hợp để không lộ tài khoản có tồn tại hay không
$thongBaoKhoa = 'Đăng nhập sai quá nhiều lần nên đã bị tạm dừng. Nếu tài khoản tồn tại, chúng tôi đã gửi email hướng dẫn mở khóa tới chủ tài khoản. Bạn cũng có thể dùng "Quên mật khẩu".';

$loi = '';
$login = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $login = post_str('login', 100);
  $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

  if ($login === '' || $password === '') {
    $loi = 'Vui lòng nhập tên đăng nhập và mật khẩu.';
  } elseif (login_is_locked($login)) {
    $loi = $thongBaoKhoa;
  } else {
    $user = db_one(
      "SELECT u.* FROM users u
       WHERE (u.username = ? OR u.email = ?)
         AND u.is_active = 1
         AND (u.role <> 'employee' OR EXISTS (
           SELECT 1 FROM employees e WHERE e.user_id = u.id AND e.status <> 'inactive'
         ))
       LIMIT 1",
      [$login, $login]
    );
    if ($user && account_is_locked($user['id'])) {
      // Đã khóa: từ chối kể cả khi nhập đúng mật khẩu, chỉ mở khi đặt lại mật khẩu qua email
      $loi = $thongBaoKhoa;
    } elseif ($user && in_array($user['role'], ['employee', 'admin'], true) && password_verify($password, $user['password'])) {
      $loi = 'Tài khoản nhân viên / quản trị viên vui lòng đăng nhập tại trang đăng nhập nhân viên.';
    } elseif ($user && password_verify($password, $user['password'])) {
      login_clear_failures($login);
      if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        db_run('UPDATE users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
      }
      login_user($user);
      if (!empty($user['must_change_password'])) redirect('change-password.php');
      flash('ok', 'Đăng nhập thành công. Xin chào ' . ($user['full_name'] ?: $user['username']) . '!');
      redirect($redirectTo);
    }
    if (!$loi) {
      login_record_failure($login);
      $loi = 'Sai tên đăng nhập hoặc mật khẩu.';
      if ($user && login_is_locked($login)) {   // vừa chạm ngưỡng 5 lần sai
        account_lock($user);
        $loi = $thongBaoKhoa;
      } elseif (login_is_locked($login)) {
        $loi = $thongBaoKhoa;
      }
    }
  }
}

include 'includes/header.php';
?>
<section class="container narrow">
  <h2 class="center">Đăng nhập</h2>
  <?php if ($redirectTo === 'checkout.php'): ?>
    <p class="flash info">Vui lòng đăng nhập để hoàn tất đặt hàng. Sản phẩm trong giỏ của bạn sẽ được giữ lại.</p>
  <?php endif; ?>
  <?php if ($loi): ?><p class="flash err"><?= e($loi) ?></p><?php endif; ?>

  <form method="post" class="panel">
    <?= csrf_field() ?>
    <input type="hidden" name="redirect" value="<?= e($redirectTo) ?>">
    <label for="lg">Tên đăng nhập hoặc email</label>
    <input id="lg" type="text" name="login" value="<?= e($login) ?>" maxlength="100" autocomplete="username" required autofocus>
    <label for="pw">Mật khẩu</label>
    <?= password_field('pw', 'password', 'current-password', 'required') ?>
    <button class="btn mt" type="submit">Đăng nhập</button>
    <p class="forgot-link"><a href="<?= e(url('forgot.php')) ?>">Quên mật khẩu?</a></p>
  </form>
  <p class="center mt">Chưa có tài khoản? <a href="<?= e(url('register.php?redirect=' . rawurlencode($redirectTo))) ?>">Đăng ký ngay</a></p>
  <p class="center mt">Là nhân viên hoặc quản trị viên? <a href="<?= e(url('employee/login.php')) ?>">Đăng nhập tại đây</a></p>
</section>
<?php include 'includes/footer.php'; ?>
