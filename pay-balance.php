<?php
require 'includes/bootstrap.php';
$user = require_login('orders.php');
$tieuDe = 'Thanh toán phần còn lại';

/*
 * Trả phần còn lại của đơn đặt cọc (xem GHI CHÚ ở đầu includes/payment.php).
 *  - Thẻ / chuyển khoản: chỉ sau khi đơn đã giao.
 *  - COD (tiền mặt khi nhận hàng): chọn được bất cứ lúc nào; nhân viên giao hàng thu tiền rồi bấm xác nhận ở trang quản trị.
 *  - Chuyển khoản: khách bấm "Tôi đã chuyển khoản" để báo, đơn hiện trên thanh thông báo của quản trị chờ xác nhận.
 */
$ma = isset($_GET['order']) && is_string($_GET['order']) ? $_GET['order'] : '';
$o = db_one('SELECT * FROM orders WHERE order_code = ? AND user_id = ? AND deposit_amount IS NOT NULL', [$ma, $user['id']]);
if (!$o) { flash('err', 'Không tìm thấy đơn hàng cần thanh toán.'); redirect('orders.php'); }
if ($o['balance_status'] === 'paid') { flash('ok', 'Phần còn lại của đơn ' . $o['order_code'] . ' đã được thanh toán.'); redirect('orders.php'); }
$pay = payment_get((int)$o['id']);
if ($o['status'] === 'cancelled' || !$pay || $pay['status'] !== 'paid') { flash('err', 'Đơn hàng chưa có phần còn lại cần thanh toán.'); redirect('orders.php'); }

