<?php
declare(strict_types=1);

/**
 * Service: bảng công theo ngày, có tính công theo ca.
 * Dùng chung giữa daily-grid.php và daily-grid_data.php. Không in HTML.
 *
 * Ghép hai nguồn:
 *   - Giờ quẹt thẻ thực tế  <- zk_attendance_daily (HRM_AU2, đã đồng bộ từ ZKTime)
 *   - Ca được phân của ngày <- KQ_CALENDAR_<năm>   (HRMS, chỉ đọc)
 *
 * Không có ca thì trang vẫn chạy như cũ (chỉ hiện có/không có chấm công) — HRMS ngừng ghi
 * phân ca từ 2026-01-01 nên đây là trạng thái bình thường của các kỳ gần đây, không phải lỗi.
 */

/** Mốc thời gian tuyệt đối của một chặng ca trong ngày. Chặng kết thúc sớm hơn lúc bắt đầu = qua đêm. */
function shiftSegmentBounds(string $date, array $segment): array
{
    $start = strtotime($date . ' ' . $segment['from']);
    $end   = strtotime($date . ' ' . $segment['to']);

    if ($end <= $start) {
        $end = strtotime('+1 day', $end);
    }
    return [$start, $end];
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
 */
function computeShiftCell(?array $shift, ?array $def, ?array $punch, string $date, bool $tracked = true): array
{
    $cell = [
        'ban'     => $shift['ban'] ?? '',
        'daytype' => $shift['daytype'] ?? '',
        'status'  => 'none',
        'std'     => 0,
        'work'    => 0,
        'late'    => 0,
        'early'   => 0,
        'ot'      => 0,
        'night'   => $def['night'] ?? false,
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

    if ($punch === null) {
        $cell['status'] = $isWorkday ? 'absent' : 'off';
        return $cell;
    }

    if ((int) $punch['punch_count'] === 1) {
        $cell['status'] = 'partial';
        return $cell;
    }

    $firstIn = strtotime((string) $punch['first_in']);
    $lastOut = strtotime((string) $punch['last_out']);

    // Ngày nghỉ theo lịch (thứ bảy / chủ nhật) mà vẫn có mặt -> toàn bộ tính tăng ca,
    // không xét trễ / sớm vì hôm đó không có giờ chuẩn nào để so.
    if (!$isWorkday) {
        $cell['status'] = 'weekend-work';
        $cell['ot']     = max(0, intdiv($lastOut - $firstIn, 60));
        return $cell;
    }

    $reqStart = null;
    $reqEnd   = null;

    foreach ($def['segments'] as $seg) {
        [$segStart, $segEnd] = shiftSegmentBounds($date, $seg);

        $overlap = min($lastOut, $segEnd) - max($firstIn, $segStart);
        $minutes = $overlap > 0 ? intdiv($overlap, 60) : 0;

        if ($seg['required']) {
            // Chặng dài hơn WORKTIME khai báo thì lấy theo WORKTIME — đó mới là giờ được tính.
            $cell['work'] += min($minutes, (int) $seg['minutes']);
            $reqStart = $reqStart === null ? $segStart : min($reqStart, $segStart);
            $reqEnd   = $reqEnd   === null ? $segEnd   : max($reqEnd,   $segEnd);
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

/** Cộng dồn các ô trong tháng của một người thành số liệu cuối dòng. */
function summarizeShiftCells(array $cells): array
{
    $sum = [
        'days_scheduled' => 0,
        'days_absent'    => 0,
        'days_late'      => 0,
        'untracked'      => false,
        'minutes_std'    => 0,
        'minutes_work'   => 0,
        'minutes_late'   => 0,
        'minutes_ot'     => 0,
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
 * State cho trang bảng công theo ngày.
 * Bổ sung vào state của resolveTimesheetListing():
 *   hasShift — kỳ này có phân ca hay không
 *   shifts   — [employee_code][work_date] => ô đã tính công
 *   rows[i]['shift_summary'] — số liệu cuối dòng của người đó
 */
function resolveDailyGridListing(array $get): array
{
    $state = resolveTimesheetListing($get);

    $state['hasShift'] = false;
    $state['shifts']   = [];

    if ($state['error'] || !$state['rows']) {
        return $state;
    }

    try {
        if (!hasShiftData($state['from'], $state['to'])) {
            return $state;
        }

        $catalog = listShiftCatalog();
        $assign  = listShiftAssignments(
            array_column($state['rows'], 'employee_code'),
            $state['from'],
            $state['to']
        );

        foreach ($state['rows'] as $i => $row) {
            $code  = (string) $row['employee_code'];
            $daily = $state['grid'][(int) $row['zk_userid']] ?? [];
            $cells = [];

            // Không có lượt quẹt nào cả kỳ -> không đủ căn cứ để kết luận vắng (xem computeShiftCell).
            $tracked = $daily !== [];

            foreach ($state['days'] as $day) {
                $date  = $day['date'];
                $shift = $assign[$code][$date] ?? null;
                if ($shift === null) {
                    continue;
                }

                $cells[$date] = computeShiftCell(
                    $shift,
                    $catalog[$shift['ban']] ?? null,
                    $daily[$date] ?? null,
                    $date,
                    $tracked
                );
            }

            $state['shifts'][$code]              = $cells;
            $state['rows'][$i]['shift_summary'] = summarizeShiftCells($cells);
        }

        $state['hasShift'] = true;
    } catch (Throwable $ex) {
        $state['error'] = $ex->getMessage();
    }

    return $state;
}
