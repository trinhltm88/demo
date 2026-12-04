<?php
require 'includes/bootstrap.php';
$tieuDe = 'Quên mật khẩu';
if (current_user()) redirect('profile.php');
ensure_reset_table();

$loi = '';
$daGui = false;
$linkDemo = null;
$login = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $login = post_str('login', 100);
  if ($login === '') {
    $loi = 'Vui lòng nhập tên đăng nhập hoặc email.';
  } elseif (login_is_locked('forgot')) {
    $loi = 'Bạn đã yêu cầu quá nhiều lần. Vui lòng thử lại sau 15 phút.';
  } else {
    login_record_failure('forgot');   // mỗi yêu cầu tính 1 lượt: tối đa 5 lượt / 15 phút / IP
    $user = db_one('SELECT id, username, email, full_name FROM users WHERE username = ? OR email = ? LIMIT 1', [$login, $login]);
    if ($user) {
      $linkDemo = reset_send_link($user, reset_create_token($user['id']));
    }
    // Luôn báo giống nhau dù tài khoản có tồn tại hay không (chống dò tài khoản)
    $daGui = true;
  }
}

include 'includes/header.php';
?>
<section class="container narrow">
  <h2 class="center">Quên mật khẩu</h2>
  <?php if ($daGui): ?>
    <p class="flash ok">Nếu tài khoản tồn tại, liên kết đặt lại mật khẩu đã được gửi tới email của tài khoản đó (hiệu lực <?= RESET_TTL_MIN ?> phút).</p>
    <?php if ($linkDemo): ?>
      <p class="flash info">Chế độ demo: <a href="<?= e($linkDemo) ?>">bấm vào đây để đặt lại mật khẩu</a>.</p>
    <?php endif; ?>
    <p class="center mt"><a href="<?= e(url('login.php')) ?>">Quay lại đăng nhập</a></p>
  <?php else: ?>
    <?php if ($loi): ?><p class="flash err"><?= e($loi) ?></p><?php endif; ?>
    <form method="post" class="panel">
      <?= csrf_field() ?>
      <p>Nhập tên đăng nhập hoặc email của bạn, chúng tôi sẽ gửi liên kết để đặt mật khẩu mới.</p>
      <label for="lg">Tên đăng nhập hoặc email</label>
      <input id="lg" type="text" name="login" value="<?= e($login) ?>" maxlength="100" autocomplete="username" required autofocus>
      <button class="btn mt" type="submit">Gửi liên kết đặt lại</button>
    </form>
    <p class="center mt"><a href="<?= e(url('login.php')) ?>">Quay lại đăng nhập</a></p>
  <?php endif; ?>
</section>
<?php include 'includes/footer.php'; ?>
