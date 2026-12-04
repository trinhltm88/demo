<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
$tieuDe = 'Quản trị – Sản phẩm';

// Bật/tắt ngừng bán (POST + CSRF đã được bootstrap kiểm tra)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_str('action', 20) === 'toggle') {
  $id = post_int('id');
  $n = db_run('UPDATE products SET is_active = 1 - is_active WHERE id = ?', [$id]);
  $now = $n ? db_one('SELECT name, is_active FROM products WHERE id = ?', [$id]) : null;
  if ($now) {
    $on = (int)$now['is_active'] === 1;
    product_history_log($id, $now['name'], 'status', [['f' => 'Trạng thái', 'o' => $on ? 'Ngừng bán' : 'Đang bán', 'n' => $on ? 'Đang bán' : 'Ngừng bán']]);
  }
  if ($now) flash('ok', ((int)$now['is_active'] ? 'Đã mở bán lại: ' : 'Đã ngừng bán: ') . $now['name']);
  else flash('err', 'Không tìm thấy sản phẩm.');
  admin_area_redirect('admin/products.php' . (isset($_POST['category']) && ctype_digit((string)$_POST['category']) && $_POST['category'] !== '' ? '?category=' . (int)$_POST['category'] : ''));
}

// Xóa sản phẩm (POST + CSRF đã được bootstrap kiểm tra)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_str('action', 20) === 'delete') {
  require_perm('products.delete');
  $id = post_int('id');
  $imgPaths = array_column(product_images_list($id), 'path');   // lấy trước khi xóa để dọn tệp ảnh
  $old = db_one('SELECT * FROM products WHERE id = ?', [$id]);   // lưu lại thông tin vào lịch sử
  try {
    $n = db_run('DELETE FROM products WHERE id = ?', [$id]);
    if ($n && $old) product_history_log($id, $old['name'], 'delete', ph_all_old(ph_snapshot($old, ph_category_names())));
    if ($n) product_images_delete_files($imgPaths);
    flash($n ? 'ok' : 'err', $n ? 'Xóa sản phẩm thành công.' : 'Không tìm thấy sản phẩm.');
  } catch (PDOException $ex) {
    if ($ex->getCode() === '23000') {   // vi phạm khóa ngoại: sản phẩm đã có trong đơn hàng
      flash('err', 'Không thể xóa sản phẩm đã có trong đơn hàng. Hãy dùng nút "Ngừng bán" để ẩn sản phẩm khỏi cửa hàng.');
    } else {
      error_log('delete product: ' . $ex->getMessage());
      flash('err', 'Lỗi khi xóa sản phẩm.');
    }
  }
  admin_area_redirect('admin/products.php' . (isset($_POST['category']) && ctype_digit((string)$_POST['category']) && $_POST['category'] !== '' ? '?category=' . (int)$_POST['category'] : ''));
}

