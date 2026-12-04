<?php
/**
 * Lịch sử thay đổi sản phẩm: thêm mới, sửa, đổi trạng thái (đang bán / ngừng bán), xóa.
 * Bảng product_history không có khóa ngoại tới products để vẫn giữ lịch sử sau khi sản phẩm bị xóa.
 */

const PH_ACTIONS = [
  'create' => 'Thêm mới',
  'update' => 'Chỉnh sửa',
  'status' => 'Đổi trạng thái',
  'delete' => 'Xóa',
  'stock_in' => 'Nhập kho',   // tồn kho tăng do phiếu nhập
];

/** Biến một dòng sản phẩm thành mảng "tên trường => giá trị hiển thị". */
function ph_snapshot(array $row, array $catNames) {
  $cat = $row['category_id'] !== null && $row['category_id'] !== '' ? ($catNames[(int)$row['category_id']] ?? '—') : '—';
  $price = $row['price'] !== '' && $row['price'] !== null ? tien($row['price']) : '—';
  $v = function ($x) { $x = trim((string)$x); return $x === '' ? '—' : $x; };
  return [
    'Tên sản phẩm' => $v($row['name']),
    'Danh mục'     => $cat,
    'Mô tả'        => mb_substr($v($row['description']), 0, 1000),
    'Giá'          => $price,
    'Tồn kho'      => (string)(int)$row['stock'],
    'Chất liệu'    => $v($row['material']),
    'Kích thước'   => $v($row['dimensions']),
    'Nổi bật'      => (int)$row['is_featured'] ? 'Có' : 'Không',
    'Trạng thái'   => (int)$row['is_active'] ? 'Đang bán' : 'Ngừng bán',
  ];
}

/** So sánh hai snapshot, trả về danh sách [trường, trước, sau] chỉ gồm các trường thay đổi. */
function ph_diff(array $old, array $new) {
  $out = [];
  foreach ($new as $label => $after) {
    $before = $old[$label] ?? '—';
    if ($before !== $after) $out[] = ['f' => $label, 'o' => $before, 'n' => $after];
  }
  return $out;
}

/** Danh sách [trường, '', giá trị] cho phiếu "thêm mới". */
function ph_all_new(array $snap) {
  $out = [];
  foreach ($snap as $label => $val) $out[] = ['f' => $label, 'o' => '', 'n' => $val];
  return $out;
}

/** Danh sách [trường, giá trị, ''] cho bản ghi "xóa" (lưu lại thông tin lúc bị xóa). */
function ph_all_old(array $snap) {
  $out = [];
  foreach ($snap as $label => $val) $out[] = ['f' => $label, 'o' => $val, 'n' => ''];
  return $out;
}

function ph_category_names() {
  $m = [];
  foreach (db_all('SELECT id, name FROM categories') as $c) $m[(int)$c['id']] = $c['name'];
  return $m;
}

/** Ghi một dòng lịch sử. Lỗi ghi lịch sử không được làm hỏng thao tác chính. */
function product_history_log($productId, $productName, $action, array $changes) {
  try {
    $u = function_exists('current_user') ? current_user() : null;
    $who = $u ? ($u['full_name'] ?: $u['username']) : null;
    db_run(
      'INSERT INTO product_history (product_id, product_name, action, changes, admin_id, admin_name) VALUES (?, ?, ?, ?, ?, ?)',
      [$productId ?: null, mb_substr((string)$productName, 0, 200), $action,
       json_encode($changes, JSON_UNESCAPED_UNICODE), $u ? (int)$u['id'] : null, $who !== null ? mb_substr($who, 0, 100) : null]
    );
  } catch (Throwable $ex) {
    error_log('product_history_log: ' . $ex->getMessage());
  }
}

/** Câu tóm tắt cho danh sách. */
function ph_summary($action, array $changes) {
  if ($action === 'status') {
    foreach ($changes as $c) if ($c['f'] === 'Trạng thái') return $c['o'] . ' → ' . $c['n'];
  }
  if ($action === 'stock_in') {
    $ton = ''; $pn = '';
    foreach ($changes as $c) { if ($c['f'] === 'Tồn kho') $ton = 'Tồn kho ' . $c['o'] . ' → ' . $c['n']; if ($c['f'] === 'Phiếu nhập') $pn = $c['n']; }
    return $ton . ($pn !== '' ? ' (phiếu ' . $pn . ')' : '');
  }
  if ($action === 'create') return 'Sản phẩm mới';
  if ($action === 'delete') return 'Sản phẩm đã bị xóa';
  $names = array_map(function ($c) { return $c['f']; }, $changes);
  return count($names) . ' thay đổi: ' . implode(', ', $names);
}
