<?php
// JSON: báo phí vận chuyển cho giỏ hàng hiện tại (trang thanh toán gọi khi khách đổi địa chỉ / hình thức nhận hàng).
require 'includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$user = current_user();
if (!$user) { http_response_code(401); echo json_encode(['error' => 'login']); exit; }
$goods = cart_total(cart_items());
$method = (isset($_GET['method']) && $_GET['method'] === 'pickup') ? 'pickup' : 'ship';
$p = isset($_GET['province']) && is_string($_GET['province']) ? substr($_GET['province'], 0, 10) : '';
$d = isset($_GET['district']) && is_string($_GET['district']) ? substr($_GET['district'], 0, 10) : '';
$q = shipping_quote($goods, $p, $d, $method);
$total = $goods + $q['fee'];
$coc = order_needs_deposit($goods) ? order_deposit_amount($goods) : 0;
$ready = $method === 'pickup' || ($p !== '' && $d !== '');
$note = '';
if ($q['pickup']) $note = 'Nhận tại cửa hàng: không tính phí vận chuyển.';
elseif ($ready && $q['zone']) {
  $note = $q['zone_name'] . '.';
  if ($q['discount_pct'] >= 100) $note .= ' Đơn từ ' . tien(shipping_settings()['free_threshold']) . ': miễn phí vận chuyển.';
  elseif ($q['discount_pct'] > 0) $note .= ' Đơn từ ' . tien(shipping_settings()['free_threshold']) . ': giảm ' . $q['discount_pct'] . '% phí (phí vùng ' . tien($q['base']) . ').';
}
echo json_encode([
  'ready' => $ready,
  'fee_text' => !$ready ? 'Chọn địa chỉ để tính phí' : ($q['fee'] > 0 ? tien($q['fee']) : 'Miễn phí'),
  'note' => $note,
  'total_text' => tien($ready ? $total : $goods),
  'deposit_text' => tien($coc),
  'balance_text' => tien(($ready ? $total : $goods) - $coc),
], JSON_UNESCAPED_UNICODE);
