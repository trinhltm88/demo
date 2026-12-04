-- Dữ liệu mẫu để xem Lợi nhuận gộp (trang Thống kê, Lịch sử bán, Phiếu nhập).
-- Cách dùng: MỞ WEBSITE MỘT LẦN trước (để hệ thống tự tạo các bảng/cột mới), sau đó vào phpMyAdmin,
-- chọn database noithat_php -> tab SQL -> dán toàn bộ file này -> Thực hiện.
-- Có thể chạy lại nhiều lần: các dòng mẫu cũ (mã bắt đầu bằng MAU-) được xóa rồi tạo lại.
-- Không đụng tới sản phẩm, tồn kho hay đơn hàng thật của bạn.
--
-- Giá nhập: phiếu MAU-NK-01 nhập = 62% giá bán, phiếu MAU-NK-02 (mới hơn) = 68% giá bán.
-- Đơn bán trước phiếu 02 được chốt giá vốn 62%; đơn sau phiếu 02 chốt giá vốn bình quân 65%.

SET NAMES utf8mb4;

DELETE FROM orders WHERE order_code LIKE 'MAU-%';
DELETE FROM stock_receipts WHERE receipt_code LIKE 'MAU-%';

-- ===== Phiếu nhập (có giá nhập) =====
INSERT INTO stock_receipts (receipt_code, supplier, note, created_at) VALUES
  ('MAU-NK-01', 'Xưởng gỗ Thuận Phát', 'Dữ liệu mẫu - đợt nhập 1', DATE_SUB(NOW(), INTERVAL 200 DAY)),
  ('MAU-NK-02', 'Xưởng gỗ Thuận Phát', 'Dữ liệu mẫu - đợt nhập 2 (giá nhập tăng)', DATE_SUB(NOW(), INTERVAL 60 DAY));

INSERT INTO stock_receipt_items (receipt_id, product_id, product_name, quantity, unit_price)
SELECT r.id, p.id, p.name, 20, ROUND(p.price * 0.62 / 1000) * 1000
  FROM stock_receipts r JOIN products p ON p.price > 0
 WHERE r.receipt_code = 'MAU-NK-01';

INSERT INTO stock_receipt_items (receipt_id, product_id, product_name, quantity, unit_price)
SELECT r.id, p.id, p.name, 20, ROUND(p.price * 0.68 / 1000) * 1000
  FROM stock_receipts r JOIN products p ON p.price > 0
 WHERE r.receipt_code = 'MAU-NK-02';

-- ===== Đơn hàng mẫu =====

