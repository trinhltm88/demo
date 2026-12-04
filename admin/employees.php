<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';
$tieuDe = 'Quản trị – Nhân viên';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_str('action', 30) === 'toggle_status') {
  $id = post_int('id');
  $employee = db_one('SELECT id, full_name, status, previous_status FROM employees WHERE id = ?', [$id]);
  if (!$employee) {
    flash('err', 'Không tìm thấy nhân viên.');
  } else {
    $nextStatus = $employee['status'] === 'inactive'
      ? ($employee['previous_status'] ?: 'active')
      : 'inactive';
    db_run(
      "UPDATE employees
       SET previous_status = CASE WHEN status <> 'inactive' THEN status ELSE NULL END,
           status = ?
       WHERE id = ?",
      [$nextStatus, $id]
    );
    employee_history_log($id, 'status_changed', ['from' => $employee['status'], 'to' => $nextStatus]);
    flash('ok', 'Đã cập nhật trạng thái nhân viên ' . $employee['full_name'] . '.');
  }
  redirect('admin/employees.php');
}

$search = isset($_GET['q']) && is_string($_GET['q']) ? trim(mb_substr($_GET['q'], 0, 100)) : '';
$status = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '';
$statuses = admin_employee_statuses();
if ($status !== '' && !isset($statuses[$status])) $status = '';

