<?php
/*
 * GHI CHÚ – ĐẶT CỌC (đơn trên DEPOSIT_THRESHOLD = 10.000.000 đ)
 *  - Lúc đặt: orders.deposit_amount = 30% tổng đơn (khóa vào đơn), orders.balance_amount = phần còn lại,
 *    orders.balance_status = 'pending'. Bảng payments chỉ giữ KHOẢN ĐẦU (tiền cọc): method = card | bank | store.
 *    Đơn dưới ngưỡng không có cọc (deposit_amount = NULL), payments giữ toàn bộ tiền như cũ.
 *  - Xác nhận cọc: card tự động; bank / store do admin hoặc nhân viên bấm xác nhận (payment_bank_confirm). Chưa có cọc thì không xử lý/giao đơn.
 *  - Phần còn lại lưu ngay trên bảng orders (balance_*), KHÔNG nằm trong payments:
 *      + thẻ: khách tự trả sau khi giao (payment_balance_pay_card);
 *      + chuyển khoản: khách báo đã chuyển (payment_balance_choose 'bank'), hiện trên thanh thông báo quản trị,
 *        nhân viên xác nhận (payment_balance_confirm);
 *      + COD: khách chọn trả tiền mặt khi nhận hàng (payment_balance_choose 'cod'), nhân viên thu rồi xác nhận;
 *      + admin / nhân viên có thể tự ghi nhận đã thu (bank | cod | store) bất cứ lúc nào sau khi nhận cọc (payment_balance_confirm).
 *  - Hủy đơn: payment_on_cancel hoàn tiền cọc; hủy chỉ được khi chưa giao nên chưa phát sinh phần còn lại.
 *  - Khách thấy thanh "Cần thanh toán phần còn lại" (includes/footer.php + balance-pending.php) khi đơn đã giao mà còn nợ.
 */
/**
 * Cổng thanh toán thẻ (MÔ PHỎNG, chạy ngay trong website, không kết nối ngân hàng).
 *  - Chỉ chấp nhận các THẺ THỬ NGHIỆM bên dưới; không lưu số thẻ / CVV (chỉ lưu hãng + 4 số cuối).
 *  - Đơn thẻ chưa thanh toán sau PAYMENT_TTL_MIN phút sẽ tự hủy và hoàn lại tồn kho.
 *  - Khi chuyển sang cổng thật (VNPay, Stripe...), chỉ cần thay hàm payment_authorize().
 * Chuyển khoản ngân hàng (method 'bank'): khách chuyển tiền thủ công với nội dung là mã đơn; quản trị viên / nhân viên
 *   đối chiếu sao kê rồi bấm "Xác nhận đã nhận tiền". Đơn chưa nhận được tiền sau BANK_TTL_HOURS giờ sẽ tự hủy.
 * Trạng thái thanh toán: pending (chờ), paid (đã thanh toán), failed (hết lượt/lỗi), refunded (đã hoàn tiền).
 */
const PAYMENT_TTL_MIN = 30;
const PAYMENT_MAX_ATTEMPTS = 5;
const BANK_TTL_HOURS = 24;
const STORE_TTL_HOURS = 48;      // đặt cọc tại cửa hàng: khách có 48 giờ để đến cửa hàng
const DEPOSIT_THRESHOLD = 10000000;   // đơn TRÊN mức này phải đặt cọc
const DEPOSIT_PERCENT = 30;

/** Đơn có phải đặt cọc không (tổng tiền trên 10 triệu). */
function order_needs_deposit($total) { return (float)$total > DEPOSIT_THRESHOLD; }
/** Tiền cọc = 30% tổng đơn, làm tròn đến đồng; khóa vào đơn lúc đặt nên đổi ngưỡng sau này không ảnh hưởng đơn cũ. */
function order_deposit_amount($total) { return (float)round((float)$total * DEPOSIT_PERCENT / 100); }
/** Đơn đặt cọc đã giao mà khách chưa trả phần còn lại. */
function order_balance_due(array $o) {
  return isset($o['deposit_amount']) && $o['deposit_amount'] !== null
    && ($o['balance_status'] ?? '') === 'pending' && ($o['status'] ?? '') === 'delivered';
}

