<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
ensure_po_tables();
$tieuDe = 'Quản trị – Đơn đặt hàng nhà cung cấp';

$fs = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '';
$fp = isset($_GET['pay']) && is_string($_GET['pay']) ? $_GET['pay'] : '';
$where = []; $params = [];
if (in_array($fs, ['draft', 'ordered', 'received', 'cancelled'], true)) { $where[] = 'po.status = ?'; $params[] = $fs; } else { $fs = ''; }
$sql = 'SELECT po.*, u.full_name, u.username, sr.receipt_code,
               (SELECT COALESCE(SUM(amount), 0) FROM purchase_order_payments pp WHERE pp.po_id = po.id) AS paid
        FROM purchase_orders po LEFT JOIN users u ON u.id = po.created_by LEFT JOIN stock_receipts sr ON sr.id = po.receipt_id'
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY po.id DESC LIMIT 300';
$orders = db_all($sql, $params);
$tongNo = 0; $soQuaHan = 0;
foreach ($orders as $k => $o) {
  $paid = (float)$o['paid'];
  $con = in_array($o['status'], ['ordered', 'received'], true) ? max(0, po_amount_due($o) - $paid) : 0;
  $orders[$k]['_con'] = $con;
  $orders[$k]['_over'] = po_is_overdue($o, $paid);
  $tongNo += $con;
  if ($orders[$k]['_over']) $soQuaHan++;
}
if ($fp === 'debt') $orders = array_values(array_filter($orders, function ($o) { return $o['_con'] > 0.001; }));
elseif ($fp === 'overdue') $orders = array_values(array_filter($orders, function ($o) { return $o['_over']; }));
else $fp = '';

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('receipts'); ?>

  <div class="wn-toolbar">
    <a class="wn-btn" href="<?= e(url('admin/purchase-order-form.php')) ?>">Tạo đơn đặt hàng</a>
  </div>

  <div class="wn-panel wn-formbox">
    <p class="wn-po-debt-summary"><b>Tổng còn nợ nhà cung cấp</b> (trong danh sách đang tải): <b><?= e(tien($tongNo)) ?></b>
      <?php if ($soQuaHan): ?> · <span class="status status-cancelled"><?= (int)$soQuaHan ?> đơn quá hạn trả nốt</span><?php endif; ?></p>
    <form method="get" class="wn-inline-filter">
      <select name="status" aria-label="Lọc theo trạng thái">
        <option value="">Tất cả trạng thái</option>
        <?php foreach (['draft', 'ordered', 'received', 'cancelled'] as $s): ?>
          <option value="<?= e($s) ?>"<?= $fs === $s ? ' selected' : '' ?>><?= e(po_status_label($s)) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="pay" aria-label="Lọc theo thanh toán">
        <option value="">Mọi tình trạng thanh toán</option>
        <option value="debt"<?= $fp === 'debt' ? ' selected' : '' ?>>Còn nợ</option>
        <option value="overdue"<?= $fp === 'overdue' ? ' selected' : '' ?>>Quá hạn trả nốt</option>
      </select>
      <button class="wn-btn" type="submit">Lọc</button>
    </form>
  </div>

  <div class="wn-tablebox wn-fit">
    <table class="wn-table wn-po-table">
      <thead>
        <tr><th>Mã đơn</th><th>Ngày tạo</th><th>Nhà cung cấp</th><th>Trạng thái</th><th>Tổng tiền</th><th>Hạn trả nốt</th><th>Thanh toán</th><th>Phiếu nhập</th><th>Hành động</th></tr>
      </thead>
      <tbody>
        <?php foreach ($orders as $o): [$ps, $pl] = po_pay_state($o, (float)$o['paid']); ?>
          <tr>
            <td><b><?= e($o['po_code']) ?></b></td>
            <td><?= e(ngay_gio($o['created_at'])) ?></td>
            <td><?= e($o['supplier']) ?></td>
            <td><span class="<?= e(po_status_class($o['status'])) ?>"><?= e(po_status_label($o['status'])) ?></span></td>
            <td><?= e(tien(po_amount_due($o))) ?>
              <?php if ((float)$o['paid'] > 0): ?><small class="wn-hint">Đã trả: <?= e(tien($o['paid'])) ?></small><?php endif; ?>
              <?php if ($o['_con'] > 0.001): ?><small class="wn-hint">Còn nợ: <?= e(tien($o['_con'])) ?></small><?php endif; ?>
            </td>
            <td><?= e(po_date($o['pay_due_date'])) ?><?php if ($o['_over']): ?> <span class="status status-cancelled">Quá hạn</span><?php endif; ?></td>
            <td><?= e($pl) ?></td>
            <td><?php if (!empty($o['receipt_code'])): ?><a class="wn-link-blue" href="<?= e(url('admin/receipt.php?id=' . (int)$o['receipt_id'])) ?>"><?= e($o['receipt_code']) ?></a><?php else: ?>—<?php endif; ?></td>
            <td class="wn-actions">
              <?php if ($o['status'] === 'ordered'): ?><a class="wn-btn-gray wn-btn-receive" href="<?= e(url('admin/purchase-order.php?id=' . (int)$o['id'] . '#nhan-hang')) ?>" title="Nhận hàng theo đơn này">Nhận hàng</a><?php endif; ?>
              <a class="wn-icon-btn wn-icon-blue" href="<?= e(url('admin/purchase-order.php?id=' . (int)$o['id'])) ?>" title="Chi tiết" aria-label="Xem chi tiết đơn <?= e($o['po_code']) ?>"><?= icon('dots') ?></a>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$orders): ?><tr><td colspan="9" class="wn-empty-cell">Chưa có đơn đặt hàng nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
