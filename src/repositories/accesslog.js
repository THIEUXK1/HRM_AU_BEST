'use strict';

/**
 * Truy vấn bảng dbo.app_access_logs — nhật ký "ai xem dữ liệu của ai".
 *
 * Bảng APPEND-ONLY: chỉ INSERT và SELECT. Không có hàm sửa/xoá ở đây và login hrm_au_app
 * cũng bị DENY UPDATE/DELETE ở cấp CSDL — nhật ký là bằng chứng vận hành, sửa được thì
 * không còn giá trị.
 */

const db = require('../db');
const { orderBy, str } = require('./common');

/** Cột được phép sắp xếp ở trang nhật ký. */
const SORTABLE = {
    occurred_at: 'occurred_at',
    username: 'username',
    action: 'action',
    page: 'page',
    target_code: 'target_code',
    row_count: 'row_count',
    ip: 'ip',
};

/** Chuỗi rỗng thành NULL — cột nhật ký để NULL khi không có dữ liệu, không phải ''. */
function nullIfEmpty(value) {
    return value ? value : null;
}

/** Ghi một dòng nhật ký. Mọi trường đã được cắt độ dài ở tầng service. */
async function insert(entry) {
    await db.query(
        db.app(),
        `INSERT INTO dbo.app_access_logs
              (user_id, username, action, page, query_string, target_code, row_count, ip, user_agent)
         VALUES (@uid, @uname, @action, @page, @qs, @target, @rows, @ip, @ua)`,
        {
            uid: entry.user_id === undefined ? null : entry.user_id,
            uname: nullIfEmpty(entry.username),
            action: entry.action,
            page: nullIfEmpty(entry.page),
            qs: nullIfEmpty(entry.query_string),
            target: nullIfEmpty(entry.target_code),
            rows: entry.row_count === undefined ? null : entry.row_count,
            ip: nullIfEmpty(entry.ip),
            ua: nullIfEmpty(entry.user_agent),
        },
    );
}

/** Dựng WHERE + tham số cho trang nhật ký. */
function buildWhere(f) {
    const where = [];
    const params = {};

    if (f.user) {
        where.push('username = @user');
        params.user = f.user;
    }

    if (f.action) {
        where.push('action = @action');
        params.action = f.action;
    }

    // Lọc theo ngày (bao gồm cả ngày kết thúc — nên so với đầu ngày hôm sau).
    if (f.from) {
        where.push('occurred_at >= @from');
        params.from = f.from + ' 00:00:00';
    }
    if (f.to) {
        where.push('occurred_at < DATEADD(DAY, 1, CAST(@to AS date))');
        params.to = f.to;
    }

    // Tìm tự do: mã nhân viên bị xem, tên trang, hoặc IP.
    if (f.q) {
        where.push('(target_code LIKE @q OR page LIKE @q OR ip LIKE @q)');
        params.q = `%${f.q}%`;
    }

    return { where: where.length ? 'WHERE ' + where.join(' AND ') : '', params };
}

async function count(f) {
    const { where, params } = buildWhere(f);
    return Number(await db.scalar(db.app(), `SELECT COUNT(*) FROM dbo.app_access_logs ${where}`, params, 0));
}

async function list(f, page, perPage) {
    const { where, params } = buildWhere(f);

    const clause = orderBy(SORTABLE, f.sort, f.dir || 'desc', 'occurred_at', 'id');
    const offset = (page - 1) * perPage;

    const rows = await db.query(
        db.app(),
        `SELECT id, occurred_at, username, action, page, query_string,
                target_code, row_count, ip, user_agent
         FROM dbo.app_access_logs
         ${where}
         ORDER BY ${clause}
         OFFSET ${Number(offset)} ROWS FETCH NEXT ${Number(perPage)} ROWS ONLY`,
        params,
    );

    return rows.map((r) => ({
        id: Number(r.id),
        occurred_at: r.occurred_at,
        username: str(r.username),
        action: str(r.action),
        page: str(r.page),
        query_string: str(r.query_string),
        target_code: str(r.target_code),
        row_count: r.row_count === null ? null : Number(r.row_count),
        ip: str(r.ip),
        user_agent: str(r.user_agent),
    }));
}

/** Tài khoản đã từng xuất hiện trong nhật ký — đổ vào dropdown lọc. */
async function listUsernames() {
    const rows = await db.query(
        db.app(),
        `SELECT DISTINCT username FROM dbo.app_access_logs
          WHERE username IS NOT NULL ORDER BY username`,
    );
    return rows.map((r) => r.username);
}

module.exports = { SORTABLE, insert, buildWhere, count, list, listUsernames };