function ensure_payment_table() {
  static $done = false;
  if ($done) return;
  db()->exec("CREATE TABLE IF NOT EXISTS payments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    order_id INT NOT NULL UNIQUE,
    method VARCHAR(20) NOT NULL DEFAULT 'card',
    amount DECIMAL(14,2) NOT NULL,
    status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
    attempts INT NOT NULL DEFAULT 0,
    card_brand VARCHAR(20) NULL,
    card_last4 CHAR(4) NULL,
    txn_ref VARCHAR(40) NULL,
    paid_at DATETIME NULL,
    refunded_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $done = true;
}

function payment_status_label($s) {
  $m = ['pending' => 'Chờ thanh toán', 'paid' => 'Đã thanh toán', 'failed' => 'Thanh toán thất bại', 'refunded' => 'Đã hoàn tiền'];
  return $m[$s] ?? $s;
}

function payment_get($orderId) {
  ensure_payment_table();
  return db_one('SELECT * FROM payments WHERE order_id = ?', [$orderId]);
}

/** Thẻ thử nghiệm: số => [hãng, kết quả, thông báo lỗi] */
function payment_test_cards() {
  return [
    '4242424242424242' => ['Visa', true, ''],
    '5555555555554444' => ['Mastercard', true, ''],
    '4000000000000002' => ['Visa', false, 'Thẻ bị từ chối bởi ngân hàng phát hành.'],
    '4000000000009995' => ['Visa', false, 'Thẻ không đủ số dư.'],
  ];
}

function luhn_valid($num) {
  $sum = 0; $alt = false;
  for ($i = strlen($num) - 1; $i >= 0; $i--) {
    $d = (int)$num[$i];
    if ($alt) { $d *= 2; if ($d > 9) $d -= 9; }
    $sum += $d; $alt = !$alt;
  }
  return $sum % 10 === 0;
}

/**
 * "Ngân hàng" mô phỏng. Trả về [ok, brand, lỗi]. Thay hàm này khi dùng cổng thật.
 */
function payment_authorize($number, $month, $year, $cvv, $name) {
  $cards = payment_test_cards();
  if (!isset($cards[$number])) {
    return [false, '', 'Thẻ không được hỗ trợ ở chế độ thử nghiệm. Hãy dùng một trong các thẻ thử bên dưới.'];
  }
  return [$cards[$number][1], $cards[$number][0], $cards[$number][2]];
}

/** Tạo bản ghi thanh toán chờ cho đơn (gọi trong transaction đặt hàng). */
function payment_create($orderId, $amount, $method = 'card') {
  ensure_payment_table();
  $method = in_array($method, ['bank', 'store'], true) ? $method : 'card';
  db_run("INSERT INTO payments (order_id, method, amount) VALUES (?, ?, ?)", [$orderId, $method, $amount]);
}

/** Thông tin tài khoản nhận chuyển khoản (đặt trong config.php / config.local.php). */
function payment_bank_info() {
  $b = $GLOBALS['config']['bank'] ?? [];
  return [
    'bank_name'    => (string)($b['bank_name'] ?? ''),
    'account_no'   => (string)($b['account_no'] ?? ''),
    'account_name' => (string)($b['account_name'] ?? ''),
    'branch'       => (string)($b['branch'] ?? ''),
  ];
}

/**
 * Email cho khách về khoản thanh toán đầu của đơn chuyển khoản / đặt cọc tại cửa hàng.
 * $stage = 'waiting' (vừa đặt, chờ xác nhận) | 'confirmed' (đã xác nhận nhận tiền).
 * Không ném lỗi; gửi thất bại chỉ ghi log (xem includes/mailer.php).
 */
function payment_bank_notify($orderId, $stage) {
  try {
    $o = db_one('SELECT o.*, u.email AS user_email, u.full_name FROM orders o LEFT JOIN users u ON u.id = o.user_id WHERE o.id = ?', [$orderId]);
    if (!$o || empty($o['user_email'])) return false;
    $p = payment_get($orderId);
    $store = $p && $p['method'] === 'store';
    $coc = $o['deposit_amount'] !== null;
    $soTien = $p ? (float)$p['amount'] : (float)$o['total_amount'];
    $lines = [];
    foreach (db_all('SELECT oi.quantity, oi.total, p.name FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ?', [$orderId]) as $it) {
      $lines[] = '- ' . ($it['name'] ?: 'Sản phẩm đã xóa') . ' x' . (int)$it['quantity'] . ': ' . tien($it['total']);
    }
    $phiShip = (float)($o['shipping_fee'] ?? 0);
    $dongShip = 'Phí vận chuyển: ' . ($phiShip > 0 ? tien($phiShip) : 'Miễn phí') . "\r\n";
    $tienText = $dongShip . ($coc
      ? 'Tổng tiền đơn: ' . tien($o['total_amount']) . "\r\n"
        . 'Tiền đặt cọc (' . DEPOSIT_PERCENT . '%): ' . tien($o['deposit_amount']) . "\r\n"
        . 'Phần còn lại, thanh toán sau khi nhận hàng: ' . tien($o['balance_amount']) . "\r\n"
      : 'Tổng tiền: ' . tien($o['total_amount']) . "\r\n");
    $chung = 'Mã đơn hàng: ' . $o['order_code'] . "\r\n"
      . 'Hình thức thanh toán' . ($coc ? ' tiền cọc' : '') . ': ' . ($store ? 'Đặt cọc trực tiếp tại cửa hàng' : 'Chuyển khoản ngân hàng') . "\r\n"
      . $tienText . "\r\n"
      . "Sản phẩm trong đơn:\r\n" . implode("\r\n", $lines) . "\r\n\r\n"
      . 'Xem đơn hàng của bạn tại: ' . site_origin() . "/orders.php\r\n\r\n";
    $ten = $o['full_name'] ?: $o['recipient_name'];
    $conLai = $coc ? " Phần còn lại bạn thanh toán sau khi nhận hàng, ngay tại mục \"Đơn hàng của tôi\" (bằng thẻ hoặc chuyển khoản).\r\n\r\n" : "\r\n\r\n";
    if ($stage === 'confirmed') {
      $subject = 'Đơn hàng ' . $o['order_code'] . ($store ? ' đã nhận tiền cọc' : ' đã xác nhận chuyển khoản');
      $body = 'Xin chào ' . $ten . ",\r\n\r\n"
        . ($store ? 'Casa Nội Thất đã nhận tiền cọc của bạn tại cửa hàng.' : 'Casa Nội Thất đã nhận được khoản chuyển khoản của bạn và xác nhận thanh toán thành công.')
        . ' Chúng tôi đang chuẩn bị hàng và sẽ giao cho bạn sớm nhất.' . $conLai
        . $chung . 'Cảm ơn bạn đã mua hàng tại Casa Nội Thất.';
    } elseif ($store) {
      $subject = 'Đơn hàng ' . $o['order_code'] . ' đang chờ đặt cọc tại cửa hàng';
      $body = 'Xin chào ' . $ten . ",\r\n\r\n"
        . 'Chúng tôi đã ghi nhận đơn hàng của bạn. Vui lòng đến cửa hàng đặt cọc ' . tien($soTien) . ' trong ' . STORE_TTL_HOURS . ' giờ (mang theo mã đơn ' . $o['order_code'] . '), quá hạn đơn sẽ tự động bị hủy. Sau khi nhận cọc, cửa hàng sẽ xác nhận và chuẩn bị hàng cho bạn.' . "\r\n\r\n"
        . $chung;
    } else {
      $subject = 'Đơn hàng ' . $o['order_code'] . ' đang chờ xác nhận chuyển khoản';
      $b = payment_bank_info();
      $body = 'Xin chào ' . $ten . ",\r\n\r\n"
        . "Chúng tôi đã ghi nhận đơn hàng của bạn. Đơn đang chờ xác nhận chuyển khoản; ngay khi nhận được tiền, cửa hàng sẽ xác nhận và chuẩn bị hàng cho bạn (bạn sẽ nhận thêm một email xác nhận).\r\n\r\n"
        . $chung
        . "Thông tin chuyển khoản:\r\n"
        . '- Ngân hàng: ' . $b['bank_name'] . "\r\n"
        . '- Số tài khoản: ' . $b['account_no'] . "\r\n"
        . '- Chủ tài khoản: ' . $b['account_name'] . "\r\n"
        . '- Số tiền: ' . tien($soTien) . "\r\n"
        . '- Nội dung chuyển khoản: ' . $o['order_code'] . "\r\n\r\n"
        . 'Vui lòng chuyển khoản trong ' . BANK_TTL_HOURS . ' giờ, quá hạn đơn sẽ tự động bị hủy.';
    }
    return mail_user($o['user_email'], $subject, $body);
  } catch (Throwable $ex) {
    error_log('payment_bank_notify: ' . $ex->getMessage());
    return false;
  }
}

/**
 * Các khoản đang chờ admin / nhân viên xác nhận (hiện trên thanh thông báo quản trị):
 *  - kind 'deposit': đơn chọn chuyển khoản hoặc cọc tại cửa hàng mà chưa xác nhận đã nhận tiền (toàn bộ đơn, hoặc tiền cọc);
 *  - kind 'balance': đơn đặt cọc ĐÃ GIAO mà khách chưa trả phần còn lại (kể cả khi chưa chọn cách trả, đã báo chuyển khoản, hoặc chọn COD).
 * Thẻ không có ở đây vì thẻ tự xác nhận. Cột method = cách thanh toán của khoản đó, bm = cách trả phần còn lại khách đã chọn.
 */
function payment_bank_pending_orders() {
  ensure_payment_table();
  return db_all("SELECT * FROM (
      SELECT o.id, o.order_code, o.recipient_name, p.amount AS total_amount, o.created_at AS sort_at, o.created_at, 'deposit' AS kind, p.method AS method, NULL AS bm
        FROM orders o JOIN payments p ON p.order_id = o.id
       WHERE p.method IN ('bank', 'store') AND p.status = 'pending' AND o.status <> 'cancelled'
      UNION ALL
      SELECT o.id, o.order_code, o.recipient_name, o.balance_amount AS total_amount, COALESCE(o.delivered_at, o.created_at) AS sort_at, COALESCE(o.delivered_at, o.created_at) AS created_at, 'balance' AS kind, NULL AS method, o.balance_method AS bm
        FROM orders o
       WHERE o.deposit_amount IS NOT NULL AND o.balance_status = 'pending' AND o.status = 'delivered'
    ) t ORDER BY sort_at ASC, id ASC");
}

/** Ghi chú ngắn hiện cạnh đơn trên thanh thông báo quản trị. */
function payment_pending_note(array $d) {
  if ($d['kind'] === 'balance') {
    $m = $d['bm'] ?? '';
    return ' (còn lại · ' . ($m === 'bank' ? 'khách báo đã chuyển khoản' : ($m === 'cod' ? 'COD' : 'chưa thanh toán')) . ')';
  }
  return ($d['method'] ?? '') === 'store' ? ' (cọc tại cửa hàng)' : '';
}

/** Số giờ / phút còn lại để thanh toán, trả về chuỗi dễ đọc. */
function payment_time_left($order, $method) {
  $ttl = $method === 'bank' ? BANK_TTL_HOURS * 3600 : ($method === 'store' ? STORE_TTL_HOURS * 3600 : PAYMENT_TTL_MIN * 60);
  $left = max(0, $ttl - (time() - strtotime($order['created_at'])));
  if ($left >= 3600) return 'khoảng ' . (int)floor($left / 3600) . ' giờ';
  return 'khoảng ' . (int)ceil($left / 60) . ' phút';
}

/** Quản trị viên / nhân viên xác nhận đã nhận được tiền chuyển khoản của đơn. Trả về [ok, thông báo]. */
function payment_bank_confirm($orderId) {
  ensure_payment_table();
  $pdo = db();
  $pdo->beginTransaction();
  try {
    $o = db_one('SELECT id, order_code, status, payment_method FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
    $p = $o ? db_one('SELECT * FROM payments WHERE order_id = ? FOR UPDATE', [$orderId]) : null;
    if (!$o || !$p || !in_array($p['method'], ['bank', 'store'], true)) { $pdo->rollBack(); return [false, 'Đơn này không thanh toán bằng chuyển khoản hoặc đặt cọc tại cửa hàng.']; }
    if ($p['status'] === 'paid') { $pdo->rollBack(); return [true, 'Đơn này đã được xác nhận thanh toán trước đó.']; }
    if ($o['status'] === 'cancelled' || $p['status'] === 'refunded') { $pdo->rollBack(); return [false, 'Đơn hàng đã bị hủy, không thể xác nhận thanh toán.']; }
    db_run("UPDATE payments SET status = 'paid', paid_at = NOW(), txn_ref = ? WHERE order_id = ?", [($p['method'] === 'store' ? 'TQ' : 'CK') . $o['order_code'], $orderId]);
    $pdo->commit();
    payment_bank_notify($orderId, 'confirmed');
    return [true, $p['method'] === 'store' ? 'Đã xác nhận nhận tiền cọc tại cửa hàng cho đơn ' . $o['order_code'] . '.' : 'Đã xác nhận nhận tiền chuyển khoản cho đơn ' . $o['order_code'] . '.'];
  } catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('payment_bank_confirm: ' . $ex->getMessage());
    return [false, 'Có lỗi khi xác nhận thanh toán, vui lòng thử lại.'];
  }
}

/** Hủy đơn thẻ quá hạn chưa thanh toán + hoàn tồn kho. Gọi lười khi mở trang. */
function payment_expire_stale() {
  ensure_payment_table();
  $rows = db_all(
    "SELECT o.id, p.method FROM orders o JOIN payments p ON p.order_id = o.id
     WHERE o.status = 'pending' AND p.status IN ('pending','failed')
       AND ((p.method = 'card' AND o.created_at < (NOW() - INTERVAL " . (int)PAYMENT_TTL_MIN . " MINUTE))
         OR (p.method = 'bank' AND o.created_at < (NOW() - INTERVAL " . (int)BANK_TTL_HOURS . " HOUR))
         OR (p.method = 'store' AND o.created_at < (NOW() - INTERVAL " . (int)STORE_TTL_HOURS . " HOUR)))");
  foreach ($rows as $r) {
    $pdo = db();
    $pdo->beginTransaction();
    try {
      $o = db_one("SELECT id, status FROM orders WHERE id = ? FOR UPDATE", [$r['id']]);
      $p = db_one("SELECT status FROM payments WHERE order_id = ? FOR UPDATE", [$r['id']]);
      if ($o && $o['status'] === 'pending' && $p && $p['status'] !== 'paid') {
        foreach (db_all('SELECT product_id, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL', [$r['id']]) as $it) {
          db_run('UPDATE products SET stock = stock + ? WHERE id = ?', [(int)$it['quantity'], (int)$it['product_id']]);
        }
        $lyDo = $r['method'] === 'bank' ? 'Quá hạn chuyển khoản (tự động hủy).' : ($r['method'] === 'store' ? 'Quá hạn đặt cọc tại cửa hàng (tự động hủy).' : 'Quá hạn thanh toán thẻ (tự động hủy).');
        db_run("UPDATE orders SET status = 'cancelled', cancelled_by = 'system', cancel_reason = ? WHERE id = ?", [$lyDo, $r['id']]);
        order_history_log((int)$r['id'], 'pending', 'cancelled', 'system', $lyDo);
        db_run("UPDATE payments SET status = 'failed' WHERE order_id = ?", [$r['id']]);
      }
      $pdo->commit();
    } catch (Throwable $ex) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      error_log('payment_expire_stale: ' . $ex->getMessage());
    }
  }
}

/**
 * Xử lý thanh toán một đơn của khách. Trả về [true|false, thông báo].
 */
function payment_pay($orderId, $userId, $number, $month, $year, $cvv, $name, $postal = '', $dryRun = false, &$info = null) {
  ensure_payment_table();
  $number = preg_replace('/[\s-]/', '', (string)$number);
  $name = trim((string)$name);
  $month = (int)$month; $year = (int)$year; if ($year < 100) $year += 2000;

  if (!preg_match('/^\d{13,19}$/', $number) || !luhn_valid($number)) return [false, 'Số thẻ không hợp lệ.'];
  if ($name === '') return [false, 'Vui lòng nhập tên chủ thẻ.'];
  if ($month < 1 || $month > 12 || $year < (int)date('Y') || ($year === (int)date('Y') && $month < (int)date('n'))) {
    return [false, 'Thẻ đã hết hạn hoặc ngày hết hạn không hợp lệ.'];
  }
  if (!preg_match('/^\d{3,4}$/', (string)$cvv)) return [false, 'Mã CVV không hợp lệ.'];
  if (!payment_postal_valid($postal)) return [false, 'Mã bưu chính không hợp lệ (gồm 5 hoặc 6 chữ số).'];

  $pdo = db();
  $pdo->beginTransaction();
  try {
    $o = db_one('SELECT id, status FROM orders WHERE id = ? AND user_id = ? FOR UPDATE', [$orderId, $userId]);
    $p = $o ? db_one('SELECT * FROM payments WHERE order_id = ? FOR UPDATE', [$orderId]) : null;
    if (!$o || !$p) { $pdo->rollBack(); return [false, 'Không tìm thấy đơn hàng cần thanh toán.']; }
    if ($p['method'] !== 'card') { $pdo->rollBack(); return [false, 'Đơn này không thanh toán bằng thẻ.']; }
    if ($p['status'] === 'paid') { $pdo->rollBack(); return [false, 'Đơn hàng này đã được thanh toán.']; }
    if ($o['status'] !== 'pending') { $pdo->rollBack(); return [false, 'Đơn hàng không còn ở trạng thái chờ thanh toán.']; }
    if ((int)$p['attempts'] >= PAYMENT_MAX_ATTEMPTS) {
      $pdo->rollBack();
      return [false, 'Đã nhập sai quá ' . PAYMENT_MAX_ATTEMPTS . ' lần. Vui lòng hủy đơn và đặt lại hoặc liên hệ cửa hàng.'];
    }

    [$ok, $brand, $err] = payment_authorize($number, $month, $year, $cvv, $name);
    if ($ok && $dryRun) {
      // Bước 1 (kiểm tra thẻ): chưa ghi thanh toán, chờ khách nhập đúng mã OTP rồi mới gọi payment_pay_finalize()
      $pdo->rollBack();
      $info = ['brand' => $brand, 'last4' => substr($number, -4)];
      return [true, ''];
    }
    if ($ok) {
      db_run("UPDATE payments SET status='paid', attempts = attempts + 1, card_brand = ?, card_last4 = ?, txn_ref = ?, paid_at = NOW() WHERE order_id = ?",
        [$brand, substr($number, -4), 'TXN' . strtoupper(bin2hex(random_bytes(6))), $orderId]);
      $pdo->commit();
      return [true, 'Thanh toán thành công.'];
    }
    $left = PAYMENT_MAX_ATTEMPTS - (int)$p['attempts'] - 1;
    db_run("UPDATE payments SET attempts = attempts + 1, status = ? WHERE order_id = ?", [$left <= 0 ? 'failed' : 'pending', $orderId]);
    $pdo->commit();
    return [false, $err . ($left > 0 ? " (Còn $left lần thử.)" : ' Bạn đã hết lượt thử.')];
  } catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('payment_pay: ' . $ex->getMessage());
    return [false, 'Có lỗi khi thanh toán, vui lòng thử lại.'];
  }
}

