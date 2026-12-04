<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
$tieuDe = 'Quản trị – Lịch sử thay đổi';

// Ba loại lịch sử trên cùng một trang: product (mặc định), category, material
$loai = isset($_GET['type']) && is_string($_GET['type']) && isset(CH_TYPES[$_GET['type']]) ? $_GET['type'] : 'product';
$laCatalog = $loai !== 'product';

$dsHanhDong = $laCatalog ? CH_ACTIONS : PH_ACTIONS;
$action = isset($_GET['action']) && is_string($_GET['action']) && isset($dsHanhDong[$_GET['action']]) ? $_GET['action'] : '';
$eid = isset($_GET['entity_id']) && ctype_digit((string)$_GET['entity_id']) ? (int)$_GET['entity_id'] : 0;
$pid = isset($_GET['product_id']) && ctype_digit((string)$_GET['product_id']) ? (int)$_GET['product_id'] : 0;

if ($laCatalog) {
  ensure_catalog_history_table();
  $sql = 'SELECT * FROM catalog_history WHERE entity_type = ?';
  $params = [$loai];
  if ($action !== '') { $sql .= ' AND action = ?'; $params[] = $action; }
  if ($eid > 0) { $sql .= ' AND entity_id = ?'; $params[] = $eid; }
  $sql .= ' ORDER BY id DESC LIMIT 200';
  $rows = db_all($sql, $params);
  $tenSp = $eid ? (db_one('SELECT entity_name FROM catalog_history WHERE entity_type = ? AND entity_id = ? ORDER BY id DESC LIMIT 1', [$loai, $eid])['entity_name'] ?? '') : '';
  $cssAction = ['create' => 'create', 'rename' => 'update', 'delete' => 'delete'];
} else {
  $sql = 'SELECT h.*, p.id AS exists_id FROM product_history h LEFT JOIN products p ON p.id = h.product_id WHERE 1=1';
  $params = [];
  if ($action !== '') { $sql .= ' AND h.action = ?'; $params[] = $action; }
  if ($pid > 0) { $sql .= ' AND h.product_id = ?'; $params[] = $pid; }
  $sql .= ' ORDER BY h.id DESC LIMIT 200';
  $rows = db_all($sql, $params);
  $tenSp = $pid ? (db_one('SELECT product_name FROM product_history WHERE product_id = ? ORDER BY id DESC LIMIT 1', [$pid])['product_name'] ?? '') : '';
}

