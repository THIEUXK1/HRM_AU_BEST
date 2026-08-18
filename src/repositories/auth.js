'use strict';

/**
 * Truy vấn bảng dbo.app_users — tài khoản đăng nhập của riêng ứng dụng.
 * Đây là bảng app_* nên được phép ghi; dữ liệu hrms_* vẫn chỉ đọc.
 */

const db = require('../db');
const { str } = require('./common');

/** Số lần sai mật khẩu liên tiếp trước khi khoá tạm tài khoản. */
const MAX_FAILED = 5;

/** Số phút khoá tài khoản sau khi vượt MAX_FAILED. */
const LOCK_MINUTES = 15;

/** Cột dùng chung cho mọi truy vấn user — không SELECT * để tránh kéo hash đi lung tung ngoài ý muốn. */
const USER_COLUMNS = `id, username, password_hash, full_name, role, is_active,
                      failed_attempts, locked_until, last_login_at`;

function toUser(row) {
    if (!row) return null;

    return {
        id: Number(row.id),
        username: row.username,
        password_hash: str(row.password_hash),
        full_name: str(row.full_name),
        role: str(row.role),
        is_active: Boolean(row.is_active),
        failed_attempts: Number(row.failed_attempts || 0),
        locked_until: row.locked_until,
        last_login_at: row.last_login_at,

        get is_admin() {
            return this.role === 'admin';
        },
        get display_name() {
            return this.full_name || this.username;
        },
    };
}

async function findByUsername(username) {
    return toUser(await db.one(db.app(), `SELECT ${USER_COLUMNS} FROM dbo.app_users WHERE username = @v`, { v: username }));
}

async function findById(id) {
    return toUser(await db.one(db.app(), `SELECT ${USER_COLUMNS} FROM dbo.app_users WHERE id = @v`, { v: id }));
}

/** Ghi nhận một lần sai mật khẩu; đủ ngưỡng thì khoá tạm. */
async function registerFailedLogin(userId) {
    // Hai ngưỡng là hằng số của app, không phải input người dùng — nội suy sau khi ép số.
    // Truyền qua tham số thì driver gửi kiểu nvarchar, DATEADD sẽ báo lỗi kiểu tham số.
    await db.query(
        db.app(),
        `UPDATE dbo.app_users
            SET failed_attempts = failed_attempts + 1,
                locked_until    = CASE WHEN failed_attempts + 1 >= ${Number(MAX_FAILED)}
                                       THEN DATEADD(MINUTE, ${Number(LOCK_MINUTES)}, SYSDATETIME())
                                       ELSE locked_until END
          WHERE id = @id`,
        { id: userId },
    );
}

/** Đăng nhập thành công: xoá bộ đếm sai và ghi mốc thời gian. */
async function registerSuccessfulLogin(userId) {
    await db.query(
        db.app(),
        `UPDATE dbo.app_users
            SET failed_attempts = 0, locked_until = NULL, last_login_at = SYSDATETIME()
          WHERE id = @id`,
        { id: userId },
    );
}

/** Đổi mật khẩu. hash phải là kết quả băm bcrypt, không phải mật khẩu thô. */
async function updatePassword(userId, hash) {
    await db.query(db.app(), 'UPDATE dbo.app_users SET password_hash = @h WHERE id = @id', { h: hash, id: userId });
}

module.exports = {
    MAX_FAILED,
    LOCK_MINUTES,
    findByUsername,
    findById,
    registerFailedLogin,
    registerSuccessfulLogin,
    updatePassword,
};
