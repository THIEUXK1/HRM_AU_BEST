<?php
declare(strict_types=1);

/**
 * Service: bảng công dạng lịch (nhân viên × ngày), có tính công theo ca.
 * Dùng chung cho daily-grid.php (ô ký hiệu) và timesheet.php (ô số giờ) cùng hai endpoint
 * JSON của chúng — hai trang khác nhau ở cách trình bày, phép tính thì y hệt. Không in HTML.
 *
 * Ghép hai nguồn:
 *   - Giờ quẹt thẻ thực tế  <- zk_attendance_daily (HRM_AU2, đã đồng bộ từ ZKTime)
 *   - Ca được phân của ngày <- KQ_CALENDAR_<năm>   (HRMS, chỉ đọc)
 *
 * Không có ca thì trang vẫn chạy như cũ (chỉ hiện có/không có chấm công) — HRMS ngừng ghi
 * phân ca từ 2026-01-01 nên đây là trạng thái bình thường của các kỳ gần đây, không phải lỗi.
 */

/**
 * Trải các chặng của một ca thành mốc thời gian tuyệt đối cho ngày công $date.
 *
 * Các chặng nối tiếp nhau theo thứ tự A → B → C, nên chặng sau không thể bắt đầu trước khi
 * chặng trước kết thúc. Không có ràng buộc này thì chặng ngoài ca 03:00–07:00 của ca đêm X
 * (19:00 → 03:00) sẽ bị neo vào sáng CÙNG ngày thay vì rạng sáng hôm sau, kéo khung ca lùi
 * 16 tiếng và làm hỏng toàn bộ phép đối chiếu.
 *
 * @return list<array{start:int,end:int,required:bool,minutes:int}>
 */
function shiftSchedule(string $date, array $segments): array
{
    $schedule = [];
    $prevEnd  = null;

    foreach ($segments as $seg) {
        $start = (int) strtotime($date . ' ' . $seg['from']);
        $end   = (int) strtotime($date . ' ' . $seg['to']);

        if ($end <= $start) {
            $end = (int) strtotime('+1 day', $end);
        }

        if ($prevEnd !== null && $start < $prevEnd) {
            $start = (int) strtotime('+1 day', $start);
            $end   = (int) strtotime('+1 day', $end);
        }

        $schedule[] = [
            'start'    => $start,
            'end'      => $end,
            'required' => (bool) $seg['required'],
            'minutes'  => (int) $seg['minutes'],
        ];
        $prevEnd = $end;
    }

    return $schedule;
}

/** Ca có phần bắt buộc vắt qua nửa đêm (ca X, X1–X4, CTX…). */
function shiftCrossesMidnight(array $def): bool
{
    foreach ($def['segments'] as $seg) {
        if (!$seg['required']) {
            continue;
        }
        if (strtotime('2000-01-01 ' . $seg['to']) <= strtotime('2000-01-01 ' . $seg['from'])) {
            return true;
        }
    }
    return false;
}

/** Biên cho phép quẹt sớm trước giờ vào / muộn sau giờ ra, tính bằng giây. */
const SHIFT_PUNCH_GRACE = 4 * 3600;

/**
 * Cặp giờ vào/ra thực tế của một ngày công.
 *
 * Ca ngày: lấy thẳng lượt đầu và lượt cuối trong ngày.
 *
 * Ca đêm: một ngày công bắt đầu tối hôm nay và kết thúc rạng sáng hôm sau, trong khi
 * zk_attendance_daily gom lượt quẹt theo ngày dương lịch. Nên:
 *   - giờ VÀO  = lượt quẹt MUỘN NHẤT của hôm nay (lượt sớm trong ngày là giờ ra của ca đêm hôm trước)
 *   - giờ RA   = lượt quẹt SỚM NHẤT của hôm sau
 * Chỉ nhận nếu mốc đó rơi trong khung ca cộng biên SHIFT_PUNCH_GRACE — nếu không, người này
 * không thực sự làm ca đó và ghép bừa sẽ ra số giờ vô lý.
 *
 * $windowStart/$windowEnd là khung của TOÀN BỘ ca kể cả chặng ngoài ca — xem computeShiftCell.
 *
 * @return array{in:int,out:?int,count:int}|null
 */
