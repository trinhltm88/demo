<?php

function run_category_products_migration() {
  db()->exec(
    'CREATE TABLE IF NOT EXISTS app_migrations (
       version VARCHAR(100) PRIMARY KEY,
       applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
  );

  $version = 'category_products_v1';
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật danh mục sản phẩm.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    $products = [
      [
        'category' => 'Ghế',
        'name' => 'Ghế Ăn Gỗ Sồi Lưng Cong',
        'description' => 'Ghế ăn gỗ sồi với phần lưng cong ôm nhẹ, kiểu dáng thanh lịch và dễ phối cùng nhiều mẫu bàn ăn.',
        'price' => 1250000,
        'image' => 'images/Ghế Ăn Gỗ Sồi Lưng Cong.jpeg',
        'material' => 'Gỗ sồi tự nhiên',
        'dimensions' => '45 x 48 x 82 cm',
        'stock' => 12,
      ],
      [
        'category' => 'Bàn',
        'name' => 'Bàn Ăn Gỗ Sồi Chân Trụ',
        'description' => 'Bàn ăn gỗ sồi thiết kế chân trụ vững chắc, mặt bàn rộng rãi và tông màu gỗ ấm áp cho không gian sum họp gia đình.',
        'price' => 7200000,
        'image' => 'images/table.svg',
        'material' => 'Gỗ sồi tự nhiên',
        'dimensions' => '140 x 80 x 75 cm',
        'stock' => 6,
      ],
      [
        'category' => 'Giường',
        'name' => 'Giường Ngủ Gỗ Tự Nhiên 1m8',
        'description' => 'Giường ngủ kích thước 1m8 với thiết kế tối giản, khung gỗ chắc chắn và tông màu tự nhiên ấm áp.',
        'price' => 10800000,
        'image' => 'images/Giường Ngủ Gỗ Tự Nhiên 1m8.jpeg',
        'material' => 'Gỗ tự nhiên',
        'dimensions' => '200 x 180 x 90 cm',
        'stock' => 4,
      ],
      [
        'category' => 'Tủ',
        'name' => 'Kệ Trang Trí Gỗ 4 Tầng',
        'description' => 'Kệ gỗ 4 tầng thiết kế mở, phù hợp trưng bày sách, chậu cây và đồ trang trí trong phòng khách hoặc phòng làm việc.',
        'price' => 3200000,
        'image' => 'images/Kệ Trang Trí Gỗ 4 Tầng.jpg',
        'material' => 'Gỗ công nghiệp',
        'dimensions' => '80 x 35 x 160 cm',
        'stock' => 7,
      ],
    ];

    $pdo = db();
    $pdo->beginTransaction();
    try {
      foreach ($products as $product) {
        $category = db_one('SELECT id FROM categories WHERE name = ? FOR UPDATE', [$product['category']]);
        if (!$category) {
          throw new RuntimeException('Không tìm thấy danh mục: ' . $product['category']);
        }

        $categoryId = (int)$category['id'];
        $count = db_one('SELECT COUNT(*) AS total FROM products WHERE category_id = ?', [$categoryId]);
        if ((int)$count['total'] >= 6) continue;

        db_run(
          'INSERT INTO products
             (category_id, name, description, price, image, material, dimensions, stock, is_featured)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)',
          [
            $categoryId,
            $product['name'],
            $product['description'],
            $product['price'],
            $product['image'],
            $product['material'],
            $product['dimensions'],
            $product['stock'],
          ]
        );

        $count = db_one('SELECT COUNT(*) AS total FROM products WHERE category_id = ?', [$categoryId]);
        if ((int)$count['total'] < 6) {
          throw new RuntimeException('Không thể bổ sung đủ 6 sản phẩm cho danh mục: ' . $product['category']);
        }
      }

      db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
      $pdo->commit();
    } catch (Throwable $error) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      throw $error;
    }
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

