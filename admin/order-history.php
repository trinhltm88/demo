<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
$tieuDe = 'Quản trị – Lịch sử đơn hàng';

$statuses = admin_order_statuses();
$to = isset($_GET['to']) && is_string($_GET['to']) && in_array($_GET['to'], $statuses, true) ? $_GET['to'] : '';
$orderId = isset($_GET['order_id']) && ctype_digit((string)$_GET['order_id']) ? (int)$_GET['order_id'] : 0;
$q = isset($_GET['q']) && is_string($_GET['q']) ? trim(mb_substr($_GET['q'], 0, 50)) : '';

$sql = 'SELECT h.*, o.order_code, o.recipient_name FROM order_status_history h JOIN orders o ON o.id = h.order_id WHERE 1=1';
$params = [];
if ($to !== '') { $sql .= ' AND h.to_status = ?'; $params[] = $to; }
if ($orderId > 0) { $sql .= ' AND h.order_id = ?'; $params[] = $orderId; }
if ($q !== '') { $sql .= ' AND o.order_code LIKE ?'; $params[] = '%' . addcslashes($q, '%_\\') . '%'; }
$sql .= ' ORDER BY h.id DESC LIMIT 200';
$rows = db_all($sql, $params);
$maDon = $orderId ? (db_one('SELECT order_code FROM orders WHERE id = ?', [$orderId])['order_code'] ?? '') : '';

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('order_history'); ?>
  <div class="wn-toolbar">
    <form method="get" class="wn-inline-filter wn-history-filter">
      <?php if ($orderId): ?><input type="hidden" name="order_id" value="<?= (int)$orderId ?>"><?php endif; ?>
      <label for="to">Chuyển sang:</label>
      <select id="to" name="to" data-autosubmit>
        <option value="">Tất cả</option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>"<?= $to === $s ? ' selected' : '' ?>><?= e(order_status_label($s)) ?></option>
        <?php endforeach; ?>
      </select>
      <label for="history-q">Tìm mã đơn:</label>
      <input id="history-q" type="search" name="q" value="<?= e($q) ?>" placeholder="Nhập mã đơn" maxlength="50">
      <button type="submit" class="wn-btn">Tìm</button>
    </form>
    <?php if ($orderId): ?>
      <span class="wn-hint-inline">Đang lọc theo đơn: <b><?= e($maDon ?: ('#' . $orderId)) ?></b></span>
      <a class="wn-btn-gray" href="<?= e(admin_area_url('admin/order-history.php')) ?>">Xem tất cả</a>
    <?php endif; ?>
  </div>

  <div class="wn-tablebox">
    <table class="wn-table wn-history-table">
      <thead><tr><th>Thời gian</th><th>Đơn hàng</th><th>Thay đổi</th><th>Người thực hiện</th><th>Ghi chú</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= e(ngay_gio($r['created_at'])) ?></td>
            <td>
              <a class="wn-link-blue" href="<?= e(admin_area_url('admin/order.php?id=' . (int)$r['order_id'])) ?>"><?= e($r['order_code']) ?></a>
              <br><small class="wn-hint"><?= e($r['recipient_name']) ?></small>
            </td>
            <td class="wn-order-change">
              <?php if ($r['from_status'] === null): ?>
                <span class="wn-order-change-from"></span>
                <span class="wn-order-change-arrow"></span>
                <span class="status status-pending">Đặt hàng</span>
              <?php else: ?>
                <span class="wn-order-change-from"><?= e(order_status_label($r['from_status'])) ?></span>
                <span class="wn-order-change-arrow">→</span>
                <span class="status status-<?= e($r['to_status']) ?>"><?= e(order_status_label($r['to_status'])) ?></span>
              <?php endif; ?>
            </td>
            <td><?= e(order_history_actor_label($r)) ?></td>
            <td><?= $r['note'] ? e($r['note']) : '—' ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="5" class="wn-empty-cell">Chưa có lịch sử đơn hàng nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if (count($rows) >= 200): ?><p class="wn-hint">Chỉ hiển thị 200 thay đổi gần nhất.</p><?php endif; ?>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
