<?php
require 'includes/bootstrap.php';
$tieuDe = 'Tin tức';
$posts = db_all(
  "SELECT id, title, summary, published_at FROM blog_posts
   WHERE status = 'published' ORDER BY published_at DESC, id DESC LIMIT 50"
);
include 'includes/header.php';
?>
<div class="wn"><section class="wn-container">
  <h1 class="wn-title">Tin tức &amp; Cảm hứng</h1>
  <?php if (!$posts): ?>
    <div class="wn-empty">Hiện chưa có bài viết nào.</div>
  <?php else: ?>
    <div class="wn-grid">
      <?php foreach ($posts as $post): ?>
        <article class="wn-panel wn-formbox">
          <small class="muted"><?= e(date('d/m/Y', strtotime($post['published_at']))) ?></small>
          <h2><a href="<?= e(url('blog-post.php?id=' . (int)$post['id'])) ?>"><?= e($post['title']) ?></a></h2>
          <?php if ($post['summary']): ?><p><?= e($post['summary']) ?></p><?php endif; ?>
          <p class="mt"><a class="wn-btn" href="<?= e(url('blog-post.php?id=' . (int)$post['id'])) ?>">Đọc bài viết</a></p>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section></div>
<?php include 'includes/footer.php'; ?>
