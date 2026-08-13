<?php
declare(strict_types=1);
/**
 * Bảng công dạng lịch: cột đầu là nhân viên, mỗi ngày trong tháng một cột.
 * Ô hiển thị số giờ làm (làm tròn 1 chữ số); di chuột vào xem giờ vào/ra đầy đủ.
 * Biến cần có: state của AttendanceQueryService::resolveTimesheetListing().
 */
?>
<?php if ($error): ?>
    <div class="alert alert-error">Không đọc được dữ liệu: <?= e($error) ?></div>
<?php endif; ?>

<div class="panel-head">
    <form method="get" class="filters">
        <input type="hidden" name="scope" value="<?= $filters['vn_only'] ? 'vn' : 'all' ?>">

        <div class="field">
            <label for="month">Tháng</label>
            <input type="month" id="month" name="month" value="<?= e($month) ?>" max="<?= date('Y-m') ?>">
        </div>

        <div class="field">
            <label for="q">Tìm kiếm</label>
            <input type="text" id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="Mã NV hoặc họ tên...">
        </div>

        <div class="field">
            <label for="dept">Phòng ban</label>
            <select id="dept" name="dept">
                <option value="">— Tất cả —</option>
                <?php foreach ($depts as $dp): ?>
                    <option value="<?= e($dp['dept_code']) ?>" <?= $filters['dept'] === $dp['dept_code'] ? 'selected' : '' ?>>
                        <?= e($dp['dept_name'] ?: $dp['dept_code']) ?> (<?= number_format((int) $dp['total']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label for="pp">Hiển thị</label>
            <select id="pp" name="pp">
                <option value=""    <?= !$isManual ? 'selected' : '' ?>>Vừa màn hình (tự động)</option>
                <option value="25"  <?= $isManual && $ppEffective === '25'  ? 'selected' : '' ?>>25 dòng / trang</option>
                <option value="50"  <?= $isManual && $ppEffective === '50'  ? 'selected' : '' ?>>50 dòng / trang</option>
                <option value="100" <?= $isManual && $ppEffective === '100' ? 'selected' : '' ?>>100 dòng / trang</option>
                <option value="all" <?= $showAll ? 'selected' : '' ?>>Tất cả</option>
            </select>
        </div>

        <button class="btn" type="submit">Lọc</button>
        <a class="btn btn-ghost" href="timesheet.php">Xoá lọc</a>
    </form>

    <div class="ts-legend">
        <span><span class="ts-key">9.5</span> số giờ làm</span>
        <span><span class="ts-key ts-partial">!</span> thiếu lượt quẹt</span>
        <span><span class="ts-key ts-empty"></span> không có dữ liệu</span>
    </div>
</div>

<div class="table-wrap ts-wrap">
    <table class="ts-table">
        <thead>
            <tr>
                <th class="ts-name"><?= sortLink('employee_code', 'Nhân viên', $filters) ?></th>
                <?php foreach ($days as $dy): ?>
                    <th class="ts-day<?= $dy['is_weekend'] ? ' is-weekend' : '' ?>">
                        <span class="ts-daynum"><?= $dy['day'] ?></span>
                        <span class="ts-dow"><?= $dy['dow'] ?></span>
                    </th>
                <?php endforeach; ?>
                <th class="ts-total ts-total-days"><?= sortLink('days_present', 'Ngày', $filters) ?></th>
                <th class="ts-total ts-total-hours"><?= sortLink('total_minutes', 'Giờ', $filters) ?></th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="<?= count($days) + 3 ?>" class="empty">Không tìm thấy nhân viên nào khớp bộ lọc.</td></tr>
        <?php else: ?>
            <?php foreach ($rows as $r): ?>
                <?php $byDate = $grid[(int) $r['zk_userid']] ?? []; ?>
                <tr data-row>
                    <td class="ts-name" title="<?= e($r['employee_code'] . ' · ' . $r['full_name'] . ' · ' . ($r['dept_name'] ?: '—')) ?>">
                        <span class="code"><?= e($r['employee_code']) ?></span>
                        <span class="ts-fullname"><?= e($r['full_name']) ?: '(chưa có tên)' ?></span>
                    </td>

                    <?php foreach ($days as $dy): ?>
                        <?php
                        $cell    = $byDate[$dy['date']] ?? null;
                        $partial = $cell && (int) $cell['punch_count'] === 1;
                        $classes = 'ts-day';
                        if ($dy['is_weekend']) { $classes .= ' is-weekend'; }
                        if ($partial)          { $classes .= ' ts-partial'; }

                        $title = '';
                        if ($cell) {
                            $title = d($cell['work_date']) . ' · vào ' . date('H:i', strtotime($cell['first_in']));
                            $title .= $partial
                                ? ' · chỉ có 1 lượt quẹt'
                                : ' · ra ' . date('H:i', strtotime($cell['last_out']))
                                  . ' · ' . hm($cell['work_minutes'] !== null ? (int) $cell['work_minutes'] : null);
                        }
                        ?>
                        <td class="<?= $classes ?>"<?= $title ? ' title="' . e($title) . '"' : '' ?>>
                            <?= $cell ? ($partial ? '!' : hoursShort((int) $cell['work_minutes'])) : '' ?>
                        </td>
                    <?php endforeach; ?>

                    <td class="ts-total ts-total-days"><?= (int) $r['days_present'] ?: '—' ?></td>
                    <td class="ts-total ts-total-hours"><?= $r['total_minutes'] !== null ? hoursShort((int) $r['total_minutes']) : '—' ?></td>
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
