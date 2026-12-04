<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
$tieuDe = 'Quản trị – Khách hàng';

$search = isset($_GET['q']) && is_string($_GET['q']) ? trim(mb_substr($_GET['q'], 0, 100)) : '';
$sortOptions = ['registered' => 'Ngày đăng ký', 'orders' => 'Số đơn', 'spend' => 'Tổng chi tiêu'];
$sort = isset($_GET['sort']) && is_string($_GET['sort']) && isset($sortOptions[$_GET['sort']]) ? $_GET['sort'] : 'registered';
$direction = isset($_GET['direction']) && is_string($_GET['direction']) && $_GET['direction'] === 'asc' ? 'ASC' : 'DESC';
$from = isset($_GET['from']) && is_string($_GET['from']) ? $_GET['from'] : '';
$to = isset($_GET['to']) && is_string($_GET['to']) ? $_GET['to'] : '';
$minOrders = isset($_GET['min_orders']) && is_string($_GET['min_orders']) && ctype_digit($_GET['min_orders']) ? (int)$_GET['min_orders'] : null;
$minSpend = isset($_GET['min_spend']) && is_string($_GET['min_spend']) && is_numeric($_GET['min_spend']) ? max(0, (float)$_GET['min_spend']) : null;

foreach (['from', 'to'] as $dateKey) {
  $dateFilter = $$dateKey;
  if ($dateFilter !== '') {
    $parsedDate = DateTime::createFromFormat('!Y-m-d', $dateFilter);
    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $dateFilter) $$dateKey = '';
  }
}

$where = ["u.role = 'customer'"];
$params = [];
if ($search !== '') {
  $where[] = "(u.full_name LIKE ? ESCAPE '!' OR u.username LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!' OR u.phone LIKE ? ESCAPE '!')";
  $term = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
  array_push($params, $term, $term, $term, $term);
}
if ($from !== '') { $where[] = 'u.created_at >= ?'; $params[] = $from . ' 00:00:00'; }
if ($to !== '') { $where[] = 'u.created_at < DATE_ADD(?, INTERVAL 1 DAY)'; $params[] = $to; }
if ($minOrders !== null) { $where[] = 'COALESCE(o.order_count, 0) >= ?'; $params[] = $minOrders; }
if ($minSpend !== null) { $where[] = 'COALESCE(o.delivered_total, 0) >= ?'; $params[] = $minSpend; }
$filterSql = ' WHERE ' . implode(' AND ', $where);
$orderSummarySql = "LEFT JOIN (
  SELECT user_id, COUNT(*) AS order_count,
         SUM(CASE WHEN status = 'delivered' THEN total_amount - shipping_fee ELSE 0 END) AS delivered_total,
         MAX(created_at) AS last_order
  FROM orders WHERE user_id IS NOT NULL GROUP BY user_id
) o ON o.user_id = u.id ";
$totalFiltered = (int)db_one(
  'SELECT COUNT(*) AS n FROM users u ' . $orderSummarySql . $filterSql,
  $params
)['n'];

$stats = db_one(
  "SELECT COUNT(DISTINCT u.id) AS total,
          COUNT(DISTINCT CASE WHEN o.user_id IS NOT NULL THEN u.id END) AS buyers
   FROM users u LEFT JOIN orders o ON o.user_id = u.id
   WHERE u.role = 'customer'"
);
$deliveredRevenue = (float)db_one(
  "SELECT COALESCE(SUM(o.total_amount - o.shipping_fee), 0) AS total
   FROM orders o JOIN users u ON u.id = o.user_id
   WHERE u.role = 'customer' AND o.status = 'delivered'"
)['total'];

$perPage = 20;
$pages = max(1, (int)ceil($totalFiltered / $perPage));
$page = isset($_GET['page']) && ctype_digit((string)$_GET['page']) ? min($pages, max(1, (int)$_GET['page'])) : 1;
$sortColumn = ['registered' => 'u.created_at', 'orders' => 'order_count', 'spend' => 'delivered_total'][$sort];
$customersSql =
  'SELECT u.id, u.username, u.full_name, u.email, u.phone, u.created_at, u.is_active, u.customer_tier,
          COALESCE(o.order_count, 0) AS order_count,
          COALESCE(o.delivered_total, 0) AS delivered_total,
          o.last_order
   FROM users u ' . $orderSummarySql . $filterSql .
  ' ORDER BY ' . $sortColumn . ' ' . $direction . ', u.id DESC';

