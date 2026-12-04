<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_str('action', 20) === 'status') {
  $id = post_int('order_id');
  [$ok, $msg] = admin_set_order_status($id, post_str('status', 20));
  flash($ok ? 'ok' : 'err', $msg);
  admin_area_redirect('admin/order.php?id=' . $id);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_str('action', 20) === 'confirm_payment') {
  require_perm('orders.manage');
  $id = post_int('order_id');
  [$ok, $msg] = payment_bank_confirm($id);
  flash($ok ? 'ok' : 'err', $msg);
  admin_area_redirect('admin/order.php?id=' . $id);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_str('action', 20) === 'confirm_balance') {
  require_perm('orders.manage');
  $id = post_int('order_id');
  [$ok, $msg] = payment_balance_confirm($id, post_str('balance_method', 10));
  flash($ok ? 'ok' : 'err', $msg);
  admin_area_redirect('admin/order.php?id=' . $id);
}

$rows = $id ? admin_attach_items(db_all(
  'SELECT o.*, u.username FROM orders o LEFT JOIN users u ON u.id = o.user_id WHERE o.id = ?', [$id])) : [];
if (!$rows) {
  abort_page(404, 'Không tìm thấy đơn hàng', 'Đơn hàng không tồn tại.');
}
$o = $rows[0];
$final = !order_next_statuses($o['status']);
$orderStatuses = admin_order_statuses();
if ($admin['role'] === 'employee') $orderStatuses = array_values(array_diff($orderStatuses, ['cancelled']));
$tieuDe = 'Quản trị – Đơn ' . $o['order_code'];

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('orders'); ?>
  <a class="wn-back" href="<?= e(admin_area_url('admin/orders.php')) ?>">← Quay lại danh sách đơn hàng</a>

  <div class="wn-panel wn-formbox">
    <div class="wn-order-head">
      <div>
        <h2>Mã đơn hàng: <?= e($o['order_code']) ?></h2>
        <p class="wn-muted">Ngày đặt: <?= e(ngay_gio($o['created_at'])) ?></p>
        <?php if ($o['status'] === 'delivered' && !empty($o['delivered_at'])): ?><p class="wn-muted">Ngày giao: <?= e(ngay_gio($o['delivered_at'])) ?></p><?php endif; ?>
      </div>
      <div>
        <?php if ($final): ?>
          <span class="status status-<?= e($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span>
        <?php else: ?>
          <form method="post" class="wn-inline-filter">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="status">
            <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
            <select name="status" data-autosubmit data-cancel-url="<?= e(admin_area_url('admin/order-cancel.php?id=' . (int)$o['id'])) ?>" data-confirm-any="Chuyển đơn hàng sang trạng thái &quot;{status}&quot;? Sau khi chuyển sẽ không thể quay lại bước trước." aria-label="Trạng thái">
              <?php foreach ($orderStatuses as $s): $cur = ($o['status'] === $s); ?>
                <option value="<?= e($s) ?>"<?= $cur ? ' selected' : (order_can_transition($o['status'], $s) ? '' : ' disabled') ?>><?= e(order_status_label($s)) ?></option>
              <?php endforeach; ?>
            </select>
          </form>
          <?php if (is_admin() && order_can_transition($o['status'], 'cancelled')): ?>
            <a class="wn-btn-gray" href="<?= e(admin_area_url('admin/order-cancel.php?id=' . (int)$o['id'])) ?>">Hủy đơn hàng</a>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    <div class="wn-info">
      <div>
        <p><b>Người nhận:</b> <?= e($o['recipient_name']) ?></p>
        <p><b>SĐT:</b> <?= e($o['recipient_phone']) ?></p>
        <p><b>Tài khoản:</b> <?= e($o['username'] ?? '(đã xóa)') ?></p>
      </div>
      <div>
        <p><b>Địa chỉ:</b> <?= e($o['recipient_address']) ?></p>
        <p><b>Thanh toán:</b> <?= e(payment_method_label($o['payment_method'])) ?>
          <?php if (in_array($o['payment_method'], ['card', 'bank', 'store'], true)): $pay = payment_get((int)$o['id']); ?>
            · <?= $o['deposit_amount'] !== null ? 'cọc ' . e(tien($o['deposit_amount'])) . ' · ' : '' ?><?= e($pay ? payment_status_label($pay['status']) : 'Chưa có giao dịch') ?>
            <?php if (in_array($o['payment_method'], ['bank', 'store'], true) && $pay && $pay['status'] !== 'paid' && $pay['status'] !== 'refunded' && $o['status'] !== 'cancelled'): ?>
              <form method="post" class="wn-inline-filter" data-confirm="Xác nhận đã nhận <?= e(tien($pay['amount'])) ?> <?= $o['payment_method'] === 'store' ? 'tiền cọc tại cửa hàng' : 'chuyển khoản' ?> cho đơn <?= e($o['order_code']) ?>?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="confirm_payment">
                <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                <button type="submit" class="btn-small"><?= $o['payment_method'] === 'store' ? 'Xác nhận đã nhận tiền cọc' : 'Xác nhận đã nhận tiền' ?></button>
              </form>
            <?php endif; ?>
            <?php if ($pay && $pay['status'] === 'paid' && $o['payment_method'] === 'bank'): ?><br><small class="muted">Nhận tiền lúc <?= e(ngay_gio($pay['paid_at'])) ?> · Nội dung CK: <?= e($o['order_code']) ?></small><?php endif; ?>
            <?php if ($pay && $pay['status'] === 'paid' && $o['payment_method'] === 'store'): ?><br><small class="muted">Nhận cọc lúc <?= e(ngay_gio($pay['paid_at'])) ?></small><?php endif; ?>
            <?php if ($pay && $pay['card_last4']): ?><br><small class="muted"><?= e($pay['card_brand']) ?> ••••<?= e($pay['card_last4']) ?> · Mã GD: <?= e($pay['txn_ref']) ?></small><?php endif; ?>
          <?php endif; ?></p>
        <?php if ($o['deposit_amount'] !== null): ?>
          <p><b>Phần còn lại:</b> <?= e(tien($o['balance_amount'])) ?> ·
            <?php if ($o['balance_status'] === 'paid'): ?>Đã thanh toán<?= $o['balance_method'] === 'card' ? ' bằng thẻ ••••' . e((string)$o['balance_card_last4']) : ' (' . e(payment_balance_method_label($o['balance_method'] ?? '')) . ')' ?> lúc <?= e(ngay_gio($o['balance_paid_at'])) ?>
            <?php elseif ($o['status'] !== 'cancelled'): ?><b><?= $o['status'] === 'delivered' ? 'Khách còn nợ' : 'Chưa thu' ?></b>
              <?php if (!empty($o['balance_method'])): ?><small class="muted">· khách chọn: <?= e(payment_balance_method_label($o['balance_method'])) ?></small><?php endif; ?>
              <?php if (can('orders.manage')): ?>
              <?php /* Ghi nhận đã thu phần còn lại: tiền mặt tại cửa hàng / COD khi giao / chuyển khoản (xem GHI CHÚ đặt cọc ở includes/payment.php) */ ?>
              <form method="post" class="wn-inline-filter" data-confirm="Xác nhận đã thu phần còn lại <?= e(tien($o['balance_amount'])) ?> của đơn <?= e($o['order_code']) ?>?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="confirm_balance">
                <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                <select name="balance_method" aria-label="Cách thu phần còn lại">
                  <?php foreach (['store' => 'Tiền mặt tại cửa hàng', 'cod' => 'COD', 'bank' => 'Chuyển khoản'] as $k => $v): ?>
                    <option value="<?= e($k) ?>"<?= ($o['balance_method'] ?: ($o['status'] === 'delivered' ? 'bank' : 'cod')) === $k ? ' selected' : '' ?>><?= e($v) ?></option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" class="btn-small">Xác nhận đã thu phần còn lại</button>
              </form>
              <?php endif; ?>
            <?php elseif ($o['status'] === 'cancelled'): ?>Không thu (đơn đã hủy)
            <?php else: ?>Thu sau khi giao hàng<?php endif; ?></p>
        <?php endif; ?>
        <?php if (!empty($o['notes'])): ?><p><b>Ghi chú:</b> <?= e($o['notes']) ?></p><?php endif; ?>
        <?php if ($o['status'] === 'cancelled' && !empty($o['cancel_reason'])): ?><p><b>Lý do hủy (<?= e(['customer' => 'khách nhập', 'admin' => 'quản trị nhập', 'system' => 'hệ thống tự hủy'][$o['cancelled_by'] ?? ''] ?? 'không rõ người hủy') ?>):</b> <?= e($o['cancel_reason']) ?></p><?php endif; ?>
      </div>
    </div>

    <table class="wn-table wn-items">
      <thead><tr><th>Ảnh</th><th>Sản phẩm</th><th>Đơn giá</th><th>Giá vốn</th><th>SL</th><th>Thành tiền</th><th>Lợi nhuận</th></tr></thead>
      <tbody>
        <?php foreach ($o['items'] as $it): ?>
          <tr>
            <td><img class="wn-thumb" src="<?= e(img_url($it['image'] ?? '')) ?>" alt="" data-fallback="<?= e(url('images/placeholder.svg')) ?>"></td>
            <td><?= e($it['name'] ?? 'Sản phẩm đã xóa') ?></td>
            <td><?= tien($it['price']) ?></td>
            <td><?= $it['unit_cost'] !== null ? tien($it['unit_cost']) : '—' ?></td>
            <td><?= (int)$it['quantity'] ?></td>
            <td><?= tien($it['total']) ?></td>
            <td><?php if ($o['status'] === 'cancelled' || $it['unit_cost'] === null): ?>—<?php else: $lai = (float)$it['total'] - (int)$it['quantity'] * (float)$it['unit_cost']; ?><span class="<?= $lai >= 0 ? 'wn-green' : 'wn-red' ?>"><?= tien($lai) ?></span><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div class="wn-row"><span>Tiền hàng:</span><span><?= tien(order_goods_amount($o)) ?></span></div>
    <div class="wn-row"><span>Phí vận chuyển (<?= e(order_delivery_text($o)) ?>):</span><span><?= (float)$o['shipping_fee'] > 0 ? tien($o['shipping_fee']) : 'Miễn phí' ?></span></div>
    <div class="wn-row wn-total"><span>Tổng thanh toán:</span><span><?= tien($o['total_amount']) ?></span></div>

    <h3 class="wn-history-title">Lịch sử đơn hàng <a class="wn-link-blue wn-hint-inline" href="<?= e(admin_area_url('admin/order-history.php?order_id=' . (int)$o['id'])) ?>">Xem trang lịch sử</a></h3>
    <?php $lichSu = order_history_get((int)$o['id']); ?>
    <?php if (!$lichSu): ?>
      <p class="muted">Chưa có lịch sử.</p>
    <?php else: ?>
      <ol class="wn-timeline">
        <?php foreach ($lichSu as $h): ?>
          <li class="wn-tl-<?= e($h['to_status']) ?>">
            <div><b><?= $h['from_status'] === null ? 'Đặt hàng' : e(order_status_label($h['from_status'])) . ' → ' . e(order_status_label($h['to_status'])) ?></b>
              <span class="muted">· <?= e(ngay_gio($h['created_at'])) ?> · <?= e(order_history_actor_label($h)) ?></span></div>
            <?php if (!empty($h['note'])): ?><div class="wn-tl-note"><?= e($h['note']) ?></div><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>
  </div>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
