<?php
declare(strict_types=1);
/**
 * Bảng công dạng lịch: cột đầu là nhân viên, mỗi ngày trong tháng một cột.
 * Ô hiển thị SỐ GIỜ (làm tròn 1 chữ số) — khác daily-grid/panel.php vốn hiển thị ký hiệu,
 * còn phép tính thì dùng chung ShiftTimesheetService.
 *
 * Kỳ có phân ca  : ô là giờ công theo ca (đã cắt nghỉ giữa ca, chặn trần theo ca).
 * Kỳ chưa có ca  : ô là thời gian có mặt (quẹt đầu → quẹt cuối) như trước.
 *
 * Biến cần có: state của resolveShiftTimesheetListing().
 */

/** Nội dung + trạng thái một ô khi đã đối chiếu được với ca. */
$tsShift = static function (array $s) use ($shiftLegend, $normalize): array {
    $ban  = $s['ban'];
    $note = 'Ca ' . ($ban !== '' ? ($shiftLegend[$ban]['short'] ?? $ban) : '?')
          . ($s['cross_night'] ? ' (ca đêm — ra vào rạng sáng hôm sau)' : '');

    if ($s['in'] !== null) {
        $note .= ' · vào ' . date('H:i', $s['in']);
    }
    if ($s['out'] !== null) {
        $note .= ' · ra ' . date('H:i', $s['out']) . ($s['cross_night'] ? ' hôm sau' : '');
    }
    if ($s['std'] > 0) {
        $note .= ' · chuẩn ' . hm($s['std']);
    }
    if ($s['ot'] > 0) {
        $note .= ' · tăng ca ' . hm($s['ot']);
    }
    if (($s['capped'] ?? 0) > 0) {
        $note .= ' · ĐÃ CẮT ' . hm($s['capped']) . ' cho khỏi vượt trần tuần';
    }

    // Cắt hết sạch giờ thì ô sẽ trống trơn, nhìn không khác gì ngày không đi làm -> hiện '0'
    // để thấy rõ là ngày có đi làm nhưng phần giờ đó đã bị cắt.
    if (($s['capped'] ?? 0) > 0 && $s['work'] <= 0 && $s['ot'] <= 0) {
        // Chuẩn hoá: đó là ngày cho nghỉ bù -> để TRỐNG như mọi ngày không đi làm.
        // Lý do vẫn nằm trong tooltip cho ai cần tra.
        if ($normalize) {
            return ['txt' => '', 'st' => '', 'title' => $note . ' · NGHỈ BÙ cho tuần vượt trần'];
        }
        return ['txt' => '0', 'st' => 'ts-satoff', 'title' => $note];
    }

    switch ($s['status']) {
        // Không có phân ca: ô là THỜI GIAN CÓ MẶT, nên in tổng công + tăng ca chứ không tách
        // hai phần — phép tách 8h/phần dư chỉ để cắt trần tuần, không phải số liệu thật.
        case 'noshift':
            return [
                'txt'   => hoursShort((int) $s['work'] + (int) $s['ot']),
                'st'    => 'ts-noshift',
                // 'có mặt' phải cộng lại phần đã cắt: sau khi cắt, work+ot là số HIỂN THỊ, nói
                // đó là thời gian có mặt thì mâu thuẫn ngay với cặp giờ vào/ra in cùng dòng.
                'title' => 'vào ' . date('H:i', (int) $s['in']) . ' · ra ' . date('H:i', (int) $s['out'])
                         . ' · có mặt ' . hm((int) $s['work'] + (int) $s['ot'] + (int) ($s['capped'] ?? 0))
                         . ' · KHÔNG CÓ PHÂN CA, số này là thời gian có mặt (gồm cả nghỉ giữa ca)'
                         . (($s['capped'] ?? 0) > 0 ? ' · ĐÃ CẮT ' . hm((int) $s['capped']) . ' cho khỏi vượt trần tuần' : ''),
            ];

        case 'late':
            return ['txt' => hoursShort($s['work']), 'st' => 'ts-late',
                    'title' => $note . ' · ĐI TRỄ ' . hm($s['late'])];

        case 'early':
            return ['txt' => hoursShort($s['work']), 'st' => 'ts-early',
                    'title' => $note . ' · VỀ SỚM ' . hm($s['early'])];

        case 'short':
            return ['txt' => hoursShort($s['work']), 'st' => 'ts-short',
                    'title' => $note . ' · thiếu giờ so với ca'];

        case 'weekend-work':
            // Ngày nghỉ theo lịch mà đi làm -> toàn bộ là tăng ca, ô hiện chính số giờ tăng ca.
            return ['txt' => hoursShort($s['ot']), 'st' => 'ts-otday',
                    'title' => $note . ' · LÀM NGÀY NGHỈ, toàn bộ tính tăng ca'];

        case 'absent':
            return ['txt' => '×', 'st' => 'ts-absent', 'title' => $note . ' · KHÔNG CÓ LƯỢT QUẸT NÀO'];

        case 'partial':
            return ['txt' => '!', 'st' => 'ts-partial', 'title' => $note . ' · chỉ 1 lượt quẹt'];

        case 'untracked':
            return ['txt' => '·', 'st' => 'ts-untracked',
                    'title' => $note . ' · cả kỳ không quẹt máy ZKTime lần nào — không kết luận là vắng'];

        case 'off':
            return ['txt' => '', 'st' => '', 'title' => 'Ngày nghỉ theo lịch'];

        case 'unknown':
            return ['txt' => '?', 'st' => 'ts-untracked',
                    'title' => $note . ' · mã ca không có trong danh mục HRMS'];

        default:
            return ['txt' => hoursShort($s['work']), 'st' => 'ts-ok', 'title' => $note];
    }
};
?>
<?php if ($error): ?>
    <div class="alert alert-error">Không đọc được dữ liệu: <?= e($error) ?></div>
