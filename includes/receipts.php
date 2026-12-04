<?php
/**
 * Phiếu nhập hàng: nhập số lượng cho một hoặc nhiều sản phẩm trong một phiếu.
 * Khi lưu phiếu, số lượng được cộng vào tồn kho (products.stock) trong cùng một transaction.
 * Mỗi dòng có giá nhập; thành tiền dòng = số lượng × giá nhập, thành tiền phiếu = tổng các dòng.
 * Phiếu đã lập không sửa/xóa để lịch sử nhập kho luôn khớp với tồn kho.
 */

const RECEIPT_MAX_QTY = 200;        // số lượng nhập tối đa cho mỗi sản phẩm trong một phiếu
const RECEIPT_MAX_PRICE = 999999999; // giá nhập tối đa (₫) cho 1 sản phẩm
const PRODUCT_STOCK_MAX = 500;    // tồn kho tối đa của mỗi sản phẩm (form sửa sản phẩm và phiếu nhập)
const RECEIPT_MAX_LINES = 50;     // số dòng tối đa mỗi phiếu

/** Đọc các dòng (sản phẩm + số lượng) gửi lên từ form; bỏ qua dòng để trống hoàn toàn. */
/** Giá nhập của lần nhập gần nhất cho từng sản phẩm: [product_id => giá]. Dùng để gợi ý giá khi chọn sản phẩm. */
function receipt_last_prices() {
  $m = [];
  foreach (db_all('SELECT i.product_id, i.unit_price FROM stock_receipt_items i
                   JOIN (SELECT product_id, MAX(id) AS mid FROM stock_receipt_items WHERE product_id IS NOT NULL GROUP BY product_id) x ON x.mid = i.id') as $r) {
    $m[(int)$r['product_id']] = (int)$r['unit_price'];
  }
  return $m;
}

function receipt_read_lines() {
  $ids  = isset($_POST['product_id']) && is_array($_POST['product_id']) ? array_values($_POST['product_id']) : [];
  $qtys = isset($_POST['quantity'])   && is_array($_POST['quantity'])   ? array_values($_POST['quantity'])   : [];
  $prices = isset($_POST['unit_price']) && is_array($_POST['unit_price']) ? array_values($_POST['unit_price']) : [];
  $rows = [];
  $n = max(count($ids), count($qtys), count($prices));
  for ($i = 0; $i < $n; $i++) {
    $pid = isset($ids[$i])  && is_scalar($ids[$i])  ? trim((string)$ids[$i])  : '';
    $qty = isset($qtys[$i]) && is_scalar($qtys[$i]) ? trim((string)$qtys[$i]) : '';
    $price = isset($prices[$i]) && is_scalar($prices[$i]) ? trim((string)$prices[$i]) : '';
    if ($pid === '' && $qty === '' && $price === '') continue;
    $rows[] = ['product_id' => $pid, 'quantity' => $qty, 'unit_price' => $price];
  }
  return $rows;
}

/**
 * Kiểm tra các dòng. Mỗi sản phẩm chỉ xuất hiện một lần trong phiếu (vì mỗi dòng có giá nhập riêng).
 * Trả về [ [product_id => ['quantity' => n, 'unit_price' => giá]], danh sách lỗi ].
 */
function receipt_validate_lines(array $rows, array $validProductIds) {
  if (!$rows) return [[], ['Vui lòng chọn ít nhất một sản phẩm và nhập số lượng, giá nhập.']];
  $errors = [];
  $lines = [];
  if (count($rows) > RECEIPT_MAX_LINES) $errors[] = 'Một phiếu nhập tối đa ' . RECEIPT_MAX_LINES . ' dòng sản phẩm.';
  foreach ($rows as $i => $r) {
    $n = $i + 1;
    if ($r['product_id'] === '' || !ctype_digit($r['product_id']) || !in_array((int)$r['product_id'], $validProductIds, true)) {
      $errors[] = "Dòng $n: vui lòng chọn sản phẩm.";
      continue;
    }
    if ($r['quantity'] === '' || !ctype_digit($r['quantity']) || strlen($r['quantity']) > 7
        || (int)$r['quantity'] < 1 || (int)$r['quantity'] > RECEIPT_MAX_QTY) {
      $errors[] = "Dòng $n: số lượng phải là số nguyên từ 1 đến " . RECEIPT_MAX_QTY . '.';
      continue;
    }
    if ($r['unit_price'] === '' || !ctype_digit($r['unit_price']) || strlen($r['unit_price']) > 9
        || (int)$r['unit_price'] < 1 || (int)$r['unit_price'] > RECEIPT_MAX_PRICE) {
      $errors[] = "Dòng $n: giá nhập phải là số nguyên từ 1 đến " . number_format(RECEIPT_MAX_PRICE, 0, ',', '.') . ' ₫.';
      continue;
    }
    $pid = (int)$r['product_id'];
    if (isset($lines[$pid])) {
      $errors[] = "Dòng $n: sản phẩm này đã được chọn ở dòng trước. Mỗi sản phẩm chỉ nhập một dòng trong một phiếu (tối đa " . RECEIPT_MAX_QTY . ').';
      continue;
    }
    $lines[$pid] = ['quantity' => (int)$r['quantity'], 'unit_price' => (int)$r['unit_price']];
  }
  return [$lines, $errors];
}

/**
 * Lập phiếu nhập: tạo phiếu, ghi các dòng và cộng tồn kho trong một transaction.
 * Trả về [true, id phiếu] hoặc [false, thông báo lỗi].
 */
function receipt_create($adminId, $supplier, $note, array $lines, $poId = 0) {
  $pdo = db();
  $poId = (int)$poId;
  if ($poId > 0) ensure_po_tables();   // DDL tự commit nên tạo bảng trước khi mở transaction
  $ids = array_keys($lines);
  $marks = implode(',', array_fill(0, count($ids), '?'));

  for ($try = 0; $try < 3; $try++) {
    $code = 'PN' . date('ymdHis') . strtoupper(bin2hex(random_bytes(1)));
    $pdo->beginTransaction();
    try {
      // Khóa các dòng sản phẩm để cộng tồn kho an toàn khi nhiều người thao tác cùng lúc
      $names = [];
      $tonHienTai = [];
      foreach (db_all("SELECT id, name, stock FROM products WHERE id IN ($marks) FOR UPDATE", $ids) as $p) {
        $names[(int)$p['id']] = $p['name'];
        $tonHienTai[(int)$p['id']] = (int)$p['stock'];
      }
      if (count($names) !== count($ids)) {
        $pdo->rollBack();
        return [false, 'Có sản phẩm không còn tồn tại. Vui lòng tải lại trang và thử lại.'];
      }

      // Tồn kho sau khi nhập không được vượt mức tối đa (kiểm tra sau khi đã khóa dòng sản phẩm)
      foreach ($lines as $pid => $ln) {
        if ($tonHienTai[$pid] + $ln['quantity'] > PRODUCT_STOCK_MAX) {
          $pdo->rollBack();
          $conLai = max(0, PRODUCT_STOCK_MAX - $tonHienTai[$pid]);
          return [false, 'Sản phẩm "' . $names[$pid] . '" đang tồn ' . $tonHienTai[$pid] . ', nhập thêm ' . $ln['quantity']
            . ' sẽ vượt tồn kho tối đa ' . PRODUCT_STOCK_MAX . '. Chỉ nhập thêm được tối đa ' . $conLai . '.'];
        }
      }

      db_run(
        'INSERT INTO stock_receipts (receipt_code, supplier, note, created_by) VALUES (?, ?, ?, ?)',
        [$code, $supplier !== '' ? $supplier : null, $note !== '' ? $note : null, $adminId > 0 ? $adminId : null]
      );
      $rid = (int)$pdo->lastInsertId();
      if ($poId > 0) {
        $tong = 0;
        foreach ($lines as $ln) $tong += $ln['quantity'] * $ln['unit_price'];
        db_run('UPDATE stock_receipts SET purchase_order_id = ? WHERE id = ?', [$poId, $rid]);
        $loiPo = po_mark_received_in_tx($poId, $rid, $tong, $lines, $names);
        if ($loiPo !== null) { $pdo->rollBack(); return [false, $loiPo]; }
      }

      $maPo = null;
      if ($poId > 0) { $rowPo = db_one('SELECT po_code FROM purchase_orders WHERE id = ?', [$poId]); $maPo = $rowPo ? $rowPo['po_code'] : null; }
      foreach ($lines as $pid => $ln) {
        db_run(
          'INSERT INTO stock_receipt_items (receipt_id, product_id, product_name, quantity, unit_price) VALUES (?, ?, ?, ?, ?)',
          [$rid, $pid, $names[$pid], $ln['quantity'], $ln['unit_price']]
        );
        db_run('UPDATE products SET stock = stock + ? WHERE id = ?', [$ln['quantity'], $pid]);
        // Ghi vào Lịch sử sản phẩm: tồn kho tăng do nhập kho
        $chg = [
          ['f' => 'Tồn kho', 'o' => (string)$tonHienTai[$pid], 'n' => (string)($tonHienTai[$pid] + $ln['quantity'])],
          ['f' => 'Số lượng nhập', 'o' => '', 'n' => '+' . $ln['quantity']],
          ['f' => 'Giá nhập', 'o' => '', 'n' => tien($ln['unit_price'])],
          ['f' => 'Phiếu nhập', 'o' => '', 'n' => $code],
        ];
        if ($maPo) $chg[] = ['f' => 'Đơn đặt hàng', 'o' => '', 'n' => $maPo];
        product_history_log($pid, $names[$pid], 'stock_in', $chg);
      }
      $pdo->commit();
      return [true, $rid];
    } catch (PDOException $ex) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      if ($ex->getCode() === '23000' && $try < 2) continue;   // trùng mã phiếu: thử mã khác
      error_log('receipt_create: ' . $ex->getMessage());
      return [false, 'Có lỗi khi lưu phiếu nhập. Vui lòng thử lại.'];
    }
  }
  return [false, 'Không tạo được mã phiếu. Vui lòng thử lại.'];
}
