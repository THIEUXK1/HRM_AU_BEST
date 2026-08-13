<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/EmployeeRepository.php';

$pageTitle = 'Log đồng bộ';

try {
    $logs  = listSyncLogs(50);
    $error = null;
} catch (Throwable $ex) {
    $error = $ex->getMessage();
    $logs  = [];
}

require __DIR__ . '/includes/header.php';
?>

<?php if ($error): ?>
    <div class="alert alert-error">Không đọc được dữ liệu: <?= e($error) ?></div>
<?php endif; ?>

<div class="panel">
    <div class="panel-head">
        <span class="panel-title">50 lần chạy gần nhất</span>
        <span class="pager-info">Job <code>Sync_Employees_HRMS_to_HRM_AU2</code> — hằng ngày 06:00</span>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Bắt đầu</th>
                    <th>Kết thúc</th>
                    <th>Bản ghi nguồn</th>
                    <th>Thêm mới</th>
                    <th>Cập nhật</th>
                    <th>Vô hiệu</th>
                    <th>Trạng thái</th>
                    <th>Lỗi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$logs): ?>
                <tr><td colspan="9" class="empty">Chưa có lần đồng bộ nào.</td></tr>
            <?php else: ?>
                <?php foreach ($logs as $l): ?>
                <tr>
                    <td class="code"><?= (int) $l['id'] ?></td>
                    <td><?= e(date('d/m/Y H:i:s', strtotime($l['started_at']))) ?></td>
                    <td><?= $l['finished_at'] ? e(date('H:i:s', strtotime($l['finished_at']))) : '—' ?></td>
                    <td><?= number_format((int) $l['source_rows']) ?></td>
                    <td><?= number_format((int) $l['rows_inserted']) ?></td>
                    <td><?= number_format((int) $l['rows_updated']) ?></td>
                    <td><?= number_format((int) $l['rows_deactivated']) ?></td>
                    <td>
                        <span class="badge <?= $l['status'] === 'SUCCESS' ? 'badge-on' : ($l['status'] === 'FAILED' ? 'badge-off' : 'badge-neutral') ?>">
                            <?= e($l['status']) ?>
                        </span>
                    </td>
                    <td class="wrap"><?= e($l['error_message']) ?: '—' ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
