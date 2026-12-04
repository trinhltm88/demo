<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
$tieuDe = 'Quản trị – Chất liệu';
ensure_materials_table();
ensure_catalog_history_table();   // tạo bảng trước khi mở transaction (DDL tự commit)

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = post_str('action', 20);
  $id = post_int('id');

  if ($action === 'add' || $action === 'rename') {
    $ten = preg_replace('/\s+/u', ' ', post_str('name', 100));
    if (mb_strlen($ten) < 2 || preg_match('/[\x00-\x1F\x7F]/', $ten)) {
      flash('err', 'Tên chất liệu phải từ 2 ký tự và không chứa ký tự điều khiển.');
    } elseif ($action === 'add') {
      if (db_one('SELECT id FROM materials WHERE name = ?', [$ten])) {
        flash('err', 'Chất liệu "' . $ten . '" đã tồn tại.');
      } else {
        db_run('INSERT INTO materials (name) VALUES (?)', [$ten]);
        catalog_history_log('material', (int)db()->lastInsertId(), $ten, 'create', null, $ten);
        flash('ok', 'Đã thêm chất liệu "' . $ten . '".');
      }
    } else {   // đổi tên: cập nhật luôn các sản phẩm đang dùng chất liệu này
      $pdo = db();
      $pdo->beginTransaction();
      try {
        $cu = db_one('SELECT id, name FROM materials WHERE id = ? FOR UPDATE', [$id]);
        if (!$cu) {
          $pdo->rollBack(); flash('err', 'Không tìm thấy chất liệu.');
        } elseif (db_one('SELECT id FROM materials WHERE name = ? AND id <> ?', [$ten, $id])) {
          $pdo->rollBack(); flash('err', 'Đã có chất liệu "' . $ten . '", không thể đổi trùng tên.');
        } else {
          db_run('UPDATE materials SET name = ? WHERE id = ?', [$ten, $id]);
          $n = db_run('UPDATE products SET material = ? WHERE material = ?', [$ten, $cu['name']]);
          $pdo->commit();
          if ($cu['name'] !== $ten) {
            catalog_history_log('material', $id, $ten, 'rename', $cu['name'], $ten, $n ? 'Đã cập nhật ' . (int)$n . ' sản phẩm' : null);
          }
          flash('ok', 'Đã đổi tên thành "' . $ten . '"' . ($n ? ' và cập nhật ' . (int)$n . ' sản phẩm.' : '.'));
        }
      } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('rename material: ' . $ex->getMessage());
        flash('err', 'Lỗi khi đổi tên chất liệu.');
      }
    }
  } elseif ($action === 'delete') {
    $m = db_one('SELECT id, name FROM materials WHERE id = ?', [$id]);
    if (!$m) {
      flash('err', 'Không tìm thấy chất liệu.');
    } else {
      $dung = (int)db_one('SELECT COUNT(*) AS n FROM products WHERE material = ?', [$m['name']])['n'];
      if ($dung > 0) {
        flash('err', 'Không thể xóa "' . $m['name'] . '" vì đang được ' . $dung . ' sản phẩm sử dụng. Hãy đổi chất liệu của các sản phẩm đó trước.');
      } else {
        db_run('DELETE FROM materials WHERE id = ?', [$id]);
        catalog_history_log('material', $id, $m['name'], 'delete', $m['name'], null);
        flash('ok', 'Đã xóa chất liệu "' . $m['name'] . '".');
      }
    }
  }
  redirect('admin/materials.php');
}

$sua = isset($_GET['edit']) && ctype_digit((string)$_GET['edit']) ? (int)$_GET['edit'] : 0;
$ds = db_all('SELECT m.id, m.name, COUNT(p.id) AS n FROM materials m LEFT JOIN products p ON p.material = m.name GROUP BY m.id, m.name ORDER BY m.name');

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('products'); ?>

  <a class="wn-back" href="<?= e(url('admin/products.php')) ?>">← Quay lại danh sách sản phẩm</a>

  <div class="wn-toolbar">
    <form method="post" class="wn-inline-filter wn-add-category wn-catalog-add-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <label for="newmat">Chất liệu mới:</label>
      <input id="newmat" type="text" name="name" maxlength="100" minlength="2" placeholder="Ví dụ: Gỗ teak" required>
      <button type="submit" class="wn-btn">Thêm chất liệu</button>
    </form>
    <a class="wn-btn" href="<?= e(url('admin/product-history.php?type=material')) ?>">Lịch sử thay đổi</a>
  </div>

  <div class="wn-tablebox">
    <table class="wn-table">
      <thead><tr><th>Chất liệu</th><th>Số sản phẩm</th><th>Hành động</th></tr></thead>
      <tbody>
        <?php foreach ($ds as $m): ?>
          <tr>
            <td>
              <?php if ($sua === (int)$m['id']): ?>
                <form method="post" class="wn-inline-filter" id="edit-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="rename">
                  <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                  <input type="text" name="name" value="<?= e($m['name']) ?>" maxlength="100" minlength="2" required autofocus aria-label="Tên chất liệu" class="wn-mat-input">
                  <button type="submit" class="wn-btn">Lưu</button>
                  <a class="wn-btn-gray" href="<?= e(url('admin/materials.php')) ?>">Hủy</a>
                </form>
              <?php else: ?>
                <?= e($m['name']) ?>
              <?php endif; ?>
            </td>
            <td><?= (int)$m['n'] ?></td>
            <td class="wn-actions">
              <a class="wn-icon-btn wn-icon-blue" href="<?= e(url('admin/materials.php?edit=' . (int)$m['id'])) ?>" title="Sửa" aria-label="Sửa chất liệu <?= e($m['name']) ?>"><?= icon('pencil') ?></a>
              <?php if (can('products.history')): ?><a class="wn-icon-btn wn-icon-blue" href="<?= e(url('admin/product-history.php?type=material&entity_id=' . (int)$m['id'])) ?>" title="Chi tiết – lịch sử thay đổi" aria-label="Xem lịch sử thay đổi chất liệu <?= e($m['name']) ?>"><?= icon('dots') ?></a><?php endif; ?>
              <form method="post" data-confirm="Xóa chất liệu &quot;<?= e($m['name']) ?>&quot;?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                <button type="submit" class="wn-icon-btn wn-icon-red"<?= (int)$m['n'] > 0 ? ' disabled title="Đang có sản phẩm sử dụng"' : ' title="Xóa"' ?> aria-label="Xóa chất liệu <?= e($m['name']) ?>"><?= icon('trash') ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$ds): ?><tr><td colspan="3" class="wn-empty-cell">Chưa có chất liệu nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <p class="wn-hint">Bấm biểu tượng bút chì để đổi tên. Đổi tên sẽ cập nhật luôn tên chất liệu trên các sản phẩm đang dùng. Chất liệu đang có sản phẩm sử dụng thì không xóa được.</p>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
