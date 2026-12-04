<?php
/**
 * Giỏ hàng – giống logic bản React:
 *   - Khách vãng lai: lưu trong $_SESSION['cart'] = [product_id => số lượng]
 *   - Thành viên:      lưu trong bảng `cart` của MySQL
 *   - Khi đăng nhập:   giỏ của khách được gộp vào giỏ tài khoản (không vượt tồn kho)
 */

function cart_user_id() {
  $u = current_user();
  return $u ? (int)$u['id'] : null;
}

/**
 * Danh sách sản phẩm trong giỏ, luôn lấy giá/tồn kho mới nhất từ DB.
 * Mỗi dòng: product_id, quantity, name, price, image, stock, line_total
 */
function cart_items() {
  $uid = cart_user_id();
  if ($uid) {
    // Sản phẩm đã ngừng bán thì gỡ khỏi giỏ
    db_run('DELETE FROM cart WHERE user_id = ? AND product_id IN (SELECT id FROM products WHERE is_active = 0)', [$uid]);
    $rows = db_all(
      'SELECT c.product_id, c.quantity, p.name, p.price, p.image, p.stock
       FROM cart c JOIN products p ON c.product_id = p.id
       WHERE c.user_id = ? ORDER BY c.id',
      [$uid]
    );
  } else {
    $session = $_SESSION['cart'] ?? [];
    if (!$session) return [];
    $ids = array_map('intval', array_keys($session));
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $products = db_all("SELECT id, name, price, image, stock, is_active FROM products WHERE id IN ($marks)", $ids);
    $byId = array_column($products, null, 'id');
    $rows = [];
    foreach ($session as $pid => $qty) {
      if (!isset($byId[$pid]) || (int)$byId[$pid]['stock'] <= 0 || !(int)$byId[$pid]['is_active']) {
        unset($_SESSION['cart'][$pid]);           // đã xóa hoặc hết hàng
        continue;
      }
      $p = $byId[$pid];
      $qty = min((int)$qty, (int)$p['stock']);
      $_SESSION['cart'][$pid] = $qty;
      $rows[] = ['product_id' => (int)$pid, 'quantity' => $qty] + $p;
    }
  }
  foreach ($rows as &$r) {
    $r['line_total'] = (float)$r['price'] * (int)$r['quantity'];
  }
  unset($r);
  return $rows;
}

function cart_total(array $items) {
  return array_sum(array_column($items, 'line_total'));
}

function cart_count() {
  $uid = cart_user_id();
  if ($uid) {
    $row = db_one('SELECT COALESCE(SUM(quantity), 0) AS n FROM cart WHERE user_id = ?', [$uid]);
    return (int)$row['n'];
  }
  return array_sum($_SESSION['cart'] ?? []);
}

function cart_current_qty($productId) {
  $uid = cart_user_id();
  if ($uid) {
    $row = db_one('SELECT quantity FROM cart WHERE user_id = ? AND product_id = ?', [$uid, $productId]);
    return $row ? (int)$row['quantity'] : 0;
  }
  return (int)($_SESSION['cart'][$productId] ?? 0);
}

/** Thêm sản phẩm. Trả [true, thông báo] hoặc [false, lỗi]. */
function cart_add($productId, $qty = 1) {
  $productId = (int)$productId;
  $qty = (int)$qty;
  if ($qty < 1 || $qty > 999) return [false, 'Số lượng không hợp lệ'];

  $p = db_one('SELECT id, name, stock, is_active FROM products WHERE id = ?', [$productId]);
  if (!$p) return [false, 'Sản phẩm không tồn tại'];
  if (!(int)$p['is_active']) return [false, 'Sản phẩm đã ngừng bán'];
  if ((int)$p['stock'] <= 0) return [false, 'Sản phẩm đã hết hàng'];

  $newQty = cart_current_qty($productId) + $qty;
  if ($newQty > (int)$p['stock']) return [false, 'Số lượng vượt quá tồn kho (còn ' . (int)$p['stock'] . ')'];

  cart_write($productId, $newQty);
  return [true, 'Đã thêm ' . $qty . ' "' . $p['name'] . '" vào giỏ hàng'];
}

/** Đặt lại số lượng (0 = xóa). */
function cart_set($productId, $qty) {
  $productId = (int)$productId;
  $qty = (int)$qty;
  if ($qty <= 0) { cart_remove($productId); return [true, 'Đã xóa sản phẩm khỏi giỏ']; }

  $p = db_one('SELECT stock, is_active FROM products WHERE id = ?', [$productId]);
  if (!$p || !(int)$p['is_active']) { cart_remove($productId); return [false, 'Sản phẩm không tồn tại hoặc đã ngừng bán']; }
  if ($qty > (int)$p['stock']) {
    $qty = (int)$p['stock'];
    if ($qty <= 0) { cart_remove($productId); return [false, 'Sản phẩm đã hết hàng']; }
    cart_write($productId, $qty);
    return [false, 'Chỉ còn ' . $qty . ' sản phẩm trong kho'];
  }
  cart_write($productId, $qty);
  return [true, 'Đã cập nhật giỏ hàng'];
}

function cart_write($productId, $qty) {
  $uid = cart_user_id();
  if ($uid) {
    db_run(
      'INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?)
       ON DUPLICATE KEY UPDATE quantity = ?',
      [$uid, $productId, $qty, $qty]
    );
  } else {
    $_SESSION['cart'][$productId] = $qty;
  }
}

function cart_remove($productId) {
  $uid = cart_user_id();
  if ($uid) {
    db_run('DELETE FROM cart WHERE user_id = ? AND product_id = ?', [$uid, (int)$productId]);
  } else {
    unset($_SESSION['cart'][(int)$productId]);
  }
}

function cart_clear() {
  $uid = cart_user_id();
  if ($uid) {
    db_run('DELETE FROM cart WHERE user_id = ?', [$uid]);
  }
  $_SESSION['cart'] = [];
}

/** Gộp giỏ của khách vào giỏ tài khoản sau khi đăng nhập. */
function cart_merge_guest($userId) {
  $guest = $_SESSION['cart'] ?? [];
  unset($_SESSION['cart']);
  foreach ($guest as $pid => $qty) {
    $p = db_one('SELECT stock, is_active FROM products WHERE id = ?', [(int)$pid]);
    if (!$p || (int)$p['stock'] <= 0 || !(int)$p['is_active']) continue;            // hết hàng / đã xóa: bỏ qua
    $row = db_one('SELECT quantity FROM cart WHERE user_id = ? AND product_id = ?', [$userId, (int)$pid]);
    $newQty = min(($row ? (int)$row['quantity'] : 0) + (int)$qty, (int)$p['stock']);
    db_run(
      'INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?)
       ON DUPLICATE KEY UPDATE quantity = ?',
      [$userId, (int)$pid, $newQty, $newQty]
    );
  }
}
