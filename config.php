<?php
/**
 * Cấu hình kết nối MySQL và ứng dụng.
 * Có thể tạo file config.local.php (cùng cấu trúc mảng) để ghi đè mà không sửa file này.
 */
$config = [
  'db' => [
    'host'     => '127.0.0.1',
    'port'     => 3306,
    'name'     => 'noithat_php',
    'user'     => 'root',
    'password' => '',          // WAMP mặc định để trống
  ],
  // Đường dẫn gốc của site, ví dụ '/noithat' khi đặt trong C:\wamp64\www\noithat.
  // Để null thì tự nhận diện.
  'base_url' => null,
  // Bật true khi chạy HTTPS để cookie phiên chỉ gửi qua HTTPS
  'secure_cookie' => false,
  // Hiện lỗi chi tiết (chỉ bật khi phát triển)
  'debug' => false,
  // --- Chuyển khoản ngân hàng ---
  // Thông tin tài khoản nhận tiền hiển thị cho khách. Hãy điền thông tin thật trong config.local.php:
  // return ['bank' => ['bank_name' => '...', 'account_no' => '...', 'account_name' => '...', 'branch' => '...']];
  'bank' => [
    // Tài khoản DEMO (số tài khoản là số mẫu, không phải tài khoản thật). Khi chạy thật hãy ghi đè trong config.local.php.
    'bank_name'    => 'ACB',
    'account_no'   => '216458379',
    'account_name' => 'NOI THAT FELIX',
    'branch'       => 'Chi nhánh TP.HCM',
  ],
  // --- Quên mật khẩu ---
  // Địa chỉ gốc dùng trong email, ví dụ 'https://tenmien.com/noithat' (null = tự nhận diện)
  'site_url' => null,
  // Gửi email thật. Điền thông tin SMTP trong config.local.php (xem config.local.example.php).
  'mail_enabled' => false,
  'mail_from' => 'no-reply@noithat.local',   // với Gmail phải trùng địa chỉ smtp.user
  'mail_from_name' => 'Nội thất',
  'smtp' => [
    'host' => '', 'port' => 587, 'secure' => 'tls', 'user' => '', 'pass' => '',
  ],
  // CHỈ để demo trên máy cá nhân: hiện luôn link đặt lại trên màn hình. KHÔNG bật khi chạy thật.
  // Bật trong config.local.php: return ['reset_show_link' => true];
  'reset_show_link' => false,
];

if (is_file(__DIR__ . '/config.local.php')) {
  $config = array_replace_recursive($config, require __DIR__ . '/config.local.php');
}

return $config;
