<?php
/**
 * Danh sách chất liệu dùng cho ô chọn ở form sản phẩm (bảng `materials`).
 * Bảng tự tạo và tự nạp dữ liệu ban đầu ở lần dùng đầu tiên; admin thêm chất liệu mới ngay trong form sản phẩm.
 * Sản phẩm vẫn lưu tên chất liệu dạng chữ trong products.material nên dữ liệu cũ không bị ảnh hưởng.
 */
function materials_default_list() {
  return [
    'Gỗ sồi tự nhiên', 'Gỗ óc chó tự nhiên', 'Gỗ thông', 'Gỗ cao su tự nhiên', 'Gỗ tự nhiên',
    'Gỗ công nghiệp', 'Gỗ MDF phủ melamine', 'MDF chống ẩm',
    'Da bò thật', 'Da công nghiệp', 'Vải bố', 'Vải nhung', 'Vải nỉ', 'Sợi polyester',
    'Kính cường lực', 'Kim loại sơn tĩnh điện', 'Thép', 'Sắt', 'Đồng thau',
    'Nhựa PP', 'Mây tre', 'Gốm sứ', 'Đá nung',
  ];
}

function ensure_materials_table() {
  static $done = false;
  if ($done) return;
  db()->exec("CREATE TABLE IF NOT EXISTS materials (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $row = db_one('SELECT COUNT(*) AS n FROM materials');
  if ((int)$row['n'] === 0) {   // dữ liệu ban đầu
    foreach (materials_default_list() as $m) db_run('INSERT IGNORE INTO materials (name) VALUES (?)', [$m]);
  }
  $done = true;
}

function materials_all() {
  ensure_materials_table();
  return array_column(db_all('SELECT name FROM materials ORDER BY name'), 'name');
}

/** Thêm chất liệu mới (bỏ qua nếu đã có, không phân biệt hoa/thường). Trả về tên chuẩn đang lưu. */
function materials_add($name) {
  ensure_materials_table();
  db_run('INSERT IGNORE INTO materials (name) VALUES (?)', [$name]);
  $row = db_one('SELECT name FROM materials WHERE name = ?', [$name]);
  return $row ? $row['name'] : $name;
}