/**
 * Gọi bên trong transaction khi đơn bị hủy: nếu đã thu tiền thì hoàn tiền (mô phỏng),
 * nếu chưa thì đóng giao dịch. Trả về true nếu có hoàn tiền.
 */
function payment_on_cancel($orderId) {
  ensure_payment_table();
  $p = db_one('SELECT status FROM payments WHERE order_id = ? FOR UPDATE', [$orderId]);
  if (!$p) return false;
  if ($p['status'] === 'paid') {
    db_run("UPDATE payments SET status='refunded', refunded_at = NOW() WHERE order_id = ?", [$orderId]);
    return true;
  }
  if ($p['status'] === 'pending') db_run("UPDATE payments SET status='failed' WHERE order_id = ?", [$orderId]);
  return false;
}

/** Nhãn phương thức thanh toán dùng chung (kể cả đơn cũ 'bank'). */
function payment_method_label($m) {
  return $m === 'card' ? 'Thẻ' : ($m === 'bank' ? 'Chuyển khoản' : ($m === 'store' ? 'Đặt cọc tại cửa hàng' : 'COD'));
}

/**
 * Khách trả phần còn lại (sau khi giao) bằng thẻ qua cổng thanh toán thử nghiệm. Trả về [true|false, thông báo].
 */
function payment_balance_pay_card($orderId, $userId, $number, $month, $year, $cvv, $name, $postal = '', $dryRun = false, &$info = null) {
  $number = preg_replace('/[\s-]/', '', (string)$number);
  $name = trim((string)$name);
  $month = (int)$month; $year = (int)$year; if ($year < 100) $year += 2000;
  if (!preg_match('/^\d{13,19}$/', $number) || !luhn_valid($number)) return [false, 'Số thẻ không hợp lệ.'];
  if ($name === '') return [false, 'Vui lòng nhập tên chủ thẻ.'];
  if ($month < 1 || $month > 12 || $year < (int)date('Y') || ($year === (int)date('Y') && $month < (int)date('n'))) {
    return [false, 'Thẻ đã hết hạn hoặc ngày hết hạn không hợp lệ.'];
  }
  if (!preg_match('/^\d{3,4}$/', (string)$cvv)) return [false, 'Mã CVV không hợp lệ.'];
  if (!payment_postal_valid($postal)) return [false, 'Mã bưu chính không hợp lệ (gồm 5 hoặc 6 chữ số).'];

  $pdo = db();
  $pdo->beginTransaction();
  try {
    $o = db_one('SELECT * FROM orders WHERE id = ? AND user_id = ? FOR UPDATE', [$orderId, $userId]);
    if (!$o || !order_balance_due($o)) { $pdo->rollBack(); return [false, 'Đơn hàng không có phần còn lại cần thanh toán.']; }
    [$ok, $brand, $err] = payment_authorize($number, $month, $year, $cvv, $name);
    if (!$ok) { $pdo->rollBack(); return [false, $err]; }
    if ($dryRun) { $pdo->rollBack(); $info = ['brand' => $brand, 'last4' => substr($number, -4)]; return [true, '']; }   // chờ OTP
    db_run("UPDATE orders SET balance_status = 'paid', balance_method = 'card', balance_paid_at = NOW(), balance_txn_ref = ?, balance_card_last4 = ? WHERE id = ?",
      ['TXN' . strtoupper(bin2hex(random_bytes(6))), substr($number, -4), $orderId]);
    $pdo->commit();
    return [true, 'Thanh toán phần còn lại thành công.'];
  } catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('payment_balance_pay_card: ' . $ex->getMessage());
    return [false, 'Có lỗi khi thanh toán, vui lòng thử lại.'];
  }
}