/** Đánh giá sản phẩm sau khi đơn được giao và phản hồi của cửa hàng. */
function run_product_reviews_migration() {
  db()->exec(
    'CREATE TABLE IF NOT EXISTS product_reviews (
       id INT PRIMARY KEY AUTO_INCREMENT,
       order_id INT NOT NULL,
       product_id INT NOT NULL,
       user_id INT NOT NULL,
       rating TINYINT UNSIGNED NOT NULL,
       comment TEXT NOT NULL,
       status ENUM(\'pending\', \'replied\', \'hidden\') NOT NULL DEFAULT \'pending\',
       reply TEXT NULL,
       replied_by INT NULL,
       created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
       updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
       UNIQUE KEY uq_review_order_product_user (order_id, product_id, user_id),
       INDEX idx_review_product_status (product_id, status),
       CONSTRAINT fk_review_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
       CONSTRAINT fk_review_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
       CONSTRAINT fk_review_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
  );
}

/** Rút gọn toàn bộ mã đơn hàng hiện có và các đơn mới sau này dùng đúng 4 ký tự. */
function run_short_order_codes_migration() {
  db()->exec(
    'CREATE TABLE IF NOT EXISTS app_migrations (
       version VARCHAR(100) PRIMARY KEY,
       applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
  );

  $version = 'short_order_codes_v1';
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật mã đơn hàng.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    $orders = db_all('SELECT id, order_code FROM orders ORDER BY id');
    $used = [];
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    foreach ($orders as $order) {
      $code = strtoupper((string)$order['order_code']);
      if (preg_match('/^[A-Z2-9]{4}$/', $code)) $used[$code] = true;
    }

    foreach ($orders as $order) {
      $oldCode = strtoupper((string)$order['order_code']);
      if (preg_match('/^[A-Z2-9]{4}$/', $oldCode)) continue;

      do {
        $code = '';
        for ($i = 0; $i < 4; $i++) {
          $code .= $chars[random_int(0, strlen($chars) - 1)];
        }
      } while (isset($used[$code]) || db_one('SELECT id FROM orders WHERE order_code = ?', [$code]));

      db_run('UPDATE orders SET order_code = ? WHERE id = ?', [$code, (int)$order['id']]);
      $used[$code] = true;
    }

    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_employee_management_migration() {
  $version = 'employee_management_v1';
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật hồ sơ nhân viên.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    db()->exec(
      "CREATE TABLE IF NOT EXISTS employees (
        id INT PRIMARY KEY AUTO_INCREMENT,
        full_name VARCHAR(100) NOT NULL,
        email VARCHAR(150) NOT NULL UNIQUE,
        phone VARCHAR(20) NULL,
        department VARCHAR(100) NOT NULL,
        position VARCHAR(100) NOT NULL,
        employment_type ENUM('full_time', 'part_time', 'contract') NOT NULL DEFAULT 'full_time',
        hire_date DATE NOT NULL,
        salary DECIMAL(14, 2) NOT NULL DEFAULT 0,
        status ENUM('active', 'on_leave', 'onboarding', 'inactive') NOT NULL DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_employees_status (status),
        INDEX idx_employees_department (department)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_employee_accounts_migration() {
  $version = 'employee_accounts_v1';
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật tài khoản nhân viên.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    $hasUserId = db_one(
      "SELECT COLUMN_NAME FROM information_schema.COLUMNS
       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'user_id'"
    );
    if (!$hasUserId) {
      db()->exec('ALTER TABLE employees ADD COLUMN user_id INT NULL');
    }

    $hasUniqueUserIndex = db_one(
      "SELECT INDEX_NAME FROM information_schema.STATISTICS
       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'user_id' AND NON_UNIQUE = 0"
    );
    if (!$hasUniqueUserIndex) {
      db()->exec('ALTER TABLE employees ADD UNIQUE KEY uq_employees_user_id (user_id)');
    }

    $hasUserForeignKey = db_one(
      "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees'
         AND COLUMN_NAME = 'user_id' AND REFERENCED_TABLE_NAME = 'users'"
    );
    if (!$hasUserForeignKey) {
      db()->exec('ALTER TABLE employees ADD CONSTRAINT fk_employees_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL');
    }

    db()->exec("ALTER TABLE users MODIFY username VARCHAR(100) NOT NULL, MODIFY role ENUM('customer', 'admin', 'employee') NOT NULL DEFAULT 'customer'");
    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_employee_profile_fields_migration() {
  $version = 'employee_profile_fields_v1';
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật thông tin nhân viên.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    $columns = [
      'country' => "VARCHAR(100) NOT NULL DEFAULT 'Việt Nam'",
      'manager_employee_id' => 'INT NULL',
      'office' => "VARCHAR(100) NOT NULL DEFAULT ''",
      'photo' => 'VARCHAR(255) NULL',
      'salary_currency' => "CHAR(3) NOT NULL DEFAULT 'VND'",
      'salary_frequency' => "ENUM('hourly', 'daily', 'weekly', 'monthly', 'yearly') NOT NULL DEFAULT 'monthly'",
    ];
    foreach ($columns as $column => $definition) {
      if (!db_one(
        'SELECT COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'employees\' AND COLUMN_NAME = ?',
        [$column]
      )) {
        db()->exec('ALTER TABLE employees ADD COLUMN ' . $column . ' ' . $definition);
      }
    }

    if (!db_one(
      "SELECT INDEX_NAME FROM information_schema.STATISTICS
       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees'
         AND COLUMN_NAME = 'manager_employee_id'"
    )) {
      db()->exec('ALTER TABLE employees ADD INDEX idx_employees_manager (manager_employee_id)');
    }
    if (!db_one(
      "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees'
         AND COLUMN_NAME = 'manager_employee_id' AND REFERENCED_TABLE_NAME = 'employees'"
    )) {
      db()->exec(
        'ALTER TABLE employees ADD CONSTRAINT fk_employees_manager
         FOREIGN KEY (manager_employee_id) REFERENCES employees(id) ON DELETE SET NULL'
      );
    }

    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_admin_features_migration() {
  $version = 'admin_employee_customer_features_v1';
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật quyền và hồ sơ khách hàng.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    $userColumns = [
      'is_active' => 'TINYINT(1) NOT NULL DEFAULT 1',
      'must_change_password' => 'TINYINT(1) NOT NULL DEFAULT 0',
      'internal_note' => 'TEXT NULL',
      'customer_tier' => "ENUM('regular', 'vip') NOT NULL DEFAULT 'regular'",
    ];
    foreach ($userColumns as $column => $definition) {
      if (!db_one(
        'SELECT COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'users\' AND COLUMN_NAME = ?',
        [$column]
      )) {
        db()->exec('ALTER TABLE users ADD COLUMN ' . $column . ' ' . $definition);
      }
    }

    if (!db_one(
      "SELECT COLUMN_NAME FROM information_schema.COLUMNS
       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'previous_status'"
    )) {
      db()->exec("ALTER TABLE employees ADD COLUMN previous_status ENUM('active', 'on_leave', 'onboarding') NULL AFTER status");
    }

    db()->exec(
      "CREATE TABLE IF NOT EXISTS employee_history (
        id INT PRIMARY KEY AUTO_INCREMENT,
        employee_id INT NOT NULL,
        actor_user_id INT NULL,
        action VARCHAR(40) NOT NULL,
        details TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_employee_history_employee (employee_id, created_at),
        CONSTRAINT fk_employee_history_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
        CONSTRAINT fk_employee_history_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_employee_first_login_scope_migration() {
  $version = 'employee_first_login_scope_v2';
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật mật khẩu đăng nhập nhân viên.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    db_run(
      "UPDATE users u
       JOIN employees e ON e.user_id = u.id
       SET u.must_change_password = 0
       WHERE u.role = 'employee'
         AND u.created_at <= (
           SELECT applied_at FROM app_migrations
           WHERE version = 'admin_employee_customer_features_v1'
         )"
    );
    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function employee_history_log($employeeId, $action, array $details = []) {
  $actor = current_user();
  db_run(
    'INSERT INTO employee_history (employee_id, actor_user_id, action, details) VALUES (?, ?, ?, ?)',
    [
      (int)$employeeId,
      $actor ? (int)$actor['id'] : null,
      $action,
      $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
    ]
  );
}

function run_shelf_product_image_migration() {
  $version = 'shelf_product_image_v1';
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật ảnh sản phẩm kệ.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    $pdo = db();
    $pdo->beginTransaction();
    try {
      db_run(
        'UPDATE products SET image = ? WHERE name = ?',
        ['images/shelf.png', 'Kệ Trang Trí Gỗ 4 Tầng']
      );
      db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
      $pdo->commit();
    } catch (Throwable $error) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      throw $error;
    }
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_sofa_product_migration() {
  $version = 'sofa_product_v1';
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa bổ sung sản phẩm sofa.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    $pdo = db();
    $pdo->beginTransaction();
    try {
      if (!db_one('SELECT id FROM products WHERE name = ?', ['Sofa Văng Nỉ Kem 2 Chỗ'])) {
        $category = db_one('SELECT id FROM categories WHERE name = ? FOR UPDATE', ['Sofa']);
        if (!$category) {
          throw new RuntimeException('Không tìm thấy danh mục Sofa.');
        }

        $count = db_one('SELECT COUNT(*) AS total FROM products WHERE category_id = ?', [(int)$category['id']]);
        if ((int)$count['total'] < 6) {
          db_run(
            'INSERT INTO products
               (category_id, name, description, price, image, material, dimensions, stock, is_featured)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)',
            [
              (int)$category['id'],
              'Sofa Văng Nỉ Kem 2 Chỗ',
              'Sofa văng 2 chỗ bọc nỉ màu kem trang nhã, thiết kế gọn gàng cho phòng khách hiện đại hoặc căn hộ nhỏ.',
              6200000,
              'images/sofa.svg',
              'Khung gỗ, vải nỉ',
              '180 x 85 x 80 cm',
              8,
            ]
          );
        }
      }

      db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
      $pdo->commit();
    } catch (Throwable $error) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      throw $error;
    }
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_sofa_product_images_migration() {
  $version = 'sofa_product_images_v1';
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật ảnh các sản phẩm sofa.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    $images = [
      'Sofa Hiện Đại 3 chỗ' => 'images/Sofa Hiện Đại 3 chỗ.jpg',
      'Sofa Góc L' => 'images/Sofa Góc L.jpg',
      'Sofa Băng Vải Bố Scandinavian 2 Chỗ' => 'images/Sofa Băng Vải Bố Scandinavian 2 Chỗ.jpg',
      'Sofa Da Thật Chesterfield Cổ Điển' => 'images/Sofa Da Thật Chesterfield Cổ Điển.jpg',
      'Sofa Văng Nỉ Kem 2 Chỗ' => 'images/Sofa Văng Nỉ Kem 2 Chỗ.jpg',
    ];

    $pdo = db();
    $pdo->beginTransaction();
    try {
      foreach ($images as $name => $image) {
        db_run('UPDATE products SET image = ? WHERE name = ?', [$image, $name]);
      }
      db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
      $pdo->commit();
    } catch (Throwable $error) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      throw $error;
    }
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_cabinet_product_images_migration() {
  $version = 'cabinet_product_images_v1';
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật ảnh các sản phẩm tủ.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    $images = [
      'Tủ Giày Thông Minh 3 Tầng Lật' => 'images/Tủ Giày Thông Minh 3 Tầng Lật.jpg',
      'Tủ Quần Áo 3 Cánh' => 'images/Tủ Quần Áo 3 Cánh.jpg',
      'Tủ Sách 5 Tầng Khung Thép' => 'images/Tủ Sách 5 Tầng Khung Thép.jpg',
      'Tủ Bếp Trên Dưới Hiện Đại Bộ 2m4' => 'images/Tủ Bếp Trên Dưới Hiện Đại Bộ 2m4.jpeg',
      'Kệ Trang Trí Gỗ 4 Tầng' => 'images/Kệ Trang Trí Gỗ 4 Tầng.jpg',
    ];

    $pdo = db();
    $pdo->beginTransaction();
    try {
      foreach ($images as $name => $image) {
        db_run('UPDATE products SET image = ? WHERE name = ?', [$image, $name]);
      }
      db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
      $pdo->commit();
    } catch (Throwable $error) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      throw $error;
    }
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_table_product_images_migration() {
  $version = 'table_product_images_v1';
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật ảnh các sản phẩm bàn.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    $images = [
      'Bàn ăn tròn gỗ sồi' => 'images/ban-an-tron-go-soi.png',
      'Bàn Ăn Gỗ Sồi' => 'images/Bàn Ăn Gỗ Sồi.jpg',
      'Bàn Trà Kính' => 'images/Bàn Trà Kính.jpg',
      'Bàn Làm Việc Gỗ Óc Chó Chân Sắt' => 'images/Bàn Làm Việc Gỗ Óc Chó Chân Sắt.webp',
      'Bàn Console Hiện Đại Chân Thép' => 'images/Bàn Console Hiện Đại Chân Thép.jpg',
      'Bàn Ăn Tròn Mặt Đá Nung 4 Ghế' => 'images/Bàn Ăn Tròn Mặt Đá Nung 4 Ghế.jpg',
    ];

    $pdo = db();
    $pdo->beginTransaction();
    try {
      foreach ($images as $name => $image) {
        db_run('UPDATE products SET image = ? WHERE name = ?', [$image, $name]);
      }
      db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
      $pdo->commit();
    } catch (Throwable $error) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      throw $error;
    }
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_chair_product_images_migration() {
  $version = 'chair_product_images_v1';
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật ảnh các sản phẩm ghế.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    $images = [
      'Ghế Ăn Gỗ Sồi Lưng Cong' => 'images/Ghế Ăn Gỗ Sồi Lưng Cong.jpeg',
      'Ghế Ăn Gỗ' => 'images/Ghế Ăn Gỗ.jpeg',
      'Ghế Bành Đơn Thư Giãn Bọc Nhung' => 'images/Ghế Bành Đơn Thư Giãn Bọc Nhung.jpg',
      'Ghế Văn Phòng Công Thái Học Lưới Thoáng' => 'images/Ghế Văn Phòng Công Thái Học Lưới Thoáng.jpg',
      'Ghế Đôn Gỗ Tròn Mặt Cong' => 'images/Ghế Đôn Gỗ Tròn Mặt Cong.jpeg',
    ];

    $pdo = db();
    $pdo->beginTransaction();
    try {
      foreach ($images as $name => $image) {
        db_run('UPDATE products SET image = ? WHERE name = ?', [$image, $name]);
      }
      db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
      $pdo->commit();
    } catch (Throwable $error) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      throw $error;
    }
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_decor_product_images_migration() {
  $version = 'decor_product_images_v1';
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật ảnh các sản phẩm decor.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    $images = [
      'Đèn Trang Trí' => 'images/Đèn Trang Trí.jpg',
      'Gương Tròn Khung Mây Treo Tường' => 'images/Gương Tròn Khung Mây Treo Tường.webp',
      'Thảm Trải Sàn Lông Mềm 1m6 x 2m3' => 'images/Thảm Trải Sàn Lông Mềm 1m6 x 2m3.webp',
      'Bộ 3 Bình Gốm Trang Trí Men Mờ' => 'images/Bộ 3 Bình Gốm Trang Trí Men Mờ.webp',
      'Đèn Sàn Cung Trần Chao Vải' => 'images/Đèn Sàn Cung Trần Chao Vải.jpg',
    ];

    $pdo = db();
    $pdo->beginTransaction();
    try {
      foreach ($images as $name => $image) {
        db_run('UPDATE products SET image = ? WHERE name = ?', [$image, $name]);
      }
      db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
      $pdo->commit();
    } catch (Throwable $error) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      throw $error;
    }
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_bedroom_product_images_migration() {
  $version = 'bedroom_product_images_v1';
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật ảnh sản phẩm phòng ngủ.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    $images = [
      'Giường Ngủ Gỗ Sồi 1m6 Đầu Giường Nan Đứng' => 'images/Giường Ngủ Gỗ Sồi 1m6 Đầu Giường Nan Đứng.jpg',
      'Giường Ngủ Gỗ Tự Nhiên 1m8' => 'images/Giường Ngủ Gỗ Tự Nhiên 1m8.jpeg',
      'Giường Ngủ King Size' => 'images/Giường Ngủ King Size.jpg',
      'Giường Tầng Gỗ Thông Cho Bé' => 'images/Giường Tầng Gỗ Thông Cho Bé.jpg',
      'Táp Đầu Giường 2 Ngăn Kéo' => 'images/Táp Đầu Giường 2 Ngăn Kéo.jpeg',
    ];

    $pdo = db();
    $pdo->beginTransaction();
    try {
      foreach ($images as $name => $image) {
        db_run('UPDATE products SET image = ? WHERE name = ?', [$image, $name]);
      }
      db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
      $pdo->commit();
    } catch (Throwable $error) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      throw $error;
    }
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_product_gallery_migration() {
  $version = 'product_gallery_v1';
  db()->exec(
    'CREATE TABLE IF NOT EXISTS app_migrations (
       version VARCHAR(100) PRIMARY KEY,
       applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
  );
  if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật bộ ảnh sản phẩm.');
  }
  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    db()->exec(
      'CREATE TABLE IF NOT EXISTS product_images (
         id INT PRIMARY KEY AUTO_INCREMENT,
         product_id INT NOT NULL,
         path VARCHAR(500) NOT NULL,
         sort_order INT NOT NULL DEFAULT 0,
         created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
         INDEX idx_product_images_product (product_id, sort_order),
         CONSTRAINT fk_product_images_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    // Đưa ảnh đại diện hiện có của từng sản phẩm vào bộ ảnh (làm ảnh đầu tiên)
    db()->exec(
      "INSERT INTO product_images (product_id, path, sort_order)
       SELECT p.id, p.image, 0 FROM products p
       WHERE p.image IS NOT NULL AND p.image <> ''
         AND NOT EXISTS (SELECT 1 FROM product_images i WHERE i.product_id = p.id)"
    );
    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_stock_receipts_migration() {
  $version = 'stock_receipts_v1';
  db()->exec(
    'CREATE TABLE IF NOT EXISTS app_migrations (
       version VARCHAR(100) PRIMARY KEY,
       applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
  );
  if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật phiếu nhập hàng.');
  }
  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    db()->exec(
      'CREATE TABLE IF NOT EXISTS stock_receipts (
         id INT PRIMARY KEY AUTO_INCREMENT,
         receipt_code VARCHAR(30) NOT NULL UNIQUE,
         supplier VARCHAR(200) NULL,
         note VARCHAR(500) NULL,
         created_by INT NULL,
         created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
         CONSTRAINT fk_receipts_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    db()->exec(
      'CREATE TABLE IF NOT EXISTS stock_receipt_items (
         id INT PRIMARY KEY AUTO_INCREMENT,
         receipt_id INT NOT NULL,
         product_id INT NULL,
         product_name VARCHAR(200) NOT NULL,
         quantity INT NOT NULL,
         INDEX idx_receipt_items_receipt (receipt_id),
         CONSTRAINT fk_receipt_items_receipt FOREIGN KEY (receipt_id) REFERENCES stock_receipts(id) ON DELETE CASCADE,
         CONSTRAINT fk_receipt_items_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_receipt_unit_price_migration() {
  $version = 'receipt_unit_price_v1';
  if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật giá nhập phiếu nhập.');
  }
  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;
    $has = db_one(
      "SELECT COUNT(*) AS n FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_receipt_items' AND COLUMN_NAME = 'unit_price'"
    );
    if ((int)$has['n'] === 0) {
      // Phiếu cũ (chưa có giá nhập) giữ giá = 0
      db()->exec('ALTER TABLE stock_receipt_items ADD COLUMN unit_price DECIMAL(12,0) NOT NULL DEFAULT 0 AFTER quantity');
    }
    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_product_active_migration() {
  $version = 'product_active_v1';
  if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật trạng thái bán sản phẩm.');
  }
  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;
    $has = db_one(
      "SELECT COUNT(*) AS n FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'is_active'"
    );
    if ((int)$has['n'] === 0) {
      // 1 = đang bán, 0 = ngừng bán (ẩn khỏi cửa hàng nhưng vẫn giữ dữ liệu, đơn hàng, phiếu nhập)
      db()->exec('ALTER TABLE products ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER is_featured');
    }
    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_product_history_migration() {
  $version = 'product_history_v1';
  if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa tạo bảng lịch sử sản phẩm.');
  }
  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;
    db()->exec(
      'CREATE TABLE IF NOT EXISTS product_history (
         id INT PRIMARY KEY AUTO_INCREMENT,
         product_id INT NULL,
         product_name VARCHAR(200) NOT NULL,
         action VARCHAR(20) NOT NULL,
         changes MEDIUMTEXT NOT NULL,
         admin_id INT NULL,
         admin_name VARCHAR(100) NULL,
         created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
         INDEX idx_ph_product (product_id),
         INDEX idx_ph_created (created_at)
       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_order_delivered_at_migration() {
  $version = 'order_delivered_at_v1';
  if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật ngày giao hàng.');
  }
  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;
    $has = db_one(
      "SELECT COUNT(*) AS n FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'delivered_at'"
    );
    if ((int)$has['n'] === 0) {
      db()->exec('ALTER TABLE orders ADD COLUMN delivered_at DATETIME NULL');
    }
    // Đơn đã giao từ trước: lấy thời điểm cập nhật cuối cùng làm ngày giao
    db()->exec("UPDATE orders SET delivered_at = updated_at WHERE status = 'delivered' AND delivered_at IS NULL");
    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

/**
 * Chốt giá vốn tại thời điểm bán: thêm order_items.unit_cost (giá vốn / 1 sản phẩm lúc đặt hàng).
 * Dòng hàng đã có từ trước được điền một lần bằng giá vốn bình quân hiện tại rồi giữ cố định từ đó.
 */
function run_order_item_cost_migration() {
  $version = 'order_item_unit_cost_v1';
  if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật giá vốn đơn hàng.');
  }
  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;
    $has = db_one(
      "SELECT COUNT(*) AS n FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_items' AND COLUMN_NAME = 'unit_cost'"
    );
    if ((int)$has['n'] === 0) {
      db()->exec('ALTER TABLE order_items ADD COLUMN unit_cost DECIMAL(14,2) NULL AFTER price');
    }
    db()->exec('UPDATE order_items oi JOIN ' . revenue_cost_subquery() . ' c ON c.product_id = oi.product_id
                   SET oi.unit_cost = c.avg_cost WHERE oi.unit_cost IS NULL');
    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

/** Thêm orders.cancelled_by và bảng order_status_history (lịch sử đổi trạng thái đơn hàng). */
function run_order_history_migration() {
  $version = 'order_history_v1';
  if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật lịch sử đơn hàng.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;
    $has = db_one(
      "SELECT COUNT(*) AS n FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'cancelled_by'"
    );
    if ((int)$has['n'] === 0) {
      db()->exec('ALTER TABLE orders ADD COLUMN cancelled_by VARCHAR(20) NULL AFTER cancel_reason');
    }
    db()->exec("UPDATE orders SET cancelled_by = 'system' WHERE status = 'cancelled' AND cancelled_by IS NULL AND cancel_reason LIKE 'Quá hạn%'");
    db()->exec("UPDATE orders SET cancelled_by = 'customer' WHERE status = 'cancelled' AND cancelled_by IS NULL AND cancel_reason IS NOT NULL");

    db()->exec(
      "CREATE TABLE IF NOT EXISTS order_status_history (
         id INT PRIMARY KEY AUTO_INCREMENT,
         order_id INT NOT NULL,
         from_status VARCHAR(20) NULL,
         to_status VARCHAR(20) NOT NULL,
         actor_type VARCHAR(20) NOT NULL DEFAULT 'system',
         actor_user_id INT NULL,
         actor_name VARCHAR(150) NULL,
         note VARCHAR(600) NULL,
         created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
         INDEX idx_osh_order (order_id, id),
         FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    // Đơn có từ trước: dựng mốc "Đặt hàng" và (nếu đã đổi trạng thái) một mốc chung cho trạng thái hiện tại
    db()->exec(
      "INSERT INTO order_status_history (order_id, from_status, to_status, actor_type, actor_name, note, created_at)
       SELECT id, NULL, 'pending', 'customer', NULL, NULL, created_at FROM orders"
    );
    db()->exec(
      "INSERT INTO order_status_history (order_id, from_status, to_status, actor_type, actor_name, note, created_at)
       SELECT id, 'pending', status,
              CASE cancelled_by WHEN 'customer' THEN 'customer' WHEN 'system' THEN 'system' ELSE 'unknown' END,
              NULL, CONCAT('Dữ liệu trước khi có lịch sử chi tiết', IF(cancel_reason IS NOT NULL, CONCAT('. Lý do hủy: ', cancel_reason), '')),
              COALESCE(delivered_at, updated_at)
         FROM orders WHERE status <> 'pending'"
    );
    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

function run_admin_content_migration() {
  db()->exec(
    'CREATE TABLE IF NOT EXISTS app_migrations (
       version VARCHAR(100) PRIMARY KEY,
       applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
  );

  $version = 'admin_content_management_v1';
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật nội dung cửa hàng.');
  }

  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;

    db()->exec(
      'CREATE TABLE IF NOT EXISTS brands (
         id INT PRIMARY KEY AUTO_INCREMENT,
         name VARCHAR(120) NOT NULL UNIQUE,
         description TEXT NULL,
         created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    if (!db_one(
      "SELECT COLUMN_NAME FROM information_schema.COLUMNS
       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'brand_id'"
    )) {
      db()->exec('ALTER TABLE products ADD COLUMN brand_id INT NULL AFTER category_id');
    }
    if (!db_one(
      "SELECT INDEX_NAME FROM information_schema.STATISTICS
       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND INDEX_NAME = 'idx_products_brand'"
    )) {
      db()->exec('ALTER TABLE products ADD INDEX idx_products_brand (brand_id)');
    }
    if (!db_one(
      "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND CONSTRAINT_NAME = 'fk_products_brand'"
    )) {
      db()->exec('ALTER TABLE products ADD CONSTRAINT fk_products_brand FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE SET NULL');
    }

    db()->exec(
      'CREATE TABLE IF NOT EXISTS banners (
         id INT PRIMARY KEY AUTO_INCREMENT,
         title VARCHAR(150) NOT NULL,
         image VARCHAR(500) NOT NULL,
         link VARCHAR(500) NULL,
         sort_order INT NOT NULL DEFAULT 0,
         is_active TINYINT(1) NOT NULL DEFAULT 1,
         created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
         updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
         INDEX idx_banners_active_order (is_active, sort_order, id)
       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    db()->exec(
      'CREATE TABLE IF NOT EXISTS blog_posts (
         id INT PRIMARY KEY AUTO_INCREMENT,
         title VARCHAR(200) NOT NULL,
         summary VARCHAR(500) NULL,
         content MEDIUMTEXT NOT NULL,
         status ENUM(\'draft\', \'published\') NOT NULL DEFAULT \'draft\',
         published_at DATETIME NULL,
         created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
         updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
         INDEX idx_blog_posts_status_date (status, published_at, id)
       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    db()->exec(
      'CREATE TABLE IF NOT EXISTS storefront_settings (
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
       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    db_run(
      'INSERT IGNORE INTO storefront_settings
         (id, footer_brand_title, footer_description, footer_links_title, footer_home_label,
          footer_products_label, footer_blog_label, footer_contact_label, footer_support_title, footer_warranty,
          footer_shipping, footer_payment)
       VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
      ['FELIX', 'Sự hòa quyện giữa cũ và mới – nội thất cao cấp cho không gian sống của bạn.',
       'Liên kết', 'Trang chủ', 'Sản phẩm', 'Tin tức', 'Liên hệ', 'Hỗ trợ', 'Bảo hành 24 tháng',
       'Miễn phí giao hàng đơn từ 5.000.000 ₫', 'Thanh toán COD / thẻ Visa, Mastercard']
    );
    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

/** Đặt cọc cho đơn lớn: số tiền cọc / phần còn lại và trạng thái thanh toán phần còn lại sau khi giao. */
function run_order_deposit_migration() {
  $version = 'order_deposit_v1';
  if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật đặt cọc đơn hàng.');
  }
  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;
    $cols = [
      'deposit_amount'     => 'DECIMAL(14,2) NULL',
      'balance_amount'     => 'DECIMAL(14,2) NULL',
      'balance_status'     => 'VARCHAR(10) NULL',
      'balance_method'     => 'VARCHAR(10) NULL',
      'balance_paid_at'    => 'DATETIME NULL',
      'balance_txn_ref'    => 'VARCHAR(40) NULL',
      'balance_card_last4' => 'CHAR(4) NULL',
    ];
    foreach ($cols as $c => $def) {
      $has = db_one("SELECT COUNT(*) AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = ?", [$c]);
      if ((int)$has['n'] === 0) db()->exec('ALTER TABLE orders ADD COLUMN ' . $c . ' ' . $def);
    }
    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}

/** Phí vận chuyển theo khu vực: 3 bảng cấu hình + 3 cột trên orders (shipping_fee, shipping_zone, delivery_method). */
function run_shipping_migration() {
  $version = 'shipping_zones_v1';
  if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;
  $lock = db_one('SELECT GET_LOCK(?, 10) AS acquired', [$version]);
  if ((int)$lock['acquired'] !== 1) {
    throw new RuntimeException('Không lấy được khóa cập nhật phí vận chuyển.');
  }
  try {
    if (db_one('SELECT version FROM app_migrations WHERE version = ?', [$version])) return;
    db()->exec('CREATE TABLE IF NOT EXISTS shipping_zones (
      zone TINYINT UNSIGNED PRIMARY KEY,
      name VARCHAR(100) NOT NULL,
      fee DECIMAL(14,0) NOT NULL DEFAULT 0,
      free_pct TINYINT UNSIGNED NOT NULL DEFAULT 100
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    db()->exec("CREATE TABLE IF NOT EXISTS shipping_areas (
      province_id VARCHAR(10) NOT NULL,
      district_id VARCHAR(10) NOT NULL DEFAULT '',
      zone TINYINT UNSIGNED NOT NULL,
      PRIMARY KEY (province_id, district_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS shipping_settings (
      id TINYINT UNSIGNED PRIMARY KEY,
      free_threshold DECIMAL(14,0) NOT NULL DEFAULT 50000000,
      pickup_enabled TINYINT(1) NOT NULL DEFAULT 1,
      store_address VARCHAR(255) NOT NULL DEFAULT ''
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $cols = ['shipping_fee' => 'DECIMAL(14,2) NOT NULL DEFAULT 0', 'shipping_zone' => 'TINYINT UNSIGNED NULL',
             'delivery_method' => "VARCHAR(10) NOT NULL DEFAULT 'ship'"];
    foreach ($cols as $col => $def) {
      $has = db_one("SELECT COUNT(*) AS n FROM information_schema.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = ?", [$col]);
      if ((int)$has['n'] === 0) db()->exec("ALTER TABLE orders ADD COLUMN $col $def");
    }

    // Dữ liệu mặc định (chỉ nạp khi bảng còn trống)
    if (!db_one('SELECT zone FROM shipping_zones LIMIT 1')) {
      foreach ([[1, 'Vùng 1 – Nội thành TP.HCM', 50000, 100], [2, 'Vùng 2 – Ngoại thành & giáp ranh', 100000, 100],
                [3, 'Vùng 3 – Tỉnh gần (≈150 km)', 200000, 50], [4, 'Vùng 4 – Tỉnh xa', 350000, 50]] as $z) {
        db_run('INSERT INTO shipping_zones (zone, name, fee, free_pct) VALUES (?, ?, ?, ?)', $z);
      }
    }
    if (!db_one('SELECT id FROM shipping_settings WHERE id = 1')) {
      db_run('INSERT INTO shipping_settings (id, free_threshold, pickup_enabled, store_address) VALUES (1, 50000000, 1, ?)',
             ['Cửa hàng Nội Thất Felix, TP. Hồ Chí Minh']);
    }
    if (!db_one('SELECT province_id FROM shipping_areas LIMIT 1')) {
      $ins = db()->prepare('INSERT INTO shipping_areas (province_id, district_id, zone) VALUES (?, ?, ?)');
      $ngoai = ['787' => 2, '783' => 2, '784' => 2, '785' => 2, '786' => 2];   // Cần Giờ, Củ Chi, Hóc Môn, Bình Chánh, Nhà Bè
      foreach (vn_address_data() as $p) {
        if ($p[0] === '79') {   // TP.HCM: theo quận/huyện
          foreach ($p[2] as $q) $ins->execute(['79', (string)$q[0], $ngoai[(string)$q[0]] ?? 1]);
          $ins->execute(['79', '', 2]);
          continue;
        }
        $vung2 = ['74', '75', '80'];                                           // Bình Dương, Đồng Nai, Long An
        $vung3 = ['70', '72', '77', '82', '83', '84', '86', '87', '92', '93', '60'];   // Bình Phước, Tây Ninh, BR-VT, Tiền Giang, Bến Tre, Trà Vinh, Vĩnh Long, Đồng Tháp, Cần Thơ, Hậu Giang, Bình Thuận
        $ins->execute([(string)$p[0], '', in_array($p[0], $vung2, true) ? 2 : (in_array($p[0], $vung3, true) ? 3 : 4)]);
      }
    }
    // Chân trang cũ ghi "miễn phí từ 5 triệu": đổi theo quy tắc mới (chỉ khi chưa bị sửa tay)
    try {
      db_run("UPDATE storefront_settings SET footer_shipping = ? WHERE footer_shipping = ?",
        ['Miễn phí giao hàng nội thành TP.HCM đơn từ 50.000.000 ₫', 'Miễn phí giao hàng đơn từ 5.000.000 ₫']);
    } catch (Throwable $ex) { /* bảng chân trang chưa có thì bỏ qua */ }
    db_run('INSERT INTO app_migrations (version) VALUES (?)', [$version]);
  } finally {
    db_one('SELECT RELEASE_LOCK(?)', [$version]);
  }
}
