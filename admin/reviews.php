<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
require_perm('reviews.manage');
$tieuDe = 'Quản trị – Phản hồi đánh giá';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = post_str('action', 20);
  $id = post_int('id');
  $review = db_one('SELECT id FROM product_reviews WHERE id = ?', [$id]);

  if (!$review) {
    flash('err', 'Không tìm thấy đánh giá.');
  } elseif ($action === 'reply') {
    $reply = trim(post_str('reply', 1000));
    if (mb_strlen($reply) < 3) {
      flash('err', 'Nội dung phản hồi phải có ít nhất 3 ký tự.');
    } else {
      db_run(
        "UPDATE product_reviews SET reply = ?, replied_by = ?, status = 'replied', updated_at = NOW() WHERE id = ?",
        [$reply, (int)$admin['id'], $id]
      );
      flash('ok', 'Đã gửi phản hồi đánh giá.');
    }
  } elseif ($action === 'hide') {
    db_run("UPDATE product_reviews SET status = 'hidden', updated_at = NOW() WHERE id = ?", [$id]);
    flash('ok', 'Đã ẩn đánh giá khỏi trang sản phẩm.');
  } elseif ($action === 'show') {
    db_run("UPDATE product_reviews SET status = CASE WHEN reply IS NULL THEN 'pending' ELSE 'replied' END, updated_at = NOW() WHERE id = ?", [$id]);
    flash('ok', 'Đã hiện lại đánh giá.');
  }
  admin_area_redirect('admin/reviews.php');
}

$status = isset($_GET['status']) && in_array($_GET['status'], ['pending', 'replied', 'hidden'], true) ? $_GET['status'] : '';
$where = $status !== '' ? 'WHERE r.status = ?' : '';
$params = $status !== '' ? [$status] : [];
$reviews = db_all(
  "SELECT r.*, p.name AS product_name, p.image, u.full_name, u.username,
          o.order_code
   FROM product_reviews r
   LEFT JOIN products p ON p.id = r.product_id
   LEFT JOIN users u ON u.id = r.user_id
   LEFT JOIN orders o ON o.id = r.order_id
   $where
   ORDER BY r.created_at DESC LIMIT 200",
  $params
);

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('reviews'); ?>

  <div class="wn-heading">
    <div><h2>Phản hồi đánh giá</h2><p class="wn-muted">Theo dõi đánh giá sản phẩm và phản hồi khách hàng.</p></div>
  </div>

  <form method="get" class="wn-toolbar">
    <select name="status" aria-label="Lọc trạng thái đánh giá">
      <option value="">Tất cả đánh giá</option>
      <option value="pending"<?= $status === 'pending' ? ' selected' : '' ?>>Chờ phản hồi</option>
      <option value="replied"<?= $status === 'replied' ? ' selected' : '' ?>>Đã phản hồi</option>
      <option value="hidden"<?= $status === 'hidden' ? ' selected' : '' ?>>Đã ẩn</option>
    </select>
    <button class="wn-btn" type="submit">Lọc</button>
  </form>

  <div class="wn-tablebox">
    <table class="wn-table review-admin-table">
      <thead><tr><th>Sản phẩm</th><th>Khách hàng</th><th>Đánh giá</th><th>Phản hồi</th><th>Thao tác</th></tr></thead>
      <tbody>
        <?php foreach ($reviews as $review): ?>
          <tr>
            <td><div class="wn-prodcell"><img class="wn-thumb wn-thumb-sm" src="<?= e(img_url($review['image'])) ?>" alt="" data-fallback="<?= e(url('images/placeholder.svg')) ?>"><span><b><?= e($review['product_name'] ?: 'Sản phẩm đã xóa') ?></b><small class="wn-customer-sub">Đơn <?= e($review['order_code']) ?></small></span></div></td>
            <td><?= e($review['full_name'] ?: $review['username']) ?><small class="wn-customer-sub"><?= e(ngay_gio($review['created_at'])) ?></small></td>
            <td><div class="review-stars"><?= str_repeat('★', (int)$review['rating']) ?><?= str_repeat('☆', 5 - (int)$review['rating']) ?></div><p><?= e($review['comment']) ?></p></td>
            <td>
              <?php if (!empty($review['reply'])): ?><p><?= e($review['reply']) ?></p>
              <?php else: ?>
                <form method="post" class="review-admin-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="reply">
                  <input type="hidden" name="id" value="<?= (int)$review['id'] ?>">
                  <textarea name="reply" minlength="3" maxlength="1000" rows="3" required placeholder="Nhập phản hồi..."></textarea>
                  <button class="wn-btn" type="submit">Gửi phản hồi</button>
                </form>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($review['status'] === 'hidden'): ?>
                <form method="post"><input type="hidden" name="action" value="show"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$review['id'] ?>"><button class="wn-btn-gray" type="submit">Hiện lại</button></form>
              <?php else: ?>
                <form method="post" data-confirm="Ẩn đánh giá này khỏi trang sản phẩm?"><input type="hidden" name="action" value="hide"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$review['id'] ?>"><button class="wn-icon-btn wn-icon-red" type="submit" title="Ẩn đánh giá" aria-label="Ẩn đánh giá">×</button></form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$reviews): ?><tr><td colspan="5" class="wn-empty-cell">Chưa có đánh giá nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
