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

/**
 * Công tắc "chuẩn hoá trần giờ tuần" có đang bật không.
 *
 * Công tắc nằm ở layout nên là lựa chọn của cả hệ thống, không của riêng trang: giữ trong cookie
 * giống 'pp', mọi trang và mọi endpoint AJAX đọc cùng một chỗ. Chưa từng chọn thì theo mặc định
 * ở config — vì vậy phải ghi cookie '0' khi TẮT, xoá cookie sẽ quay về mặc định (đang là bật).
 */
function isNormalized(req, cfg) {
    const saved = req.cookies?.norm;
    if (saved === '1') return true;
    if (saved === '0') return false;
    return Boolean(cfg.app.normalize_default);
}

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
    state.cut_days = new Map(); // employee_code -> Map(date -> { minutes, off })
    state.shift_legend = [];
    state.shift_range = [shiftFrom, shiftTo];
    state.week_limit_hours = cfg.app.max_week_hours;
    state.min_workday_hours = cfg.app.min_workday_hours;

    state.normalize = isNormalized(req, cfg);

    // Hàm tra cứu cho template — khỏi phải lồng hai tầng Map trong file .njk.
    state.cell = (code, date) => state.shifts.get(code)?.get(date) || null;
    state.summary = (code) => state.summaries.get(code) || null;
    state.punch = (uid, date) => state.grid.get(uid)?.get(date) || null;
    state.week_list = (code) => state.weeks.get(code) || [];
    state.cut_cell = (code, date) => state.cut_days.get(code)?.get(date) || null;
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
    const punches = await attendanceRepo.listDailyByUsers(
        uids, dateKey(rangeFrom), dateKey(punchTo), state.ignore_sensor_ids,
    );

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
    const minDayMinutes = state.min_workday_hours * 60;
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

        // Không được phân ca ngày nào -> dựng ô từ THỜI GIAN CÓ MẶT, để trần giờ tuần vẫn áp
        // được. Không có bước này thì người không có ca làm 92h/tuần vẫn trắng trơn: không cắt,
        // không đánh dấu (xem presenceCell).
        if (cells.size === 0) {
            for (const date of rangeDates) {
                const cell = shiftService.presenceCell(daily.get(date) || null, minDayMinutes);
                if (cell) cells.set(date, cell);
            }
        }

        // Đo tuần vượt trần TRƯỚC khi cắt: đo sau thì tuần nào cũng vừa đúng trần, cột
        // "tuần vượt" và "giờ cắt" sẽ luôn bằng 0 và giấu mất chuyện đã can thiệp.
        const weekly = shiftService.summarizeWeeks(cells, limitMinutes);

        // Phép cắt LUÔN được tính, nhưng chỉ ÁP vào số hiển thị khi bật chuẩn hoá: tắt thì bảng
        // công phải là giờ thực tế (bản đối chiếu với máy chấm công), trong khi trang "Giờ bị cắt"
        // vẫn phải trả lời được "bật lên thì mất những gì". Tắt thì cắt trên bản sao.
        const planCells = state.normalize ? cells : cloneCells(cells);
        const leftover = shiftService.capWeeklyHours(planCells, limitMinutes, minDayMinutes);

        // Tuần vượt nhưng cắt được về đúng trần -> đã xử lý xong. Tuần cắt hết thứ bảy lẫn tăng ca
        // mà vẫn vượt thì KHÔNG coi là hợp lệ — đó là ca cần người xử lý tay.
        for (const week of weekly.weeks) {
            const done = leftover.get(shiftService.isoWeekKey(shiftService.parseDate(week.from)));
            week.left = done ? done.left : 0;
            week.week_cut = done ? done.week_cut : 0;
            week.sat_cut = done ? done.sat_cut : 0;
            week.sat_full = done ? done.sat_full : false;
            week.resolved = week.over && week.left <= 0;
        }

        state.cut_days.set(
            code,
            new Map(
                [...planCells]
                    .filter(([, c]) => c.capped > 0)
                    .map(([date, c]) => [date, { minutes: c.capped, off: c.work <= 0 && c.ot <= 0 }]),
            ),
        );

        state.shifts.set(code, cells);
        state.weeks.set(code, weekly.weeks);

        // Số liệu cuối dòng chỉ tính các ngày THUỘC KỲ đang xem — ngày mượn của tháng liền kề
        // chỉ để cộng đủ giờ tuần, không được cộng vào công của tháng này.
        const monthCells = new Map([...cells].filter(([date]) => inMonth.has(date)));

        // Người không được phân ca ngày nào trong kỳ (chuyên gia, khối dùng máy chấm riêng) thì
        // KHÔNG dựng số liệu cuối dòng: một summary toàn số 0 vẫn là "có summary", template sẽ
        // in '—' và không bao giờ rơi xuống nhánh thời gian có mặt — ô từng ngày có số mà cột
        // tổng lại trống.
        if (monthCells.size === 0) {
            continue;
        }

        const summary = shiftService.summarizeCells(monthCells);
        summary.weeks_over = weekly.over;
        summary.weeks_unresolved = weekly.weeks.filter((w) => w.over && !w.resolved).length;
        // Phần bị cắt: chỉ tính các ngày THUỘC KỲ đang xem, ngày mượn của tháng liền kề không
        // được cộng vào. Đọc từ kế hoạch nên có số ở cả hai chế độ công tắc.
        const cutInMonth = [...state.cut_days.get(code)].filter(([date]) => inMonth.has(date));
        summary.minutes_cut = cutInMonth.reduce((sum, [, c]) => sum + c.minutes, 0);
        // Ngày bị cắt sạch giờ là ngày cho nghỉ bù -> không còn là ngày công.
        summary.days_comp_off = cutInMonth.filter(([, c]) => c.off).length;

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

/** Bản sao nông của các ô — đủ để thử cắt mà không đụng vào số hiển thị của bảng công. */
function cloneCells(cells) {
    return new Map([...cells].map(([date, cell]) => [date, { ...cell }]));
}

module.exports = { resolve, isNormalized };
