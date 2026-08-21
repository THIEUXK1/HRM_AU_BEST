<?php
declare(strict_types=1);
/**
 * Giờ bị cắt — nơi chứa phần mà bảng công đã lấy đi để tuần không vượt trần.
 *
 * Cùng dạng lịch với timesheet/panel.php: mỗi người một dòng, mỗi ngày một cột. Khác ở chỗ ô KHÔNG
 * phải giờ công mà là SỐ GIỜ BỊ CẮT của ngày đó — ngày nào không bị cắt thì để trống, nhờ vậy
 * liếc một cái là thấy phần cắt dồn vào đâu (gần như luôn là thứ bảy).
 *
 * Kế hoạch cắt được tính ở cả hai chế độ công tắc: tắt thì đây là phần SẼ cắt, bật là ĐÃ cắt.
 * Phân trang vẫn theo NHÂN VIÊN (dùng chung truy vấn với bảng công) — phần cắt chỉ tính được
 * sau khi đối chiếu ca, không lọc được bằng SQL.
 *
 * Biến cần có: state của resolveShiftTimesheetListing().
 */
?>
<?php if ($error): ?>
    <div class="alert alert-error">Không đọc được dữ liệu: <?= e($error) ?></div>
<?php endif; ?>

<div class="panel-head">
    <form method="get" class="filters">
        <input type="hidden" name="scope" value="<?= $filters['vn_only'] ? 'vn' : 'all' ?>">

        <div class="field">
            <label for="month">Kỳ tính công</label>
            <?= monthStepper($month, $punchRange, $monthPrev, $monthNext, 'cut-hours.php') ?>
        </div>

        <div class="field">
            <label for="q">Tìm nhân viên</label>
            <input type="text" id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="Tên hoặc mã NV...">
        </div>

        <div class="field">
            <label for="dept">Phòng ban</label>
            <select id="dept" name="dept">
                <option value="">— Tất cả —</option>
                <?php foreach ($depts as $dp): ?>
                    <?php /* Phải kiểm tra rỗng: mã rỗng cũng "bằng" bộ lọc rỗng, sẽ cướp mục "Tất cả". */ ?>
                    <option value="<?= e($dp['dept_code']) ?>" <?= $filters['dept'] !== '' && $filters['dept'] === $dp['dept_code'] ? 'selected' : '' ?>>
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
        <a class="btn btn-ghost" href="cut-hours.php">Xoá lọc</a>

        <?php /* Nút nằm ngoài khối chú thích để bấm lại được sau khi đã ẩn. */ ?>
        <button type="button" class="btn btn-ghost dg-legend-toggle" data-legend-toggle>
            <span class="dg-when-shown">Ẩn chú thích</span>
            <span class="dg-when-hidden">Hiện chú thích</span>
        </button>
    </form>

    <div class="ts-legend">
        <span><span class="ts-key ts-cut">2</span> số giờ bị cắt trong ngày</span>
        <span><span class="ts-key ts-cut-off">8</span> cắt trọn ngày — cho nghỉ bù</span>
        <span><span class="ts-key ts-weekover">&nbsp;</span> tuần vượt <?= (int) $weekLimitHours ?> h</span>
        <span class="dg-note">
            <?php if ($normalize): ?>
                Đang bật chuẩn hoá — đây là phần <strong>ĐÃ bị cắt</strong> khỏi bảng công.
            <?php else: ?>
                Đang tắt chuẩn hoá — bảng công hiện giờ thực tế, đây là phần <strong>SẼ bị cắt</strong> nếu bật.
            <?php endif; ?>
            Thứ tự cắt: gọt tăng ca, chia đều theo tỉ lệ tăng ca của từng ngày trong tuần;
            hết đường mới cho nghỉ trọn thứ bảy.
        </span>
    </div>
</div>

<?php if (!$hasShift && !$error): ?>
    <div class="alert alert-info dg-alert">
        Kỳ <strong><?= e($month) ?></strong> chưa có phân ca trong HRMS nên không tính được giờ tuần,
        do đó cũng không có gì bị cắt.
    </div>
<?php endif; ?>

