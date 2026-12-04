<?php
/**
 * Sao chép file này thành config.local.php rồi điền thông tin của bạn.
 * (config.local.php không nên đưa lên git/chia sẻ vì chứa mật khẩu.)
 *
 * Gmail: bật Xác minh 2 bước tại https://myaccount.google.com/security, sau đó tạo
 * "Mật khẩu ứng dụng" (App password) tại https://myaccount.google.com/apppasswords
 * và dán 16 ký tự đó vào 'pass' (mật khẩu Gmail thường sẽ KHÔNG dùng được).
 */
return [
  'mail_enabled' => true,
  'mail_from'    => 'tai-khoan-cua-ban@gmail.com',
  'mail_from_name' => 'Nội thất Felix',
  'smtp' => [
    'host'   => 'smtp.gmail.com',
    'port'   => 587,
    'secure' => 'tls',
    'user'   => 'tai-khoan-cua-ban@gmail.com',
    'pass'   => 'xxxx xxxx xxxx xxxx',
  ],
  // Địa chỉ site thật trong link email (mặc định http://noithat theo Host hiện tại)
  // 'site_url' => 'http://noithat',
];
