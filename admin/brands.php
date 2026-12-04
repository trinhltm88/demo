<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
require_perm('content.manage');
$tieuDe = 'Quản trị – Thương hiệu';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = post_str('action', 20);
  $id = post_int('id');
  if ($action === 'save') {
    $name = preg_replace('/\s+/u', ' ', post_str('name', 120));
    $description = post_str('description', 2000);
    if (mb_strlen($name) < 2) {
      flash('err', 'Tên thương hiệu phải có ít nhất 2 ký tự.');
    } elseif (db_one('SELECT id FROM brands WHERE name = ? AND id <> ?', [$name, $id])) {
      flash('err', 'Tên thương hiệu đã tồn tại.');
    } elseif ($id > 0) {
      if (!db_one('SELECT id FROM brands WHERE id = ?', [$id])) {
        flash('err', 'Không tìm thấy thương hiệu.');
      } else {
        db_run('UPDATE brands SET name = ?, description = ? WHERE id = ?', [$name, $description ?: null, $id]);
        flash('ok', 'Đã cập nhật thương hiệu.');
      }
    } else {
      db_run('INSERT INTO brands (name, description) VALUES (?, ?)', [$name, $description ?: null]);
      flash('ok', 'Đã thêm thương hiệu.');
    }
  } elseif ($action === 'delete') {
    $brand = db_one('SELECT id, name FROM brands WHERE id = ?', [$id]);
    if (!$brand) {
      flash('err', 'Không tìm thấy thương hiệu.');
    } elseif ((int)db_one('SELECT COUNT(*) AS n FROM products WHERE brand_id = ?', [$id])['n'] > 0) {
      flash('err', 'Thương hiệu đang được gắn với sản phẩm. Hãy chuyển sản phẩm sang thương hiệu khác trước khi xóa.');
    } else {
      db_run('DELETE FROM brands WHERE id = ?', [$id]);
      flash('ok', 'Đã xóa thương hiệu "' . $brand['name'] . '".');
    }
  }
  admin_area_redirect('admin/brands.php');
}

$editId = isset($_GET['edit']) && ctype_digit((string)$_GET['edit']) ? (int)$_GET['edit'] : 0;
$editing = $editId ? db_one('SELECT * FROM brands WHERE id = ?', [$editId]) : null;
if ($editId && !$editing) abort_page(404, 'Không tìm thấy thương hiệu', 'Thương hiệu không tồn tại.');
$brands = db_all(
  'SELECT b.id, b.name, b.description, COUNT(p.id) AS product_count
   FROM brands b LEFT JOIN products p ON p.brand_id = b.id
   GROUP BY b.id, b.name, b.description ORDER BY b.name'
);

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn"><section class="wn-container">
  <?php admin_tabs('brands'); ?>
  <div class="wn-panel wn-formbox">
    <h2><?= $editing ? 'Sửa thương hiệu' : 'Thêm thương hiệu' ?></h2>
    <form method="post" class="wn-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
      <div><label for="brand-name">Tên thương hiệu</label><input id="brand-name" name="name" maxlength="120" minlength="2" value="<?= e($editing['name'] ?? '') ?>" required></div>
      <div class="wn-span2"><label for="brand-description">Mô tả</label><textarea id="brand-description" name="description" rows="3" maxlength="2000"><?= e($editing['description'] ?? '') ?></textarea></div>
      <div class="wn-span2 wn-form-actions"><button class="wn-btn" type="submit"><?= $editing ? 'Lưu thay đổi' : 'Thêm thương hiệu' ?></button><?php if ($editing): ?><a class="wn-btn-gray" href="<?= e(admin_area_url('admin/brands.php')) ?>">Hủy</a><?php endif; ?></div>
    </form>
  </div>
  <div class="wn-tablebox mt"><table class="wn-table">
    <thead><tr><th>Thương hiệu</th><th>Mô tả</th><th>Sản phẩm</th><th>Hành động</th></tr></thead>
    <tbody>
      <?php foreach ($brands as $brand): ?>
        <tr><td><?= e($brand['name']) ?></td><td><?= e($brand['description']) ?></td><td><?= (int)$brand['product_count'] ?></td>
          <td class="wn-actions">
            <a class="wn-icon-btn wn-icon-blue" href="<?= e(admin_area_url('admin/brands.php?edit=' . (int)$brand['id'])) ?>" title="Sửa" aria-label="Sửa thương hiệu"><?= icon('pencil') ?></a>
            <form method="post" data-confirm="Xóa thương hiệu &quot;<?= e($brand['name']) ?>&quot;?">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$brand['id'] ?>">
              <button type="submit" class="wn-icon-btn wn-icon-red"<?= (int)$brand['product_count'] ? ' disabled title="Đang được sản phẩm sử dụng"' : ' title="Xóa"' ?> aria-label="Xóa thương hiệu"><?= icon('trash') ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$brands): ?><tr><td colspan="4" class="wn-empty-cell">Chưa có thương hiệu. Thêm thương hiệu trước khi gán cho sản phẩm.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section></div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
