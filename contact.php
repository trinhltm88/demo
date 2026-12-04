<?php
require 'includes/bootstrap.php';
$tieuDe = 'Liên hệ';
$u = current_user();
$f = ['ten' => $u['full_name'] ?? '', 'email' => $u['email'] ?? '', 'noidung' => ''];
$loi = [];

// Khi người dùng bấm Gửi: lưu vào bảng contacts
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $f = ['ten' => post_str('ten', 100), 'email' => post_str('email', 100), 'noidung' => post_str('noidung', 2000)];
  if ($f['ten'] === '') $loi[] = 'Vui lòng nhập họ tên.';
  if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $loi[] = 'Email không hợp lệ.';
  if ($f['noidung'] === '') $loi[] = 'Vui lòng nhập nội dung.';

  if (!$loi) {
    db_run('INSERT INTO contacts (user_id, name, email, message) VALUES (?, ?, ?, ?)',
      [$u['id'] ?? null, $f['ten'], $f['email'], $f['noidung']]);
    flash('ok', 'Cảm ơn ' . $f['ten'] . '! Chúng tôi sẽ liên hệ với bạn sớm.');
    redirect('contact.php');
  }
}
include 'includes/header.php';
?>
<section class="container narrow">
  <h2 class="center">Liên hệ với chúng tôi</h2>
  <?php foreach ($loi as $l): ?><p class="flash err"><?= e($l) ?></p><?php endforeach; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label for="ten">Họ tên</label>
    <input id="ten" type="text" name="ten" value="<?= e($f['ten']) ?>" maxlength="100" required>
    <label for="email">Email</label>
    <input id="email" type="email" name="email" value="<?= e($f['email']) ?>" maxlength="100" required>
    <label for="noidung">Nội dung</label>
    <textarea id="noidung" name="noidung" rows="5" maxlength="2000" required><?= e($f['noidung']) ?></textarea>
    <button class="btn mt" type="submit">Gửi</button>
  </form>
</section>
<?php include 'includes/footer.php'; ?>
