<?php
/**
 * Nghiệp vụ đơn hàng phía khách hàng.
 */

/**
 * Các đường chuyển trạng thái đơn hàng hợp lệ (chỉ đi tới, không quay lại):
 *   Chờ xử lý -> Đang xử lý -> Đang giao -> Đã giao
 *   Chờ xử lý / Đang xử lý / Đang giao -> Đã hủy
 * Đã giao và Đã hủy là trạng thái kết thúc.
 */
function order_status_transitions() {
  return [
    'pending'    => ['processing', 'cancelled'],
    'processing' => ['shipped', 'cancelled'],
    'shipped'    => ['delivered', 'cancelled'],   // hủy khi giao thất bại hoặc khách từ chối nhận
    'delivered'  => [],
    'cancelled'  => [],
  ];
}

/** Danh sách trạng thái được phép chuyển tới từ $status. */
function order_next_statuses($status) {
  $map = order_status_transitions();
  return isset($map[$status]) ? $map[$status] : [];
}

/** Có được chuyển từ $from sang $to hay không. */
function order_can_transition($from, $to) {
  return in_array($to, order_next_statuses($from), true);
}

/** Các trạng thái mà khách hàng còn được tự hủy đơn. */
function order_customer_cancellable_statuses() {
  return ['pending', 'processing'];
}

/** Khách có thể hủy đơn đang ở trạng thái $status hay không. */
function order_customer_can_cancel($status) {
  return in_array($status, order_customer_cancellable_statuses(), true);
}

/**
 * Khách hàng tự hủy đơn của chính mình. Quy tắc:
 *  - Chỉ hủy được đơn thuộc tài khoản của mình.
 *  - Chỉ hủy được khi đơn ở trạng thái Chờ xử lý (pending) hoặc Đang xử lý (processing).
 *    Từ Đang giao (shipped) trở đi thì phải liên hệ cửa hàng.
 *  - Bắt buộc nhập lý do hủy (lưu vào cột cancel_reason).
 *  - Hoàn lại tồn kho đúng một lần, trong cùng transaction với việc đổi trạng thái.
 * Trả về [true|false, thông báo].
 */
function customer_cancel_order($orderId, $userId, $reason) {
  $reason = trim((string)$reason);
  if (mb_strlen($reason) < 5) {
    return [false, 'Vui lòng nhập lý do hủy đơn (tối thiểu 5 ký tự).'];
  }
  $reason = mb_substr($reason, 0, 500);

  $pdo = db();
  ensure_payment_table();
  $pdo->beginTransaction();
  try {
    // Khóa dòng đơn hàng để tránh hủy hai lần hoặc xung đột với admin đổi trạng thái
    $o = db_one('SELECT id, status FROM orders WHERE id = ? AND user_id = ? FOR UPDATE', [$orderId, $userId]);
    if (!$o) {
      $pdo->rollBack();
      return [false, 'Không tìm thấy đơn hàng.'];
    }
    if ($o['status'] === 'cancelled') {
      $pdo->rollBack();
      return [false, 'Đơn hàng này đã được hủy trước đó.'];
    }
    if (!order_customer_can_cancel($o['status'])) {
      $pdo->rollBack();
      return [false, 'Đơn hàng đang được giao hoặc đã giao nên không thể tự hủy. Vui lòng liên hệ cửa hàng để được hỗ trợ.'];
    }

    // Hoàn lại tồn kho cho từng sản phẩm trong đơn
    foreach (db_all('SELECT product_id, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL', [$orderId]) as $it) {
      db_run('UPDATE products SET stock = stock + ? WHERE id = ?', [(int)$it['quantity'], (int)$it['product_id']]);
    }
    db_run("UPDATE orders SET status = 'cancelled', cancel_reason = ?, cancelled_by = 'customer' WHERE id = ? AND status IN ('pending', 'processing')", [$reason, $orderId]);
    order_history_log($orderId, $o['status'], 'cancelled', 'customer', $reason, (int)$userId, null);
    $hoan = payment_on_cancel($orderId);

    $pdo->commit();
    order_cancel_notify($orderId, 'customer');   // email xác nhận hủy (gửi lỗi không ảnh hưởng kết quả)
    return [true, 'Đã hủy đơn hàng thành công.' . ($hoan ? ' Số tiền đã thanh toán sẽ được hoàn lại về thẻ.' : '')];
  } catch (Exception $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('customer_cancel_order: ' . $ex->getMessage());
    return [false, 'Có lỗi khi hủy đơn hàng. Vui lòng thử lại.'];
  }
}

