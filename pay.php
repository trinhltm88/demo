<?php
require 'includes/bootstrap.php';
$user = require_login('orders.php');
$tieuDe = 'Thanh toán đơn hàng';
payment_expire_stale();

$ma = isset($_GET['order']) && is_string($_GET['order']) ? $_GET['order'] : '';
$o = db_one("SELECT * FROM orders WHERE order_code = ? AND user_id = ? AND payment_method IN ('card', 'bank', 'store')", [$ma, $user['id']]);
if (!$o) { flash('err', 'Không tìm thấy đơn hàng cần thanh toán.'); redirect('orders.php'); }
$pay = payment_get((int)$o['id']);
if (!$pay) { flash('err', 'Đơn hàng này không có giao dịch cần thanh toán.'); redirect('orders.php'); }
$soTien = (float)$pay['amount'];
$laCoc = $o['deposit_amount'] !== null;
$nhanCoc = $laCoc ? 'Tiền đặt cọc ' . (int)DEPOSIT_PERCENT . '%' : 'Số tiền';

if ($pay['status'] === 'paid') { flash('ok', 'Đơn ' . $o['order_code'] . ' đã được thanh toán.'); redirect('orders.php'); }
if ($o['status'] !== 'pending') { flash('err', 'Đơn hàng không còn ở trạng thái chờ thanh toán.'); redirect('orders.php'); }

if ($o['payment_method'] === 'store') {
  include 'includes/header.php';
  ?>
<section class="container narrow">
  <h2 class="center">Đặt cọc tại cửa hàng</h2>
  <p class="flash info">Vui lòng đến cửa hàng, báo <b>mã đơn <?= e($o['order_code']) ?></b> và đặt cọc <b><?= tien($soTien) ?></b>. Sau khi nhận cọc, cửa hàng sẽ xác nhận và chuẩn bị hàng cho bạn.</p>
  <div class="panel">
    <table class="pay-cards">
      <tr><td>Tổng tiền đơn</td><td><b><?= tien($o['total_amount']) ?></b></td></tr>
      <tr><td><?= e($nhanCoc) ?></td><td><b><?= tien($soTien) ?></b></td></tr>
      <tr><td>Còn lại sau khi nhận hàng</td><td><b><?= tien($o['balance_amount']) ?></b></td></tr>
    </table>
    <p class="muted"><small>Đơn <?= e($o['order_code']) ?> sẽ tự hủy nếu chưa nhận được tiền cọc sau <?= e(payment_time_left($o, 'store')) ?> nữa.</small></p>
    <p>Trạng thái đặt cọc: <b><?= e(payment_status_label($pay['status'])) ?></b></p>
  </div>
  <p class="center mt"><a class="btn" href="<?= e(url('orders.php')) ?>">Xem đơn hàng của tôi</a></p>
</section>
<?php include 'includes/footer.php'; exit; }

if ($o['payment_method'] === 'bank') {
  $bank = payment_bank_info();
  include 'includes/header.php';
  ?>
<section class="container narrow">
  <h2 class="center">Thanh toán bằng chuyển khoản</h2>
  <p class="flash info">Vui lòng chuyển khoản <b>đúng số tiền</b> và <b>đúng nội dung</b> để cửa hàng đối chiếu nhanh. Sau khi nhận được tiền, cửa hàng sẽ xác nhận và xử lý đơn.</p>
  <div class="panel">
    <table class="pay-cards">
      <tr><td>Ngân hàng</td><td><b><?= e($bank['bank_name']) ?></b><?php if ($bank['branch'] !== ''): ?> – <?= e($bank['branch']) ?><?php endif; ?></td></tr>
      <tr><td>Số tài khoản</td><td><b><?= e($bank['account_no']) ?></b></td></tr>
      <tr><td>Chủ tài khoản</td><td><b><?= e($bank['account_name']) ?></b></td></tr>
      <tr><td><?= e($nhanCoc) ?></td><td><b><?= tien($soTien) ?></b></td></tr>
      <tr><td>Nội dung chuyển khoản</td><td><b><?= e($o['order_code']) ?></b></td></tr>
    </table>
    <p class="muted"><small>Đơn <?= e($o['order_code']) ?> sẽ tự hủy nếu chưa nhận được tiền sau <?= e(payment_time_left($o, 'bank')) ?> nữa.</small></p>
    <p>Trạng thái thanh toán: <b><?= e(payment_status_label($pay['status'])) ?></b></p>
  </div>
  <p class="center mt"><a class="btn" href="<?= e(url('orders.php')) ?>">Xem đơn hàng của tôi</a></p>
</section>
<?php include 'includes/footer.php'; exit; }

