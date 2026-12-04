<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
require_perm('content.manage');
$tieuDe = 'Quản trị – Phí vận chuyển';
$errors = [];

$provinces = vn_address_data();
$hcm = null;
foreach ($provinces as $p) if ((string)$p[0] === '79') $hcm = $p;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $zonesOld = shipping_zones();
  $zonesNew = [];
  $post = function ($k) { return isset($_POST[$k]) && is_array($_POST[$k]) ? $_POST[$k] : []; };
  $names = $post('zone_name'); $fees = $post('zone_fee'); $pcts = $post('zone_pct');
  foreach ($zonesOld as $z => $old) {
    $name = trim(is_string($names[$z] ?? null) ? $names[$z] : '');
    $fee = $fees[$z] ?? ''; $pct = $pcts[$z] ?? '';
    if ($name === '' || mb_strlen($name) > 100) $errors[] = 'Tên vùng ' . $z . ' không hợp lệ (1–100 ký tự).';
    if (!is_numeric($fee) || (float)$fee < 0 || (float)$fee > 5000000) $errors[] = 'Phí vùng ' . $z . ' phải từ 0 đến 5.000.000 ₫.';
    if (!is_numeric($pct) || (int)$pct < 0 || (int)$pct > 100) $errors[] = 'Mức giảm vùng ' . $z . ' phải từ 0 đến 100%.';
    $zonesNew[$z] = [$name, (int)round((float)$fee), (int)$pct];
  }
  $thr = $_POST['free_threshold'] ?? '';
  if (!is_numeric($thr) || (float)$thr < 0 || (float)$thr > 1000000000) $errors[] = 'Ngưỡng giảm/miễn phí phải từ 0 đến 1.000.000.000 ₫.';
  $addr = post_str('store_address', 255);
  $pickup = !empty($_POST['pickup_enabled']) ? 1 : 0;
  if ($pickup && $addr === '') $errors[] = 'Vui lòng nhập địa chỉ cửa hàng để khách nhận hàng tại cửa hàng.';

  $areaProv = $post('prov'); $areaDist = $post('dist');
  $validZone = function ($v) use ($zonesOld) { return is_string($v) && ctype_digit($v) && isset($zonesOld[(int)$v]); };
  $rows = [];
  foreach ($provinces as $p) {
    $v = $areaProv[(string)$p[0]] ?? null;
    if (!$validZone($v)) { $errors[] = 'Chưa chọn vùng hợp lệ cho ' . $p[1] . '.'; break; }
    $rows[] = [(string)$p[0], '', (int)$v];
  }
  if ($hcm) foreach ($hcm[2] as $q) {
    $v = $areaDist[(string)$q[0]] ?? null;
    if (!$validZone($v)) { $errors[] = 'Chưa chọn vùng hợp lệ cho ' . $q[1] . '.'; break; }
    $rows[] = ['79', (string)$q[0], (int)$v];
  }
  if (!$errors) {
    $pdo = db();
    $pdo->beginTransaction();
    try {
      foreach ($zonesNew as $z => [$name, $fee, $pct]) db_run('UPDATE shipping_zones SET name = ?, fee = ?, free_pct = ? WHERE zone = ?', [$name, $fee, $pct, $z]);
      db_run('UPDATE shipping_settings SET free_threshold = ?, pickup_enabled = ?, store_address = ? WHERE id = 1', [(int)round((float)$thr), $pickup, $addr]);
      db_run('DELETE FROM shipping_areas');
      foreach ($rows as $r) db_run('INSERT INTO shipping_areas (province_id, district_id, zone) VALUES (?, ?, ?)', $r);
      $pdo->commit();
      flash('ok', 'Đã lưu bảng phí vận chuyển. Đơn đã đặt trước đó giữ nguyên phí cũ.');
      admin_area_redirect('admin/shipping.php');
    } catch (Throwable $ex) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      error_log('admin/shipping: ' . $ex->getMessage());
      $errors[] = 'Có lỗi khi lưu, vui lòng thử lại.';
    }
  }
}

