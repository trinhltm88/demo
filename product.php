<?php
require 'includes/bootstrap.php';

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
$p = $id ? timSanPham($id) : null;
if (!$p || !(int)$p['is_active']) {
  abort_page(404, 'Không tìm thấy sản phẩm', 'Sản phẩm không tồn tại hoặc đã ngừng kinh doanh.');
}
$tieuDe = $p['name'];
$conHang = (int)$p['stock'] > 0;
$anh = product_gallery_paths($p);   // tất cả ảnh của sản phẩm (ảnh đại diện đứng đầu)

$lienQuan = db_all(
  'SELECT p.*, c.name AS category_name FROM products p
   LEFT JOIN categories c ON p.category_id = c.id
   WHERE p.category_id <=> ? AND p.id <> ? AND p.is_active = 1 ORDER BY p.is_featured DESC, p.id LIMIT 4',
  [$p['category_id'], $p['id']]
);
$reviewStats = db_one(
  "SELECT COUNT(*) AS total, COALESCE(AVG(rating), 0) AS average
   FROM product_reviews WHERE product_id = ? AND status <> 'hidden'",
  [$p['id']]
);
$reviews = db_all(
  "SELECT r.*, u.full_name, u.username
   FROM product_reviews r LEFT JOIN users u ON u.id = r.user_id
   WHERE r.product_id = ? AND r.status <> 'hidden'
   ORDER BY r.created_at DESC LIMIT 20",
  [$p['id']]
);
$back = 'product.php?id=' . (int)$p['id'];

include 'includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <a class="wn-back" href="<?= e(url($p['category_id'] ? 'products.php?category=' . (int)$p['category_id'] : 'products.php')) ?>">
    ← <?= $p['category_name'] ? 'Quay lại danh mục ' . e($p['category_name']) : 'Quay lại danh sách sản phẩm' ?>
  </a>

  <div class="wn-panel wn-detail">
    <div class="wn-gallery" data-gallery>
      <img class="wn-detail-img" data-gallery-main src="<?= e(img_url($anh[0] ?? '')) ?>" alt="<?= e($p['name']) ?>" data-fallback="<?= e(url('images/placeholder.svg')) ?>">
      <?php if (count($anh) > 1): ?>
        <div class="wn-gthumbs">
          <?php foreach ($anh as $i => $path): ?>
            <button type="button" class="wn-gthumb<?= $i === 0 ? ' is-active' : '' ?>" data-gallery-thumb="<?= e(img_url($path)) ?>" aria-label="Xem ảnh <?= $i + 1 ?> / <?= count($anh) ?>">
              <img src="<?= e(img_url($path)) ?>" alt="" loading="lazy" data-fallback="<?= e(url('images/placeholder.svg')) ?>">
            </button>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <div>
      <span class="wn-cat-label"><?= e($p['category_name']) ?></span>
      <h1 class="wn-detail-title"><?= e($p['name']) ?></h1>
      <p class="wn-detail-price"><?= tien($p['price']) ?></p>
      <p class="wn-desc"><?= e($p['description']) ?></p>

      <div class="wn-specs">
        <?php if ($p['material']): ?><div><span>Chất liệu:</span><span><?= e($p['material']) ?></span></div><?php endif; ?>
        <?php if ($p['dimensions']): ?><div><span>Kích thước:</span><span><?= e($p['dimensions']) ?></span></div><?php endif; ?>
        <div><span>Tồn kho:</span><span class="<?= $conHang ? 'wn-green' : 'wn-red' ?>"><?= $conHang ? (int)$p['stock'] . ' sản phẩm' : 'Hết hàng' ?></span></div>
      </div>

      <form method="post" action="<?= e(url('cart.php')) ?>" class="wn-add">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
        <input type="hidden" name="back" value="<?= e($back) ?>">
        <?php if ($conHang): ?>
          <div class="wn-stepper" data-stepper>
            <button type="button" data-step="-1" aria-label="Giảm">-</button>
            <input type="number" name="quantity" value="1" min="1" max="<?= (int)$p['stock'] ?>" aria-label="Số lượng">
            <button type="button" data-step="1" aria-label="Tăng">+</button>
          </div>
          <button class="wn-btn wn-btn-grow" type="submit">Thêm vào giỏ hàng</button>
        <?php else: ?>
          <button class="wn-btn wn-btn-grow" type="button" disabled>Hết hàng</button>
        <?php endif; ?>
      </form>

      <a class="wn-btn-outline" href="<?= e(url('cart.php')) ?>">Xem giỏ hàng</a>
    </div>
  </div>
</section>
</div>

<?php if ($lienQuan): ?>
<div class="wn"><section class="wn-container">
  <h2 class="wn-subtitle">Sản phẩm cùng danh mục</h2>
  <div class="wn-grid">
    <?php foreach ($lienQuan as $p) include 'includes/product-card.php'; ?>
  </div>
</section></div>
<?php endif; ?>
<?php if ((int)$reviewStats['total'] > 0): ?>
<div class="wn"><section class="wn-container">
  <h2 class="wn-subtitle">Đánh giá sản phẩm <small class="muted">(<?= number_format((float)$reviewStats['average'], 1, '.', '') ?>/5 · <?= (int)$reviewStats['total'] ?> đánh giá)</small></h2>
  <div class="product-reviews">
    <?php foreach ($reviews as $review): ?>
      <article class="product-review">
        <div><b><?= e($review['full_name'] ?: $review['username'] ?: 'Khách hàng') ?></b><span class="review-stars"><?= str_repeat('★', (int)$review['rating']) ?><?= str_repeat('☆', 5 - (int)$review['rating']) ?></span></div>
        <p><?= e($review['comment']) ?></p>
        <?php if (!empty($review['reply'])): ?><div class="review-reply"><b>Phản hồi cửa hàng:</b> <?= e($review['reply']) ?></div><?php endif; ?>
        <small class="muted"><?= e(ngay_gio($review['created_at'])) ?></small>
      </article>
    <?php endforeach; ?>
  </div>
</section></div>
<?php endif; ?>
<?php include 'includes/footer.php'; ?>
