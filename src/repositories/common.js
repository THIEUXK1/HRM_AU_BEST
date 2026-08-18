'use strict';

/** Mảnh dùng chung giữa các repository: ORDER BY an toàn, danh sách IN, định dạng ngày. */

/** Định dạng khoá ngày dùng thống nhất trong mọi map dữ liệu công. */
function dateKey(value) {
    if (!value) return '';
    const d = value instanceof Date ? value : new Date(value);
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${d.getFullYear()}-${month}-${day}`;
}

/** Khoá kỳ 'YYYY-MM' của một giá trị ngày. */
function monthKey(value) {
    const key = dateKey(value);
    return key ? key.slice(0, 7) : '';
}

/**
 * Dựng mệnh đề ORDER BY đã kiểm qua whitelist.
 *
 * Tên cột không tham số hoá được nên phải tra bảng cho phép; chỉ thêm cột phụ khi khác cột
 * chính vì SQL Server cấm lặp cột trong ORDER BY.
 */
function orderBy(sortable, key, direction, fallback, tieBreak) {
    const column = sortable[key] || fallback;
    const dir = String(direction || '').toLowerCase() === 'desc' ? 'DESC' : 'ASC';

    let clause = `${column} ${dir}`;
    if (column !== tieBreak) {
        clause += `, ${tieBreak} ASC`;
    }
    return clause;
}

/**
 * Sinh danh sách placeholder có tên cho mệnh đề IN, kèm tham số tương ứng.
 * Trả { sql: '@vn0,@vn1', params: { vn0: '30', vn1: '32' } }.
 */
function namedIn(prefix, values) {
    const names = [];
    const params = {};

    values.forEach((value, i) => {
        const name = `${prefix}${i}`;
        names.push('@' + name);
        params[name] = value;
    });

    return { sql: names.join(','), params };
}

/** Cắt danh sách thành từng mẻ — SQL Server chỉ nhận 2100 tham số mỗi câu lệnh. */
function chunk(values, size) {
    const out = [];
    for (let i = 0; i < values.length; i += size) {
        out.push(values.slice(i, i + size));
    }
    return out;
}

/** Chuỗi rỗng thay cho null — tầng view chỉ cần biết "có hay không có". */
function str(value) {
    return value === null || value === undefined ? '' : String(value);
}

module.exports = { dateKey, monthKey, orderBy, namedIn, chunk, str };
