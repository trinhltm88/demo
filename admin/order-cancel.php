<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : (int)post_int('order_id');
$o = $id ? db_one('SELECT o.*, u.email AS user_email, u.full_name FROM orders o LEFT JOIN users u ON u.id = o.user_id WHERE o.id = ?', [$id]) : null;
if (!$o) {
  abort_page(404, 'Không tìm thấy đơn hàng', 'Đơn hàng không tồn tại.');
}
if (!is_admin()) {
  flash('err', 'Chỉ quản trị viên mới được hủy đơn hàng.');
  admin_area_redirect('admin/order.php?id=' . $id);
}
if (!order_can_transition($o['status'], 'cancelled')) {
  flash('err', 'Đơn hàng này không thể hủy (đã giao hoặc đã hủy).');
  admin_area_redirect('admin/order.php?id=' . $id);
}

$reasons = admin_cancel_reasons();
$key = '';
$note = '';
$loi = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $key = post_str('reason', 30);
  $note = post_str('note', 400);
  [$text, $err] = admin_cancel_reason_text($key, $note);
  if ($err) {
    $loi = $err;
  } else {
    [$ok, $msg] = admin_set_order_status($id, 'cancelled', $text);
    flash($ok ? 'ok' : 'err', $msg);
    admin_area_redirect('admin/order.php?id=' . $id);
  }
}

$pay = in_array($o['payment_method'], ['card', 'bank', 'store'], true) ? payment_get($id) : null;
$tieuDe = 'Quản trị – Hủy đơn ' . $o['order_code'];
include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('orders'); ?>
  <a class="wn-back" href="<?= e(admin_area_url('admin/order.php?id=' . $id)) ?>">← Quay lại chi tiết đơn hàng</a>

  <div class="wn-panel wn-formbox">
    <h2>Hủy đơn hàng <?= e($o['order_code']) ?></h2>
    <p><b>Khách hàng:</b> <?= e($o['full_name'] ?: $o['recipient_name']) ?> · <b>Tổng tiền:</b> <?= tien($o['total_amount']) ?> · <b>Trạng thái:</b> <?= e(order_status_label($o['status'])) ?></p>

    <?php if ($loi): ?><p class="flash err"><?= e($loi) ?></p><?php endif; ?>

    <form method="post" class="wn-form">
      <?= csrf_field() ?>
      <input type="hidden" name="order_id" value="<?= (int)$id ?>">
      <div class="wn-span2">
        <label for="reason">Lý do hủy *</label>
        <select id="reason" name="reason" required>
          <option value="">Chọn lý do</option>
          <?php foreach ($reasons as $k => $r): ?>
            <option value="<?= e($k) ?>"<?= $key === $k ? ' selected' : '' ?>><?= e($r[0]) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="wn-span2">
        <label for="note">Ghi chú <span class="wn-hint-inline">(bắt buộc với "Đã nhắn tin với khách" và "Lý do khác": ghi kênh nhắn tin và khách trả lời gì)</span></label>
        <textarea id="note" name="note" rows="3" maxlength="400" placeholder="Ví dụ: Đã nhắn Zalo lúc 10:30, khách trả lời không cần nữa"><?= e($note) ?></textarea>
      </div>

      <ul class="wn-hint wn-span2">
        <li>Tồn kho các sản phẩm trong đơn sẽ được hoàn lại.</li>
        <?php if ($pay && $pay['status'] === 'paid'): ?><li><?= $o['payment_method'] === 'store' ? 'Đơn đã nhận tiền cọc tại cửa hàng: giao dịch sẽ được đánh dấu "Đã hoàn tiền"; cửa hàng cần hoàn lại tiền cọc cho khách.' : ($o['payment_method'] === 'bank' ? 'Đơn đã nhận tiền chuyển khoản: giao dịch sẽ được đánh dấu "Đã hoàn tiền"; cửa hàng cần chuyển khoản hoàn lại cho khách.' : 'Đơn đã thanh toán thẻ: giao dịch sẽ được đánh dấu "Đã hoàn tiền".') ?></li><?php endif; ?>
        <li>Email báo hủy kèm lý do sẽ được gửi tới <b><?= e($o['user_email'] ?: 'khách (chưa có email)') ?></b>.</li>
        <li>Sau khi hủy không thể đổi trạng thái đơn nữa.</li>
      </ul>

      <div class="wn-span2 wn-form-actions">
        <a class="wn-btn-gray" href="<?= e(admin_area_url('admin/order.php?id=' . $id)) ?>">Không hủy</a>
        <button type="submit" class="wn-btn" data-confirm="Xác nhận hủy đơn <?= e($o['order_code']) ?>?">Xác nhận hủy đơn</button>
      </div>
    </form>
  </div>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
