<?php
require __DIR__ . '/_guard.php';
// Phiếu nhập đã gộp vào đơn đặt hàng: nhận hàng thực hiện ngay trên trang đơn
$po = isset($_GET['po']) && ctype_digit((string)$_GET['po']) ? (int)$_GET['po'] : 0;
redirect($po ? 'admin/purchase-order.php?id=' . $po . '#nhan-hang' : 'admin/purchase-order-form.php');
