'use strict';

/**
 * Truy vấn bảng dbo.hrms_employees (dữ liệu đồng bộ từ HRMS). CHỈ ĐỌC.
 *
 * Mọi giá trị đi qua tham số @tên; chỉ nội suy tên cột lấy từ whitelist và số đã ép int.
 */

const db = require('../db');
const { namedIn, orderBy, str } = require('./common');

/** Các cột được phép sắp xếp — chặn SQL injection qua tham số sort. */
const SORTABLE = {
    employee_code: 'employee_code',
    full_name: 'full_name',
    dept_name: 'dept_name',
    job_name: 'job_name',
    hire_date: 'hire_date',
    zk_userid: 'zk_userid',
};

/** Dựng mệnh đề WHERE + tham số từ bộ lọc. */
function buildWhere(f) {
    const where = [];
    const params = {};

    // Phạm vi công ty
    if (f.ltd) {
        where.push('ltd_id = @ltd');
        params.ltd = f.ltd;
    } else if (f.vn_only && f.vn_ltd_ids.length > 0) {
        const vn = namedIn('vn', f.vn_ltd_ids);
        where.push(`ltd_id IN (${vn.sql})`);
        Object.assign(params, vn.params);
    }

    // Trạng thái
    if (!f.status || f.status === 'active') {
        where.push('is_active = 1');
    } else if (f.status === 'inactive') {
        where.push('is_active = 0');
    }

    // Phòng ban
    if (f.dept) {
        where.push('dept_code = @dept');
        params.dept = f.dept;
    }

    // Tìm theo mã hoặc tên — driver cho tái dùng @q nên không phải tách ba tham số.
    if (f.q) {
        where.push('(employee_code LIKE @q OR full_name LIKE @q OR full_name_en LIKE @q)');
        params.q = `%${f.q}%`;
    }

    return { where: where.length ? 'WHERE ' + where.join(' AND ') : '', params };
}

async function count(f) {
    const { where, params } = buildWhere(f);
    return Number(await db.scalar(db.app(), `SELECT COUNT(*) FROM dbo.hrms_employees ${where}`, params, 0));
}

async function list(f, page, perPage) {
    const { where, params } = buildWhere(f);

    const clause = orderBy(SORTABLE, f.sort, f.dir, 'employee_code', 'employee_code');
    const offset = (page - 1) * perPage;

    // clause lấy từ whitelist, offset/perPage đã ép số -> an toàn khi nội suy.
    const rows = await db.query(
        db.app(),
        `SELECT employee_code, full_name, full_name_en, gender,
                ltd_id, ltd_name, ltd_name_en,
                dept_code, dept_name, job_name, hire_date, is_active, zk_userid
         FROM dbo.hrms_employees
         ${where}
         ORDER BY ${clause}
         OFFSET ${Number(offset)} ROWS FETCH NEXT ${Number(perPage)} ROWS ONLY`,
        params,
    );

    return rows.map((r) => ({
        employee_code: r.employee_code,
        full_name: str(r.full_name),
        full_name_en: str(r.full_name_en),
        gender: str(r.gender),
        ltd_id: str(r.ltd_id),
        ltd_name: str(r.ltd_name),
        ltd_name_en: str(r.ltd_name_en),
        dept_code: str(r.dept_code),
        dept_name: str(r.dept_name),
        job_name: str(r.job_name),
        hire_date: r.hire_date,
        is_active: Boolean(r.is_active),
        zk_userid: r.zk_userid,
    }));
}

/** Hồ sơ đầy đủ, hoặc null khi không có mã đó. */
async function find(code) {
    const row = await db.one(
        db.app(),
        `SELECT employee_code, full_name, full_name_en, gender,
                ltd_id, ltd_name, ltd_name_en,
                dept_code, dept_name, job_name, job_grade_code,
                factory, workshop, workline, shift_code, card_no,
                hire_date, termination_date, is_active, zk_userid,
                first_synced_at, last_synced_at
         FROM dbo.hrms_employees WHERE employee_code = @code`,
        { code },
    );

    if (!row) return null;

    return {
        employee_code: row.employee_code,
        full_name: str(row.full_name),
        full_name_en: str(row.full_name_en),
        gender: str(row.gender),
        ltd_id: str(row.ltd_id),
        ltd_name: str(row.ltd_name),
        ltd_name_en: str(row.ltd_name_en),
        dept_code: str(row.dept_code),
        dept_name: str(row.dept_name),
        job_name: str(row.job_name),
        job_grade_code: str(row.job_grade_code),
        factory: str(row.factory),
        workshop: str(row.workshop),
        workline: str(row.workline),
        shift_code: str(row.shift_code),
        card_no: str(row.card_no),
        hire_date: row.hire_date,
        termination_date: row.termination_date,
        is_active: Boolean(row.is_active),
        zk_userid: row.zk_userid,
        first_synced_at: row.first_synced_at,
        last_synced_at: row.last_synced_at,
    };
}