function resolveShiftPunch(bool $crossNight, int $windowStart, int $windowEnd, ?array $punch, ?array $punchNext): ?array
{
    if (!$crossNight) {
        if ($punch === null) {
            return null;
        }
        return [
            'in'    => (int) strtotime((string) $punch['first_in']),
            'out'   => (int) strtotime((string) $punch['last_out']),
            'count' => (int) $punch['punch_count'],
        ];
    }

    $in  = $punch     !== null ? (int) strtotime((string) $punch['last_out'])     : null;
    $out = $punchNext !== null ? (int) strtotime((string) $punchNext['first_in']) : null;

    if ($in !== null && ($in < $windowStart - SHIFT_PUNCH_GRACE || $in > $windowEnd)) {
        $in = null;
    }
    if ($out !== null && ($out < $windowStart || $out > $windowEnd + SHIFT_PUNCH_GRACE)) {
        $out = null;
    }

    if ($in === null && $out === null) {
        return null;
    }

    // Thiếu một đầu -> coi như chỉ có 1 lượt quẹt, không đủ để tính công.
    if ($in === null || $out === null) {
        $only = $in ?? $out;
        return ['in' => $only, 'out' => $only, 'count' => 1];
    }

    return ['in' => $in, 'out' => $out, 'count' => 2];
}

/**
 * Đối chiếu giờ quẹt thẻ của một ngày với ca được phân.
 *
 * Giờ công chỉ tính phần GIAO giữa khoảng có mặt và từng chặng bắt buộc của ca — không lấy
 * hiệu giờ vào/ra, vì như thế sẽ tính cả nghỉ trưa (ca H nghỉ 12:00–13:00) vào công.
 * Phần giao với chặng không bắt buộc (thường là chặng C) tính là tăng ca.
 *
 * @param array|null $shift   ['ban','daytype'] từ KQ_CALENDAR, null nếu ngày đó không có ca
 * @param array|null $def     định nghĩa ca từ listShiftCatalog(), null nếu mã ca không có trong danh mục
 * @param array|null $punch   dòng zk_attendance_daily của ngày đó, null nếu không quẹt thẻ
 * @param bool       $tracked người này có lượt quẹt nào trong kỳ không — xem ghi chú ở 'untracked'
 * @param array|null $punchNext dòng của NGÀY HÔM SAU, cần cho ca đêm (xem resolveShiftPunch)
 */
