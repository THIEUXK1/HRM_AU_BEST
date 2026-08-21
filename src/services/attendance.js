'use strict';

/** Service: trạng thái trang chấm công và phần lịch của các bảng công. */

const attendanceRepo = require('../repositories/attendance');
const { dateKey } = require('../repositories/common');
const paging = require('./paging');

/** Tên thứ viết tắt tiếng Việt, khoá là getDay() của JS (0 = chủ nhật). */
const DOW_VI = { 0: 'CN', 1: 'T2', 2: 'T3', 3: 'T4', 4: 'T5', 5: 'T6', 6: 'T7' };

/**
 * Gom trạng thái cho trang chấm công.
 *
 * Hai chế độ:
 *   - Không có tham số 'code' -> bảng tổng hợp công của mọi nhân viên trong tháng.
 *   - Có 'code'               -> chi tiết từng ngày của một người.
 *
 * ignoreCode = true cho các bảng công dạng lịch: chúng không có chế độ xem một người,
 * nên tham số 'code' còn sót trên URL phải bị bỏ qua.
 */
async function resolve(req, res, cfg, monthOverride = '', ignoreCode = false) {
    const q = req.query;

    let month = String(q.month || '');
    if (!month && monthOverride) month = monthOverride;
    if (!month) month = dateKey(new Date()).slice(0, 7);

    // Chặn ở đây chứ không chỉ đặt min= trên ô chọn: thuộc tính min chỉ là gợi ý của trình
    // duyệt, gõ thẳng ?month=2023-05 vào URL vẫn lọt. Xem lý do chọn mốc ở config.
    if (cfg.app.period_min && month < cfg.app.period_min) {
        month = cfg.app.period_min;
    }

    const range = attendanceRepo.monthRange(month);

    const state = {
        paging: paging.resolve(req, res, cfg.app.per_page, true),
        period_min: cfg.app.period_min,
        // Máy không phải máy chấm công (máy chấm cơm) — repository lọc theo danh sách này.
        ignore_sensor_ids: cfg.app.ignore_sensor_ids || [],
        month: range.month,
        from: range.from,
        to: range.to,
        code: ignoreCode ? '' : String(q.code || '').trim(),
        filters: {
            q: String(q.q || '').trim(),
            ltd: String(q.ltd || ''),
            dept: String(q.dept || ''),
            status: paging.orDefault(q.status, 'active'),
            sort: paging.orDefault(q.sort, 'employee_code'),
            dir: paging.orDefault(q.dir, 'asc'),
            vn_only: paging.orDefault(q.scope, 'vn') === 'vn',
            vn_ltd_ids: cfg.vn_ltd_ids,
            // Ẩn người không còn chấm công từ mốc này — xem app.punch_since ở config.
            punch_since: cfg.app.punch_since || '',
        },
        emp: null,
        daily: [],
        summary: { days_present: 0, total_minutes: 0, days_partial: 0 },
        rows: [],
        depts: [],
        error: '',
    };

    try {
        if (state.code) {
            await loadOne(state);
        } else {
            await loadList(state);
        }

        state.depts = await attendanceRepo.listDepartments(state.filters);
    } catch (err) {
        state.error = err.message;
    }

    return state;
}

/** Nạp chi tiết công theo ngày của một nhân viên. */
async function loadOne(state) {
    state.emp = await attendanceRepo.findEmployeeBrief(state.code);
    if (state.emp === null) return;

    state.daily = await attendanceRepo.listDailyByEmployee(state.code, state.from, state.to, state.ignore_sensor_ids);

    state.summary = {
        days_present: state.daily.length,
        total_minutes: state.daily.reduce((sum, d) => sum + (d.work_minutes || 0), 0),
        days_partial: state.daily.filter((d) => d.punch_count === 1).length,
    };
}

/** Nạp bảng tổng hợp công của mọi nhân viên trong kỳ. */
async function loadList(state) {
    state.paging.applyTotal(await attendanceRepo.countEmployees(state.filters));
    state.rows = await attendanceRepo.listEmployees(
        state.filters,
        state.from,
        state.to,
        state.paging.page,
        state.paging.per_page,
        state.ignore_sensor_ids,
    );
}

/** Gom trạng thái cho bảng công dạng lịch: mỗi nhân viên một dòng, mỗi ngày một cột. */
async function resolveTimesheet(req, res, cfg, monthOverride = '') {
    const state = await resolve(req, res, cfg, monthOverride, true);

    state.days = buildDays(state.from, state.to);
    state.grid = new Map();

    // Khoảng tháng ô chọn kỳ cho phép — theo dữ liệu quẹt thẻ, không theo phân ca.
    try {
        let [first, last] = await attendanceRepo.punchMonthRange();
        // Không cho lùi trước sàn kỳ, kể cả khi máy chấm công có dữ liệu cũ hơn.
        if (state.period_min && (!first || first < state.period_min)) {
            first = state.period_min;
        }
        state.punch_range = [first, last];
    } catch {
        // Thiếu khoảng kỳ chỉ làm mất giới hạn ô chọn, không hỏng trang.
        state.punch_range = ['', ''];
    }

    // Kỳ liền trước / liền sau cho hai nút chuyển nhanh. Để rỗng khi đã chạm mép khoảng cho
    // phép — template dựa vào đó để hiện nút mờ thay vì link chết.
    const [lo, hi] = state.punch_range;
    const prev = addMonths(state.month, -1);
    const next = addMonths(state.month, 1);
    state.month_prev = !lo || prev >= lo ? prev : '';
    state.month_next = !hi || next <= hi ? next : '';

    if (state.error || state.rows.length === 0) {
        return state;
    }

    try {
        state.grid = await attendanceRepo.listDailyByUsers(
            state.rows.map((r) => r.zk_userid),
            state.from,
            state.to,
            state.ignore_sensor_ids,
        );
    } catch (err) {
        state.error = err.message;
    }

    return state;
}

/**
 * Kỳ 'YYYY-MM' cộng/trừ delta tháng.
 *
 * Dùng Date.UTC chứ không new Date(y, m): máy chạy ở GMT+7 nên ngày 1 giờ địa phương lùi về
 * tháng trước khi quy đổi, và tháng vừa tính ra sẽ lệch đúng một đơn vị ở các mốc chuyển năm.
 */
function addMonths(month, delta) {
    const [year, mon] = String(month).split('-').map(Number);
    if (!year || !mon) return '';

    const d = new Date(Date.UTC(year, mon - 1 + delta, 1));
    return `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`;
}

/** Danh sách cột ngày cho khoảng [from, to]. */
function buildDays(from, to) {
    const days = [];

    const parse = (value) => {
        const parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
        return parts ? new Date(Number(parts[1]), Number(parts[2]) - 1, Number(parts[3])) : null;
    };

    const start = parse(from);
    const end = parse(to);
    if (!start || !end) return days;

    for (let d = new Date(start); d <= end; d.setDate(d.getDate() + 1)) {
        const dow = d.getDay();
        days.push({
            date: dateKey(d),
            day: d.getDate(),
            dow: DOW_VI[dow],
            is_weekend: dow === 0 || dow === 6,
        });
    }

    return days;
}

module.exports = { resolve, resolveTimesheet, buildDays, DOW_VI };
