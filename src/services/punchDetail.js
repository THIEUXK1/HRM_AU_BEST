'use strict';

/**
 * Service: chi tiết lượt quẹt thẻ của MỘT người trong MỘT ngày công.
 *
 * Dùng cho hộp thoại mở ra khi ấn vào một ô của bảng công tháng / bảng công theo ngày. Trả cùng
 * lúc hai thứ: các lượt quẹt thô (dbo.zk_checkinout) và ô công đã tính (ca, giờ chuẩn, công,
 * trễ) — để người xem đối chiếu được "máy ghi gì" với "bảng kết luận gì".
 */

const attendanceRepo = require('../repositories/attendance');
const shiftRepo = require('../repositories/shift');
const { dateKey } = require('../repositories/common');
const shiftService = require('./shift');

const DAY_MS = 24 * 60 * 60 * 1000;

/** Ngày hợp lệ dạng 'YYYY-MM-DD', không đúng thì trả rỗng. */
function cleanDate(value) {
    const text = String(value || '').trim();
    return /^\d{4}-\d{2}-\d{2}$/.test(text) ? text : '';
}

/** Dựng state cho hộp thoại lượt quẹt. Thiếu tham số thì trả state có error, không ném lỗi. */
async function resolve(code, date, cfg) {
    const state = {
        error: '',
        employee: null,
        date: cleanDate(date),
        next_date: '',
        cell: null,
        punch: null,
        punches: [],
        punches_next: [],
        period_min: cfg.app.period_min || '',
    };

    if (!state.date) {
        state.error = 'Ngày không hợp lệ.';
        return state;
    }

    // Sàn kỳ chặn ở service, giống mọi trang khác: chặn trên giao diện là chưa đủ vì gọi thẳng
    // endpoint vẫn lọt.
    if (state.period_min && state.date.slice(0, 7) < state.period_min) {
        state.error = 'Kỳ này nằm ngoài phạm vi được xem.';
        return state;
    }

    const employee = await attendanceRepo.findEmployeeBrief(String(code || '').trim());
    if (!employee || !employee.zk_userid) {
        state.error = 'Không tìm thấy nhân viên, hoặc người này chưa đăng ký máy chấm công.';
        return state;
    }

    state.employee = employee;
    state.next_date = dateKey(new Date(shiftService.parseDate(state.date).getTime() + DAY_MS));

    const grid = await attendanceRepo.listDailyByUsers(
        [employee.zk_userid], state.date, state.next_date, cfg.app.ignore_sensor_ids || [],
    );
    const daily = grid.get(Number(employee.zk_userid)) || new Map();
    state.punch = daily.get(state.date) || null;

    // Ô công chỉ dựng được khi ngày đó có phân ca; không có ca thì hộp thoại vẫn hiện lượt quẹt.
    const assignments = await shiftRepo.listAssignments([employee.employee_code], state.date, state.date);
    const shift = assignments.get(employee.employee_code)?.get(state.date) || null;

    if (shift) {
        const catalog = await shiftRepo.listCatalog();
        state.cell = shiftService.computeCell(
            shift,
            catalog.get(shift.ban) || null,
            state.punch,
            state.date,
            daily.size > 0,
            daily.get(state.next_date) || null,
        );
        state.shift_def = catalog.get(shift.ban) || null;
    }

    // Ca đêm mới cần tới lượt của ngày công kế tiếp: giờ ra rơi sang rạng sáng hôm sau và được
    // máy gom vào work_date hôm sau, không lấy thêm thì hộp thoại chỉ có giờ vào.
    const wantNext = Boolean(state.cell && state.cell.cross_night);
    const rows = await attendanceRepo.listPunches(
        employee.zk_userid,
        wantNext ? [state.date, state.next_date] : [state.date],
        cfg.app.ignore_sensor_ids || [],
    );

    state.punches = rows.filter((r) => r.work_date === state.date);
    state.punches_next = rows.filter((r) => r.work_date === state.next_date);

    return state;
}

module.exports = { resolve };