function computeShiftCell(
    ?array $shift,
    ?array $def,
    ?array $punch,
    string $date,
    bool $tracked = true,
    ?array $punchNext = null
): array {
    $cell = [
        'ban'         => $shift['ban'] ?? '',
        'daytype'     => $shift['daytype'] ?? '',
        'status'      => 'none',
        'std'         => 0,
        'work'        => 0,
        'late'        => 0,
        'early'       => 0,
        'ot'          => 0,
        'night'       => $def['night'] ?? false,
        'cross_night' => false,
        // Số phút đã bị cắt bớt để tuần không vượt trần (xem capWeeklyHours).
        'capped'      => 0,
        // Giờ vào/ra của ĐÚNG ngày công này — với ca đêm, giờ ra thuộc ngày dương lịch hôm sau.
        'in'          => null,
        'out'         => null,
    ];

    if ($shift === null) {
        return $cell;
    }

    // Có phân ca nhưng cả kỳ không quẹt lần nào -> gần như chắc chắn người này chấm công ở hệ
    // thống khác (chuyên gia, khối văn phòng dùng máy riêng), KHÔNG phải nghỉ việc không phép.
    // Kết luận "vắng" ở đây sẽ sai và rất dễ gây hiểu lầm khi đối chiếu lương.
    if (!$tracked) {
        $cell['status'] = 'untracked';
        return $cell;
    }

    $isWorkday = $shift['daytype'] === SHIFT_WORKDAY;

    // Mã ca có trong lịch nhưng thiếu định nghĩa giờ (vd. '8Ha') -> không dám tính, chỉ nêu tên ca.
    if ($def === null || !$def['segments']) {
        $cell['status'] = $punch === null ? ($isWorkday ? 'absent' : 'off') : 'unknown';
        return $cell;
    }

    $cell['std'] = $isWorkday ? (int) $def['minutes'] : 0;

    // Khung ca của ngày này — cần trước cả khi đọc giờ quẹt, vì ca đêm phải biết khung mới
    // quyết định được lượt quẹt nào thuộc về ca nào.
    //
    // Khung NHẬN lượt quẹt phải tính cả chặng không bắt buộc: ca X chuẩn hết lúc 03:00 nhưng
    // còn chặng ngoài ca tới 07:00, người làm hết chặng đó ra lúc ~07:00 — lấy biên theo chặng
    // bắt buộc sẽ loại nhầm chính giờ ra thật.
    $crossNight  = shiftCrossesMidnight($def);
    $schedule    = shiftSchedule($date, $def['segments']);
    $windowStart = $schedule[0]['start'];
    $windowEnd   = $schedule[count($schedule) - 1]['end'];

    $cell['cross_night'] = $crossNight;

    $pair = resolveShiftPunch(
        $crossNight,
        (int) $windowStart,
        (int) $windowEnd,
        $punch,
        $punchNext
    );

    if ($pair === null) {
        $cell['status'] = $isWorkday ? 'absent' : 'off';
        return $cell;
    }

    $cell['in']  = $pair['in'];
    $cell['out'] = $pair['count'] > 1 ? $pair['out'] : null;

    if ($pair['count'] === 1) {
        $cell['status'] = 'partial';
        return $cell;
    }

    $firstIn = $pair['in'];
    $lastOut = $pair['out'];

    // Ngày nghỉ theo lịch (thứ bảy / chủ nhật) mà vẫn có mặt -> toàn bộ tính tăng ca,
    // không xét trễ / sớm vì hôm đó không có giờ chuẩn nào để so.
    //
    // Vẫn cắt theo từng chặng của ca chứ không lấy trọn khoảng vào–ra: nghỉ giữa ca ngày nghỉ
    // cũng là nghỉ. Lấy trọn khoảng sẽ thổi phồng tăng ca thêm ~1 tiếng mỗi ngày cuối tuần,
    // đủ để đẩy nhầm một tuần qua trần giờ.
    if (!$isWorkday) {
        $cell['status'] = 'weekend-work';

        foreach ($schedule as $seg) {
            $overlap = min($lastOut, $seg['end']) - max($firstIn, $seg['start']);
            if ($overlap > 0) {
                $cell['ot'] += min(intdiv($overlap, 60), $seg['minutes']);
            }
        }

        return $cell;
    }

    $reqStart = null;
    $reqEnd   = null;

    foreach ($schedule as $seg) {
        $overlap = min($lastOut, $seg['end']) - max($firstIn, $seg['start']);
        $minutes = $overlap > 0 ? intdiv($overlap, 60) : 0;

        if ($seg['required']) {
            // Chặng dài hơn WORKTIME khai báo thì lấy theo WORKTIME — đó mới là giờ được tính.
            $cell['work'] += min($minutes, $seg['minutes']);
            $reqStart = $reqStart === null ? $seg['start'] : min($reqStart, $seg['start']);
            $reqEnd   = $reqEnd   === null ? $seg['end']   : max($reqEnd,   $seg['end']);
        } else {
            $cell['ot'] += $minutes;
        }
    }

    if ($reqStart !== null) {
        $cell['late']  = max(0, intdiv($firstIn - $reqStart, 60));
        $cell['early'] = max(0, intdiv($reqEnd - $lastOut, 60));
    }

    if ($cell['late'] > 0) {
        $cell['status'] = 'late';
    } elseif ($cell['early'] > 0) {
        $cell['status'] = 'early';
    } elseif ($cell['work'] < $cell['std']) {
        $cell['status'] = 'short';
    } else {
        $cell['status'] = 'ok';
    }

    return $cell;
}

/**
 * Nhãn ngắn của từng mã ca để in vừa ô lịch, đảm bảo KHÔNG hai ca nào trùng nhãn.
 * Bắt đầu bằng 2 ký tự, ca nào bị đụng thì nới dần — 'CTV' và 'CTX' cùng rút thành 'CT'
 * sẽ không phân biệt được trên bảng.
 *
 * @param list<string> $banIds
 * @return array<string,string>
 */
function shiftShortLabels(array $banIds): array
{
    // Giữ chỗ cho các ký hiệu không phải mã ca: nếu HRMS khai một ca tên 'CN' thì nhãn phải
    // tự nới thành 'CN…' chứ không được đụng ô "nghỉ chủ nhật".
    $labels = ['' => 'CN', ' ' => 'T7'];

    foreach ($banIds as $ban) {
        $len   = 2;
        $short = mb_substr($ban, 0, $len);

        while (in_array($short, $labels, true) && $len < mb_strlen($ban)) {
            $short = mb_substr($ban, 0, ++$len);
        }

        $labels[$ban] = $short;
    }

    unset($labels[''], $labels[' ']);
    return $labels;
}

/**
 * Khung giờ hiển thị của một ca: từ đầu chặng bắt buộc đầu tiên tới cuối chặng bắt buộc cuối.
 * Chỉ để chú thích cho người đọc, không dùng vào phép tính.
 */
