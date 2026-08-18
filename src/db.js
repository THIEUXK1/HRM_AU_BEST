'use strict';

/**
 * Hạ tầng kết nối CSDL. Không chứa truy vấn nghiệp vụ — chỗ đó là src/repositories/.
 *
 * Dùng hai pool riêng cho HRM_AU2 và HRMS thay vì gọi chéo "HRMS.dbo.…" từ một kết nối, vì hai
 * CSDL khác collation (Chinese_PRC_CI_AS vs SQL_Latin1_General_CP1_CI_AS) — gọi chéo bắt buộc
 * phải chèn COLLATE vào mọi phép so sánh chuỗi, vừa rối vừa làm mất index.
 */

const sql = require('mssql');

let appPool = null;
let hrmsPool = null;

function poolConfig(dbCfg, database) {
    return {
        server: dbCfg.host,
        database,
        user: dbCfg.username,
        password: dbCfg.password,
        options: {
            encrypt: true,
            trustServerCertificate: true,

            // BẮT BUỘC. Cột datetime của SQL Server không mang múi giờ; mặc định tedious diễn
            // giải chúng là UTC, nên 07:30 đọc ra thành 07:30Z = 14:30 giờ Việt Nam. Toàn bộ
            // phép đối chiếu giờ quẹt với khung ca (dựng theo giờ địa phương) sẽ lệch đúng 7
            // tiếng: gần như mọi ngày thành "đi trễ", giờ công tụt gần về 0 mà bảng vẫn hiện
            // ra số liệu trông hợp lý.
            useUTC: false,
        },
        // App chạy trong LAN cho vài chục người dùng — pool nhỏ là đủ, tránh giữ nhiều kết nối
        // rỗi trên server.
        pool: { max: 20, min: 0, idleTimeoutMillis: 30000 },
        requestTimeout: 60000,
    };
}

/** Mở cả hai pool. Gọi một lần lúc khởi động. */
async function connect(dbCfg) {
    appPool = await new sql.ConnectionPool(poolConfig(dbCfg, dbCfg.database)).connect();
    hrmsPool = await new sql.ConnectionPool(poolConfig(dbCfg, dbCfg.hrms_database)).connect();
}

/** Đóng mọi kết nối. Gọi khi tiến trình kết thúc. */
async function close() {
    if (appPool) await appPool.close();
    if (hrmsPool) await hrmsPool.close();
    appPool = hrmsPool = null;
}

function app() {
    if (!appPool) throw new Error('Chưa mở kết nối HRM_AU2 — gọi db.connect() trước');
    return appPool;
}

function hrms() {
    if (!hrmsPool) throw new Error('Chưa mở kết nối HRMS — gọi db.connect() trước');
    return hrmsPool;
}

/**
 * Chạy truy vấn và trả về danh sách dòng.
 *
 * params là object { tên: giá_trị } tương ứng với @tên trong câu lệnh. Driver mssql cho phép
 * DÙNG LẠI một tham số nhiều lần trong cùng câu lệnh (khác pdo_sqlsrv của bản PHP) — nhờ vậy
 * ba vế LIKE chỉ cần một @q.
 */
async function query(pool, text, params = {}) {
    const request = pool.request();
    for (const [name, value] of Object.entries(params)) {
        request.input(name, value);
    }
    const result = await request.query(text);
    return result.recordset || [];
}

/** Giá trị ô đầu tiên của dòng đầu tiên. */
async function scalar(pool, text, params = {}, fallback = null) {
    const rows = await query(pool, text, params);
    if (rows.length === 0) return fallback;
    const first = Object.values(rows[0])[0];
    return first === null || first === undefined ? fallback : first;
}

/** Dòng đầu tiên, hoặc null. */
async function one(pool, text, params = {}) {
    const rows = await query(pool, text, params);
    return rows.length > 0 ? rows[0] : null;
}

module.exports = { connect, close, app, hrms, query, scalar, one, sql };
