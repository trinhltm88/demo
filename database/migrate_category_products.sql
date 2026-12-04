-- Bổ sung sản phẩm mẫu để các danh mục đang có 5 sản phẩm đạt đủ 6.
-- Chạy một lần trên database hiện tại (phpMyAdmin > chọn noithat_php > SQL).
-- Chạy lại an toàn: không thêm trùng tên và không thêm vào danh mục đã đủ 6.

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT c.id, 'Sofa Văng Nỉ Kem 2 Chỗ',
       'Sofa văng 2 chỗ bọc nỉ màu kem trang nhã, thiết kế gọn gàng cho phòng khách hiện đại hoặc căn hộ nhỏ.',
       6200000, 'images/sofa.svg', 'Khung gỗ, vải nỉ', '180 x 85 x 80 cm', 8, FALSE
FROM categories c
WHERE c.name = 'Sofa'
  AND (SELECT COUNT(*) FROM products WHERE category_id = c.id) < 6
  AND NOT EXISTS (SELECT 1 FROM products WHERE name = 'Sofa Văng Nỉ Kem 2 Chỗ');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT c.id, 'Ghế Ăn Gỗ Sồi Lưng Cong',
       'Ghế ăn gỗ sồi với phần lưng cong ôm nhẹ, kiểu dáng thanh lịch và dễ phối cùng nhiều mẫu bàn ăn.',
       1250000, 'images/Ghế Ăn Gỗ Sồi Lưng Cong.jpeg', 'Gỗ sồi tự nhiên', '45 x 48 x 82 cm', 12, FALSE
FROM categories c
WHERE c.name = 'Ghế'
  AND (SELECT COUNT(*) FROM products WHERE category_id = c.id) < 6
  AND NOT EXISTS (SELECT 1 FROM products WHERE name = 'Ghế Ăn Gỗ Sồi Lưng Cong');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT c.id, 'Kệ Trang Trí Gỗ 4 Tầng',
       'Kệ gỗ 4 tầng thiết kế mở, phù hợp trưng bày sách, chậu cây và đồ trang trí trong phòng khách hoặc phòng làm việc.',
       3200000, 'images/Kệ Trang Trí Gỗ 4 Tầng.jpg', 'Gỗ công nghiệp', '80 x 35 x 160 cm', 7, FALSE
FROM categories c
WHERE c.name = 'Tủ'
  AND (SELECT COUNT(*) FROM products WHERE category_id = c.id) < 6
  AND NOT EXISTS (SELECT 1 FROM products WHERE name = 'Kệ Trang Trí Gỗ 4 Tầng');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT c.id, 'Giường Ngủ Gỗ Tự Nhiên 1m8',
       'Giường ngủ kích thước 1m8 với thiết kế tối giản, khung gỗ chắc chắn và tông màu tự nhiên ấm áp.',
       10800000, 'images/Giường Ngủ Gỗ Tự Nhiên 1m8.jpeg', 'Gỗ tự nhiên', '200 x 180 x 90 cm', 4, FALSE
FROM categories c
WHERE c.name = 'Giường'
  AND (SELECT COUNT(*) FROM products WHERE category_id = c.id) < 6
  AND NOT EXISTS (SELECT 1 FROM products WHERE name = 'Giường Ngủ Gỗ Tự Nhiên 1m8');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT c.id, 'Bàn Ăn Gỗ Sồi Chân Trụ',
       'Bàn ăn gỗ sồi thiết kế chân trụ vững chắc, mặt bàn rộng rãi và tông màu gỗ ấm áp cho không gian sum họp gia đình.',
       7200000, 'images/table.svg', 'Gỗ sồi tự nhiên', '140 x 80 x 75 cm', 6, FALSE
FROM categories c
WHERE c.name = 'Bàn'
  AND (SELECT COUNT(*) FROM products WHERE category_id = c.id) < 6
  AND NOT EXISTS (SELECT 1 FROM products WHERE name = 'Bàn Ăn Gỗ Sồi Chân Trụ');