function shiftHoursLabel(array $def): string
{
    $required = array_values(array_filter($def['segments'], static fn($s) => $s['required']));
    if (!$required) {
        return '';
    }
    return $required[0]['from'] . '–' . $required[count($required) - 1]['to'];
}

/**
 * Gom giờ làm theo TUẦN (thứ hai → chủ nhật) và soi tuần nào vượt trần.
 *
 * Giờ tuần = giờ công + tăng ca, vì trần theo luật tính trên tổng thời gian làm việc thực tế.
 * Tuần được gom theo tuần ISO nên tuần vắt qua hai tháng vẫn cộng đủ — muốn vậy thì $cells
 * phải chứa cả các ngày sát ngoài kỳ (xem resolveDailyGridListing).
 *
 * Với tuần vượt trần, tính luôn phải cắt bao nhiêu giờ tăng ca mới về dưới trần, và bỏ thứ bảy
 * thì gánh được bao nhiêu phần trong số đó — nghỉ thứ bảy là cách bố trí thường dùng nhất nhưng
 * nhiều tuần vượt ngay từ thứ hai đến thứ sáu nên không phải lúc nào cũng đủ.
 *
 * @return array{over:int, cut:int, weeks:array<string,array{from:string,to:string,total:int,sat:int,sat_dates:list<string>,over:bool,cut:int,cut_after_sat:int}>}
 */
function summarizeWeeks(array $cells, int $limitMinutes): array
{
    $weeks = [];

    foreach ($cells as $date => $c) {
        $total = $c['work'] + $c['ot'];
        if ($total <= 0) {
            continue;
        }

        $ts  = strtotime($date);
        $key = date('o-W', $ts);

        if (!isset($weeks[$key])) {
            $monday = date('Y-m-d', strtotime('monday this week', $ts));
            $weeks[$key] = [
                'from'      => $monday,
                'to'        => date('Y-m-d', strtotime($monday . ' +6 days')),
                'total'     => 0,
                'sat'           => 0,
                'sat_dates'     => [],
                'over'          => false,
                'cut'           => 0,
                'cut_after_sat' => 0,
            ];
        }

        $weeks[$key]['total'] += $total;

        if (date('N', $ts) === '6') {
            $weeks[$key]['sat']        += $total;
            $weeks[$key]['sat_dates'][] = $date;
        }
    }

    $over = 0;
    $cut  = 0;

    foreach ($weeks as $key => $w) {
        if ($w['total'] <= $limitMinutes) {
            continue;
        }

        $weeks[$key]['over'] = true;
        $over++;

        // Số phút tăng ca phải cắt để tuần về đúng trần.
        $weeks[$key]['cut'] = $w['total'] - $limitMinutes;
        $cut += $weeks[$key]['cut'];

        // Phần còn phải cắt trong T2–T6 sau khi đã cho nghỉ trọn thứ bảy.
        $weeks[$key]['cut_after_sat'] = max(0, $w['total'] - $w['sat'] - $limitMinutes);
    }

    ksort($weeks);
    return ['over' => $over, 'cut' => $cut, 'weeks' => $weeks];
}

/**
 * Cắt bớt giờ HIỂN THỊ để mỗi tuần của một người không vượt trần.
 *
 * KHÔNG để lại ngày đi làm dở dang: không ngày nào được cắt xuống dưới $minDayMinutes. Nửa ngày
 * công lẻ 6h vừa không giống cách bố trí thật, vừa khó đối chiếu khi tính lương. Thứ tự:
 *
 *   1. Gọt TĂNG CA các ngày trong tuần, mỗi ngày chỉ tới mức còn là ngày công đủ dài.
 *   2. Chưa đủ thì mượn TĂNG CA của ngày khác trong kỳ để bù, cũng theo mức trên.
 *   3. Hết đường gọt thì mới cho nghỉ TRỌN thứ bảy — bỏ cả ngày là mất nhiều hơn phần vượt
 *      nên để sau cùng.
 *
 * Trong mỗi ngày chỉ cắt TĂNG CA (trừ bước 3 bỏ trọn ngày), không đụng giờ công chuẩn.
 *
 * KHÔNG cắt giờ công chuẩn của T2–T6. Cắt vào đó là sửa lại chuyện người ta có mặt hay không,
 * khác hẳn với việc không tính công cho phần vượt trần.
 *
 * Tuần nào cắt hết thứ bảy và tăng ca mà vẫn vượt thì để nguyên phần còn lại — cột "tuần vượt"
 * vẫn đánh dấu, để trường hợp cần người xử lý tay không bị giấu đi.
 *
 * Số phút đã cắt ghi vào $cell['capped'] để view giải thích được con số đang hiện.
 *
 * $cells nhận THAM CHIẾU và bị sửa tại chỗ. Trả [khoá tuần => ['left','week_cut','month_cut',
 * 'sat_cut','sat_full']] để tầng trên vừa biết tuần nào còn vượt, vừa mô tả lại đúng việc đã
 * làm thay vì đoán theo công thức.
 */