INSERT INTO orders (user_id, order_code, total_amount, status, recipient_name, recipient_phone, recipient_address, payment_method, notes, cancel_reason, delivered_at, created_at) VALUES
  ((SELECT id FROM (SELECT id FROM users WHERE role = 'customer' ORDER BY id LIMIT 1) u), 'MAU-001', 0, 'delivered', 'Khách mẫu', '0900000000', '12 Nguyễn Huệ, Phường Bến Nghé, Quận 1, Thành phố Hồ Chí Minh', 'cod', 'Dữ liệu mẫu', NULL, DATE_SUB(NOW(), INTERVAL 168 DAY), DATE_SUB(NOW(), INTERVAL 170 DAY)),
  ((SELECT id FROM (SELECT id FROM users WHERE role = 'customer' ORDER BY id LIMIT 1) u), 'MAU-002', 0, 'delivered', 'Khách mẫu', '0900000000', '12 Nguyễn Huệ, Phường Bến Nghé, Quận 1, Thành phố Hồ Chí Minh', 'cod', 'Dữ liệu mẫu', NULL, DATE_SUB(NOW(), INTERVAL 148 DAY), DATE_SUB(NOW(), INTERVAL 150 DAY)),
  ((SELECT id FROM (SELECT id FROM users WHERE role = 'customer' ORDER BY id LIMIT 1) u), 'MAU-003', 0, 'delivered', 'Khách mẫu', '0900000000', '12 Nguyễn Huệ, Phường Bến Nghé, Quận 1, Thành phố Hồ Chí Minh', 'cod', 'Dữ liệu mẫu', NULL, DATE_SUB(NOW(), INTERVAL 123 DAY), DATE_SUB(NOW(), INTERVAL 125 DAY)),
  ((SELECT id FROM (SELECT id FROM users WHERE role = 'customer' ORDER BY id LIMIT 1) u), 'MAU-004', 0, 'delivered', 'Khách mẫu', '0900000000', '12 Nguyễn Huệ, Phường Bến Nghé, Quận 1, Thành phố Hồ Chí Minh', 'cod', 'Dữ liệu mẫu', NULL, DATE_SUB(NOW(), INTERVAL 98 DAY), DATE_SUB(NOW(), INTERVAL 100 DAY)),
  ((SELECT id FROM (SELECT id FROM users WHERE role = 'customer' ORDER BY id LIMIT 1) u), 'MAU-005', 0, 'delivered', 'Khách mẫu', '0900000000', '12 Nguyễn Huệ, Phường Bến Nghé, Quận 1, Thành phố Hồ Chí Minh', 'cod', 'Dữ liệu mẫu', NULL, DATE_SUB(NOW(), INTERVAL 78 DAY), DATE_SUB(NOW(), INTERVAL 80 DAY)),
  ((SELECT id FROM (SELECT id FROM users WHERE role = 'customer' ORDER BY id LIMIT 1) u), 'MAU-006', 0, 'delivered', 'Khách mẫu', '0900000000', '12 Nguyễn Huệ, Phường Bến Nghé, Quận 1, Thành phố Hồ Chí Minh', 'cod', 'Dữ liệu mẫu', NULL, DATE_SUB(NOW(), INTERVAL 68 DAY), DATE_SUB(NOW(), INTERVAL 70 DAY)),
  ((SELECT id FROM (SELECT id FROM users WHERE role = 'customer' ORDER BY id LIMIT 1) u), 'MAU-007', 0, 'delivered', 'Khách mẫu', '0900000000', '12 Nguyễn Huệ, Phường Bến Nghé, Quận 1, Thành phố Hồ Chí Minh', 'cod', 'Dữ liệu mẫu', NULL, DATE_SUB(NOW(), INTERVAL 48 DAY), DATE_SUB(NOW(), INTERVAL 50 DAY)),
  ((SELECT id FROM (SELECT id FROM users WHERE role = 'customer' ORDER BY id LIMIT 1) u), 'MAU-008', 0, 'delivered', 'Khách mẫu', '0900000000', '12 Nguyễn Huệ, Phường Bến Nghé, Quận 1, Thành phố Hồ Chí Minh', 'cod', 'Dữ liệu mẫu', NULL, DATE_SUB(NOW(), INTERVAL 38 DAY), DATE_SUB(NOW(), INTERVAL 40 DAY)),
  ((SELECT id FROM (SELECT id FROM users WHERE role = 'customer' ORDER BY id LIMIT 1) u), 'MAU-009', 0, 'delivered', 'Khách mẫu', '0900000000', '12 Nguyễn Huệ, Phường Bến Nghé, Quận 1, Thành phố Hồ Chí Minh', 'cod', 'Dữ liệu mẫu', NULL, DATE_SUB(NOW(), INTERVAL 28 DAY), DATE_SUB(NOW(), INTERVAL 30 DAY)),
  ((SELECT id FROM (SELECT id FROM users WHERE role = 'customer' ORDER BY id LIMIT 1) u), 'MAU-010', 0, 'delivered', 'Khách mẫu', '0900000000', '12 Nguyễn Huệ, Phường Bến Nghé, Quận 1, Thành phố Hồ Chí Minh', 'cod', 'Dữ liệu mẫu', NULL, DATE_SUB(NOW(), INTERVAL 18 DAY), DATE_SUB(NOW(), INTERVAL 20 DAY)),
  ((SELECT id FROM (SELECT id FROM users WHERE role = 'customer' ORDER BY id LIMIT 1) u), 'MAU-011', 0, 'delivered', 'Khách mẫu', '0900000000', '12 Nguyễn Huệ, Phường Bến Nghé, Quận 1, Thành phố Hồ Chí Minh', 'cod', 'Dữ liệu mẫu', NULL, DATE_SUB(NOW(), INTERVAL 8 DAY), DATE_SUB(NOW(), INTERVAL 10 DAY)),
  ((SELECT id FROM (SELECT id FROM users WHERE role = 'customer' ORDER BY id LIMIT 1) u), 'MAU-012', 0, 'shipped', 'Khách mẫu', '0900000000', '12 Nguyễn Huệ, Phường Bến Nghé, Quận 1, Thành phố Hồ Chí Minh', 'cod', 'Dữ liệu mẫu', NULL, NULL, DATE_SUB(NOW(), INTERVAL 5 DAY)),
  ((SELECT id FROM (SELECT id FROM users WHERE role = 'customer' ORDER BY id LIMIT 1) u), 'MAU-013', 0, 'pending', 'Khách mẫu', '0900000000', '12 Nguyễn Huệ, Phường Bến Nghé, Quận 1, Thành phố Hồ Chí Minh', 'cod', 'Dữ liệu mẫu', NULL, NULL, DATE_SUB(NOW(), INTERVAL 2 DAY)),
  ((SELECT id FROM (SELECT id FROM users WHERE role = 'customer' ORDER BY id LIMIT 1) u), 'MAU-014', 0, 'cancelled', 'Khách mẫu', '0900000000', '12 Nguyễn Huệ, Phường Bến Nghé, Quận 1, Thành phố Hồ Chí Minh', 'cod', 'Dữ liệu mẫu', 'Dữ liệu mẫu: khách đổi ý', NULL, DATE_SUB(NOW(), INTERVAL 1 DAY));

