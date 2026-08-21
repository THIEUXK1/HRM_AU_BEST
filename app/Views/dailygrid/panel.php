<?php
declare(strict_types=1);
/**
 * Bảng công theo ngày — bố cục theo mẫu HRM (app/attendance):
 * header 2 tầng nền đậm, dải "LỊCH THÁNG" gộp các cột ngày, ô dùng ký hiệu, chú thích cuối bảng.
 *
 * Kỳ có phân ca : ô hiện mã ca, màu theo kết quả đối chiếu giờ quẹt với ca.
 * Kỳ chưa có ca : quay về hiển thị thô — chỉ biết có/không có chấm công.
 *
 * Biến cần có: state của resolveDailyGridListing().
 */

/** Ký hiệu + trạng thái của một ô khi kỳ KHÔNG có phân ca. */
$cellPlain = static function (?array $cell, bool $isWeekend): array {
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

    // Dùng '✓' chứ không phải 'X': đã có ca tên X (ca đêm), trùng ký hiệu là đọc nhầm ngay.
    return [
        'sym'   => '✓',
        'st'    => $isWeekend ? 'work-weekend' : 'work',
        'title' => $title . ($isWeekend ? ' · làm cuối tuần' : ''),
    ];
};

/**
 * Ký hiệu + trạng thái của một ô khi đã đối chiếu được với ca.
 *
 * Mỗi trạng thái phải có ký hiệu RIÊNG, không được chỉ khác màu: phần lớn nhân viên cùng một ca
 * nên nếu ô nào cũng in mã ca thì "đúng giờ" và "làm ngày nghỉ" trông y hệt nhau. Quy ước:
 * nhãn ngắn của mã ca là gốc, thêm một dấu hậu tố cho các trường hợp bất thường.
 *
 * Nhãn ngắn lấy từ $shiftLegend (service đã bảo đảm không hai ca nào trùng nhãn), còn các ký hiệu
 * KHÔNG phải mã ca đều dùng glyph không phải chữ cái để không đụng mã ca nào.
 */
