<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
$tieuDe = 'Quản trị – Hồ sơ khách hàng';

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = post_str('action', 30);
  if ($action === 'toggle_active') {
    require_perm('customers.manage');
    db_run('UPDATE users SET is_active = 1 - is_active WHERE id = ? AND role = \'customer\'', [$id]);
    flash('ok', 'Đã cập nhật trạng thái tài khoản khách hàng.');
  } elseif ($action === 'save_internal') {
    require_perm('customers.manage');
    $tier = post_str('customer_tier', 10);
    if (!in_array($tier, ['regular', 'vip'], true)) {
      flash('err', 'Hạng khách hàng không hợp lệ.');
    } else {
      db_run(
        'UPDATE users SET internal_note = ?, customer_tier = ? WHERE id = ? AND role = \'customer\'',
        [post_str('internal_note', 5000), $tier, $id]
      );
      flash('ok', 'Đã lưu ghi chú và hạng khách hàng.');
    }
  }
  admin_area_redirect('admin/customer.php?id=' . $id);
}
$customer = $id > 0
  ? db_one("SELECT id, username, full_name, email, phone, address, created_at, is_active, internal_note, customer_tier FROM users WHERE id = ? AND role = 'customer'", [$id])
  : null;
if (!$customer) {
  flash('err', 'Không tìm thấy khách hàng.');
  admin_area_redirect('admin/customers.php');
}

$summary = db_one(
  "SELECT COUNT(*) AS order_count,
          SUM(status = 'delivered') AS delivered_count,
          COALESCE(SUM(CASE WHEN status = 'delivered' THEN total_amount - shipping_fee ELSE 0 END), 0) AS delivered_total,
          MAX(created_at) AS last_order
   FROM orders WHERE user_id = ?",
  [$id]
);
$orders = db_all(
  'SELECT id, order_code, total_amount, status, created_at
   FROM orders WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 10',
  [$id]
);

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('customers'); ?>
  <a class="wn-back" href="<?= e(admin_area_url('admin/customers.php')) ?>">← Quay lại danh sách khách hàng</a>

  <div class="wn-order-head">
    <div>
      <h2><?= e($customer['full_name'] ?: $customer['username']) ?></h2>
      <p class="wn-muted">Hồ sơ khách hàng · @<?= e($customer['username']) ?></p>
    </div>
    <a class="wn-btn" href="<?= e(admin_area_url('admin/orders.php?customer=' . (int)$customer['id'])) ?>">Xem tất cả đơn hàng</a>
    <?php if (can('customers.manage')): ?>
      <form method="post"<?= (int)$customer['is_active'] ? ' data-confirm="Khóa tài khoản khách hàng này? Khách sẽ không thể đăng nhập cho đến khi được mở khóa."' : '' ?>>
        <?= csrf_field() ?><input type="hidden" name="action" value="toggle_active">
        <button class="wn-btn" type="submit"><?= (int)$customer['is_active'] ? 'Khóa tài khoản' : 'Mở khóa tài khoản' ?></button>
      </form>
    <?php endif; ?>
  </div>
  <?php if (!(int)$customer['is_active']): ?><p class="flash err">Tài khoản khách hàng đang bị khóa.</p><?php endif; ?>

  <div class="wn-stats wn-stats-3">
    <div class="wn-stat"><h3>Tổng đơn hàng</h3><p><?= (int)$summary['order_count'] ?></p></div>
    <div class="wn-stat"><h3>Đơn đã giao</h3><p class="c-green"><?= (int)$summary['delivered_count'] ?></p></div>
    <?php if (can('customers.view_revenue')): ?><div class="wn-stat"><h3>Đã chi tiêu</h3><p class="c-amber"><?= tien($summary['delivered_total']) ?></p><small>Chỉ tính đơn đã giao</small></div><?php endif; ?>
  </div>

  <div class="wn-panel wn-customer-profile">
    <h3>Thông tin liên hệ</h3>
    <div class="wn-customer-info">
      <p><strong>Email</strong><span><?= e($customer['email']) ?></span></p>
      <p><strong>Số điện thoại</strong><span><?= e($customer['phone'] ?: 'Chưa cập nhật') ?></span></p>
      <p><strong>Địa chỉ</strong><span><?= nl2br(e($customer['address'] ?: 'Chưa cập nhật')) ?></span></p>
      <p><strong>Ngày tham gia</strong><span><?= e(ngay_gio($customer['created_at'])) ?></span></p>
      <p><strong>Đơn gần nhất</strong><span><?= $summary['last_order'] ? e(ngay_gio($summary['last_order'])) : 'Chưa có đơn hàng' ?></span></p>
      <p><strong>Hạng khách hàng</strong><span><?= $customer['customer_tier'] === 'vip' ? 'VIP' : 'Thường' ?></span></p>
    </div>
  </div>

  <?php if (can('customers.manage')): ?>
    <form method="post" class="wn-panel wn-customer-profile">
      <?= csrf_field() ?><input type="hidden" name="action" value="save_internal">
      <h3>Thông tin nội bộ</h3>
      <label for="customer_tier">Phân hạng</label>
      <select id="customer_tier" name="customer_tier">
        <option value="regular"<?= $customer['customer_tier'] === 'regular' ? ' selected' : '' ?>>Thường</option>
        <option value="vip"<?= $customer['customer_tier'] === 'vip' ? ' selected' : '' ?>>VIP</option>
      </select>
      <label for="internal_note">Ghi chú nội bộ</label>
      <textarea id="internal_note" name="internal_note" rows="4" maxlength="5000"><?= e($customer['internal_note'] ?? '') ?></textarea>
      <button class="wn-btn" type="submit">Lưu thông tin</button>
    </form>
  <?php elseif (!empty($customer['internal_note'])): ?>
    <div class="wn-panel wn-customer-profile"><h3>Ghi chú nội bộ</h3><p><?= nl2br(e($customer['internal_note'])) ?></p></div>
  <?php endif; ?>

  <h2 class="wn-customer-section-title">Đơn hàng gần đây</h2>
  <div class="wn-tablebox">
    <table class="wn-table">
      <thead><tr><th>Mã đơn</th><th>Ngày đặt</th><?php if (can('customers.view_revenue')): ?><th>Tổng tiền</th><?php endif; ?><th>Trạng thái</th><th>Chi tiết</th></tr></thead>
      <tbody>
        <?php foreach ($orders as $order): ?>
          <tr>
            <td><?= e($order['order_code']) ?></td>
            <td><?= e(ngay_gio($order['created_at'])) ?></td>
            <?php if (can('customers.view_revenue')): ?><td><?= tien($order['total_amount']) ?></td><?php endif; ?>
            <td><span class="status status-<?= e($order['status']) ?>"><?= e(order_status_label($order['status'])) ?></span></td>
            <td><a class="wn-btn-gray" href="<?= e(admin_area_url('admin/order.php?id=' . (int)$order['id'])) ?>">Xem đơn</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$orders): ?><tr><td colspan="<?= can('customers.view_revenue') ? 5 : 4 ?>" class="wn-empty-cell">Khách hàng chưa có đơn hàng.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