$zones = shipping_zones();
$set = shipping_settings();
$provZone = []; $distZone = [];
foreach (db_all('SELECT province_id, district_id, zone FROM shipping_areas') as $r) {
  if ($r['district_id'] === '') $provZone[$r['province_id']] = (int)$r['zone']; else $distZone[$r['district_id']] = (int)$r['zone'];
}
$zoneSelect = function ($name, $cur) use ($zones) {
  $h = '<select name="' . e($name) . '" class="wn-select-sm">';
  foreach ($zones as $z => $info) $h .= '<option value="' . (int)$z . '"' . ((int)$cur === (int)$z ? ' selected' : '') . '>Vùng ' . (int)$z . '</option>';
  return $h . '</select>';
};
$maxZone = $zones ? max(array_keys($zones)) : 0;

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn"><section class="wn-container">
  <?php admin_tabs('shipping'); ?>
  <div class="wn-panel wn-formbox">
    <h2>Phí vận chuyển theo khu vực</h2>
    <p class="wn-muted">Cửa hàng ở TP. Hồ Chí Minh. Phí được chốt vào từng đơn lúc khách đặt hàng, đổi bảng phí chỉ áp dụng cho đơn mới. Phí vận chuyển không tính vào doanh thu và không tính vào tiền cọc.</p>
    <?php foreach ($errors as $error): ?><div class="wn-error"><?= e($error) ?></div><?php endforeach; ?>
    <form method="post">
      <?= csrf_field() ?>
      <h3>Bảng phí các vùng</h3>
      <div class="wn-tablebox"><table class="wn-table">
        <thead><tr><th>Vùng</th><th>Tên vùng</th><th>Phí (₫)</th><th>Giảm khi đạt ngưỡng (%)</th></tr></thead>
        <tbody>
        <?php foreach ($zones as $z => $info): ?>
          <tr>
            <td>Vùng <?= (int)$z ?></td>
            <td><input name="zone_name[<?= (int)$z ?>]" maxlength="100" value="<?= e($_POST['zone_name'][$z] ?? $info['name']) ?>" required></td>
            <td><input type="number" name="zone_fee[<?= (int)$z ?>]" min="0" max="5000000" step="1000" value="<?= e($_POST['zone_fee'][$z] ?? (int)$info['fee']) ?>" required></td>
            <td><input type="number" name="zone_pct[<?= (int)$z ?>]" min="0" max="100" step="1" value="<?= e($_POST['zone_pct'][$z] ?? (int)$info['free_pct']) ?>" required></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <p class="wn-hint">100% = miễn phí hẳn, 50% = giảm một nửa, 0% = không giảm.</p>

      <h3>Ngưỡng giảm/miễn phí và nhận tại cửa hàng</h3>
      <div class="wn-form">
        <div><label for="free_threshold">Đơn có tiền hàng từ (₫) được giảm phí</label><input id="free_threshold" type="number" name="free_threshold" min="0" step="100000" value="<?= e($_POST['free_threshold'] ?? (int)$set['free_threshold']) ?>" required></div>
        <div class="wn-check"><input id="pickup_enabled" type="checkbox" name="pickup_enabled" value="1"<?= (!empty($_POST) ? !empty($_POST['pickup_enabled']) : $set['pickup_enabled']) ? ' checked' : '' ?>><label for="pickup_enabled">Cho khách nhận hàng tại cửa hàng (miễn phí vận chuyển)</label></div>
        <div class="wn-span2"><label for="store_address">Địa chỉ cửa hàng</label><input id="store_address" name="store_address" maxlength="255" value="<?= e($_POST['store_address'] ?? $set['store_address']) ?>"></div>
      </div>

      <h3>Vùng của từng tỉnh / thành phố</h3>
      <p class="wn-hint">Tỉnh không được chọn đúng vùng sẽ bị tính vùng cao nhất (Vùng <?= (int)$maxZone ?>). TP. Hồ Chí Minh chia theo quận / huyện ở bên dưới.</p>
      <div class="wn-tablebox"><table class="wn-table">
        <thead><tr><th>Tỉnh / Thành phố</th><th>Vùng</th></tr></thead>
        <tbody>
        <?php foreach ($provinces as $p): if ((string)$p[0] === '79') continue; ?>
          <tr><td><?= e($p[1]) ?></td><td><?= $zoneSelect('prov[' . $p[0] . ']', $_POST['prov'][$p[0]] ?? ($provZone[(string)$p[0]] ?? $maxZone)) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php if ($hcm): ?>
        <input type="hidden" name="prov[79]" value="<?= (int)($provZone['79'] ?? 2) ?>">
        <h3>TP. Hồ Chí Minh theo quận / huyện</h3>
        <div class="wn-tablebox"><table class="wn-table">
          <thead><tr><th>Quận / Huyện</th><th>Vùng</th></tr></thead>
          <tbody>
          <?php foreach ($hcm[2] as $q): ?>
            <tr><td><?= e($q[1]) ?></td><td><?= $zoneSelect('dist[' . $q[0] . ']', $_POST['dist'][$q[0]] ?? ($distZone[(string)$q[0]] ?? 1)) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
      <button class="wn-btn" type="submit">Lưu bảng phí</button>
    </form>
  </div>
</section></div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
