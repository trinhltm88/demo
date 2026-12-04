<?php
// Kết nối MySQL bằng PDO. Luôn dùng prepared statement (chống SQL Injection).

function db() {
  static $pdo = null;
  if ($pdo !== null) return $pdo;

  $c = $GLOBALS['config']['db'];
  $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4";
  try {
    $pdo = new PDO($dsn, $c['user'], $c['password'], [
      PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
  } catch (PDOException $ex) {
    error_log('DB connection failed: ' . $ex->getMessage());
    http_response_code(500);
    exit('Không kết nối được cơ sở dữ liệu. Hãy kiểm tra MySQL và file config.php.');
  }
  return $pdo;
}

/** SELECT nhiều dòng. */
function db_all($sql, array $params = []) {
  $st = db()->prepare($sql);
  $st->execute($params);
  return $st->fetchAll();
}

/** SELECT 1 dòng (hoặc null). */
function db_one($sql, array $params = []) {
  $st = db()->prepare($sql);
  $st->execute($params);
  $row = $st->fetch();
  return $row === false ? null : $row;
}

/** INSERT/UPDATE/DELETE, trả số dòng bị ảnh hưởng. */
function db_run($sql, array $params = []) {
  $st = db()->prepare($sql);
  $st->execute($params);
  return $st->rowCount();
}

/** Tìm sản phẩm theo id (giữ tên hàm của bản cũ). */
function timSanPham($id) {
  return db_one(
    'SELECT p.*, c.name AS category_name
     FROM products p LEFT JOIN categories c ON p.category_id = c.id
     WHERE p.id = ?',
    [(int)$id]
  );
}
