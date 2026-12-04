<?php
/**
 * BẮT BUỘC require ở dòng đầu tiên của MỌI trang trong thư mục admin/:
 *     require __DIR__ . '/_guard.php';
 * - Nạp bootstrap (session + CSRF tự động cho mọi POST)
 * - Kiểm tra quyền theo role ở mỗi request; trang chưa cấp quyền chỉ admin được vào
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$isEmployeePortal = preg_match('#(?:^|/)employee/#', $scriptName) === 1;
$admin = current_user();
if (!$admin) {
  flash('info', 'Vui lòng đăng nhập bằng tài khoản nhân viên / quản trị.');
  redirect('employee/login.php');
}
if ($admin && !empty($admin['must_change_password'])) {
  redirect('change-password.php');
}
if ($isEmployeePortal && $admin['role'] !== 'employee') {
  abort_page(403, 'Không có quyền truy cập', 'Trang này không dành cho tài khoản của bạn.');
}
if ($admin['role'] === 'employee' && !$isEmployeePortal) {
  abort_page(403, 'Không có quyền truy cập', 'Tài khoản nhân viên chỉ được truy cập khu vực Employee.');
}
$pagePermissions = [
  'index.php' => 'employee.home',
  'orders.php' => 'orders.view',
  'order.php' => 'orders.view',
  'bank-pending.php' => 'orders.manage',
  'contacts.php' => 'contacts.view',
  'products.php' => 'products.view',
  'product-form.php' => 'products.manage',
  'categories.php' => 'categories.view',
  'customers.php' => 'customers.view',
  'customer.php' => 'customers.view',
  'reviews.php' => 'reviews.manage',
];
$page = basename($scriptName);
if (isset($pagePermissions[$page])) {
  require_perm($pagePermissions[$page]);
} elseif (!is_admin() || $isEmployeePortal) {
  abort_page(403, 'Không có quyền truy cập', 'Trang này chỉ dành cho quản trị viên.');
}

// Không cho trình duyệt/proxy lưu cache trang quản trị
header('Cache-Control: no-store, private');
