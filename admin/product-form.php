<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
$product = $id ? db_one('SELECT * FROM products WHERE id = ?', [$id]) : null;
if ($id && !$product) {
  abort_page(404, 'Không tìm thấy sản phẩm', 'Sản phẩm không tồn tại.');
}
$tieuDe = $product ? 'Quản trị – Cập nhật sản phẩm' : 'Quản trị – Thêm sản phẩm';
$danhMuc = db_all('SELECT id, name FROM categories ORDER BY name');
$catIds = array_map('intval', array_column($danhMuc, 'id'));

$f = $product ?: ['category_id' => '', 'name' => '', 'description' => '', 'price' => '',
                  'material' => '', 'dimensions' => '', 'stock' => 0, 'is_featured' => 0, 'is_active' => 1];
$errors = [];
$existing = $product ? product_images_list($id) : [];          // ảnh hiện có (ảnh đại diện đứng đầu)
$existingIds = array_map('intval', array_column($existing, 'id'));
$delPosted = [];       // id ảnh được tick "Xóa ảnh"
$primaryPosted = 0;    // id ảnh được chọn làm ảnh đại diện
$chatLieu = materials_all();
$chatLieuCu = $product ? (string)$product['material'] : '';   // giá trị cũ (có thể là chuỗi tự do) vẫn được giữ

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $f = [
    'category_id' => post_str('category_id', 10),
    'name'        => post_str('name', 200),
    'description' => post_str('description', 5000),
    'price'       => post_str('price', 20),
    'material'    => post_str('material', 100),
    'dimensions'  => post_str('dimensions', 100),
    'stock'       => post_str('stock', 10),
    'is_featured' => isset($_POST['is_featured']) ? 1 : 0,
    'is_active'   => isset($_POST['is_active']) ? 1 : 0,
  ];
  $delPosted = array_values(array_intersect($existingIds, array_map('intval', (array)($_POST['delete_images'] ?? []))));
  $primaryPosted = post_int('primary');
  if (!ctype_digit($f['category_id']) || !in_array((int)$f['category_id'], $catIds, true)) $errors[] = 'Vui lòng chọn danh mục.';
  if ($f['name'] === '') $errors[] = 'Vui lòng nhập tên sản phẩm.';
  if (!is_numeric($f['price']) || (float)$f['price'] < 0 || (float)$f['price'] > 9999999999) $errors[] = 'Giá sản phẩm không hợp lệ.';
  if (!ctype_digit($f['stock']) || (int)$f['stock'] > PRODUCT_STOCK_MAX) $errors[] = 'Tồn kho phải là số nguyên từ 0 đến ' . PRODUCT_STOCK_MAX . '.';
  // Ảnh tải lên: nhiều ảnh, kiểm tra loại tệp thật, dung lượng và số lượng
  $incoming = product_images_incoming('images');
  $errors = array_merge($errors, product_images_check($incoming, count($existingIds) - count($delPosted)));

  // Chất liệu: phải chọn trong danh sách (hoặc giữ nguyên giá trị cũ của sản phẩm)
  if ($f['material'] !== '' && !in_array($f['material'], $chatLieu, true) && $f['material'] !== $chatLieuCu) {
    $errors[] = 'Chất liệu không hợp lệ, vui lòng chọn trong danh sách.';
  }

  if (!$errors) {
    $vals = [(int)$f['category_id'], $f['name'], $f['description'], $f['price'],
             $f['material'] ?: null, $f['dimensions'] ?: null, (int)$f['stock'], (int)$f['is_featured'], (int)$f['is_active']];
    $catNames = ph_category_names();
    $snapNew = ph_snapshot($f, $catNames);
    $snapOld = $product ? ph_snapshot($product, $catNames) : [];
    $pdo = db();
    $stored = [];      // ảnh mới đã ghi ra ổ đĩa (để dọn nếu lỗi)
    $toDelete = [];    // ảnh cũ cần xóa khỏi ổ đĩa sau khi lưu thành công
    try {
      $pdo->beginTransaction();
      if ($product) {
        $vals[] = $id;
        db_run('UPDATE products SET category_id = ?, brand_id = NULL, name = ?, description = ?, price = ?, material = ?, dimensions = ?, stock = ?, is_featured = ?, is_active = ? WHERE id = ?', $vals);
        $pid = $id;
      } else {
        db_run('INSERT INTO products (category_id, name, description, price, material, dimensions, stock, is_featured, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', $vals);
        $pid = (int)$pdo->lastInsertId();
      }
      foreach ($incoming as $file) $stored[] = product_images_store($file);
      $toDelete = product_images_apply($pid, $delPosted, $primaryPosted, $stored);
      $pdo->commit();
    } catch (Throwable $ex) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      foreach ($stored as $path) @unlink(APP_ROOT . '/' . $path);
      error_log('product-form: ' . $ex->getMessage());
      $errors[] = 'Có lỗi khi lưu sản phẩm hoặc hình ảnh. Vui lòng thử lại.';
    }
    if (!$errors) {
      product_images_delete_files($toDelete);
      if ($product) {
        $changes = ph_diff($snapOld, $snapNew);
        $firstImg = $existingIds[0] ?? 0;
        $imgNotes = [];
        if ($stored) $imgNotes[] = 'thêm ' . count($stored) . ' ảnh';
        if ($delPosted) $imgNotes[] = 'xóa ' . count($delPosted) . ' ảnh';
        if ($primaryPosted && $primaryPosted !== $firstImg && !in_array($primaryPosted, $delPosted, true)) $imgNotes[] = 'đổi ảnh đại diện';
        if ($imgNotes) $changes[] = ['f' => 'Hình ảnh', 'o' => '', 'n' => ucfirst(implode(', ', $imgNotes))];
        if ($changes) {
          $onlyStatus = count($changes) === 1 && $changes[0]['f'] === 'Trạng thái';
          product_history_log($id, $f['name'], $onlyStatus ? 'status' : 'update', $changes);
        }
      } else {
        $newChanges = ph_all_new($snapNew);
        if ($stored) $newChanges[] = ['f' => 'Hình ảnh', 'o' => '', 'n' => count($stored) . ' ảnh'];
        product_history_log($pid, $f['name'], 'create', $newChanges);
      }
      flash('ok', $product ? 'Cập nhật sản phẩm thành công.' : 'Thêm sản phẩm thành công.');
      admin_area_redirect('admin/products.php');
    }
  }
}

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('products'); ?>
  <a class="wn-back" href="<?= e(admin_area_url('admin/products.php')) ?>">← Quay lại danh sách sản phẩm</a>

  <div class="wn-panel wn-formbox">
    <h2><?= $product ? 'Cập nhật sản phẩm' : 'Thêm sản phẩm mới' ?></h2>
    <?php foreach ($errors as $er): ?><div class="wn-error"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" class="wn-form" enctype="multipart/form-data" novalidate data-confirm-checked="delete_images[]|Bạn đã chọn xóa ảnh sản phẩm. Các ảnh này sẽ bị xóa khi lưu. Tiếp tục?">
      <?= csrf_field() ?>
      <div>
        <label for="category_id">Danh mục</label>
        <select id="category_id" name="category_id" required>
          <option value="">Chọn danh mục</option>
          <?php foreach ($danhMuc as $c): ?>
            <option value="<?= (int)$c['id'] ?>"<?= (string)$f['category_id'] === (string)$c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="name">Tên sản phẩm</label>
        <input id="name" type="text" name="name" value="<?= e($f['name']) ?>" maxlength="200" required>
      </div>
      <div class="wn-span2">
        <label for="description">Mô tả</label>
        <textarea id="description" name="description" rows="3"><?= e($f['description']) ?></textarea>
      </div>
      <div>
        <label for="price">Giá (₫)</label>
        <input id="price" type="number" name="price" value="<?= e($f['price'] !== '' ? (float)$f['price'] == (int)$f['price'] ? (int)$f['price'] : $f['price'] : '') ?>" min="0" step="1" required>
      </div>
      <div>
        <label for="stock">Tồn kho</label>
        <input id="stock" type="number" name="stock" value="<?= e($f['stock']) ?>" min="0" max="<?= PRODUCT_STOCK_MAX ?>" step="1" required>
      </div>
      <div class="wn-span2">
        <label for="images">Hình ảnh sản phẩm</label>
        <?php if ($existing): ?>
          <div class="wn-img-grid" data-existing>
            <?php foreach ($existing as $i => $im):
              $isDel = in_array((int)$im['id'], $delPosted, true);
              $isPrimary = $primaryPosted ? ((int)$im['id'] === $primaryPosted) : ($i === 0); ?>
              <div class="wn-img-item<?= $isPrimary ? ' is-primary' : '' ?><?= $isDel ? ' is-removed' : '' ?>">
                <img src="<?= e(img_url($im['path'])) ?>" alt="Ảnh <?= $i + 1 ?> của sản phẩm" data-fallback="<?= e(url('images/placeholder.svg')) ?>">
                <label><input type="radio" name="primary" value="<?= (int)$im['id'] ?>"<?= $isPrimary ? ' checked' : '' ?>> Ảnh đại diện</label>
                <label><input type="checkbox" name="delete_images[]" value="<?= (int)$im['id'] ?>"<?= $isDel ? ' checked' : '' ?>> Xóa ảnh</label>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <div class="wn-upload" data-upload data-max="<?= PRODUCT_IMAGE_MAX_FILES ?>" data-max-bytes="<?= PRODUCT_IMAGE_MAX_BYTES ?>">
          <input id="images" class="wn-upload-input" type="file" name="images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
          <label for="images" class="wn-upload-btn">+ Chọn hình ảnh</label>
          <span class="wn-upload-note" data-upload-note>Chưa chọn ảnh mới</span>
        </div>
        <div class="wn-img-grid" data-upload-preview></div>
        <small class="wn-hint">Chọn được nhiều ảnh (giữ Ctrl hoặc Shift khi chọn, hoặc chọn thêm nhiều lần). JPG, PNG, WEBP, GIF; mỗi ảnh tối đa <?= PRODUCT_IMAGE_MAX_BYTES / 1048576 ?> MB; tối đa <?= PRODUCT_IMAGE_MAX_FILES ?> ảnh cho mỗi sản phẩm. Ảnh đại diện là ảnh hiển thị ở danh sách sản phẩm.</small>
      </div>
      <div>
        <label for="material">Chất liệu</label>
        <select id="material" name="material">
          <option value="">Chọn chất liệu</option>
          <?php if ($f['material'] !== '' && !in_array($f['material'], $chatLieu, true)): ?>
            <option value="<?= e($f['material']) ?>" selected><?= e($f['material']) ?> (giá trị hiện tại)</option>
          <?php endif; ?>
          <?php foreach ($chatLieu as $m): ?>
            <option value="<?= e($m) ?>"<?= $f['material'] === $m ? ' selected' : '' ?>><?= e($m) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="dimensions">Kích thước</label>
        <input id="dimensions" type="text" name="dimensions" value="<?= e($f['dimensions']) ?>" maxlength="100">
      </div>
      <div class="wn-check">
        <input id="is_featured" type="checkbox" name="is_featured" value="1"<?= $f['is_featured'] ? ' checked' : '' ?>>
        <label for="is_featured">Sản phẩm nổi bật</label>
      </div>
      <div class="wn-check">
        <input id="is_active" type="checkbox" name="is_active" value="1"<?= $f['is_active'] ? ' checked' : '' ?>>
        <label for="is_active">Đang bán (bỏ chọn = ngừng bán, ẩn khỏi cửa hàng)</label>
      </div>
      <div class="wn-span2 wn-form-actions">
        <button class="wn-btn" type="submit"><?= $product ? 'Cập nhật' : 'Thêm' ?></button>
        <a class="wn-btn-gray" href="<?= e(admin_area_url('admin/products.php')) ?>">Hủy</a>
      </div>
    </form>
  </div>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
