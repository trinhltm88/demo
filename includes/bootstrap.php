<?php
/**
 * File khởi động chung (thay cho includes/data.php cũ).
 * Mọi trang đều include file này ĐẦU TIÊN:
 *   - nạp cấu hình, bật session an toàn, gửi header bảo mật
 *   - kết nối MySQL (PDO)
 *   - TỰ ĐỘNG kiểm tra CSRF cho mọi request POST
 */

define('APP_ROOT', dirname(__DIR__));
$GLOBALS['config'] = require APP_ROOT . '/config.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');
mb_internal_encoding('UTF-8');

if (!empty($GLOBALS['config']['debug'])) {
  ini_set('display_errors', '1');
  error_reporting(E_ALL);
} else {
  ini_set('display_errors', '0');
}

require __DIR__ . '/helpers.php';
require __DIR__ . '/db.php';
require __DIR__ . '/security.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/password_reset.php';
require __DIR__ . '/cart.php';
require __DIR__ . '/orders.php';
require __DIR__ . '/payment.php';
require __DIR__ . '/address.php';
require __DIR__ . '/shipping.php';
require __DIR__ . '/materials.php';
require __DIR__ . '/catalog_history.php';
require __DIR__ . '/migrations.php';
require __DIR__ . '/product_images.php';
require __DIR__ . '/receipts.php';
require __DIR__ . '/purchase_orders.php';
require __DIR__ . '/product_history.php';
require __DIR__ . '/revenue.php';
require __DIR__ . '/content.php';

send_security_headers();
start_secure_session();

// Bảo vệ CSRF tập trung: không form POST nào lọt qua nếu thiếu token hợp lệ
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_verify_or_die();
}

run_category_products_migration();
run_sofa_product_migration();
run_sofa_product_images_migration();
run_shelf_product_image_migration();
run_cabinet_product_images_migration();
run_table_product_images_migration();
run_chair_product_images_migration();
run_decor_product_images_migration();
run_bedroom_product_images_migration();
run_product_gallery_migration();
run_stock_receipts_migration();
run_receipt_unit_price_migration();
run_product_active_migration();
run_product_history_migration();
run_order_delivered_at_migration();
run_order_item_cost_migration();
run_employee_management_migration();
run_employee_accounts_migration();
run_employee_profile_fields_migration();
run_admin_features_migration();
run_employee_first_login_scope_migration();
run_order_history_migration();
run_admin_content_migration();
run_short_order_codes_migration();
run_product_reviews_migration();
run_order_deposit_migration();
run_shipping_migration();

if (basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'change-password.php' && !empty($_SESSION['user_id'])) {
  $authenticatedUser = current_user();
  if ($authenticatedUser && !empty($authenticatedUser['must_change_password'])) {
    redirect('change-password.php');
  }
}
