<?php
require 'includes/bootstrap.php';
$user = require_login('orders.php');
$tieuDe = 'Đơn hàng của tôi';

// Khách hủy đơn: chỉ nhận POST (bootstrap đã kiểm tra CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_str('action', 20) === 'cancel') {
  [$ok, $msg] = $user['role'] === 'employee'
    ? [false, 'Nhân viên không được phép hủy đơn hàng.']
    : customer_cancel_order(post_int('order_id'), (int)$user['id'], post_str('reason', 500));
  flash($ok ? 'ok' : 'err', $msg);
  redirect('orders.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_str('action', 20) === 'review') {
  $orderId = post_int('order_id');
  $productId = post_int('product_id');
  $rating = post_int('rating');
  $comment = trim(post_str('comment', 1000));
  $order = db_one("SELECT id FROM orders WHERE id = ? AND user_id = ? AND status = 'delivered'", [$orderId, (int)$user['id']]);
  $purchased = $order ? db_one('SELECT id FROM order_items WHERE order_id = ? AND product_id = ?', [$orderId, $productId]) : null;
  $existing = $order ? db_one('SELECT id FROM product_reviews WHERE order_id = ? AND product_id = ? AND user_id = ?', [$orderId, $productId, (int)$user['id']]) : null;

  if (!$order || !$purchased) {
    flash('err', 'Chỉ có thể đánh giá sản phẩm trong đơn đã giao.');
  } elseif ($rating < 1 || $rating > 5) {
    flash('err', 'Vui lòng chọn từ 1 đến 5 sao.');
  } elseif (mb_strlen($comment) < 5) {
    flash('err', 'Nội dung đánh giá phải có ít nhất 5 ký tự.');
  } elseif ($existing) {
    flash('err', 'Bạn đã đánh giá sản phẩm này trong đơn hàng.');
  } else {
    db_run(
      'INSERT INTO product_reviews (order_id, product_id, user_id, rating, comment) VALUES (?, ?, ?, ?, ?)',
      [$orderId, $productId, (int)$user['id'], $rating, $comment]
    );
    flash('ok', 'Cảm ơn bạn đã gửi đánh giá.');
  }
  redirect('orders.php');
}

payment_expire_stale();
$orders = db_all('SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC, id DESC', [$user['id']]);

