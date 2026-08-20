<?php
declare(strict_types=1);
/**
 * Nội dung bên trong #attendance-panel: form lọc + bảng + phân trang.
 * Dùng chung cho render đầy đủ (attendance.php) và AJAX (attendance_data.php).
 * Biến cần có: toàn bộ state do AttendanceQueryService trả về.
 */
?>
<?php if ($error): ?>
    <div class="alert alert-error">Không đọc được dữ liệu: <?= e($error) ?></div>
<?php endif; ?>

<div class="panel-head">
    <form method="get" class="filters">
        <input type="hidden" name="scope" value="<?= $filters['vn_only'] ? 'vn' : 'all' ?>">
        <?php if ($code !== ''): ?>
            <input type="hidden" name="code" value="<?= e($code) ?>">
        <?php endif; ?>

        <div class="field">
            <label for="month">Tháng</label>
            <?php /* Sàn kỳ: dữ liệu trước mốc này không đủ tin để hiển thị — xem config app.period_min. */ ?>
            <input type="month" id="month" name="month" value="<?= e($month) ?>"
                   <?= $periodMin !== null ? 'min="' . e($periodMin) . '"' : '' ?>
                   max="<?= date('Y-m') ?>">
        </div>

        <?php if ($code === ''): ?>
            <div class="field">
                <label for="q">Tìm kiếm</label>
                <input type="text" id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="Mã NV hoặc họ tên...">
            </div>

            <div class="field">
                <label for="dept">Phòng ban</label>
                <select id="dept" name="dept">
                    <option value="">— Tất cả —</option>
                    <?php foreach ($depts as $d): ?>
                        <option value="<?= e($d['dept_code']) ?>" <?= $filters['dept'] !== '' && $filters['dept'] === $d['dept_code'] ? 'selected' : '' ?>>
                            <?= e($d['dept_name'] ?: $d['dept_code']) ?> (<?= number_format((int) $d['total']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label for="status">Trạng thái</label>
                <select id="status" name="status">
                    <option value="active"   <?= $filters['status'] === 'active'   ? 'selected' : '' ?>>Đang làm việc</option>
                    <option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>Đã nghỉ</option>
                    <option value="all"      <?= $filters['status'] === 'all'      ? 'selected' : '' ?>>Tất cả</option>
                </select>
            </div>

            <div class="field">
                <label for="pp">Hiển thị</label>
                <select id="pp" name="pp">
                    <option value=""    <?= !$isManual ? 'selected' : '' ?>>Vừa màn hình (tự động)</option>
                    <option value="25"  <?= $isManual && $ppEffective === '25'  ? 'selected' : '' ?>>25 dòng / trang</option>
                    <option value="50"  <?= $isManual && $ppEffective === '50'  ? 'selected' : '' ?>>50 dòng / trang</option>
                    <option value="100" <?= $isManual && $ppEffective === '100' ? 'selected' : '' ?>>100 dòng / trang</option>
                    <option value="500" <?= $isManual && $ppEffective === '500' ? 'selected' : '' ?>>500 dòng / trang</option>
                    <option value="all" <?= $showAll ? 'selected' : '' ?>>Tất cả</option>
                </select>
            </div>

            <button class="btn" type="submit">Lọc</button>
            <a class="btn btn-ghost" href="attendance.php">Xoá lọc</a>
        <?php endif; ?>
    </form>

    <div>
        <?php if ($code !== ''): ?>
            <a class="btn btn-ghost" href="<?= e(qs(['code' => null, 'page' => 1])) ?>">← Về bảng tổng hợp</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($code !== ''): ?>
    <?php /* ---------- Chế độ chi tiết một nhân viên ---------- */ ?>
    <?php if (!$emp): ?>
        <div class="table-wrap"><table><tbody>
            <tr><td class="empty">Không tìm thấy nhân viên có mã <strong><?= e($code) ?></strong>.</td></tr>
        </tbody></table></div>
    <?php else: ?>
        <div class="att-head">
            <div>
                <span class="code"><?= e($emp['employee_code']) ?></span>
                <strong><?= e($emp['full_name']) ?: '(chưa có tên)' ?></strong>
                <span class="muted-inline"><?= e($emp['dept_name']) ?: '—' ?> · <?= e($emp['job_name']) ?: '—' ?></span>
            </div>
            <div class="att-stats">
                <span><strong><?= (int) $summary['days_present'] ?></strong> ngày có chấm công</span>
                <span><strong><?= hm($summary['total_minutes'] ?: null) ?></strong> tổng giờ</span>
                <?php if ($summary['days_partial'] > 0): ?>
                    <span class="warn"><strong><?= (int) $summary['days_partial'] ?></strong> ngày thiếu lượt quẹt</span>
                <?php endif; ?>
            </div>
        </div>

        <div class="table-wrap table-fixed">
            <table>
                <colgroup>
                    <col style="width:16%"><col style="width:12%"><col style="width:16%">
                    <col style="width:16%"><col style="width:14%"><col style="width:14%"><col style="width:12%">
                </colgroup>
                <thead>
                    <tr>
                        <th>Ngày</th><th>Thứ</th><th>Giờ vào</th><th>Giờ ra</th>
                        <th>Thời lượng</th><th>Số lần quẹt</th><th>Ghi chú</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$daily): ?>
                    <tr><td colspan="7" class="empty">Không có dữ liệu chấm công trong tháng <?= e($month) ?>.</td></tr>
                <?php else: ?>
                    <?php
                    $dow = ['Sun' => 'CN', 'Mon' => 'T2', 'Tue' => 'T3', 'Wed' => 'T4',
                            'Thu' => 'T5', 'Fri' => 'T6', 'Sat' => 'T7'];
                    foreach ($daily as $r):
                        $ts      = strtotime($r['work_date']);
                        $isWeek  = in_array(date('D', $ts), ['Sat', 'Sun'], true);
                        $partial = (int) $r['punch_count'] === 1;
                    ?>
                    <tr data-row<?= $isWeek ? ' class="is-weekend"' : '' ?>>
                        <td><?= d($r['work_date']) ?></td>
                        <td><?= $dow[date('D', $ts)] ?></td>
                        <td class="code"><?= date('H:i:s', strtotime($r['first_in'])) ?></td>
                        <td class="code"><?= $partial ? '—' : date('H:i:s', strtotime($r['last_out'])) ?></td>
                        <td><?= hm($r['work_minutes'] !== null ? (int) $r['work_minutes'] : null) ?></td>
                        <td><?= (int) $r['punch_count'] ?></td>
                        <td><?= $partial ? '<span class="badge badge-neutral">Thiếu lượt quẹt</span>' : '' ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="pager">
            <div class="pager-info">
                Tháng <strong><?= e($month) ?></strong> ·
                <?= count($daily) ?> ngày có dữ liệu
            </div>
        </div>
    <?php endif; ?>

<?php else: ?>
    <?php /* ---------- Chế độ tổng hợp toàn bộ nhân viên ---------- */ ?>
    <div class="table-wrap table-fixed">
        <table>
            <colgroup>
                <col style="width:10%"><col style="width:22%"><col style="width:22%">
                <col style="width:11%"><col style="width:12%"><col style="width:13%"><col style="width:10%">
            </colgroup>
            <thead>
                <tr>
                    <th><?= sortLink('employee_code', 'Mã NV', $filters) ?></th>
                    <th><?= sortLink('full_name', 'Họ và tên', $filters) ?></th>
                    <th><?= sortLink('dept_name', 'Phòng ban', $filters) ?></th>
                    <th><?= sortLink('days_present', 'Số ngày', $filters) ?></th>
                    <th><?= sortLink('total_minutes', 'Tổng giờ', $filters) ?></th>
                    <th>Thiếu lượt quẹt</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="7" class="empty">Không tìm thấy nhân viên nào khớp bộ lọc.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $r): ?>
                <tr data-row>
                    <td class="code"><?= e($r['employee_code']) ?></td>
                    <td class="wrap" title="<?= e($r['full_name']) ?>"><strong><?= e($r['full_name']) ?: '(chưa có tên)' ?></strong></td>
                    <td class="wrap" title="<?= e($r['dept_name']) ?>"><?= e($r['dept_name']) ?: '—' ?></td>
                    <td>
                        <?php if ((int) $r['days_present'] === 0): ?>
                            <span class="badge badge-off">0</span>
                        <?php else: ?>
                            <?= (int) $r['days_present'] ?>
                        <?php endif; ?>
                    </td>
                    <td><?= hm($r['total_minutes'] !== null ? (int) $r['total_minutes'] : null) ?></td>
                    <td><?= (int) $r['days_partial'] ?: '—' ?></td>
                    <td><a href="<?= e(qs(['code' => $r['employee_code'], 'page' => null])) ?>">Xem công</a></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="pager">
        <div class="pager-info">
            <?php if ($total): ?>
                Tháng <strong><?= e($month) ?></strong> ·
                hiển thị <strong><?= number_format(($page - 1) * $perPage + 1) ?></strong>–<strong><?= number_format(min($page * $perPage, $total)) ?></strong>
                trên tổng <strong><?= number_format($total) ?></strong> nhân viên có đăng ký máy chấm công
            <?php else: ?>
                Không có dữ liệu
            <?php endif; ?>
        </div>

        <?php if ($pages > 1): ?>
        <div class="pager-links">
            <?php if ($page > 1): ?>
                <a href="<?= e(qs(['page' => 1])) ?>">« Đầu</a>
                <a href="<?= e(qs(['page' => $page - 1])) ?>">‹ Trước</a>
            <?php else: ?>
                <span class="is-disabled">« Đầu</span>
                <span class="is-disabled">‹ Trước</span>
            <?php endif; ?>

            <?php
            $fromP = max(1, $page - 2);
            $toP   = min($pages, $fromP + 4);
            $fromP = max(1, $toP - 4);
            for ($i = $fromP; $i <= $toP; $i++):
            ?>
                <?php if ($i === $page): ?>
                    <span class="is-current"><?= $i ?></span>
                <?php else: ?>
                    <a href="<?= e(qs(['page' => $i])) ?>"><?= $i ?></a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($page < $pages): ?>
                <a href="<?= e(qs(['page' => $page + 1])) ?>">Sau ›</a>
                <a href="<?= e(qs(['page' => $pages])) ?>">Cuối »</a>
            <?php else: ?>
                <span class="is-disabled">Sau ›</span>
                <span class="is-disabled">Cuối »</span>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