/** Nhãn cách trả phần còn lại: bank = chuyển khoản, cod = tiền mặt khi nhận hàng, store = tiền mặt tại cửa hàng, card = thẻ. */
function payment_balance_method_label($m) {
  return ['bank' => 'Chuyển khoản', 'cod' => 'COD', 'store' => 'Tiền mặt tại cửa hàng', 'card' => 'Thẻ'][$m] ?? '—';
}

/**
 * Khách chọn cách trả phần còn lại: 'bank' (đã chuyển khoản, chờ cửa hàng xác nhận) hoặc 'cod' (trả tiền mặt khi nhận hàng).
 * Thẻ không đi qua hàm này (xem payment_balance_pay_card). Chuyển khoản chỉ chọn được sau khi đơn đã giao;
 * COD chọn được bất cứ lúc nào trước khi hoàn tất thanh toán (nhân viên giao hàng thu tiền rồi bấm xác nhận).
 * Trả về [ok, thông báo].
 */
function payment_balance_choose($orderId, $userId, $method) {
  if (!in_array($method, ['bank', 'cod'], true)) return [false, 'Cách thanh toán không hợp lệ.'];
  $pdo = db();
  $pdo->beginTransaction();
  try {
    $o = db_one('SELECT * FROM orders WHERE id = ? AND user_id = ? FOR UPDATE', [$orderId, $userId]);
    if (!$o || $o['deposit_amount'] === null || $o['balance_status'] !== 'pending' || $o['status'] === 'cancelled') {
      $pdo->rollBack(); return [false, 'Đơn hàng không có phần còn lại cần thanh toán.'];
    }
    if ($method === 'bank' && $o['status'] !== 'delivered') { $pdo->rollBack(); return [false, 'Chỉ chuyển khoản phần còn lại sau khi đơn đã được giao.']; }
    db_run('UPDATE orders SET balance_method = ? WHERE id = ?', [$method, $orderId]);
    $pdo->commit();
    return [true, $method === 'bank'
      ? 'Đã ghi nhận bạn chuyển khoản phần còn lại. Cửa hàng sẽ xác nhận sau khi nhận được tiền.'
      : 'Đã chọn thanh toán phần còn lại bằng tiền mặt khi nhận hàng (COD).'];
  } catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('payment_balance_choose: ' . $ex->getMessage());
    return [false, 'Có lỗi, vui lòng thử lại.'];
  }
}

