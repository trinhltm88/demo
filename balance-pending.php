<?php
require 'includes/bootstrap.php';
// JSON: các đơn đặt cọc đã giao mà khách chưa trả phần còn lại (thanh thông báo gọi định kỳ).
header('Content-Type: application/json; charset=utf-8');
$u = current_user();
if (!$u) { http_response_code(403); echo '{"count":0,"orders":[]}'; exit; }
$out = [];
foreach (payment_balance_due_orders((int)$u['id']) as $d) {
  $out[] = ['id' => (int)$d['id'], 'code' => (string)$d['order_code'], 'total' => tien($d['balance_amount']),
            'url' => url('pay-balance.php?order=' . rawurlencode($d['order_code']))];
}
echo json_encode(['count' => count($out), 'orders' => $out], JSON_UNESCAPED_UNICODE);
