-- =====================================================================
-- Casa Nội Thất (PHP + MySQL) – dữ liệu gộp từ "noithat" và "Webnoithat"
-- Import: phpMyAdmin > Import, hoặc:  mysql -u root < database/noithat.sql
-- CẢNH BÁO: script tạo lại các bảng trong database `noithat_php` (dữ liệu cũ của DB này sẽ mất).
--           Database `noithat_db` của bản React KHÔNG bị đụng tới.
-- Tài khoản mẫu (mật khẩu 123456):  admin  /  customer1
-- =====================================================================
CREATE DATABASE IF NOT EXISTS noithat_php CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE noithat_php;
SET NAMES utf8mb4;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS password_resets, login_attempts, contacts, order_items, payments, orders, materials, cart, employee_history, employees, users, storefront_settings, blog_posts, banners, products, brands, categories;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE brands (
  id INT PRIMARY KEY AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL UNIQUE,
  description TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categories (
  id INT PRIMARY KEY AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL UNIQUE,
  description TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE products (
  id INT PRIMARY KEY AUTO_INCREMENT,
  category_id INT NULL,
  brand_id INT NULL,
  name VARCHAR(200) NOT NULL,
  description TEXT,
  price DECIMAL(12, 2) NOT NULL,
  image VARCHAR(500),
  material VARCHAR(100),
  dimensions VARCHAR(100),
  stock INT NOT NULL DEFAULT 0,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,   -- 1 = đang bán, 0 = ngừng bán
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_products_category (category_id),
  INDEX idx_products_brand (brand_id),
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
  CONSTRAINT fk_products_brand FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE banners (
  id INT PRIMARY KEY AUTO_INCREMENT,
  title VARCHAR(150) NOT NULL,
  image VARCHAR(500) NOT NULL,
  link VARCHAR(500) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_banners_active_order (is_active, sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE blog_posts (
  id INT PRIMARY KEY AUTO_INCREMENT,
  title VARCHAR(200) NOT NULL,
  summary VARCHAR(500) NULL,
  content MEDIUMTEXT NOT NULL,
  status ENUM('draft', 'published') NOT NULL DEFAULT 'draft',
  published_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_blog_posts_status_date (status, published_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE storefront_settings (
  id TINYINT UNSIGNED PRIMARY KEY,
  footer_brand_title VARCHAR(100) NOT NULL,
  footer_description VARCHAR(500) NOT NULL,
  footer_links_title VARCHAR(100) NOT NULL,
  footer_home_label VARCHAR(100) NOT NULL,
  footer_products_label VARCHAR(100) NOT NULL,
  footer_blog_label VARCHAR(100) NOT NULL,
  footer_contact_label VARCHAR(100) NOT NULL,
  footer_support_title VARCHAR(100) NOT NULL,
  footer_warranty VARCHAR(200) NOT NULL,
  footer_shipping VARCHAR(200) NOT NULL,
  footer_payment VARCHAR(200) NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO storefront_settings
  (id, footer_brand_title, footer_description, footer_links_title, footer_home_label,
   footer_products_label, footer_blog_label, footer_contact_label, footer_support_title, footer_warranty,
   footer_shipping, footer_payment)
VALUES
  (1, 'FELIX', 'Sự hòa quyện giữa cũ và mới – nội thất cao cấp cho không gian sống của bạn.',
   'Liên kết', 'Trang chủ', 'Sản phẩm', 'Tin tức', 'Liên hệ', 'Hỗ trợ', 'Bảo hành 24 tháng',
   'Miễn phí giao hàng đơn từ 5.000.000 ₫', 'Thanh toán COD / thẻ Visa, Mastercard');

CREATE TABLE users (
  id INT PRIMARY KEY AUTO_INCREMENT,
  username VARCHAR(100) UNIQUE NOT NULL,
  email VARCHAR(100) UNIQUE NOT NULL,
  password VARCHAR(255) NOT NULL,
  full_name VARCHAR(100),
  phone VARCHAR(20),
  address TEXT,
  role ENUM('customer', 'admin', 'employee') NOT NULL DEFAULT 'customer',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  internal_note TEXT NULL,
  customer_tier ENUM('regular', 'vip') NOT NULL DEFAULT 'regular',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE employees (
  id INT PRIMARY KEY AUTO_INCREMENT,
  user_id INT NULL UNIQUE,
  full_name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  phone VARCHAR(20) NULL,
  department VARCHAR(100) NOT NULL,
  position VARCHAR(100) NOT NULL,
  employment_type ENUM('full_time', 'part_time', 'contract') NOT NULL DEFAULT 'full_time',
  hire_date DATE NOT NULL,
  salary DECIMAL(14, 2) NOT NULL DEFAULT 0,
  status ENUM('active', 'on_leave', 'onboarding', 'inactive') NOT NULL DEFAULT 'active',
  previous_status ENUM('active', 'on_leave', 'onboarding') NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_employees_status (status),
  INDEX idx_employees_department (department),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE employee_history (
  id INT PRIMARY KEY AUTO_INCREMENT,
  employee_id INT NOT NULL,
  actor_user_id INT NULL,
  action VARCHAR(40) NOT NULL,
  details TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_employee_history_employee (employee_id, created_at),
  FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
  FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cart (
  id INT PRIMARY KEY AUTO_INCREMENT,
  user_id INT NOT NULL,
  product_id INT NOT NULL,
  quantity INT NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  UNIQUE KEY unique_cart (user_id, product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE orders (
  id INT PRIMARY KEY AUTO_INCREMENT,
  user_id INT NULL,
  order_code VARCHAR(50) UNIQUE NOT NULL,
  total_amount DECIMAL(14, 2) NOT NULL,
  status ENUM('pending', 'processing', 'shipped', 'delivered', 'cancelled') NOT NULL DEFAULT 'pending',
  recipient_name VARCHAR(100) NOT NULL,
  recipient_phone VARCHAR(20) NOT NULL,
  recipient_address TEXT NOT NULL,
  payment_method VARCHAR(50) NOT NULL DEFAULT 'cod',
  notes TEXT,
  cancel_reason VARCHAR(500) NULL,
  cancelled_by VARCHAR(20) NULL,   -- customer / admin / system
  delivered_at DATETIME NULL,   -- thời điểm chuyển sang "Đã giao" (ngày ghi nhận doanh thu)
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_orders_user (user_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Danh sách chất liệu cho ô chọn ở form sản phẩm (admin có thể thêm mới trong form)
CREATE TABLE materials (
  id INT PRIMARY KEY AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO materials (name) VALUES
  ('Gỗ sồi tự nhiên'),
  ('Gỗ óc chó tự nhiên'),
  ('Gỗ thông'),
  ('Gỗ cao su tự nhiên'),
  ('Gỗ tự nhiên'),
  ('Gỗ công nghiệp'),
  ('Gỗ MDF phủ melamine'),
  ('MDF chống ẩm'),
  ('Da bò thật'),
  ('Da công nghiệp'),
  ('Vải bố'),
  ('Vải nhung'),
  ('Vải nỉ'),
  ('Sợi polyester'),
  ('Kính cường lực'),
  ('Kim loại sơn tĩnh điện'),
  ('Thép'),
  ('Sắt'),
  ('Đồng thau'),
  ('Nhựa PP'),
  ('Mây tre'),
  ('Gốm sứ'),
  ('Đá nung');

-- Giao dịch thanh toán thẻ (cổng mô phỏng, xem includes/payment.php)
CREATE TABLE payments (
  id INT PRIMARY KEY AUTO_INCREMENT,
  order_id INT NOT NULL UNIQUE,
  method VARCHAR(20) NOT NULL DEFAULT 'card',
  amount DECIMAL(14, 2) NOT NULL,
  status ENUM('pending', 'paid', 'failed', 'refunded') NOT NULL DEFAULT 'pending',
  attempts INT NOT NULL DEFAULT 0,
  card_brand VARCHAR(20) NULL,
  card_last4 CHAR(4) NULL,
  txn_ref VARCHAR(40) NULL,
  paid_at DATETIME NULL,
  refunded_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- product_id dùng RESTRICT: không xóa được sản phẩm đã nằm trong đơn (giữ lịch sử đơn hàng)
CREATE TABLE order_items (
  id INT PRIMARY KEY AUTO_INCREMENT,
  order_id INT NOT NULL,
  product_id INT NULL,
  quantity INT NOT NULL,
  price DECIMAL(12, 2) NOT NULL,
  unit_cost DECIMAL(14, 2) NULL,   -- giá vốn / 1 sản phẩm, chốt lúc bán
  total DECIMAL(14, 2) NOT NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Form liên hệ (trước đây của noithat chưa lưu đi đâu)
CREATE TABLE contacts (
  id INT PRIMARY KEY AUTO_INCREMENT,
  user_id INT NULL,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(100) NOT NULL,
  message TEXT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chống dò mật khẩu: đếm số lần đăng nhập sai
CREATE TABLE login_attempts (
  throttle_key CHAR(51) PRIMARY KEY,
  attempts INT NOT NULL DEFAULT 0,
  last_attempt DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tài khoản bị khóa do đăng nhập sai nhiều lần (mở khi đặt lại mật khẩu)
CREATE TABLE account_locks (
  user_id INT PRIMARY KEY,
  locked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quên mật khẩu: token đặt lại (chỉ lưu bản băm, dùng một lần, hết hạn 30 phút)
CREATE TABLE password_resets (
  id INT PRIMARY KEY AUTO_INCREMENT,
  user_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_reset_user (user_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- Danh mục
INSERT INTO categories (name, description) VALUES
('Sofa',   'Các loại ghế sofa phòng khách'),
('Bàn',    'Bàn ăn, bàn làm việc, bàn trà'),
('Ghế',    'Ghế ăn, ghế văn phòng, ghế thư giãn'),
('Tủ',     'Tủ quần áo, tủ bếp, tủ sách, kệ'),
('Giường', 'Giường ngủ và phụ kiện'),
('Decor',  'Đèn và đồ trang trí nội thất');

-- ---------------------------------------------------------------- Sản phẩm
-- 6 sản phẩm gốc của noithat (ảnh thật trong thư mục images/)
INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Sofa' LIMIT 1),
       'Sofa da cổ điển', 'Sofa da cổ điển mang tinh thần "Past & Present": đường nét cổ điển kết hợp chất liệu cao cấp, càng dùng càng đẹp theo thời gian.\n\nĐặc điểm nổi bật:\n- Bọc da bò thật, mềm và bền màu\n- Khung gỗ sồi tự nhiên chắc chắn\n- Hoàn thiện thủ công từng chi tiết\n\nPhù hợp: Phòng khách, phòng làm việc, sảnh tiếp khách\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.', 25000000, 'images/sofa-da-co-dien.png', 'Da bò thật, khung gỗ sồi', '220 x 95 x 80 cm', 4, TRUE;

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Bàn' LIMIT 1),
       'Bàn ăn tròn gỗ sồi', 'Bàn ăn tròn gỗ sồi nguyên khối, vân gỗ ấm áp, giúp cả nhà quây quần bên nhau trong mỗi bữa ăn.\n\nĐặc điểm nổi bật:\n- Gỗ sồi tự nhiên sấy khô, chống cong vênh\n- Mặt bàn phủ PU chống thấm, chống trầy\n- Chân trụ vững chắc, ngồi thoải mái 4–6 người\n\nPhù hợp: Phòng ăn, bếp liền phòng khách\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.', 18000000, 'images/ban-an-tron-go-soi.png', 'Gỗ sồi tự nhiên', 'Ø 120 x 75 cm', 5, TRUE;

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Ghế' LIMIT 1),
       'Ghế bọc vải', 'Ghế bọc vải dáng thanh lịch, đệm ngồi êm, dễ phối cùng bàn ăn hoặc đặt ở góc đọc sách.\n\nĐặc điểm nổi bật:\n- Vải bố dệt dày, mềm mại, dễ vệ sinh\n- Đệm mút đàn hồi cao, ngồi lâu không xẹp\n- Chân gỗ tự nhiên, có nút chống trượt\n\nPhù hợp: Phòng ăn, phòng khách, góc thư giãn\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.', 6500000, 'images/ghe-boc-vai.png', 'Vải bố, chân gỗ', '60 x 62 x 82 cm', 15, TRUE;

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Giường' LIMIT 1),
       'Giường gỗ óc chó', 'Giường gỗ óc chó cao cấp với vân gỗ sẫm sang trọng, mang lại không gian phòng ngủ ấm cúng và đẳng cấp.\n\nĐặc điểm nổi bật:\n- Gỗ óc chó tự nhiên, vân đẹp, bền theo thời gian\n- Nan giường dày, chịu lực tốt, không phát tiếng kêu\n- Phù hợp nệm 1m8 x 2m\n\nPhù hợp: Phòng ngủ master, phòng ngủ vợ chồng\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.', 32000000, 'images/bed.png', 'Gỗ óc chó tự nhiên', '200 x 180 x 100 cm', 3, TRUE;

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Decor' LIMIT 1),
       'Đèn đứng đồng thau', 'Đèn đứng thân đồng thau phong cách cổ điển, ánh sáng vàng dịu tạo điểm nhấn ấm áp cho phòng khách và góc đọc sách.\n\nĐặc điểm nổi bật:\n- Thân đồng thau đánh bóng, sang trọng\n- Chao vải tán sáng dịu mắt\n- Đế nặng, đứng vững chắc\n\nPhù hợp: Cạnh sofa, góc đọc sách, phòng ngủ\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.', 3200000, 'images/lamp.png', 'Đồng thau, chao vải', '40 x 40 x 160 cm', 12, TRUE;

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Tủ' LIMIT 1),
       'Kệ sách gỗ', 'Kệ sách gỗ sồi nhiều tầng, trưng bày sách và đồ sưu tầm gọn gàng – "một kho lưu trữ sống động" cho ngôi nhà.\n\nĐặc điểm nổi bật:\n- Gỗ sồi tự nhiên, mỗi tầng chịu tải lớn\n- Thiết kế mở, nhẹ nhàng và thoáng\n- Kèm chốt cố định chống đổ\n\nPhù hợp: Phòng khách, phòng làm việc, thư viện gia đình\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.', 12000000, 'images/shelf.png', 'Gỗ sồi', '120 x 35 x 200 cm', 6, TRUE;


-- 25 sản phẩm của Webnoithat
-- Dữ liệu mẫu cho sản phẩm gốc, kèm mô tả chi tiết (chạy lại không bị nhân đôi)
INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Sofa' LIMIT 1),
       'Sofa Hiện Đại 3 chỗ', 'Sofa 3 chỗ thiết kế hiện đại, đường nét gọn gàng và sang trọng, là điểm nhấn trung tâm cho phòng khách. Bọc nỉ mềm mại, ngồi êm và ấm áp quanh năm.\n\nĐặc điểm nổi bật:\n- Khung gỗ sồi chắc chắn, chịu lực tốt, hạn chế cong vênh\n- Bọc nỉ mềm, bề mặt mịn, dễ vệ sinh hằng ngày\n- Đệm mút đàn hồi cao, ngồi lâu không bị xẹp\n- Kích thước 220 cm, ngồi thoải mái cho 3 người\n\nPhù hợp: Phòng khách gia đình, căn hộ chung cư, văn phòng tiếp khách\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.', 8500000, 'images/Sofa Hiện Đại 3 chỗ.jpg', 'Gỗ sồi, nỉ', '220 x 90 x 85 cm', 10, TRUE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Sofa Hiện Đại 3 chỗ');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Sofa' LIMIT 1),
       'Sofa Góc L', 'Sofa góc chữ L tận dụng tối đa góc phòng, cho không gian ngồi rộng rãi và có thể nằm thư giãn. Phù hợp gia đình đông người hay thích xem phim cùng nhau.\n\nĐặc điểm nổi bật:\n- Thiết kế góc L tối ưu diện tích phòng khách\n- Bọc da dễ lau chùi, chống bám bụi và bám bẩn\n- Khung gỗ công nghiệp chắc chắn, gia cố các mối nối\n- Phần chaise longue thoải mái để nằm hoặc gác chân\n\nPhù hợp: Phòng khách lớn, nhà phố, căn hộ rộng\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.', 12000000, 'images/Sofa Góc L.jpg', 'Gỗ công nghiệp, da', '280 x 180 x 85 cm', 5, TRUE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Sofa Góc L');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Bàn' LIMIT 1),
       'Bàn Ăn Gỗ Sồi', 'Bàn ăn 6 chỗ làm từ gỗ sồi tự nhiên, vân gỗ đẹp, bền chắc theo thời gian. Mặt bàn rộng rãi cho cả gia đình quây quần trong những bữa cơm hằng ngày.\n\nĐặc điểm nổi bật:\n- Gỗ sồi tự nhiên, vân gỗ ấm và đẹp mắt\n- Mặt bàn phủ PU chống xước, chống thấm nước\n- Ngồi thoải mái cho 6 người\n- Chân bàn vững chắc, có nút chống trượt bảo vệ sàn\n\nPhù hợp: Phòng ăn gia đình, bếp liền phòng khách, nhà phố\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.', 6500000, 'https://images.unsplash.com/photo-1617806118233-18e1de247200?w=500', 'Gỗ sồi', '160 x 90 x 75 cm', 8, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Bàn Ăn Gỗ Sồi');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Bàn' LIMIT 1),
       'Bàn Trà Kính', 'Bàn trà mặt kính cường lực kết hợp khung sắt, tạo cảm giác nhẹ và thoáng cho phòng khách. Mặt kính trong suốt giúp không gian nhìn rộng hơn.\n\nĐặc điểm nổi bật:\n- Mặt kính cường lực dày, chịu lực và chống vỡ vụn\n- Khung sắt sơn tĩnh điện, chống gỉ, bền màu\n- Dễ lau chùi, chỉ cần khăn ẩm\n- Thiết kế gọn, phù hợp đặt cạnh sofa\n\nPhù hợp: Phòng khách, phòng đọc sách, căn hộ nhỏ\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.', 3200000, 'https://images.unsplash.com/photo-1533090481720-856c6e3c1fdc?w=500', 'Kính, sắt', '120 x 60 x 45 cm', 15, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Bàn Trà Kính');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Ghế' LIMIT 1),
       'Ghế Ăn Gỗ', 'Ghế ăn gỗ sồi dáng thanh lịch, lưng ghế cong nhẹ giúp ngồi thoải mái trong suốt bữa ăn. Hợp với nhiều kiểu bàn ăn từ hiện đại đến cổ điển.\n\nĐặc điểm nổi bật:\n- Gỗ sồi tự nhiên, chắc chắn và bền\n- Lưng tựa cong nhẹ, ôm lưng khi ngồi\n- Mặt ngồi rộng, ngồi lâu không đau mỏi\n- Dễ phối cùng bàn ăn, mua lẻ hoặc theo bộ\n\nPhù hợp: Phòng ăn, quầy bếp, quán cà phê nhỏ\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.', 850000, 'images/Ghế Ăn Gỗ.jpeg', 'Gỗ sồi', '45 x 45 x 90 cm', 20, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Ghế Ăn Gỗ');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Tủ' LIMIT 1),
       'Tủ Quần Áo 3 Cánh', 'Tủ quần áo 3 cánh cao 2m2 với không gian lưu trữ lớn, chia ngăn hợp lý cho quần áo treo, quần áo gấp và phụ kiện. Bề mặt hoàn thiện đẹp, dễ phối nội thất phòng ngủ.\n\nĐặc điểm nổi bật:\n- Gỗ công nghiệp chống ẩm, chống cong vênh\n- Có thanh treo dài và nhiều ngăn kệ chia sẵn\n- Cánh tủ đóng mở êm, bản lề chắc chắn\n- Cao 220 cm, tận dụng chiều cao căn phòng\n\nPhù hợp: Phòng ngủ vợ chồng, phòng ngủ master, nhà phố\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.', 4800000, 'images/Tủ Quần Áo 3 Cánh.jpg', 'Gỗ công nghiệp', '180 x 60 x 220 cm', 6, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Tủ Quần Áo 3 Cánh');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Giường' LIMIT 1),
       'Giường Ngủ King Size', 'Giường ngủ king size đầu giường bọc nỉ êm ái, tạo cảm giác sang trọng và ấm cúng cho phòng ngủ. Khung gỗ sồi chắc chắn, đảm bảo giấc ngủ êm và không kêu.\n\nĐặc điểm nổi bật:\n- Khung gỗ sồi tự nhiên, nan giường dày chắc\n- Đầu giường bọc nỉ, tựa lưng thoải mái khi đọc sách\n- Kích thước 180 x 200 cm, phù hợp nệm king size\n- Chân giường có nút chống trượt, bảo vệ sàn nhà\n\nPhù hợp: Phòng ngủ vợ chồng, phòng ngủ master\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.', 9500000, 'images/Giường Ngủ King Size.jpg', 'Gỗ sồi, nỉ', '200 x 180 x 45 cm', 4, TRUE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Giường Ngủ King Size');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Decor' LIMIT 1),
       'Đèn Trang Trí', 'Đèn trang trí thân kim loại, kiểu dáng hiện đại, ánh sáng dịu nhẹ, tạo điểm nhấn ấm áp cho phòng khách, phòng ngủ hoặc bàn làm việc.\n\nĐặc điểm nổi bật:\n- Thân kim loại sơn tĩnh điện, bền màu, chống gỉ\n- Ánh sáng dịu, không chói mắt\n- Kích thước nhỏ gọn, dễ đặt trên bàn, kệ hoặc tủ\n- Dùng điện thường, tiết kiệm điện khi dùng bóng LED\n\nPhù hợp: Bàn đầu giường, bàn làm việc, góc đọc sách, kệ trang trí\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.', 750000, 'images/Đèn Trang Trí.jpg', 'Kim loại', '30 x 30 x 50 cm', 25, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Đèn Trang Trí');

-- Sản phẩm mới (có nội dung chi tiết, còn hàng/hết hàng theo cột stock)
INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Sofa' LIMIT 1),
       'Sofa Băng Vải Bố Scandinavian 2 Chỗ',
       'Sofa băng 2 chỗ phong cách Bắc Âu với đường nét tối giản, chân gỗ thanh mảnh tạo cảm giác không gian thoáng và nhẹ. Vải bố dệt dày dặn, mềm mại, mang lại vẻ ấm cúng cho phòng khách và căn hộ nhỏ.\n\nĐặc điểm nổi bật:\n- Khung gỗ cao su sấy khô, chống cong vênh, chịu lực tốt\n- Đệm mút D40 đàn hồi cao, ngồi lâu không xẹp lún\n- Vải bố có thể tháo vỏ giặt, dễ vệ sinh\n- Chân gỗ tự nhiên, bo tròn an toàn cho sàn nhà\n\nPhù hợp: Phòng khách diện tích nhỏ đến vừa, căn hộ chung cư, phòng đọc sách\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       5900000, 'images/Sofa Băng Vải Bố Scandinavian 2 Chỗ.jpg', 'Khung gỗ cao su, vải bố', '180 x 85 x 80 cm', 12, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Sofa Băng Vải Bố Scandinavian 2 Chỗ');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Sofa' LIMIT 1),
       'Sofa Da Thật Chesterfield Cổ Điển',
       'Mẫu sofa Chesterfield kinh điển với lưng và tay vịn bọc da rút khuy, mang phong cách cổ điển sang trọng. Mỗi chiếc được hoàn thiện thủ công, màu da càng dùng càng đẹp theo thời gian.\n\nĐặc điểm nổi bật:\n- Bọc da bò thật nhập khẩu, mềm và bền màu\n- Khung gỗ sồi tự nhiên, mộng ghép chắc chắn\n- Rút khuy thủ công tạo vân nổi đặc trưng\n- Đệm ngồi lò xo túi kết hợp mút cao cấp\n\nPhù hợp: Phòng khách rộng, phòng làm việc, sảnh tiếp khách\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       18900000, 'images/Sofa Da Thật Chesterfield Cổ Điển.jpg', 'Da bò thật, gỗ sồi', '210 x 95 x 75 cm', 0, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Sofa Da Thật Chesterfield Cổ Điển');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Bàn' LIMIT 1),
       'Bàn Làm Việc Gỗ Óc Chó Chân Sắt',
       'Bàn làm việc mặt gỗ óc chó vân đẹp kết hợp chân sắt chữ U vững chắc, phong cách hiện đại và gọn gàng. Mặt bàn rộng đủ đặt laptop, màn hình và dụng cụ làm việc.\n\nĐặc điểm nổi bật:\n- Mặt gỗ óc chó dày 25 mm, phủ PU chống xước và chống thấm\n- Chân sắt sơn tĩnh điện, chịu tải đến 80 kg\n- Có lỗ luồn dây gọn gàng, hạn chế rối dây điện\n- Lắp ráp nhanh trong 15 phút, có sẵn dụng cụ\n\nPhù hợp: Góc làm việc tại nhà, văn phòng nhỏ, phòng học\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       4200000, 'images/products/ban-lam-viec.svg', 'Gỗ óc chó, chân sắt sơn tĩnh điện', '140 x 60 x 75 cm', 9, TRUE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Bàn Làm Việc Gỗ Óc Chó Chân Sắt');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Bàn' LIMIT 1),
       'Bàn Console Hiện Đại Chân Thép',
       'Bàn console mỏng, gọn, đặt sát tường ở lối vào hoặc sau sofa để trang trí và để đồ tiện dụng. Thiết kế thanh mảnh giúp tiết kiệm diện tích.\n\nĐặc điểm nổi bật:\n- Mặt melamine chống ẩm, dễ lau chùi\n- Chân thép mạ đen chắc chắn, có nút chống trượt\n- Có thêm kệ dưới để sách, giỏ hoặc đồ trang trí\n- Tông màu trung tính, dễ phối với nhiều phong cách\n\nPhù hợp: Lối vào, hành lang, sau lưng sofa\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       2750000, 'images/products/ban-console.svg', 'Gỗ MDF phủ melamine, chân thép', '100 x 30 x 80 cm', 14, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Bàn Console Hiện Đại Chân Thép');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Bàn' LIMIT 1),
       'Bàn Ăn Tròn Mặt Đá Nung 4 Ghế',
       'Bàn ăn tròn mặt đá nung cao cấp, chống nóng, chống trầy và không thấm nước. Dáng tròn giúp mọi người ngồi quây quần gần nhau, rất hợp bữa cơm gia đình.\n\nĐặc điểm nổi bật:\n- Mặt đá nung dày, chịu nhiệt và chống bám bẩn\n- Chân gỗ sồi tự nhiên, kiểu dáng thon thanh lịch\n- Ngồi thoải mái từ 4 đến 5 người\n- Bề mặt dễ vệ sinh, chỉ cần lau bằng khăn ẩm\n\nPhù hợp: Phòng ăn, bếp liền phòng khách, căn hộ hiện đại\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       11500000, 'images/products/ban-an-tron.svg', 'Mặt đá nung, chân gỗ sồi', 'Ø 120 x 75 cm', 3, TRUE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Bàn Ăn Tròn Mặt Đá Nung 4 Ghế');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Ghế' LIMIT 1),
       'Ghế Bành Đơn Thư Giãn Bọc Nhung',
       'Ghế bành đơn bọc nhung mềm mịn, lưng ghế ôm nhẹ giúp ngồi đọc sách hoặc thư giãn rất dễ chịu. Là điểm nhấn màu sắc nổi bật cho phòng khách và phòng ngủ.\n\nĐặc điểm nổi bật:\n- Vải nhung chống bám bụi, giữ màu tốt\n- Đệm mút dày kết hợp lưng tựa nghiêng ôm lưng\n- Chân gỗ sồi tự nhiên, vát chéo thời trang\n- Kích thước gọn, dễ bố trí ở góc phòng\n\nPhù hợp: Góc đọc sách, phòng ngủ, phòng khách\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       3450000, 'images/Ghế Bành Đơn Thư Giãn Bọc Nhung.jpg', 'Vải nhung, chân gỗ sồi', '75 x 80 x 85 cm', 11, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Ghế Bành Đơn Thư Giãn Bọc Nhung');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Ghế' LIMIT 1),
       'Ghế Văn Phòng Công Thái Học Lưới Thoáng',
       'Ghế công thái học với lưng lưới thoáng khí và tựa đầu điều chỉnh, hỗ trợ cột sống khi làm việc nhiều giờ liên tục. Ngồi mát, không bí nóng.\n\nĐặc điểm nổi bật:\n- Lưng lưới đàn hồi, thông thoáng trong thời tiết nóng ẩm\n- Tựa đầu và tay vịn điều chỉnh độ cao\n- Cơ chế ngả lưng 120 độ, khóa nhiều vị trí\n- Piston class 3, bánh xe êm không trầy sàn\n\nPhù hợp: Làm việc tại nhà, văn phòng, học sinh sinh viên\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       3900000, 'images/Ghế Văn Phòng Công Thái Học Lưới Thoáng.jpg', 'Lưới thoáng khí, khung nhựa PP', '65 x 65 x 110-120 cm', 0, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Ghế Văn Phòng Công Thái Học Lưới Thoáng');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Ghế' LIMIT 1),
       'Ghế Đôn Gỗ Tròn Mặt Cong',
       'Ghế đôn gỗ tròn mặt cong ôm mông, nhỏ gọn và đa năng: dùng làm ghế ngồi, kệ để cây hoặc bàn cạnh sofa. Gỗ cao su tự nhiên, vân đẹp, sơn phủ an toàn.\n\nĐặc điểm nổi bật:\n- Gỗ cao su tự nhiên, xử lý chống mối mọt\n- Mặt cong nhẹ, ngồi êm hơn ghế đôn phẳng\n- Chịu tải đến 100 kg\n- Có thể xếp chồng khi không dùng\n\nPhù hợp: Phòng khách, ban công, góc trang trí\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       590000, 'images/Ghế Đôn Gỗ Tròn Mặt Cong.jpeg', 'Gỗ cao su tự nhiên', '35 x 35 x 45 cm', 40, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Ghế Đôn Gỗ Tròn Mặt Cong');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Tủ' LIMIT 1),
       'Tủ Sách 5 Tầng Khung Thép',
       'Tủ sách 5 tầng khung thép chắc chắn, mặt gỗ chống ẩm, trưng bày sách và đồ trang trí gọn đẹp. Thiết kế mở giúp không gian nhìn nhẹ và thoáng.\n\nĐặc điểm nổi bật:\n- Mỗi tầng chịu tải đến 20 kg\n- Khung thép sơn tĩnh điện chống gỉ\n- Có thể kê sát tường hoặc làm vách ngăn\n- Có kèm chốt cố định chống đổ\n\nPhù hợp: Phòng làm việc, phòng khách, phòng ngủ\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       2650000, 'images/Tủ Sách 5 Tầng Khung Thép.jpg', 'Gỗ MDF chống ẩm, khung thép', '80 x 30 x 180 cm', 18, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Tủ Sách 5 Tầng Khung Thép');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Tủ' LIMIT 1),
       'Tủ Giày Thông Minh 3 Tầng Lật',
       'Tủ giày 3 ngăn lật nghiêng, tiết kiệm diện tích mà vẫn chứa được 12 đến 15 đôi giày. Mặt trên rộng để chìa khóa, túi xách hoặc chậu cây nhỏ.\n\nĐặc điểm nổi bật:\n- Ngăn lật nghiêng dễ lấy, không bám bụi\n- Thân mỏng chỉ 35 cm, phù hợp lối vào chật\n- Có lỗ thoáng khí giúp khử mùi\n- Lắp ráp đơn giản, không cần khoan tường\n\nPhù hợp: Lối vào nhà, hành lang, căn hộ nhỏ\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       1850000, 'images/Tủ Giày Thông Minh 3 Tầng Lật.jpg', 'Gỗ công nghiệp phủ melamine', '80 x 35 x 120 cm', 22, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Tủ Giày Thông Minh 3 Tầng Lật');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Tủ' LIMIT 1),
       'Tủ Bếp Trên Dưới Hiện Đại Bộ 2m4',
       'Bộ tủ bếp trên dưới dài 2m4, bề mặt Acrylic bóng gương dễ lau dầu mỡ, tối ưu không gian lưu trữ cho gian bếp hiện đại.\n\nĐặc điểm nổi bật:\n- Cốt MDF chống ẩm lõi xanh, chống cong vênh\n- Ray giảm chấn, bản lề đóng êm\n- Mặt bàn đá nhân tạo chịu nhiệt (tùy chọn)\n- Có thể điều chỉnh kích thước theo mặt bằng\n\nPhù hợp: Bếp chung cư, nhà phố, căn hộ dịch vụ\n\nCó thể đo đạc và thiết kế theo yêu cầu, vui lòng liên hệ để được tư vấn.\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       24000000, 'images/Tủ Bếp Trên Dưới Hiện Đại Bộ 2m4.jpeg', 'MDF chống ẩm, bề mặt Acrylic', '240 x 60 x 220 cm', 2, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Tủ Bếp Trên Dưới Hiện Đại Bộ 2m4');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Giường' LIMIT 1),
       'Giường Ngủ Gỗ Sồi 1m6 Đầu Giường Nan Đứng',
       'Giường ngủ gỗ sồi tự nhiên, đầu giường nan đứng nhẹ nhàng, mang lại không gian phòng ngủ ấm áp và thư thái. Phần khung chắc, êm, không phát ra tiếng kêu khi sử dụng.\n\nĐặc điểm nổi bật:\n- Gỗ sồi tự nhiên sấy khô, sơn PU an toàn\n- Nan giường dày, chịu tải đến 300 kg\n- Phù hợp nệm 1m6 x 2m\n- Chân giường có nút chống trượt, bảo vệ sàn\n\nPhù hợp: Phòng ngủ vợ chồng, phòng ngủ master\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       7800000, 'images/Giường Ngủ Gỗ Sồi 1m6 Đầu Giường Nan Đứng.jpg', 'Gỗ sồi tự nhiên', '200 x 160 x 90 cm', 7, TRUE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Giường Ngủ Gỗ Sồi 1m6 Đầu Giường Nan Đứng');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Giường' LIMIT 1),
       'Giường Tầng Gỗ Thông Cho Bé',
       'Giường tầng gỗ thông tiết kiệm diện tích, an toàn cho bé với thanh chắn cao và cầu thang có tay vịn. Sơn gốc nước không mùi.\n\nĐặc điểm nổi bật:\n- Gỗ thông nhập khẩu, vân đẹp, nhẹ mà chắc\n- Thanh chắn cao 25 cm, cầu thang có tay vịn\n- Sơn gốc nước an toàn cho trẻ nhỏ\n- Có thể tách thành 2 giường đơn\n\nPhù hợp: Phòng trẻ em, phòng ngủ chung của hai bé\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       8900000, 'images/Giường Tầng Gỗ Thông Cho Bé.jpg', 'Gỗ thông nhập khẩu', '210 x 100 x 165 cm', 0, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Giường Tầng Gỗ Thông Cho Bé');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Giường' LIMIT 1),
       'Táp Đầu Giường 2 Ngăn Kéo',
       'Táp đầu giường 2 ngăn kéo vừa vặn để điện thoại, sách và đồ dùng cá nhân. Ray trượt êm, tay nắm đồng nhẹ nhàng tạo điểm nhấn tinh tế.\n\nĐặc điểm nổi bật:\n- Ngăn kéo ray giảm chấn, đóng êm\n- Mặt bàn rộng đủ đặt đèn ngủ và ly nước\n- Gỗ sồi tự nhiên phủ PU chống thấm\n- Bán lẻ hoặc mua đôi cho hai bên giường\n\nPhù hợp: Phòng ngủ, cạnh sofa, phòng khách\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       1350000, 'images/Táp Đầu Giường 2 Ngăn Kéo.jpeg', 'Gỗ sồi, tay nắm đồng', '45 x 40 x 50 cm', 30, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Táp Đầu Giường 2 Ngăn Kéo');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Decor' LIMIT 1),
       'Gương Tròn Khung Mây Treo Tường',
       'Gương tròn viền mây đan thủ công, tạo cảm giác nhẹ nhàng, gần gũi thiên nhiên. Vừa soi vừa trang trí, giúp không gian có chiều sâu và sáng hơn.\n\nĐặc điểm nổi bật:\n- Viền mây tự nhiên đan thủ công\n- Mặt gương cường lực chống vỡ\n- Có móc treo sẵn, treo ngang hoặc dọc đều được\n- Đường kính 70 cm, phù hợp nhiều vị trí\n\nPhù hợp: Phòng khách, phòng ngủ, lối vào\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       1150000, 'images/Gương Tròn Khung Mây Treo Tường.webp', 'Mây tự nhiên, kính cường lực', 'Ø 70 cm', 16, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Gương Tròn Khung Mây Treo Tường');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Decor' LIMIT 1),
       'Thảm Trải Sàn Lông Mềm 1m6 x 2m3',
       'Thảm lông mềm mịn như lông cừu, giữ ấm chân và làm đẹp phòng khách, phòng ngủ. Đế chống trượt giúp thảm không bị xô khi di chuyển.\n\nĐặc điểm nổi bật:\n- Sợi polyester mềm, ít rụng lông\n- Đế cao su chống trượt\n- Có thể giặt máy ở chế độ nhẹ hoặc giặt tay\n- Màu kem trung tính, dễ phối nội thất\n\nPhù hợp: Phòng khách, phòng ngủ, góc đọc sách\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       1890000, 'images/Thảm Trải Sàn Lông Mềm 1m6 x 2m3.webp', 'Sợi polyester lông mềm', '160 x 230 cm', 8, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Thảm Trải Sàn Lông Mềm 1m6 x 2m3');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Decor' LIMIT 1),
       'Bộ 3 Bình Gốm Trang Trí Men Mờ',
       'Bộ 3 bình gốm men mờ với các kích thước khác nhau, tạo bố cục tự nhiên khi trưng bày trên bàn console, kệ hoặc bàn ăn. Cắm hoa khô hoặc để trống đều đẹp.\n\nĐặc điểm nổi bật:\n- Gốm men mờ chống bám vân tay\n- 3 kích thước cao thấp tạo điểm nhấn\n- Đáy lót nỉ chống trầy mặt bàn\n- Dùng cắm hoa khô, cành lá trang trí\n\nPhù hợp: Bàn console, kệ trang trí, bàn ăn\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       680000, 'images/Bộ 3 Bình Gốm Trang Trí Men Mờ.webp', 'Gốm sứ men mờ', 'Cao 15 / 22 / 30 cm', 35, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Bộ 3 Bình Gốm Trang Trí Men Mờ');

INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT (SELECT id FROM categories WHERE name = 'Decor' LIMIT 1),
       'Đèn Sàn Cung Trần Chao Vải',
       'Đèn sàn cong thanh lịch với chao vải tán sáng dịu, tạo không gian ấm áp cho góc đọc sách hoặc cạnh sofa. Thân kim loại mảnh, đế tròn nặng giữ đèn vững.\n\nĐặc điểm nổi bật:\n- Thân kim loại sơn tĩnh điện, bền màu\n- Chao vải cho ánh sáng vàng ấm dịu mắt\n- Công tắc dây tiện lợi, dây dài 2 m\n- Dùng bóng đèn E27 (không kèm bóng)\n\nPhù hợp: Cạnh sofa, góc đọc sách, phòng ngủ\n\nBảo hành 24 tháng. Miễn phí giao hàng cho đơn từ 5.000.000 đ.',
       2350000, 'images/Đèn Sàn Cung Trần Chao Vải.jpg', 'Kim loại sơn tĩnh điện, chao vải', '40 x 40 x 170 cm', 5, FALSE
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM products WHERE name = 'Đèn Sàn Cung Trần Chao Vải');

-- Bổ sung để mỗi danh mục có đủ 6 sản phẩm trong bộ dữ liệu mẫu.
INSERT INTO products (category_id, name, description, price, image, material, dimensions, stock, is_featured)
SELECT c.id, 'Sofa Văng Nỉ Kem 2 Chỗ',
       'Sofa văng 2 chỗ bọc nỉ màu kem trang nhã, thiết kế gọn gàng cho phòng khách hiện đại hoặc căn hộ nhỏ.',
       6200000, 'images/Sofa Văng Nỉ Kem 2 Chỗ.jpg', 'Khung gỗ, vải nỉ', '180 x 85 x 80 cm', 8, FALSE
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

