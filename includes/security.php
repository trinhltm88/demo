<?php
// Session an toàn, header bảo mật và chống CSRF

function send_security_headers() {
  header('X-Frame-Options: SAMEORIGIN');            // chống clickjacking
  header('X-Content-Type-Options: nosniff');
  header('Referrer-Policy: same-origin');
  header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https://images.unsplash.com; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'self'; base-uri 'self'");
}

function start_secure_session() {
  if (session_status() === PHP_SESSION_ACTIVE) return;
  ini_set('session.use_strict_mode', '1');
  ini_set('session.use_only_cookies', '1');
  session_name('CASASESSID');
  session_set_cookie_params([
    'lifetime' => 0,
    'path'     => base_url() === '' ? '/' : base_url() . '/',
    'secure'   => !empty($GLOBALS['config']['secure_cookie']),
    'httponly' => true,      // JavaScript không đọc được cookie phiên
    'samesite' => 'Lax',     // lớp chống CSRF thứ 2
  ]);
  session_start();
}

/** Token CSRF của phiên hiện tại (tạo mới nếu chưa có). */
function csrf_token() {
  if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
  }
  return $_SESSION['csrf_token'];
}

/** In ô ẩn chứa token – đặt trong MỌI <form method="post">. */
function csrf_field() {
  return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Đổi token mới (gọi sau khi đăng nhập / đăng xuất). */
function csrf_rotate() {
  $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/** Gọi tự động trong bootstrap cho mọi request POST. */
function csrf_verify_or_die() {
  // Tổng dung lượng tải lên vượt post_max_size: PHP bỏ trống cả $_POST nên token cũng mất
  if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH']) && (int)$_SERVER['CONTENT_LENGTH'] > 0) {
    abort_page(413, 'Dữ liệu tải lên quá lớn',
      'Tổng dung lượng ảnh vượt giới hạn của máy chủ (post_max_size trong php.ini). Vui lòng chọn ít ảnh hơn hoặc ảnh nhẹ hơn.');
  }
  $sent = $_POST['csrf_token'] ?? '';
  $real = $_SESSION['csrf_token'] ?? '';
  if (!is_string($sent) || $real === '' || !hash_equals($real, $sent)) {
    abort_page(419, 'Phiên làm việc đã hết hạn',
      'Biểu mẫu không hợp lệ hoặc đã hết hạn. Vui lòng tải lại trang và thử lại.');
  }
}
