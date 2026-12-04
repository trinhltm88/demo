<?php
require 'includes/bootstrap.php';

// Mọi thao tác thay đổi giỏ hàng đều qua POST + CSRF (bootstrap đã kiểm tra token)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = post_str('action', 20);
  $pid = post_int('product_id');

  switch ($action) {
    case 'add':
      [$ok, $msg] = cart_add($pid, max(1, post_int('quantity', 1)));
      flash($ok ? 'ok' : 'err', $msg);
      redirect(safe_path(post_str('back', 200), 'cart.php'));
    case 'update':
      [$ok, $msg] = cart_set($pid, post_int('quantity', 1));
      flash($ok ? 'ok' : 'err', $msg);
      break;
    case 'remove':
      cart_remove($pid);
      flash('ok', 'Đã xóa sản phẩm khỏi giỏ hàng');
      break;
    case 'clear':
      cart_clear();
      flash('ok', 'Đã xóa toàn bộ giỏ hàng');
      break;
  }
  redirect('cart.php');
}

$tieuDe = 'Giỏ hàng';
$cart = cart_items();
$tong = cart_total($cart);
$khach = current_user() === null;
include 'includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <h1 class="wn-title">Giỏ Hàng</h1>

  <?php if (empty($cart)): ?>
    <div class="wn-panel wn-cart-empty">
      <p>Giỏ hàng của bạn đang trống</p>
      <a class="wn-btn" href="<?= e(url('products.php')) ?>">Tiếp tục mua sắm</a>
    </div>
  <?php else: ?>
    <?php if ($khach): ?>
      <div class="wn-notice">Bạn chưa đăng nhập. Giỏ hàng được lưu tạm trên trình duyệt này; hãy đăng nhập để đặt hàng, sản phẩm trong giỏ sẽ được giữ lại.</div>
    <?php endif; ?>

    <div class="wn-cart">
      <div class="wn-cart-items">
        <?php foreach ($cart as $item):
          $sl = (int)$item['quantity']; $ton = (int)$item['stock']; ?>
          <div class="wn-item">
            <a href="<?= e(url('product.php?id=' . (int)$item['product_id'])) ?>">
              <img src="<?= e(img_url($item['image'])) ?>" alt="<?= e($item['name']) ?>" data-fallback="<?= e(url('images/placeholder.svg')) ?>">
            </a>
            <div class="wn-item-info">
              <h3><a href="<?= e(url('product.php?id=' . (int)$item['product_id'])) ?>"><?= e($item['name']) ?></a></h3>
              <p class="wn-item-price"><?= tien($item['price']) ?></p>
            </div>
            <div class="wn-item-actions">
              <form method="post" class="wn-stepper wn-stepper-sm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="product_id" value="<?= (int)$item['product_id'] ?>">
                <button type="submit" name="quantity" value="<?= max(1, $sl - 1) ?>" aria-label="Giảm"<?= $sl <= 1 ? ' disabled' : '' ?>>-</button>
                <span><?= $sl ?></span>
                <button type="submit" name="quantity" value="<?= $sl + 1 ?>" aria-label="Tăng"<?= $sl >= $ton ? ' disabled' : '' ?>>+</button>
              </form>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="product_id" value="<?= (int)$item['product_id'] ?>">
                <button type="submit" class="wn-remove">Xóa</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <aside class="wn-panel wn-summary">
        <h2>Tóm tắt đơn hàng</h2>
        <div class="wn-row"><span class="wn-muted">Tạm tính:</span><b><?= tien($tong) ?></b></div>
        <div class="wn-row"><span class="wn-muted">Phí vận chuyển:</span><span class="wn-muted">Tính ở bước thanh toán</span></div>
        <div class="wn-row wn-total"><span>Tổng tiền hàng:</span><span><?= tien($tong) ?></span></div>
        <a class="wn-btn wn-btn-block" href="<?= e(url('checkout.php')) ?>"><?= $khach ? 'Đăng nhập để đặt hàng' : 'Tiến hành đặt hàng' ?></a>
        <form method="post" data-confirm="Xóa toàn bộ giỏ hàng?" class="wn-clear">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="clear">
          <button type="submit" class="wn-remove">Xóa toàn bộ giỏ hàng</button>
        </form>
      </aside>
    </div>
  <?php endif; ?>
</section>
</div>
<?php include 'includes/footer.php'; ?>