UPDATE products SET image = CASE name
  WHEN 'Bàn ăn tròn gỗ sồi' THEN 'images/ban-an-tron-go-soi.png'
  WHEN 'Bàn Ăn Gỗ Sồi' THEN 'images/Bàn Ăn Gỗ Sồi.jpg'
  WHEN 'Bàn Trà Kính' THEN 'images/Bàn Trà Kính.jpg'
  WHEN 'Bàn Làm Việc Gỗ Óc Chó Chân Sắt' THEN 'images/Bàn Làm Việc Gỗ Óc Chó Chân Sắt.webp'
  WHEN 'Bàn Console Hiện Đại Chân Thép' THEN 'images/Bàn Console Hiện Đại Chân Thép.jpg'
  WHEN 'Bàn Ăn Tròn Mặt Đá Nung 4 Ghế' THEN 'images/Bàn Ăn Tròn Mặt Đá Nung 4 Ghế.jpg'
  ELSE image
END
WHERE name IN (
  'Bàn ăn tròn gỗ sồi',
  'Bàn Ăn Gỗ Sồi',
  'Bàn Trà Kính',
  'Bàn Làm Việc Gỗ Óc Chó Chân Sắt',
  'Bàn Console Hiện Đại Chân Thép',
  'Bàn Ăn Tròn Mặt Đá Nung 4 Ghế'
);


-- ---------------------------------------------------------------- Tài khoản mẫu (mật khẩu: 123456)
INSERT INTO users (username, email, password, full_name, phone, address, role) VALUES
('admin',     'admin@noithat.com',  '$2y$10$uVoW2NaZ9ikwBksdg.eUAerdOgciornDc/flYe6rt3Iq50qJBFXIW', 'Admin User',   '0901234567', 'Hà Nội',         'admin'),
('customer1', 'customer@gmail.com', '$2y$10$uVoW2NaZ9ikwBksdg.eUAerdOgciornDc/flYe6rt3Iq50qJBFXIW', 'Nguyễn Văn A', '0912345678', 'TP Hồ Chí Minh', 'customer');