/**
 * Quản trị viên / nhân viên ghi nhận đã thu phần còn lại. $method: 'bank' | 'cod' | 'store' (mặc định lấy cách khách đã chọn, không có thì 'bank').
 * Được phép bất cứ lúc nào sau khi đã nhận cọc và đơn chưa hủy (ví dụ khách trả luôn tại cửa hàng, hoặc shipper thu COD).
 * Trả về [ok, thông báo].
 */
function payment_balance_confirm($orderId, $method = null) {
  $pdo = db();
  $pdo->beginTransaction();
  try {
    $o = db_one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
    if (!$o || $o['deposit_amount'] === null) { $pdo->rollBack(); return [false, 'Đơn này không có phần còn lại cần thu.']; }
    if ($o['balance_status'] === 'paid') { $pdo->rollBack(); return [true, 'Phần còn lại đã được xác nhận trước đó.']; }
    if ($o['status'] === 'cancelled') { $pdo->rollBack(); return [false, 'Đơn đã hủy, không thu phần còn lại.']; }
    $p = db_one('SELECT status FROM payments WHERE order_id = ?', [$orderId]);
    if (!$p || $p['status'] !== 'paid') { $pdo->rollBack(); return [false, 'Chưa nhận tiền cọc, chưa thể thu phần còn lại.']; }
    if ($method === null || $method === '') $method = $o['balance_method'] ?: 'bank';
    if (!in_array($method, ['bank', 'cod', 'store'], true)) { $pdo->rollBack(); return [false, 'Cách thanh toán không hợp lệ.']; }
    db_run("UPDATE orders SET balance_status = 'paid', balance_method = ?, balance_paid_at = NOW(), balance_txn_ref = ? WHERE id = ?",
      [$method, strtoupper(substr($method, 0, 2)) . $o['order_code'] . 'C', $orderId]);
    $pdo->commit();
    return [true, 'Đã ghi nhận thu phần còn lại ' . tien($o['balance_amount']) . ' (' . payment_balance_method_label($method) . ') của đơn ' . $o['order_code'] . '.'];
  } catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('payment_balance_confirm: ' . $ex->getMessage());
    return [false, 'Có lỗi khi xác nhận, vui lòng thử lại.'];
  }
}

