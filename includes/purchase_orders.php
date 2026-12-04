<?php
/**
 * Đơn đặt hàng nhà cung cấp (mua hàng để nhập kho), nằm TRƯỚC phiếu nhập.
 *
 * Trạng thái đơn (chỉ đi tới): draft (Nháp) -> ordered (Đã đặt hàng) -> received (Đã nhận hàng); hoặc cancelled (Đã hủy).
 *  - Nháp / Đã đặt hàng có thể hủy (bắt buộc nhập lý do). Đã nhận hàng thì không hủy được.
 *  - Tồn kho CHỈ tăng khi nhận hàng, tức là lập phiếu nhập (receipt_create) từ đơn; tiền cọc không ảnh hưởng tồn kho.
 *  - Khi nhận hàng, tổng tiền đơn (actual_total) tính lại theo số lượng và giá thực nhận trên phiếu nhập.
 *
 * Thanh toán tách riêng khỏi trạng thái đơn: mỗi lần trả tiền là một dòng trong purchase_order_payments
 *  (deposit = đặt cọc, balance = trả nốt, refund = hoàn cọc, số tiền âm). Đã trả = tổng các dòng;
 *  Còn nợ = tổng tiền đơn - đã trả. Hủy đơn đã cọc thì tự ghi một dòng hoàn cọc để đưa về 0.
 */

const PO_MAX_PAID = 99999999999;

function po_status_label($s) {
  $m = ['draft' => 'Nháp', 'ordered' => 'Đã đặt hàng', 'received' => 'Đã nhận hàng', 'cancelled' => 'Đã hủy'];
  return $m[$s] ?? $s;
}

/** Lớp CSS dùng lại màu của trạng thái đơn bán (status-*). */
function po_status_class($s) {
  $m = ['draft' => 'pending', 'ordered' => 'processing', 'received' => 'delivered', 'cancelled' => 'cancelled'];
  return 'status status-' . ($m[$s] ?? 'pending');
}

