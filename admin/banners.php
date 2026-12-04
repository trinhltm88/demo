<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
require_perm('content.manage');
$tieuDe = 'Quản trị – Banner';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_str('action', 20) === 'toggle') {
  $id = post_int('id');
  if (db_run('UPDATE banners SET is_active = 1 - is_active WHERE id = ?', [$id])) flash('ok', 'Đã đổi trạng thái banner.');
  else flash('err', 'Không tìm thấy banner.');
  admin_area_redirect('admin/banners.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_str('action', 20) === 'delete') {
  $id = post_int('id');
  $banner = db_one('SELECT id, image FROM banners WHERE id = ?', [$id]);
  if (!$banner) {
    flash('err', 'Không tìm thấy banner.');
  } else {
    db_run('DELETE FROM banners WHERE id = ?', [$id]);
    content_image_delete_if_unused($banner['image']);
    flash('ok', 'Đã xóa banner.');
  }
  admin_area_redirect('admin/banners.php');
}

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
$banner = $id ? db_one('SELECT * FROM banners WHERE id = ?', [$id]) : null;
if ($id && !$banner) abort_page(404, 'Không tìm thấy banner', 'Banner không tồn tại.');
$form = $banner ?: ['title' => '', 'image' => '', 'link' => '', 'sort_order' => 0, 'is_active' => 1];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_str('action', 20) === 'save') {
  $form = [
    'title' => post_str('title', 150),
    'image' => $banner['image'] ?? '',
    'link' => post_str('link', 500),
    'sort_order' => post_str('sort_order', 6),
    'is_active' => isset($_POST['is_active']) ? 1 : 0,
  ];
  $incoming = content_image_incoming('image');
  if (mb_strlen($form['title']) < 2) $errors[] = 'Tiêu đề banner phải có ít nhất 2 ký tự.';
  if ($form['link'] !== '' && !content_link_is_valid($form['link'])) $errors[] = 'Liên kết chỉ được dùng URL http/https hoặc đường dẫn nội bộ hợp lệ.';
  if (!ctype_digit($form['sort_order']) || (int)$form['sort_order'] > 99999) $errors[] = 'Thứ tự phải là số từ 0 đến 99999.';
  if (!$banner && !$incoming) $errors[] = 'Vui lòng chọn ảnh cho banner.';
  if ($incoming) $errors = array_merge($errors, product_images_check([$incoming], 0));

  if (!$errors) {
    $stored = null;
    $saved = false;
    try {
      if ($incoming) $stored = product_images_store($incoming);
      $image = $stored ?: $form['image'];
      if ($banner) {
        db_run('UPDATE banners SET title = ?, image = ?, link = ?, sort_order = ?, is_active = ? WHERE id = ?',
          [$form['title'], $image, $form['link'] ?: null, (int)$form['sort_order'], $form['is_active'], $id]);
      } else {
        db_run('INSERT INTO banners (title, image, link, sort_order, is_active) VALUES (?, ?, ?, ?, ?)',
          [$form['title'], $image, $form['link'] ?: null, (int)$form['sort_order'], $form['is_active']]);
      }
      $saved = true;
    } catch (Throwable $ex) {
      if ($stored && !$saved) content_image_delete_if_unused($stored);
      error_log('save banner: ' . $ex->getMessage());
      $errors[] = 'Không lưu được banner. Vui lòng kiểm tra dữ liệu và thử lại.';
    }
    if (!$errors) {
      if ($stored && $banner && $banner['image'] !== $stored) content_image_delete_if_unused($banner['image']);
      flash('ok', $banner ? 'Đã cập nhật banner.' : 'Đã thêm banner.');
      admin_area_redirect('admin/banners.php');
    }
  }
}

$banners = db_all('SELECT * FROM banners ORDER BY sort_order, id');
include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn"><section class="wn-container">
  <?php admin_tabs('banners'); ?>
  <div class="wn-panel wn-formbox">
    <h2><?= $banner ? 'Sửa banner' : 'Thêm banner' ?></h2>
    <?php foreach ($errors as $error): ?><div class="wn-error"><?= e($error) ?></div><?php endforeach; ?>
    <form method="post" class="wn-form" enctype="multipart/form-data">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <div><label for="banner-title">Tiêu đề nội bộ</label><input id="banner-title" name="title" maxlength="150" value="<?= e($form['title']) ?>" required></div>
      <div><label for="banner-link">Liên kết khi bấm (tùy chọn)</label><input id="banner-link" name="link" maxlength="500" value="<?= e($form['link']) ?>" placeholder="products.php hoặc https://..."></div>
      <div class="wn-span2">
        <label for="banner-image">Ảnh banner</label>
        <?php if ($form['image']): ?><p><img class="wn-thumb" src="<?= e(img_url($form['image'])) ?>" alt="Ảnh banner hiện tại"></p><?php endif; ?>
        <input id="banner-image" type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif"<?= $banner ? '' : ' required' ?>>
        <small class="wn-hint">JPG, PNG, WEBP hoặc GIF; tối đa 5 MB. Chỉ 3 banner đang bật có thứ tự đầu tiên hiển thị ở trang chủ.</small>
      </div>
      <div><label for="banner-order">Thứ tự hiển thị</label><input id="banner-order" type="number" name="sort_order" min="0" max="99999" value="<?= e($form['sort_order']) ?>" required></div>
      <div class="wn-check"><input id="banner-active" type="checkbox" name="is_active" value="1"<?= (int)$form['is_active'] ? ' checked' : '' ?>><label for="banner-active">Đang hiển thị</label></div>
      <div class="wn-span2 wn-form-actions"><button class="wn-btn" type="submit"><?= $banner ? 'Lưu banner' : 'Thêm banner' ?></button><?php if ($banner): ?><a class="wn-btn-gray" href="<?= e(admin_area_url('admin/banners.php')) ?>">Hủy</a><?php endif; ?></div>
    </form>
  </div>
  <div class="wn-tablebox mt"><table class="wn-table">
    <thead><tr><th>Ảnh</th><th>Tiêu đề</th><th>Liên kết</th><th>Thứ tự</th><th>Trạng thái</th><th>Hành động</th></tr></thead>
    <tbody>
      <?php foreach ($banners as $item): ?>
        <tr><td><img class="wn-thumb" src="<?= e(img_url($item['image'])) ?>" alt=""></td><td><?= e($item['title']) ?></td><td><?= e($item['link']) ?></td><td><?= (int)$item['sort_order'] ?></td><td><?= (int)$item['is_active'] ? 'Đang bật' : 'Đang tắt' ?></td>
          <td class="wn-actions">
            <a class="wn-icon-btn wn-icon-blue" href="<?= e(admin_area_url('admin/banners.php?id=' . (int)$item['id'])) ?>" title="Sửa" aria-label="Sửa banner"><?= icon('pencil') ?></a>
            <form method="post"<?= (int)$item['is_active'] ? ' data-confirm="Tắt banner này? Banner sẽ không còn hiển thị trên trang chủ."' : '' ?>><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><button class="wn-btn-gray" type="submit"><?= (int)$item['is_active'] ? 'Tắt' : 'Bật' ?></button></form>
            <form method="post" data-confirm="Xóa banner này?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><button class="wn-icon-btn wn-icon-red" type="submit" title="Xóa" aria-label="Xóa banner"><?= icon('trash') ?></button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$banners): ?><tr><td colspan="6" class="wn-empty-cell">Chưa có banner. Trang chủ đang dùng ảnh mặc định.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section></div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
