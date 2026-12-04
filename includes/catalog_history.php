<?php
/**
 * Lịch sử thay đổi danh mục và chất liệu (thêm mới, đổi tên, xóa) ở trang quản lý.
 * Bảng không có khóa ngoại để giữ lịch sử kể cả khi danh mục / chất liệu đã bị xóa.
 */
const CH_TYPES = [
  'category' => ['label' => 'danh mục', 'title' => 'Danh mục', 'manage' => 'admin/categories.php'],
  'material' => ['label' => 'chất liệu', 'title' => 'Chất liệu', 'manage' => 'admin/materials.php'],
];
const CH_ACTIONS = ['create' => 'Thêm mới', 'rename' => 'Đổi tên', 'delete' => 'Xóa'];

/** Tạo bảng nếu chưa có. Gọi ở đầu trang (trước khi mở transaction, vì DDL tự commit). */
function ensure_catalog_history_table() {
  static $done = false;
  if ($done) return;
  db()->exec("CREATE TABLE IF NOT EXISTS catalog_history (
    id INT PRIMARY KEY AUTO_INCREMENT,
    entity_type VARCHAR(20) NOT NULL,
    entity_id INT NULL,
    entity_name VARCHAR(200) NOT NULL,
    action VARCHAR(20) NOT NULL,
    old_value VARCHAR(200) NULL,
    new_value VARCHAR(200) NULL,
    note VARCHAR(300) NULL,
    admin_id INT NULL,
    admin_name VARCHAR(100) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ch_type (entity_type, created_at)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $done = true;
}

/** Ghi một dòng lịch sử. Lỗi ghi lịch sử không được làm hỏng thao tác chính. */
function catalog_history_log($type, $id, $name, $action, $old = null, $new = null, $note = null) {
  try {
    ensure_catalog_history_table();
    $u = function_exists('current_user') ? current_user() : null;
    $who = $u ? ($u['full_name'] ?: $u['username']) : null;
    db_run(
      'INSERT INTO catalog_history (entity_type, entity_id, entity_name, action, old_value, new_value, note, admin_id, admin_name)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
      [$type, $id ?: null, mb_substr((string)$name, 0, 200), $action, $old, $new, $note,
       $u ? (int)$u['id'] : null, $who !== null ? mb_substr($who, 0, 100) : null]
    );
  } catch (Throwable $ex) {
    error_log('catalog_history_log: ' . $ex->getMessage());
  }
}