function capWeeklyHours(array &$cells, int $limitMinutes, int $minDayMinutes = 480): array
{
    $left = [];
    if ($limitMinutes <= 0) {
        return $left;
    }

    $weeks = [];
    foreach (array_keys($cells) as $date) {
        $weeks[date('o-W', strtotime((string) $date))][] = (string) $date;
    }

    // Ngày muộn nhất trước: phần vượt trần là phần làm thêm ở cuối tuần, không phải giờ thứ hai.
    ksort($weeks);

    foreach ($weeks as $key => $dates) {
        $total = 0;
        foreach ($dates as $d) {
            $total += (int) $cells[$d]['work'] + (int) $cells[$d]['ot'];
        }

        $excess = $total - $limitMinutes;
        if ($excess <= 0) {
            continue;
        }

        $inWeek  = array_flip($dates);
        $ordered = $dates;
        rsort($ordered);

        // Lượt 1: gọt tăng ca các ngày TRONG TUẦN, mỗi ngày chỉ tới mức còn là ngày công đủ dài.
        $weekCut = 0;
        foreach ($ordered as $d) {
            if ($excess <= 0) {
                break;
            }
            $want = min($excess, allowedCut($cells[$d], $minDayMinutes));
            $cut  = capCellMinutes($cells[$d], $want, false);
            $weekCut += $cut;
            $excess  -= $cut;
        }

        // Lượt 2: chưa đủ thì mượn TĂNG CA CỦA NGÀY KHÁC TRONG KỲ để bù. Ưu tiên ngày cắt được
        // nhiều nhất để đụng tới ít ngày nhất.
        $monthCut = 0;
        if ($excess > 0) {
            $outside = array_values(array_filter(
                array_keys($cells),
                static fn($d) => !isset($inWeek[(string) $d])
            ));
            usort(
                $outside,
                static fn($a, $b) => allowedCut($cells[$b], $minDayMinutes) <=> allowedCut($cells[$a], $minDayMinutes)
            );

            foreach ($outside as $d) {
                if ($excess <= 0) {
                    break;
                }
                $want = min($excess, allowedCut($cells[$d], $minDayMinutes));
                $cut  = capCellMinutes($cells[$d], $want, false);
                $monthCut += $cut;
                $excess   -= $cut;
            }
        }

        // Lượt 3: hết đường gọt tăng ca -> cho nghỉ TRỌN thứ bảy. Chỉ tới bước này mới bỏ cả ngày,
        // vì bỏ trọn là mất nhiều hơn phần vượt.
        $satCut  = 0;
        $satFull = false;
        if ($excess > 0) {
            foreach ($ordered as $d) {
                $busy = (int) $cells[$d]['work'] + (int) $cells[$d]['ot'];
                if (date('N', strtotime($d)) === '6' && $busy > 0) {
                    $satCut  = capCellMinutes($cells[$d], $busy, true);
                    $satFull = true;
                    $excess -= $satCut;
                    break;
                }
            }
        }

        // "Còn vượt" phải đo trên CHÍNH tuần đó: giờ mượn của ngày ngoài tuần làm tổng kỳ giảm
        // đúng phần vượt, nhưng không kéo tuần này xuống dưới trần — nói ngược lại là dối bảng.
        $weekTotal = 0;
        foreach ($dates as $d) {
            $weekTotal += (int) $cells[$d]['work'] + (int) $cells[$d]['ot'];
        }

        $left[$key] = [
            'left'      => max(0, $weekTotal - $limitMinutes),
            'week_cut'  => $weekCut,
            'month_cut' => $monthCut,
            'sat_cut'   => $satCut,
            'sat_full'  => $satFull,
        ];
    }

    return $left;
}

