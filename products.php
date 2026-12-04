<?php
require 'includes/bootstrap.php';
$tieuDe = 'Sản phẩm';

// Bộ lọc: ?q=từ khóa&category=id
$q = isset($_GET['q']) && is_string($_GET['q']) ? mb_substr(trim($_GET['q']), 0, 100) : '';
$category = isset($_GET['category']) && ctype_digit((string)$_GET['category']) ? (int)$_GET['category'] : 0;
$minPrice = isset($_GET['min_price']) && is_string($_GET['min_price']) && is_numeric($_GET['min_price']) ? max(0, (float)$_GET['min_price']) : null;
$maxPrice = isset($_GET['max_price']) && is_string($_GET['max_price']) && is_numeric($_GET['max_price']) ? max(0, (float)$_GET['max_price']) : null;
$material = isset($_GET['material']) && is_string($_GET['material']) ? mb_substr(trim($_GET['material']), 0, 100) : '';
$sort = isset($_GET['sort']) && is_string($_GET['sort']) ? $_GET['sort'] : 'name';
$sortOptions = [
  'name' => 'Tên A-Z',
  'featured' => 'Nổi bật',
  'price_asc' => 'Giá tăng dần',
  'price_desc' => 'Giá giảm dần',
  'newest' => 'Mới nhất',
];
if (!isset($sortOptions[$sort])) $sort = 'name';
$sql = 'SELECT p.*, c.name AS category_name
        FROM products p LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.is_active = 1';
$params = [];
if ($category > 0) {
  $sql .= ' AND p.category_id = ?';
  $params[] = $category;
}
if ($q !== '') {
  $sql .= ' AND (p.name LIKE ? OR p.description LIKE ?)';
  $like = '%' . addcslashes($q, '%_\\') . '%';
  array_push($params, $like, $like);
}
if ($minPrice !== null) {
  $sql .= ' AND p.price >= ?';
  $params[] = $minPrice;
}
if ($maxPrice !== null) {
  $sql .= ' AND p.price <= ?';
  $params[] = $maxPrice;
}
if ($material !== '') {
  $sql .= ' AND p.material = ?';
  $params[] = $material;
}
$orderBy = [
  'name' => 'p.name ASC, p.id ASC',
  'featured' => 'p.is_featured DESC, p.id DESC',
  'price_asc' => 'p.price ASC, p.id ASC',
  'price_desc' => 'p.price DESC, p.id DESC',
  'newest' => 'p.id DESC',
];
$sql .= ' ORDER BY ' . $orderBy[$sort];
$products = db_all($sql, $params);
$danhMuc = db_all('SELECT id, name FROM categories ORDER BY name');
$vatLieu = db_all('SELECT DISTINCT material FROM products WHERE is_active = 1 AND material IS NOT NULL AND material <> "" ORDER BY material');
// Trang quay về sau khi thêm vào giỏ (giữ nguyên bộ lọc)
$qs = http_build_query(array_filter([
  'q' => $q,
  'category' => $category ?: null,
  'min_price' => $minPrice,
  'max_price' => $maxPrice,
  'material' => $material,
  'sort' => $sort !== 'name' ? $sort : null,
]), '', '&', PHP_QUERY_RFC3986);
$back = 'products.php' . ($qs !== '' ? '?' . $qs : '');

include 'includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <h1 class="wn-title">Sản Phẩm</h1>

  <div class="wn-panel wn-filter">
    <form method="get" class="wn-filter-form">
      <label class="wn-search-field">
        <span>Từ khóa</span>
        <span class="wn-search-row">
          <input type="text" name="q" value="<?= e($q) ?>" placeholder="Tìm kiếm sản phẩm..." maxlength="100">
          <button class="wn-btn" type="submit">Tìm kiếm</button>
        </span>
      </label>
      <label class="wn-category-field">Danh mục
        <select name="category" aria-label="Danh mục">
        <option value="">Tất cả danh mục</option>
        <?php foreach ($danhMuc as $c): ?>
          <option value="<?= (int)$c['id'] ?>"<?= $category === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
        </select>
      </label>
      <label>Chất liệu
        <select name="material">
          <option value="">Tất cả</option>
          <?php foreach ($vatLieu as $v): ?>
            <option value="<?= e($v['material']) ?>"<?= $material === $v['material'] ? ' selected' : '' ?>><?= e($v['material']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <div class="wn-price-field">
        <span>Khoảng giá</span>
        <div class="wn-price-range">
          <input type="number" name="min_price" min="0" step="1000" value="<?= $minPrice === null ? '' : e((string)$minPrice) ?>" placeholder="Từ" aria-label="Giá từ">
          <input type="number" name="max_price" min="0" step="1000" value="<?= $maxPrice === null ? '' : e((string)$maxPrice) ?>" placeholder="Đến" aria-label="Giá đến">
        </div>
      </div>
      <label>Sắp xếp
        <select name="sort">
          <?php foreach ($sortOptions as $key => $label): ?>
            <option value="<?= e($key) ?>"<?= $sort === $key ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <div class="wn-filter-actions">
        <button class="wn-btn" type="submit">Lọc</button>
        <?php if ($minPrice !== null || $maxPrice !== null || $material !== '' || $sort !== 'name'): ?>
          <details class="wn-filter-menu">
            <summary aria-label="Thêm tùy chọn lọc"></summary>
            <div class="wn-filter-menu-panel">
              <a href="<?= e(url($q !== '' || $category ? 'products.php?' . http_build_query(array_filter(['q' => $q, 'category' => $category ?: null])) : 'products.php')) ?>">Xóa Lọc</a>
            </div>
          </details>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <?php if (!$products): ?>
    <div class="wn-empty">Không tìm thấy sản phẩm nào. <a href="<?= e(url('products.php')) ?>">Xem tất cả</a></div>
  <?php else: ?>
    <div class="wn-grid">
      <?php foreach ($products as $p) include 'includes/product-card.php'; ?>
    </div>
  <?php endif; ?>
</section>
</div>
<?php include 'includes/footer.php'; ?>