// Nút "Quay lại": về đúng trang trước đó (cùng website, không phải chính trang lịch sử); không có thì về trang quản lý tương ứng.
$quayLai = $laCatalog ? url(CH_TYPES[$loai]['manage']) : url('admin/products.php');
$nhanQuayLai = $laCatalog ? 'danh sách ' . CH_TYPES[$loai]['label'] : 'danh sách sản phẩm';
$ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
$khoaBack = 'history_back_' . $loai;
if ($ref === '') {
  unset($_SESSION[$khoaBack]);          // mở thẳng bằng địa chỉ: không còn "nơi xuất phát" cũ
} else {
  $pr = parse_url($ref);
  $cungWeb = !empty($pr['host']) && strcasecmp($pr['host'], preg_replace('/:\\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''))) === 0;
  $path = (string)($pr['path'] ?? '');
  // Trang lịch sử, trang chi tiết lịch sử, lịch sử danh mục/chất liệu đều KHÔNG được làm đích quay lại (tránh vòng lặp)
  $laTrangLichSu = strpos($path, 'product-history') !== false || strpos($path, 'catalog-history') !== false;
  if ($cungWeb && !$laTrangLichSu) {
    $_SESSION[$khoaBack] = $ref;        // ghi nhớ nơi xuất phát thật (danh sách sản phẩm, có thể kèm bộ lọc)
    $quayLai = $ref;
  } elseif ($laTrangLichSu && !empty($_SESSION[$khoaBack])) {
    $quayLai = (string)$_SESSION[$khoaBack];   // vừa đi qua chi tiết rồi trở lại: dùng nơi xuất phát đã nhớ
  }
}

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('history'); ?>
  <a class="wn-back" href="<?= e($quayLai) ?>">← Quay lại <?= e($nhanQuayLai) ?></a>

  <div class="wn-toolbar">
    <a class="<?= !$laCatalog ? 'wn-btn' : 'wn-btn-gray' ?>" href="<?= e(url('admin/product-history.php')) ?>">Sản phẩm</a>
    <?php foreach (CH_TYPES as $k => $t): ?>
      <a class="<?= $loai === $k ? 'wn-btn' : 'wn-btn-gray' ?>" href="<?= e(url('admin/product-history.php?type=' . $k)) ?>"><?= e($t['title']) ?></a>
    <?php endforeach; ?>
    <form method="get" class="wn-inline-filter">
      <?php if ($laCatalog): ?><input type="hidden" name="type" value="<?= e($loai) ?>"><?php endif; ?>
      <?php if ($eid && $laCatalog): ?><input type="hidden" name="entity_id" value="<?= (int)$eid ?>"><?php endif; ?>
      <?php if ($pid && !$laCatalog): ?><input type="hidden" name="product_id" value="<?= (int)$pid ?>"><?php endif; ?>
      <label for="act">Hành động:</label>
      <select id="act" name="action" data-autosubmit>
        <option value="">Tất cả</option>
        <?php foreach ($dsHanhDong as $k => $label): ?>
          <option value="<?= e($k) ?>"<?= $action === $k ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
    <?php if ($laCatalog): ?>
      <?php if ($eid): ?>
        <span class="wn-hint-inline">Đang lọc theo <?= e(CH_TYPES[$loai]['label']) ?>: <b><?= e($tenSp ?: ('#' . $eid)) ?></b></span>
      <?php endif; ?>
      <a class="wn-btn-gray" href="<?= e(url(CH_TYPES[$loai]['manage'])) ?>">Quản lý <?= e(CH_TYPES[$loai]['label']) ?></a>
      <?php if ($eid): ?>
        <a class="wn-btn-gray wn-grid-col4" href="<?= e(url('admin/product-history.php?type=' . $loai)) ?>">Xem tất cả</a>
      <?php endif; ?>
    <?php elseif ($pid): ?>
      <span class="wn-hint-inline">Đang lọc theo sản phẩm: <b><?= e($tenSp ?: ('#' . $pid)) ?></b></span>
      <a class="wn-btn-gray wn-grid-col4" href="<?= e(url('admin/product-history.php')) ?>">Xem tất cả</a>
    <?php endif; ?>
  </div>

  <?php if ($laCatalog): ?>
  <div class="wn-tablebox">
    <table class="wn-table">
      <thead><tr><th>Thời gian</th><th><?= e(CH_TYPES[$loai]['title']) ?></th><th>Hành động</th><th>Nội dung</th><th>Người thực hiện</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= e(ngay_gio($r['created_at'])) ?></td>
            <td><?= e($r['entity_name']) ?></td>
            <td><span class="wn-status wn-ph-<?= e($cssAction[$r['action']] ?? 'update') ?>"><?= e(CH_ACTIONS[$r['action']] ?? $r['action']) ?></span></td>
            <td>
              <?php if ($r['action'] === 'rename'): ?>
                <?= e($r['old_value']) ?> → <b><?= e($r['new_value']) ?></b>
              <?php elseif ($r['action'] === 'create'): ?>
                Thêm <?= e(CH_TYPES[$loai]['label']) ?> mới
              <?php else: ?>
                Đã xóa <?= e(CH_TYPES[$loai]['label']) ?> "<?= e($r['old_value'] ?? $r['entity_name']) ?>"
              <?php endif; ?>
              <?php if ($r['note']): ?><br><small class="wn-hint"><?= e($r['note']) ?></small><?php endif; ?>
            </td>
            <td><?= e($r['admin_name'] ?: '—') ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="5" class="wn-empty-cell">Chưa có lịch sử thay đổi nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
  <div class="wn-tablebox">
    <table class="wn-table">
      <thead>
        <tr><th>Thời gian</th><th>Sản phẩm</th><th>Hành động</th><th>Nội dung</th><th>Người thực hiện</th><th>Chi tiết</th></tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r):
          $ch = json_decode($r['changes'], true) ?: []; ?>
          <tr>
            <td><?= e(ngay_gio($r['created_at'])) ?></td>
            <td>
              <?php if ($r['exists_id']): ?>
                <a class="wn-link-blue" href="<?= e(url('admin/product-history.php?product_id=' . (int)$r['product_id'])) ?>"><?= e($r['product_name']) ?></a>
              <?php else: ?>
                <?= e($r['product_name']) ?><?= $r['action'] === 'delete' ? '' : ' <small class="wn-hint">(đã xóa)</small>' ?>
              <?php endif; ?>
            </td>
            <td><span class="wn-status wn-ph-<?= e($r['action']) ?>"><?= e(PH_ACTIONS[$r['action']] ?? $r['action']) ?></span></td>
            <td><?= e(ph_summary($r['action'], $ch)) ?></td>
            <td><?= e($r['admin_name'] ?: '—') ?></td>
            <td class="wn-actions">
              <a class="wn-icon-btn wn-icon-blue" href="<?= e(url('admin/product-history-detail.php?id=' . (int)$r['id'])) ?>" title="Chi tiết" aria-label="Xem chi tiết thay đổi của <?= e($r['product_name']) ?>"><?= icon('dots') ?></a>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="6" class="wn-empty-cell">Chưa có lịch sử thay đổi nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
  <?php if (count($rows) >= 200): ?><p class="wn-hint">Chỉ hiển thị 200 thay đổi gần nhất.</p><?php endif; ?>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
