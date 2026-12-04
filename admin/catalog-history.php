<?php
// Lịch sử danh mục / chất liệu nay nằm trong trang Lịch sử sản phẩm
require __DIR__ . '/_guard.php';
$type = isset($_GET['type']) && is_string($_GET['type']) && isset(CH_TYPES[$_GET['type']]) ? $_GET['type'] : 'category';
redirect('admin/product-history.php?type=' . $type);
