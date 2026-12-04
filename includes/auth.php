<?php
// Đăng nhập / phân quyền dựa trên session (thay cho JWT của bản React)

/**
 * Người dùng hiện tại (đọc lại từ DB mỗi request để quyền luôn mới nhất:
 * nếu admin bị hạ quyền hoặc tài khoản bị xóa thì có hiệu lực ngay).
 */
function current_user() {
  static $loaded = false, $user = null;
  if ($loaded) return $user;
  $loaded = true;

  if (empty($_SESSION['user_id'])) return null;
  $user = db_one(
    "SELECT u.id, u.username, u.email, u.full_name, u.phone, u.address, u.role,
            u.is_active, u.must_change_password
     FROM users u
     WHERE u.id = ?
       AND u.is_active = 1
       AND (u.role <> 'employee' OR EXISTS (
         SELECT 1 FROM employees e WHERE e.user_id = u.id AND e.status <> 'inactive'
       ))",
    [(int)$_SESSION['user_id']]
  );
  if (!$user) {
    unset($_SESSION['user_id']);   // tài khoản không còn tồn tại
  }
  return $user;
}

function is_admin() {
  $u = current_user();
  return $u !== null && $u['role'] === 'admin';
}

/** Quyền tập trung cho khu vực quản trị và cổng nhân viên. */
function can($permission) {
  $user = current_user();
  if (!$user) return false;
  if ($user['role'] === 'admin') return true;
  if ($user['role'] !== 'employee') return false;

  $employeePermissions = [
    'employee.home',
    'products.view', 'products.manage',
    'categories.view',
    'orders.view', 'orders.manage',
    'customers.view',
    'reviews.manage',
    'contacts.view', 'contacts.read',
  ];
  return in_array($permission, $employeePermissions, true);
}

/** Bắt buộc capability; khách chưa đăng nhập được chuyển tới trang đăng nhập. */
function require_perm($permission) {
  $user = current_user();
  if (!$user) {
    flash('info', 'Vui lòng đăng nhập để tiếp tục.');
    redirect('employee/login.php');
  }
  if (!can($permission)) {
    abort_page(403, 'Không có quyền truy cập', 'Tài khoản của bạn không được phép thực hiện thao tác này.');
  }
  return $user;
}

/** Ghi nhận đăng nhập: chống session fixation + gộp giỏ hàng khách vào tài khoản. */
function login_user(array $user) {
  session_regenerate_id(true);
  $_SESSION['user_id'] = (int)$user['id'];
  csrf_rotate();
  cart_merge_guest((int)$user['id']);
}

function logout_user() {
  $_SESSION = [];
  session_regenerate_id(true);
  csrf_rotate();
}

/** Bắt buộc đăng nhập; nếu chưa thì chuyển sang login và quay lại trang $back sau đó. */
function require_login($back = 'index.php') {
  $user = current_user();
  if ($user) {
    if (!empty($user['must_change_password']) && safe_path($back) !== 'change-password.php') {
      redirect('change-password.php');
    }
    return $user;
  }
  flash('info', 'Vui lòng đăng nhập để tiếp tục.');
  redirect('login.php?redirect=' . rawurlencode(safe_path($back)));
}

/**
 * Bắt buộc quyền admin – gọi ở ĐẦU mỗi trang quản trị (qua admin/_guard.php).
 *  - Chưa đăng nhập  -> chuyển sang trang đăng nhập
 *  - Không phải admin -> 403
 */
function require_admin() {
  $u = current_user();
  if (!$u) {
    flash('info', 'Vui lòng đăng nhập bằng tài khoản quản trị.');
    redirect('employee/login.php');
  }
  if ($u['role'] !== 'admin') {
    abort_page(403, 'Không có quyền truy cập', 'Trang này chỉ dành cho quản trị viên.');
  }
  return $u;
}

/** Giới hạn đăng nhập sai: tối đa 5 lần / 15 phút cho mỗi tài khoản + IP. */
function login_throttle_key($login) {
  return 'login_fail_' . sha1(mb_strtolower($login) . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
}

function login_is_locked($login) {
  $row = db_one('SELECT attempts, last_attempt FROM login_attempts WHERE throttle_key = ?', [login_throttle_key($login)]);
  return $row && (int)$row['attempts'] >= 5 && strtotime($row['last_attempt']) > time() - 900;
}

function login_record_failure($login) {
  db_run(
    'INSERT INTO login_attempts (throttle_key, attempts, last_attempt) VALUES (?, 1, NOW())
     ON DUPLICATE KEY UPDATE
       attempts = IF(last_attempt < NOW() - INTERVAL 15 MINUTE, 1, attempts + 1),
       last_attempt = NOW()',
    [login_throttle_key($login)]
  );
}

function login_clear_failures($login) {
  db_run('DELETE FROM login_attempts WHERE throttle_key = ?', [login_throttle_key($login)]);
}