function ensure_po_tables() {
  static $done = false;
  if ($done) return;
  db()->exec("CREATE TABLE IF NOT EXISTS purchase_orders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    po_code VARCHAR(30) NOT NULL UNIQUE,
    supplier VARCHAR(200) NOT NULL,
    status ENUM('draft','ordered','received','cancelled') NOT NULL DEFAULT 'draft',
    expected_date DATE NULL,
    pay_due_date DATE NULL,
    note VARCHAR(500) NULL,
    total_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
    actual_total DECIMAL(14,2) NULL,
    cancel_reason VARCHAR(500) NULL,
    receipt_id INT NULL,
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ordered_at DATETIME NULL,
    received_at DATETIME NULL,
    cancelled_at DATETIME NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  db()->exec("CREATE TABLE IF NOT EXISTS purchase_order_items (
    id INT PRIMARY KEY AUTO_INCREMENT,
    po_id INT NOT NULL,
    product_id INT NULL,
    product_name VARCHAR(200) NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(14,2) NOT NULL DEFAULT 0,
    FOREIGN KEY (po_id) REFERENCES purchase_orders(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  db()->exec("CREATE TABLE IF NOT EXISTS purchase_order_payments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    po_id INT NOT NULL,
    kind VARCHAR(20) NOT NULL,
    amount DECIMAL(14,2) NOT NULL,
    method VARCHAR(20) NOT NULL DEFAULT 'bank',
    paid_at DATETIME NOT NULL,
    note VARCHAR(300) NULL,
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (po_id) REFERENCES purchase_orders(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  db()->exec("CREATE TABLE IF NOT EXISTS purchase_order_history (
    id INT PRIMARY KEY AUTO_INCREMENT,
    po_id INT NOT NULL,
    from_status VARCHAR(20) NULL,
    to_status VARCHAR(20) NOT NULL,
    note VARCHAR(600) NULL,
    actor_user_id INT NULL,
    actor_name VARCHAR(150) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (po_id) REFERENCES purchase_orders(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  // Liên kết phiếu nhập -> đơn đặt hàng
  $col = db_one("SELECT COUNT(*) AS c FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_receipts' AND COLUMN_NAME = 'purchase_order_id'");
  if ($col && (int)$col['c'] === 0) {
    db()->exec('ALTER TABLE stock_receipts ADD COLUMN purchase_order_id INT NULL');
  }
  // Số lượng / giá thực nhận của từng dòng (điền khi nhận hàng) và ghi chú lịch sử dài hơn
  foreach (['received_qty' => 'INT NULL', 'received_price' => 'DECIMAL(14,2) NULL'] as $name => $def) {
    $c = db_one("SELECT COUNT(*) AS c FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_order_items' AND COLUMN_NAME = ?", [$name]);
    if ($c && (int)$c['c'] === 0) db()->exec("ALTER TABLE purchase_order_items ADD COLUMN $name $def");
  }
  $t = db_one("SELECT DATA_TYPE AS t FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_order_history' AND COLUMN_NAME = 'note'");
  if ($t && strtolower($t['t']) !== 'text') db()->exec('ALTER TABLE purchase_order_history MODIFY note TEXT NULL');
  $done = true;
}

function po_history_log($poId, $from, $to, $note = null) {
  $u = function_exists('current_user') ? current_user() : null;
  db_run('INSERT INTO purchase_order_history (po_id, from_status, to_status, note, actor_user_id, actor_name) VALUES (?, ?, ?, ?, ?, ?)',
    [(int)$poId, $from, $to, $note !== null ? mb_substr($note, 0, 3000) : null,
     $u ? (int)$u['id'] : null, $u ? mb_substr((string)($u['full_name'] ?: $u['username']), 0, 150) : null]);
}

function po_lines_total(array $lines) {
  $t = 0;
  foreach ($lines as $ln) $t += (int)$ln['quantity'] * (float)$ln['unit_price'];
  return $t;
}

/** Số tiền đã trả (đã trừ phần hoàn). */
function po_paid_total($poId) {
  $r = db_one('SELECT COALESCE(SUM(amount), 0) AS s FROM purchase_order_payments WHERE po_id = ?', [(int)$poId]);
  return (float)($r['s'] ?? 0);
}

/** Tổng tiền phải trả của đơn: theo giá thực nhận nếu đã nhận hàng, ngược lại theo giá dự kiến. */
function po_amount_due(array $po) {
  return $po['actual_total'] !== null && $po['status'] === 'received' ? (float)$po['actual_total'] : (float)$po['total_amount'];
}

/** [mã, nhãn] trạng thái thanh toán: unpaid | partial | paid | refunded | none. */
function po_pay_state(array $po, $paid) {
  if ($po['status'] === 'cancelled') return $paid == 0 && po_has_refund($po['id']) ? ['refunded', 'Đã hoàn cọc'] : ['none', '—'];
  if ($po['status'] === 'draft') return ['none', '—'];
  $due = po_amount_due($po);
  if ($paid <= 0.001) return ['unpaid', 'Chưa thanh toán'];
  if ($paid + 0.001 >= $due) return ['paid', 'Đã thanh toán đủ'];
  return ['partial', $po['status'] === 'received' ? 'Còn nợ' : 'Đã đặt cọc'];
}

function po_has_refund($poId) {
  $r = db_one("SELECT COUNT(*) AS c FROM purchase_order_payments WHERE po_id = ? AND kind = 'refund'", [(int)$poId]);
  return $r && (int)$r['c'] > 0;
}

/** Đơn còn nợ và quá hạn trả nốt (hạn < hôm nay). */
function po_is_overdue(array $po, $paid) {
  if (!in_array($po['status'], ['ordered', 'received'], true) || empty($po['pay_due_date'])) return false;
  if ($paid + 0.001 >= po_amount_due($po)) return false;
  return $po['pay_due_date'] < date('Y-m-d');
}

function po_date($d) { return $d ? date('d/m/Y', strtotime($d)) : '—'; }

/** Đọc ngày (Y-m-d) từ form; trả về null nếu để trống, false nếu sai định dạng. */
function po_read_date($key) {
  $v = post_str($key, 10);
  if ($v === '') return null;
  $d = DateTime::createFromFormat('Y-m-d', $v);
  return ($d && $d->format('Y-m-d') === $v) ? $v : false;
}

/** Tạo đơn (nháp) hoặc cập nhật đơn nháp ($poId > 0). $lines từ receipt_validate_lines. Trả [true, id] | [false, lỗi]. */
function po_save($poId, $adminId, $supplier, $expected, $dueDate, $note, array $lines, array $productNames) {
  ensure_po_tables();
  $pdo = db();
  for ($try = 0; $try < 3; $try++) {
    $pdo->beginTransaction();
    try {
      $total = po_lines_total($lines);
      if ($poId > 0) {
        $po = db_one('SELECT id, status FROM purchase_orders WHERE id = ? FOR UPDATE', [$poId]);
        if (!$po || $po['status'] !== 'draft') { $pdo->rollBack(); return [false, 'Chỉ sửa được đơn ở trạng thái Nháp.']; }
        db_run('UPDATE purchase_orders SET supplier = ?, expected_date = ?, pay_due_date = ?, note = ?, total_amount = ? WHERE id = ?',
          [$supplier, $expected, $dueDate, $note !== '' ? $note : null, $total, $poId]);
        db_run('DELETE FROM purchase_order_items WHERE po_id = ?', [$poId]);
        $id = $poId;
      } else {
        $code = 'PO' . date('ymdHis') . strtoupper(bin2hex(random_bytes(1)));
        db_run('INSERT INTO purchase_orders (po_code, supplier, expected_date, pay_due_date, note, total_amount, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
          [$code, $supplier, $expected, $dueDate, $note !== '' ? $note : null, $total, $adminId > 0 ? $adminId : null]);
        $id = (int)$pdo->lastInsertId();
        po_history_log($id, null, 'draft', 'Tạo đơn đặt hàng (nháp).');
      }
      foreach ($lines as $pid => $ln) {
        db_run('INSERT INTO purchase_order_items (po_id, product_id, product_name, quantity, unit_price) VALUES (?, ?, ?, ?, ?)',
          [$id, $pid, $productNames[$pid] ?? ('#' . $pid), $ln['quantity'], $ln['unit_price']]);
      }
      $pdo->commit();
      return [true, $id];
    } catch (PDOException $ex) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      if ($ex->getCode() === '23000' && $try < 2 && $poId === 0) continue;
      error_log('po_save: ' . $ex->getMessage());
      return [false, 'Có lỗi khi lưu đơn đặt hàng. Vui lòng thử lại.'];
    }
  }
  return [false, 'Không tạo được mã đơn. Vui lòng thử lại.'];
}

/** Ghi một khoản thanh toán vào đơn (đã khóa sẵn dòng đơn trong transaction của người gọi). */
function po_insert_payment($poId, $kind, $amount, $method, $paidAt, $note, $adminId) {
  db_run('INSERT INTO purchase_order_payments (po_id, kind, amount, method, paid_at, note, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
    [(int)$poId, $kind, $amount, $method, $paidAt, $note !== null && $note !== '' ? mb_substr($note, 0, 300) : null, $adminId > 0 ? $adminId : null]);
}

/**
 * Đặt hàng: Nháp -> Đã đặt hàng. Tùy chọn ghi nhận tiền đặt cọc ($deposit > 0).
 */
function po_place($poId, $adminId, $deposit, $method) {
  ensure_po_tables();
  $pdo = db();
  $pdo->beginTransaction();
  try {
    $po = db_one('SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE', [$poId]);
    if (!$po) { $pdo->rollBack(); return [false, 'Không tìm thấy đơn đặt hàng.']; }
    if ($po['status'] !== 'draft') { $pdo->rollBack(); return [false, 'Chỉ đặt hàng được với đơn ở trạng thái Nháp.']; }
    if (!db_one('SELECT id FROM purchase_order_items WHERE po_id = ? LIMIT 1', [$poId])) { $pdo->rollBack(); return [false, 'Đơn chưa có sản phẩm nào.']; }
    if ($deposit < 0 || $deposit > (float)$po['total_amount'] + 0.001) {
      $pdo->rollBack();
      return [false, 'Tiền đặt cọc phải từ 0 đến tổng tiền đơn (' . tien($po['total_amount']) . ').'];
    }
    db_run("UPDATE purchase_orders SET status = 'ordered', ordered_at = NOW() WHERE id = ?", [$poId]);
    po_history_log($poId, 'draft', 'ordered', $deposit > 0 ? 'Đặt hàng, đặt cọc ' . tien($deposit) . '.' : 'Đặt hàng, chưa đặt cọc.');
    if ($deposit > 0) po_insert_payment($poId, 'deposit', $deposit, $method, date('Y-m-d H:i:s'), 'Đặt cọc khi đặt hàng', $adminId);
    $pdo->commit();
    return [true, 'Đã đặt hàng' . ($deposit > 0 ? ' và ghi nhận tiền đặt cọc.' : '.')];
  } catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('po_place: ' . $ex->getMessage());
    return [false, 'Có lỗi khi đặt hàng, vui lòng thử lại.'];
  }
}

/** Ghi nhận thêm một khoản thanh toán (cọc thêm hoặc trả nốt). Không vượt số còn nợ. */
function po_pay($poId, $adminId, $amount, $method, $note) {
  ensure_po_tables();
  $pdo = db();
  $pdo->beginTransaction();
  try {
    $po = db_one('SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE', [$poId]);
    if (!$po) { $pdo->rollBack(); return [false, 'Không tìm thấy đơn đặt hàng.']; }
    if (!in_array($po['status'], ['ordered', 'received'], true)) { $pdo->rollBack(); return [false, 'Chỉ ghi nhận thanh toán cho đơn đã đặt hàng hoặc đã nhận hàng.']; }
    $paid = po_paid_total($poId);
    $con = po_amount_due($po) - $paid;
    if ($amount <= 0) { $pdo->rollBack(); return [false, 'Số tiền phải lớn hơn 0.']; }
    if ($amount > $con + 0.001) {
      $pdo->rollBack();
      return [false, 'Số tiền vượt quá số còn phải trả (' . tien(max(0, $con)) . ').'];
    }
    $kind = $po['status'] === 'ordered' ? 'deposit' : 'balance';
    po_insert_payment($poId, $kind, $amount, $method, date('Y-m-d H:i:s'), $note, $adminId);
    $pdo->commit();
    return [true, 'Đã ghi nhận ' . ($kind === 'deposit' ? 'tiền đặt cọc ' : 'khoản trả nốt ') . tien($amount) . '.'];
  } catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('po_pay: ' . $ex->getMessage());
    return [false, 'Có lỗi khi ghi nhận thanh toán, vui lòng thử lại.'];
  }
}

/** Hủy đơn (Nháp hoặc Đã đặt hàng). Có tiền đã trả thì ghi khoản hoàn cọc để đưa về 0. */
function po_cancel($poId, $adminId, $reason) {
  ensure_po_tables();
  $reason = trim($reason);
  if (mb_strlen($reason) < 5) return [false, 'Vui lòng nhập lý do hủy (ít nhất 5 ký tự).'];
  $pdo = db();
  $pdo->beginTransaction();
  try {
    $po = db_one('SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE', [$poId]);
    if (!$po) { $pdo->rollBack(); return [false, 'Không tìm thấy đơn đặt hàng.']; }
    if (!in_array($po['status'], ['draft', 'ordered'], true)) { $pdo->rollBack(); return [false, 'Đơn đã nhận hàng hoặc đã hủy, không thể hủy.']; }
    $paid = po_paid_total($poId);
    if ($paid > 0.001) {
      po_insert_payment($poId, 'refund', -$paid, 'bank', date('Y-m-d H:i:s'), 'Hoàn cọc do hủy đơn', $adminId);
    }
    db_run("UPDATE purchase_orders SET status = 'cancelled', cancel_reason = ?, cancelled_at = NOW() WHERE id = ?", [mb_substr($reason, 0, 500), $poId]);
    po_history_log($poId, $po['status'], 'cancelled', $reason . ($paid > 0.001 ? ' (đã hoàn cọc ' . tien($paid) . ')' : ''));
    $pdo->commit();
    return [true, 'Đã hủy đơn đặt hàng' . ($paid > 0.001 ? ' và ghi nhận hoàn cọc ' . tien($paid) . '.' : '.')];
  } catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('po_cancel: ' . $ex->getMessage());
    return [false, 'Có lỗi khi hủy đơn, vui lòng thử lại.'];
  }
}

/**
 * Gọi BÊN TRONG transaction của receipt_create khi phiếu nhập được lập từ một đơn đặt hàng.
 * Khóa đơn, kiểm tra đang ở trạng thái Đã đặt hàng, chuyển sang Đã nhận hàng và chốt tổng tiền thực nhận.
 * Trả về null nếu hợp lệ, hoặc thông báo lỗi.
 */
function po_mark_received_in_tx($poId, $receiptId, $actualTotal, array $lines = [], array $names = []) {
  $po = db_one('SELECT id, status FROM purchase_orders WHERE id = ? FOR UPDATE', [$poId]);
  if (!$po) return 'Không tìm thấy đơn đặt hàng.';
  if ($po['status'] !== 'ordered') return 'Đơn đặt hàng không còn ở trạng thái Đã đặt hàng (có thể đã nhận hoặc đã hủy).';
  db_run("UPDATE purchase_orders SET status = 'received', received_at = NOW(), receipt_id = ?, actual_total = ? WHERE id = ?", [$receiptId, $actualTotal, $poId]);

  // Ghi số lượng / giá thực nhận vào từng dòng của đơn và liệt kê các dòng khác với lúc đặt
  $diffs = [];
  $seen = [];
  foreach (db_all('SELECT id, product_id, product_name, quantity, unit_price FROM purchase_order_items WHERE po_id = ?', [$poId]) as $it) {
    $pid = $it['product_id'] !== null ? (int)$it['product_id'] : 0;
    $ln = $pid && isset($lines[$pid]) ? $lines[$pid] : null;
    if ($pid) $seen[$pid] = true;
    $rq = $ln ? (int)$ln['quantity'] : 0;
    $rp = $ln ? (float)$ln['unit_price'] : 0;
    db_run('UPDATE purchase_order_items SET received_qty = ?, received_price = ? WHERE id = ?', [$rq, $rp, $it['id']]);
    $parts = [];
    if ($rq !== (int)$it['quantity']) $parts[] = 'SL ' . (int)$it['quantity'] . ' → ' . $rq . ($rq === 0 ? ' (không nhận)' : '');
    if ($ln && abs($rp - (float)$it['unit_price']) > 0.001) $parts[] = 'giá ' . tien($it['unit_price']) . ' → ' . tien($rp);
    if ($parts) $diffs[] = '- ' . $it['product_name'] . ': ' . implode('; ', $parts);
  }
  foreach ($lines as $pid => $ln) {
    if (isset($seen[$pid])) continue;
    $nm = $names[$pid] ?? ('#' . $pid);
    db_run('INSERT INTO purchase_order_items (po_id, product_id, product_name, quantity, unit_price, received_qty, received_price) VALUES (?, ?, ?, 0, 0, ?, ?)',
      [$poId, $pid, $nm, (int)$ln['quantity'], (float)$ln['unit_price']]);
    $diffs[] = '- ' . $nm . ': nhận thêm ngoài đơn, SL ' . (int)$ln['quantity'] . ', giá ' . tien($ln['unit_price']);
  }
  $note = 'Nhận hàng, lập phiếu nhập; tổng tiền thực nhận ' . tien($actualTotal) . '.'
        . ($diffs ? "\nCác dòng khác với lúc đặt:\n" . implode("\n", $diffs) : "\nSố lượng và giá thực nhận đúng như đơn đặt.");
  po_history_log($poId, 'ordered', 'received', $note);
  return null;
}
