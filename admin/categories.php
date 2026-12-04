<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
$tieuDe = 'Quản trị – Danh mục';
ensure_catalog_history_table();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = post_str('action', 20);
  if (in_array($action, ['add', 'rename', 'delete'], true)) require_perm('categories.manage');
  $id = post_int('id');

  if ($action === 'add' || $action === 'rename') {
    $ten = preg_replace('/\s+/u', ' ', post_str('name', 100));
    if (mb_strlen($ten) < 2 || preg_match('/[\x00-\x1F\x7F]/', $ten)) {
      flash('err', 'Tên danh mục phải từ 2 ký tự và không chứa ký tự điều khiển.');
    } elseif ($action === 'add') {
      if (db_one('SELECT id FROM categories WHERE name = ?', [$ten])) {
        flash('err', 'Danh mục "' . $ten . '" đã tồn tại.');
      } else {
        db_run('INSERT INTO categories (name) VALUES (?)', [$ten]);
        catalog_history_log('category', (int)db()->lastInsertId(), $ten, 'create', null, $ten);
        flash('ok', 'Đã thêm danh mục "' . $ten . '".');
      }
    } else {
      $cu = db_one('SELECT id, name FROM categories WHERE id = ?', [$id]);
      if (!$cu) {
        flash('err', 'Không tìm thấy danh mục.');
      } elseif (db_one('SELECT id FROM categories WHERE name = ? AND id <> ?', [$ten, $id])) {
        flash('err', 'Đã có danh mục "' . $ten . '", không thể đổi trùng tên.');
      } else {
        db_run('UPDATE categories SET name = ? WHERE id = ?', [$ten, $id]);
        if ($cu['name'] !== $ten) catalog_history_log('category', $id, $ten, 'rename', $cu['name'], $ten);
        flash('ok', 'Đã đổi tên danh mục thành "' . $ten . '".');
      }
    }
  } elseif ($action === 'delete') {
    $m = db_one('SELECT id, name FROM categories WHERE id = ?', [$id]);
    if (!$m) {
      flash('err', 'Không tìm thấy danh mục.');
    } else {
      $dung = (int)db_one('SELECT COUNT(*) AS n FROM products WHERE category_id = ?', [$id])['n'];
      if ($dung > 0) {
        flash('err', 'Không thể xóa "' . $m['name'] . '" vì đang có ' . $dung . ' sản phẩm thuộc danh mục này. Hãy chuyển các sản phẩm sang danh mục khác trước.');
      } else {
        db_run('DELETE FROM categories WHERE id = ?', [$id]);
        catalog_history_log('category', $id, $m['name'], 'delete', $m['name'], null);
        flash('ok', 'Đã xóa danh mục "' . $m['name'] . '".');
      }
    }
  }
  admin_area_redirect('admin/categories.php');
}

$sua = isset($_GET['edit']) && ctype_digit((string)$_GET['edit']) ? (int)$_GET['edit'] : 0;
$ds = db_all('SELECT c.id, c.name, COUNT(p.id) AS n FROM categories c LEFT JOIN products p ON p.category_id = c.id GROUP BY c.id, c.name ORDER BY c.name');

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('products'); ?>

  <a class="wn-back" href="<?= e(admin_area_url('admin/products.php')) ?>">← Quay lại danh sách sản phẩm</a>

  <div class="wn-toolbar">
    <?php if (can('categories.manage')): ?><form method="post" class="wn-inline-filter wn-add-category wn-catalog-add-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <label for="newcat">Danh mục mới:</label>
      <input id="newcat" type="text" name="name" maxlength="100" minlength="2" placeholder="Ví dụ: Tủ trang điểm" required>
      <button type="submit" class="wn-btn">Thêm danh mục</button>
    </form><?php endif; ?>
    <?php if ($admin['role'] === 'admin'): ?><a class="wn-btn" href="<?= e(url('admin/product-history.php?type=category')) ?>">Lịch sử thay đổi</a><?php endif; ?>
  </div>

  <div class="wn-tablebox">
    <table class="wn-table">
      <thead><tr><th>Danh mục</th><th>Số sản phẩm</th><th>Hành động</th></tr></thead>
      <tbody>
        <?php foreach ($ds as $m): ?>
          <tr>
            <td>
              <?php if ($sua === (int)$m['id'] && can('categories.manage')): ?>
                <form method="post" class="wn-inline-filter" id="edit-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="rename">
                  <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                  <input type="text" name="name" value="<?= e($m['name']) ?>" maxlength="100" minlength="2" required autofocus aria-label="Tên danh mục" class="wn-mat-input">
                  <button type="submit" class="wn-btn">Lưu</button>
                  <a class="wn-btn-gray" href="<?= e(admin_area_url('admin/categories.php')) ?>">Hủy</a>
                </form>
              <?php else: ?>
                <?= e($m['name']) ?>
              <?php endif; ?>
            </td>
            <td><?= (int)$m['n'] ?></td>
            <td class="wn-actions">
              <?php if (can('categories.manage')): ?><a class="wn-icon-btn wn-icon-blue" href="<?= e(admin_area_url('admin/categories.php?edit=' . (int)$m['id'])) ?>" title="Sửa" aria-label="Sửa danh mục <?= e($m['name']) ?>"><?= icon('pencil') ?></a><?php endif; ?>
              <?php if (can('products.history')): ?><a class="wn-icon-btn wn-icon-blue" href="<?= e(url('admin/product-history.php?type=category&entity_id=' . (int)$m['id'])) ?>" title="Chi tiết – lịch sử thay đổi" aria-label="Xem lịch sử thay đổi danh mục <?= e($m['name']) ?>"><?= icon('dots') ?></a><?php endif; ?>
              <?php if (can('categories.manage')): ?><form method="post" data-confirm="Xóa danh mục &quot;<?= e($m['name']) ?>&quot;?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                <button type="submit" class="wn-icon-btn wn-icon-red"<?= (int)$m['n'] > 0 ? ' disabled title="Đang có sản phẩm thuộc danh mục này"' : ' title="Xóa"' ?> aria-label="Xóa danh mục <?= e($m['name']) ?>"><?= icon('trash') ?></button>
              </form><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$ds): ?><tr><td colspan="3" class="wn-empty-cell">Chưa có danh mục nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <p class="wn-hint">Bấm biểu tượng bút chì để đổi tên. Danh mục đang có sản phẩm thì không xóa được.</p>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
