<?php
/**
 * Gửi email qua SMTP (không cần thư viện ngoài). Hỗ trợ SSL (cổng 465) và STARTTLS (cổng 587), AUTH LOGIN.
 * Cấu hình trong config.local.php, ví dụ Gmail:
 *   'mail_enabled' => true,
 *   'smtp' => ['host'=>'smtp.gmail.com','port'=>587,'secure'=>'tls','user'=>'ban@gmail.com','pass'=>'mat-khau-ung-dung'],
 */

/** Đọc một phản hồi SMTP (có thể nhiều dòng). Trả về [mã, nội dung]. */
function smtp_read($fp) {
  $text = '';
  while (($line = fgets($fp, 1024)) !== false) {
    $text .= $line;
    if (strlen($line) < 4 || $line[3] === ' ') break;   // dòng cuối: "250 ..."
  }
  return [(int)substr($text, 0, 3), trim($text)];
}

function smtp_cmd($fp, $cmd, array $okCodes) {
  if ($cmd !== null) fwrite($fp, $cmd . "\r\n");
  [$code, $text] = smtp_read($fp);
  if (!in_array($code, $okCodes, true)) throw new RuntimeException("SMTP lỗi ($code): $text");
  return $text;
}

/**
 * Gửi email văn bản thuần UTF-8. Trả về true nếu máy chủ SMTP nhận thư, ngược lại false
 * (chi tiết lỗi ghi vào storage/mail_errors.log).
 */
function send_mail($to, $subject, $body) {
  $cfg  = $GLOBALS['config'];
  $smtp = $cfg['smtp'] ?? [];
  $from = $cfg['mail_from'] ?? ($smtp['user'] ?? 'no-reply@localhost');
  $fromName = $cfg['mail_from_name'] ?? 'Nội thất';

  // Chống chèn header
  foreach ([$to, $from, $fromName] as $v) {
    if (preg_match('/[\r\n]/', $v)) return false;
  }

  $msg = 'Date: ' . date('r') . "\r\n"
       . 'From: =?UTF-8?B?' . base64_encode($fromName) . "?= <$from>\r\n"
       . "To: <$to>\r\n"
       . 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\n"
       . 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (substr(strrchr($from, '@'), 1) ?: 'localhost') . ">\r\n"
       . "MIME-Version: 1.0\r\n"
       . "Content-Type: text/plain; charset=UTF-8\r\n"
       . "Content-Transfer-Encoding: base64\r\n\r\n"
       . chunk_split(base64_encode($body));

  // Chưa cấu hình SMTP -> thử mail() của PHP (dùng cho host thật đã có sendmail)
  if (empty($smtp['host'])) {
    $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body,
      "From: $from\r\nContent-Type: text/plain; charset=UTF-8\r\nMIME-Version: 1.0");
    if (!$ok) mail_log($to, "mail() của PHP thất bại (chưa điền smtp.host nên đang dùng mail(); trên WAMP cần cấu hình SMTP trong config.local.php).");
    return $ok;
  }

  $fp = null;
  try {
    $host   = $smtp['host'];
    $port   = (int)($smtp['port'] ?? 587);
    $secure = $smtp['secure'] ?? ($port === 465 ? 'ssl' : 'tls');
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
    $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . "$host:$port", $errno, $errstr, 15,
      STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) throw new RuntimeException("Không kết nối được $host:$port ($errstr)");
    stream_set_timeout($fp, 20);

    smtp_cmd($fp, null, [220]);
    $ehlo = 'EHLO ' . (($_SERVER['SERVER_NAME'] ?? '') ?: 'localhost');
    smtp_cmd($fp, $ehlo, [250]);
    if ($secure === 'tls') {
      smtp_cmd($fp, 'STARTTLS', [220]);
      if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
        throw new RuntimeException('Không bật được STARTTLS');
      }
      smtp_cmd($fp, $ehlo, [250]);
    }
    if (!empty($smtp['user'])) {
      smtp_cmd($fp, 'AUTH LOGIN', [334]);
      smtp_cmd($fp, base64_encode($smtp['user']), [334]);
      smtp_cmd($fp, base64_encode($smtp['pass'] ?? ''), [235]);
    }
    smtp_cmd($fp, "MAIL FROM:<$from>", [250]);
    smtp_cmd($fp, "RCPT TO:<$to>", [250, 251]);
    smtp_cmd($fp, 'DATA', [354]);
    // Dot-stuffing: dòng bắt đầu bằng "." phải nhân đôi
    fwrite($fp, preg_replace('/^\./m', '..', $msg) . "\r\n.\r\n");
    smtp_cmd($fp, null, [250]);
    @smtp_cmd($fp, 'QUIT', [221]);
    fclose($fp);
    return true;
  } catch (Throwable $e) {
    if (is_resource($fp)) @fclose($fp);
    mail_log($to, $e->getMessage());
    return false;
  }
}

/**
 * Gửi email thông báo cho người dùng nếu đã bật mail. Không bao giờ ném lỗi ra ngoài:
 * gửi thất bại chỉ ghi vào storage/mail_errors.log để không làm hỏng thao tác chính (đăng ký, v.v.).
 */
function mail_user($email, $subject, $body) {
  if (empty($GLOBALS['config']['mail_enabled'])) {
    mail_log($email, "KHÔNG GỬI \"$subject\": 'mail_enabled' đang tắt (xem config.local.example.php).");
    return false;
  }
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    mail_log($email, "KHÔNG GỬI \"$subject\": địa chỉ email không hợp lệ.");
    return false;
  }
  return send_mail($email, $subject, $body);
}

/** Ghi lý do không gửi được email vào storage/mail_errors.log. */
function mail_log($to, $message) {
  $dir = APP_ROOT . '/storage';
  if (is_dir($dir) && is_writable($dir)) {
    @file_put_contents($dir . '/mail_errors.log',
      date('Y-m-d H:i:s') . ' | ' . $to . ' | ' . $message . PHP_EOL, FILE_APPEND | LOCK_EX);
  }
}
