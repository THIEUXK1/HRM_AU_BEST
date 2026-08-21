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

/**
 * Công theo ngày được GOM LẠI TỪ dbo.zk_checkinout, không đọc dbo.zk_attendance_daily.
 *
 * Lý do (2026-08-20): bảng tổng hợp do job dựng gom cả lượt của máy chấm cơm, nên first_in của
 * người ca đêm hay chính là giờ đi ăn — riêng kỳ 05/2026 có 2.426 ngày-người sai, lệch trung
 * bình 5,6 giờ. Job nằm ngoài repo này nên không sửa được; gom lại tại chỗ thì lọc được máy
 * không phải máy chấm công.
 *
 * Công thức tái tạo đúng bảng cũ (đã đối chiếu 05/2026, không lệch dòng nào): last_out là lượt
 * muộn nhất kể cả khi chỉ có một lượt, còn work_minutes để trống khi chỉ có một lượt vì lúc đó
 * chưa đủ căn cứ nói người ta ở lại bao lâu.
 *
 * Đo trên 100 người × 42 ngày: gom lại 42ms, đọc bảng tổng hợp 86ms — đổi nguồn không đắt hơn.
 */
const DAILY_AGG = `SELECT zk_userid, work_date,
                          first_in     = MIN(check_time),
                          last_out     = MAX(check_time),
                          punch_count  = COUNT(*),
                          work_minutes = CASE WHEN COUNT(*) > 1
                                              THEN DATEDIFF(MINUTE, MIN(check_time), MAX(check_time)) END
                     FROM dbo.zk_checkinout`;

/**
 * Mảnh WHERE loại các máy KHÔNG phải máy chấm công (máy chấm cơm…).
 * Nạp luôn tham số vào params; trả chuỗi rỗng khi không loại máy nào.
 */
function sensorSkip(prefix, ignoreSensorIds, params) {
    if (!ignoreSensorIds || ignoreSensorIds.length === 0) return '';

    const ignored = namedIn(prefix, ignoreSensorIds);
    Object.assign(params, ignored.params);
    return ` AND (sensor_id IS NULL OR sensor_id NOT IN (${ignored.sql}))`;
}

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

    // Người không có lượt quẹt nào kể từ mốc -> ẩn hẳn. EXISTS chứ không JOIN: chỉ cần biết
    // "có hay không", JOIN sẽ nhân dòng rồi lại phải DISTINCT.
    if (f.punch_since) {
        where.push(`EXISTS (SELECT 1 FROM dbo.zk_checkinout z
                             WHERE z.zk_userid = e.zk_userid AND z.work_date >= @punchSince)`);
        params.punchSince = f.punch_since;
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
async function listEmployees(f, from, to, page, perPage, ignoreSensorIds = []) {
    const { where, params } = buildWhere(f);

    const clause = orderBy(SORTABLE, f.sort, f.dir, 'e.employee_code', 'e.employee_code');
    const offset = (page - 1) * perPage;

    // Khoảng ngày lọc BÊN TRONG phép gom, không để ở ON: gom cả bảng rồi mới lọc là quét thừa
    // vài triệu dòng cho mỗi lần mở trang.
    const skip = sensorSkip('sk', ignoreSensorIds, params);

    const rows = await db.query(
        db.app(),
        `SELECT e.employee_code, e.full_name, e.dept_code, e.dept_name, e.zk_userid,
                days_present  = COUNT(d.work_date),
                total_minutes = SUM(d.work_minutes),
                days_partial  = SUM(CASE WHEN d.punch_count = 1 THEN 1 ELSE 0 END),
                last_seen     = MAX(d.work_date)
         FROM dbo.hrms_employees e
         LEFT JOIN (
             ${DAILY_AGG}
              WHERE work_date >= @from AND work_date <= @to${skip}
              GROUP BY zk_userid, work_date
         ) d ON d.zk_userid = e.zk_userid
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
async function listDailyByUsers(zkUserIds, from, to, ignoreSensorIds = []) {
    const grid = new Map();
    if (zkUserIds.length === 0) return grid;

    // zk_userid là số lấy từ CSDL -> ép kiểu rồi nội suy, tránh trần 2100 tham số.
    const ids = zkUserIds.map((id) => Number(id)).join(',');
    const params = { from, to };
    const skip = sensorSkip('sk', ignoreSensorIds, params);

    const rows = await db.query(
        db.app(),
        `${DAILY_AGG}
          WHERE zk_userid IN (${ids}) AND work_date >= @from AND work_date <= @to${skip}
          GROUP BY zk_userid, work_date`,
        params,
    );

    for (const row of rows) {
        const punch = toPunch(row);
        if (!grid.has(punch.zk_userid)) grid.set(punch.zk_userid, new Map());
        grid.get(punch.zk_userid).set(punch.work_date, punch);
    }

    return grid;
}

/**
 * Từng lượt quẹt thẻ của một người trong các ngày công đã cho.
 *
 * Lọc theo work_date chứ không theo check_time: máy chấm công đã gom sẵn lượt rạng sáng của ca
 * đêm về ngày công của nó, cắt theo mốc 00:00 sẽ tách đôi một ca. Truyền thêm ngày hôm sau khi
 * cần xem phần đuôi ca đêm nằm ở ngày công kế tiếp.
 *
 * Khoá chính (zk_userid, check_time) là clustered nên lọc theo một người là seek, dù bảng có
 * vài triệu dòng.
 */
async function listPunches(zkUserId, dates, ignoreSensorIds = []) {
    if (!dates || dates.length === 0) return [];

    const list = namedIn('d', dates);
    const params = { uid: Number(zkUserId), ...list.params };

    // Máy không phải máy chấm công (vd. máy chấm cơm) bị loại ngay ở SQL: hiện ra rồi mới bảo
    // người đọc tự bỏ qua thì chẳng khác gì không lọc.
    let skip = '';
    if (ignoreSensorIds.length > 0) {
        const ignored = namedIn('sk', ignoreSensorIds);
        skip = ` AND (sensor_id IS NULL OR sensor_id NOT IN (${ignored.sql}))`;
        Object.assign(params, ignored.params);
    }

    const rows = await db.query(
        db.app(),
        `SELECT work_date, check_time, check_type, sensor_id, device_sn
         FROM dbo.zk_checkinout
         WHERE zk_userid = @uid AND work_date IN (${list.sql})${skip}
         ORDER BY check_time`,
        params,
    );

    return rows.map((r) => ({
        work_date: dateKey(r.work_date),
        check_time: r.check_time,
        check_type: str(r.check_type),
        sensor_id: str(r.sensor_id),
        device_sn: str(r.device_sn),
    }));
}

/** Chi tiết công theo từng ngày của một nhân viên. */
async function listDailyByEmployee(code, from, to, ignoreSensorIds = []) {
    const params = { code, from, to };
    const skip = sensorSkip('sk', ignoreSensorIds, params);

    const rows = await db.query(
        db.app(),
        // Chốt zk_userid ngay trong WHERE thay vì join sau khi gom: gom cả bảng cho một người
        // xem là quét thừa hàng triệu dòng.
        `${DAILY_AGG}
          WHERE zk_userid = (SELECT zk_userid FROM dbo.hrms_employees WHERE employee_code = @code)
            AND work_date >= @from AND work_date <= @to${skip}
          GROUP BY zk_userid, work_date
          ORDER BY work_date DESC`,
        params,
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
    listPunches,
    listDailyByEmployee,
    findEmployeeBrief,
    listDepartments,
};
