<?php
/**
 * Địa chỉ hành chính Việt Nam (tỉnh/thành -> quận/huyện -> phường/xã) từ js/vn-address.json
 * (nguồn: Tổng cục Thống kê, dữ liệu 01/03/2025). Cấu trúc: [[id, tên, [[id, tên, [[id, tên], ...]], ...]], ...]
 */
function vn_address_data() {
  static $data = null;
  if ($data === null) {
    $raw = @file_get_contents(APP_ROOT . '/js/vn-address.json');
    $data = $raw ? (json_decode($raw, true) ?: []) : [];
  }
  return $data;
}

/** Kiểm tra bộ ba id hợp lệ (phường thuộc quận, quận thuộc tỉnh). Trả về [tỉnh, quận, phường] dạng tên, hoặc null. */
function vn_address_resolve($provinceId, $districtId, $wardId) {
  foreach (vn_address_data() as $p) {
    if ((string)$p[0] !== (string)$provinceId) continue;
    foreach ($p[2] as $q) {
      if ((string)$q[0] !== (string)$districtId) continue;
      foreach ($q[2] as $w) {
        if ((string)$w[0] === (string)$wardId) return [$p[1], $q[1], $w[1]];
      }
    }
  }
  return null;
}
