<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
$tieuDe = 'Quản trị – Liên hệ';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $id = post_int('id');
  if (post_str('action', 20) === 'read') {
    require_perm('contacts.read');
    db_run('UPDATE contacts SET is_read = 1 WHERE id = ?', [$id]);
    flash('ok', 'Đã đánh dấu đã đọc.');
  } elseif (post_str('action', 20) === 'delete') {
    require_perm('contacts.delete');
    db_run('DELETE FROM contacts WHERE id = ?', [$id]);
    flash('ok', 'Đã xóa tin nhắn.');
  }
  admin_area_redirect('admin/contacts.php');
}

$list = db_all('SELECT * FROM contacts ORDER BY is_read ASC, created_at DESC, id DESC LIMIT 200');

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('contacts'); ?>
  <div class="wn-tablebox">
    <table class="wn-table">
      <thead><tr><th>Họ tên</th><th>Email</th><th>Nội dung</th><th>Ngày gửi</th><th>Hành động</th></tr></thead>
      <tbody>
        <?php foreach ($list as $c): ?>
          <tr class="<?= $c['is_read'] ? '' : 'wn-unread' ?>">
            <td><?= e($c['name']) ?></td>
            <td><a class="wn-link-blue" href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a></td>
            <td class="wn-msg"><?= nl2br(e($c['message'])) ?></td>
            <td><?= e(ngay_gio($c['created_at'])) ?></td>
            <td class="wn-actions">
              <?php if (!$c['is_read']): ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="wn-icon-btn wn-icon-blue" type="submit" title="Chưa đọc - bấm để đánh dấu đã đọc" aria-label="Đánh dấu đã đọc"><?= icon('eye-off') ?></button></form>
              <?php else: ?>
                <span class="wn-icon-btn wn-icon-muted" title="Đã đọc" role="img" aria-label="Đã đọc"><?= icon('eye') ?></span>
              <?php endif; ?>
              <?php if (can('contacts.delete')): ?><form method="post" data-confirm="Xóa tin nhắn này?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="wn-icon-btn wn-icon-red" type="submit" title="Xóa" aria-label="Xóa tin nhắn"><?= icon('trash') ?></button></form><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$list): ?><tr><td colspan="5" class="wn-empty-cell">Chưa có tin nhắn liên hệ nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
