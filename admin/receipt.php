<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
$receipt = $id ? db_one(
  'SELECT r.*, u.full_name, u.username FROM stock_receipts r LEFT JOIN users u ON u.id = r.created_by WHERE r.id = ?', [$id]
) : null;
if (!$receipt) {
  abort_page(404, 'Không tìm thấy phiếu nhập', 'Phiếu nhập không tồn tại.');
}
$items = db_all(
  'SELECT i.*, p.stock AS current_stock, c.name AS category_name
   FROM stock_receipt_items i
   LEFT JOIN products p ON p.id = i.product_id
   LEFT JOIN categories c ON c.id = p.category_id
   WHERE i.receipt_id = ? ORDER BY i.id', [$id]
);
$tongSL = array_sum(array_map(function ($it) { return (int)$it['quantity']; }, $items));
$tongTien = array_sum(array_map(function ($it) { return (int)$it['quantity'] * (float)$it['unit_price']; }, $items));

// Giá vốn bình quân gia quyền HIỆN TẠI của từng sản phẩm trong phiếu = Σ(SL × giá nhập) / Σ SL
// trên mọi phiếu nhập có giá (cùng công thức với includes/revenue.php). Phiếu cũ chưa có giá nhập thì bỏ qua.
$pids = array_values(array_unique(array_filter(array_map(function ($it) { return (int)$it['product_id']; }, $items))));
$costLines = []; $giaBan = []; $shown = [];
if ($pids) {
  $in = implode(',', array_fill(0, count($pids), '?'));
  foreach (db_all(
    "SELECT i.product_id, i.quantity, i.unit_price, r.id AS receipt_id, r.receipt_code, r.created_at
     FROM stock_receipt_items i JOIN stock_receipts r ON r.id = i.receipt_id
     WHERE i.product_id IN ($in) AND i.unit_price > 0 ORDER BY r.created_at, i.id", $pids) as $l) {
    $costLines[(int)$l['product_id']][] = $l;
  }
  foreach (db_all("SELECT id, price FROM products WHERE id IN ($in)", $pids) as $pr) { $giaBan[(int)$pr['id']] = (float)$pr['price']; }
}
$avgCost = [];
foreach ($costLines as $pid => $ls) {
  $sl = 0; $tien = 0.0;
  foreach ($ls as $l) { $sl += (int)$l['quantity']; $tien += (int)$l['quantity'] * (float)$l['unit_price']; }
  if ($sl > 0) $avgCost[$pid] = $tien / $sl;
}
$tieuDe = 'Quản trị – Phiếu nhập ' . $receipt['receipt_code'];

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('receipts'); ?>
  <a class="wn-back" href="<?= e(url(!empty($receipt['purchase_order_id']) ? 'admin/purchase-order.php?id=' . (int)$receipt['purchase_order_id'] : 'admin/purchase-orders.php')) ?>">← Quay lại đơn đặt hàng</a>

  <div class="wn-panel wn-formbox">
    <h2>Phiếu nhập <?= e($receipt['receipt_code']) ?></h2>
    <p><b>Ngày nhập:</b> <?= e(ngay_gio($receipt['created_at'])) ?></p>
    <p><b>Nhà cung cấp:</b> <?= e($receipt['supplier'] ?: '—') ?></p>
    <?php if (!empty($receipt['purchase_order_id'])): $poLink = db_one('SELECT id, po_code FROM purchase_orders WHERE id = ?', [(int)$receipt['purchase_order_id']]); if ($poLink): ?>
      <p><b>Đơn đặt hàng:</b> <a class="wn-link-blue" href="<?= e(url('admin/purchase-order.php?id=' . (int)$poLink['id'])) ?>"><?= e($poLink['po_code']) ?></a></p>
    <?php endif; endif; ?>
    <p><b>Thành tiền phiếu nhập:</b> <?= e(tien($tongTien)) ?></p>
    <p><b>Người lập phiếu:</b> <?= e($receipt['full_name'] ?: ($receipt['username'] ?: '—')) ?></p>
    <?php if (!empty($receipt['note'])): ?><p><b>Ghi chú:</b> <?= e($receipt['note']) ?></p><?php endif; ?>
  </div>

  <div class="wn-tablebox">
    <table class="wn-table">
      <thead>
        <tr><th>STT</th><th>Sản phẩm</th><th>Danh mục</th><th>Số lượng nhập</th><th>Giá nhập</th><th>Thành tiền</th><th>Giá vốn bình quân</th><th>Tồn kho hiện tại</th></tr>
      </thead>
      <tbody>
        <?php foreach ($items as $n => $it): ?>
          <tr>
            <td><?= $n + 1 ?></td>
            <td>
              <?php if ($it['product_id']): ?>
                <a class="wn-link-blue" href="<?= e(url('admin/product-form.php?id=' . (int)$it['product_id'])) ?>"><?= e($it['product_name']) ?></a>
              <?php else: ?>
                <?= e($it['product_name']) ?> <small class="wn-hint">(sản phẩm đã bị xóa)</small>
              <?php endif; ?>
            </td>
            <td><?= e($it['category_name'] ?: '—') ?></td>
            <td><b>+<?= number_format((int)$it['quantity'], 0, ',', '.') ?></b></td>
            <td><?= (float)$it['unit_price'] > 0 ? e(tien($it['unit_price'])) : '—' ?></td>
            <td><b><?= (float)$it['unit_price'] > 0 ? e(tien((int)$it['quantity'] * (float)$it['unit_price'])) : '—' ?></b></td>
            <td><?php $ac = $avgCost[(int)$it['product_id']] ?? null; if ($ac === null): ?>—<?php else: ?><b><?= e(tien(round($ac))) ?></b><?php if ($ac > ($giaBan[(int)$it['product_id']] ?? INF)): ?><br><small class="wn-red">Cao hơn giá bán, sẽ bán lỗ</small><?php endif; endif; ?></td>
            <td><?= $it['product_id'] ? number_format((int)$it['current_stock'], 0, ',', '.') : '—' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr><td colspan="3"><b>Tổng cộng</b></td><td><b>+<?= number_format($tongSL, 0, ',', '.') ?></b></td><td></td><td><b><?= e(tien($tongTien)) ?></b></td><td></td><td></td></tr>
      </tfoot>
    </table>
  </div>

  <?php if ($avgCost): ?>
  <div class="wn-panel wn-formbox wn-cost-calc">
    <h3>Cách tính giá vốn bình quân</h3>
    <p class="wn-hint">Giá vốn bình quân = Σ (số lượng nhập × giá nhập) ÷ Σ số lượng nhập, tính trên mọi phiếu nhập có giá của sản phẩm (tại thời điểm hiện tại). Bấm vào từng sản phẩm để xem chi tiết.</p>
    <?php foreach ($items as $it): $pid = (int)$it['product_id']; if (!$pid || !isset($avgCost[$pid]) || !empty($shown[$pid])) continue; $shown[$pid] = true; $sl = 0; $tt = 0.0; ?>
      <details>
        <summary><b><?= e($it['product_name']) ?></b> — giá vốn bình quân <b><?= e(tien(round($avgCost[$pid]))) ?></b></summary>
        <ul>
          <?php foreach ($costLines[$pid] as $l): $sl += (int)$l['quantity']; $tt += (int)$l['quantity'] * (float)$l['unit_price']; ?>
            <li><?= e(ngay_gio($l['created_at'])) ?> · <?= e($l['receipt_code']) ?><?= (int)$l['receipt_id'] === (int)$receipt['id'] ? ' <b>(phiếu này)</b>' : '' ?> · <?= (int)$l['quantity'] ?> × <?= e(tien($l['unit_price'])) ?> = <?= e(tien((int)$l['quantity'] * (float)$l['unit_price'])) ?></li>
          <?php endforeach; ?>
        </ul>
        <p>Giá vốn bình quân = <?= e(tien($tt)) ?> ÷ <?= number_format($sl, 0, ',', '.') ?> = <b><?= e(tien(round($tt / $sl))) ?></b></p>
      </details>
    <?php endforeach; ?>
    <p class="wn-hint">Giá vốn của đơn hàng được chốt lúc khách đặt, nên thay đổi ở đây không làm đổi lợi nhuận của các đơn đã bán.</p>
  </div>
  <?php endif; ?>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