/**
 * Số phút TĂNG CA cắt được của một ngày mà ngày đó vẫn còn là ngày công đủ dài.
 *
 * Một công thức dùng chung cho mọi ngày: thứ bảy toàn tăng ca 8h thì cắt được 0 (đụng vào là
 * thành ngày lẻ), thứ bảy 12h cắt được 4h, ngày thường 8h công + 4h tăng ca cắt được cả 4h.
 */
function allowedCut(array $cell, int $minDayMinutes): int
{
    $total = (int) $cell['work'] + (int) $cell['ot'];
    if ($total <= 0) {
        return 0;
    }

    return max(0, min((int) $cell['ot'], $total - $minDayMinutes));
}

/** Cắt tối đa $want phút khỏi một ô, tăng ca trước. Trả số phút thực sự cắt được. */
function capCellMinutes(array &$cell, int $want, bool $includeWork): int
{
    $cut = 0;

    $fromOt = min($want, (int) $cell['ot']);
    if ($fromOt > 0) {
        $cell['ot'] -= $fromOt;
        $cut        += $fromOt;
        $want       -= $fromOt;
    }

    if ($includeWork && $want > 0) {
        $fromWork = min($want, (int) $cell['work']);
        if ($fromWork > 0) {
            $cell['work'] -= $fromWork;
            $cut          += $fromWork;
        }
    }

    if ($cut > 0) {
        $cell['capped'] = (int) ($cell['capped'] ?? 0) + $cut;
    }

    return $cut;
}

/** Cộng dồn các ô trong tháng của một người thành số liệu cuối dòng. */
function summarizeShiftCells(array $cells): array
{
    $sum = [
        'days_scheduled'   => 0,
        'days_absent'      => 0,
        'days_late'        => 0,
        'untracked'        => false,
        'minutes_std'      => 0,
        'minutes_work'     => 0,
        'minutes_late'     => 0,
        'minutes_ot'       => 0,
        'weeks_over'       => 0,
        'weeks_unresolved' => 0,
        'minutes_cut'      => 0,
        'days_comp_off'    => 0,
    ];

    foreach ($cells as $c) {
        if ($c['status'] === 'untracked') {
            $sum['untracked'] = true;
        }
        if ($c['daytype'] === SHIFT_WORKDAY) {
            $sum['days_scheduled']++;
        }
        if ($c['status'] === 'absent') {
            $sum['days_absent']++;
        }
        if ($c['late'] > 0) {
            $sum['days_late']++;
        }
        $sum['minutes_std']  += $c['std'];
        $sum['minutes_work'] += $c['work'];
        $sum['minutes_late'] += $c['late'];
        $sum['minutes_ot']   += $c['ot'];
    }

    return $sum;
}

/**
 * Công tắc "chuẩn hoá trần giờ tuần" có đang bật không.
 *
 * Công tắc nằm ở layout nên là lựa chọn của cả hệ thống, không của riêng trang: giữ trong cookie
 * giống 'pp', mọi trang và mọi endpoint AJAX đọc cùng một chỗ. Chưa từng chọn thì theo mặc định
 * ở config — vì vậy phải ghi cookie '0' khi TẮT, xoá cookie sẽ quay về mặc định (đang là bật).
 */
function isNormalized(): bool
{
    $saved = $_COOKIE['norm'] ?? null;

    if ($saved === '1') {
        return true;
    }
    if ($saved === '0') {
        return false;
    }

    return (bool) ($GLOBALS['config']['app']['normalize_default'] ?? true);
}

/**
 * State cho các trang bảng công có tính ca.
 * Bổ sung vào state của resolveTimesheetListing():
 *   hasShift — kỳ này có phân ca hay không
 *   shifts   — [employee_code][work_date] => ô đã tính công
 *   rows[i]['shift_summary'] — số liệu cuối dòng của người đó
 */
