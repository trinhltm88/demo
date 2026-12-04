<?php
/**
 * Bộ ảnh (nhiều ảnh) của sản phẩm.
 *  - Bảng product_images: mỗi sản phẩm có nhiều dòng ảnh, sort_order = 0 là ảnh đại diện.
 *  - Cột products.image luôn được đồng bộ = ảnh đại diện, nên danh sách sản phẩm,
 *    giỏ hàng, đơn hàng... vẫn đọc ảnh như trước.
 *  - Ảnh do admin tải lên được lưu trong images/uploads/ với tên ngẫu nhiên.
 */

const PRODUCT_IMAGE_MAX_FILES = 8;                 // số ảnh tối đa cho mỗi sản phẩm
const PRODUCT_IMAGE_MAX_BYTES = 5 * 1024 * 1024;   // dung lượng tối đa mỗi ảnh (5 MB)
const PRODUCT_IMAGE_DIR = 'images/uploads';        // thư mục lưu ảnh tải lên (tính từ thư mục gốc site)

/** Các loại ảnh được nhận: MIME => phần mở rộng tệp. */
function product_image_types() {
  return ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
}

/** Danh sách ảnh của sản phẩm (ảnh đại diện đứng đầu). Tự nạp ảnh cũ trong products.image nếu chưa có dòng nào. */
function product_images_list($productId) {
  $pid = (int)$productId;
  $sql = 'SELECT id, path, sort_order FROM product_images WHERE product_id = ? ORDER BY sort_order, id';
  $rows = db_all($sql, [$pid]);
  if (!$rows) {
    $p = db_one('SELECT image FROM products WHERE id = ?', [$pid]);
    if ($p && trim((string)$p['image']) !== '') {
      db_run('INSERT INTO product_images (product_id, path, sort_order) VALUES (?, ?, 0)', [$pid, $p['image']]);
      $rows = db_all($sql, [$pid]);
    }
  }
  return $rows;
}

/** Danh sách đường dẫn ảnh để hiển thị trang chi tiết; không có thì dùng ảnh đại diện cũ. */
function product_gallery_paths($product) {
  $paths = array_column(db_all(
    'SELECT path FROM product_images WHERE product_id = ? ORDER BY sort_order, id', [(int)$product['id']]
  ), 'path');
  if (!$paths && !empty($product['image'])) $paths = [$product['image']];
  return $paths;
}

