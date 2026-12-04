<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
ensure_po_tables();

/** Đọc số tiền nguyên (₫) từ form: chỉ chữ số. Trả về null nếu để trống, false nếu sai. */
function po_read_money($key) {
  $v = preg_replace('/[\s.,]/', '', post_str($key, 20));
  if ($v === '') return null;
  if (!ctype_digit($v) || strlen($v) > 11 || (float)$v > PO_MAX_PAID) return false;
  return (float)$v;
}
function po_read_method() {
  $m = post_str('method', 10);
  return $m === 'cash' ? 'cash' : 'bank';
}

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $id = post_int('po_id');
  $action = post_str('action', 20);
  $adminId = (int)($admin['id'] ?? 0);
  if ($action === 'place') {
    $dep = po_read_money('deposit');
    if ($dep === false) { $ok = false; $msg = 'Tiền đặt cọc không hợp lệ.'; }
    else [$ok, $msg] = po_place($id, $adminId, (float)$dep, po_read_method());
  } elseif ($action === 'pay') {
    $amt = po_read_money('amount');
    if (!$amt) { $ok = false; $msg = 'Vui lòng nhập số tiền hợp lệ.'; }
    else [$ok, $msg] = po_pay($id, $adminId, $amt, po_read_method(), post_str('note', 300));
  } elseif ($action === 'receive') {
    $poRow = db_one('SELECT po_code, supplier FROM purchase_orders WHERE id = ?', [$id]);
    $rows = array_values(array_filter(receipt_read_lines(), function ($r) { return $r['quantity'] !== '0'; }));
    $ids = array_map('intval', array_column(db_all('SELECT id FROM products'), 'id'));
    [$lines, $errs] = receipt_validate_lines($rows, $ids);
    if (!$poRow) { $ok = false; $msg = 'Không tìm thấy đơn đặt hàng.'; }
    elseif ($errs) { $ok = false; $msg = implode(' ', $errs); }
    else {
      [$ok, $res] = receipt_create($adminId, $poRow['supplier'], 'Nhận hàng theo đơn ' . $poRow['po_code'], $lines, $id);
      $msg = $ok ? 'Đã nhận hàng. Số lượng đã được cộng vào tồn kho; hãy ghi nhận khoản trả nốt nếu còn nợ.' : $res;
    }
  } elseif ($action === 'cancel') {
    [$ok, $msg] = po_cancel($id, $adminId, post_str('reason', 500));
  } else { $ok = false; $msg = 'Thao tác không hợp lệ.'; }
  flash($ok ? 'ok' : 'err', $msg);
  redirect('admin/purchase-order.php?id=' . $id);
}

