<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
$tieuDe = 'Quản trị – Đơn hàng';
ensure_payment_table();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_str('action', 20) === 'status') {
  if (post_str('status', 20) === 'bank_confirmed') {
    require_perm('orders.manage');
    [$ok, $msg] = payment_bank_confirm(post_int('order_id'));
  } else {
    [$ok, $msg] = admin_set_order_status(post_int('order_id'), post_str('status', 20));
  }
  flash($ok ? 'ok' : 'err', $msg);
  $pg = post_int('page', 1);
  $customerId = post_int('customer_id');
  $query = [];
  $pf = post_str('f_from', 10); $pt = post_str('f_to', 10);
  if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $pf)) $query['from'] = $pf;
  if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $pt)) $query['to'] = $pt;
  if (($query['from'] ?? '') !== '' || ($query['to'] ?? '') !== '') { if (post_str('f_by', 10) === 'delivered') $query['by'] = 'delivered'; }
  if ($customerId > 0) $query['customer'] = $customerId;
  if (post_str('f_pay', 20) === 'bank_pending') $query['pay'] = 'bank_pending';
  if ($pg > 1) $query['page'] = $pg;
  admin_area_redirect('admin/orders.php' . ($query ? '?' . http_build_query($query) : ''));
}

$customerId = isset($_GET['customer']) && ctype_digit((string)$_GET['customer']) ? (int)$_GET['customer'] : 0;
$customer = $customerId > 0
  ? db_one("SELECT id, username, full_name FROM users WHERE id = ? AND role = 'customer'", [$customerId])
  : null;
if ($customerId > 0 && !$customer) {
  flash('err', 'Không tìm thấy khách hàng.');
  admin_area_redirect('admin/orders.php');
}