/** Gom các tệp trong $_FILES['images'] thành mảng dễ dùng (bỏ qua ô không chọn tệp). */
function product_images_incoming($field = 'images') {
  $out = [];
  if (empty($_FILES[$field]) || !is_array($_FILES[$field]['name'])) return $out;
  $f = $_FILES[$field];
  foreach ($f['name'] as $i => $name) {
    if ((int)$f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
    $out[] = ['name' => (string)$name, 'tmp' => (string)$f['tmp_name'][$i], 'error' => (int)$f['error'][$i], 'size' => (int)$f['size'][$i]];
  }
  return $out;
}

function product_images_error_text($code) {
  switch ($code) {
    case UPLOAD_ERR_INI_SIZE:
    case UPLOAD_ERR_FORM_SIZE: return 'vượt quá dung lượng máy chủ cho phép (xem upload_max_filesize trong php.ini)';
    case UPLOAD_ERR_PARTIAL:   return 'chỉ tải lên được một phần, vui lòng thử lại';
    case UPLOAD_ERR_NO_TMP_DIR:
    case UPLOAD_ERR_CANT_WRITE: return 'máy chủ không ghi được tệp tạm';
    default:                   return 'tải lên không thành công';
  }
}

/** Kiểm tra các ảnh tải lên. Trả về danh sách lỗi (rỗng là hợp lệ). */
function product_images_check(array $incoming, $remainingExisting) {
  $errors = [];
  if ($remainingExisting + count($incoming) > PRODUCT_IMAGE_MAX_FILES) {
    $errors[] = 'Mỗi sản phẩm tối đa ' . PRODUCT_IMAGE_MAX_FILES . ' ảnh (hiện còn ' . (int)$remainingExisting . ' ảnh, bạn chọn thêm ' . count($incoming) . ' ảnh).';
  }
  $types = product_image_types();
  foreach ($incoming as $f) {
    $label = '"' . mb_substr($f['name'], 0, 60) . '"';
    if ($f['error'] !== UPLOAD_ERR_OK) { $errors[] = "Ảnh $label " . product_images_error_text($f['error']) . '.'; continue; }
    if ($f['size'] > PRODUCT_IMAGE_MAX_BYTES) { $errors[] = "Ảnh $label lớn hơn " . (PRODUCT_IMAGE_MAX_BYTES / 1048576) . ' MB.'; continue; }
    if (!is_uploaded_file($f['tmp'])) { $errors[] = "Ảnh $label không hợp lệ."; continue; }
    $info = @getimagesize($f['tmp']);
    if (!$info || !isset($types[$info['mime']])) { $errors[] = "Tệp $label không phải ảnh hợp lệ (chỉ nhận JPG, PNG, WEBP, GIF)."; continue; }
    if ($info[0] * $info[1] > 40000000) { $errors[] = "Ảnh $label có kích thước quá lớn (tối đa khoảng 40 triệu điểm ảnh)."; }
  }
  return $errors;
}

/** Chặn chạy mã trong thư mục ảnh tải lên (Apache). */
function product_images_protect_dir($dir) {
  $ht = $dir . '/.htaccess';
  if (is_file($ht)) return;
  @file_put_contents($ht, "# Thư mục ảnh tải lên: không cho chạy mã\nOptions -Indexes\n<FilesMatch \"\\.(php[0-9]?|phtml|phar|pl|py|cgi|sh|shtml)$\">\n  Require all denied\n</FilesMatch>\n");
}

/** Lưu 1 ảnh đã kiểm tra vào images/uploads (tên ngẫu nhiên, đuôi theo nội dung thật). Trả về đường dẫn tương đối. */
function product_images_store(array $f) {
  $types = product_image_types();
  $info = @getimagesize($f['tmp']);
  if (!$info || !isset($types[$info['mime']])) throw new RuntimeException('Ảnh không hợp lệ.');
  $dir = APP_ROOT . '/' . PRODUCT_IMAGE_DIR;
  if (!is_dir($dir) && !@mkdir($dir, 0755, true)) throw new RuntimeException('Không tạo được thư mục lưu ảnh.');
  product_images_protect_dir($dir);
  do {
    $name = bin2hex(random_bytes(10)) . '.' . $types[$info['mime']];
    $target = $dir . '/' . $name;
  } while (file_exists($target));
  if (!move_uploaded_file($f['tmp'], $target)) throw new RuntimeException('Không lưu được tệp ảnh.');
  @chmod($target, 0644);
  return PRODUCT_IMAGE_DIR . '/' . $name;
}

/**
 * Áp dụng thay đổi bộ ảnh trong transaction đang mở của người gọi:
 *  - xóa các ảnh có id trong $deleteIds, thêm các ảnh mới ($newPaths) vào cuối,
 *  - đưa ảnh $primaryId (nếu còn) lên làm ảnh đại diện, đánh lại sort_order,
 *  - đồng bộ products.image = ảnh đại diện.
 * Trả về danh sách đường dẫn cần xóa khỏi ổ đĩa SAU KHI commit.
 */
function product_images_apply($productId, array $deleteIds, $primaryId, array $newPaths) {
  $pid = (int)$productId;
  $toDelete = [];
  $deleteIds = array_map('intval', $deleteIds);
  foreach (db_all('SELECT id, path FROM product_images WHERE product_id = ?', [$pid]) as $r) {
    if (in_array((int)$r['id'], $deleteIds, true)) {
      db_run('DELETE FROM product_images WHERE id = ?', [(int)$r['id']]);
      $toDelete[] = $r['path'];
    }
  }
  foreach ($newPaths as $path) {
    db_run('INSERT INTO product_images (product_id, path, sort_order) VALUES (?, ?, 9999)', [$pid, $path]);
  }
  $ids = array_map('intval', array_column(
    db_all('SELECT id FROM product_images WHERE product_id = ? ORDER BY sort_order, id', [$pid]), 'id'
  ));
  $primaryId = (int)$primaryId;
  if ($primaryId > 0 && in_array($primaryId, $ids, true)) {
    $ids = array_merge([$primaryId], array_values(array_diff($ids, [$primaryId])));
  }
  foreach ($ids as $i => $id) {
    db_run('UPDATE product_images SET sort_order = ? WHERE id = ?', [$i, $id]);
  }
  $first = $ids ? db_one('SELECT path FROM product_images WHERE id = ?', [$ids[0]]) : null;
  db_run('UPDATE products SET image = ? WHERE id = ?', [$first ? $first['path'] : null, $pid]);
  return $toDelete;
}

/** Xóa tệp ảnh khỏi ổ đĩa. Chỉ xóa ảnh do admin tải lên (images/uploads/) và không còn nơi nào dùng. */
function product_images_delete_files(array $paths) {
  foreach (array_unique($paths) as $p) {
    if (strpos($p, PRODUCT_IMAGE_DIR . '/') !== 0 || strpos($p, '..') !== false) continue;
    if (db_one('SELECT id FROM product_images WHERE path = ? LIMIT 1', [$p])) continue;
    if (db_one('SELECT id FROM products WHERE image = ? LIMIT 1', [$p])) continue;
    $full = APP_ROOT . '/' . $p;
    if (is_file($full)) @unlink($full);
  }
}
