'use strict';

/**
 * Truy vấn dữ liệu chấm công đã đồng bộ từ ZKTime. CHỈ ĐỌC.
 *
 *   dbo.zk_checkinout       — từng lượt quẹt thẻ
 *   dbo.zk_attendance_daily — tổng hợp mỗi người / mỗi ngày
 *
 * Nối với nhân viên qua zk_userid (KHÔNG lưu employee_code trong hai bảng đó).
 */

const db = require('../db');
const { dateKey, monthKey, namedIn, orderBy, str } = require('./common');

/** Cột được phép sắp xếp ở bảng tổng hợp. Giá trị là biểu thức SQL vì hai cột cuối là hàm gộp. */
const SORTABLE = {
    employee_code: 'e.employee_code',
    full_name: 'e.full_name',
    dept_name: 'e.dept_name',
    dept_code: 'e.dept_code',
    days_present: 'COUNT(d.work_date)',
    total_minutes: 'SUM(d.work_minutes)',
};

/** Đầu và cuối tháng 'YYYY-MM'. Tham số sai định dạng thì lấy tháng hiện tại. */
function monthRange(month) {
    let year;
    let monthIndex;

    const matched = /^(\d{4})-(\d{2})$/.exec(month || '');
    if (matched) {
        year = Number(matched[1]);
        monthIndex = Number(matched[2]) - 1;
    } else {
        const now = new Date();
        year = now.getFullYear();
        monthIndex = now.getMonth();
    }

    const first = new Date(year, monthIndex, 1);
    const last = new Date(year, monthIndex + 1, 0);

    return { from: dateKey(first), to: dateKey(last), month: monthKey(first) };
}

/**
 * WHERE cho phần nhân viên.
 *
 * Chỉ lấy người đã đăng ký máy chấm công (có zk_userid) — người chưa đăng ký thì không có gì
 * để xem, hiện ra chỉ làm nhiễu danh sách.
 */
function buildWhere(f) {
    const where = ['e.zk_userid IS NOT NULL'];
    const params = {};

    if (!f.status || f.status === 'active') {
        where.push('e.is_active = 1');
    } else if (f.status === 'inactive') {
        where.push('e.is_active = 0');
    }

    if (f.ltd) {
        where.push('e.ltd_id = @ltd');
        params.ltd = f.ltd;
    } else if (f.vn_only && f.vn_ltd_ids.length > 0) {
        const vn = namedIn('vn', f.vn_ltd_ids);
        where.push(`e.ltd_id IN (${vn.sql})`);
        Object.assign(params, vn.params);
    }

    if (f.dept) {
        where.push('e.dept_code = @dept');
        params.dept = f.dept;
    }

    if (f.q) {
        where.push('(e.employee_code LIKE @q OR e.full_name LIKE @q)');
        params.q = `%${f.q}%`;
    }

    return { where: 'WHERE ' + where.join(' AND '), params };
}

/** Số nhân viên khớp bộ lọc (mỗi người 1 dòng ở bảng tổng hợp). */
async function countEmployees(f) {
    const { where, params } = buildWhere(f);
    return Number(await db.scalar(db.app(), `SELECT COUNT(*) FROM dbo.hrms_employees e ${where}`, params, 0));
}

/**
 * Tổng hợp công của từng nhân viên trong khoảng ngày.
 *
 * LEFT JOIN để người có đăng ký máy nhưng không đi làm ngày nào vẫn hiện (số ngày = 0) —
 * đó chính là tín hiệu cần soi, không được lọc mất.
 */
async function listEmployees(f, from, to, page, perPage) {
    const { where, params } = buildWhere(f);

    const clause = orderBy(SORTABLE, f.sort, f.dir, 'e.employee_code', 'e.employee_code');
    const offset = (page - 1) * perPage;

    const rows = await db.query(
        db.app(),
        `SELECT e.employee_code, e.full_name, e.dept_code, e.dept_name, e.zk_userid,
                days_present  = COUNT(d.work_date),
                total_minutes = SUM(d.work_minutes),
                days_partial  = SUM(CASE WHEN d.punch_count = 1 THEN 1 ELSE 0 END),
                last_seen     = MAX(d.work_date)
         FROM dbo.hrms_employees e
         LEFT JOIN dbo.zk_attendance_daily d
                ON d.zk_userid = e.zk_userid
               AND d.work_date >= @from AND d.work_date <= @to
         ${where}
         GROUP BY e.employee_code, e.full_name, e.dept_code, e.dept_name, e.zk_userid
         ORDER BY ${clause}
         OFFSET ${Number(offset)} ROWS FETCH NEXT ${Number(perPage)} ROWS ONLY`,
        { ...params, from, to },
    );

    return rows.map((r) => ({
        employee_code: r.employee_code,
        full_name: str(r.full_name),
        dept_code: str(r.dept_code),
        dept_name: str(r.dept_name),
        zk_userid: Number(r.zk_userid),
        days_present: Number(r.days_present || 0),
        total_minutes: r.total_minutes === null ? null : Number(r.total_minutes),
        days_partial: Number(r.days_partial || 0),
        last_seen: r.last_seen,
        // shift_summary do tầng service điền sau khi tính công theo ca.
        shift_summary: null,
    }));
}

