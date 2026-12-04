<?php
require 'includes/bootstrap.php';
$tieuDe = 'Sản phẩm yêu thích';
$products = db_all(
  'SELECT p.*, c.name AS category_name
   FROM products p LEFT JOIN categories c ON p.category_id = c.id
   WHERE p.is_active = 1
   ORDER BY c.name ASC, p.id ASC'
);
$back = 'favorites.php';

include 'includes/header.php';
?>
<div class="wn">
<section class="wn-container" data-favorites-page>
  <h1 class="wn-title">Sản phẩm yêu thích</h1>
  <?php if ($products): ?>
    <p class="wn-empty" data-favorites-empty hidden>Bạn chưa có sản phẩm yêu thích nào. Hãy nhấn biểu tượng trái tim trên sản phẩm để lưu lại nhé.</p>
    <div class="wn-grid">
      <?php foreach ($products as $p) include 'includes/product-card.php'; ?>
    </div>
  <?php else: ?>
    <div class="wn-empty">Hiện chưa có sản phẩm nào.</div>
  <?php endif; ?>
</section>
</div>
<?php include 'includes/footer.php'; ?>
