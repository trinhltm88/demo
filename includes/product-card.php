<?php /* Thẻ sản phẩm dùng chung – cần biến $p (và $back: trang quay về sau khi thêm giỏ) */ ?>
<div class="card" data-product-id="<?= (int)$p['id'] ?>">
  <div class="card-media">
    <a href="<?= e(url('product.php?id=' . (int)$p['id'])) ?>" class="card-link">
      <img src="<?= e(img_url($p['image'])) ?>" alt="<?= e($p['name']) ?>" loading="lazy"
           data-fallback="<?= e(url('images/placeholder.svg')) ?>">
    </a>
    <button type="button" class="favorite-toggle" data-favorite-toggle="<?= (int)$p['id'] ?>"
            aria-label="Thêm <?= e($p['name']) ?> vào yêu thích" aria-pressed="false" title="Thêm vào yêu thích">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8l1.1 1.1L12 21l7.8-7.5 1.1-1.1a5.5 5.5 0 0 0-.1-7.8z"/></svg>
    </button>
  </div>
  <a href="<?= e(url('product.php?id=' . (int)$p['id'])) ?>" class="card-link">
    <div class="card-body">
      <?php if (!empty($p['category_name'])): ?><small><?= e($p['category_name']) ?></small><?php endif; ?>
      <h3><?= e($p['name']) ?></h3>
    </div>
  </a>
  <div class="card-foot">
    <p class="price"><?= tien($p['price']) ?></p>
    <?php if ((int)$p['stock'] > 0): ?>
      <form method="post" action="<?= e(url('cart.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
        <input type="hidden" name="back" value="<?= e($back ?? 'products.php') ?>">
        <button type="submit" class="btn-small">Thêm vào giỏ</button>
      </form>
    <?php else: ?>
      <span class="sold-out">Hết hàng</span>
    <?php endif; ?>
  </div>
</div>