<div class="table-wrap ts-wrap">
    <table class="ts-table ts-3col">
        <thead>
            <tr>
                <th class="ts-name"><?= sortLink('employee_code', 'Nhân viên', $filters) ?></th>
                <?php foreach ($days as $dy): ?>
                    <th class="ts-day<?= $dy['is_weekend'] ? ' is-weekend' : '' ?>">
                        <span class="ts-daynum"><?= $dy['day'] ?></span>
                        <span class="ts-dow"><?= $dy['dow'] ?></span>
                    </th>
                <?php endforeach; ?>
                <th class="ts-total ts-total-days"
                    title="Số tuần có tổng giờ (công + tăng ca) vượt <?= (int) $weekLimitHours ?> h">Tuần vượt</th>
                <th class="ts-total ts-total-hours"
                    title="Tổng giờ bị cắt trong kỳ này"><?= $normalize ? 'Đã cắt' : 'Sẽ cắt' ?></th>
                <th class="ts-total ts-total-weeks" title="Số ngày bị cắt trọn giờ — ngày cho nghỉ bù">Nghỉ bù</th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="<?= count($days) + 4 ?>" class="empty">Không tìm thấy nhân viên nào khớp bộ lọc.</td></tr>
        <?php else: ?>
            <?php foreach ($rows as $r): ?>
                <?php
                $sum  = $r['shift_summary'] ?? null;
                $wks  = $weeks[(string) $r['employee_code']] ?? [];
                $cuts = $cutDays[(string) $r['employee_code']] ?? [];

                // Cột "tuần vượt" ở đây luôn đếm theo số ĐO TRƯỚC KHI CẮT: trang này nói về phần
                // bị lấy đi, nên phải giữ nguyên lý do đã lấy.
                $over     = overDates($wks);
                $noteAttr = e(weekNotes($wks));
                ?>
                <tr data-row>
                    <td class="ts-name" title="<?= e($r['employee_code'] . ' · ' . $r['full_name'] . ' · ' . ($r['dept_name'] ?: '—')) ?>">
                        <span class="code"><?= e($r['employee_code']) ?></span>
                        <span class="ts-fullname"><?= e($r['full_name']) ?: '(chưa có tên)' ?></span>
                    </td>

                    <?php foreach ($days as $dy): ?>
                        <?php
                        $cut    = $cuts[$dy['date']] ?? null;
                        $isOver = isset($over[$dy['date']]);

                        $classes = 'ts-day'
                                 . ($dy['is_weekend'] ? ' is-weekend' : '')
                                 . ($cut !== null ? ($cut['off'] ? ' ts-cut-off' : ' ts-cut') : '')
                                 . ($isOver ? ' ts-weekover' : '');

                        $title = $cut !== null
                            ? d($dy['date']) . ' · cắt ' . hm((int) $cut['minutes'])
                              . ($cut['off'] ? ' — cắt trọn ngày, cho nghỉ bù' : ' tăng ca')
                            : '';
                        ?>
                        <td class="<?= $classes ?>"<?= $title !== '' ? ' title="' . e($title) . '"' : '' ?>><?= $cut !== null ? e(hoursShort((int) $cut['minutes'])) : '' ?></td>
                    <?php endforeach; ?>

                    <td class="ts-total ts-total-days<?= $sum !== null && $sum['weeks_over'] ? ' is-bad' : '' ?>" title="<?= $noteAttr ?>">
                        <?= $sum !== null ? ((int) $sum['weeks_over'] ?: '—') : '—' ?>
                    </td>
                    <td class="ts-total ts-total-hours" title="<?= $noteAttr ?>">
                        <?= $sum !== null && (int) $sum['minutes_cut'] > 0 ? e(hoursShort((int) $sum['minutes_cut'])) : '—' ?>
                    </td>
                    <td class="ts-total ts-total-weeks">
                        <?= $sum !== null ? ((int) $sum['days_comp_off'] ?: '—') : '—' ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="pager">
    <div class="pager-info">
        <?php if ($total): ?>
            Kỳ <strong><?= e($month) ?></strong> ·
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