$cellShift = static function (array $s, bool $isWeekend = false) use ($shiftLegend, $normalize): array {
    $ban  = $s['ban'];
    $sym  = $ban !== '' ? ($shiftLegend[$ban]['short'] ?? mb_substr($ban, 0, 2)) : '—';
    $note = 'Ca ' . ($ban ?: '?');

    if ($s['cross_night']) {
        $note .= ' (ca đêm — ra vào rạng sáng hôm sau)';
    }

    // Dùng giờ do service chốt, KHÔNG dùng thẳng $punch: với ca đêm giờ ra nằm ở dòng hôm sau.
    if ($s['in'] !== null) {
        $note .= ' · vào ' . date('H:i', $s['in']);
    }
    if ($s['out'] !== null) {
        $note .= ' · ra ' . date('H:i', $s['out'])
               . ($s['cross_night'] ? ' hôm sau' : '');
    }

    if ($s['std'] > 0) {
        $note .= ' · chuẩn ' . hm($s['std']);
    }
    if ($s['work'] > 0) {
        $note .= ' · công ' . hm($s['work']);
    }
    if ($s['ot'] > 0) {
        $note .= ' · tăng ca ' . hm($s['ot']);
    }

    if (($s['capped'] ?? 0) > 0) {
        $note .= ' · đã cắt ' . hm((int) $s['capped']) . ' cho khỏi vượt trần tuần';

        // Chuẩn hoá: ngày bị cắt sạch giờ là ngày cho nghỉ bù -> để TRỐNG như mọi ngày không đi
        // làm. Giữ mã ca ở đây sẽ mâu thuẫn với số giờ đã về 0; lý do vẫn nằm trong tooltip.
        if ($normalize && $s['work'] <= 0 && $s['ot'] <= 0) {
            return ['sym' => '', 'st' => 'off', 'title' => $note . ' · NGHỈ BÙ cho tuần vượt trần'];
        }
    }

    switch ($s['status']) {
        // Không có phân ca -> giữ ký hiệu '✓' như ô không-có-ca vẫn dùng, chỉ nói rõ ở tooltip.
        case 'noshift':
            return [
                'sym'   => '✓',
                'st'    => $isWeekend ? 'work-weekend' : 'work',
                'title' => 'Vào ' . date('H:i', (int) $s['in']) . ' · ra ' . date('H:i', (int) $s['out'])
                         . ' · có mặt ' . hm((int) $s['work'] + (int) $s['ot'] + (int) ($s['capped'] ?? 0))
                         . ' · KHÔNG CÓ PHÂN CA, số này là thời gian có mặt (gồm cả nghỉ giữa ca)'
                         . (($s['capped'] ?? 0) > 0 ? ' · đã cắt ' . hm((int) $s['capped']) . ' cho khỏi vượt trần tuần' : ''),
            ];

        case 'untracked':
            return ['sym' => '·', 'st' => 'unknown',
                    'title' => $note . ' · cả kỳ không có lượt quẹt nào trên máy ZKTime — nhiều khả năng'
                             . ' chấm công ở hệ thống khác, KHÔNG kết luận là vắng'];

        case 'late':
            return ['sym' => $sym . '*', 'st' => 'late',
                    'title' => $note . ' · ĐI TRỄ ' . hm($s['late'])
                             . ($s['early'] > 0 ? ' · về sớm ' . hm($s['early']) : '')];

        case 'early':
            return ['sym' => $sym . '\'', 'st' => 'early', 'title' => $note . ' · VỀ SỚM ' . hm($s['early'])];

        case 'short':
            return ['sym' => $sym . '-', 'st' => 'short', 'title' => $note . ' · thiếu giờ so với ca'];

        // Không dùng chữ "V" cho vắng: đã có ca tên V (ca sáng), hai thứ khác hẳn nhau mà trùng ký hiệu.
        case 'absent':
            return ['sym' => '×', 'st' => 'absent', 'title' => $note . ' · KHÔNG CÓ LƯỢT QUẸT NÀO'];

        case 'off':
            return ['sym' => $s['daytype'] === 'V3' ? 'CN' : 'T7', 'st' => 'weekend',
                    'title' => 'Ngày nghỉ theo lịch — không đi làm'];

        case 'weekend-work':
            return ['sym' => $sym . '+', 'st' => 'work-weekend', 'title' => $note . ' · LÀM NGÀY NGHỈ'];

        case 'partial':
            return ['sym' => '!', 'st' => 'partial',
                    'title' => $note . ' · chỉ 1 lượt quẹt, không đủ để tính công'];

        case 'unknown':
            return ['sym' => $sym . '?', 'st' => 'unknown',
                    'title' => $note . ' · mã ca không có trong danh mục HRMS, không tính được giờ chuẩn'];

        default:
            return ['sym' => $sym, 'st' => 'ok', 'title' => $note];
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
            <label for="month">Kỳ tính công</label>
            <?php /* Giới hạn theo khoảng CÓ QUẸT THẺ, không theo phân ca: kỳ chưa đồng bộ ca vẫn
                      xem được thời gian có mặt, chặn ở đây thì mất luôn cả dữ liệu đang có. */ ?>
            <?= monthStepper($month, $punchRange, $monthPrev, $monthNext, 'daily-grid.php') ?>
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
                    <?php /* Hiện mã phòng ban cho khớp cột "Phòng ban" của bảng; tên đầy đủ đưa vào title.
                              Phải kiểm tra rỗng: mã rỗng cũng "bằng" bộ lọc rỗng, sẽ cướp mục "Tất cả". */ ?>
                    <option value="<?= e($dp['dept_code']) ?>" title="<?= e($dp['dept_name']) ?>" <?= $filters['dept'] !== '' && $filters['dept'] === $dp['dept_code'] ? 'selected' : '' ?>>
                        <?= e($dp['dept_code'] ?: $dp['dept_name']) ?> (<?= number_format((int) $dp['total']) ?>)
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
        <?php if ($hasShift): ?>
            <span class="dg-badge dg-badge-work">TÍNH CÔNG THEO CA</span>
            <?php if ($normalize): ?>
                <span class="dg-badge dg-badge-norm" title="Đang xem theo phương án đã cắt cho khỏi vượt trần tuần">ĐÃ CHUẨN HOÁ</span>
            <?php endif; ?>
        <?php else: ?>
            <span class="dg-badge dg-badge-none">CHƯA CÓ PHÂN CA</span>
        <?php endif; ?>
        <span class="dg-badge dg-badge-calendar">Lịch tháng</span>

        <?php /* Nút nằm ngoài khối chú thích để bấm lại được sau khi đã ẩn. */ ?>
        <button type="button" class="btn btn-ghost dg-legend-toggle" data-legend-toggle>
            <span class="dg-when-shown">Ẩn chú thích</span>
            <span class="dg-when-hidden">Hiện chú thích</span>
        </button>
    </div>
</div>

<?php if (!$hasShift && !$error): ?>
    <div class="alert alert-info dg-alert">
        Kỳ <strong><?= e($month) ?></strong> chưa có phân ca trong HRMS nên không tính được công,
        đi trễ hay vắng — bảng dưới chỉ cho biết ngày nào có quẹt thẻ.
        <?php if ($shiftRange[1] !== null): ?>
            Kỳ mới nhất còn phân ca là <strong><?= e($shiftRange[1]) ?></strong>.
        <?php endif; ?>
        Khi HRMS đồng bộ phân ca cho kỳ này, bảng tự tính công trở lại — không cần sửa gì ở đây.
    </div>
<?php endif; ?>

<div class="table-wrap dg-scroll">
    <table class="dg-table">
        <thead>
            <tr class="dg-head-group">
                <th rowspan="2" class="dg-info dg-col-stt">STT</th>
                <th rowspan="2" class="dg-info dg-col-code"><?= sortLink('employee_code', 'Mã NV', $filters) ?></th>
                <th rowspan="2" class="dg-info dg-col-name"><?= sortLink('full_name', 'Họ và tên', $filters) ?></th>
                <th rowspan="2" class="dg-info dg-col-dept"><?= sortLink('dept_code', 'Phòng ban', $filters) ?></th>
                <th colspan="<?= count($days) ?>" class="dg-head-calendar">
                    LỊCH THÁNG T<?= (int) substr($month, 5, 2) ?>/<?= substr($month, 0, 4) ?>
                </th>
                <th rowspan="2" class="dg-head-summary dg-sum-1"
                    title="<?= $normalize ? 'Số ngày công, ĐÃ TRỪ ngày cho nghỉ bù' : 'Số ngày có chấm công' ?>"><?= sortLink('days_present', 'Công', $filters) ?></th>
                <th rowspan="2" class="dg-head-summary dg-sum-2" title="<?= $hasShift ? 'Giờ công tính theo ca, ĐÃ CỘNG tăng ca — cùng con số mà trần giờ tuần đo' : 'Thời gian có mặt' ?>">
                    <?= $hasShift ? 'Giờ công' : sortLink('total_minutes', 'Giờ', $filters) ?>
                </th>
                <th rowspan="2" class="dg-head-summary dg-sum-3" title="Số ngày đi trễ">Trễ</th>
                <th rowspan="2" class="dg-head-summary dg-sum-4" title="Ngày có ca nhưng không quẹt thẻ">Vắng</th>
                <th rowspan="2" class="dg-head-summary dg-sum-5" title="Ngày chỉ có 1 lượt quẹt">Thiếu</th>
                <th rowspan="2" class="dg-head-summary dg-sum-6"
                    title="<?= $normalize
                        ? 'Số tuần cắt hết mức vẫn còn vượt ' . (int) $weekLimitHours . ' h'
                        : 'Số tuần có tổng giờ (công + tăng ca) vượt ' . (int) $weekLimitHours . ' h' ?>">Tuần&nbsp;vượt</th>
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
            <tr><td colspan="<?= count($days) + 10 ?>" class="empty">Không tìm thấy nhân viên nào khớp bộ lọc.</td></tr>
        <?php else: ?>
            <?php $stt = ($page - 1) * $perPage; ?>
            <?php foreach ($rows as $i => $r): ?>
                <?php
                $byDate  = $grid[(int) $r['zk_userid']] ?? [];
                $shifted = $shifts[(string) $r['employee_code']] ?? [];
                $sum     = $r['shift_summary'] ?? null;
                $wks     = $weeks[(string) $r['employee_code']] ?? [];

                // Ngày nào thuộc tuần vượt trần -> để tô nền nhạt cả tuần, riêng thứ bảy viền đậm
                // vì đó là ngày thường được chọn cho nghỉ bù.
                $overDates = overDates($wks, $normalize);
                $noteAttr  = weekNotes($wks);
                ?>
                <tr data-row class="dg-row<?= $i % 2 ? ' dg-row-alt' : '' ?>">
                    <td class="dg-info dg-col-stt"><?= ++$stt ?></td>
                    <td class="dg-info dg-col-code"><?= e($r['employee_code']) ?></td>
                    <td class="dg-info dg-col-name" title="<?= e($r['full_name']) ?>"><?= e($r['full_name']) ?: '(chưa có tên)' ?></td>
                    <td class="dg-info dg-col-dept" title="<?= e($r['dept_code'] . ' · ' . $r['dept_name']) ?>"><?= e($r['dept_code']) ?: '—' ?></td>

                    <?php foreach ($days as $dy): ?>
                        <?php
                        $punch = $byDate[$dy['date']] ?? null;
                        $c = isset($shifted[$dy['date']])
                            ? $cellShift($shifted[$dy['date']], (bool) $dy['is_weekend'])
                            : $cellPlain($punch, $dy['is_weekend']);

                        $isOver = isset($overDates[$dy['date']]);
                        $isSat  = date('N', strtotime($dy['date'])) === '6';

                        $cls = 'dg-cell dg-' . $c['st']
                             . ($isOver ? ' dg-week-over' : '')
                             . ($isOver && $isSat ? ' dg-sat-off' : '');
                        ?>
                        <td class="<?= $cls ?>" title="<?= e(d($dy['date']) . ' · ' . $c['title']
                            . ($isOver ? ' · TUẦN VƯỢT ' . (int) $weekLimitHours . 'H' : '')
                            . ($isOver && $isSat ? ' — ứng viên cho nghỉ bù' : '')) ?>" data-punch-cell data-code="<?= e($r['employee_code']) ?>" data-date="<?= e($dy['date']) ?>"><?= e($c['sym']) ?></td>
                    <?php endforeach; ?>

                    <?php /* Chuẩn hoá: ngày cho nghỉ bù không còn là ngày công nên phải trừ ra. */ ?>
                    <?php $daysPresent = (int) $r['days_present'] - ($normalize && $sum !== null ? (int) $sum['days_comp_off'] : 0); ?>
                    <td class="dg-sum dg-sum-1"><?= $daysPresent > 0 ? $daysPresent : '—' ?></td>
                    <td class="dg-sum dg-sum-2">
                        <?= $sum !== null
                                ? (hoursShort($sum['minutes_total']) ?: '—')
                                : ($r['total_minutes'] !== null ? hoursShort((int) $r['total_minutes']) : '—') ?>
                    </td>
                    <td class="dg-sum dg-sum-3 dg-sum-warn"><?= $sum !== null ? ($sum['days_late'] ?: '—') : '—' ?></td>
                    <td class="dg-sum dg-sum-4 dg-sum-bad"><?= $sum !== null ? ($sum['days_absent'] ?: '—') : '—' ?></td>
                    <td class="dg-sum dg-sum-5 dg-sum-warn"><?= (int) $r['days_partial'] ?: '—' ?></td>
                    <?php /* Chuẩn hoá: cột "tuần vượt" chỉ đếm tuần CẮT HẾT MỨC VẪN CÒN VƯỢT. */ ?>
                    <?php $weeksOver = $sum !== null ? (int) ($normalize ? $sum['weeks_unresolved'] : $sum['weeks_over']) : 0; ?>
                    <td class="dg-sum dg-sum-6<?= $weeksOver ? ' dg-sum-bad' : '' ?>" title="<?= e($noteAttr) ?>">
                        <?= $weeksOver ?: '—' ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="dg-footer">
    <?php if ($hasShift): ?>
        <span class="dg-legend-title">Ca có trong bảng:</span>
        <?php foreach ($shiftLegend as $banId => $lg): ?>
            <span>
                <b class="dg-k dg-ok"><?= e($lg['short']) ?></b>
                <?= e($banId) ?><?= $lg['hours'] !== '' ? ' · ' . e($lg['hours']) : '' ?><?= $lg['night'] ? ' · ca đêm' : '' ?>
            </span>
        <?php endforeach; ?>

        <span class="dg-legend-break"></span>

        <span class="dg-legend-title">Dấu sau mã ca:</span>
        <span><b class="dg-k dg-late">*</b> đi trễ</span>
        <span><b class="dg-k dg-early">'</b> về sớm</span>
        <span><b class="dg-k dg-short">-</b> thiếu giờ</span>
        <span><b class="dg-k dg-work-weekend">+</b> làm ngày nghỉ</span>
        <span><b class="dg-k dg-unknown">?</b> ca không có trong danh mục</span>

        <span class="dg-legend-break"></span>

        <span class="dg-legend-title">Ô không phải mã ca:</span>
        <span><b class="dg-k dg-absent">×</b> có ca nhưng không quẹt thẻ</span>
        <span><b class="dg-k dg-weekend">CN</b> nghỉ theo lịch</span>
        <span><b class="dg-k dg-partial">!</b> chỉ 1 lượt quẹt</span>
        <span><b class="dg-k dg-unknown">·</b> không dùng máy ZKTime</span>
        <span><b class="dg-k dg-work">✓</b> có chấm công nhưng không có ca</span>
        <span><b class="dg-k dg-off">—</b> không có ca, không chấm công</span>

        <span class="dg-legend-break"></span>

        <span class="dg-legend-title">Trần giờ tuần:</span>
        <?php if ($normalize): ?>
            <span><b class="dg-k dg-off">&nbsp;</b> ô trống ở ngày có ca = cho nghỉ bù để tuần về dưới trần</span>
            <span><b class="dg-k dg-week-over">&nbsp;</b> tuần cắt hết mức vẫn còn vượt <?= (int) $weekLimitHours ?> h — cần xử lý tay</span>
            <span class="dg-note">
                Đang xem theo phương án đã cắt: nghỉ thứ bảy trước, thiếu bao nhiêu thì cắt tiếp
                tăng ca T2–T6. Tắt công tắc <b>Chuẩn hoá</b> để xem lại giờ trước khi cắt.
            </span>
        <?php else: ?>
            <span><b class="dg-k dg-week-over">&nbsp;</b> tuần vượt <?= (int) $weekLimitHours ?> h (công + tăng ca)</span>
            <span><b class="dg-k dg-sat-off">T7</b> thứ bảy của tuần vượt — ứng viên cho nghỉ bù</span>
            <span class="dg-note">
                Rê chuột lên cột <b>Tuần vượt</b> để xem từng tuần vượt bao nhiêu và phương án cắt:
                nghỉ thứ bảy trước, thiếu bao nhiêu thì cắt tiếp tăng ca T2–T6.
            </span>
        <?php endif; ?>

        <span class="dg-note">
            Giờ công là phần giao giữa thời gian có mặt và các chặng bắt buộc của ca (đã trừ nghỉ giữa ca).
            Chưa đối chiếu nghỉ phép, ngày lễ và đơn tăng ca. Di chuột lên ô để xem chi tiết.
        </span>
    <?php else: ?>
        <span><b class="dg-k dg-work">✓</b> có chấm công (từ 2 lượt quẹt)</span>
        <span><b class="dg-k dg-partial">!</b> chỉ 1 lượt quẹt — không đủ để tính giờ</span>
        <span><b class="dg-k dg-weekend">CN</b> cuối tuần, không có dữ liệu</span>
        <span><b class="dg-k dg-off">—</b> không có dữ liệu chấm công</span>
        <span class="dg-note">Nguồn: máy chấm công ZKTime. Kỳ này chưa có phân ca nên không kết luận vắng hay đi trễ.</span>
    <?php endif; ?>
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