function resolveShiftTimesheetListing(array $get): array
{
    // Mặc định mở kỳ MỚI NHẤT CÒN PHÂN CA, không phải tháng hiện tại: kỳ không có ca chỉ hiện được
    // thời gian có mặt (quẹt đầu → quẹt cuối, trung bình 11 tiếng) — rất dễ đọc nhầm thành giờ công.
    try {
        $range = shiftMonthRange();
    } catch (Throwable $ex) {
        $range = [null, null];
    }

    if (!isset($get['month']) && $range[1] !== null) {
        // Không lấy thẳng $range[1]: kỳ mới nhất CÓ dòng phân ca chưa chắc là kỳ có phân ca
        // THẬT. Chặn thêm ở mốc tin được (config app.shift_trusted_through) để kỳ mặc định
        // là kỳ thực sự chạy qua đủ các loại ca, kể cả ca đêm.
        $trusted      = $GLOBALS['config']['app']['shift_trusted_through'] ?? null;
        $get['month'] = ($trusted !== null && $trusted < $range[1]) ? $trusted : $range[1];
    }

    $state = resolveTimesheetListing($get);
    $state['shiftRange'] = $range;

    $state['hasShift'] = false;
    $state['shifts']   = [];
    // Các ca thực sự xuất hiện trên trang này — chú thích phải giải nghĩa đúng những chữ đang hiện,
    // không thể chỉ lấy một mã làm ví dụ vì mỗi người một ca khác nhau.
    $state['shiftLegend'] = [];
    // [employee_code][tuần ISO] => giờ tuần, để đánh dấu tuần vượt trần.
    $state['weeks'] = [];
    // [employee_code][work_date] => ['minutes','off'] — những ngày phép cắt đụng tới.
    $state['cutDays']         = [];
    $state['weekLimitHours']  = (int) ($GLOBALS['config']['app']['max_week_hours'] ?? 66);
    $state['minWorkdayHours'] = (int) ($GLOBALS['config']['app']['min_workday_hours'] ?? 8);
    $state['normalize']       = isNormalized();

    if ($state['error'] || !$state['rows']) {
        return $state;
    }

    try {
        if (!hasShiftData($state['from'], $state['to'])) {
            return $state;
        }

        $catalog = listShiftCatalog();

        // Nới khoảng lấy dữ liệu ra trọn tuần: tuần đầu và tuần cuối kỳ thường vắt sang tháng
        // liền kề, cắt cụt thì giờ tuần thiếu và tuần vượt trần sẽ lọt lưới. Thêm 1 ngày ở đuôi
        // cho ca đêm của ngày cuối (giờ ra rơi sang hôm sau).
        $rangeFrom = date('Y-m-d', strtotime('monday this week', strtotime($state['from'])));
        $rangeTo   = date('Y-m-d', strtotime('sunday this week', strtotime($state['to'])));
        $punchTo   = date('Y-m-d', strtotime($rangeTo . ' +1 day'));

        $codes = array_column($state['rows'], 'employee_code');
        $uids  = array_column($state['rows'], 'zk_userid');

        $assign = listShiftAssignments($codes, $rangeFrom, $rangeTo);
        $punches = listTimesheetDaily($uids, $rangeFrom, $punchTo);

        $limitMinutes  = (int) $state['weekLimitHours'] * 60;
        $minDayMinutes = (int) $state['minWorkdayHours'] * 60;

        // Phân ca thường được xếp trọn tháng, còn máy chấm công chỉ có dữ liệu tới hôm nay.
        // Dựng ô cho những ngày chưa tới thì mỗi ngày đó thành một ô "vắng" — tháng đang chạy
        // sẽ hiện ra một mảng vắng giả kéo dài tới cuối tháng.
        $dataThrough = punchDateRange()[1] ?? date('Y-m-d');

        // Ngày cần dựng ô: trọn các tuần chạm vào kỳ, không chỉ các ngày hiện trên bảng.
        $rangeDates = [];
        for ($ts = strtotime($rangeFrom); $ts <= strtotime($rangeTo); $ts = strtotime('+1 day', $ts)) {
            $date = date('Y-m-d', $ts);
            if ($date > $dataThrough) {
                break;
            }
            $rangeDates[] = $date;
        }

        foreach ($state['rows'] as $i => $row) {
            $code  = (string) $row['employee_code'];
            $uid   = (int) $row['zk_userid'];
            $daily = $punches[$uid] ?? [];
            $cells = [];

            // Không có lượt quẹt nào trong kỳ -> không đủ căn cứ để kết luận vắng (xem computeShiftCell).
            $tracked = ($state['grid'][$uid] ?? []) !== [];

            foreach ($rangeDates as $date) {
                $shift = $assign[$code][$date] ?? null;
                if ($shift === null) {
                    continue;
                }

                $cells[$date] = computeShiftCell(
                    $shift,
                    $catalog[$shift['ban']] ?? null,
                    $daily[$date] ?? null,
                    $date,
                    $tracked,
                    $daily[date('Y-m-d', strtotime($date . ' +1 day'))] ?? null
                );
            }

            // Đo tuần vượt trần TRƯỚC khi cắt: đo sau thì tuần nào cũng vừa đúng trần, cột
            // "tuần vượt" và "giờ cắt" sẽ luôn bằng 0 và giấu mất chuyện đã can thiệp.
            $weekly = summarizeWeeks($cells, $limitMinutes);

            // Phép cắt LUÔN được tính, nhưng chỉ ÁP vào số hiển thị khi bật chuẩn hoá: tắt thì bảng
            // công phải là giờ thực tế (bản đối chiếu với máy chấm công), trong khi trang "Giờ bị cắt"
            // vẫn phải trả lời được "bật lên thì mất những gì". Tắt thì cắt trên bản sao.
            $planCells = $cells;   // mảng PHP gán là sao chép -> bản kế hoạch tách khỏi bản hiển thị
            $leftover  = capWeeklyHours($planCells, $limitMinutes, $minDayMinutes);
            if ($state['normalize']) {
                $cells = $planCells;
            }

            // Tuần vượt nhưng cắt được về đúng trần -> đã xử lý xong. Tuần cắt hết thứ bảy lẫn tăng ca
            // mà vẫn vượt thì KHÔNG coi là hợp lệ — đó là ca cần người xử lý tay.
            foreach ($weekly['weeks'] as $wkey => $week) {
                $done = $leftover[$wkey] ?? null;

                $weekly['weeks'][$wkey]['left']      = $done['left'] ?? 0;
                $weekly['weeks'][$wkey]['week_cut']  = $done['week_cut'] ?? 0;
                $weekly['weeks'][$wkey]['month_cut'] = $done['month_cut'] ?? 0;
                $weekly['weeks'][$wkey]['sat_cut']   = $done['sat_cut'] ?? 0;
                $weekly['weeks'][$wkey]['sat_full']  = $done['sat_full'] ?? false;
                $weekly['weeks'][$wkey]['resolved']  = $week['over'] && ($done['left'] ?? 0) <= 0;
            }

            // Ngày bị cắt, đọc từ bản KẾ HOẠCH nên có số ở cả hai chế độ công tắc.
            $cutDays = [];
            foreach ($planCells as $date => $c) {
                if ((int) $c['capped'] > 0) {
                    $cutDays[$date] = [
                        'minutes' => (int) $c['capped'],
                        'off'     => (int) $c['work'] <= 0 && (int) $c['ot'] <= 0,
                    ];
                }
            }
            $state['cutDays'][$code] = $cutDays;

            $state['shifts'][$code] = $cells;
            $state['weeks'][$code]  = $weekly['weeks'];

            // Số liệu cuối dòng chỉ tính các ngày THUỘC KỲ đang xem — ngày mượn của tháng liền kề
            // chỉ để cộng đủ giờ tuần, không được cộng vào công của tháng này.
            $monthDates = array_flip(array_column($state['days'], 'date'));
            $inMonth    = array_intersect_key($cells, $monthDates);

            // Phần bị cắt: chỉ tính các ngày THUỘC KỲ đang xem, ngày mượn của tháng liền kề không
            // được cộng vào.
            $cutInMonth = array_intersect_key($cutDays, $monthDates);

            $unresolved = 0;
            foreach ($weekly['weeks'] as $week) {
                if ($week['over'] && !$week['resolved']) {
                    $unresolved++;
                }
            }

            $summary                      = summarizeShiftCells($inMonth);
            $summary['weeks_over']        = $weekly['over'];
            $summary['weeks_unresolved']  = $unresolved;
            $summary['minutes_cut']       = array_sum(array_column($cutInMonth, 'minutes'));
            // Ngày bị cắt sạch giờ là ngày cho nghỉ bù -> không còn là ngày công.
            $summary['days_comp_off']     = count(array_filter($cutInMonth, static fn($c) => $c['off']));
            $state['rows'][$i]['shift_summary'] = $summary;

            $cells = $inMonth;

            foreach ($cells as $c) {
                $ban = $c['ban'];
                if ($ban === '' || isset($state['shiftLegend'][$ban])) {
                    continue;
                }
                $def = $catalog[$ban] ?? null;
                $state['shiftLegend'][$ban] = [
                    'name'  => $def['name'] ?? 'không có trong danh mục HRMS',
                    'hours' => $def !== null ? shiftHoursLabel($def) : '',
                    'night' => $c['cross_night'],
                ];
            }
        }

        ksort($state['shiftLegend']);

        $short = shiftShortLabels(array_keys($state['shiftLegend']));
        foreach ($short as $ban => $label) {
            $state['shiftLegend'][$ban]['short'] = $label;
        }

        $state['hasShift'] = true;
    } catch (Throwable $ex) {
        $state['error'] = $ex->getMessage();
    }

    return $state;
}