/** Lý do hủy có sẵn khi admin hủy đơn: khóa => [nhãn, có bắt buộc ghi chú không]. */
function admin_cancel_reasons() {
  return [
    'out_of_stock'  => ['Hết hàng / không đủ hàng để giao', false],
    'unreachable'   => ['Không liên lạc được với khách', false],
    'bad_address'   => ['Địa chỉ sai hoặc ngoài khu vực giao hàng', false],
    'customer_msg'  => ['Đã nhắn tin với khách, khách đồng ý hủy', true],
    'customer_call' => ['Khách yêu cầu hủy qua điện thoại', false],
    'suspicious'    => ['Nghi ngờ đơn không hợp lệ', false],
    'other'         => ['Lý do khác', true],
  ];
}

/** Ghép lý do + ghi chú thành chuỗi lưu vào orders.cancel_reason. Trả về [chuỗi|null, lỗi|null]. */
function admin_cancel_reason_text($key, $note) {
  $all = admin_cancel_reasons();
  if (!isset($all[$key])) return [null, 'Vui lòng chọn lý do hủy đơn.'];
  $note = trim(preg_replace('/\s+/u', ' ', (string)$note));
  if ($all[$key][1] && mb_strlen($note) < 5) {
    return [null, $key === 'customer_msg'
      ? 'Vui lòng ghi chú nội dung đã nhắn với khách (kênh nhắn tin, khách trả lời gì), tối thiểu 5 ký tự.'
      : 'Vui lòng ghi rõ lý do (tối thiểu 5 ký tự).'];
  }
  $text = $all[$key][0] . ($note !== '' ? ' – ' . $note : '');
  return [mb_substr($text, 0, 500), null];
}

/**
 * Ghi một dòng lịch sử đổi trạng thái đơn. $actorType: customer | admin | employee | system.
 * Người thực hiện lấy từ phiên đăng nhập khi là admin/employee. Gọi trong cùng transaction với việc đổi trạng thái.
 */
function order_history_log($orderId, $from, $to, $actorType, $note = null, $actorUserId = null, $actorName = null) {
  if (in_array($actorType, ['admin', 'employee'], true) && $actorUserId === null) {
    $u = current_user();
    if ($u) { $actorUserId = (int)$u['id']; $actorName = $u['full_name'] ?: $u['username']; }
  }
  db_run(
    'INSERT INTO order_status_history (order_id, from_status, to_status, actor_type, actor_user_id, actor_name, note) VALUES (?, ?, ?, ?, ?, ?, ?)',
    [(int)$orderId, $from, $to, $actorType, $actorUserId, $actorName !== null ? mb_substr($actorName, 0, 150) : null, $note !== null ? mb_substr($note, 0, 600) : null]
  );
}

/** Lịch sử trạng thái của một đơn, cũ -> mới. */
function order_history_get($orderId) {
  return db_all('SELECT * FROM order_status_history WHERE order_id = ? ORDER BY id', [(int)$orderId]);
}

/** Tên người thực hiện hiển thị ở lịch sử. $forCustomer = true thì ẩn tên nhân viên/admin. */
function order_history_actor_label($row, $forCustomer = false) {
  switch ($row['actor_type']) {
    case 'customer': return 'Khách hàng';
    case 'system':   return 'Hệ thống';
    case 'admin':
    case 'employee':
      if ($forCustomer) return 'Cửa hàng';
      return ($row['actor_type'] === 'admin' ? 'Quản trị' : 'Nhân viên') . ($row['actor_name'] ? ': ' . $row['actor_name'] : '');
    default: return $forCustomer ? 'Cửa hàng' : 'Không rõ';
  }
}

