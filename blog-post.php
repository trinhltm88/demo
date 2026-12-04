<?php
require 'includes/bootstrap.php';
$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
$post = $id ? db_one("SELECT * FROM blog_posts WHERE id = ? AND status = 'published'", [$id]) : null;
if (!$post) abort_page(404, 'Không tìm thấy bài viết', 'Bài viết không tồn tại hoặc chưa được đăng.');
$tieuDe = $post['title'];
include 'includes/header.php';
?>
<div class="wn"><article class="wn-container wn-panel wn-formbox">
  <a class="wn-back" href="<?= e(url('blog.php')) ?>">← Quay lại Tin tức</a>
  <small class="muted"><?= e(date('d/m/Y', strtotime($post['published_at']))) ?></small>
  <h1 class="wn-title"><?= e($post['title']) ?></h1>
  <?php if ($post['summary']): ?><p><strong><?= e($post['summary']) ?></strong></p><?php endif; ?>
  <div class="wn-desc"><?= nl2br(e($post['content'])) ?></div>
</article></div>
<?php include 'includes/footer.php'; ?>