/** Danh sách pháp nhân kèm số nhân viên đang làm việc. */
async function listCompanies(vnOnly, vnLtdIds) {
    let where = 'WHERE is_active = 1 AND ltd_id IS NOT NULL';
    const params = {};

    if (vnOnly && vnLtdIds.length > 0) {
        const vn = namedIn('vn', vnLtdIds);
        where += ` AND ltd_id IN (${vn.sql})`;
        Object.assign(params, vn.params);
    }

    const rows = await db.query(
        db.app(),
        `SELECT ltd_id, MAX(ltd_name) AS ltd_name, MAX(ltd_name_en) AS ltd_name_en, COUNT(*) AS total
         FROM dbo.hrms_employees ${where}
         GROUP BY ltd_id ORDER BY COUNT(*) DESC`,
        params,
    );

    return rows.map((r) => ({
        ltd_id: r.ltd_id,
        ltd_name: str(r.ltd_name),
        ltd_name_en: str(r.ltd_name_en),
        total: Number(r.total),
    }));
}

/**
 * Phòng ban trong phạm vi đang lọc — để đổ vào dropdown.
 * Chỉ giữ phần phạm vi: dropdown không được co lại theo từ khoá tìm kiếm.
 */
async function listDepartments(f) {
    const scope = { ltd: f.ltd, vn_only: f.vn_only, status: 'active', vn_ltd_ids: f.vn_ltd_ids, q: '', dept: '' };
    const { where, params } = buildWhere(scope);

    // Loại cả NULL lẫn chuỗi rỗng: mã rỗng không phải một phòng ban, mà option value="" của nó
    // trùng giá trị với mục "— Tất cả —" nên trình duyệt hiện nhầm mục đó khi không lọc.
    const empty = "dept_code IS NOT NULL AND LTRIM(RTRIM(dept_code)) <> ''";
    const clause = where ? `${where} AND ${empty}` : `WHERE ${empty}`;

    const rows = await db.query(
        db.app(),
        `SELECT dept_code, MAX(dept_name) AS dept_name, COUNT(*) AS total
         FROM dbo.hrms_employees ${clause}
         GROUP BY dept_code ORDER BY COUNT(*) DESC`,
        params,
    );

    return rows.map((r) => ({ dept_code: r.dept_code, dept_name: str(r.dept_name), total: Number(r.total) }));
}

/** Số liệu tổng quan cho trang chủ. */
async function dashboardStats(vnLtdIds) {
    if (vnLtdIds.length === 0) {
        throw new Error('danh sách pháp nhân Việt Nam đang rỗng');
    }

    const vn = namedIn('vn', vnLtdIds);

    const row = await db.one(
        db.app(),
        `SELECT
            SUM(CASE WHEN is_active = 1 AND ltd_id IN (${vn.sql}) THEN 1 ELSE 0 END) AS vn_active,
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END)                           AS all_active,
            SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END)                           AS inactive,
            COUNT(*)                                                                 AS total
         FROM dbo.hrms_employees`,
        vn.params,
    );

    const vnDepartments = await db.scalar(
        db.app(),
        `SELECT COUNT(DISTINCT dept_code) FROM dbo.hrms_employees
         WHERE is_active = 1 AND dept_code IS NOT NULL AND ltd_id IN (${vn.sql})`,
        vn.params,
        0,
    );

    return {
        vn_active: Number(row.vn_active || 0),
        all_active: Number(row.all_active || 0),
        inactive: Number(row.inactive || 0),
        total: Number(row.total || 0),
        vn_departments: Number(vnDepartments),
    };
}

/** Lịch sử các lần chạy job đồng bộ. */
async function listSyncLogs(limit = 30) {
    const top = Math.max(1, Math.min(200, Number(limit)));

    // TOP không nhận tham số ở mọi vị trí — top đã kẹp trong [1,200] nên nội suy an toàn.
    const rows = await db.query(
        db.app(),
        `SELECT TOP ${top} id, started_at, finished_at, source_rows,
                rows_inserted, rows_updated, rows_deactivated, status, error_message
         FROM dbo.hrms_employee_sync_logs ORDER BY id DESC`,
    );

    return rows.map((r) => ({
        id: Number(r.id),
        started_at: r.started_at,
        finished_at: r.finished_at,
        source_rows: r.source_rows,
        rows_inserted: r.rows_inserted,
        rows_updated: r.rows_updated,
        rows_deactivated: r.rows_deactivated,
        status: str(r.status),
        error_message: str(r.error_message),
    }));
}

module.exports = {
    SORTABLE,
    buildWhere,
    count,
    list,
    find,
    listCompanies,
    listDepartments,
    dashboardStats,
    listSyncLogs,
};