$loi = '';
$khoa = 'deposit:' . (int)$o['id'];       // khóa OTP trong session cho khoản thanh toán thẻ này
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $str = function ($k) { return isset($_POST[$k]) && is_string($_POST[$k]) ? $_POST[$k] : ''; };
  $hd = $str('action');
  if ($hd === 'otp') {                      // Bước 2: nhập OTP rồi mới ghi thanh toán
    [$okOtp, $msgOtp, $infoThe] = payment_otp_check($khoa, $str('otp'));
    if ($okOtp) {
      [$ok, $msg] = payment_pay_finalize((int)$o['id'], (int)$user['id'], $infoThe);
      if ($ok) {
        flash('ok', ($o['deposit_amount'] !== null ? 'Đã đặt cọc thành công đơn ' : 'Thanh toán thành công đơn ') . $o['order_code'] . '. Cảm ơn bạn!');
        redirect('orders.php');
      }
      $loi = $msg;
    } else { $loi = $msgOtp; }
  } elseif ($hd === 'cancel_otp') {
    unset($_SESSION['pay_otp'][$khoa]);
  } else {                                  // Bước 1: kiểm tra thẻ + mã bưu chính, đúng thì gửi OTP
    $infoThe = null;
    [$ok, $msg] = payment_pay((int)$o['id'], (int)$user['id'], $str('card_number'), $str('exp_month'), $str('exp_year'), $str('cvv'), $str('card_name'), $str('postal_code'), true, $infoThe);
    if ($ok) payment_otp_begin($khoa, $o['total_amount'], $infoThe);
    else $loi = $msg;
  }
  $pay = payment_get((int)$o['id']);   // cập nhật số lần thử
}
$otpLen = payment_otp_pending($khoa);
$conHan = max(0, PAYMENT_TTL_MIN - (int)floor((time() - strtotime($o['created_at'])) / 60));
include 'includes/header.php';
?>
<section class="container narrow">
  <h2 class="center">Thanh toán bằng thẻ</h2>
  <p class="flash info">Đây là <b>cổng thanh toán thử nghiệm</b>: không trừ tiền thật, chỉ chấp nhận thẻ thử bên dưới.</p>
  <?php if ($loi): ?><p class="flash err"><?= e($loi) ?></p><?php endif; ?>

  <?php if ($otpLen > 0): $dau = str_repeat('*', $otpLen); ?>
  <form method="post" class="panel" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="otp">
    <h3>Xác thực OTP</h3>
    <p>Nhập <b>mã OTP <?= (int)$otpLen ?> chữ số</b> lấy từ <b>ứng dụng ngân hàng</b> của bạn.</p>
    <p class="muted"><small>Cổng thử nghiệm: nhập <?= (int)$otpLen ?> chữ số bất kỳ.</small></p>
    <label for="otp">Mã OTP</label>
    <input id="otp" type="text" name="otp" inputmode="numeric" maxlength="<?= (int)$otpLen ?>" pattern="\d{<?= (int)$otpLen ?>}" placeholder="<?= e($dau) ?>" autocomplete="one-time-code" required>
    <button class="btn mt" type="submit">Xác nhận thanh toán <?= tien($soTien) ?></button>
  </form>
  <form method="post" class="center mt">
    <?= csrf_field() ?>
        <button class="btn-small" type="submit" name="action" value="cancel_otp">Nhập lại thông tin thẻ</button>
  </form>
  <?php else: ?>
  <form method="post" class="panel" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="card">
    <p>Đơn hàng <b><?= e($o['order_code']) ?></b> · <?= e($nhanCoc) ?>: <b><?= tien($soTien) ?></b><br>
      <small class="muted">Đơn sẽ tự hủy nếu chưa thanh toán sau khoảng <?= (int)$conHan ?> phút nữa.</small></p>
    <label for="cn">Số thẻ</label>
    <input id="cn" type="text" name="card_number" inputmode="numeric" maxlength="23" placeholder="4242 4242 4242 4242" autocomplete="cc-number" data-card-format required>
    <label for="cm">Tên chủ thẻ</label>
    <input id="cm" type="text" name="card_name" maxlength="60" autocomplete="cc-name" required>
    <label for="pc">Mã bưu chính</label>
    <input id="pc" type="text" name="postal_code" inputmode="numeric" maxlength="6" pattern="\d{5,6}" placeholder="Ví dụ: 700000" autocomplete="postal-code" required>
    <div class="pay-row">
      <div><label for="em">Tháng hết hạn</label>
        <select id="em" name="exp_month" required>
          <?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>"><?= sprintf('%02d', $m) ?></option><?php endfor; ?>
        </select></div>
      <div><label for="ey">Năm hết hạn</label>
        <select id="ey" name="exp_year" required>
          <?php for ($y = (int)date('Y'); $y <= (int)date('Y') + 10; $y++): ?><option value="<?= $y ?>"><?= $y ?></option><?php endfor; ?>
        </select></div>
      <div><label for="cv">CVV</label>
        <input id="cv" type="password" name="cvv" inputmode="numeric" maxlength="4" autocomplete="cc-csc" required></div>
    </div>
    <button class="btn mt" type="submit"><?= $laCoc ? 'Đặt cọc' : 'Thanh toán' ?> <?= tien($soTien) ?></button>
  </form>
  <?php endif; ?>

  <div class="panel panel-gap">
    <h3>Thẻ thử nghiệm</h3>
    <p class="muted"><small>Ngày hết hạn: bất kỳ trong tương lai · CVV: 3 số bất kỳ</small></p>
    <table class="pay-cards">
      <tr><td>4242 4242 4242 4242</td><td>Visa</td><td>Thành công</td></tr>
      <tr><td>5555 5555 5555 4444</td><td>Mastercard</td><td>Thành công</td></tr>
      <tr><td>4000 0000 0000 0002</td><td>Visa</td><td>Bị từ chối</td></tr>
      <tr><td>4000 0000 0000 9995</td><td>Visa</td><td>Không đủ số dư</td></tr>
    </table>
  </div>
  <p class="center mt"><a href="<?= e(url('orders.php')) ?>">Thanh toán sau (xem đơn hàng)</a></p>
</section>
<?php include 'includes/footer.php'; ?>
