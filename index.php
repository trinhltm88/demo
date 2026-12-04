<?php
require 'includes/bootstrap.php';
$tieuDe = 'Trang chủ';

$danhMuc = db_all(
  'SELECT c.id, c.name, c.description, COUNT(p.id) AS so_sp
   FROM categories c LEFT JOIN products p ON p.category_id = c.id AND p.is_active = 1
   GROUP BY c.id, c.name, c.description ORDER BY c.name'
);
$noiBat = db_all(
  'SELECT p.*, c.name AS category_name
   FROM products p LEFT JOIN categories c ON p.category_id = c.id
   WHERE p.is_featured = 1 AND p.is_active = 1
  ORDER BY p.id LIMIT 6'
);
$heroBanners = db_all('SELECT title, image, link FROM banners WHERE is_active = 1 ORDER BY sort_order, id LIMIT 3');
$defaultHeroBanners = [
  ['title' => 'FELIX', 'image' => 'images/hero-banner.png', 'link' => ''],
  ['title' => 'FELIX', 'image' => 'images/hero-banner-2.png', 'link' => ''],
  ['title' => 'FELIX', 'image' => 'images/hero-banner-3.png', 'link' => ''],
];
foreach ($defaultHeroBanners as $defaultBanner) {
  if (count($heroBanners) >= 3) break;
  $exists = false;
  foreach ($heroBanners as $banner) {
    if (($banner['image'] ?? '') === $defaultBanner['image']) {
      $exists = true;
      break;
    }
  }
  if (!$exists) $heroBanners[] = $defaultBanner;
}
$back = 'index.php';

include 'includes/header.php';
?>
<section class="hero">
  <div class="hero-slides">
    <?php foreach ($heroBanners as $i => $banner):
      $bannerUrl = trim((string)$banner['link']);
      $href = $bannerUrl === '' ? '' : (preg_match('#^https?://#i', $bannerUrl) ? $bannerUrl : url($bannerUrl));
    ?>
      <div class="hero-banner-slide<?= $i === 0 ? ' is-active' : '' ?>" data-hero-banner aria-hidden="<?= $i === 0 ? 'false' : 'true' ?>">
        <?php if ($href !== ''): ?><a class="hero-banner-link" href="<?= e($href) ?>" tabindex="<?= $i === 0 ? '0' : '-1' ?>"<?= preg_match('#^https?://#i', $bannerUrl) ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?php endif; ?>
        <img class="hero-slide" src="<?= e(img_url($banner['image'])) ?>" alt="<?= e($banner['title']) ?>" data-fallback="<?= e(url('images/placeholder.svg')) ?>">
        <?php if ($href !== ''): ?></a><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="hero-text">
    <p>Past &amp; Present</p>
    <h1>Ngôi Nhà Sưu Tầm</h1>
    <a class="btn" href="<?= e(url('products.php')) ?>">Mua sắm ngay</a>
  </div>
</section>
<section class="container center">
  <h2>Một Kho Lưu Trữ Sống Động</h2>
  <p>Sự hòa quyện giữa cũ và mới, chất liệu cao cấp và sự tinh xảo thủ công bền theo thời gian.</p>
</section>

<section class="container">
  <h2 class="center">Danh mục</h2>
  <div class="cat-grid home-horizontal-row home-category-row" tabindex="0" role="region" aria-label="Danh mục sản phẩm">
    <?php foreach ($danhMuc as $c): ?>
      <a class="cat" href="<?= e(url('products.php?category=' . (int)$c['id'])) ?>">
        <h3><?= e($c['name']) ?></h3>
        <small><?= (int)$c['so_sp'] ?> sản phẩm</small>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<section class="container">
  <h2 class="center">Sản phẩm nổi bật</h2>
  <div class="grid featured-grid home-horizontal-row home-featured-row" tabindex="0" role="region" aria-label="Sản phẩm nổi bật">
    <?php foreach ($noiBat as $p) include 'includes/product-card.php'; ?>
  </div>
  <p class="center mt"><a class="btn" href="<?= e(url('products.php')) ?>">Xem tất cả sản phẩm</a></p>
</section>

<section class="container trust">
  <div><h3>Giao hàng miễn phí</h3><small>Cho đơn từ 5 triệu đồng</small></div>
  <div><h3>Bảo hành 2 năm</h3><small>Cam kết cho mọi sản phẩm</small></div>
  <div><h3>Thanh toán an toàn</h3><small>COD hoặc chuyển khoản</small></div>
  <div><h3>Tư vấn tận tâm</h3><small>Hỗ trợ chọn nội thất phù hợp</small></div>
</section>

<section class="quote">
  <p>"Chúng tôi nhìn về quá khứ để tìm thấy tương lai."</p>
</section>
<?php include 'includes/footer.php'; ?>