// Lấy sản phẩm của tất cả đơn bằng 1 truy vấn
$itemsByOrder = [];
if ($orders) {
  $ids = array_map('intval', array_column($orders, 'id'));
  $marks = implode(',', array_fill(0, count($ids), '?'));
  foreach (db_all(
    "SELECT oi.*, p.name, p.image FROM order_items oi
     LEFT JOIN products p ON oi.product_id = p.id
     WHERE oi.order_id IN ($marks) ORDER BY oi.id", $ids) as $r) {
    $itemsByOrder[(int)$r['order_id']][] = $r;
  }
}

include 'includes/header.php';
?>
<section class="container">
  <h2 class="center">Lịch sử đơn hàng</h2>

  <?php if (!$orders): ?>
    <p class="center">Bạn chưa có đơn hàng nào. <a href="<?= e(url('products.php')) ?>">Mua sắm ngay</a></p>
  <?php endif; ?>

  <?php foreach ($orders as $o): ?>
    <div class="panel order">
      <div class="order-head">
        <div>
          <h3>Mã đơn: <?= e($o['order_code']) ?></h3>
          <small class="muted">Ngày đặt: <?= e(date('d/m/Y H:i', strtotime($o['created_at']))) ?></small>
          <?php if ($o['status'] === 'delivered' && !empty($o['delivered_at'])): ?><br><small class="muted">Đã giao ngày: <?= e(date('d/m/Y H:i', strtotime($o['delivered_at']))) ?></small><?php endif; ?>
        </div>
        <span class="status status-<?= e($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span>
      </div>
      <p class="muted">
        Người nhận: <?= e($o['recipient_name']) ?> · SĐT: <?= e($o['recipient_phone']) ?><br>
        Địa chỉ: <?= e($o['recipient_address']) ?> · Thanh toán: <?= e(payment_method_label($o['payment_method'])) ?>
      </p>
      <?php foreach ($itemsByOrder[(int)$o['id']] ?? [] as $it): ?>
        <div class="line">
          <img src="<?= e(img_url($it['image'])) ?>" alt="" data-fallback="<?= e(url('images/placeholder.svg')) ?>">
          <div><?= e($it['name'] ?? 'Sản phẩm đã ngừng bán') ?><br>
            <small class="muted"><?= tien($it['price']) ?> × <?= (int)$it['quantity'] ?></small></div>
          <b><?= tien($it['total']) ?></b>
        </div>
      <?php endforeach; ?>
      <p class="sum"><span>Tiền hàng</span><span><?= tien(order_goods_amount($o)) ?></span></p>
      <p class="sum"><span>Phí vận chuyển · <?= e(order_delivery_text($o)) ?></span><span><?= (float)$o['shipping_fee'] > 0 ? tien($o['shipping_fee']) : 'Miễn phí' ?></span></p>
      <p class="sum total"><span>Tổng thanh toán</span><span><?= tien($o['total_amount']) ?></span></p>
      <?php if (in_array($o['payment_method'], ['card', 'bank', 'store'], true)): $pay = payment_get((int)$o['id']); ?>
        <p class="pay-state pay-<?= e($pay['status'] ?? 'pending') ?>"><?= $o['deposit_amount'] !== null ? 'Đặt cọc ' . (int)DEPOSIT_PERCENT . '% (' . e(tien($o['deposit_amount'])) . ') ' : 'Thanh toán ' ?><?= ['bank' => 'chuyển khoản', 'store' => 'tại cửa hàng', 'card' => 'bằng thẻ'][$o['payment_method']] ?>: <b><?= e(payment_status_label($pay['status'] ?? 'pending')) ?></b>
          <?php if (!empty($pay['card_last4'])): ?> · <?= e($pay['card_brand']) ?> ••••<?= e($pay['card_last4']) ?><?php endif; ?>
          <?php if ($o['status'] === 'pending' && $pay && $pay['status'] !== 'paid'): ?>
            <a class="btn-small" href="<?= e(url('pay.php?order=' . rawurlencode($o['order_code']))) ?>"><?= $o['payment_method'] === 'bank' ? 'Xem thông tin chuyển khoản' : ($o['payment_method'] === 'store' ? 'Xem hướng dẫn đặt cọc' : 'Thanh toán ngay') ?></a>
          <?php endif; ?></p>
      <?php endif; ?>
      <?php if ($o['deposit_amount'] !== null && $o['status'] !== 'cancelled'): ?>
        <p class="pay-state pay-<?= $o['balance_status'] === 'paid' ? 'paid' : 'pending' ?>">Phần còn lại sau khi giao (<?= e(tien($o['balance_amount'])) ?>):
          <b><?= $o['balance_status'] === 'paid' ? 'Đã thanh toán (' . e(payment_balance_method_label($o['balance_method'] ?? '')) . ')' . ($o['balance_paid_at'] ? ' · ' . e(ngay_gio($o['balance_paid_at'])) : '') : ($o['status'] === 'delivered' ? 'Chưa thanh toán' : 'Thanh toán sau khi nhận hàng') ?></b>
          <?php if ($o['balance_status'] === 'pending' && ($pay['status'] ?? '') === 'paid'): ?>
            <?php if (!empty($o['balance_method'])): ?><small class="muted">· Đã chọn: <?= e(payment_balance_method_label($o['balance_method'])) ?></small><?php endif; ?>
            <a class="btn-small" href="<?= e(url('pay-balance.php?order=' . rawurlencode($o['order_code']))) ?>"><?= $o['status'] === 'delivered' ? 'Thanh toán phần còn lại' : 'Chọn cách thanh toán phần còn lại' ?></a>
          <?php endif; ?></p>
      <?php endif; ?>
      <?php $lichSu = order_history_get((int)$o['id']); if ($lichSu): ?>
        <details class="order-history"><summary>Lịch sử đơn hàng</summary>
          <ol class="wn-timeline">
            <?php foreach ($lichSu as $h): ?>
              <li class="wn-tl-<?= e($h['to_status']) ?>"><b><?= $h['from_status'] === null ? 'Đặt hàng' : e(order_status_label($h['to_status'])) ?></b>
                <span class="muted">· <?= e(ngay_gio($h['created_at'])) ?></span></li>
            <?php endforeach; ?>
          </ol>
        </details>
      <?php endif; ?>
      <?php if ($o['status'] === 'cancelled' && !empty($o['cancel_reason'])): ?>
        <p class="cancel-note"><b>Lý do hủy:</b> <?= e($o['cancel_reason']) ?></p>
      <?php elseif ($o['status'] === 'delivered'): ?>
        <?php foreach ($itemsByOrder[(int)$o['id']] ?? [] as $it):
          if (empty($it['product_id'])) continue;
          $review = db_one(
            'SELECT rating, comment, reply, status FROM product_reviews WHERE order_id = ? AND product_id = ? AND user_id = ?',
            [(int)$o['id'], (int)$it['product_id'], (int)$user['id']]
          );
        ?>
          <details class="review-box">
            <summary class="btn-small"><?= $review ? 'Xem đánh giá: ' . e($it['name'] ?? 'Sản phẩm') : 'Đánh giá: ' . e($it['name'] ?? 'Sản phẩm') ?></summary>
            <?php if ($review): ?>
              <p><b><?= (int)$review['rating'] ?> sao</b></p>
              <p><?= e($review['comment']) ?></p>
              <?php if (!empty($review['reply'])): ?><p class="review-reply"><b>Phản hồi cửa hàng:</b> <?= e($review['reply']) ?></p><?php endif; ?>
            <?php else: ?>
              <form method="post" class="review-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="review">
                <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                <input type="hidden" name="product_id" value="<?= (int)$it['product_id'] ?>">
                <label>Số sao
                  <select name="rating" required>
                    <option value="">Chọn đánh giá</option>
                    <option value="5">5 sao - Rất hài lòng</option>
                    <option value="4">4 sao - Hài lòng</option>
                    <option value="3">3 sao - Bình thường</option>
                    <option value="2">2 sao - Không hài lòng</option>
                    <option value="1">1 sao - Rất tệ</option>
                  </select>
                </label>
                <label>Nhận xét
                  <textarea name="comment" minlength="5" maxlength="1000" rows="3" required placeholder="Chia sẻ trải nghiệm của bạn..."></textarea>
                </label>
                <button type="submit" class="btn-small">Gửi đánh giá</button>
              </form>
            <?php endif; ?>
          </details>
        <?php endforeach; ?>
      <?php elseif ($user['role'] !== 'employee' && order_customer_can_cancel($o['status'])): ?>
        <details class="cancel-box">
          <summary class="btn-small btn-cancel">Hủy đơn hàng</summary>
          <form method="post" data-confirm="Bạn chắc chắn muốn hủy đơn <?= e($o['order_code']) ?>? Thao tác này không thể hoàn tác.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel">
            <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
            <label for="reason-<?= (int)$o['id'] ?>">Lý do hủy đơn <span class="muted">(bắt buộc)</span></label>
            <textarea id="reason-<?= (int)$o['id'] ?>" name="reason" rows="3" minlength="5" maxlength="500" required
                      placeholder="Ví dụ: Tôi đặt nhầm sản phẩm, muốn đổi địa chỉ giao hàng, không còn nhu cầu..."></textarea>
            <button type="submit" class="btn-small btn-cancel">Xác nhận hủy đơn</button>
          </form>
        </details>
      <?php elseif ($o['status'] === 'shipped'): ?>
        <p class="muted order-actions"><small>Đơn hàng đang được giao nên không thể tự hủy. Vui lòng liên hệ cửa hàng nếu cần hỗ trợ.</small></p>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</section>
<?php include 'includes/footer.php'; ?>
