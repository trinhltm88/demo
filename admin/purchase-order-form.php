<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
ensure_po_tables();

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
$po = $id ? db_one('SELECT * FROM purchase_orders WHERE id = ?', [$id]) : null;
if ($id && !$po) abort_page(404, 'Không tìm thấy đơn đặt hàng', 'Đơn đặt hàng không tồn tại.');
if ($po && $po['status'] !== 'draft') {
  flash('err', 'Chỉ sửa được đơn ở trạng thái Nháp.');
  redirect('admin/purchase-order.php?id=' . $id);
}
$tieuDe = $po ? 'Quản trị – Sửa đơn đặt hàng ' . $po['po_code'] : 'Quản trị – Tạo đơn đặt hàng';

$danhMuc = db_all('SELECT id, name FROM categories ORDER BY name');
$sanPham = db_all(
  'SELECT p.id, p.name, p.stock, p.category_id
   FROM products p LEFT JOIN categories c ON c.id = p.category_id
   ORDER BY c.name, p.name'
);
$productIds = array_map('intval', array_column($sanPham, 'id'));
$giaGanNhat = receipt_last_prices();
$productNames = [];
$catOf = [];
foreach ($sanPham as $sp) { $productNames[(int)$sp['id']] = $sp['name']; $catOf[(int)$sp['id']] = (string)$sp['category_id']; }

