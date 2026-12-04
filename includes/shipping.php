<?php
/**
 * Phí vận chuyển theo khu vực (cửa hàng ở TP. Hồ Chí Minh).
 *  - 4 vùng, mỗi vùng một mức phí (bảng shipping_zones). Vùng của địa chỉ suy ra từ Tỉnh + Quận/Huyện khách chọn
 *    (bảng shipping_areas: ưu tiên dòng theo quận/huyện, rồi đến dòng theo tỉnh, không có thì tính vùng cao nhất).
 *  - Đơn có TIỀN HÀNG từ ngưỡng miễn phí (shipping_settings.free_threshold) được giảm free_pct % phí vùng
 *    (100 = miễn phí hẳn; vùng xa giảm một nửa).
 *  - Khách nhận hàng tại cửa hàng (delivery_method = 'pickup') thì phí = 0 và không cần nhập địa chỉ.
 *  - Phí được chốt vào đơn (orders.shipping_fee) nên đổi bảng phí sau này không ảnh hưởng đơn cũ.
 *  - orders.total_amount = tiền hàng + phí vận chuyển. Doanh thu / lợi nhuận chỉ tính tiền hàng (order_items.total).
 *  - Ngưỡng đặt cọc 10 triệu và tiền cọc 30% tính trên TIỀN HÀNG, phí vận chuyển nằm trong phần còn lại.
 */

/** Cài đặt chung (ngưỡng miễn phí, cho nhận tại cửa hàng, địa chỉ cửa hàng). */
function shipping_settings() {
  static $s = null;
  if ($s === null) {
    $r = null;
    try { $r = db_one('SELECT * FROM shipping_settings WHERE id = 1'); } catch (Throwable $ex) { $r = null; }
    $s = [
      'free_threshold' => $r ? (float)$r['free_threshold'] : 50000000.0,
      'pickup_enabled' => $r ? (bool)(int)$r['pickup_enabled'] : true,
      'store_address'  => $r && $r['store_address'] !== '' ? (string)$r['store_address'] : 'Cửa hàng Nội Thất Felix, TP. Hồ Chí Minh',
    ];
  }
  return $s;
}

/** Bảng phí các vùng: zone => [name, fee, free_pct]. */
function shipping_zones() {
  static $z = null;
  if ($z === null) {
    $z = [];
    foreach (db_all('SELECT zone, name, fee, free_pct FROM shipping_zones ORDER BY zone') as $r) {
      $z[(int)$r['zone']] = ['name' => $r['name'], 'fee' => (float)$r['fee'], 'free_pct' => (int)$r['free_pct']];
    }
  }
  return $z;
}

/** Vùng giao hàng của địa chỉ (id tỉnh, id quận/huyện theo js/vn-address.json). Không rõ thì vùng cao nhất. */
function shipping_zone_for($provinceId, $districtId) {
  $zones = shipping_zones();
  if (!$zones) return 0;
  $r = db_one("SELECT zone FROM shipping_areas WHERE province_id = ? AND district_id = ?", [(string)$provinceId, (string)$districtId]);
  if (!$r) $r = db_one("SELECT zone FROM shipping_areas WHERE province_id = ? AND district_id = ''", [(string)$provinceId]);
  $zone = $r ? (int)$r['zone'] : max(array_keys($zones));
  return isset($zones[$zone]) ? $zone : max(array_keys($zones));
}

/**
 * Báo giá vận chuyển. $goods = tiền hàng, $method = 'ship' | 'pickup'.
 * Trả về: fee, zone, zone_name, base (phí vùng chưa giảm), discount_pct (đã áp), pickup.
 */
function shipping_quote($goods, $provinceId, $districtId, $method = 'ship') {
  $set = shipping_settings();
  if ($method === 'pickup' && $set['pickup_enabled']) {
    return ['fee' => 0.0, 'zone' => 0, 'zone_name' => 'Nhận tại cửa hàng', 'base' => 0.0, 'discount_pct' => 0, 'pickup' => true];
  }
  $zone = shipping_zone_for($provinceId, $districtId);
  $zones = shipping_zones();
  if (!$zone) return ['fee' => 0.0, 'zone' => 0, 'zone_name' => '', 'base' => 0.0, 'discount_pct' => 0, 'pickup' => false];
  $base = $zones[$zone]['fee'];
  $pct = ((float)$goods >= $set['free_threshold']) ? max(0, min(100, $zones[$zone]['free_pct'])) : 0;
  return ['fee' => (float)round($base * (100 - $pct) / 100), 'zone' => $zone, 'zone_name' => $zones[$zone]['name'],
          'base' => $base, 'discount_pct' => $pct, 'pickup' => false];
}

/** Dòng mô tả cách giao hàng của một đơn (khách / admin). */
function order_delivery_text($o) {
  if (($o['delivery_method'] ?? 'ship') === 'pickup') return 'Nhận tại cửa hàng';
  $zones = shipping_zones();
  $z = (int)($o['shipping_zone'] ?? 0);
  return 'Giao tận nơi' . ($z && isset($zones[$z]) ? ' (' . $zones[$z]['name'] . ')' : '');
}

/** Tiền hàng của đơn (không gồm phí vận chuyển). */
function order_goods_amount($o) { return (float)$o['total_amount'] - (float)($o['shipping_fee'] ?? 0); }
