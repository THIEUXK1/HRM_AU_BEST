'use strict';

/**
 * Service: điều phối bảng công có tính ca cho hai trang timesheet và daily-grid.
 *
 * Ghép hai nguồn:
 *   - Giờ quẹt thẻ thực tế  <- zk_attendance_daily (HRM_AU2, đã đồng bộ từ ZKTime)
 *   - Ca được phân của ngày <- KQ_CALENDAR_<năm>   (HRMS, chỉ đọc)
 *
 * Không có ca thì trang vẫn chạy (chỉ hiện thời gian có mặt) — đó là trạng thái bình thường
 * của những kỳ HRMS chưa đồng bộ phân ca, không phải lỗi.
 */

const attendanceRepo = require('../repositories/attendance');
const shiftRepo = require('../repositories/shift');
const { dateKey } = require('../repositories/common');
const attendanceService = require('./attendance');
const shiftService = require('./shift');

const DAY_MS = 24 * 60 * 60 * 1000;

/** Dựng toàn bộ state cho trang bảng công tháng và bảng công theo ngày. */
async function resolve(req, res, cfg) {
    // Mặc định mở kỳ MỚI NHẤT CÒN PHÂN CA, không phải tháng hiện tại: kỳ không có ca chỉ hiện
    // được thời gian có mặt (quẹt đầu -> quẹt cuối, trung bình 11 tiếng) — rất dễ đọc nhầm
    // thành giờ công.
    let shiftFrom = '';
    let shiftTo = '';
    try {
        [shiftFrom, shiftTo] = await shiftRepo.monthRange();
    } catch {
        // Không đọc được khoảng kỳ thì để trống, tầng dưới tự xử lý.
    }

    let monthOverride = '';
    if (shiftTo) {
        // Không lấy thẳng shiftTo: kỳ mới nhất CÓ dòng phân ca chưa chắc là kỳ có phân ca THẬT.
        // Chặn thêm ở mốc tin được (config app.shift_trusted_through).
        monthOverride = shiftTo;
        const trusted = cfg.app.shift_trusted_through;
        if (trusted && trusted < shiftTo) {
            monthOverride = trusted;
        }
    }

    const state = await attendanceService.resolveTimesheet(req, res, cfg, monthOverride);

    state.has_shift = false;
    state.shifts = new Map(); // employee_code -> Map(date -> cell)
    state.summaries = new Map(); // employee_code -> summary
    state.weeks = new Map(); // employee_code -> [week]
    state.shift_legend = [];
    state.shift_range = [shiftFrom, shiftTo];
    state.week_limit_hours = cfg.app.max_week_hours;

    // Hàm tra cứu cho template — khỏi phải lồng hai tầng Map trong file .njk.
    state.cell = (code, date) => state.shifts.get(code)?.get(date) || null;
    state.summary = (code) => state.summaries.get(code) || null;
    state.punch = (uid, date) => state.grid.get(uid)?.get(date) || null;
    state.week_list = (code) => state.weeks.get(code) || [];
    state.short_label = (ban) => {
        const item = state.shift_legend.find((x) => x.ban === ban);
        if (item) return item.short;
        return ban ? ban.slice(0, 2) : '?';
    };

    if (state.error || state.rows.length === 0) {
        return state;
    }

    try {
        await fill(state);
    } catch (err) {
        state.error = err.message;
    }

    return state;
}

