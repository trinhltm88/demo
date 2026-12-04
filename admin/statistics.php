<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
require_perm('sales.view');
$tieuDe = 'Quản trị – Thống kê';

$statsDate = function ($value) {
  if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return '';
  return $value;
};
$from = $statsDate($_GET['from'] ?? '');
$to = $statsDate($_GET['to'] ?? '');
$by = (isset($_GET['by']) && $_GET['by'] === 'delivered') ? 'delivered' : 'created';
$dateCol = $by === 'delivered' ? 'delivered_at' : 'created_at';

$orderWhere = [];
$orderParams = [];
if ($from !== '') {
  $orderWhere[] = $dateCol . ' >= ?';
  $orderParams[] = $from . ' 00:00:00';
}
if ($to !== '') {
  $orderWhere[] = $dateCol . ' < ?';
  $orderParams[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
}
$orderWhereSql = $orderWhere ? ' WHERE ' . implode(' AND ', $orderWhere) : '';

$orderStats = db_one(
  "SELECT COUNT(*) AS total,
          COALESCE(SUM(status = 'pending'), 0) AS pending,
          COALESCE(SUM(status = 'processing'), 0) AS processing,
          COALESCE(SUM(status = 'shipped'), 0) AS shipped,
          COALESCE(SUM(status = 'delivered'), 0) AS delivered,
          COALESCE(SUM(status = 'cancelled'), 0) AS cancelled,
          COALESCE(SUM(DATE(created_at) = CURDATE()), 0) AS today
   FROM orders" . $orderWhereSql,
  $orderParams
);
$customerCount = (int)db_one("SELECT COUNT(*) AS n FROM users WHERE role = 'customer'")['n'];
$productCount = (int)db_one('SELECT COUNT(*) AS n FROM products')['n'];
$summaryWhere = [];
$summaryParams = [];
if ($from !== '') {
  $summaryWhere[] = 'o.' . $dateCol . ' >= ?';
  $summaryParams[] = $from . ' 00:00:00';
}
if ($to !== '') {
  $summaryWhere[] = 'o.' . $dateCol . ' < ?';
  $summaryParams[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
}
$summaryCond = $summaryWhere ? implode(' AND ', $summaryWhere) : '1=1';
$summary = revenue_summary($summaryCond, $summaryParams);

$daily = [];
$startDate = $from !== '' ? $from : date('Y-m-d', strtotime('-6 days'));
$endDate = $to !== '' ? $to : date('Y-m-d');
if ($startDate > $endDate) { [$startDate, $endDate] = [$endDate, $startDate]; }
$dayCount = (int)((strtotime($endDate) - strtotime($startDate)) / 86400) + 1;
$dayCount = min($dayCount, 31);
for ($i = 0; $i < $dayCount; $i++) {
  $date = date('Y-m-d', strtotime($startDate . ' +' . $i . ' days'));
  $daily[$date] = 0;
}
$revenueWhere = ["o.status = 'delivered'"];
$revenueParams = [];
if ($from !== '') {
  $revenueWhere[] = 'o.' . ($by === 'delivered' ? 'delivered_at' : 'created_at') . ' >= ?';
  $revenueParams[] = $from . ' 00:00:00';
}
if ($to !== '') {
  $revenueWhere[] = 'o.' . ($by === 'delivered' ? 'delivered_at' : 'created_at') . ' < ?';
  $revenueParams[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
}
$revenueRows = db_all(
  "SELECT DATE(o." . ($by === 'delivered' ? 'delivered_at' : 'created_at') . ") AS sale_date,
          COALESCE(SUM(o.total_amount - o.shipping_fee), 0) AS revenue
   FROM orders o
   WHERE " . implode(' AND ', $revenueWhere) . "
   GROUP BY DATE(o." . ($by === 'delivered' ? 'delivered_at' : 'created_at') . ")
   ORDER BY sale_date",
  $revenueParams
);
foreach ($revenueRows as $row) {
  if (array_key_exists($row['sale_date'], $daily)) $daily[$row['sale_date']] = (float)$row['revenue'];
}
$maxDailyRevenue = max([1] + array_values($daily));

$topWhere = ['p.id IS NOT NULL'];
$topParams = [];
if ($from !== '') {
  $topWhere[] = 'o.' . $dateCol . ' >= ?';
  $topParams[] = $from . ' 00:00:00';
}
if ($to !== '') {
  $topWhere[] = 'o.' . $dateCol . ' < ?';
  $topParams[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
}
$topProducts = db_all(
  "SELECT p.id, p.name, p.image,
          COALESCE(SUM(CASE WHEN o.status = 'delivered' THEN oi.quantity ELSE 0 END), 0) AS sold,
          COALESCE(SUM(CASE WHEN o.status = 'delivered' THEN oi.total ELSE 0 END), 0) AS revenue
   FROM order_items oi
   JOIN orders o ON o.id = oi.order_id
   LEFT JOIN products p ON p.id = oi.product_id
   WHERE " . implode(' AND ', $topWhere) . "
   GROUP BY p.id, p.name, p.image
   HAVING sold > 0
   ORDER BY sold DESC, revenue DESC
   LIMIT 5",
  $topParams
);

$recentOrders = db_all(
  'SELECT id, order_code, recipient_name, total_amount, status, created_at
   FROM orders ORDER BY created_at DESC, id DESC LIMIT 8'
);

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('statistics'); ?>

  <div class="wn-heading">
    <div>
      <h2>Tổng quan kinh doanh</h2>
      <p class="wn-muted">Số liệu cập nhật theo dữ liệu đơn hàng hiện tại.</p>
    </div>
  </div>

  <form method="get" class="wn-toolbar wn-stats-filter">
    <div class="wn-inline-filter">
      <label for="stats-by">Lọc theo:</label>
      <select id="stats-by" name="by">
        <option value="created"<?= $by === 'created' ? ' selected' : '' ?>>Ngày đặt</option>
        <option value="delivered"<?= $by === 'delivered' ? ' selected' : '' ?>>Ngày giao</option>
      </select>
    </div>
    <div class="wn-inline-filter">
      <label for="stats-from">Từ ngày:</label>
      <input id="stats-from" type="date" name="from" value="<?= e($from) ?>">
    </div>
    <div class="wn-inline-filter">
      <label for="stats-to">Đến ngày:</label>
      <input id="stats-to" type="date" name="to" value="<?= e($to) ?>">
    </div>
    <button class="wn-btn" type="submit">Lọc</button>
    <?php if ($from !== '' || $to !== '' || $by === 'delivered'): ?>
      <a class="wn-btn-gray" href="<?= e(url('admin/statistics.php')) ?>">Xóa lọc</a>
    <?php endif; ?>
  </form>

  <div class="wn-stats stats-overview">
    <div class="wn-stat"><h3>Doanh thu đã giao</h3><p class="c-green"><?= tien($summary['dt_giao']) ?></p><small><?= number_format((int)$summary['sl_giao'], 0, ',', '.') ?> sản phẩm đã bán</small></div>
    <div class="wn-stat"><h3>Lợi nhuận gộp</h3><p class="c-green"><?= tien($summary['loi_nhuan']) ?></p><small>Doanh thu trừ giá vốn đã chốt</small></div>
    <div class="wn-stat"><h3>Đơn hàng</h3><p class="c-blue"><?= number_format((int)$orderStats['total'], 0, ',', '.') ?></p><small><?= number_format((int)$orderStats['today'], 0, ',', '.') ?> đơn mới hôm nay</small></div>
    <div class="wn-stat"><h3>Khách hàng</h3><p class="c-purple"><?= number_format($customerCount, 0, ',', '.') ?></p><small><?= number_format($productCount, 0, ',', '.') ?> sản phẩm đang có</small></div>
  </div>

  <div class="wn-charts">
    <div class="wn-chart">
      <h3>Doanh thu 7 ngày gần nhất</h3>
      <div class="stats-bar-chart" role="img" aria-label="Doanh thu theo 7 ngày gần nhất">
        <?php foreach ($daily as $date => $revenue): ?>
          <?php $height = $revenue > 0 ? max(8, round($revenue / $maxDailyRevenue * 100)) : 4; ?>
          <div class="stats-bar-item">
            <strong><?= tien($revenue) ?></strong>
            <div class="stats-bar-track"><span style="height: <?= $height ?>%"></span></div>
            <small><?= e(date('d/m', strtotime($date))) ?></small>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="wn-chart">
      <h3>Trạng thái đơn hàng</h3>
      <div class="stats-status-bars">
        <?php
        $statuses = [
          ['Chờ xử lý', (int)$orderStats['pending'], '#d97706'],
          ['Đang xử lý', (int)$orderStats['processing'], '#2563eb'],
          ['Đang giao', (int)$orderStats['shipped'], '#9333ea'],
          ['Đã giao', (int)$orderStats['delivered'], '#16a34a'],
          ['Đã hủy', (int)$orderStats['cancelled'], '#dc2626'],
        ];
        $statusMax = max([1] + array_column($statuses, 1));
        foreach ($statuses as $status):
        ?>
          <div class="stats-status-row">
            <div><span><?= e($status[0]) ?></span><b><?= number_format($status[1], 0, ',', '.') ?></b></div>
            <div class="stats-status-track"><span style="width: <?= round($status[1] / $statusMax * 100) ?>%; background: <?= e($status[2]) ?>"></span></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="stats-bottom-grid">
    <div class="wn-tablebox">
      <h3 class="stats-section-title">Sản phẩm bán chạy</h3>
      <table class="wn-table">
        <thead><tr><th>Sản phẩm</th><th>Đã bán</th><th>Doanh thu</th></tr></thead>
        <tbody>
          <?php foreach ($topProducts as $product): ?>
            <tr>
              <td><div class="wn-prodcell"><img class="wn-thumb wn-thumb-sm" src="<?= e(img_url($product['image'])) ?>" alt="" data-fallback="<?= e(url('images/placeholder.svg')) ?>"><span><?= e($product['name']) ?></span></div></td>
              <td><?= number_format((int)$product['sold'], 0, ',', '.') ?></td>
              <td><b><?= tien($product['revenue']) ?></b></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$topProducts): ?><tr><td colspan="3" class="wn-empty-cell">Chưa có sản phẩm đã giao.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="wn-tablebox">
      <h3 class="stats-section-title">Đơn hàng mới nhất</h3>
      <table class="wn-table">
        <thead><tr><th>Mã đơn</th><th>Tổng tiền</th><th>Trạng thái</th></tr></thead>
        <tbody>
          <?php foreach ($recentOrders as $order): ?>
            <tr>
              <td><a class="wn-link-blue" href="<?= e(url('admin/order.php?id=' . (int)$order['id'])) ?>"><?= e($order['order_code']) ?></a></td>
              <td><?= tien($order['total_amount']) ?></td>
              <td><span class="status status-<?= e($order['status']) ?>"><?= e(order_status_label($order['status'])) ?></span></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$recentOrders): ?><tr><td colspan="3" class="wn-empty-cell">Chưa có đơn hàng nào.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