/**
 * Ngày đầu và ngày cuối CÓ dữ liệu quẹt thẻ, dạng ['2024-01-01', '2026-08-17'].
 *
 * Ngày cuối là mốc "dữ liệu tới đây": lịch phân ca thường trải hết tháng, còn máy chấm công
 * chỉ có tới hôm nay. Không chặn ở mốc này thì những ngày chưa tới bị kết luận là vắng.
 */
async function punchDateRange() {
    const row = await db.one(db.app(), 'SELECT MIN(work_date) AS a, MAX(work_date) AS b FROM dbo.zk_attendance_daily');
    if (!row || !row.a) return ['', ''];
    return [dateKey(row.a), dateKey(row.b)];
}

/**
 * Khoảng kỳ CÓ DỮ LIỆU QUẸT THẺ, dạng ['2024-01', '2026-08'].
 *
 * Khác với shift.monthRange(): phân ca của HRMS có thể dừng sớm hơn máy chấm công rất nhiều.
 * Ô chọn tháng phải giới hạn theo khoảng NÀY, nếu lấy theo phân ca thì mọi kỳ đã quẹt thẻ
 * nhưng chưa đồng bộ ca sẽ không mở được, dù bảng vẫn hiện được thời gian có mặt.
 */
async function punchMonthRange() {
    const [first, last] = await punchDateRange();
    if (!first) return ['', ''];
    return [first.slice(0, 7), last.slice(0, 7)];
}

/**
 * Dữ liệu công theo ngày của một nhóm nhân viên (dùng cho bảng lịch).
 * Trả Map lồng: grid[zk_userid][work_date] => dòng dữ liệu.
 */
async function listDailyByUsers(zkUserIds, from, to) {
    const grid = new Map();
    if (zkUserIds.length === 0) return grid;

    // zk_userid là số lấy từ CSDL -> ép kiểu rồi nội suy, tránh trần 2100 tham số.
    const ids = zkUserIds.map((id) => Number(id)).join(',');

    const rows = await db.query(
        db.app(),
        `SELECT zk_userid, work_date, first_in, last_out, punch_count, work_minutes
         FROM dbo.zk_attendance_daily
         WHERE zk_userid IN (${ids}) AND work_date >= @from AND work_date <= @to`,
        { from, to },
    );

    for (const row of rows) {
        const punch = toPunch(row);
        if (!grid.has(punch.zk_userid)) grid.set(punch.zk_userid, new Map());
        grid.get(punch.zk_userid).set(punch.work_date, punch);
    }

    return grid;
}

/** Chi tiết công theo từng ngày của một nhân viên. */
async function listDailyByEmployee(code, from, to) {
    const rows = await db.query(
        db.app(),
        `SELECT d.zk_userid, d.work_date, d.first_in, d.last_out, d.punch_count, d.work_minutes
         FROM dbo.zk_attendance_daily d
         JOIN dbo.hrms_employees e ON e.zk_userid = d.zk_userid
         WHERE e.employee_code = @code AND d.work_date >= @from AND d.work_date <= @to
         ORDER BY d.work_date DESC`,
        { code, from, to },
    );

    return rows.map(toPunch);
}

function toPunch(r) {
    return {
        zk_userid: Number(r.zk_userid),
        work_date: dateKey(r.work_date),
        first_in: r.first_in,
        last_out: r.last_out,
        punch_count: Number(r.punch_count),
        work_minutes: r.work_minutes === null ? null : Number(r.work_minutes),
    };
}

/** Thông tin gọn của nhân viên đang xem chi tiết. */
async function findEmployeeBrief(code) {
    const row = await db.one(
        db.app(),
        `SELECT employee_code, full_name, dept_name, job_name, zk_userid, is_active
         FROM dbo.hrms_employees WHERE employee_code = @code`,
        { code },
    );

    if (!row) return null;

    return {
        employee_code: row.employee_code,
        full_name: str(row.full_name),
        dept_name: str(row.dept_name),
        job_name: str(row.job_name),
        zk_userid: row.zk_userid,
        is_active: Boolean(row.is_active),
    };
}

/** Phòng ban trong phạm vi đang lọc — đổ vào dropdown. */
async function listDepartments(f) {
    const scope = { ltd: f.ltd, vn_only: f.vn_only, status: f.status, vn_ltd_ids: f.vn_ltd_ids, q: '', dept: '' };
    const { where, params } = buildWhere(scope);

    const rows = await db.query(
        db.app(),
        `SELECT e.dept_code, dept_name = MAX(e.dept_name), total = COUNT(*)
         FROM dbo.hrms_employees e ${where}
           AND e.dept_code IS NOT NULL AND LTRIM(RTRIM(e.dept_code)) <> ''
         GROUP BY e.dept_code ORDER BY COUNT(*) DESC`,
        params,
    );

    return rows.map((r) => ({ dept_code: r.dept_code, dept_name: str(r.dept_name), total: Number(r.total) }));
}

module.exports = {
    SORTABLE,
    monthRange,
    buildWhere,
    countEmployees,
    listEmployees,
    punchDateRange,
    punchMonthRange,
    listDailyByUsers,
    listDailyByEmployee,
    findEmployeeBrief,
    listDepartments,
};
