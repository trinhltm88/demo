<?php
require 'includes/bootstrap.php';

// Chỉ đăng xuất qua POST có token CSRF (link GET có thể bị trang khác lợi dụng)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  redirect('index.php');
}
logout_user();
flash('ok', 'Bạn đã đăng xuất.');
redirect('index.php');
