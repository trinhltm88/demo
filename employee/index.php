<?php
require dirname(__DIR__) . '/admin/_guard.php';
require dirname(__DIR__) . '/admin/_tabs.php';
$tieuDe = 'Khu vực Employee';

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('employee_home'); ?>
  <div class="wn-panel wn-formbox">
    <h2>Chào <?= e($admin['full_name'] ?: $admin['username']) ?></h2>
    <p class="wn-muted">Chọn chức năng bạn cần quản lý.</p>
    <div class="wn-toolbar mt">
      <a class="wn-btn" href="<?= e(admin_area_url('admin/orders.php')) ?>">Quản lý đơn hàng</a>
      <a class="wn-btn" href="<?= e(admin_area_url('admin/products.php')) ?>">Quản lý sản phẩm</a>
      <a class="wn-btn" href="<?= e(admin_area_url('admin/categories.php')) ?>">Quản lý danh mục</a>
      <a class="wn-btn" href="<?= e(admin_area_url('admin/customers.php')) ?>">Quản lý khách hàng</a>
    </div>
  </div>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
