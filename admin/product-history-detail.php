<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
$h = $id ? db_one('SELECT * FROM product_history WHERE id = ?', [$id]) : null;
if (!$h) {
  abort_page(404, 'Không tìm thấy bản ghi', 'Bản ghi lịch sử không tồn tại.');
}
$ch = json_decode($h['changes'], true) ?: [];
$exists = $h['product_id'] ? db_one('SELECT id FROM products WHERE id = ?', [$h['product_id']]) : null;
$tieuDe = 'Quản trị – Chi tiết thay đổi sản phẩm';
$label = PH_ACTIONS[$h['action']] ?? $h['action'];

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('history'); ?>
  <a class="wn-back" href="<?= e(url('admin/product-history.php' . ($h['product_id'] ? '?product_id=' . (int)$h['product_id'] : ''))) ?>">← Quay lại lịch sử thay đổi</a>

  <div class="wn-panel wn-formbox">
    <h2>Chi tiết thay đổi</h2>
    <p><b>Sản phẩm:</b> <?= e($h['product_name']) ?>
      <?php if ($exists): ?> · <a class="wn-link-blue" href="<?= e(url('admin/product-form.php?id=' . (int)$h['product_id'])) ?>">Mở sản phẩm</a>
      <?php elseif ($h['action'] !== 'delete'): ?> <small class="wn-hint">(sản phẩm đã bị xóa)</small><?php endif; ?></p>
    <p><b>Hành động:</b> <span class="wn-status wn-ph-<?= e($h['action']) ?>"><?= e($label) ?></span></p>
    <p><b>Thời gian:</b> <?= e(ngay_gio($h['created_at'])) ?></p>
    <p><b>Người thực hiện:</b> <?= e($h['admin_name'] ?: '—') ?></p>
    <?php if ($h['action'] === 'status'): ?>
      <p><b>Trạng thái được thay đổi thành:</b> <?= e($ch[0]['n'] ?? '—') ?></p>
    <?php endif; ?>
  </div>

  <div class="wn-tablebox">
    <table class="wn-table">
      <thead>
        <?php if ($h['action'] === 'create'): ?>
          <tr><th>Trường</th><th>Giá trị ban đầu</th></tr>
        <?php elseif ($h['action'] === 'delete'): ?>
          <tr><th>Trường</th><th>Giá trị lúc xóa</th></tr>
        <?php else: ?>
          <tr><th>Trường</th><th>Trước</th><th>Sau</th></tr>
        <?php endif; ?>
      </thead>
      <tbody>
        <?php foreach ($ch as $c): ?>
          <?php if ($h['action'] === 'create'): ?>
            <tr><td><b><?= e($c['f']) ?></b></td><td class="wn-ph-val"><?= e($c['n']) ?></td></tr>
          <?php elseif ($h['action'] === 'delete'): ?>
            <tr><td><b><?= e($c['f']) ?></b></td><td class="wn-ph-val"><?= e($c['o']) ?></td></tr>
          <?php else: ?>
            <tr>
              <td><b><?= e($c['f']) ?></b></td>
              <td class="wn-ph-val wn-ph-old"><?= $c['o'] === '' ? '—' : e($c['o']) ?></td>
              <td class="wn-ph-val wn-ph-new"><?= e($c['n']) ?></td>
            </tr>
          <?php endif; ?>
        <?php endforeach; ?>
        <?php if (!$ch): ?><tr><td colspan="3" class="wn-empty-cell">Không có chi tiết.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