// Lọc theo ngày đặt (mặc định) hoặc ngày giao
$okDate = function ($v) { return is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $v : ''; };
$from = $okDate($_GET['from'] ?? '');
$to   = $okDate($_GET['to'] ?? '');
$by   = (isset($_GET['by']) && $_GET['by'] === 'delivered') ? 'delivered' : 'created';
$dateCol = $by === 'delivered' ? 'o.delivered_at' : 'o.created_at';
$where = []; $params = [];
if ($customerId > 0) { $where[] = 'o.user_id = ?'; $params[] = $customerId; }
if ($from !== '') { $where[] = $dateCol . ' >= ?'; $params[] = $from . ' 00:00:00'; }
if ($to !== '')   { $where[] = $dateCol . ' < ?'; $params[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00'; }
$pay = (isset($_GET['pay']) && $_GET['pay'] === 'bank_pending') ? 'bank_pending' : '';
if ($pay === 'bank_pending') $where[] = "o.status <> 'cancelled' AND EXISTS (SELECT 1 FROM payments pm WHERE pm.order_id = o.id AND pm.method = 'bank' AND pm.status = 'pending')";
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$perPage = 20;
$total = (int)db_one('SELECT COUNT(*) AS n FROM orders o' . $whereSql, $params)['n'];
$pages = max(1, (int)ceil($total / $perPage));
$page = isset($_GET['page']) && ctype_digit((string)$_GET['page']) ? min($pages, max(1, (int)$_GET['page'])) : 1;
$offset = ($page - 1) * $perPage;

$orders = admin_attach_items(db_all(
  "SELECT o.*, u.username, pay.method AS pay_method, pay.status AS pay_status FROM orders o LEFT JOIN users u ON u.id = o.user_id LEFT JOIN payments pay ON pay.order_id = o.id" .
   $whereSql .
   " ORDER BY o.created_at DESC, o.id DESC LIMIT $perPage OFFSET $offset",
  $params
));
$orderStatuses = admin_order_statuses();
if ($admin['role'] === 'employee') $orderStatuses = array_values(array_diff($orderStatuses, ['cancelled']));
$pagerQuery = $customerId > 0 ? ['customer' => $customerId] : [];
if ($from !== '') $pagerQuery['from'] = $from;
if ($to !== '') $pagerQuery['to'] = $to;
if ($by === 'delivered' && ($from !== '' || $to !== '')) $pagerQuery['by'] = 'delivered';
if ($pay !== '') $pagerQuery['pay'] = $pay;

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('orders'); ?>
  <?php if ($customer): ?>
    <div class="wn-order-head wn-customer-order-heading">
      <div>
        <h2>Đơn hàng của <?= e($customer['full_name'] ?: $customer['username']) ?></h2>
        <p class="wn-muted"><?= $total ?> đơn hàng</p>
      </div>
      <a class="wn-btn-gray" href="<?= e(admin_area_url('admin/customer.php?id=' . (int)$customer['id'])) ?>">Quay lại hồ sơ khách</a>
    </div>
  <?php endif; ?>
  <form method="get" class="wn-toolbar wn-orders-filter">
    <?php if ($customerId): ?><input type="hidden" name="customer" value="<?= (int)$customerId ?>"><?php endif; ?>
    <div class="wn-inline-filter">
      <label for="ob">Lọc theo:</label>
      <select id="ob" name="by">
        <option value="created"<?= $by === 'created' ? ' selected' : '' ?>>Ngày đặt</option>
        <option value="delivered"<?= $by === 'delivered' ? ' selected' : '' ?>>Ngày giao</option>
      </select>
    </div>
    <div class="wn-orders-date-range">
      <label>Khoảng ngày:</label>
      <div class="wn-orders-date-range-control">
        <input id="of" type="date" name="from" value="<?= e($from) ?>" aria-label="Từ ngày">
        <input id="ot" type="date" name="to" value="<?= e($to) ?>" aria-label="Đến ngày">
      </div>
    </div>
    <div class="wn-inline-filter">
      <label for="op">Thanh toán:</label>
      <select id="op" name="pay">
        <option value="">Tất cả</option>
        <option value="bank_pending"<?= $pay === 'bank_pending' ? ' selected' : '' ?>>Chờ xác nhận chuyển khoản</option>
      </select>
    </div>
    <div class="wn-orders-actions">
      <button class="wn-btn" type="submit">Lọc</button>
      <?php if ($from !== '' || $to !== '' || $pay !== ''): ?><a class="wn-btn-gray" href="<?= e(admin_area_url('admin/orders.php' . ($customerId ? '?customer=' . (int)$customerId : ''))) ?>">Xóa lọc</a><?php endif; ?>
      <?php if (can('orders.view')): ?><a class="wn-btn wn-orders-history-link" href="<?= e(admin_area_url('admin/order-history.php')) ?>">Lịch sử đơn hàng</a><?php endif; ?>
    </div>
  </form>
  <div class="wn-tablebox">
    <table class="wn-table">
      <thead>
        <tr><th>Mã đơn</th><th>Sản phẩm</th><th>Khách hàng</th><th>Tổng tiền</th><th>Trạng thái</th><th>Ngày đặt</th><th>Ngày giao</th><th>Hành động</th></tr>
      </thead>
      <tbody>
        <?php foreach ($orders as $o): $final = !order_next_statuses($o['status']); ?>
          <tr>
            <td><?= e($o['order_code']) ?></td>
            <td>
              <div class="wn-thumbs">
                <?php foreach ($o['items'] as $it): ?>
                  <span class="wn-thumb-wrap" title="<?= e(($it['name'] ?? 'Sản phẩm đã xóa') . ' × ' . (int)$it['quantity']) ?>">
                    <img class="wn-thumb wn-thumb-sm" src="<?= e(img_url($it['image'] ?? '')) ?>" alt="" data-fallback="<?= e(url('images/placeholder.svg')) ?>">
                    <span class="wn-qty-badge"><?= (int)$it['quantity'] ?></span>
                  </span>
                <?php endforeach; ?>
              </div>
            </td>
            <td><?= e($o['recipient_name']) ?></td>
            <td><?= tien($o['total_amount']) ?>
              <?php if ($o['deposit_amount'] !== null && $o['status'] !== 'cancelled'):
                if ($o['balance_status'] === 'paid'): ?><br><small class="wn-muted">Đã thanh toán đủ</small>
              <?php elseif (($o['pay_status'] ?? '') === 'paid'): ?><br><small class="wn-muted">Đã thanh toán một phần<br>(cọc <?= e(tien($o['deposit_amount'])) ?>)</small>
              <?php endif; endif; ?></td>
            <td>
              <?php if ($final): ?>
                <span class="status status-<?= e($o['status']) ?>"><?= e(order_status_label($o['status'])) ?></span>
                <?php if (order_balance_due($o)): ?><br><small class="wn-muted">Còn nợ <?= e(tien($o['balance_amount'])) ?></small><?php endif; ?>
              <?php else: ?>
                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="status">
                  <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                  <input type="hidden" name="page" value="<?= (int)$page ?>">
                  <?php if ($customerId): ?><input type="hidden" name="customer_id" value="<?= (int)$customerId ?>"><?php endif; ?>
                  <input type="hidden" name="f_pay" value="<?= e($pay) ?>"><input type="hidden" name="f_from" value="<?= e($from) ?>"><input type="hidden" name="f_to" value="<?= e($to) ?>"><input type="hidden" name="f_by" value="<?= e($by) ?>">
                  <?php $hai = in_array($o['pay_method'] ?? '', ['bank', 'store'], true) && ($o['pay_status'] ?? '') !== 'refunded' && $o['status'] === 'pending'; ?>
                  <?php if ($hai): ?><span class="wn-sel2"><?php endif; ?>
                  <select name="status" class="wn-select-sm<?= $hai ? ' wn-sel2-input' : '' ?>" data-autosubmit data-cancel-url="<?= e(admin_area_url('admin/order-cancel.php?id=' . (int)$o['id'])) ?>" data-confirm-any="Chuyển đơn hàng sang trạng thái &quot;{status}&quot;? Sau khi chuyển sẽ không thể quay lại bước trước." aria-label="Trạng thái">
                    <?php $bankChoXN = in_array($o['pay_method'] ?? '', ['bank', 'store'], true) && ($o['pay_status'] ?? '') !== 'paid';
                          $bankDaXN  = in_array($o['pay_method'] ?? '', ['bank', 'store'], true) && ($o['pay_status'] ?? '') === 'paid' && $o['status'] === 'pending'; ?>
                    <?php foreach ($orderStatuses as $s): $cur = ($o['status'] === $s);
                          $nhan = ($s === 'pending' && $bankChoXN) ? 'Chờ xác nhận' : (($s === 'pending' && $bankDaXN) ? 'Đã xác nhận' : order_status_label($s));
                          $khoa = !$cur && (!order_can_transition($o['status'], $s) || ($bankChoXN && $s !== 'cancelled')); ?>
                      <option value="<?= e($s) ?>"<?= $cur ? ' selected' : ($khoa ? ' disabled' : '') ?>><?= e($nhan) ?></option>
                      <?php if ($s === 'pending' && $bankChoXN && can('orders.manage')): ?><option value="bank_confirmed">Đã xác nhận</option><?php endif; ?>
                    <?php endforeach; ?>
                  </select>
                  <?php if ($hai): ?><span class="wn-sel2-label" aria-hidden="true"><span><?= $bankDaXN ? 'Đã xác nhận' : 'Chờ xác nhận' ?><small><?= ($o['pay_method'] ?? '') === 'store' ? 'cọc tại cửa hàng' : 'chuyển khoản' ?></small></span><svg class="wn-sel2-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg></span></span><?php endif; ?>
                </form>
              <?php endif; ?>
            </td>
            <td><?= e(ngay_gio($o['created_at'])) ?></td>
            <td><?= $o['status'] === 'delivered' && !empty($o['delivered_at']) ? e(ngay_gio($o['delivered_at'])) : '—' ?></td>
            <td class="wn-actions"><a class="wn-icon-btn wn-icon-blue" href="<?= e(admin_area_url('admin/order.php?id=' . (int)$o['id'])) ?>" title="Chi tiết" aria-label="Xem chi tiết đơn <?= e($o['order_code']) ?>"><?= icon('dots') ?></a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$orders): ?><tr><td colspan="8" class="wn-empty-cell"><?= $customer ? 'Khách hàng chưa có đơn hàng nào.' : 'Chưa có đơn hàng nào.' ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($pages > 1): ?>
    <nav class="wn-pager" aria-label="Phân trang">
      <?php for ($i = 1; $i <= $pages; $i++): $pagerQuery['page'] = $i; ?>
        <a href="<?= e(admin_area_url('admin/orders.php?' . http_build_query($pagerQuery))) ?>" class="<?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
      <?php endfor; ?>
    </nav>
  <?php endif; ?>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