$export = isset($_GET['export']) && $_GET['export'] === 'csv';
if ($export) {
  require_perm('customers.export');
  $rows = db_all($customersSql, $params);
  header('Content-Type: text/csv; charset=UTF-8');
  header('Content-Disposition: attachment; filename="customers-' . date('Ymd-His') . '.csv"');
  echo "\xEF\xBB\xBF";
  $out = fopen('php://output', 'w');
  fputcsv($out, ['ID', 'Tên khách hàng', 'Tài khoản', 'Email', 'Điện thoại', 'Ngày đăng ký', 'Trạng thái', 'Hạng', 'Số đơn', 'Tổng đã chi']);
  foreach ($rows as $customer) {
    $text = [$customer['full_name'] ?: $customer['username'], $customer['username'], $customer['email'], $customer['phone'] ?: ''];
    foreach ($text as &$value) {
      if (preg_match('/^[\s]*[=+\-@]/u', $value)) $value = "'" . $value;
    }
    unset($value);
    fputcsv($out, [
      (int)$customer['id'], $text[0], $text[1], $text[2], $text[3],
      $customer['created_at'], (int)$customer['is_active'] ? 'Đang hoạt động' : 'Đã khóa',
      $customer['customer_tier'] === 'vip' ? 'VIP' : 'Thường',
      (int)$customer['order_count'], (float)$customer['delivered_total'],
    ]);
  }
  fclose($out);
  exit;
}

