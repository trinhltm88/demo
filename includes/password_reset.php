<?php
/**
 * Quên mật khẩu: token ngẫu nhiên dùng một lần, hết hạn sau 30 phút.
 * Trong CSDL chỉ lưu bản băm SHA-256 của token (lộ CSDL cũng không dùng được link).
 */
const RESET_TTL_MIN = 30;

/** Tạo bảng nếu chưa có (không cần import lại file SQL). */
function ensure_reset_table() {
  db()->exec('CREATE TABLE IF NOT EXISTS password_resets (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_reset_user (user_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
  // Tài khoản bị khóa do đăng nhập sai nhiều lần: chỉ mở khi đặt lại mật khẩu thành công
  db()->exec('CREATE TABLE IF NOT EXISTS account_locks (
    user_id INT PRIMARY KEY,
    locked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
}

function account_is_locked($userId) {
  return (bool)db_one('SELECT 1 FROM account_locks WHERE user_id = ?', [$userId]);
}

/**
 * Khóa tài khoản cho tới khi chủ tài khoản đặt lại mật khẩu, và gửi email (kèm link đặt lại).
 * Chỉ gửi email ở lần khóa đầu tiên (đã khóa rồi thì không gửi nữa, tránh spam hộp thư của chủ tài khoản).
 */
function account_lock($user) {
  if (db_run('INSERT IGNORE INTO account_locks (user_id) VALUES (?)', [$user['id']]) === 0) return;
  $token = reset_create_token($user['id']);
  $link  = site_origin() . '/reset.php?token=' . $token;
  $ip    = $_SERVER['REMOTE_ADDR'] ?? 'không rõ';
  $body  = "Xin chào " . ($user['full_name'] ?: $user['username']) . ",\r\n\r\n"
         . "Tài khoản của bạn vừa bị KHÓA vì có người đăng nhập sai mật khẩu quá nhiều lần "
         . "(lúc " . date('H:i d/m/Y') . ", địa chỉ IP $ip).\r\n\r\n"
         . "Để mở khóa, hãy đặt lại mật khẩu bằng liên kết dưới đây (hiệu lực " . RESET_TTL_MIN . " phút, dùng một lần):\r\n\r\n$link\r\n\r\n"
         . "Nếu liên kết hết hạn, vào trang Quên mật khẩu để yêu cầu liên kết mới.\r\n"
         . "Nếu không phải bạn, hãy đặt lại mật khẩu mới để bảo vệ tài khoản.";
  reset_deliver($user, 'Tài khoản của bạn đã bị khóa', $body, $link);
}

/** Địa chỉ gốc tuyệt đối của site (dùng trong email). Ưu tiên config['site_url'] để tránh giả mạo Host. */
function site_origin() {
  $cfg = $GLOBALS['config']['site_url'] ?? null;
  if ($cfg) return rtrim($cfg, '/');
  $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
  if (!preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$/', $host)) $host = 'localhost';
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
  return ($https ? 'https' : 'http') . '://' . $host . base_url();
}

/** Tạo token cho user, vô hiệu các token cũ. Trả về token gốc (chỉ dùng để gửi đi). */
function reset_create_token($userId) {
  db_run('DELETE FROM password_resets WHERE user_id = ?', [$userId]);
  $token = bin2hex(random_bytes(32));
  db_run(
    'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)',
    [$userId, hash('sha256', $token), date('Y-m-d H:i:s', time() + RESET_TTL_MIN * 60)]
  );
  return $token;
}

/** Trả về dòng user nếu token hợp lệ (đúng, chưa dùng, chưa hết hạn), ngược lại null. */
function reset_find($token) {
  if (!is_string($token) || !preg_match('/^[0-9a-f]{64}$/', $token)) return null;
  $row = db_one(
    'SELECT r.id AS rid, r.expires_at, r.used_at, u.id, u.username, u.email, u.full_name
       FROM password_resets r JOIN users u ON u.id = r.user_id
      WHERE r.token_hash = ?',
    [hash('sha256', $token)]
  );
  if (!$row || $row['used_at'] !== null || strtotime($row['expires_at']) < time()) return null;
  return $row;
}

/**
 * Gửi link đặt lại mật khẩu. Thứ tự: mail() nếu bật -> luôn ghi storage/reset_links.log
 * (để chạy thử trên WAMP không có máy chủ mail). Trả về link nếu cấu hình cho phép hiện lên màn hình.
 */
function reset_send_link($user, $token, $includeStatus = false) {
  $link = site_origin() . '/reset.php?token=' . $token;
  $body = "Xin chào " . ($user['full_name'] ?: $user['username']) . ",\r\n\r\n"
        . "Bạn (hoặc ai đó) đã yêu cầu đặt lại mật khẩu. Bấm vào liên kết dưới đây (hiệu lực " . RESET_TTL_MIN . " phút, dùng một lần):\r\n\r\n$link\r\n\r\n"
        . "Nếu không phải bạn yêu cầu, hãy bỏ qua email này.";
  return reset_deliver($user, 'Đặt lại mật khẩu', $body, $link, $includeStatus);
}

/** Gửi email chứa link + ghi log link. Lý do không gửi được nằm trong storage/mail_errors.log. */
function reset_deliver($user, $subject, $body, $link, $includeStatus = false) {
  $cfg = $GLOBALS['config'];
  $mailSent = false;

  if (empty($cfg['mail_enabled'])) {
    mail_log($user['email'], "KHÔNG GỬI: 'mail_enabled' đang tắt. Tạo config.local.php (xem config.local.example.php) và đặt mail_enabled => true.");
  } elseif (!filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
    mail_log($user['email'], 'KHÔNG GỬI: địa chỉ email của tài khoản không hợp lệ.');
  } else {
    $mailSent = send_mail($user['email'], $subject, $body);
  }

  $dir = APP_ROOT . '/storage';
  if (is_dir($dir) && is_writable($dir)) {
    @file_put_contents($dir . '/reset_links.log',
      date('Y-m-d H:i:s') . ' | ' . $user['username'] . ' | ' . $user['email'] . ' | ' . $link . PHP_EOL,
      FILE_APPEND | LOCK_EX);
  }
  $visibleLink = !empty($cfg['reset_show_link']) ? $link : null;
  if ($includeStatus) return ['sent' => $mailSent, 'link' => $visibleLink];
  return $visibleLink;
}
