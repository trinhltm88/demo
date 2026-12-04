<?php
require 'includes/bootstrap.php';
$tieuDe = 'Đăng ký';
$redirectTo = safe_path($_GET['redirect'] ?? ($_POST['redirect'] ?? ''), 'index.php');

if (current_user()) redirect($redirectTo);

$f = ['username' => '', 'email' => '', 'full_name' => '', 'phone' => '', 'address' => ''];
$loi = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $f = [
    'username'  => post_str('username', 50),
    'email'     => post_str('email', 100),
    'full_name' => post_str('full_name', 100),
    'phone'     => post_str('phone', 20),
    'address'   => post_str('address', 500),
  ];
  $pw  = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
  $pw2 = isset($_POST['confirm_password']) && is_string($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

  // Tên đăng nhập không bắt buộc: để trống thì tự tạo từ email. Nếu nhập thì không được chứa "@"
  // (tránh trùng với email khi đăng nhập bằng "tên hoặc email") và không chứa ký tự điều khiển.
  if ($f['username'] !== '' && (mb_strlen($f['username']) < 3 || strpos($f['username'], '@') !== false || preg_match('/[\x00-\x1F\x7F]/', $f['username']))) {
    $loi[] = 'Tên đăng nhập phải từ 3 ký tự trở lên và không chứa ký tự @ (hoặc để trống).';
  }
  if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $loi[] = 'Email không hợp lệ.';
  if ($f['full_name'] === '') $loi[] = 'Vui lòng nhập họ tên.';
  if ($f['phone'] !== '' && !preg_match('/^[0-9+\-\s().]{8,20}$/', $f['phone'])) $loi[] = 'Số điện thoại không hợp lệ.';
  if (strlen($pw) < 8) $loi[] = 'Mật khẩu phải có ít nhất 8 ký tự.';
  if (strlen($pw) > 72) $loi[] = 'Mật khẩu tối đa 72 ký tự.';
  if ($pw !== $pw2) $loi[] = 'Mật khẩu xác nhận không khớp.';

  if (!$loi && db_one('SELECT id FROM users WHERE email = ?', [$f['email']])) {
    $loi[] = 'Email đã tồn tại.';
  }
  if (!$loi && $f['username'] !== '' && db_one('SELECT id FROM users WHERE username = ?', [$f['username']])) {
    $loi[] = 'Tên đăng nhập đã tồn tại.';
  }
  if (!$loi && $f['username'] === '') {
    // Tự tạo từ phần trước @ của email, thêm số ngẫu nhiên nếu trùng
    $base = preg_replace('/[^A-Za-z0-9_.]/', '', strstr($f['email'], '@', true));
    $base = substr($base === '' ? 'user' : $base, 0, 40);
    if (strlen($base) < 3) $base .= 'user';
    $f['username'] = $base;
    while (db_one('SELECT id FROM users WHERE username = ?', [$f['username']])) {
      $f['username'] = $base . random_int(100, 99999);
    }
  }

  if (!$loi) {
    db_run(
      'INSERT INTO users (username, email, password, full_name, phone, address, role) VALUES (?, ?, ?, ?, ?, ?, ?)',
      [$f['username'], $f['email'], password_hash($pw, PASSWORD_DEFAULT), $f['full_name'],
       $f['phone'] ?: null, $f['address'] ?: null, 'customer']   // luôn là customer, không nhận role từ form
    );
    login_user(['id' => (int)db()->lastInsertId()]);

    // Email chào mừng (không kèm mật khẩu). Gửi lỗi cũng không ảnh hưởng việc đăng ký.
    mail_user($f['email'], 'Đăng ký tài khoản thành công',
      "Xin chào " . $f['full_name'] . ",\r\n\r\n"
      . "Cảm ơn bạn đã đăng ký tài khoản tại FELIX.\r\n\r\n"
      . "Tên đăng nhập của bạn: " . $f['username'] . "\r\n"
      . "(Bạn cũng có thể đăng nhập bằng email này.)\r\n\r\n"
      . "Đăng nhập tại: " . site_origin() . "/login.php\r\n\r\n"
      . "Nếu không phải bạn đăng ký, vui lòng liên hệ cửa hàng để chúng tôi xử lý.");

    flash('ok', 'Đăng ký thành công! Chào mừng bạn đến với FELIX.');
    redirect($redirectTo);
  }
}

include 'includes/header.php';
?>
<section class="container narrow">
  <h2 class="center">Đăng ký</h2>
  <?php foreach ($loi as $l): ?><p class="flash err"><?= e($l) ?></p><?php endforeach; ?>

  <form method="post" class="panel">
    <?= csrf_field() ?>
    <input type="hidden" name="redirect" value="<?= e($redirectTo) ?>">
    <label for="un">Tên đăng nhập (không bắt buộc, để trống sẽ tự tạo từ email)</label>
    <input id="un" type="text" name="username" value="<?= e($f['username']) ?>" maxlength="50" autocomplete="username">
    <label for="em">Email *</label>
    <input id="em" type="email" name="email" value="<?= e($f['email']) ?>" maxlength="100" autocomplete="email" required>
    <label for="fn">Họ tên *</label>
    <input id="fn" type="text" name="full_name" value="<?= e($f['full_name']) ?>" maxlength="100" autocomplete="name" required>
    <label for="ph">Số điện thoại</label>
    <input id="ph" type="tel" name="phone" value="<?= e($f['phone']) ?>" maxlength="20" autocomplete="tel">
    <label for="ad">Địa chỉ</label>
    <textarea id="ad" name="address" rows="2" maxlength="500"><?= e($f['address']) ?></textarea>
    <label for="pw">Mật khẩu * (ít nhất 8 ký tự)</label>
    <?= password_field('pw', 'password', 'new-password', 'minlength="8" maxlength="72" required') ?>
    <label for="pw2">Xác nhận mật khẩu *</label>
    <?= password_field('pw2', 'confirm_password', 'new-password', 'minlength="8" maxlength="72" required') ?>
    <button class="btn mt" type="submit">Đăng ký</button>
  </form>
  <p class="center mt">Đã có tài khoản? <a href="<?= e(url('login.php?redirect=' . rawurlencode($redirectTo))) ?>">Đăng nhập ngay</a></p>
</section>
<?php include 'includes/footer.php'; ?>
