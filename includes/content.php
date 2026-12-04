<?php

function storefront_settings() {
  static $settings = null;
  if ($settings !== null) return $settings;
  $defaults = [
    'footer_brand_title' => 'FELIX',
    'footer_description' => 'Sự hòa quyện giữa cũ và mới – nội thất cao cấp cho không gian sống của bạn.',
    'footer_links_title' => 'Liên kết',
    'footer_home_label' => 'Trang chủ',
    'footer_products_label' => 'Sản phẩm',
    'footer_blog_label' => 'Tin tức',
    'footer_contact_label' => 'Liên hệ',
    'footer_support_title' => 'Hỗ trợ',
    'footer_warranty' => 'Bảo hành 24 tháng',
    'footer_shipping' => 'Miễn phí giao hàng đơn từ 5.000.000 ₫',
    'footer_payment' => 'Thanh toán COD / thẻ Visa, Mastercard',
  ];
  $row = db_one('SELECT * FROM storefront_settings WHERE id = 1');
  return $settings = array_merge($defaults, $row ?: []);
}

function content_image_incoming($field) {
  if (empty($_FILES[$field]) || !isset($_FILES[$field]['name']) || is_array($_FILES[$field]['name'])) return null;
  $file = $_FILES[$field];
  if ((int)$file['error'] === UPLOAD_ERR_NO_FILE) return null;
  return [
    'name' => (string)$file['name'],
    'tmp' => (string)$file['tmp_name'],
    'error' => (int)$file['error'],
    'size' => (int)$file['size'],
  ];
}

function content_link_is_valid($link) {
  if ($link === '') return true;
  if (preg_match('/[\x00-\x20\x7f]/', $link) || strpos($link, '\\') !== false || strpos($link, '//') === 0) return false;
  $parts = parse_url($link);
  if ($parts === false) return false;
  if (isset($parts['scheme'])) {
    return in_array(strtolower($parts['scheme']), ['http', 'https'], true) && !empty($parts['host']);
  }
  return empty($parts['host']);
}

function content_image_delete_if_unused($path) {
  $path = (string)$path;
  if (strpos($path, 'images/uploads/') !== 0 || strpos($path, '..') !== false) return;
  if (db_one('SELECT id FROM banners WHERE image = ? LIMIT 1', [$path])) return;
  if (db_one('SELECT id FROM products WHERE image = ? LIMIT 1', [$path])) return;
  if (db_one('SELECT id FROM product_images WHERE path = ? LIMIT 1', [$path])) return;
  $fullPath = APP_ROOT . '/' . $path;
  if (is_file($fullPath)) @unlink($fullPath);
}
