<?php
require __DIR__ . '/_guard.php';
// JSON: các đơn chuyển khoản đang chờ xác nhận tiền (khung thông báo gọi định kỳ).
header('Content-Type: application/json; charset=utf-8');
$out = [];
foreach (payment_bank_pending_orders() as $d) {
  $out[] = [
    'id'    => (int)$d['id'],
    'code'  => (string)$d['order_code'],
    'total' => tien($d['total_amount']),
    'name'  => (string)$d['recipient_name'],
    'note'  => payment_pending_note($d),   // vd. (phần còn lại · COD), (cọc tại cửa hàng)
    'time'  => ngay_gio($d['created_at']),
    'url'   => url('admin/order.php?id=' . (int)$d['id']),
  ];
}
echo json_encode(['count' => count($out), 'orders' => $out], JSON_UNESCAPED_UNICODE);
