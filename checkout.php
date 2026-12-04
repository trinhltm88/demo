<?php
require 'includes/bootstrap.php';
$user = require_login('checkout.php');   // khách vãng lai -> đăng nhập rồi quay lại

$cart = cart_items();
if (!$cart) {
  flash('info', 'Giỏ hàng đang trống.');
  redirect('cart.php');
}

$form = [
  'recipient_name'    => $user['full_name'] ?? '',
  'recipient_phone'   => $user['phone'] ?? '',
  'addr_street'       => '',
  'addr_province'     => '',
  'addr_district'     => '',
  'addr_ward'         => '',
  'payment_method'    => 'cod',
  'delivery_method'   => 'ship',
  'notes'             => '',
];
$loi = [];
$tongGio = cart_total($cart);
$caoc = order_needs_deposit($tongGio);   // đơn trên 10 triệu: bắt buộc đặt cọc 30%, không dùng COD
$phuongThuc = $caoc
  ? ['store' => 'Đặt cọc trực tiếp tại cửa hàng', 'card' => 'Đặt cọc bằng thẻ (Visa / Mastercard)', 'bank' => 'Đặt cọc bằng chuyển khoản ngân hàng']
  : ['cod' => 'Thanh toán khi nhận hàng (COD)', 'card' => 'Thanh toán bằng thẻ (Visa / Mastercard)', 'bank' => 'Chuyển khoản ngân hàng'];