$daGiao = $o['status'] === 'delivered';
$cach = isset($_GET['m']) && in_array($_GET['m'], ['card', 'bank', 'cod'], true) ? $_GET['m'] : ($daGiao ? 'card' : 'cod');
if (!$daGiao && $cach !== 'cod') $cach = 'cod';   // thẻ / chuyển khoản chỉ sau khi giao
$soTien = (float)$o['balance_amount'];
$loi = '';
$khoa = 'balance:' . (int)$o['id'];   // khóa OTP trong session cho phần còn lại của đơn này
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $hd = post_str('action', 20);
  if ($hd === 'bank_sent' || $hd === 'cod') {
    [$ok, $msg] = payment_balance_choose((int)$o['id'], (int)$user['id'], $hd === 'cod' ? 'cod' : 'bank');
    flash($ok ? 'ok' : 'err', $msg);
    redirect('orders.php');
  }
  $str = function ($k) { return isset($_POST[$k]) && is_string($_POST[$k]) ? $_POST[$k] : ''; };
  $hd2 = $str('action');
  $cach = 'card';
  if ($hd2 === 'otp') {                     // Bước 2: nhập OTP rồi mới ghi thanh toán
    [$okOtp, $msgOtp, $infoThe] = payment_otp_check($khoa, $str('otp'));
    if ($okOtp) {
      [$ok, $msg] = payment_balance_finalize((int)$o['id'], (int)$user['id'], $infoThe);
      if ($ok) {
        flash('ok', 'Đã thanh toán phần còn lại của đơn ' . $o['order_code'] . '. Cảm ơn bạn!');
        redirect('orders.php');
      }
      $loi = $msg;
    } else { $loi = $msgOtp; }
  } elseif ($hd2 === 'cancel_otp') {
    unset($_SESSION['pay_otp'][$khoa]);
  } else {                                  // Bước 1: kiểm tra thẻ + mã bưu chính, đúng thì gửi OTP
    $infoThe = null;
    [$ok, $msg] = payment_balance_pay_card((int)$o['id'], (int)$user['id'], $str('card_number'), $str('exp_month'), $str('exp_year'), $str('cvv'), $str('card_name'), $str('postal_code'), true, $infoThe);
    if ($ok) payment_otp_begin($khoa, $o['total_amount'], $infoThe);
    else $loi = $msg;
  }
}
$otpLen = payment_otp_pending($khoa);
if ($otpLen > 0) $cach = 'card';
$bank = payment_bank_info();
include 'includes/header.php';
?>
<section class="container narrow">
  <h2 class="center">Thanh toán phần còn lại</h2>
  <div class="panel">
    <table class="pay-cards">
      <tr><td>Đơn hàng</td><td><b><?= e($o['order_code']) ?></b></td></tr>
      <tr><td>Tổng tiền đơn</td><td><?= tien($o['total_amount']) ?></td></tr>
      <tr><td>Đã đặt cọc</td><td><?= tien($o['deposit_amount']) ?></td></tr>
      <tr><td>Cần thanh toán</td><td><b><?= tien($soTien) ?></b></td></tr>
    </table>
    <p>
      <a class="<?= $cach === 'cod' ? 'btn' : 'btn-small' ?>" href="<?= e(url('pay-balance.php?order=' . rawurlencode($o['order_code']) . '&m=cod')) ?>">COD</a>
      <?php if ($daGiao): ?>
        <a class="<?= $cach === 'card' ? 'btn' : 'btn-small' ?>" href="<?= e(url('pay-balance.php?order=' . rawurlencode($o['order_code']) . '&m=card')) ?>">Thanh toán bằng thẻ</a>
        <a class="<?= $cach === 'bank' ? 'btn' : 'btn-small' ?>" href="<?= e(url('pay-balance.php?order=' . rawurlencode($o['order_code']) . '&m=bank')) ?>">Chuyển khoản</a>
      <?php endif; ?>
    </p>
    <?php if (!$daGiao): ?><p class="muted"><small>Thanh toán bằng thẻ hoặc chuyển khoản sẽ mở sau khi đơn được giao.</small></p><?php endif; ?>
  </div>

  <?php if ($cach === 'cod'): ?>
    <p class="flash info">Bạn sẽ trả <b><?= tien($soTien) ?></b> bằng tiền mặt cho nhân viên giao hàng khi nhận hàng. Nhân viên thu tiền xong sẽ xác nhận trên hệ thống.</p>
    <form method="post" class="panel panel-gap">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="cod">
      <button class="btn" type="submit"><?= $o['balance_method'] === 'cod' ? 'Đã chọn COD – bấm để xác nhận lại' : 'Chọn thanh toán khi nhận hàng (COD)' ?></button>
    </form>
  <?php endif; ?>

  <?php if ($cach === 'bank'): ?>
    <p class="flash info">Vui lòng chuyển khoản <b>đúng số tiền</b> và ghi nội dung <b><?= e($o['order_code']) ?>-CONLAI</b>. Cửa hàng sẽ xác nhận sau khi nhận được tiền.</p>
    <div class="panel panel-gap">
      <table class="pay-cards">
        <tr><td>Ngân hàng</td><td><b><?= e($bank['bank_name']) ?></b><?php if ($bank['branch'] !== ''): ?> – <?= e($bank['branch']) ?><?php endif; ?></td></tr>
        <tr><td>Số tài khoản</td><td><b><?= e($bank['account_no']) ?></b></td></tr>
        <tr><td>Chủ tài khoản</td><td><b><?= e($bank['account_name']) ?></b></td></tr>
        <tr><td>Số tiền</td><td><b><?= tien($soTien) ?></b></td></tr>
        <tr><td>Nội dung chuyển khoản</td><td><b><?= e($o['order_code']) ?>-CONLAI</b></td></tr>
      </table>
    </div>
    <form method="post" class="panel panel-gap">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="bank_sent">
      <button class="btn" type="submit"><?= $o['balance_method'] === 'bank' ? 'Đã báo chuyển khoản – chờ cửa hàng xác nhận' : 'Tôi đã chuyển khoản' ?></button>
    </form>
  <?php elseif ($cach === 'card'): ?>
    <p class="flash info">Đây là <b>cổng thanh toán thử nghiệm</b>: không trừ tiền thật, chỉ chấp nhận thẻ thử (ví dụ 4242 4242 4242 4242).</p>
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
      <button class="btn mt" type="submit">Thanh toán <?= tien($soTien) ?></button>
    </form>
    <?php endif; ?>
    <div class="panel panel-gap">
      <h3>Thẻ thử nghiệm</h3>
      <p class="muted"><small>Ngày hết hạn: bất kỳ trong tương lai · CVV: 3 số bất kỳ · Mã bưu chính: 5–6 số bất kỳ</small></p>
      <table class="pay-cards">
        <tr><td>4242 4242 4242 4242</td><td>Visa</td><td>Thành công</td></tr>
        <tr><td>5555 5555 5555 4444</td><td>Mastercard</td><td>Thành công</td></tr>
        <tr><td>4000 0000 0000 0002</td><td>Visa</td><td>Bị từ chối</td></tr>
        <tr><td>4000 0000 0000 9995</td><td>Visa</td><td>Không đủ số dư</td></tr>
      </table>
    </div>
  <?php endif; ?>
  <p class="center mt"><a href="<?= e(url('orders.php')) ?>">Quay lại đơn hàng của tôi</a></p>
</section>
<?php include 'includes/footer.php'; ?>