<?php endif; ?>

<div class="panel-head">
    <form method="get" class="filters">
        <input type="hidden" name="scope" value="<?= $filters['vn_only'] ? 'vn' : 'all' ?>">

        <div class="field">
            <label for="month">Tháng</label>
            <?php /* Giới hạn theo khoảng CÓ QUẸT THẺ, không theo phân ca: kỳ chưa đồng bộ ca vẫn
                      xem được thời gian có mặt, chặn ở đây thì mất luôn cả dữ liệu đang có. */ ?>
            <?= monthStepper($month, $punchRange, $monthPrev, $monthNext, 'timesheet.php') ?>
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
        <a class="btn btn-ghost" href="timesheet.php">Xoá lọc</a>

        <?php /* Nút nằm ngoài khối chú thích để bấm lại được sau khi đã ẩn. */ ?>
        <button type="button" class="btn btn-ghost dg-legend-toggle" data-legend-toggle>
            <span class="dg-when-shown">Ẩn chú thích</span>
            <span class="dg-when-hidden">Hiện chú thích</span>
        </button>
    </form>

    <div class="ts-legend">
        <?php if ($hasShift): ?>
            <span><span class="ts-key ts-ok">8</span> giờ công theo ca</span>
            <span><span class="ts-key ts-late">8</span> đi trễ</span>
            <span><span class="ts-key ts-early">8</span> về sớm</span>
            <span><span class="ts-key ts-short">7</span> thiếu giờ</span>
            <span><span class="ts-key ts-otday">4</span> làm ngày nghỉ (toàn bộ tăng ca)</span>
            <span><span class="ts-key ts-absent">×</span> có ca, không quẹt thẻ</span>
            <span><span class="ts-key ts-partial">!</span> chỉ 1 lượt quẹt</span>
            <span><span class="ts-key ts-untracked">·</span> không dùng máy ZKTime</span>
            <?php if ($normalize): ?>
                <span><span class="ts-key ts-empty"></span> ô trống ở ngày có ca = cho nghỉ bù</span>
                <span><span class="ts-key ts-weekover">&nbsp;</span> cắt hết mức vẫn vượt <?= (int) $weekLimitHours ?> h</span>
            <?php else: ?>
                <span><span class="ts-key ts-weekover">&nbsp;</span> tuần vượt <?= (int) $weekLimitHours ?> h</span>
            <?php endif; ?>
        <?php else: ?>
            <span><span class="ts-key">9.5</span> thời gian có mặt (chưa có phân ca nên không tính được công)</span>
            <span><span class="ts-key ts-partial">!</span> thiếu lượt quẹt</span>
            <span><span class="ts-key ts-empty"></span> không có dữ liệu</span>
        <?php endif; ?>
    </div>
</div>

<?php if (!$hasShift && !$error): ?>
    <div class="alert alert-info dg-alert">
        Kỳ <strong><?= e($month) ?></strong> chưa có phân ca trong HRMS nên ô hiển thị
        <strong>thời gian có mặt</strong> (quẹt đầu → quẹt cuối), đã gồm cả nghỉ giữa ca — không phải giờ công.
        <?php if ($shiftRange[1] !== null): ?>
            Kỳ mới nhất còn phân ca là <strong><?= e($shiftRange[1]) ?></strong>.
        <?php endif; ?>
        Khi HRMS đồng bộ phân ca cho kỳ này, bảng tự tính công trở lại — không cần sửa gì ở đây.
    </div>