$category = isset($_GET['category']) && ctype_digit((string)$_GET['category']) ? (int)$_GET['category'] : 0;
$sql = 'SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id';
$params = [];
if ($category > 0) { $sql .= ' WHERE p.category_id = ?'; $params[] = $category; }
$sql .= ' ORDER BY c.name ASC, p.id ASC';
$products = db_all($sql, $params);
$danhMuc = db_all('SELECT id, name FROM categories ORDER BY name');

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('products'); ?>

  <div class="wn-toolbar wn-products-toolbar">
    <a class="wn-btn" href="<?= e(admin_area_url('admin/product-form.php')) ?>">Thêm sản phẩm mới</a>
    <?php if ($admin['role'] === 'admin'): ?><a class="wn-btn" href="<?= e(url('admin/receipt-form.php')) ?>">Nhập hàng</a><?php endif; ?>
    <a class="wn-btn" href="<?= e(admin_area_url('admin/categories.php')) ?>">Quản lý danh mục</a>
    <?php if ($admin['role'] === 'admin'): ?><a class="wn-btn" href="<?= e(url('admin/materials.php')) ?>">Quản lý chất liệu</a><?php endif; ?>
    <form method="get" class="wn-inline-filter">
      <label for="cat">Danh mục:</label>
      <select id="cat" name="category" data-autosubmit>
        <option value="">Tất cả danh mục</option>
        <?php foreach ($danhMuc as $c): ?>
          <option value="<?= (int)$c['id'] ?>"<?= $category === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
    <?php if (can('products.history')): ?><a class="wn-btn" href="<?= e(url('admin/product-history.php')) ?>">Lịch sử sản phẩm</a><?php endif; ?>
  </div>

  <div class="wn-tablebox">
    <table class="wn-table">
      <thead>
        <tr><th>Ảnh</th><th>Tên</th><th>Danh mục</th><th>Giá</th><th>Tồn kho</th><th>Nổi bật</th><th>Trạng thái</th><th>Hành động</th></tr>
      </thead>
      <tbody>
        <?php foreach ($products as $p): ?>
          <tr<?= (int)$p['is_active'] ? '' : ' class="wn-row-off"' ?>>
            <td><img class="wn-thumb" src="<?= e(img_url($p['image'])) ?>" alt="" data-fallback="<?= e(url('images/placeholder.svg')) ?>"></td>
            <td><?= e($p['name']) ?></td>
            <td><?= e($p['category_name']) ?></td>
            <td><?= tien($p['price']) ?></td>
            <td><?= (int)$p['stock'] ?></td>
            <td><?= $p['is_featured'] ? '✓' : '✗' ?></td>
            <td><?= (int)$p['is_active'] ? '<span class="wn-status wn-status-on">Đang bán</span>' : '<span class="wn-status wn-status-off">Ngừng bán</span>' ?></td>
            <td class="wn-actions">
              <a class="wn-icon-btn wn-icon-blue" href="<?= e(admin_area_url('admin/product-form.php?id=' . (int)$p['id'])) ?>" title="Sửa" aria-label="Sửa sản phẩm <?= e($p['name']) ?>"><?= icon('pencil') ?></a>
              <?php if (can('products.history')): ?><a class="wn-icon-btn wn-icon-blue" href="<?= e(url('admin/product-history.php?product_id=' . (int)$p['id'])) ?>" title="Chi tiết – lịch sử thay đổi" aria-label="Xem lịch sử thay đổi của sản phẩm <?= e($p['name']) ?>"><?= icon('dots') ?></a><?php endif; ?>
              <form method="post"<?= (int)$p['is_active'] ? ' data-confirm="Ngừng bán sản phẩm này? Khách sẽ không còn thấy sản phẩm trên cửa hàng."' : '' ?>>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <?php if ($category): ?><input type="hidden" name="category" value="<?= (int)$category ?>"><?php endif; ?>
                <?php if ((int)$p['is_active']): ?>
                  <button type="submit" class="wn-icon-btn wn-icon-amber" title="Ngừng bán" aria-label="Ngừng bán sản phẩm <?= e($p['name']) ?>"><?= icon('eye-off') ?></button>
                <?php else: ?>
                  <button type="submit" class="wn-icon-btn wn-icon-green" title="Mở bán lại" aria-label="Mở bán lại sản phẩm <?= e($p['name']) ?>"><?= icon('eye') ?></button>
                <?php endif; ?>
              </form>
              <?php if (can('products.delete')): ?><form method="post" data-confirm="<?= e((int)$p['stock'] > 0 ? 'Sản phẩm này vẫn còn ' . (int)$p['stock'] . ' trong kho. Bạn vẫn muốn xóa sản phẩm này?' : 'Bạn có chắc muốn xóa sản phẩm này?') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <?php if ($category): ?><input type="hidden" name="category" value="<?= (int)$category ?>"><?php endif; ?>
                <button type="submit" class="wn-icon-btn wn-icon-red" title="Xóa" aria-label="Xóa sản phẩm <?= e($p['name']) ?>"><?= icon('trash') ?></button>
              </form><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$products): ?><tr><td colspan="9" class="wn-empty-cell">Chưa có sản phẩm nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