/** Email nhắc khách trả phần còn lại khi đơn đặt cọc đã giao. */
function payment_balance_notify($orderId) {
  try {
    $o = db_one('SELECT o.*, u.email AS user_email, u.full_name FROM orders o LEFT JOIN users u ON u.id = o.user_id WHERE o.id = ?', [$orderId]);
    if (!$o || empty($o['user_email']) || $o['deposit_amount'] === null || $o['balance_status'] !== 'pending') return false;
    $body = 'Xin chào ' . ($o['full_name'] ?: $o['recipient_name']) . ",\r\n\r\n"
      . 'Đơn hàng ' . $o['order_code'] . " của bạn đã được giao. Cảm ơn bạn đã mua hàng tại Casa Nội Thất.\r\n\r\n"
      . 'Tổng tiền đơn: ' . tien($o['total_amount']) . "\r\n"
      . 'Đã đặt cọc: ' . tien($o['deposit_amount']) . "\r\n"
      . 'Phần còn lại cần thanh toán: ' . tien($o['balance_amount']) . "\r\n\r\n"
      . "Bạn có thể thanh toán phần còn lại bằng thẻ hoặc chuyển khoản tại:\r\n"
      . site_origin() . '/pay-balance.php?order=' . rawurlencode($o['order_code']) . "\r\n\r\n"
      . 'Nếu bạn đã thanh toán, vui lòng bỏ qua email này.';
    return mail_user($o['user_email'], 'Đơn hàng ' . $o['order_code'] . ': vui lòng thanh toán phần còn lại', $body);
  } catch (Throwable $ex) {
    error_log('payment_balance_notify: ' . $ex->getMessage());
    return false;
  }
}

