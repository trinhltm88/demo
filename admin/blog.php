<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
require_perm('content.manage');
$tieuDe = 'Quản trị – Blog';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_str('action', 20) === 'delete') {
  $id = post_int('id');
  if (db_run('DELETE FROM blog_posts WHERE id = ?', [$id])) flash('ok', 'Đã xóa bài viết.');
  else flash('err', 'Không tìm thấy bài viết.');
  admin_area_redirect('admin/blog.php');
}

$total = (int)db_one('SELECT COUNT(*) AS n FROM blog_posts')['n'];
$perPage = 30;
$pages = max(1, (int)ceil($total / $perPage));
$page = isset($_GET['page']) && ctype_digit((string)$_GET['page']) ? min($pages, max(1, (int)$_GET['page'])) : 1;
$posts = db_all(
  'SELECT id, title, summary, status, published_at, updated_at FROM blog_posts ORDER BY updated_at DESC, id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage)
);

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn"><section class="wn-container">
  <?php admin_tabs('blog'); ?>
  <div class="wn-toolbar"><a class="wn-btn" href="<?= e(admin_area_url('admin/blog-form.php')) ?>">Tạo bài viết</a></div>
  <div class="wn-tablebox"><table class="wn-table">
    <thead><tr><th>Tiêu đề</th><th>Trạng thái</th><th>Ngày đăng</th><th>Cập nhật</th><th>Hành động</th></tr></thead>
    <tbody>
      <?php foreach ($posts as $post): ?>
        <tr>
          <td><strong><?= e($post['title']) ?></strong><?php if ($post['summary']): ?><small class="wn-customer-sub"><?= e($post['summary']) ?></small><?php endif; ?></td>
          <td><?= $post['status'] === 'published' ? 'Đã đăng' : 'Bản nháp' ?></td>
          <td><?= $post['published_at'] ? e(ngay_gio($post['published_at'])) : '—' ?></td>
          <td><?= e(ngay_gio($post['updated_at'])) ?></td>
          <td class="wn-actions">
            <a class="wn-icon-btn wn-icon-blue" href="<?= e(admin_area_url('admin/blog-form.php?id=' . (int)$post['id'])) ?>" title="Sửa" aria-label="Sửa bài viết"><?= icon('pencil') ?></a>
            <form method="post" data-confirm="Xóa bài viết &quot;<?= e($post['title']) ?>&quot;?">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$post['id'] ?>">
              <button type="submit" class="wn-icon-btn wn-icon-red" title="Xóa" aria-label="Xóa bài viết"><?= icon('trash') ?></button>
            </form>
            <?php if ($post['status'] === 'published'): ?><a class="wn-btn-gray" href="<?= e(url('blog-post.php?id=' . (int)$post['id'])) ?>" target="_blank" rel="noopener">Xem</a><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$posts): ?><tr><td colspan="5" class="wn-empty-cell">Chưa có bài viết nào.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <?php if ($pages > 1): ?><nav class="wn-pager" aria-label="Phân trang"><?php for ($i = 1; $i <= $pages; $i++): ?><a href="<?= e(admin_area_url('admin/blog.php?page=' . $i)) ?>" class="<?= $i === $page ? 'active' : '' ?>"><?= $i ?></a><?php endfor; ?></nav><?php endif; ?>
</section></div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