if ($caoc) $form['payment_method'] = 'store';
$coNhanTaiCH = shipping_settings()['pickup_enabled'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $form = [
    'recipient_name'    => post_str('recipient_name', 100),
    'recipient_phone'   => post_str('recipient_phone', 20),
    'addr_street'       => post_str('addr_street', 150),
    'addr_province'     => post_str('addr_province', 10),
    'addr_district'     => post_str('addr_district', 10),
    'addr_ward'         => post_str('addr_ward', 10),
    'payment_method'    => post_str('payment_method', 10),
    'delivery_method'   => post_str('delivery_method', 10) === 'pickup' ? 'pickup' : 'ship',
    'notes'             => post_str('notes', 1000),
  ];
  if ($form['recipient_name'] === '') $loi[] = 'Vui lòng nhập họ tên người nhận.';
  if (!preg_match('/^[0-9+\-\s().]{8,20}$/', $form['recipient_phone'])) $loi[] = 'Số điện thoại không hợp lệ.';
  $nhanTaiCH = $form['delivery_method'] === 'pickup' && $coNhanTaiCH;
  if ($nhanTaiCH) {
    $form['recipient_address'] = 'Nhận tại cửa hàng: ' . shipping_settings()['store_address'];
  } else {
    $form['delivery_method'] = 'ship';
    $diaChi = vn_address_resolve($form['addr_province'], $form['addr_district'], $form['addr_ward']);
    if ($form['addr_street'] === '') $loi[] = 'Vui lòng nhập số nhà, tên đường.';
    if (!$diaChi) $loi[] = 'Vui lòng chọn đầy đủ Tỉnh/Thành phố, Quận/Huyện và Phường/Xã.';
    else $form['recipient_address'] = $form['addr_street'] . ', ' . $diaChi[2] . ', ' . $diaChi[1] . ', ' . $diaChi[0];
  }
  if (!isset($phuongThuc[$form['payment_method']])) $loi[] = 'Phương thức thanh toán không hợp lệ.';

  if (!$loi) {
    $pdo = db();
    ensure_payment_table();   // DDL tự commit nên tạo bảng trước khi mở transaction
    $pdo->beginTransaction();
    try {
      // Khóa các dòng sản phẩm để 2 người mua cùng lúc không vượt tồn kho
      $st = $pdo->prepare(
        'SELECT c.product_id, c.quantity, p.name, p.price, p.stock, p.is_active
         FROM cart c JOIN products p ON c.product_id = p.id
         WHERE c.user_id = ? FOR UPDATE'
      );
      $st->execute([$user['id']]);
      $items = $st->fetchAll();

      if (!$items) throw new RuntimeException('Giỏ hàng trống.');
      $tong = 0;
      foreach ($items as $it) {
        if (!(int)$it['is_active']) {
          throw new RuntimeException('Sản phẩm "' . $it['name'] . '" đã ngừng bán. Vui lòng xóa khỏi giỏ hàng.');
        }
        if ((int)$it['quantity'] > (int)$it['stock']) {
          throw new RuntimeException('Sản phẩm "' . $it['name'] . '" không đủ hàng (còn ' . (int)$it['stock'] . ').');
        }
        $tong += (float)$it['price'] * (int)$it['quantity'];
      }
      $bg = shipping_quote($tong, $form['addr_province'], $form['addr_district'], $form['delivery_method']);   // phí tính lại ở server
      $phiShip = $bg['fee'];
      $tienHang = $tong;
      $tong = $tienHang + $phiShip;   // tổng đơn = tiền hàng + phí vận chuyển
      if (order_needs_deposit($tienHang) !== $caoc) throw new RuntimeException('Giá trị đơn hàng đã thay đổi, vui lòng chọn lại phương thức thanh toán.');

      do {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $suffix = '';
        for ($i = 0; $i < 4; $i++) {
          $suffix .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $maDon = $suffix;
      } while (db_one('SELECT id FROM orders WHERE order_code = ?', [$maDon]));
      $pdo->prepare(
        'INSERT INTO orders (user_id, order_code, total_amount, recipient_name, recipient_phone, recipient_address, payment_method, notes, shipping_fee, shipping_zone, delivery_method)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
      )->execute([
        $user['id'], $maDon, $tong, $form['recipient_name'], $form['recipient_phone'],
        $form['recipient_address'], $form['payment_method'], $form['notes'] !== '' ? $form['notes'] : null,
        $phiShip, $bg['zone'] ?: null, $form['delivery_method'],
      ]);
      $orderId = (int)$pdo->lastInsertId();
      order_history_log($orderId, null, 'pending', 'customer', null, (int)$user['id'], null);
      $soTienDau = $tong;
      if ($caoc) {
        $coc = order_deposit_amount($tienHang);   // cọc 30% tính trên tiền hàng; phí vận chuyển nằm trong phần còn lại
        db_run("UPDATE orders SET deposit_amount = ?, balance_amount = ?, balance_status = 'pending' WHERE id = ?", [$coc, $tong - $coc, $orderId]);
        $soTienDau = $coc;
      }
      if (in_array($form['payment_method'], ['card', 'bank', 'store'], true)) payment_create($orderId, $soTienDau, $form['payment_method']);

      $insItem = $pdo->prepare('INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total) VALUES (?, ?, ?, ?, ?, ?)');
      $updStock = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?');
      foreach ($items as $it) {
        $qty = (int)$it['quantity'];
        $insItem->execute([$orderId, $it['product_id'], $qty, $it['price'], product_current_cost((int)$it['product_id']), (float)$it['price'] * $qty]);   // chốt giá vốn lúc bán
        $updStock->execute([$qty, $it['product_id'], $qty]);
        if ($updStock->rowCount() === 0) {
          throw new RuntimeException('Sản phẩm "' . $it['name'] . '" không đủ hàng.');
        }
      }
      $pdo->prepare('DELETE FROM cart WHERE user_id = ?')->execute([$user['id']]);
      $pdo->commit();

      if ($form['payment_method'] === 'card') {
        flash('info', 'Đơn ' . $maDon . ' đã được tạo. Vui lòng thanh toán trong ' . PAYMENT_TTL_MIN . ' phút.');
        redirect('pay.php?order=' . rawurlencode($maDon));
      }
      if ($form['payment_method'] === 'bank') {
        payment_bank_notify($orderId, 'waiting');
        flash('info', 'Đơn ' . $maDon . ' đã được tạo. Vui lòng chuyển khoản trong ' . BANK_TTL_HOURS . ' giờ theo thông tin bên dưới.');
        redirect('pay.php?order=' . rawurlencode($maDon));
      }
      if ($form['payment_method'] === 'store') {
        payment_bank_notify($orderId, 'waiting');
        flash('info', 'Đơn ' . $maDon . ' đã được tạo. Vui lòng đến cửa hàng đặt cọc trong ' . STORE_TTL_HOURS . ' giờ.');
        redirect('pay.php?order=' . rawurlencode($maDon));
      }
      flash('ok', 'Đặt hàng thành công! Mã đơn hàng: ' . $maDon);
      redirect('orders.php');
    } catch (RuntimeException $ex) {
      $pdo->rollBack();
      $loi[] = $ex->getMessage();
      $cart = cart_items();
    } catch (Throwable $ex) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      error_log('Checkout error: ' . $ex->getMessage());
      $loi[] = 'Có lỗi khi đặt hàng, vui lòng thử lại.';
    }
  }
}

