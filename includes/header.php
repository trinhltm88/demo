<?php
$soLuong = cart_count();
$nguoiDung = current_user();
$trangHienTai = basename($_SERVER['SCRIPT_NAME']);
// Trang trong khu quản trị / nhân viên trùng tên với trang ngoài (vd admin/orders.php và orders.php): thêm tiền tố thư mục để không làm menu chính sáng nhầm.
if (preg_match('#/(admin|employee)/[^/]*$#', str_replace('\\', '/', $_SERVER['SCRIPT_NAME']), $m)) { $trangHienTai = $m[1] . '/' . $trangHienTai; }
$active = function ($file) use ($trangHienTai) { return $trangHienTai === $file ? ' class="active"' : ''; };
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="light">
  <title><?= e($tieuDe ?? 'FELIX') ?> | FELIX</title>
  <link rel="stylesheet" href="<?= e(url('css/style.css')) ?>?v=<?= (int)@filemtime(APP_ROOT . '/css/style.css') ?>">
  <script src="<?= e(url('js/main.js')) ?>?v=<?= (int)@filemtime(APP_ROOT . '/js/main.js') ?>" defer></script>
</head>
<body>
<header>
  <a href="<?= e(url('index.php')) ?>" class="logo" aria-label="Felix - Trang chủ">
    <span class="logo-mark"><img src="<?= e(url('images/logo-felix.png')) ?>" alt=""></span>
    <span class="logo-text" aria-hidden="true">FELIX</span>
  </a>
  <nav>
    <a href="<?= e(url('index.php')) ?>"<?= $active('index.php') ?>>Trang chủ</a>
    <a href="<?= e(url('products.php')) ?>"<?= $active('products.php') ?>>Sản phẩm</a>
    <a href="<?= e(url('blog.php')) ?>"<?= $active('blog.php') ?>>Tin tức</a>
    <a href="<?= e(url('contact.php')) ?>"<?= $active('contact.php') ?>>Liên hệ</a>
    <?php if ($nguoiDung): ?>
      <a href="<?= e(url('orders.php')) ?>"<?= $active('orders.php') ?>>Đơn hàng</a>
      <?php if (in_array($nguoiDung['role'], ['admin', 'employee'], true)): ?>
        <a href="<?= e(url($nguoiDung['role'] === 'admin' ? 'admin/orders.php' : 'employee/index.php')) ?>"><?= $nguoiDung['role'] === 'employee' ? 'Employee' : 'Quản trị' ?></a>
      <?php endif; ?>
    <?php endif; ?>
  </nav>
  <div class="account">
    <a href="<?= e(url('favorites.php')) ?>" class="favorite-nav-link<?= $trangHienTai === 'favorites.php' ? ' active' : '' ?>" aria-label="Sản phẩm yêu thích" title="Sản phẩm yêu thích">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8l1.1 1.1L12 21l7.8-7.5 1.1-1.1a5.5 5.5 0 0 0-.1-7.8z"/></svg>
    </a>
    <a href="<?= e(url('cart.php')) ?>" class="cart-icon-link<?= $trangHienTai === 'cart.php' ? ' active' : '' ?>" aria-label="Giỏ hàng (<?= (int)$soLuong ?> sản phẩm)" title="Giỏ hàng">
      <svg class="cart-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M3 4h2l2.2 11.2a2 2 0 0 0 2 1.6h8.9a2 2 0 0 0 1.9-1.4L22 8H6"></path>
        <circle cx="10" cy="21" r="1"></circle>
        <circle cx="18" cy="21" r="1"></circle>
      </svg>
      <span class="cart-count"><?= (int)$soLuong ?></span>
    </a>
    <?php if ($nguoiDung): ?>
      <a href="<?= e(url('profile.php')) ?>" class="account-name<?= $trangHienTai === 'profile.php' ? ' active' : '' ?>" title="Tài khoản của tôi">Xin chào, <b><?= e($nguoiDung['full_name'] ?: $nguoiDung['username']) ?></b></a>
      <form method="post" action="<?= e(url('logout.php')) ?>" class="inline">
        <?= csrf_field() ?>
        <button type="submit" class="link-btn">Đăng xuất</button>
      </form>
    <?php else: ?>
      <a href="<?= e(url('login.php')) ?>">Đăng nhập</a>
      <a href="<?= e(url('register.php')) ?>" class="btn-small">Đăng ký</a>
    <?php endif; ?>
<?php $thongBao = take_flashes(); if ($thongBao): ?>
<div class="toast-stack" role="status" aria-live="polite">
  <?php foreach ($thongBao as $f): ?>
    <div class="toast toast-<?= e($f['type']) ?>">
      <div class="toast-msg">
        <?= e($f['msg']) ?>
        <?php if ($f['type'] === 'ok' && strpos($f['msg'], 'vào giỏ hàng') !== false): ?>
          · <a href="<?= e(url('cart.php')) ?>">Xem giỏ hàng</a>
        <?php endif; ?>
      </div>
      <button type="button" class="toast-close" data-toast-close aria-label="Đóng thông báo">&times;</button>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
  </div>
</header>
