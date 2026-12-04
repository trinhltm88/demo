<?php
require 'includes/bootstrap.php';
$user = require_login('profile.php');
$tieuDe = 'Tài khoản của tôi';

$f = [
  'full_name' => (string)$user['full_name'],
  'email'     => (string)$user['email'],
  'phone'     => (string)$user['phone'],
  'address'   => (string)$user['address'],
];
$loiTT = [];   // lỗi form thông tin
$loiMK = [];   // lỗi form đổi mật khẩu

// Mọi POST đã được bootstrap kiểm tra CSRF
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = post_str('action', 20);

  if ($action === 'profile') {
    $f = [
      'full_name' => post_str('full_name', 100),
      'email'     => post_str('email', 100),
      'phone'     => post_str('phone', 20),
      'address'   => post_str('address', 500),
    ];
    if ($f['full_name'] === '') $loiTT[] = 'Vui lòng nhập họ tên.';
    if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $loiTT[] = 'Email không hợp lệ.';
    if ($f['phone'] !== '' && !preg_match('/^[0-9+\-\s().]{8,20}$/', $f['phone'])) $loiTT[] = 'Số điện thoại không hợp lệ.';
    if (!$loiTT && db_one(
      'SELECT id FROM users WHERE (email = ? OR username = ?) AND id <> ?',
      [$f['email'], $f['email'], $user['id']]
    )) {
      $loiTT[] = 'Email này đã được tài khoản khác sử dụng.';
    }
    if (!$loiTT && $user['role'] === 'employee' && db_one(
      'SELECT id FROM employees WHERE email = ? AND user_id <> ?',
      [$f['email'], $user['id']]
    )) {
      $loiTT[] = 'Email này đã được hồ sơ nhân viên khác sử dụng.';
    }
    if (!$loiTT) {
      $pdo = db();
      $pdo->beginTransaction();
      try {
        db_run(
          "UPDATE users
           SET username = CASE WHEN role = 'employee' THEN ? ELSE username END,
               full_name = ?, email = ?, phone = ?, address = ?
           WHERE id = ?",
          [$f['email'], $f['full_name'], $f['email'], $f['phone'] ?: null, $f['address'] ?: null, $user['id']]
        );
        if ($user['role'] === 'employee') {
          db_run('UPDATE employees SET full_name = ?, email = ?, phone = ? WHERE user_id = ?',
            [$f['full_name'], $f['email'], $f['phone'] ?: null, $user['id']]);
        }
        $pdo->commit();
        flash('ok', 'Đã cập nhật thông tin tài khoản.');
        redirect('profile.php');
      } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('profile update: ' . $ex->getMessage());
        $loiTT[] = 'Không thể cập nhật thông tin tài khoản lúc này. Vui lòng thử lại.';
      }
    }

  } elseif ($action === 'password') {
    $cur = isset($_POST['current_password']) && is_string($_POST['current_password']) ? $_POST['current_password'] : '';
    $new = isset($_POST['new_password']) && is_string($_POST['new_password']) ? $_POST['new_password'] : '';
    $new2 = isset($_POST['confirm_password']) && is_string($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
    $throttle = 'pw:' . $user['username'];   // chống dò mật khẩu hiện tại (dùng chung cơ chế đăng nhập)

    if ($cur === '' || $new === '' || $new2 === '') {
      $loiMK[] = 'Vui lòng nhập đầy đủ các trường mật khẩu.';
    } elseif (login_is_locked($throttle)) {
      $loiMK[] = 'Bạn nhập sai mật khẩu hiện tại quá nhiều lần. Vui lòng thử lại sau 15 phút.';
    } else {
      $row = db_one('SELECT password FROM users WHERE id = ?', [$user['id']]);
      if (!$row || !password_verify($cur, $row['password'])) {
        login_record_failure($throttle);
        $loiMK[] = 'Mật khẩu hiện tại không đúng.';
      } else {
        if (strlen($new) < 8) $loiMK[] = 'Mật khẩu mới phải có ít nhất 8 ký tự.';
        if (strlen($new) > 72) $loiMK[] = 'Mật khẩu mới tối đa 72 ký tự.';
        if ($new !== $new2) $loiMK[] = 'Mật khẩu xác nhận không khớp.';
        if ($new === $cur && !$loiMK) $loiMK[] = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
        if (!$loiMK) {
          db_run('UPDATE users SET password = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
          login_clear_failures($throttle);
          session_regenerate_id(true);   // làm mới phiên sau khi đổi mật khẩu
          csrf_rotate();
          flash('ok', 'Đã đổi mật khẩu thành công.');
          redirect('profile.php');
        }
      }
    }
  }
}

$soDon = (int)db_one('SELECT COUNT(*) AS n FROM orders WHERE user_id = ?', [$user['id']])['n'];
$ngayTao = db_one('SELECT created_at FROM users WHERE id = ?', [$user['id']])['created_at'] ?? '';

include 'includes/header.php';
?>
<section class="container narrow">
  <h2 class="center">Tài khoản của tôi</h2>

  <div class="panel">
    <h3>Thông tin cá nhân</h3>
    <dl class="profile-meta">
      <div><dt>Tên đăng nhập</dt><dd><?= e($user['username']) ?></dd></div>
      <div><dt>Vai trò</dt><dd><?= $user['role'] === 'admin' ? 'Quản trị viên' : ($user['role'] === 'employee' ? 'Nhân viên' : 'Khách hàng') ?></dd></div>
      <?php if ($ngayTao): ?><div><dt>Ngày tạo</dt><dd><?= e(date('d/m/Y', strtotime($ngayTao))) ?></dd></div><?php endif; ?>
      <div><dt>Đơn hàng</dt><dd><?= $soDon ?> · <a href="<?= e(url('orders.php')) ?>">Xem lịch sử</a></dd></div>
    </dl>

    <?php foreach ($loiTT as $l): ?><p class="flash err"><?= e($l) ?></p><?php endforeach; ?>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="profile">
      <label for="fn">Họ tên *</label>
      <input id="fn" type="text" name="full_name" value="<?= e($f['full_name']) ?>" maxlength="100" autocomplete="name" required>
      <label for="em">Email *</label>
      <input id="em" type="email" name="email" value="<?= e($f['email']) ?>" maxlength="100" autocomplete="email" required>
      <label for="ph">Số điện thoại</label>
      <input id="ph" type="tel" name="phone" value="<?= e($f['phone']) ?>" maxlength="20" autocomplete="tel">
      <label for="ad">Địa chỉ</label>
      <textarea id="ad" name="address" rows="2" maxlength="500" autocomplete="street-address"><?= e($f['address']) ?></textarea>
      <button class="btn mt" type="submit">Lưu thay đổi</button>
    </form>
  </div>

  <div class="panel panel-gap">
    <h3>Đổi mật khẩu</h3>
    <?php foreach ($loiMK as $l): ?><p class="flash err"><?= e($l) ?></p><?php endforeach; ?>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="password">
      <label for="cp">Mật khẩu hiện tại *</label>
      <?= password_field('cp', 'current_password', 'current-password', 'required') ?>
      <label for="np">Mật khẩu mới * (ít nhất 8 ký tự)</label>
      <?= password_field('np', 'new_password', 'new-password', 'minlength="8" maxlength="72" required') ?>
      <label for="np2">Xác nhận mật khẩu mới *</label>
      <?= password_field('np2', 'confirm_password', 'new-password', 'minlength="8" maxlength="72" required') ?>
      <button class="btn mt" type="submit">Đổi mật khẩu</button>
    </form>
  </div>
</section>
<?php include 'includes/footer.php'; ?>
