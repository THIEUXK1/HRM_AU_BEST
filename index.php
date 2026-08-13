<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/EmployeeRepository.php';

$pageTitle = 'Tổng quan';

try {
    $stats     = dashboardStats();
    $companies = listCompanies(true);
    $lastSync  = listSyncLogs(1)[0] ?? null;
    $error     = null;
} catch (Throwable $ex) {
    $error = $ex->getMessage();
}

require __DIR__ . '/includes/header.php';
?>

<?php if ($error): ?>
    <div class="alert alert-error">Không đọc được dữ liệu: <?= e($error) ?></div>
<?php else: ?>

<div class="cards">
    <div class="card accent">
        <div class="card-label">Nhân viên Việt Nam</div>
        <div class="card-value"><?= number_format((int) $stats['vn_active']) ?></div>
        <div class="card-note">Đang làm việc</div>
    </div>
    <div class="card">
        <div class="card-label">Phòng ban</div>
        <div class="card-value"><?= number_format($stats['vn_departments']) ?></div>
        <div class="card-note">Trong phạm vi Việt Nam</div>
    </div>
    <div class="card">
        <div class="card-label">Toàn tập đoàn</div>
        <div class="card-value"><?= number_format((int) $stats['all_active']) ?></div>
        <div class="card-note">Gồm cả TQ, HK, Sri Lanka</div>
    </div>
    <div class="card">
        <div class="card-label">Đã nghỉ việc</div>
        <div class="card-value"><?= number_format((int) $stats['inactive']) ?></div>
        <div class="card-note">Giữ lại, không xoá</div>
    </div>
</div>

<div class="panel" style="margin-bottom:22px">
    <div class="panel-head">
        <span class="panel-title">Nhân sự theo pháp nhân Việt Nam</span>
        <a class="btn btn-ghost" href="employees.php">Xem danh sách đầy đủ →</a>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Mã</th>
                    <th>Tên công ty</th>
                    <th>Tên tiếng Anh</th>
                    <th>Số nhân viên</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($companies as $c): ?>
                <tr>
                    <td class="code"><?= e($c['ltd_id']) ?></td>
                    <td class="wrap"><?= e($c['ltd_name']) ?></td>
                    <td class="wrap"><?= e($c['ltd_name_en']) ?: '—' ?></td>
                    <td><strong><?= number_format((int) $c['total']) ?></strong></td>
                    <td><a href="employees.php?ltd=<?= urlencode($c['ltd_id']) ?>">Xem →</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <span class="panel-title">Lần đồng bộ gần nhất</span>
        <a class="btn btn-ghost" href="sync-logs.php">Xem toàn bộ log →</a>
    </div>
    <div class="panel-body">
        <?php if (!$lastSync): ?>
            <div class="empty">Chưa có lần đồng bộ nào.</div>
        <?php else: ?>
            <div class="detail-grid">
                <div class="detail-row">
                    <div class="detail-label">Thời điểm</div>
                    <div class="detail-value"><?= e(date('d/m/Y H:i:s', strtotime($lastSync['started_at']))) ?></div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Trạng thái</div>
                    <div class="detail-value">
                        <span class="badge <?= $lastSync['status'] === 'SUCCESS' ? 'badge-on' : 'badge-off' ?>">
                            <?= e($lastSync['status']) ?>
                        </span>
                    </div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Bản ghi nguồn</div>
                    <div class="detail-value"><?= number_format((int) $lastSync['source_rows']) ?></div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Thêm / Sửa / Vô hiệu</div>
                    <div class="detail-value">
                        <?= (int) $lastSync['rows_inserted'] ?> /
                        <?= (int) $lastSync['rows_updated'] ?> /
                        <?= (int) $lastSync['rows_deactivated'] ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