/** Các đơn đã giao của khách mà còn phần tiền chưa thanh toán (hiện ở ô thông báo góc phải). */
function payment_balance_due_orders($userId) {
  return db_all("SELECT id, order_code, balance_amount, delivered_at FROM orders
                 WHERE user_id = ? AND deposit_amount IS NOT NULL AND balance_status = 'pending' AND status = 'delivered'
                 ORDER BY delivered_at ASC, id ASC", [$userId]);
}

/* ===================== Mã bưu chính + OTP cho thanh toán thẻ ===================== */

/** Mã bưu chính Việt Nam: 5 hoặc 6 chữ số. */
function payment_postal_valid($s) { return (bool)preg_match('/^\d{5,6}$/', trim((string)$s)); }

/*
 * OTP GIẢ LẬP: coi như khách lấy mã từ ỨNG DỤNG NGÂN HÀNG của họ, nên hệ thống KHÔNG tạo hay gửi mã.
 * Khách tự nhập một dãy số bất kỳ, chỉ kiểm tra đúng độ dài (6 hoặc 8 số). Khi nối cổng thanh toán thật,
 * thay payment_otp_check() bằng bước xác thực 3-D Secure / OTP của ngân hàng.
 */
const PAYMENT_OTP_TTL_SEC = 300;

/** Độ dài OTP: đơn từ 10 triệu trở xuống 6 số, đơn trên 10 triệu 8 số (tính theo tổng tiền đơn). */
function payment_otp_length($orderTotal) { return order_needs_deposit($orderTotal) ? 8 : 6; }

/**
 * Bắt đầu bước nhập OTP: ghi nhớ trong session thẻ đã kiểm tra ở bước 1 (chỉ hãng + 4 số cuối, không giữ số thẻ / CVV).
 * $key = 'deposit:<id>' | 'balance:<id>'.
 */
function payment_otp_begin($key, $orderTotal, array $info) {
  $_SESSION['pay_otp'][$key] = ['exp' => time() + PAYMENT_OTP_TTL_SEC, 'info' => $info, 'len' => payment_otp_length($orderTotal)];
}

/** Số chữ số OTP đang chờ nhập (0 nếu chưa có / đã hết hạn). */
function payment_otp_pending($key) {
  $s = $_SESSION['pay_otp'][$key] ?? null;
  if (!$s || $s['exp'] < time()) { unset($_SESSION['pay_otp'][$key]); return 0; }
  return (int)$s['len'];
}

/** Kiểm tra OTP (giả lập: chỉ cần đủ số chữ số). Trả về [ok, thông báo, info thẻ|null]; đúng thì xóa phiên OTP. */
function payment_otp_check($key, $code) {
  $s = $_SESSION['pay_otp'][$key] ?? null;
  if (!$s || $s['exp'] < time()) { unset($_SESSION['pay_otp'][$key]); return [false, 'Phiên xác thực đã hết hạn, vui lòng nhập lại thông tin thẻ.', null]; }
  $code = preg_replace('/\s+/', '', (string)$code);
  if (!preg_match('/^\d{' . (int)$s['len'] . '}$/', $code)) return [false, 'Vui lòng nhập đủ ' . (int)$s['len'] . ' chữ số của mã OTP.', null];
  $info = $s['info'];
  unset($_SESSION['pay_otp'][$key]);
  return [true, '', $info];
}

/** Bước 2: sau khi OTP đúng mới ghi thanh toán thẻ của khoản đầu (tiền đơn / tiền cọc). */
function payment_pay_finalize($orderId, $userId, array $info) {
  ensure_payment_table();
  $pdo = db();
  $pdo->beginTransaction();
  try {
    $o = db_one('SELECT id, status FROM orders WHERE id = ? AND user_id = ? FOR UPDATE', [$orderId, $userId]);
    $p = $o ? db_one('SELECT * FROM payments WHERE order_id = ? FOR UPDATE', [$orderId]) : null;
    if (!$o || !$p || $p['method'] !== 'card' || $p['status'] === 'paid' || $o['status'] !== 'pending') { $pdo->rollBack(); return [false, 'Đơn hàng không còn ở trạng thái chờ thanh toán.']; }
    db_run("UPDATE payments SET status='paid', attempts = attempts + 1, card_brand = ?, card_last4 = ?, txn_ref = ?, paid_at = NOW() WHERE order_id = ?",
      [$info['brand'], $info['last4'], 'TXN' . strtoupper(bin2hex(random_bytes(6))), $orderId]);
    $pdo->commit();
    return [true, 'Thanh toán thành công.'];
  } catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('payment_pay_finalize: ' . $ex->getMessage());
    return [false, 'Có lỗi khi thanh toán, vui lòng thử lại.'];
  }
}

/** Bước 2 của phần còn lại: ghi đã trả bằng thẻ sau khi OTP đúng. */
function payment_balance_finalize($orderId, $userId, array $info) {
  $pdo = db();
  $pdo->beginTransaction();
  try {
    $o = db_one('SELECT * FROM orders WHERE id = ? AND user_id = ? FOR UPDATE', [$orderId, $userId]);
    if (!$o || !order_balance_due($o)) { $pdo->rollBack(); return [false, 'Đơn hàng không có phần còn lại cần thanh toán.']; }
    db_run("UPDATE orders SET balance_status = 'paid', balance_method = 'card', balance_paid_at = NOW(), balance_txn_ref = ?, balance_card_last4 = ? WHERE id = ?",
      ['TXN' . strtoupper(bin2hex(random_bytes(6))), $info['last4'], $orderId]);
    $pdo->commit();
    return [true, 'Thanh toán phần còn lại thành công.'];
  } catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('payment_balance_finalize: ' . $ex->getMessage());
    return [false, 'Có lỗi khi thanh toán, vui lòng thử lại.'];
  }
}
