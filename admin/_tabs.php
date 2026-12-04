<?php
/** Thanh tiêu đề + tab của khu vực quản trị (giống Webnoithat). Gọi sau khi include header. */
function admin_area_path($path) {
  if (($GLOBALS['admin']['role'] ?? '') === 'employee' && strpos($path, 'admin/') === 0) {
    return 'employee/' . substr($path, 6);
  }
  return $path;
}

function admin_area_url($path) {
  return url(admin_area_path($path));
}

function admin_area_redirect($path) {
  redirect(admin_area_path($path));
}

function admin_tabs($active) {
  // Danh mục / Lịch sử sản phẩm nằm trong chức năng Sản phẩm; Lịch sử đơn hàng nằm trong chức năng Đơn hàng
  $gop = ['categories' => 'products', 'history' => 'products', 'order_history' => 'orders'];
  $active = $gop[$active] ?? $active;
  $tabs = [
    'statistics' => ['Thống kê', 'admin/statistics.php'],
    'customers' => ['Khách hàng', 'admin/customers.php'],
    'employees' => ['Nhân viên', 'admin/employees.php'],
    'products' => ['Sản phẩm', 'admin/products.php'],
    'receipts' => ['Đơn đặt hàng', 'admin/purchase-orders.php'],
    'orders'   => ['Đơn hàng', 'admin/orders.php'],
    'sales'    => ['Lịch sử bán', 'admin/sales.php'],
    'banners' => ['Banner', 'admin/banners.php'],
    'shipping' => ['Phí vận chuyển', 'admin/shipping.php'],
    'reviews' => ['Phản hồi đánh giá', 'admin/reviews.php'],
  ];
  $permissions = [
    'employees' => 'employees.manage',
    'products' => 'products.view',
    'banners' => 'content.manage',
    'shipping' => 'content.manage',
    'receipts' => 'receipts.manage',
    'orders' => 'orders.view',
    'statistics' => 'sales.view',
    'reviews' => 'reviews.manage',
    'customers' => 'customers.view',
    'sales' => 'sales.view',
  ];
  $tabs = array_filter($tabs, function ($key) use ($permissions) {
    return can($permissions[$key]);
  }, ARRAY_FILTER_USE_KEY);
  echo '<h1 class="wn-title">Trang Quản Trị</h1><div class="wn-tabs">';
  foreach ($tabs as $key => [$label, $href]) {
    echo '<a href="' . e(admin_area_url($href)) . '" class="' . ($key === $active ? 'active' : '') . '">' . e($label) . '</a>';
  }
  echo '</div>';
  admin_bank_alerts();
}

/**
 * Thanh "Chờ xác nhận chuyển khoản (N)" bên phải trang. Bấm vào thì xổ danh sách các đơn (hiện 5 đơn, nhiều hơn thì cuộn).
 * Đơn mới xuất hiện thì có thông báo 3 giây và số tăng lên (js/main.js tự hỏi admin/bank-pending.php định kỳ).
 * Chỉ hiện cho người có quyền xử lý đơn hàng.
 */
function admin_bank_alerts() {
  if (!can('orders.manage')) return;
  try { $ds = payment_bank_pending_orders(); } catch (Throwable $ex) { error_log('admin_bank_alerts: ' . $ex->getMessage()); return; }
  echo '<div class="wn-bank-alerts" data-bank-alerts data-endpoint="' . e(url('admin/bank-pending.php')) . '">';
  echo '<button type="button" class="wn-bank-bar" aria-expanded="false" aria-controls="wn-bank-list"' . ($ds ? '' : ' hidden') . '><span>Chờ xác nhận thanh toán</span> <b class="wn-bank-count" data-bank-count>' . count($ds) . '</b></button>';
  echo '<div class="wn-bank-list" id="wn-bank-list" data-bank-list hidden>';
  foreach ($ds as $d) {
    echo '<a class="wn-bank-item" href="' . e(url('admin/order.php?id=' . (int)$d['id'])) . '" data-id="' . (int)$d['id'] . '">'
      . '<b>Đơn ' . e($d['order_code']) . '</b> · ' . e(tien($d['total_amount'])) . payment_pending_note($d) . '<br>'
      . '<small>' . e($d['recipient_name']) . ' · ' . e(ngay_gio($d['created_at'])) . '</small></a>';
  }
  echo '<div class="wn-bank-empty"' . ($ds ? ' hidden' : '') . '>Không có đơn nào chờ xác nhận.</div>';
  echo '</div>';
  echo '<div class="wn-bank-toast" data-bank-toast role="status" aria-live="polite" hidden></div>';
  echo '</div>';
}

/** Các trạng thái đơn hàng hợp lệ. */
function admin_order_statuses() {
  return ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];
}

function admin_employee_statuses() {
  return [
    'active' => 'Đang làm việc',
    'on_leave' => 'Đang nghỉ phép',
    'onboarding' => 'Thử việc',
    'inactive' => 'Đã nghỉ việc',
  ];
}

function admin_employee_status_label($status) {
  $statuses = admin_employee_statuses();
  return $statuses[$status] ?? 'Không xác định';
}

