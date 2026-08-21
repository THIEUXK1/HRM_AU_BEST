<?php
declare(strict_types=1);

/**
 * Service: chi tiết lượt quẹt thẻ của MỘT người trong MỘT ngày công.
 *
 * Dùng cho hộp thoại mở ra khi ấn vào một ô của bảng công tháng / bảng công theo ngày. Trả cùng
 * lúc hai thứ: các lượt quẹt thô (dbo.zk_checkinout) và ô công đã tính (ca, giờ chuẩn, công,
 * trễ) — để người xem đối chiếu được "máy ghi gì" với "bảng kết luận gì".
 *
 * Tương ứng src/services/punchDetail.js của bản Node.
 */

/** Dựng state cho hộp thoại lượt quẹt. Thiếu tham số thì trả state có error, không ném lỗi. */
function resolvePunchDetail(string $code, string $date): array
{
    $state = [
        'error'         => '',
        'employee'      => null,
        'date'          => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : '',
        'next_date'     => '',
        'cell'          => null,
        'shift_def'     => null,
        'punch'         => null,
        'punches'       => [],
        'punches_next'  => [],
    ];

    if ($state['date'] === '') {
        $state['error'] = 'Ngày không hợp lệ.';
        return $state;
    }

    // Sàn kỳ chặn ở service, giống mọi trang khác: chặn trên giao diện là chưa đủ vì gọi thẳng
    // endpoint vẫn lọt.
    $periodMin = $GLOBALS['config']['app']['period_min'] ?? null;
    if ($periodMin && substr($state['date'], 0, 7) < $periodMin) {
        $state['error'] = 'Kỳ này nằm ngoài phạm vi được xem.';
        return $state;
    }

    $employee = findEmployeeBrief(trim($code));
    if (!$employee || $employee['zk_userid'] === null) {
        $state['error'] = 'Không tìm thấy nhân viên, hoặc người này chưa đăng ký máy chấm công.';
        return $state;
    }

    $state['employee']  = $employee;
    $state['next_date'] = date('Y-m-d', strtotime($state['date'] . ' +1 day'));

    $uid   = (int) $employee['zk_userid'];
    $grid  = listTimesheetDaily([$uid], $state['date'], $state['next_date']);
    $daily = $grid[$uid] ?? [];
    $state['punch'] = $daily[$state['date']] ?? null;

    // Ô công chỉ dựng được khi ngày đó có phân ca; không có ca thì hộp thoại vẫn hiện lượt quẹt.
    $assignments = listShiftAssignments([$employee['employee_code']], $state['date'], $state['date']);
    $shift       = $assignments[$employee['employee_code']][$state['date']] ?? null;

    if ($shift) {
        $catalog = listShiftCatalog();
        $state['cell'] = computeShiftCell(
            $shift,
            $catalog[$shift['ban']] ?? null,
            $state['punch'],
            $state['date'],
            count($daily) > 0,
            $daily[$state['next_date']] ?? null
        );
        $state['shift_def'] = $catalog[$shift['ban']] ?? null;
    }

    // Ca đêm mới cần tới lượt của ngày công kế tiếp: giờ ra rơi sang rạng sáng hôm sau và được
    // máy gom vào work_date hôm sau, không lấy thêm thì hộp thoại chỉ có giờ vào.
    $wantNext = (bool) ($state['cell']['cross_night'] ?? false);
    $rows     = listPunches(
        $uid,
        $wantNext ? [$state['date'], $state['next_date']] : [$state['date']],
        $GLOBALS['config']['app']['ignore_sensor_ids'] ?? []
    );

    foreach ($rows as $r) {
        $day = substr((string) $r['work_date'], 0, 10);
        if ($day === $state['date']) {
            $state['punches'][] = $r;
        } elseif ($day === $state['next_date']) {
            $state['punches_next'][] = $r;
        }
    }

    return $state;
}
