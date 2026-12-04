<?php
// Các hàm tiện ích hiển thị và điều hướng

/** Escape dữ liệu trước khi in ra HTML (chống XSS). */
function e($value) {
  return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Định dạng tiền (giữ tên hàm của bản cũ). */
function tien($so) {
  return number_format((float)$so, 0, ',', '.') . ' ₫';
}

/** Đường dẫn gốc của site, ví dụ '' hoặc '/noithat'. */
function base_url() {
  static $base = null;
  if ($base !== null) return $base;
  $cfg = $GLOBALS['config']['base_url'] ?? null;
  if ($cfg !== null) return $base = rtrim($cfg, '/');

  $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
  $appRoot = realpath(APP_ROOT) ?: APP_ROOT;
  $base = '';
  if ($docRoot !== '' && stripos($appRoot, $docRoot) === 0) {
    $base = str_replace('\\', '/', substr($appRoot, strlen($docRoot)));
  }
  return $base = rtrim($base, '/');
}

/** Tạo URL tuyệt đối trong site: url('cart.php') -> '/noithat/cart.php'. */
function url($path = '') {
  $path = ltrim($path, '/');
  $user = function_exists('current_user') ? current_user() : null;
  if ($user && $user['role'] === 'employee' && strpos($path, 'admin/') === 0) {
    $path = 'employee/' . substr($path, strlen('admin/'));
  }
  return base_url() . '/' . $path;
}

/** Ảnh sản phẩm: hỗ trợ cả URL ngoài (https://...) lẫn ảnh trong thư mục images/. */
function img_url($path) {
  $path = trim((string)$path);
  if ($path === '') return url('images/placeholder.svg');
  if (preg_match('#^https?://#i', $path)) return $path;
  return url(ltrim($path, '/'));
}

/** Chuyển hướng trong site rồi dừng. */
function redirect($path) {
  header('Location: ' . url($path));
  exit;
}

/**
 * Chỉ chấp nhận đường dẫn nội bộ dạng "trang.php?x=y" để chống Open Redirect.
 * Trả $fallback nếu không hợp lệ.
 */
function safe_path($path, $fallback = 'index.php') {
  $path = (string)$path;
  if (preg_match('#^[a-z0-9_\-]+\.php(\?[A-Za-z0-9_=&%\-\.]*)?$#', $path)) {
    return $path;
  }
  return $fallback;
}

/** Thông báo 1 lần (hiện ở lần tải trang kế tiếp). Loại: ok | err | info */
function flash($type, $message) {
  $_SESSION['flash'][] = ['type' => $type, 'msg' => $message];
}

function take_flashes() {
  $list = $_SESSION['flash'] ?? [];
  unset($_SESSION['flash']);
  return $list;
}

/** Lấy chuỗi từ $_POST, đã trim, giới hạn độ dài. */
function post_str($key, $max = 1000) {
  $v = isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
  return mb_substr($v, 0, $max);
}

function post_int($key, $default = 0) {
  return isset($_POST[$key]) && is_numeric($_POST[$key]) ? (int)$_POST[$key] : $default;
}

/** Hiển thị trang lỗi đơn giản theo giao diện site rồi dừng. */
function abort_page($code, $title, $message) {
  http_response_code($code);
  $tieuDe = $title;
  include APP_ROOT . '/includes/header.php';
  echo '<section class="container narrow center"><h2>' . e($title) . '</h2><p>' . e($message) . '</p>'
     . '<p class="mt"><a class="btn" href="' . e(url('index.php')) . '">Về trang chủ</a></p></section>';
  include APP_ROOT . '/includes/footer.php';
  exit;
}

/** Nhãn tiếng Việt cho trạng thái đơn hàng. */
function order_status_label($status) {
  $map = [
    'pending'    => 'Chờ xử lý',
    'processing' => 'Đang xử lý',
    'shipped'    => 'Đang giao',
    'delivered'  => 'Đã giao',
    'cancelled'  => 'Đã hủy',
  ];
  return $map[$status] ?? $status;
}

/** Định dạng ngày giờ từ chuỗi DATETIME: 31/10/2026 14:05 */
function ngay_gio($value) {
  $t = strtotime((string)$value);
  return $t ? date('d/m/Y H:i', $t) : '';
}

/**
 * Ô nhập mật khẩu có nút hiện/ẩn (nút do js/main.js bật lên; khi tắt JS ô vẫn dùng bình thường).
 * $attrs: chuỗi thuộc tính HTML đã được escape/tin cậy, ví dụ 'minlength="8" required'.
 */
function password_field($id, $name, $autocomplete, $attrs = '') {
  return '<div class="pw-field" data-pw-field>'
    . '<input id="' . e($id) . '" type="password" name="' . e($name) . '" autocomplete="' . e($autocomplete) . '" ' . $attrs . '>'
    . '<button type="button" class="pw-toggle" data-pw-toggle hidden aria-label="Hiện mật khẩu" aria-pressed="false" title="Hiện mật khẩu">'
    . '<svg class="pw-eye" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>'
    . '<svg class="pw-eye-off" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.1 10.1 0 0 1 12 19c-6.4 0-10-7-10-7a18.5 18.5 0 0 1 5.06-5.94M9.9 4.24A9.1 9.1 0 0 1 12 5c6.4 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19M14.12 14.12a3 3 0 1 1-4.24-4.24"/><path d="M1 1l22 22"/></svg>'
    . '</button></div>';
}

/**
 * Icon SVG nội tuyến (nét vẽ theo màu chữ hiện tại - currentColor).
 * Tên hợp lệ: pencil (sửa), trash (xóa), dots (3 chấm), eye (xem),
 *             eye-off (ẩn), user-plus (tạo tài khoản), user-check (kích hoạt),
 *             user-x (ngừng hoạt động), key (đặt lại mật khẩu).
 */
function icon($name, $size = 18) {
  static $paths = [
    'pencil'  => '<path d="M17 3a2.83 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/>',
    'trash'   => '<path d="M3 6h18"/><path d="M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/>',
    'dots'    => '<circle cx="5" cy="12" r="1.8" fill="currentColor" stroke="none"/><circle cx="12" cy="12" r="1.8" fill="currentColor" stroke="none"/><circle cx="19" cy="12" r="1.8" fill="currentColor" stroke="none"/>',
    'eye'     => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    'eye-off' => '<path d="M17.94 17.94A10.1 10.1 0 0 1 12 19c-6.4 0-10-7-10-7a18.5 18.5 0 0 1 5.06-5.94M9.9 4.24A9.1 9.1 0 0 1 12 5c6.4 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19M14.12 14.12a3 3 0 1 1-4.24-4.24"/><path d="M1 1l22 22"/>',
    'user-plus' => '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>',
    'user-check' => '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="m16 11 2 2 4-4"/>',
    'user-x' => '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="m17 9 5 5m0-5-5 5"/>',
    'key' => '<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/>',
  ];
  if (!isset($paths[$name])) return '';
  $size = (int)$size;
  return '<svg class="wn-icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
       . 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[$name] . '</svg>';
}