<?php endif; ?>

<div class="table-wrap ts-wrap">
    <table class="ts-table ts-2col">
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
                    title="<?= $normalize ? 'Số ngày công, ĐÃ TRỪ ngày cho nghỉ bù' : 'Số ngày có chấm công' ?>"><?= sortLink('days_present', 'Ngày', $filters) ?></th>
                <th class="ts-total ts-total-hours" title="<?= $hasShift ? 'Giờ công tính theo ca, ĐÃ CỘNG tăng ca — cùng con số mà trần giờ tuần đo' : 'Thời gian có mặt' ?>">
                    <?= $hasShift ? 'Giờ công' : sortLink('total_minutes', 'Giờ', $filters) ?>
                </th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="<?= count($days) + 3 ?>" class="empty">Không tìm thấy nhân viên nào khớp bộ lọc.</td></tr>
        <?php else: ?>
            <?php foreach ($rows as $r): ?>
                <?php
                $byDate  = $grid[(int) $r['zk_userid']] ?? [];
                $shifted = $shifts[(string) $r['employee_code']] ?? [];
                $sum     = $r['shift_summary'] ?? null;

                // Ngày thuộc tuần vượt trần + phương án cắt — giống daily-grid, xem panel bên đó.
                $rowWeeks  = $weeks[(string) $r['employee_code']] ?? [];
                $overDates = overDates($rowWeeks, $normalize);
                $noteAttr  = e(weekNotes($rowWeeks));
                ?>
                <tr data-row>
                    <td class="ts-name" title="<?= e($r['employee_code'] . ' · ' . $r['full_name'] . ' · ' . ($r['dept_name'] ?: '—')) ?>">
                        <span class="code"><?= e($r['employee_code']) ?></span>
                        <span class="ts-fullname"><?= e($r['full_name']) ?: '(chưa có tên)' ?></span>
                    </td>

                    <?php foreach ($days as $dy): ?>
                        <?php
                        $classes = 'ts-day';
                        if ($dy['is_weekend']) { $classes .= ' is-weekend'; }

                        if (isset($shifted[$dy['date']])) {
                            $c     = $tsShift($shifted[$dy['date']]);
                            $txt   = $c['txt'];
                            $title = d($dy['date']) . ' · ' . $c['title'];
                            if ($c['st'] !== '') { $classes .= ' ' . $c['st']; }
                        } else {
                            // Không có phân ca -> giữ nguyên cách cũ: thời gian có mặt.
                            $cell    = $byDate[$dy['date']] ?? null;
                            $partial = $cell && (int) $cell['punch_count'] === 1;
                            if ($partial) { $classes .= ' ts-partial'; }

                            $txt   = $cell ? ($partial ? '!' : hoursShort((int) $cell['work_minutes'])) : '';
                            $title = '';
                            if ($cell) {
                                $title = d($cell['work_date']) . ' · vào ' . date('H:i', strtotime($cell['first_in']));
                                $title .= $partial
                                    ? ' · chỉ có 1 lượt quẹt'
                                    : ' · ra ' . date('H:i', strtotime($cell['last_out']))
                                      . ' · ' . hm($cell['work_minutes'] !== null ? (int) $cell['work_minutes'] : null);
                            }
                        }

                        if (isset($overDates[$dy['date']])) {
                            $classes .= ' ts-weekover';
                            if (date('N', strtotime($dy['date'])) === '6') { $classes .= ' ts-satoff'; }
                            $title .= ' · TUẦN VƯỢT ' . (int) $weekLimitHours . 'H';
                        }
                        ?>
                        <td class="<?= $classes ?>"<?= $title ? ' title="' . e($title) . '"' : '' ?> data-punch-cell data-code="<?= e($r['employee_code']) ?>" data-date="<?= e($dy['date']) ?>"><?= e($txt) ?></td>
                    <?php endforeach; ?>

                    <?php /* Chuẩn hoá: ngày cho nghỉ bù không còn là ngày công nên phải trừ ra. */ ?>
                    <?php $daysPresent = (int) $r['days_present'] - ($normalize && $sum !== null ? (int) $sum['days_comp_off'] : 0); ?>
                    <td class="ts-total ts-total-days"><?= $daysPresent > 0 ? $daysPresent : '—' ?></td>
                    <td class="ts-total ts-total-hours">
                        <?= $sum !== null
                                ? (hoursShort($sum['minutes_total']) ?: '—')
                                : ($r['total_minutes'] !== null ? hoursShort((int) $r['total_minutes']) : '—') ?>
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