$po = $id ? db_one('SELECT po.*, u.full_name, u.username FROM purchase_orders po LEFT JOIN users u ON u.id = po.created_by WHERE po.id = ?', [$id]) : null;
if (!$po) abort_page(404, 'Không tìm thấy đơn đặt hàng', 'Đơn đặt hàng không tồn tại.');
$items = db_all('SELECT i.*, p.stock AS current_stock FROM purchase_order_items i LEFT JOIN products p ON p.id = i.product_id WHERE i.po_id = ? ORDER BY i.id', [$id]);
$payments = db_all('SELECT pp.*, u.full_name, u.username FROM purchase_order_payments pp LEFT JOIN users u ON u.id = pp.created_by WHERE pp.po_id = ? ORDER BY pp.id', [$id]);
$history = db_all('SELECT * FROM purchase_order_history WHERE po_id = ? ORDER BY id', [$id]);
$paid = po_paid_total($id);
$due = po_amount_due($po);
$con = $due - $paid;
[$ps, $pl] = po_pay_state($po, $paid);
$over = po_is_overdue($po, $paid);
$receipt = !empty($po['receipt_id']) ? db_one('SELECT id, receipt_code FROM stock_receipts WHERE id = ?', [(int)$po['receipt_id']]) : null;
$tieuDe = 'Quản trị – Đơn đặt hàng ' . $po['po_code'];
$tlClass = ['draft' => 'pending', 'ordered' => 'processing', 'received' => 'delivered', 'cancelled' => 'cancelled'];

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('receipts'); ?>
  <a class="wn-back" href="<?= e(url('admin/purchase-orders.php')) ?>">← Quay lại danh sách đơn đặt hàng</a>

  <div class="wn-panel wn-formbox">
    <div class="wn-order-head">
      <div>
        <h2>Đơn đặt hàng <?= e($po['po_code']) ?></h2>
        <p class="wn-muted">Ngày tạo: <?= e(ngay_gio($po['created_at'])) ?> · Người tạo: <?= e($po['full_name'] ?: ($po['username'] ?: '—')) ?></p>
      </div>
      <div><span class="<?= e(po_status_class($po['status'])) ?>"><?= e(po_status_label($po['status'])) ?></span></div>
    </div>
    <div class="wn-info">
      <div>
        <p><b>Nhà cung cấp:</b> <?= e($po['supplier']) ?></p>
        <p><b>Ngày giao dự kiến:</b> <?= e(po_date($po['expected_date'])) ?></p>
        <p><b>Hạn trả nốt:</b> <?= e(po_date($po['pay_due_date'])) ?><?php if ($over): ?> <span class="status status-cancelled">Quá hạn</span><?php endif; ?></p>
        <?php if (!empty($po['note'])): ?><p><b>Ghi chú:</b> <?= e($po['note']) ?></p><?php endif; ?>
        <?php if ($po['status'] === 'cancelled'): ?><p><b>Lý do hủy:</b> <?= e($po['cancel_reason']) ?></p><?php endif; ?>
        <?php if ($receipt): ?><p><b>Chi tiết nhập kho / giá vốn:</b> <a class="wn-link-blue" href="<?= e(url('admin/receipt.php?id=' . (int)$receipt['id'])) ?>"><?= e($receipt['receipt_code']) ?></a></p><?php endif; ?>
      </div>
      <div>
        <p><b>Tổng tiền dự kiến:</b> <?= e(tien($po['total_amount'])) ?></p>
        <?php if ($po['status'] === 'received'): ?><p><b>Tổng tiền thực nhận:</b> <?= e(tien($po['actual_total'])) ?></p><?php endif; ?>
        <p><b>Đã trả:</b> <?= e(tien($paid)) ?></p>
        <?php if (in_array($po['status'], ['ordered', 'received'], true)): ?>
          <p><b><?= $con < -0.001 ? 'Trả thừa (nhà cung cấp hoàn lại):' : 'Còn phải trả:' ?></b> <b><?= e(tien(abs($con))) ?></b></p>
        <?php endif; ?>
        <p><b>Thanh toán:</b> <?= e($pl) ?></p>
      </div>
    </div>
  </div>

  <?php if ($po['status'] === 'draft'): ?>
  <div class="wn-panel wn-formbox">
    <h3>Thao tác</h3>
    <p><a class="wn-btn-gray" href="<?= e(url('admin/purchase-order-form.php?id=' . $id)) ?>">Sửa đơn</a></p>
    <form method="post" class="wn-po-form" data-confirm="Đặt hàng đơn <?= e($po['po_code']) ?>? Sau khi đặt hàng sẽ không sửa được nội dung đơn.">
      <?= csrf_field() ?><input type="hidden" name="action" value="place"><input type="hidden" name="po_id" value="<?= $id ?>">
      <label>Tiền đặt cọc (₫) <input type="text" name="deposit" inputmode="numeric" placeholder="0 nếu chưa cọc" maxlength="14"></label>
      <label>Hình thức <select name="method"><option value="bank">Chuyển khoản</option><option value="cash">Tiền mặt</option></select></label>
      <button class="wn-btn" type="submit">Đặt hàng</button>
    </form>
  </div>
  <?php elseif ($po['status'] === 'ordered'): ?>
  <div class="wn-panel wn-formbox" id="nhan-hang">
    <h3>Nhận hàng</h3>
    <form method="post" class="wn-po-form" data-confirm="Xác nhận nhận hàng cho đơn <?= e($po['po_code']) ?>? Tồn kho sẽ được cộng và không thể hoàn tác.">
      <?= csrf_field() ?><input type="hidden" name="action" value="receive"><input type="hidden" name="po_id" value="<?= $id ?>">
      <div class="wn-tablebox"><table class="wn-table">
        <thead><tr><th>Sản phẩm</th><th>Số lượng thực nhận</th><th>Giá thực nhận (₫)</th></tr></thead>
        <tbody>
        <?php foreach ($items as $it): if (!$it['product_id']) continue; ?>
          <tr>
            <td><?= e($it['product_name']) ?> <small class="wn-hint">(đặt <?= (int)$it['quantity'] ?> × <?= e(tien($it['unit_price'])) ?>)</small>
              <input type="hidden" name="product_id[]" value="<?= (int)$it['product_id'] ?>"></td>
            <td><input type="number" name="quantity[]" value="<?= (int)$it['quantity'] ?>" min="0" max="<?= RECEIPT_MAX_QTY ?>" step="1" aria-label="Số lượng thực nhận"></td>
            <td><input type="number" name="unit_price[]" value="<?= (int)$it['unit_price'] ?>" min="1" max="<?= RECEIPT_MAX_PRICE ?>" step="1" aria-label="Giá thực nhận"></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <button class="wn-btn" type="submit">Xác nhận nhận hàng</button>
    </form>
    <small class="wn-hint">Số lượng và giá đã điền sẵn theo đơn; chỉnh theo thực tế (nhập 0 nếu không nhận dòng đó). Ngày giao dự kiến chỉ để tham khảo, có thể nhận bất cứ lúc nào. Tồn kho tăng ngay khi xác nhận.</small>
  </div>
  <?php endif; ?>

  <?php if (in_array($po['status'], ['ordered', 'received'], true) && $con > 0.001): ?>
  <div class="wn-panel wn-formbox">
    <h3><?= $po['status'] === 'ordered' ? 'Ghi nhận thêm tiền đặt cọc' : 'Ghi nhận trả nốt' ?></h3>
    <form method="post" class="wn-po-form" data-confirm="Ghi nhận khoản thanh toán cho đơn <?= e($po['po_code']) ?>?">
      <?= csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="po_id" value="<?= $id ?>">
      <label>Số tiền (₫) <input type="text" name="amount" inputmode="numeric" value="<?= $po['status'] === 'received' ? (int)round($con) : '' ?>" maxlength="14" required></label>
      <label>Hình thức <select name="method"><option value="bank">Chuyển khoản</option><option value="cash">Tiền mặt</option></select></label>
      <label>Ghi chú <input type="text" name="note" maxlength="300"></label>
      <button class="wn-btn" type="submit">Ghi nhận</button>
    </form>
    <small class="wn-hint">Còn phải trả: <?= e(tien($con)) ?>. Không thể ghi nhận số tiền lớn hơn số này.</small>
  </div>
  <?php endif; ?>

  <?php if (in_array($po['status'], ['draft', 'ordered'], true)): ?>
  <div class="wn-panel wn-formbox">
    <h3>Hủy đơn đặt hàng</h3>
    <form method="post" class="wn-po-form" data-confirm="Hủy đơn <?= e($po['po_code']) ?>?<?= $paid > 0 ? ' Tiền đã cọc ' . e(tien($paid)) . ' sẽ được ghi nhận hoàn lại.' : '' ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="po_id" value="<?= $id ?>">
      <label>Lý do hủy <input type="text" name="reason" minlength="5" maxlength="500" required></label>
      <button class="wn-btn-gray" type="submit">Hủy đơn</button>
    </form>
    <?php if ($paid > 0): ?><small class="wn-hint">Đã cọc <?= e(tien($paid)) ?>: hủy đơn sẽ ghi một khoản hoàn cọc tương ứng.</small><?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="wn-tablebox">
    <table class="wn-table">
      <?php $nhan = $po['status'] === 'received'; ?>
      <thead><tr><th>STT</th><th>Sản phẩm</th><th>Số lượng đặt</th><th>Giá dự kiến</th><th>Thành tiền</th>
        <?php if ($nhan): ?><th>Số lượng thực nhận</th><th>Giá thực nhận</th><th>Thành tiền thực nhận</th><?php endif; ?>
        <th>Tồn kho hiện tại</th></tr></thead>
      <tbody>
        <?php foreach ($items as $n => $it):
          $ngoai = (int)$it['quantity'] === 0 && $nhan;
          $rq = $it['received_qty'] !== null ? (int)$it['received_qty'] : null;
          $rp = $it['received_price'] !== null ? (float)$it['received_price'] : null;
          $lechSl = $nhan && $rq !== null && $rq !== (int)$it['quantity'];
          $lechGia = $nhan && $rq !== null && $rq > 0 && abs($rp - (float)$it['unit_price']) > 0.001; ?>
          <tr>
            <td><?= $n + 1 ?></td>
            <td><?= e($it['product_name']) ?><?= $ngoai ? ' <small class="wn-hint">(nhận thêm ngoài đơn)</small>' : '' ?></td>
            <td><?= $ngoai ? '—' : number_format((int)$it['quantity'], 0, ',', '.') ?></td>
            <td><?= $ngoai ? '—' : e(tien($it['unit_price'])) ?></td>
            <td><b><?= $ngoai ? '—' : e(tien((int)$it['quantity'] * (float)$it['unit_price'])) ?></b></td>
            <?php if ($nhan): ?>
              <td class="<?= $lechSl ? 'po-diff' : '' ?>"><?= $rq !== null ? number_format($rq, 0, ',', '.') : '—' ?></td>
              <td class="<?= $lechGia ? 'po-diff' : '' ?>"><?= $rq ? e(tien($rp)) : '—' ?></td>
              <td><b><?= $rq ? e(tien($rq * $rp)) : '—' ?></b></td>
            <?php endif; ?>
            <td><?= $it['product_id'] ? number_format((int)$it['current_stock'], 0, ',', '.') : '—' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot><tr><td colspan="4"><b>Tổng tiền dự kiến</b></td><td><b><?= e(tien($po['total_amount'])) ?></b></td>
        <?php if ($nhan): ?><td colspan="2"><b>Tổng tiền thực nhận</b></td><td><b><?= e(tien($po['actual_total'])) ?></b></td><?php endif; ?>
        <td></td></tr></tfoot>
    </table>
  </div>

  <div class="wn-panel wn-formbox">
    <h3>Lịch sử thanh toán</h3>
    <?php if (!$payments): ?><p class="muted">Chưa có khoản thanh toán nào.</p><?php else: ?>
    <div class="wn-tablebox"><table class="wn-table">
      <thead><tr><th>Thời gian</th><th>Loại</th><th>Số tiền</th><th>Hình thức</th><th>Ghi chú</th><th>Người ghi nhận</th></tr></thead>
      <tbody>
        <?php $kinds = ['deposit' => 'Đặt cọc', 'balance' => 'Trả nốt', 'refund' => 'Hoàn cọc']; foreach ($payments as $pp): ?>
          <tr>
            <td><?= e(ngay_gio($pp['paid_at'])) ?></td>
            <td><?= e($kinds[$pp['kind']] ?? $pp['kind']) ?></td>
            <td><b><?= (float)$pp['amount'] < 0 ? '−' . e(tien(abs($pp['amount']))) : e(tien($pp['amount'])) ?></b></td>
            <td><?= $pp['method'] === 'cash' ? 'Tiền mặt' : 'Chuyển khoản' ?></td>
            <td><?= e($pp['note'] ?: '—') ?></td>
            <td><?= e($pp['full_name'] ?: ($pp['username'] ?: '—')) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>

  <div class="wn-panel wn-formbox">
    <h3>Lịch sử đơn đặt hàng</h3>
    <?php if (!$history): ?><p class="muted">Chưa có lịch sử.</p><?php else: ?>
    <ol class="wn-timeline">
      <?php foreach ($history as $h): ?>
        <li class="wn-tl-<?= e($tlClass[$h['to_status']] ?? 'pending') ?>">
          <div><b><?= $h['from_status'] === null ? 'Tạo đơn' : e(po_status_label($h['from_status'])) . ' → ' . e(po_status_label($h['to_status'])) ?></b>
            <span class="muted">· <?= e(ngay_gio($h['created_at'])) ?> · <?= e($h['actor_name'] ?: 'Không rõ') ?></span></div>
          <?php if (!empty($h['note'])): ?><div class="wn-tl-note"><?= nl2br(e($h['note'])) ?></div><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>
    <?php endif; ?>
  </div>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