-- Dòng hàng: giá bán = giá hiện tại của sản phẩm, unit_cost = giá vốn chốt lúc bán
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.62 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 0, 1) p
 WHERE o.order_code = 'MAU-001';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 2, p.price, ROUND(p.price * 0.62 / 1000) * 1000, p.price * 2
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 5, 1) p
 WHERE o.order_code = 'MAU-001';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.62 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 3, 1) p
 WHERE o.order_code = 'MAU-002';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 2, p.price, ROUND(p.price * 0.62 / 1000) * 1000, p.price * 2
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 8, 1) p
 WHERE o.order_code = 'MAU-003';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.62 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 12, 1) p
 WHERE o.order_code = 'MAU-003';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.62 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 1, 1) p
 WHERE o.order_code = 'MAU-004';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.62 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 14, 1) p
 WHERE o.order_code = 'MAU-004';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.62 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 20, 1) p
 WHERE o.order_code = 'MAU-005';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 3, p.price, ROUND(p.price * 0.62 / 1000) * 1000, p.price * 3
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 6, 1) p
 WHERE o.order_code = 'MAU-006';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.65 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 2, 1) p
 WHERE o.order_code = 'MAU-007';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.65 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 9, 1) p
 WHERE o.order_code = 'MAU-007';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 2, p.price, ROUND(p.price * 0.65 / 1000) * 1000, p.price * 2
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 15, 1) p
 WHERE o.order_code = 'MAU-008';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.65 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 4, 1) p
 WHERE o.order_code = 'MAU-009';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.65 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 22, 1) p
 WHERE o.order_code = 'MAU-009';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.65 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 7, 1) p
 WHERE o.order_code = 'MAU-009';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.65 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 11, 1) p
 WHERE o.order_code = 'MAU-010';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 2, p.price, ROUND(p.price * 0.65 / 1000) * 1000, p.price * 2
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 0, 1) p
 WHERE o.order_code = 'MAU-011';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.65 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 18, 1) p
 WHERE o.order_code = 'MAU-011';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.65 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 10, 1) p
 WHERE o.order_code = 'MAU-012';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.65 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 13, 1) p
 WHERE o.order_code = 'MAU-013';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.65 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 16, 1) p
 WHERE o.order_code = 'MAU-013';
INSERT INTO order_items (order_id, product_id, quantity, price, unit_cost, total)
SELECT o.id, p.id, 1, p.price, ROUND(p.price * 0.65 / 1000) * 1000, p.price * 1
  FROM orders o JOIN (SELECT id, price FROM products ORDER BY id LIMIT 19, 1) p
 WHERE o.order_code = 'MAU-014';

-- Tổng tiền đơn = tổng các dòng hàng
UPDATE orders o SET o.total_amount = (SELECT COALESCE(SUM(oi.total), 0) FROM order_items oi WHERE oi.order_id = o.id)
 WHERE o.order_code LIKE 'MAU-%';