$errors = [];
$supplier = $po['supplier'] ?? '';
$note = $po['note'] ?? '';
$expected = $po['expected_date'] ?? '';
$dueDate = $po['pay_due_date'] ?? '';
$rows = [['product_id' => '', 'quantity' => '', 'unit_price' => '']];
if ($po) {
  $rows = [];
  foreach (db_all('SELECT product_id, quantity, unit_price FROM purchase_order_items WHERE po_id = ? ORDER BY id', [$id]) as $it) {
    $rows[] = ['product_id' => (string)$it['product_id'], 'quantity' => (string)$it['quantity'], 'unit_price' => (string)(int)$it['unit_price']];
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $supplier = post_str('supplier', 200);
  $note = post_str('note', 500);
  $exp = po_read_date('expected_date');
  $due = po_read_date('pay_due_date');
  $expected = (string)$exp; $dueDate = (string)$due;
  $rows = receipt_read_lines();
  if ($supplier === '') $errors[] = 'Vui lòng nhập nhà cung cấp.';
  if ($exp === false) $errors[] = 'Ngày giao dự kiến không hợp lệ.';
  if ($due === false) $errors[] = 'Hạn trả nốt không hợp lệ.';
  if ($exp && $due && $due < $exp) $errors[] = 'Hạn trả nốt không được trước ngày giao dự kiến.';
  [$lines, $lineErrors] = receipt_validate_lines($rows, $productIds);
  $errors = array_merge($errors, $lineErrors);
  if (!$errors) {
    [$ok, $res] = po_save($id, (int)($admin['id'] ?? 0), $supplier, $exp, $due, $note, $lines, $productNames);
    if ($ok) {
      flash('ok', $po ? 'Đã cập nhật đơn đặt hàng.' : 'Đã tạo đơn đặt hàng (nháp). Kiểm tra lại rồi bấm "Đặt hàng".');
      redirect('admin/purchase-order.php?id=' . (int)$res);
    }
    $errors[] = $res;
  }
  if (!$rows) $rows = [['product_id' => '', 'quantity' => '', 'unit_price' => '']];
}

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('receipts'); ?>
  <a class="wn-back" href="<?= e(url($po ? 'admin/purchase-order.php?id=' . $id : 'admin/purchase-orders.php')) ?>">← Quay lại <?= $po ? 'đơn đặt hàng' : 'danh sách đơn đặt hàng' ?></a>

  <div class="wn-panel wn-formbox">
    <h2><?= $po ? 'Sửa đơn đặt hàng ' . e($po['po_code']) : 'Tạo đơn đặt hàng nhà cung cấp' ?></h2>
    <?php foreach ($errors as $er): ?><div class="wn-error"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" class="wn-form" novalidate>
      <?= csrf_field() ?>
      <div>
        <label for="supplier">Nhà cung cấp *</label>
        <input id="supplier" type="text" name="supplier" value="<?= e($supplier) ?>" maxlength="200" required>
      </div>
      <div>
        <label for="note">Ghi chú <span class="wn-hint-inline">(không bắt buộc)</span></label>
        <input id="note" type="text" name="note" value="<?= e($note) ?>" maxlength="500">
      </div>
      <div>
        <label for="expected_date">Ngày giao dự kiến <span class="wn-hint-inline">(không bắt buộc)</span></label>
        <input id="expected_date" type="date" name="expected_date" value="<?= e($expected) ?>">
      </div>
      <div>
        <label for="pay_due_date">Hạn trả nốt <span class="wn-hint-inline">(không bắt buộc)</span></label>
        <input id="pay_due_date" type="date" name="pay_due_date" value="<?= e($dueDate) ?>">
      </div>

      <div class="wn-span2">
        <label>Sản phẩm đặt mua</label>
        <div class="wn-lines" data-receipt-lines>
          <div class="wn-line-head"><span>Danh mục</span><span>Sản phẩm</span><span>Số lượng đặt</span><span>Giá nhập dự kiến (₫)</span><span>Thành tiền</span><span></span></div>
          <?php foreach ($rows as $r):
            $rowCat = ctype_digit($r['product_id']) && isset($catOf[(int)$r['product_id']]) ? $catOf[(int)$r['product_id']] : ''; ?>
            <div class="wn-line" data-receipt-row>
              <select data-role="cat" aria-label="Lọc theo danh mục">
                <option value="">Tất cả danh mục</option>
                <?php foreach ($danhMuc as $c): ?>
                  <option value="<?= (int)$c['id'] ?>"<?= $rowCat === (string)$c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <select name="product_id[]" data-role="product" aria-label="Sản phẩm">
                <option value="">Chọn sản phẩm</option>
                <?php foreach ($sanPham as $sp): ?>
                  <option value="<?= (int)$sp['id'] ?>" data-cat="<?= e((string)$sp['category_id']) ?>"<?= isset($giaGanNhat[(int)$sp['id']]) ? ' data-last-price="' . (int)$giaGanNhat[(int)$sp['id']] . '"' : '' ?><?= (string)$r['product_id'] === (string)$sp['id'] ? ' selected' : '' ?>><?= e($sp['name']) ?> (tồn: <?= (int)$sp['stock'] ?>)</option>
                <?php endforeach; ?>
              </select>
              <input type="number" name="quantity[]" value="<?= e($r['quantity']) ?>" min="1" max="<?= RECEIPT_MAX_QTY ?>" step="1" placeholder="Số lượng" aria-label="Số lượng đặt" data-role="qty">
              <input type="number" name="unit_price[]" value="<?= e($r['unit_price'] ?? '') ?>" min="1" max="<?= RECEIPT_MAX_PRICE ?>" step="1" placeholder="Giá nhập" aria-label="Giá nhập dự kiến" data-role="price">
              <output class="wn-line-total" data-line-total>0 ₫</output>
              <button type="button" class="wn-icon-btn wn-icon-red" data-line-remove title="Xóa dòng" aria-label="Xóa dòng sản phẩm"><?= icon('trash') ?></button>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="wn-receipt-total">Tổng tiền dự kiến của đơn: <b data-receipt-total>0 ₫</b></div>
        <button type="button" class="wn-btn-gray wn-btn-add" data-line-add>+ Thêm sản phẩm</button>
        <small class="wn-hint">Đơn đặt hàng chưa làm thay đổi tồn kho. Tồn kho chỉ tăng khi nhận hàng và lập phiếu nhập từ đơn này. Đơn Nháp có thể sửa; sau khi bấm "Đặt hàng" không sửa được nữa.</small>
      </div>

      <div class="wn-span2 wn-form-actions">
        <button class="wn-btn" type="submit">Lưu đơn nháp</button>
        <a class="wn-btn-gray" href="<?= e(url($po ? 'admin/purchase-order.php?id=' . $id : 'admin/purchase-orders.php')) ?>">Hủy</a>
      </div>
    </form>
  </div>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