$customers = db_all($customersSql . ' LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage), $params);
$pagerQuery = array_filter([
  'q' => $search, 'sort' => $sort, 'direction' => strtolower($direction),
  'from' => $from, 'to' => $to, 'min_orders' => $minOrders, 'min_spend' => $minSpend,
], function ($value) { return $value !== '' && $value !== null; });
$hasFilters = $search !== '' || $from !== '' || $to !== '' || $minOrders !== null || $minSpend !== null;

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('customers'); ?>

  <div class="wn-heading">
    <div>
      <h2>Quản lý khách hàng</h2>
      <p class="wn-muted">Tra cứu hồ sơ và theo dõi lịch sử mua hàng của khách.</p>
    </div>
  </div>

  <div class="wn-stats wn-stats-3">
    <div class="wn-stat"><h3>Tổng khách hàng</h3><p class="c-amber"><?= (int)$stats['total'] ?></p></div>
    <div class="wn-stat"><h3>Đã từng đặt hàng</h3><p><?= (int)$stats['buyers'] ?></p></div>
    <?php if (can('customers.view_revenue')): ?><div class="wn-stat"><h3>Doanh thu đơn đã giao</h3><p class="c-green"><?= tien($deliveredRevenue) ?></p></div><?php endif; ?>
  </div>

  <form method="get" class="wn-toolbar wn-customer-search">
    <label class="customer-search-field">Tìm kiếm
      <input type="search" name="q" value="<?= e($search) ?>" maxlength="100" placeholder="Tìm tên, tài khoản, email hoặc số điện thoại..." aria-label="Tìm khách hàng">
    </label>
    <div class="customer-sort-field">
      <span class="customer-field-label">Sắp xếp:</span>
      <div class="customer-sort-control">
        <select name="sort" aria-label="Sắp xếp theo">
          <?php foreach ($sortOptions as $key => $label): ?><option value="<?= e($key) ?>"<?= $sort === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
        <select name="direction" aria-label="Thứ tự sắp xếp">
          <option value="desc"<?= $direction === 'DESC' ? ' selected' : '' ?>>Giảm dần</option>
          <option value="asc"<?= $direction === 'ASC' ? ' selected' : '' ?>>Tăng dần</option>
        </select>
      </div>
    </div>
    <div class="customer-date-field">
      <span class="customer-field-label">Khoảng ngày:</span>
      <div class="customer-date-control">
        <input type="date" name="from" value="<?= e($from) ?>" aria-label="Từ ngày">
        <input type="date" name="to" value="<?= e($to) ?>" aria-label="Đến ngày">
      </div>
    </div>
    <div class="customer-minimum-field">
      <span class="customer-field-label">Mức tối thiểu</span>
      <div class="customer-minimum-control">
        <input type="number" name="min_orders" min="0" value="<?= $minOrders === null ? '' : $minOrders ?>" placeholder="Số đơn" aria-label="Tối thiểu số đơn">
        <input type="number" name="min_spend" min="0" step="1000" value="<?= $minSpend === null ? '' : e((string)$minSpend) ?>" placeholder="Chi tiêu" aria-label="Tối thiểu chi tiêu">
      </div>
    </div>
    <div class="customer-filter-actions">
      <button class="wn-btn" type="submit">Lọc</button>
      <?php if ($hasFilters): ?><a class="wn-btn-gray" href="<?= e(admin_area_url('admin/customers.php')) ?>">Xóa bộ lọc</a><?php endif; ?>
      <?php if (can('customers.export')): ?><button class="wn-btn" type="submit" name="export" value="csv">Xuất CSV</button><?php endif; ?>
    </div>
  </form>

  <div class="wn-tablebox">
    <table class="wn-table">
      <thead>
        <tr><th>Khách hàng</th><th>Liên hệ</th><th>Mua hàng</th><th>Đơn gần nhất</th><th>Tài khoản</th><th>Hành động</th></tr>
      </thead>
      <tbody>
        <?php foreach ($customers as $customer): ?>
          <tr>
            <td>
              <strong><?= e($customer['full_name'] ?: $customer['username']) ?></strong>
              <small class="wn-customer-sub">@<?= e($customer['username']) ?></small>
            </td>
            <td>
              <?= e($customer['email']) ?>
              <small class="wn-customer-sub"><?= e($customer['phone'] ?: 'Chưa cập nhật SĐT') ?></small>
            </td>
            <td>
              <strong><?= (int)$customer['order_count'] ?> đơn</strong>
              <?php if (can('customers.view_revenue')): ?><small class="wn-customer-sub"><?= tien($customer['delivered_total']) ?> đã chi tiêu*</small><?php endif; ?>
            </td>
            <td>
              <?= $customer['last_order'] ? e(ngay_gio($customer['last_order'])) : 'Chưa có đơn' ?>
              <small class="wn-customer-sub">Tham gia <?= e(date('d/m/Y', strtotime($customer['created_at']))) ?></small>
            </td>
            <td>
              <strong><?= (int)$customer['is_active'] ? 'Hoạt động' : 'Đã khóa' ?></strong>
              <small class="wn-customer-sub"><?= $customer['customer_tier'] === 'vip' ? 'Hạng VIP' : 'Hạng thường' ?></small>
            </td>
            <td><a class="wn-btn-gray" href="<?= e(admin_area_url('admin/customer.php?id=' . (int)$customer['id'])) ?>">Xem hồ sơ</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$customers): ?><tr><td colspan="6" class="wn-empty-cell"><?= $search !== '' ? 'Không tìm thấy khách hàng phù hợp.' : 'Chưa có khách hàng nào.' ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if (can('customers.view_revenue')): ?><p class="wn-customer-note">* Chỉ tính tổng tiền của các đơn đã giao.</p><?php endif; ?>
  <p class="wn-customer-note">Hiển thị <?= count($customers) ?> / <?= $totalFiltered ?> khách hàng.</p>

  <?php if ($pages > 1): ?>
    <nav class="wn-pager" aria-label="Phân trang khách hàng">
      <?php for ($i = 1; $i <= $pages; $i++): $pagerQuery['page'] = $i; ?>
        <a href="<?= e(admin_area_url('admin/customers.php?' . http_build_query($pagerQuery))) ?>" class="<?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
      <?php endfor; ?>
    </nav>
  <?php endif; ?>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