/** Gắn danh sách sản phẩm (kèm ảnh) vào từng đơn bằng 1 truy vấn. */
function admin_attach_items(array $orders) {
  if (!$orders) return $orders;
  $ids = array_map(function ($o) { return (int)$o['id']; }, $orders);
  $marks = implode(',', array_fill(0, count($ids), '?'));
  $rows = db_all(
    "SELECT oi.*, p.name, p.image FROM order_items oi
     LEFT JOIN products p ON p.id = oi.product_id
     WHERE oi.order_id IN ($marks) ORDER BY oi.id", $ids);
  $by = [];
  foreach ($rows as $r) { $by[(int)$r['order_id']][] = $r; }
  foreach ($orders as &$o) { $o['items'] = $by[(int)$o['id']] ?? []; }
  unset($o);
  return $orders;
}

/**
 * Đổi trạng thái đơn. Quy tắc nghiệp vụ:
 *  - Chỉ đi tới, không quay lại bước trước (xem order_status_transitions()):
 *      Chờ xử lý -> Đang xử lý -> Đang giao -> Đã giao
 *      Chờ xử lý / Đang xử lý / Đang giao -> Đã hủy
 *  - Đơn đã giao / đã hủy là trạng thái kết thúc, không đổi nữa.
 *  - Khi hủy đơn: hoàn lại tồn kho đúng một lần (làm trong cùng transaction).
 * Trả về [true|false, thông báo].
 */
function admin_set_order_status($orderId, $new, $cancelReason = null) {
  if (!in_array($new, admin_order_statuses(), true)) return [false, 'Trạng thái không hợp lệ.'];
  if ($new === 'cancelled' && $cancelReason === null) {
    return [false, 'Hủy đơn cần nhập lý do. Hãy dùng nút "Hủy đơn hàng" ở trang chi tiết đơn.'];
  }
  if ($new === 'cancelled' && !is_admin()) return [false, 'Chỉ quản trị viên mới được hủy đơn hàng.'];
  $pdo = db();
  ensure_payment_table();
  $pdo->beginTransaction();
  try {
    $o = db_one('SELECT id, status, payment_method FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
    if (!$o) { $pdo->rollBack(); return [false, 'Không tìm thấy đơn hàng.']; }
    if ($o['status'] === $new) { $pdo->rollBack(); return [true, 'Trạng thái không thay đổi.']; }
    if (!order_next_statuses($o['status'])) {
      $pdo->rollBack();
      return [false, 'Đơn hàng đã giao hoặc đã hủy, không thể đổi trạng thái.'];
    }
    if (!order_can_transition($o['status'], $new)) {
      $pdo->rollBack();
      return [false, 'Không thể chuyển từ "' . order_status_label($o['status']) . '" sang "' . order_status_label($new) . '". Trạng thái đơn hàng chỉ được chuyển tiếp, không quay lại bước trước.'];
    }
    $hoan = false;
    if ($new !== 'cancelled' && in_array($o['payment_method'], ['card', 'bank', 'store'], true)) {
      $p = db_one('SELECT status FROM payments WHERE order_id = ?', [$orderId]);
      if (!$p || $p['status'] !== 'paid') {
        $pdo->rollBack();
        return [false, $o['payment_method'] === 'bank'
          ? 'Đơn chuyển khoản chưa được xác nhận đã nhận tiền, chưa thể xử lý/giao hàng. Hãy bấm "Xác nhận đã nhận tiền" trước.'
          : ($o['payment_method'] === 'store'
            ? 'Đơn chưa nhận được tiền cọc tại cửa hàng, chưa thể xử lý/giao hàng. Hãy bấm "Xác nhận đã nhận tiền cọc" trước.'
            : 'Đơn thanh toán bằng thẻ chưa được thanh toán, chưa thể xử lý/giao hàng.')];
      }
    }
    if ($new === 'cancelled') {
      $hoan = payment_on_cancel($orderId);
      foreach (db_all('SELECT product_id, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL', [$orderId]) as $it) {
        db_run('UPDATE products SET stock = stock + ? WHERE id = ?', [(int)$it['quantity'], (int)$it['product_id']]);
      }
    }
    if ($new === 'delivered') order_fill_missing_cost($orderId);   // lúc đặt chưa có giá vốn thì chốt khi giao
    db_run('UPDATE orders SET status = ?, delivered_at = CASE WHEN ? = \'delivered\' THEN NOW() ELSE delivered_at END WHERE id = ?', [$new, $new, $orderId]);
    if ($new === 'cancelled') db_run("UPDATE orders SET cancel_reason = ?, cancelled_by = 'admin' WHERE id = ?", [$cancelReason, $orderId]);
    $u = current_user();
    order_history_log($orderId, $o['status'], $new, ($u && $u['role'] === 'employee') ? 'employee' : 'admin', $new === 'cancelled' ? $cancelReason : null);
    $pdo->commit();
    if ($new === 'cancelled') $guiMail = order_cancel_notify($orderId, 'admin');
    if ($new === 'delivered') payment_balance_notify($orderId);
    return [true, 'Đã cập nhật trạng thái đơn hàng.' . ($new === 'cancelled' ? ' Tồn kho đã được hoàn lại.' . ($hoan ? ' Đã hoàn tiền về thẻ khách.' : '') . (!empty($guiMail) ? ' Đã gửi email báo hủy cho khách.' : ' (Chưa gửi được email cho khách, xem storage/mail_errors.log.)') : '')];
  } catch (Exception $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('admin_set_order_status: ' . $ex->getMessage());
    return [false, 'Lỗi khi cập nhật trạng thái.'];
  }
}
