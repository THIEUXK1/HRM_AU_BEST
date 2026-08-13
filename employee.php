<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/EmployeeRepository.php';

$code = trim((string) ($_GET['code'] ?? ''));
$emp  = $code !== '' ? findEmployee($code) : null;

$pageTitle = $emp ? ($emp['full_name'] ?: $emp['employee_code']) : 'Không tìm thấy';

require __DIR__ . '/includes/header.php';

/** In một ô thông tin. */
function row(string $label, ?string $value): void
{
    echo '<div class="detail-row"><div class="detail-label">' . e($label) . '</div>'
       . '<div class="detail-value">' . (e($value) ?: '—') . '</div></div>';
}
?>

<p><a href="employees.php">← Quay lại danh sách</a></p>

<?php if (!$emp): ?>
    <div class="alert">Không tìm thấy nhân viên có mã <strong><?= e($code) ?></strong>.</div>
<?php else: ?>

<div class="panel">
    <div class="panel-head">
        <span class="panel-title">
            <span class="code"><?= e($emp['employee_code']) ?></span> ·
            <?= e($emp['full_name']) ?: '(chưa có tên)' ?>
        </span>
        <span class="badge <?= $emp['is_active'] ? 'badge-on' : 'badge-off' ?>">
            <?= $emp['is_active'] ? 'Đang làm việc' : 'Đã nghỉ việc' ?>
        </span>
    </div>
    <div class="panel-body">
        <div class="detail-grid">
            <?php
            row('Mã nhân viên',   $emp['employee_code']);
            row('Họ và tên',      $emp['full_name']);
            row('Tên tiếng Anh',  $emp['full_name_en']);
            row('Giới tính',      $emp['gender']);
            row('Công ty',        $emp['ltd_name']);
            row('Công ty (EN)',   $emp['ltd_name_en']);
            row('Phòng ban',      $emp['dept_name']);
            row('Mã phòng ban',   $emp['dept_code']);
            row('Chức vụ',        $emp['job_name']);
            row('Cấp bậc',        $emp['job_grade_code']);
            row('Nhà máy',        $emp['factory']);
            row('Xưởng',          $emp['workshop']);
            row('Chuyền',         $emp['workline']);
            row('Mã ca',          $emp['shift_code']);
            row('Số thẻ',         $emp['card_no']);
            row('Ngày vào làm',   d($emp['hire_date']));
            row('Ngày nghỉ việc', $emp['termination_date'] ? d($emp['termination_date']) : null);
            row('Đồng bộ lần đầu', $emp['first_synced_at']);
            row('Đồng bộ gần nhất', $emp['last_synced_at']);
            ?>
        </div>
    </div>
</div>

<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