/** Tính ô công cho từng người trên trang hiện tại. */
async function fill(state) {
    if (!(await shiftRepo.hasData(state.from, state.to))) {
        return;
    }

    const catalog = await shiftRepo.listCatalog();

    // Nới khoảng lấy dữ liệu ra trọn tuần: tuần đầu và tuần cuối kỳ thường vắt sang tháng
    // liền kề, cắt cụt thì giờ tuần thiếu và tuần vượt trần sẽ lọt lưới. Thêm 1 ngày ở đuôi
    // cho ca đêm của ngày cuối (giờ ra rơi sang hôm sau).
    const rangeFrom = shiftService.mondayOf(shiftService.parseDate(state.from));
    const rangeTo = shiftService.mondayOf(shiftService.parseDate(state.to));
    rangeTo.setDate(rangeTo.getDate() + 6);

    const punchTo = new Date(rangeTo.getTime() + DAY_MS);

    const codes = state.rows.map((r) => r.employee_code);
    const uids = state.rows.map((r) => r.zk_userid);

    const assignments = await shiftRepo.listAssignments(codes, dateKey(rangeFrom), dateKey(rangeTo));
    const punches = await attendanceRepo.listDailyByUsers(uids, dateKey(rangeFrom), dateKey(punchTo));

    // Phân ca thường được xếp trọn tháng, còn máy chấm công chỉ có dữ liệu tới hôm nay.
    // Dựng ô cho những ngày chưa tới thì mỗi ngày đó thành một ô "vắng" — tháng đang chạy
    // sẽ hiện ra một mảng vắng giả kéo dài tới cuối tháng.
    let [, dataThrough] = await attendanceRepo.punchDateRange();
    if (!dataThrough) dataThrough = dateKey(new Date());

    // Ngày cần dựng ô: trọn các tuần chạm vào kỳ, không chỉ các ngày hiện trên bảng.
    const rangeDates = [];
    for (let d = new Date(rangeFrom); d <= rangeTo; d.setDate(d.getDate() + 1)) {
        const date = dateKey(d);
        if (date > dataThrough) break;
        rangeDates.push(date);
    }

    const inMonth = new Set(state.days.map((day) => day.date));
    const limitMinutes = state.week_limit_hours * 60;
    const legend = new Map();

    for (const row of state.rows) {
        const code = row.employee_code;
        const daily = punches.get(row.zk_userid) || new Map();
        const cells = new Map();

        // Không có lượt quẹt nào trong kỳ -> không đủ căn cứ để kết luận vắng (xem computeCell).
        const tracked = (state.grid.get(row.zk_userid)?.size || 0) > 0;

        for (const date of rangeDates) {
            const shift = assignments.get(code)?.get(date);
            if (!shift) continue;

            const next = dateKey(new Date(shiftService.parseDate(date).getTime() + DAY_MS));

            cells.set(
                date,
                shiftService.computeCell(
                    shift,
                    catalog.get(shift.ban) || null,
                    daily.get(date) || null,
                    date,
                    tracked,
                    daily.get(next) || null,
                ),
            );
        }

        // Đo tuần vượt trần TRƯỚC khi cắt: đo sau thì tuần nào cũng vừa đúng trần, cột
        // "tuần vượt" và "giờ cắt" sẽ luôn bằng 0 và giấu mất chuyện đã can thiệp.
        const weekly = shiftService.summarizeWeeks(cells, limitMinutes);
        shiftService.capWeeklyHours(cells, limitMinutes);

        state.shifts.set(code, cells);
        state.weeks.set(code, weekly.weeks);

        // Số liệu cuối dòng chỉ tính các ngày THUỘC KỲ đang xem — ngày mượn của tháng liền kề
        // chỉ để cộng đủ giờ tuần, không được cộng vào công của tháng này.
        const monthCells = new Map([...cells].filter(([date]) => inMonth.has(date)));

        const summary = shiftService.summarizeCells(monthCells);
        summary.weeks_over = weekly.over;
        // Giờ đã cắt là số THỰC SỰ cắt được, không phải số cần cắt: tuần nào thứ bảy và
        // tăng ca cộng lại vẫn không đủ bù phần vượt thì cắt được ít hơn.
        summary.minutes_cut = [...cells.values()].reduce((sum, c) => sum + c.capped, 0);

        state.summaries.set(code, summary);
        row.shift_summary = summary;

        for (const cell of monthCells.values()) {
            if (!cell.ban || legend.has(cell.ban)) continue;

            const def = catalog.get(cell.ban) || null;
            legend.set(cell.ban, {
                ban: cell.ban,
                name: def ? def.name : 'không có trong danh mục HRMS',
                hours: def ? shiftService.hoursLabel(def) : '',
                night: cell.cross_night,
                short: '',
            });
        }
    }

    const bans = [...legend.keys()].sort();
    const shorts = shiftService.shortLabels(bans);

    for (const ban of bans) {
        const item = legend.get(ban);
        item.short = shorts.get(ban);
        state.shift_legend.push(item);
    }

    state.has_shift = true;
}

module.exports = { resolve };