/**
 * Gửi email báo hủy đơn cho khách. $by = 'admin' | 'customer'. Không ném lỗi: gửi thất bại chỉ ghi
 * storage/mail_errors.log (xem includes/mailer.php).
 */
function order_cancel_notify($orderId, $by) {
  try {
    $o = db_one('SELECT o.*, u.email AS user_email, u.full_name FROM orders o LEFT JOIN users u ON u.id = o.user_id WHERE o.id = ?', [$orderId]);
    if (!$o || empty($o['user_email'])) return false;
    $lines = [];
    foreach (db_all('SELECT oi.quantity, oi.total, p.name FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ?', [$orderId]) as $it) {
      $lines[] = '- ' . ($it['name'] ?: 'Sản phẩm đã xóa') . ' x' . (int)$it['quantity'] . ': ' . tien($it['total']);
    }
    $hoanTien = '';
    if ($o['payment_method'] === 'card') {
      $p = payment_get($orderId);
      if ($p && $p['status'] === 'refunded') {
        $hoanTien = "\r\nĐơn này đã thanh toán bằng thẻ, số tiền " . tien($p['amount']) . " sẽ được hoàn lại về thẻ của bạn.\r\n";
      }
    } elseif ($o['payment_method'] === 'store') {
      $p = payment_get($orderId);
      if ($p && $p['status'] === 'refunded') {
        $hoanTien = "\r\nĐơn này đã đặt cọc tại cửa hàng, số tiền cọc " . tien($p['amount']) . " sẽ được cửa hàng hoàn lại cho bạn. Nếu cần hỗ trợ, vui lòng liên hệ cửa hàng.\r\n";
      }
    } elseif ($o['payment_method'] === 'bank') {
      $p = payment_get($orderId);
      if ($p && $p['status'] === 'refunded') {
        $hoanTien = "\r\nĐơn này đã thanh toán bằng chuyển khoản, cửa hàng sẽ hoàn lại số tiền " . tien($p['amount']) . " vào tài khoản mà bạn đã dùng để chuyển. Nếu cần hỗ trợ, vui lòng liên hệ cửa hàng.\r\n";
      }
    }
    $nguoi = $by === 'admin' ? 'Cửa hàng đã hủy đơn hàng của bạn.' : 'Chúng tôi đã nhận yêu cầu hủy và hủy đơn hàng của bạn.';
    $body = 'Xin chào ' . ($o['full_name'] ?: $o['recipient_name']) . ",\r\n\r\n"
      . $nguoi . "\r\n\r\n"
      . 'Mã đơn hàng: ' . $o['order_code'] . "\r\n"
      . 'Lý do hủy: ' . ($o['cancel_reason'] ?: 'Không có') . "\r\n"
      . 'Tổng tiền đơn: ' . tien($o['total_amount']) . "\r\n\r\n"
      . "Sản phẩm trong đơn:\r\n" . implode("\r\n", $lines) . "\r\n"
      . $hoanTien . "\r\n"
      . 'Xem các đơn hàng của bạn tại: ' . site_origin() . "/orders.php\r\n\r\n"
      . 'Nếu bạn cần hỗ trợ hoặc không đồng ý với việc hủy này, vui lòng liên hệ cửa hàng. Xin lỗi vì sự bất tiện và cảm ơn bạn đã quan tâm đến Casa Nội Thất.';
    return mail_user($o['user_email'], 'Đơn hàng ' . $o['order_code'] . ' đã được hủy', $body);
  } catch (Throwable $ex) {
    error_log('order_cancel_notify: ' . $ex->getMessage());
    return false;
  }
}
