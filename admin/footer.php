<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
require_perm('content.manage');
$tieuDe = 'Quản trị – Footer';
$settings = storefront_settings();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $fields = [
    'footer_brand_title' => ['Tên thương hiệu', 100],
    'footer_description' => ['Mô tả thương hiệu', 500],
    'footer_links_title' => ['Tiêu đề cột liên kết', 100],
    'footer_home_label' => ['Tên liên kết Trang chủ', 100],
    'footer_products_label' => ['Tên liên kết Sản phẩm', 100],
    'footer_blog_label' => ['Tên liên kết Tin tức', 100],
    'footer_contact_label' => ['Tên liên kết Liên hệ', 100],
    'footer_support_title' => ['Tiêu đề cột hỗ trợ', 100],
    'footer_warranty' => ['Thông tin bảo hành', 200],
    'footer_shipping' => ['Thông tin giao hàng', 200],
    'footer_payment' => ['Thông tin thanh toán', 200],
  ];
  foreach ($fields as $key => [$label, $max]) {
    $settings[$key] = post_str($key, $max);
    if ($settings[$key] === '') $errors[] = $label . ' không được để trống.';
  }
  if (!$errors) {
    db_run(
      'UPDATE storefront_settings SET footer_brand_title = ?, footer_description = ?, footer_links_title = ?,
       footer_home_label = ?, footer_products_label = ?, footer_blog_label = ?, footer_contact_label = ?,
       footer_support_title = ?, footer_warranty = ?, footer_shipping = ?, footer_payment = ? WHERE id = 1',
      [
        $settings['footer_brand_title'], $settings['footer_description'], $settings['footer_links_title'],
        $settings['footer_home_label'], $settings['footer_products_label'], $settings['footer_blog_label'],
        $settings['footer_contact_label'], $settings['footer_support_title'], $settings['footer_warranty'],
        $settings['footer_shipping'], $settings['footer_payment'],
      ]
    );
    flash('ok', 'Đã cập nhật nội dung footer trên toàn bộ website.');
    admin_area_redirect('admin/footer.php');
  }
}

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn"><section class="wn-container">
  <?php admin_tabs('footer'); ?>
  <div class="wn-panel wn-formbox">
    <h2>Quản lý nội dung chân trang</h2>
    <p class="wn-muted">Nội dung này hiển thị ở footer trên các trang công khai của cửa hàng.</p>
    <?php foreach ($errors as $error): ?><div class="wn-error"><?= e($error) ?></div><?php endforeach; ?>
    <form method="post" class="wn-form">
      <?= csrf_field() ?>
      <div><label for="footer_brand_title">Tên thương hiệu</label><input id="footer_brand_title" name="footer_brand_title" maxlength="100" value="<?= e($settings['footer_brand_title']) ?>" required></div>
      <div class="wn-span2"><label for="footer_description">Mô tả thương hiệu</label><textarea id="footer_description" name="footer_description" rows="3" maxlength="500" required><?= e($settings['footer_description']) ?></textarea></div>
      <div><label for="footer_links_title">Tiêu đề cột liên kết</label><input id="footer_links_title" name="footer_links_title" maxlength="100" value="<?= e($settings['footer_links_title']) ?>" required></div>
      <div><label for="footer_support_title">Tiêu đề cột hỗ trợ</label><input id="footer_support_title" name="footer_support_title" maxlength="100" value="<?= e($settings['footer_support_title']) ?>" required></div>
      <div><label for="footer_home_label">Tên liên kết Trang chủ</label><input id="footer_home_label" name="footer_home_label" maxlength="100" value="<?= e($settings['footer_home_label']) ?>" required></div>
      <div><label for="footer_products_label">Tên liên kết Sản phẩm</label><input id="footer_products_label" name="footer_products_label" maxlength="100" value="<?= e($settings['footer_products_label']) ?>" required></div>
      <div><label for="footer_blog_label">Tên liên kết Tin tức</label><input id="footer_blog_label" name="footer_blog_label" maxlength="100" value="<?= e($settings['footer_blog_label']) ?>" required></div>
      <div><label for="footer_contact_label">Tên liên kết Liên hệ</label><input id="footer_contact_label" name="footer_contact_label" maxlength="100" value="<?= e($settings['footer_contact_label']) ?>" required></div>
      <div><label for="footer_warranty">Thông tin bảo hành</label><input id="footer_warranty" name="footer_warranty" maxlength="200" value="<?= e($settings['footer_warranty']) ?>" required></div>
      <div><label for="footer_shipping">Thông tin giao hàng</label><input id="footer_shipping" name="footer_shipping" maxlength="200" value="<?= e($settings['footer_shipping']) ?>" required></div>
      <div><label for="footer_payment">Thông tin thanh toán</label><input id="footer_payment" name="footer_payment" maxlength="200" value="<?= e($settings['footer_payment']) ?>" required></div>
      <div class="wn-span2 wn-form-actions"><button class="wn-btn" type="submit">Lưu footer</button></div>
    </form>
  </div>
</section></div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