$tieuDe = 'Thanh toán';
$tong = cart_total($cart);
include 'includes/header.php';
?>
<section class="container">
  <h2 class="center">Thanh toán</h2>
  <div class="two-col">
    <form method="post" class="panel">
      <?= csrf_field() ?>
      <h3>Thông tin nhận hàng</h3>
      <?php foreach ($loi as $l): ?><p class="flash err"><?= e($l) ?></p><?php endforeach; ?>

      <label for="rn">Họ tên người nhận *</label>
      <input id="rn" type="text" name="recipient_name" value="<?= e($form['recipient_name']) ?>" maxlength="100" required>
      <label for="rp">Số điện thoại *</label>
      <input id="rp" type="tel" name="recipient_phone" value="<?= e($form['recipient_phone']) ?>" maxlength="20" required>
      <?php if ($coNhanTaiCH): ?>
      <label>Hình thức nhận hàng</label>
      <div class="delivery-choice">
        <label><input type="radio" name="delivery_method" value="ship"<?= $form['delivery_method'] !== 'pickup' ? ' checked' : '' ?>> <span>Giao tận nơi (tính phí theo khu vực)</span></label>
        <label><input type="radio" name="delivery_method" value="pickup"<?= $form['delivery_method'] === 'pickup' ? ' checked' : '' ?>> <span>Nhận tại cửa hàng – miễn phí vận chuyển<small class="muted"><?= e(shipping_settings()['store_address']) ?></small></span></label>
      </div>
      <?php endif; ?>
      <div id="addr-box">
      <label for="ap">Tỉnh / Thành phố *</label>
      <select id="ap" name="addr_province" required data-selected="<?= e($form['addr_province']) ?>"><option value="">-- Chọn Tỉnh / Thành phố --</option></select>
      <label for="ad">Quận / Huyện *</label>
      <select id="ad" name="addr_district" required disabled data-selected="<?= e($form['addr_district']) ?>"><option value="">-- Chọn Quận / Huyện --</option></select>
      <label for="aw">Phường / Xã *</label>
      <select id="aw" name="addr_ward" required disabled data-selected="<?= e($form['addr_ward']) ?>"><option value="">-- Chọn Phường / Xã --</option></select>
      <label for="as">Số nhà, tên đường *</label>
      <input id="as" type="text" name="addr_street" value="<?= e($form['addr_street']) ?>" maxlength="150" placeholder="Ví dụ: 12 Nguyễn Huệ" required>
      </div>
      <label for="pm">Phương thức thanh toán</label>
      <?php if ($caoc): $cocHT = order_deposit_amount($tongGio); ?>
        <p class="flash info">Đơn trên <?= tien(DEPOSIT_THRESHOLD) ?> cần <b>đặt cọc <?= (int)DEPOSIT_PERCENT ?>%</b> (<?= tien($cocHT) ?>). Phần còn lại (<?= tien($tongGio - $cocHT) ?>) bạn thanh toán sau khi nhận hàng, ngay trong mục "Đơn hàng của tôi".</p>
      <?php endif; ?>
      <select id="pm" name="payment_method">
        <?php foreach ($phuongThuc as $k => $v): ?>
          <option value="<?= e($k) ?>"<?= $form['payment_method'] === $k ? ' selected' : '' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select>
      <label for="nt">Ghi chú</label>
      <textarea id="nt" name="notes" rows="3" maxlength="1000" placeholder="Ghi chú cho đơn hàng (tùy chọn)"><?= e($form['notes']) ?></textarea>
      <button class="btn mt" type="submit">Xác nhận đặt hàng</button>
    </form>

    <div class="panel">
      <h3>Chi tiết đơn hàng</h3>
      <?php foreach ($cart as $item): ?>
        <div class="line">
          <img src="<?= e(img_url($item['image'])) ?>" alt="" data-fallback="<?= e(url('images/placeholder.svg')) ?>">
          <div><?= e($item['name']) ?><br><small class="muted">Số lượng: <?= (int)$item['quantity'] ?></small></div>
          <b><?= tien($item['line_total']) ?></b>
        </div>
      <?php endforeach; ?>
      <p class="sum"><span>Tạm tính</span><span><?= tien($tong) ?></span></p>
      <p class="sum"><span>Phí vận chuyển</span><span id="ship-fee">Chọn địa chỉ để tính phí</span></p>
      <p class="muted" id="ship-note"><small>Miễn phí / giảm phí vận chuyển cho đơn từ <?= tien(shipping_settings()['free_threshold']) ?> tiền hàng.</small></p>
      <p class="sum total"><span>Tổng cộng</span><span id="ship-total"><?= tien($tong) ?></span></p>
      <?php if ($caoc): ?>
        <p class="sum"><span>Đặt cọc ngay (<?= (int)DEPOSIT_PERCENT ?>%)</span><span><b id="ship-deposit"><?= tien(order_deposit_amount($tong)) ?></b></span></p>
        <p class="sum"><span>Còn lại sau khi giao hàng</span><span id="ship-balance"><?= tien($tong - order_deposit_amount($tong)) ?></span></p>
      <?php endif; ?>
    </div>
  </div>
</section>
<script src="<?= e(url('js/shipping.js')) ?>?v=<?= (int)@filemtime(APP_ROOT . '/js/shipping.js') ?>" data-endpoint="<?= e(url('shipping-fee.php')) ?>" defer></script>
<script src="<?= e(url('js/address.js')) ?>?v=<?= (int)@filemtime(APP_ROOT . '/js/address.js') ?>" data-src="<?= e(url('js/vn-address.json')) ?>" defer></script>
<?php include 'includes/footer.php'; ?>