$stats = db_one(
  "SELECT COUNT(*) AS total,
          SUM(status = 'active') AS active,
          SUM(status = 'on_leave') AS on_leave,
          SUM(status = 'onboarding') AS onboarding
   FROM employees"
);
$where = [];
$params = [];
if ($search !== '') {
  $where[] = "(e.full_name LIKE ? ESCAPE '!' OR e.email LIKE ? ESCAPE '!')";
  $term = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
  array_push($params, $term, $term);
}
if ($status !== '') {
  $where[] = 'e.status = ?';
  $params[] = $status;
}
$filterSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$totalFiltered = (int)db_one('SELECT COUNT(*) AS n FROM employees e' . $filterSql, $params)['n'];
$perPage = 20;
$pages = max(1, (int)ceil($totalFiltered / $perPage));
$page = isset($_GET['page']) && ctype_digit((string)$_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$page = min($page, $pages);
$employees = db_all(
  'SELECT e.* FROM employees e' . $filterSql .
  ' ORDER BY e.created_at DESC, e.id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage),
  $params
);
$recent = db_all(
  'SELECT e.id, e.full_name, e.position, e.hire_date
   FROM employees e
   ORDER BY e.hire_date DESC, e.id DESC LIMIT 5'
);
$salaryFrequencyLabels = [
  'hourly' => 'Theo giờ',
  'daily' => 'Hàng ngày',
  'weekly' => 'Hàng tuần',
  'monthly' => 'Hàng tháng',
  'yearly' => 'Hàng năm',
];

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('employees'); ?>

  <div class="employee-heading">
    <div>
      <p class="employee-eyebrow">NHÂN SỰ · FELIX</p>
      <h2>Quản lý nhân viên</h2>
      <p class="wn-muted">Theo dõi hồ sơ, vị trí công việc và mức lương nhân viên.</p>
    </div>
    <div>
      <a class="employee-primary" href="<?= e(url('admin/employee-form.php')) ?>">＋ Thêm nhân viên</a>
    </div>
  </div>

  <div class="employee-stats">
    <article class="employee-stat employee-stat-blue">
      <span class="employee-stat-icon" aria-hidden="true">♧</span>
      <p>Tổng nhân viên</p><strong><?= (int)$stats['total'] ?></strong>
      <small>Toàn bộ hồ sơ</small>
    </article>
    <article class="employee-stat employee-stat-green">
      <span class="employee-stat-icon" aria-hidden="true">✓</span>
      <p>Đang làm việc</p><strong><?= (int)$stats['active'] ?></strong>
      <small>Nhân sự đang hoạt động</small>
    </article>
    <article class="employee-stat employee-stat-amber">
      <span class="employee-stat-icon" aria-hidden="true">◷</span>
      <p>Đang nghỉ phép</p><strong><?= (int)$stats['on_leave'] ?></strong>
      <small>Được cập nhật từ hồ sơ</small>
    </article>
    <article class="employee-stat employee-stat-violet">
      <span class="employee-stat-icon" aria-hidden="true">✦</span>
      <p>Đang thử việc</p><strong><?= (int)$stats['onboarding'] ?></strong>
      <small>Nhân viên mới gia nhập</small>
    </article>
  </div>

  <div class="employee-layout">
    <div class="employee-main">
      <form method="get" class="employee-filters">
        <label class="employee-search">
          <span aria-hidden="true">⌕</span>
          <input type="search" name="q" value="<?= e($search) ?>" placeholder="Tìm kiếm nhân viên" aria-label="Tìm kiếm nhân viên">
        </label>
        <select name="status" aria-label="Lọc theo trạng thái">
          <option value="">Tất cả trạng thái</option>
          <?php foreach ($statuses as $key => $label): ?>
            <option value="<?= e($key) ?>"<?= $status === $key ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <button class="employee-filter-button" type="submit">Lọc danh sách</button>
      </form>

      <div class="employee-table-card">
        <div class="employee-table-heading">
          <div><h3>Danh sách nhân viên</h3><p><?= $totalFiltered ?> hồ sơ<?= $search !== '' || $status !== '' ? ' phù hợp bộ lọc' : '' ?></p></div>
          <?php if ($search !== '' || $status !== ''): ?><a href="<?= e(url('admin/employees.php')) ?>">Xóa bộ lọc</a><?php endif; ?>
        </div>
        <div class="wn-tablebox employee-tablebox">
          <table class="wn-table employee-table">
            <thead><tr><th>Nhân viên</th><th>Chức danh</th><th>Lương cơ bản</th><th>Ngày vào làm</th><th>Trạng thái</th><th>Hành động</th></tr></thead>
            <tbody>
              <?php foreach ($employees as $employee): ?>
                <tr>
                  <td>
                    <div class="employee-person">
                      <span class="employee-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($employee['full_name'], 0, 1))) ?></span>
                      <span><strong><?= e($employee['full_name']) ?></strong><small><?= e($employee['email']) ?></small></span>
                    </div>
                  </td>
                  <td><?= e($employee['position']) ?></td>
                  <td><?= e(number_format((float)$employee['salary'], 0, ',', '.')) ?> <?= e($employee['salary_currency'] ?? 'VND') ?><small class="employee-salary-frequency"><?= e($salaryFrequencyLabels[$employee['salary_frequency'] ?? 'monthly'] ?? 'Hàng tháng') ?></small></td>
                  <td><?= e(date('d/m/Y', strtotime($employee['hire_date']))) ?></td>
                  <td><span class="employee-status employee-status-<?= e($employee['status']) ?>"><?= e(admin_employee_status_label($employee['status'])) ?></span></td>
                  <td class="employee-actions">
                    <div class="employee-action-grid">
                      <a class="employee-detail employee-icon-action" href="<?= e(url('admin/employee-form.php?id=' . (int)$employee['id'])) ?>" title="Chi tiết" aria-label="Chi tiết nhân viên <?= e($employee['full_name']) ?>"><?= icon('eye') ?></a>
                      <a class="employee-edit employee-icon-action" href="<?= e(url('admin/employee-form.php?id=' . (int)$employee['id'])) ?>" title="<?= empty($employee['user_id']) ? 'Tạo tài khoản' : 'Chỉnh sửa' ?>" aria-label="<?= empty($employee['user_id']) ? 'Tạo tài khoản cho ' : 'Chỉnh sửa ' ?><?= e($employee['full_name']) ?>"><?= empty($employee['user_id']) ? icon('user-plus') : icon('pencil') ?></a>
                      <?php if ($employee['status'] === 'inactive'): ?>
                        <form method="post">
                          <?= csrf_field() ?><input type="hidden" name="action" value="toggle_status"><input type="hidden" name="id" value="<?= (int)$employee['id'] ?>">
                          <button class="employee-reactivate employee-icon-action" type="submit" title="Kích hoạt" aria-label="Kích hoạt nhân viên <?= e($employee['full_name']) ?>"><?= icon('user-check') ?></button>
                        </form>
                      <?php else: ?>
                        <form method="post" data-confirm="Chuyển nhân viên này sang trạng thái đã nghỉ việc?">
                          <?= csrf_field() ?><input type="hidden" name="action" value="toggle_status"><input type="hidden" name="id" value="<?= (int)$employee['id'] ?>">
                          <button class="employee-deactivate employee-icon-action" type="submit" title="Ngừng" aria-label="Ngừng hoạt động nhân viên <?= e($employee['full_name']) ?>"><?= icon('user-x') ?></button>
                        </form>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$employees): ?><tr><td colspan="6" class="wn-empty-cell">Không tìm thấy nhân viên phù hợp.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
        <?php if ($pages > 1): ?>
          <nav class="employee-pagination" aria-label="Phân trang danh sách nhân viên">
            <span>Trang <?= $page ?> / <?= $pages ?></span>
            <div>
              <?php if ($page > 1): ?><a href="<?= e(url('admin/employees.php?' . http_build_query(['q' => $search, 'status' => $status, 'page' => $page - 1]))) ?>">← Trước</a><?php endif; ?>
              <?php if ($page < $pages): ?><a href="<?= e(url('admin/employees.php?' . http_build_query(['q' => $search, 'status' => $status, 'page' => $page + 1]))) ?>">Sau →</a><?php endif; ?>
            </div>
          </nav>
        <?php endif; ?>
      </div>
    </div>

    <aside class="employee-aside">
      <section class="employee-side-card">
        <div class="employee-side-heading"><h3>Nhân viên mới</h3><a href="<?= e(url('admin/employee-form.php')) ?>">＋</a></div>
        <?php foreach ($recent as $person): ?>
          <a class="employee-recent" href="<?= e(url('admin/employee-form.php?id=' . (int)$person['id'])) ?>">
            <span class="employee-avatar employee-avatar-small" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($person['full_name'], 0, 1))) ?></span>
          <span><strong><?= e($person['full_name']) ?></strong><small><?= e($person['position']) ?> · <?= e(date('d/m/Y', strtotime($person['hire_date']))) ?></small></span>
          </a>
        <?php endforeach; ?>
        <?php if (!$recent): ?><p class="employee-side-empty">Chưa có hồ sơ nhân viên.</p><?php endif; ?>
      </section>
    </aside>
  </div>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
