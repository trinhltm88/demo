<?php
/**
 * Cách tính doanh thu / lợi nhuận (dùng chung cho trang Lịch sử bán):
 *  - Doanh thu thực  = tổng tiền các dòng hàng của đơn ĐÃ GIAO (ghi nhận theo ngày giao).
 *  - Doanh thu chờ   = đơn Chờ xử lý / Đang xử lý / Đang giao (dự kiến, chưa tính vào doanh thu thực).
 *  - Đơn đã hủy không tính vào đâu cả.
 *  - Giá vốn của một sản phẩm = giá nhập bình quân gia quyền từ các phiếu nhập
 *      = tổng(số lượng × giá nhập) / tổng số lượng nhập (bỏ qua phiếu cũ chưa có giá nhập).
 *  - Giá vốn được CHỐT vào từng dòng hàng (order_items.unit_cost) lúc khách đặt hàng, nên nhập hàng thêm
 *    hay đổi giá nhập sau này không làm thay đổi lợi nhuận của các đơn đã bán.
 *    Nếu lúc đặt chưa có giá vốn thì được điền một lần khi đơn chuyển sang "Đã giao".
 *  - Lợi nhuận gộp = Σ (thành tiền − số lượng × giá vốn đã chốt) của các dòng đã giao có giá vốn.
 */

/** Truy vấn con: giá vốn bình quân theo từng sản phẩm (cột product_id, avg_cost). */
function revenue_cost_subquery() {
  return '(SELECT product_id, SUM(quantity * unit_price) / SUM(quantity) AS avg_cost
             FROM stock_receipt_items
            WHERE unit_price > 0 AND product_id IS NOT NULL
            GROUP BY product_id)';
}

/** Giá vốn bình quân HIỆN TẠI của một sản phẩm (null nếu chưa có phiếu nhập kèm giá). Dùng để chốt giá vốn khi bán. */
function product_current_cost($productId) {
  $r = db_one('SELECT SUM(quantity * unit_price) / SUM(quantity) AS c FROM stock_receipt_items
                WHERE product_id = ? AND unit_price > 0', [$productId]);
  return $r && $r['c'] !== null ? round((float)$r['c'], 2) : null;
}

/** Điền giá vốn cho các dòng hàng của đơn còn thiếu (chỉ dòng chưa có, không đụng giá vốn đã chốt). */
function order_fill_missing_cost($orderId) {
  db_run('UPDATE order_items oi JOIN ' . revenue_cost_subquery() . ' c ON c.product_id = oi.product_id
             SET oi.unit_cost = c.avg_cost WHERE oi.order_id = ? AND oi.unit_cost IS NULL', [$orderId]);
}

/** FROM ... JOIN dùng chung: alias oi (dòng hàng, đã có unit_cost), o (đơn), p (sản phẩm). */
function revenue_from() {
  return ' FROM order_items oi
           JOIN orders o ON o.id = oi.order_id
           LEFT JOIN products p ON p.id = oi.product_id ';
}

/**
 * Tổng hợp theo điều kiện lọc (SQL an toàn do nơi gọi dựng, tham số truyền riêng).
 * Trả về: dong, don_giao, dt_giao, sl_giao, dt_cho, loi_nhuan, dt_thieu_von.
 */
function revenue_summary($cond = '1=1', array $params = []) {
  $r = db_one(
    "SELECT COUNT(*) AS dong,
            COUNT(DISTINCT CASE WHEN o.status = 'delivered' THEN o.id END) AS don_giao,
            COALESCE(SUM(CASE WHEN o.status = 'delivered' THEN oi.total ELSE 0 END), 0) AS dt_giao,
            COALESCE(SUM(CASE WHEN o.status = 'delivered' THEN oi.quantity ELSE 0 END), 0) AS sl_giao,
            COALESCE(SUM(CASE WHEN o.status IN ('pending','processing','shipped') THEN oi.total ELSE 0 END), 0) AS dt_cho,
            COALESCE(SUM(CASE WHEN o.status = 'delivered' AND oi.unit_cost IS NOT NULL THEN oi.total - oi.quantity * oi.unit_cost ELSE 0 END), 0) AS loi_nhuan,
            COALESCE(SUM(CASE WHEN o.status = 'delivered' AND oi.unit_cost IS NULL THEN oi.total ELSE 0 END), 0) AS dt_thieu_von"
    . revenue_from() . " WHERE $cond",
    $params
  );
  return $r;
}
