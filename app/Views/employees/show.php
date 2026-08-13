<?php
declare(strict_types=1);
/** Chi tiết một nhân viên. Biến cần có: $emp (mảng hoặc null), $code. */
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
            detailRow('Mã nhân viên',    $emp['employee_code']);
            detailRow('Họ và tên',       $emp['full_name']);
            detailRow('Tên tiếng Anh',   $emp['full_name_en']);
            detailRow('Giới tính',       $emp['gender']);
            detailRow('Công ty',         $emp['ltd_name']);
            detailRow('Công ty (EN)',    $emp['ltd_name_en']);
            detailRow('Phòng ban',       $emp['dept_name']);
            detailRow('Mã phòng ban',    $emp['dept_code']);
            detailRow('Chức vụ',         $emp['job_name']);
            detailRow('Cấp bậc',         $emp['job_grade_code']);
            detailRow('Nhà máy',         $emp['factory']);
            detailRow('Xưởng',           $emp['workshop']);
            detailRow('Chuyền',          $emp['workline']);
            detailRow('Mã ca',           $emp['shift_code']);
            detailRow('Số thẻ',          $emp['card_no']);
            detailRow('ZKTime USERID',   $emp['zk_userid'] !== null ? (string) $emp['zk_userid'] : null);
            detailRow('Ngày vào làm',    d($emp['hire_date']));
            detailRow('Ngày nghỉ việc',  $emp['termination_date'] ? d($emp['termination_date']) : null);
            detailRow('Đồng bộ lần đầu', $emp['first_synced_at']);
            detailRow('Đồng bộ gần nhất', $emp['last_synced_at']);
            ?>
        </div>
    </div>
</div>

<?php endif; ?>
