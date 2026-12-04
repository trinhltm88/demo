<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
require_perm('content.manage');

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
$post = $id ? db_one('SELECT * FROM blog_posts WHERE id = ?', [$id]) : null;
if ($id && !$post) abort_page(404, 'Không tìm thấy bài viết', 'Bài viết không tồn tại.');
$tieuDe = $post ? 'Quản trị – Sửa bài viết' : 'Quản trị – Tạo bài viết';
$form = $post ?: ['title' => '', 'summary' => '', 'content' => '', 'status' => 'draft'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $form = [
    'title' => post_str('title', 200),
    'summary' => post_str('summary', 500),
    'content' => post_str('content', 100000),
    'status' => post_str('status', 20),
  ];
  if (mb_strlen($form['title']) < 3) $errors[] = 'Tiêu đề cần có ít nhất 3 ký tự.';
  if (trim($form['content']) === '') $errors[] = 'Vui lòng nhập nội dung bài viết.';
  if (!in_array($form['status'], ['draft', 'published'], true)) $errors[] = 'Trạng thái bài viết không hợp lệ.';

  if (!$errors) {
    $publishedAt = $form['status'] === 'published'
      ? ($post && $post['status'] === 'published' ? $post['published_at'] : date('Y-m-d H:i:s'))
      : null;
    if ($post) {
      db_run('UPDATE blog_posts SET title = ?, summary = ?, content = ?, status = ?, published_at = ? WHERE id = ?',
        [$form['title'], $form['summary'] ?: null, $form['content'], $form['status'], $publishedAt, $id]);
    } else {
      db_run('INSERT INTO blog_posts (title, summary, content, status, published_at) VALUES (?, ?, ?, ?, ?)',
        [$form['title'], $form['summary'] ?: null, $form['content'], $form['status'], $publishedAt]);
    }
    flash('ok', $post ? 'Đã cập nhật bài viết.' : 'Đã tạo bài viết.');
    admin_area_redirect('admin/blog.php');
  }
}

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn"><section class="wn-container">
  <?php admin_tabs('blog'); ?>
  <a class="wn-back" href="<?= e(admin_area_url('admin/blog.php')) ?>">← Quay lại danh sách bài viết</a>
  <div class="wn-panel wn-formbox">
    <h2><?= $post ? 'Sửa bài viết' : 'Tạo bài viết' ?></h2>
    <?php foreach ($errors as $error): ?><div class="wn-error"><?= e($error) ?></div><?php endforeach; ?>
    <form method="post" class="wn-form">
      <?= csrf_field() ?>
      <div class="wn-span2"><label for="post-title">Tiêu đề</label><input id="post-title" name="title" maxlength="200" value="<?= e($form['title']) ?>" required></div>
      <div class="wn-span2"><label for="post-summary">Mô tả ngắn</label><textarea id="post-summary" name="summary" rows="2" maxlength="500"><?= e($form['summary']) ?></textarea></div>
      <div class="wn-span2"><label for="post-content">Nội dung</label><textarea id="post-content" name="content" rows="16" maxlength="100000" required><?= e($form['content']) ?></textarea><small class="wn-hint">Nội dung dạng văn bản thuần; xuống dòng sẽ được giữ khi hiển thị.</small></div>
      <div><label for="post-status">Trạng thái</label><select id="post-status" name="status"><option value="draft"<?= $form['status'] === 'draft' ? ' selected' : '' ?>>Bản nháp — chỉ Admin xem</option><option value="published"<?= $form['status'] === 'published' ? ' selected' : '' ?>>Đã đăng — hiển thị công khai</option></select></div>
      <div class="wn-span2 wn-form-actions"><button class="wn-btn" type="submit">Lưu bài viết</button><a class="wn-btn-gray" href="<?= e(admin_area_url('admin/blog.php')) ?>">Hủy</a></div>
    </form>
  </div>
</section></div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
