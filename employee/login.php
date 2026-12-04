<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$tieuDe = 'Đăng nhập nhân viên / quản trị';

$currentUser = current_user();
if ($currentUser) {
  redirect(!empty($currentUser['must_change_password']) ? 'change-password.php' : ($currentUser['role'] === 'employee' ? 'employee/index.php' : ($currentUser['role'] === 'admin' ? 'admin/orders.php' : 'index.php')));
}
ensure_reset_table();

$message = 'Đăng nhập sai quá nhiều lần nên đã bị tạm dừng. Nếu tài khoản tồn tại, chúng tôi đã gửi email hướng dẫn mở khóa tới chủ tài khoản. Bạn cũng có thể dùng "Quên mật khẩu".';
$error = '';
$login = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $login = post_str('login', 100);
  $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

  if ($login === '' || $password === '') {
    $error = 'Vui lòng nhập email và mật khẩu.';
  } elseif (login_is_locked($login)) {
    $error = $message;
  } else {
    $user = db_one(
      "SELECT u.* FROM users u
       WHERE (u.username = ? OR u.email = ?)
         AND u.is_active = 1
         AND (u.role = 'admin' OR (u.role = 'employee'
              AND EXISTS (SELECT 1 FROM employees e WHERE e.user_id = u.id AND e.status <> 'inactive')))
       LIMIT 1",
      [$login, $login]
    );
    if ($user && account_is_locked($user['id'])) {
      $error = $message;
    } elseif ($user && password_verify($password, $user['password'])) {
      login_clear_failures($login);
      if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        db_run('UPDATE users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
      }
      login_user($user);
      if (!empty($user['must_change_password'])) redirect('change-password.php');
      flash('ok', 'Đăng nhập thành công. Xin chào ' . ($user['full_name'] ?: $user['username']) . '!');
      redirect($user['role'] === 'admin' ? 'admin/orders.php' : 'employee/index.php');
    }

    if (!$error) {
      login_record_failure($login);
      $error = 'Sai email hoặc mật khẩu, hoặc tài khoản không thuộc nhân viên / quản trị viên.';
      if ($user && login_is_locked($login)) {
        account_lock($user);
        $error = $message;
      } elseif (login_is_locked($login)) {
        $error = $message;
      }
    }
  }
}

include dirname(__DIR__) . '/includes/header.php';
?>
<section class="container narrow">
  <h2 class="center">Đăng nhập nhân viên / quản trị</h2>
  <?php if ($error): ?><p class="flash err"><?= e($error) ?></p><?php endif; ?>
  <form method="post" class="panel">
    <?= csrf_field() ?>
    <label for="employee_login">Email hoặc tên đăng nhập</label>
    <input id="employee_login" type="text" name="login" value="<?= e($login) ?>" maxlength="100" autocomplete="username" required autofocus>
    <label for="employee_password">Mật khẩu</label>
    <?= password_field('employee_password', 'password', 'current-password', 'required') ?>
    <button class="btn mt" type="submit">Đăng nhập</button>
    <p class="forgot-link"><a href="<?= e(url('forgot.php')) ?>">Quên mật khẩu?</a></p>
  </form>
  <p class="center mt"><a href="<?= e(url('login.php')) ?>">← Đăng nhập khách hàng</a></p>
</section>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
