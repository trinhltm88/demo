<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
$tieuDe = 'Quản trị – Lịch sử bán';

/** Ngày hợp lệ dạng YYYY-MM-DD, ngược lại trả về chuỗi rỗng. */
function sales_date($v) {
  if (!is_string($v) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return '';
  return $v;
}

$pid    = isset($_GET['product']) && ctype_digit((string)$_GET['product']) ? (int)$_GET['product'] : 0;
$status = isset($_GET['status']) && is_string($_GET['status']) && in_array($_GET['status'], admin_order_statuses(), true) ? $_GET['status'] : '';
$from   = sales_date($_GET['from'] ?? '');
$to     = sales_date($_GET['to'] ?? '');
$by     = (isset($_GET['by']) && $_GET['by'] === 'delivered') ? 'delivered' : 'created';

$where = ['1=1'];
$params = [];
if ($pid > 0)      { $where[] = 'oi.product_id = ?'; $params[] = $pid; }
if ($status !== '') { $where[] = 'o.status = ?'; $params[] = $status; }
// Lọc theo ngày đặt (mặc định) hoặc ngày giao (chỉ đơn đã giao có ngày giao)
$dateCol = $by === 'delivered' ? 'o.delivered_at' : 'o.created_at';
if ($from !== '')  { $where[] = $dateCol . ' >= ?'; $params[] = $from . ' 00:00:00'; }
if ($to !== '')    { $where[] = $dateCol . ' < ?'; $params[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00'; }
$cond = implode(' AND ', $where);
$base = revenue_from();

// Chỉ dùng để đếm số dòng phục vụ phân trang (các ô tổng hợp đã bỏ khỏi trang này)
$sum = revenue_summary($cond, $params);

$perPage = 30;
$total = (int)$sum['dong'];
$pages = max(1, (int)ceil($total / $perPage));
$page = isset($_GET['page']) && ctype_digit((string)$_GET['page']) ? min($pages, max(1, (int)$_GET['page'])) : 1;
$offset = ($page - 1) * $perPage;

$rows = db_all(
  "SELECT o.id AS order_id, o.order_code, o.status, o.created_at, o.recipient_name,
          o.delivered_at, oi.product_id, oi.quantity, oi.price, oi.total, p.name AS product_name, p.image
   $base WHERE $cond
   ORDER BY o.created_at DESC, oi.id DESC LIMIT $perPage OFFSET $offset", $params
);
$sanPham = db_all('SELECT DISTINCT p.id, p.name FROM order_items oi JOIN products p ON p.id = oi.product_id ORDER BY p.name');

$qs = function ($pageNo) use ($pid, $status, $from, $to, $by) {
  return 'admin/sales.php?' . http_build_query(array_filter(
    ['product' => $pid ?: null, 'status' => $status ?: null, 'from' => $from ?: null, 'to' => $to ?: null, 'by' => ($by === 'delivered' && ($from !== '' || $to !== '')) ? 'delivered' : null, 'page' => $pageNo > 1 ? $pageNo : null],
    function ($v) { return $v !== null; }));
};

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('sales'); ?>

  <form method="get" class="wn-toolbar wn-sales-filter">
    <div class="wn-inline-filter">
      <label for="fp">Sản phẩm:</label>
      <select id="fp" name="product">
        <option value="">Tất cả</option>
        <?php foreach ($sanPham as $s): ?>
          <option value="<?= (int)$s['id'] ?>"<?= $pid === (int)$s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="wn-inline-filter">
      <label for="fb">Lọc theo:</label>
      <select id="fb" name="by">
        <option value="created"<?= $by === 'created' ? ' selected' : '' ?>>Ngày đặt</option>
        <option value="delivered"<?= $by === 'delivered' ? ' selected' : '' ?>>Ngày giao</option>
      </select>
    </div>
    <div class="wn-sales-date-range">
      <label>Khoảng ngày:</label>
      <div class="wn-sales-date-range-control">
        <input id="ff" type="date" name="from" value="<?= e($from) ?>" aria-label="Từ ngày">
        <input id="ft" type="date" name="to" value="<?= e($to) ?>" aria-label="Đến ngày">
      </div>
    </div>
    <div class="wn-inline-filter">
      <label for="fs">Trạng thái:</label>
      <select id="fs" name="status">
        <option value="">Tất cả</option>
        <?php foreach (admin_order_statuses() as $s): ?>
          <option value="<?= e($s) ?>"<?= $status === $s ? ' selected' : '' ?>><?= e(order_status_label($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="wn-sales-actions">
      <button class="wn-btn" type="submit">Lọc</button>
      <?php if ($pid || $status !== '' || $from !== '' || $to !== ''): ?><a class="wn-btn-gray" href="<?= e(url('admin/sales.php')) ?>">Xóa lọc</a><?php endif; ?>
    </div>
  </form>

  <div class="wn-tablebox">
    <table class="wn-table wn-sales-table">
      <thead>
        <tr><th>Ngày đặt</th><th>Ngày giao</th><th>Mã đơn</th><th>Sản phẩm</th><th>SL</th><th>Thành tiền</th><th>Trạng thái</th><th>Chi tiết</th></tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr<?= $r['status'] === 'cancelled' ? ' class="wn-row-off"' : '' ?>>
            <td><?= e(ngay_gio($r['created_at'])) ?></td>
            <td><?= $r['status'] === 'delivered' && $r['delivered_at'] ? e(ngay_gio($r['delivered_at'])) : '—' ?></td>
            <td><?= e($r['order_code']) ?><br><small class="wn-hint"><?= e($r['recipient_name']) ?></small></td>
            <td>
              <div class="wn-prodcell">
                <img class="wn-thumb wn-thumb-sm" src="<?= e(img_url($r['image'] ?? '')) ?>" alt="" data-fallback="<?= e(url('images/placeholder.svg')) ?>">
                <span><?= e($r['product_name'] ?? 'Sản phẩm đã xóa') ?></span>
              </div>
            </td>
            <td><?= (int)$r['quantity'] ?></td>
            <td><b><?= tien($r['total']) ?></b></td>
            <td><span class="status status-<?= e($r['status']) ?>"><?= e(order_status_label($r['status'])) ?></span></td>
            <td class="wn-actions"><a class="wn-icon-btn wn-icon-blue" href="<?= e(url('admin/order.php?id=' . (int)$r['order_id'])) ?>" title="Chi tiết đơn hàng" aria-label="Xem chi tiết đơn <?= e($r['order_code']) ?>"><?= icon('dots') ?></a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="8" class="wn-empty-cell">Chưa có lịch sử bán nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($pages > 1): ?>
    <nav class="wn-pager" aria-label="Phân trang">
      <?php for ($i = 1; $i <= $pages; $i++): ?>
        <a href="<?= e(url($qs($i))) ?>" class="<?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
      <?php endfor; ?>
    </nav>
  <?php endif; ?>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
