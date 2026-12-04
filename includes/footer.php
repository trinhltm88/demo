<?php $footerSettings = storefront_settings(); ?>
<footer>
  <div class="footer-cols">
    <div>
      <h4 class="footer-brand-logo"><a class="logo" href="<?= e(url('index.php')) ?>" aria-label="<?= e($footerSettings['footer_brand_title']) ?> - Trang chủ"><span class="logo-mark"><img src="<?= e(url('images/logo-felix.png')) ?>" alt=""></span><span class="logo-text"><?= e($footerSettings['footer_brand_title']) ?></span></a></h4>
      <p><?= e($footerSettings['footer_description']) ?></p>
    </div>
    <div>
      <h4><?= e($footerSettings['footer_links_title']) ?></h4>
      <p><a href="<?= e(url('index.php')) ?>"><?= e($footerSettings['footer_home_label']) ?></a></p>
      <p><a href="<?= e(url('products.php')) ?>"><?= e($footerSettings['footer_products_label']) ?></a></p>
      <p><a href="<?= e(url('blog.php')) ?>"><?= e($footerSettings['footer_blog_label']) ?></a></p>
      <p><a href="<?= e(url('contact.php')) ?>"><?= e($footerSettings['footer_contact_label']) ?></a></p>
    </div>
    <div>
      <h4><?= e($footerSettings['footer_support_title']) ?></h4>
      <p><?= e($footerSettings['footer_warranty']) ?></p>
      <p><?= e($footerSettings['footer_shipping']) ?></p>
      <p><?= e($footerSettings['footer_payment']) ?></p>
    </div>
  </div>
</footer>
<?php
// Thanh "Cần thanh toán phần còn lại" cho khách có đơn đặt cọc (giống thanh chờ xác nhận chuyển khoản bên quản trị)
$uBal = function_exists('current_user') ? current_user() : null;
// Mọi tài khoản đã đăng nhập (kể cả quản trị viên / nhân viên khi tự mua hàng) đều thấy thanh này ở giao diện khách hàng;
// riêng trong khu vực admin / employee thì không hiện (ở đó đã có thanh thông báo của quản trị).
$trongKhuQuanTri = (bool)preg_match('#/(admin|employee)/#', str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '')));
if ($uBal && !$trongKhuQuanTri):
  try {
    $coCoc = db_one("SELECT COUNT(*) AS n FROM orders WHERE user_id = ? AND deposit_amount IS NOT NULL AND status <> 'cancelled'", [(int)$uBal['id']]);
    $duNo = ((int)($coCoc['n'] ?? 0) > 0) ? payment_balance_due_orders((int)$uBal['id']) : null;
  } catch (Throwable $ex) { $duNo = null; }
  if ($duNo !== null): ?>
<div class="wn-bank-alerts wn-bank-alerts-bottom" data-balance-alerts data-endpoint="<?= e(url('balance-pending.php')) ?>">
  <div class="wn-bank-list" id="balance-list" data-bank-list hidden>
    <?php foreach ($duNo as $d): ?>
      <a class="wn-bank-item" href="<?= e(url('pay-balance.php?order=' . rawurlencode($d['order_code']))) ?>" data-id="<?= (int)$d['id'] ?>">
        <b>Đơn <?= e($d['order_code']) ?></b> · <?= e(tien($d['balance_amount'])) ?><br>
        <small>Đã giao · bấm để thanh toán</small></a>
    <?php endforeach; ?>
  </div>
  <div class="wn-bank-toast" data-bank-toast role="status" aria-live="polite" hidden></div>
  <button type="button" class="wn-bank-bar" aria-expanded="false" aria-controls="balance-list"<?= $duNo ? '' : ' hidden' ?> title="Cần thanh toán phần còn lại"><span>Thanh toán phần còn lại</span><b class="wn-bank-count" data-bank-count><?= count($duNo) ?></b></button>
</div>
<?php endif; endif; ?>
</body>
</html>
