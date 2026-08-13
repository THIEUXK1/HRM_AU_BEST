<?php
declare(strict_types=1);
/**
 * Bảng công theo ngày — bố cục theo mẫu HRM (app/attendance):
 * header 2 tầng nền đậm, dải "LỊCH THÁNG" gộp các cột ngày, ô dùng ký hiệu, chú thích cuối bảng.
 *
 * Ký hiệu suy từ dữ liệu quẹt thẻ ZKTime (xem chú thích cuối bảng). Chưa có nghỉ phép / ngày lễ /
 * phân ca nên KHÔNG kết luận "vắng không phép" hay "đi trễ" — chỉ nêu đúng những gì đo được.
 *
 * Biến cần có: state của resolveTimesheetListing().
 */

/** Ký hiệu + trạng thái của một ô. */
$cellOf = static function (?array $cell, bool $isWeekend): array {
    if ($cell === null) {
        return $isWeekend
            ? ['sym' => 'CN', 'st' => 'weekend', 'title' => 'Cuối tuần — không có dữ liệu']
            : ['sym' => '—',  'st' => 'off',     'title' => 'Không có dữ liệu chấm công'];
    }

    $in = date('H:i', strtotime($cell['first_in']));

    if ((int) $cell['punch_count'] === 1) {
        return ['sym' => '!', 'st' => 'partial', 'title' => "Chỉ 1 lượt quẹt lúc {$in} — thiếu dữ liệu để tính giờ"];
    }

    $out   = date('H:i', strtotime($cell['last_out']));
    $mins  = $cell['work_minutes'] !== null ? (int) $cell['work_minutes'] : null;
    $title = "Vào {$in} · ra {$out}" . ($mins !== null ? ' · ' . hm($mins) : '');

    return [
        'sym'   => 'X',
        'st'    => $isWeekend ? 'work-weekend' : 'work',
        'title' => $title . ($isWeekend ? ' · làm cuối tuần' : ''),
    ];
};
?>
<?php if ($error): ?>
    <div class="alert alert-error">Không đọc được dữ liệu: <?= e($error) ?></div>
<?php endif; ?>

<div class="panel-head">
    <form method="get" class="filters">
        <input type="hidden" name="scope" value="<?= $filters['vn_only'] ? 'vn' : 'all' ?>">

        <div class="field">
            <label for="month">Kỳ tính công</label>
            <input type="month" id="month" name="month" value="<?= e($month) ?>" max="<?= date('Y-m') ?>">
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
        <a class="btn btn-ghost" href="daily-grid.php">Xoá lọc</a>
    </form>
</div>

<div class="dg-toolbar">
    <div>
        <div class="dg-title">BẢNG CÔNG THEO NGÀY — <?= e($month) ?></div>
        <div class="dg-subtitle">
            <?= number_format($total) ?> NV có đăng ký máy chấm công ·
            <?= count($days) ?> ngày trong kỳ
        </div>
    </div>
    <div class="dg-legend-top">
        <span class="dg-badge dg-badge-work">CÓ CHẤM CÔNG</span>
        <span class="dg-badge dg-badge-calendar">Lịch tháng</span>
    </div>
</div>

<div class="table-wrap dg-scroll">
    <table class="dg-table">
        <thead>
            <tr class="dg-head-group">
                <th rowspan="2" class="dg-info dg-col-stt">STT</th>
                <th rowspan="2" class="dg-info dg-col-code"><?= sortLink('employee_code', 'Mã NV', $filters) ?></th>
                <th rowspan="2" class="dg-info dg-col-name"><?= sortLink('full_name', 'Họ và tên', $filters) ?></th>
                <th rowspan="2" class="dg-info dg-col-dept"><?= sortLink('dept_name', 'Phòng ban', $filters) ?></th>
                <th colspan="<?= count($days) ?>" class="dg-head-calendar">
                    LỊCH THÁNG T<?= (int) substr($month, 5, 2) ?>/<?= substr($month, 0, 4) ?>
                </th>
                <th rowspan="2" class="dg-head-summary dg-sum-1"><?= sortLink('days_present', 'Công', $filters) ?></th>
                <th rowspan="2" class="dg-head-summary dg-sum-2"><?= sortLink('total_minutes', 'Giờ', $filters) ?></th>
                <th rowspan="2" class="dg-head-summary dg-sum-3">Thiếu</th>
            </tr>
            <tr class="dg-head-sub">
                <?php foreach ($days as $dy): ?>
                    <th class="dg-day<?= $dy['is_weekend'] ? ' is-weekend' : '' ?>">
                        <span class="dg-daynum"><?= $dy['day'] ?></span>
                        <span class="dg-dow"><?= $dy['dow'] ?></span>
                    </th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="<?= count($days) + 7 ?>" class="empty">Không tìm thấy nhân viên nào khớp bộ lọc.</td></tr>
        <?php else: ?>
            <?php $stt = ($page - 1) * $perPage; ?>
            <?php foreach ($rows as $i => $r): ?>
                <?php $byDate = $grid[(int) $r['zk_userid']] ?? []; ?>
                <tr data-row class="dg-row<?= $i % 2 ? ' dg-row-alt' : '' ?>">
                    <td class="dg-info dg-col-stt"><?= ++$stt ?></td>
                    <td class="dg-info dg-col-code"><?= e($r['employee_code']) ?></td>
                    <td class="dg-info dg-col-name" title="<?= e($r['full_name']) ?>"><?= e($r['full_name']) ?: '(chưa có tên)' ?></td>
                    <td class="dg-info dg-col-dept" title="<?= e($r['dept_name']) ?>"><?= e($r['dept_name']) ?: '—' ?></td>

                    <?php foreach ($days as $dy): ?>
                        <?php $c = $cellOf($byDate[$dy['date']] ?? null, $dy['is_weekend']); ?>
                        <td class="dg-cell dg-<?= $c['st'] ?>" title="<?= e(d($dy['date']) . ' · ' . $c['title']) ?>"><?= $c['sym'] ?></td>
                    <?php endforeach; ?>

                    <td class="dg-sum dg-sum-1"><?= (int) $r['days_present'] ?: '—' ?></td>
                    <td class="dg-sum dg-sum-2"><?= $r['total_minutes'] !== null ? hoursShort((int) $r['total_minutes']) : '—' ?></td>
                    <td class="dg-sum dg-sum-3 dg-sum-warn"><?= (int) $r['days_partial'] ?: '—' ?></td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="dg-footer">
    <span><b class="dg-k dg-work">X</b> có chấm công (từ 2 lượt quẹt)</span>
    <span><b class="dg-k dg-partial">!</b> chỉ 1 lượt quẹt — không đủ để tính giờ</span>
    <span><b class="dg-k dg-weekend">CN</b> cuối tuần, không có dữ liệu</span>
    <span><b class="dg-k dg-off">—</b> không có dữ liệu chấm công</span>
    <span class="dg-note">Nguồn: máy chấm công ZKTime. Chưa có nghỉ phép / ngày lễ / phân ca nên không kết luận vắng hay đi trễ.</span>
</div>

<div class="pager">
    <div class="pager-info">
        <?php if ($total): ?>
            Kỳ <strong><?= e($month) ?></strong> ·
            hiển thị <strong><?= number_format(($page - 1) * $perPage + 1) ?></strong>–<strong><?= number_format(min($page * $perPage, $total)) ?></strong>
            trên tổng <strong><?= number_format($total) ?></strong> nhân viên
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
