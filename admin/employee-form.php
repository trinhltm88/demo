<?php
require __DIR__ . '/_guard.php';
require __DIR__ . '/_tabs.php';

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
$employee = $id ? db_one('SELECT * FROM employees WHERE id = ?', [$id]) : null;
if ($id && !$employee) abort_page(404, 'Không tìm thấy nhân viên', 'Hồ sơ nhân viên không tồn tại.');

$tieuDe = $employee ? 'Quản trị – Cập nhật nhân viên' : 'Quản trị – Thêm nhân viên';
$employmentTypes = [
  'full_time' => 'Toàn thời gian',
  'part_time' => 'Bán thời gian',
  'contract' => 'Hợp đồng',
];
$salaryFrequencies = [
  'hourly' => 'Theo giờ',
  'daily' => 'Hàng ngày',
  'weekly' => 'Hàng tuần',
  'monthly' => 'Hàng tháng',
  'yearly' => 'Hàng năm',
];
$nameParts = preg_split('/\s+/', trim((string)($employee['full_name'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
$firstName = $nameParts ? array_pop($nameParts) : '';
$lastName = implode(' ', $nameParts);
$form = [
  'first_name' => $firstName,
  'last_name' => $lastName,
  'email' => $employee['email'] ?? '',
  'hire_date' => $employee['hire_date'] ?? date('Y-m-d'),
  'position' => $employee['position'] ?? '',
  'employment_type' => $employee['employment_type'] ?? 'full_time',
  'team' => $employee['department'] ?? '',
  'manager_employee_id' => (int)($employee['manager_employee_id'] ?? 0),
  'office' => $employee['office'] ?? '',
  'salary' => (string)($employee['salary'] ?? ''),
  'salary_frequency' => $employee['salary_frequency'] ?? 'monthly',
];
$sendInvite = false;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $form = [
    'first_name' => post_str('first_name', 100),
    'last_name' => post_str('last_name', 100),
    'email' => post_str('email', 150),
    'hire_date' => post_str('hire_date', 10),
    'position' => post_str('position', 100),
    'employment_type' => post_str('employment_type', 20),
    'team' => post_str('team', 100),
    'manager_employee_id' => post_int('manager_employee_id'),
    'office' => post_str('office', 100),
    'salary' => post_str('salary', 20),
    'salary_frequency' => post_str('salary_frequency', 20),
  ];
  $sendInvite = isset($_POST['send_invite']) && $_POST['send_invite'] === '1';
  $form['full_name'] = trim($form['last_name'] . ' ' . $form['first_name']);
  $linkedUserId = $employee ? (int)($employee['user_id'] ?? 0) : 0;
  $managerInput = $_POST['manager_employee_id'] ?? '0';

  if ($form['first_name'] === '') $errors[] = 'Vui lòng nhập tên.';
  if ($form['last_name'] === '') $errors[] = 'Vui lòng nhập họ.';
  if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($form['email']) > 100) $errors[] = 'Email không hợp lệ (tối đa 100 ký tự).';
  $hireDate = DateTime::createFromFormat('!Y-m-d', $form['hire_date']);
  if (!$hireDate || $hireDate->format('Y-m-d') !== $form['hire_date']) $errors[] = 'Ngày bắt đầu không hợp lệ.';
  if ($form['position'] === '') $errors[] = 'Vui lòng nhập chức danh công việc.';
  if (!isset($employmentTypes[$form['employment_type']])) $errors[] = 'Loại hình làm việc không hợp lệ.';
  if ($form['team'] === '') $errors[] = 'Vui lòng nhập đội nhóm.';
  if (!is_string($managerInput) || !ctype_digit($managerInput)) $errors[] = 'Quản lý trực tiếp không hợp lệ.';
  if ($form['manager_employee_id'] && !db_one('SELECT id FROM employees WHERE id = ? AND id <> ?', [$form['manager_employee_id'], $id])) {
    $errors[] = 'Quản lý trực tiếp không hợp lệ.';
  }
  if ($form['office'] === '') $errors[] = 'Vui lòng nhập tên văn phòng.';
  if (!preg_match('/^\d{1,12}(\.\d{1,2})?$/', $form['salary'])) $errors[] = 'Số lương phải là số không âm, tối đa 12 chữ số và 2 số thập phân.';
  if (!isset($salaryFrequencies[$form['salary_frequency']])) $errors[] = 'Tần suất trả lương không hợp lệ.';
  if (!$errors && db_one('SELECT id FROM employees WHERE email = ? AND id <> ?', [$form['email'], $id])) {
    $errors[] = 'Email này đã được sử dụng cho hồ sơ nhân viên khác.';
  }
  if (!$errors && db_one(
    'SELECT id FROM users WHERE (email = ? OR username = ?) AND id <> ?',
    [$form['email'], $form['email'], $linkedUserId]
  )) {
    $errors[] = 'Email hoặc tên đăng nhập đã được tài khoản khác sử dụng.';
  }

  if (!$errors) {
    $temporaryPassword = $linkedUserId ? null : bin2hex(random_bytes(6));
    $pdo = db();
    $pdo->beginTransaction();
    try {
      if ($employee) {
        db_run(
          'UPDATE employees
           SET full_name = ?, email = ?, hire_date = ?, position = ?, employment_type = ?,
               department = ?, manager_employee_id = ?, office = ?, salary = ?, salary_frequency = ?
           WHERE id = ?',
          [
            $form['full_name'], $form['email'], $form['hire_date'], $form['position'],
            $form['employment_type'], $form['team'], $form['manager_employee_id'] ?: null,
            $form['office'], $form['salary'], $form['salary_frequency'], $id,
          ]
        );
        if ($linkedUserId) {
          db_run('UPDATE users SET username = ?, email = ?, full_name = ? WHERE id = ?', [
            $form['email'], $form['email'], $form['full_name'], $linkedUserId,
          ]);
        } else {
          db_run(
            'INSERT INTO users (username, email, password, full_name, role, must_change_password)
             VALUES (?, ?, ?, ?, ?, ?)',
            [
              $form['email'], $form['email'], password_hash($temporaryPassword, PASSWORD_DEFAULT),
              $form['full_name'], 'employee', $sendInvite ? 0 : 1,
            ]
          );
          $linkedUserId = (int)$pdo->lastInsertId();
          db_run('UPDATE employees SET user_id = ? WHERE id = ?', [$linkedUserId, $id]);
        }
      } else {
        db_run(
          'INSERT INTO users (username, email, password, full_name, role, must_change_password)
           VALUES (?, ?, ?, ?, ?, ?)',
          [
            $form['email'], $form['email'], password_hash($temporaryPassword, PASSWORD_DEFAULT),
            $form['full_name'], 'employee', $sendInvite ? 0 : 1,
          ]
        );
        $linkedUserId = (int)$pdo->lastInsertId();
        db_run(
          'INSERT INTO employees
           (user_id, full_name, email, hire_date, position, employment_type, department,
            manager_employee_id, office, salary, salary_frequency, status)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
          [
            $linkedUserId, $form['full_name'], $form['email'], $form['hire_date'],
            $form['position'], $form['employment_type'], $form['team'],
            $form['manager_employee_id'] ?: null, $form['office'], $form['salary'],
            $form['salary_frequency'], 'active',
          ]
        );
        $employeeId = (int)$pdo->lastInsertId();
        employee_history_log($employeeId, 'created', ['status' => 'active', 'account_created' => true]);
      }
      if ($employee) employee_history_log($id, 'updated', ['profile_updated' => true]);
      $pdo->commit();

      if ($sendInvite) {
        try {
          ensure_reset_table();
          $inviteUser = db_one('SELECT id, username, email, full_name FROM users WHERE id = ?', [$linkedUserId]);
          $inviteResult = reset_send_link($inviteUser, reset_create_token($linkedUserId), true);
          if ($inviteResult['sent'] && $inviteResult['link']) {
            flash('ok', 'Đã lưu hồ sơ và gửi lời mời. Liên kết đặt mật khẩu: ' . $inviteResult['link']);
          } elseif ($inviteResult['sent']) {
            flash('ok', 'Đã lưu hồ sơ và gửi lời mời đến ' . $form['email'] . '.');
          } elseif ($inviteResult['link']) {
            flash('err', 'Đã lưu hồ sơ nhưng email không gửi được. Liên kết đặt mật khẩu (chế độ demo): ' . $inviteResult['link']);
          } else {
            flash('err', 'Đã lưu hồ sơ nhưng email chưa gửi được. Kiểm tra cấu hình email và storage/mail_errors.log.');
          }
        } catch (Exception $ex) {
          error_log('employee-invite: ' . $ex->getMessage());
          flash('err', 'Đã lưu hồ sơ nhưng chưa gửi được lời mời. Hãy dùng chức năng đặt lại mật khẩu trong danh sách nhân viên.');
        }
      } elseif ($temporaryPassword) {
        flash('ok', ($employee ? 'Đã tạo tài khoản nhân viên. ' : 'Đã thêm nhân viên. ')
          . 'Tên đăng nhập: ' . $form['email'] . ' · Mật khẩu tạm: ' . $temporaryPassword . ' (cần đổi khi đăng nhập).');
      } else {
        flash('ok', 'Đã cập nhật hồ sơ nhân viên.');
      }
      redirect('admin/employees.php');
    } catch (PDOException $ex) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      if ($ex->getCode() === '23000') {
        $errors[] = 'Email hoặc tên đăng nhập đã được sử dụng cho tài khoản hoặc hồ sơ nhân viên khác.';
      } else {
        error_log('employee-form: ' . $ex->getMessage());
        $errors[] = 'Không thể lưu hồ sơ nhân viên lúc này. Vui lòng thử lại.';
      }
    }
  }
}

$managers = db_all('SELECT id, full_name FROM employees WHERE id <> ? ORDER BY full_name', [$id]);

include dirname(__DIR__) . '/includes/header.php';
?>
<div class="wn">
<section class="wn-container">
  <?php admin_tabs('employees'); ?>
  <a class="wn-back" href="<?= e(url('admin/employees.php')) ?>">← Người lao động</a>
  <?php foreach ($errors as $error): ?><div class="wn-error"><?= e($error) ?></div><?php endforeach; ?>

  <form method="post" class="employee-form employee-form-page">
    <?= csrf_field() ?>
    <section class="employee-form-panel">
      <h2>Thông tin cơ bản</h2>
      <div class="employee-form-grid">
        <div>
          <label for="first_name">Tên <span>*</span></label>
          <input id="first_name" name="first_name" value="<?= e($form['first_name']) ?>" maxlength="100" required>
        </div>
        <div>
          <label for="last_name">Họ <span>*</span></label>
          <input id="last_name" name="last_name" value="<?= e($form['last_name']) ?>" maxlength="100" required>
        </div>
        <div>
          <label for="email">Email <span>*</span></label>
          <input id="email" type="email" name="email" value="<?= e($form['email']) ?>" maxlength="100" autocomplete="email" required>
        </div>
        <label class="employee-invite-option">
          <input type="checkbox" name="send_invite" value="1"<?= $sendInvite ? ' checked' : '' ?>>
          <span><?= $employee && !empty($employee['user_id']) ? 'Gửi liên kết đặt mật khẩu mới đến email nhân viên.' : 'Gửi lời mời qua email để nhân viên đăng nhập ngay.' ?></span>
        </label>
      </div>
    </section>

    <section class="employee-form-panel">
      <h2>Thông tin việc làm</h2>
      <div class="employee-form-grid">
        <div>
          <label for="hire_date">Ngày bắt đầu <span>*</span></label>
          <input id="hire_date" type="date" name="hire_date" value="<?= e($form['hire_date']) ?>" required>
        </div>
        <div>
          <label for="position">Chức danh công việc <span>*</span></label>
          <input id="position" name="position" value="<?= e($form['position']) ?>" maxlength="100" required>
        </div>
        <div>
          <label for="employment_type">Loại hình việc làm <span>*</span></label>
          <select id="employment_type" name="employment_type" required>
            <?php foreach ($employmentTypes as $key => $label): ?>
              <option value="<?= e($key) ?>"<?= $form['employment_type'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </section>

    <section class="employee-form-panel">
      <h2>Đội nhóm và Văn phòng</h2>
      <div class="employee-form-grid">
        <div>
          <label for="team">Đội nhóm <span>*</span></label>
          <input id="team" name="team" value="<?= e($form['team']) ?>" maxlength="100" placeholder="Ví dụ: Bán hàng" required>
        </div>
        <div>
          <label for="manager_employee_id">Quản lý trực tiếp</label>
          <select id="manager_employee_id" name="manager_employee_id">
            <option value="0">Không có quản lý trực tiếp</option>
            <?php foreach ($managers as $manager): ?>
              <option value="<?= (int)$manager['id'] ?>"<?= (int)$form['manager_employee_id'] === (int)$manager['id'] ? ' selected' : '' ?>><?= e($manager['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="office">Tên văn phòng <span>*</span></label>
          <input id="office" name="office" value="<?= e($form['office']) ?>" maxlength="100" placeholder="Ví dụ: Cửa hàng chính" required>
        </div>
      </div>
    </section>

    <section class="employee-form-panel">
      <h2>Chi tiết lương</h2>
      <div class="employee-form-grid employee-salary-grid">
        <div>
          <label for="salary">Số lương <span>*</span></label>
          <input id="salary" type="number" name="salary" value="<?= e($form['salary']) ?>" min="0" max="999999999999.99" step="0.01" required>
        </div>
        <div>
          <label for="salary_frequency">Tần suất trả lương <span>*</span></label>
          <select id="salary_frequency" name="salary_frequency" required>
            <?php foreach ($salaryFrequencies as $key => $label): ?>
              <option value="<?= e($key) ?>"<?= $form['salary_frequency'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </section>

    <div class="employee-form-actions">
      <a class="employee-cancel" href="<?= e(url('admin/employees.php')) ?>">Hủy bỏ</a>
      <button class="employee-primary" type="submit"><?= $employee ? 'Lưu thay đổi' : 'Thêm nhân viên' ?></button>
    </div>
  </form>
</section>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
