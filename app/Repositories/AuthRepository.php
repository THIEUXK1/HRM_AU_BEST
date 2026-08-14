<?php
declare(strict_types=1);

/**
 * Truy vấn bảng dbo.app_users — tài khoản đăng nhập của riêng ứng dụng.
 * Đây là bảng app_* nên được phép ghi; dữ liệu hrms_* vẫn chỉ đọc.
 */

/** Số lần sai mật khẩu liên tiếp trước khi khoá tạm tài khoản. */
const AUTH_MAX_FAILED = 5;

/** Số phút khoá tài khoản sau khi vượt AUTH_MAX_FAILED. */
const AUTH_LOCK_MINUTES = 15;

/** Cột dùng chung cho mọi truy vấn user — không SELECT * để tránh kéo hash đi lung tung ngoài ý muốn. */
const AUTH_USER_COLS = 'id, username, password_hash, full_name, role, is_active,
                        failed_attempts, locked_until, last_login_at';

function findUserByUsername(string $username): ?array
{
    $stmt = db()->prepare('SELECT ' . AUTH_USER_COLS . ' FROM dbo.app_users WHERE username = :u');
    $stmt->execute([':u' => $username]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function findUserById(int $id): ?array
{
    $stmt = db()->prepare('SELECT ' . AUTH_USER_COLS . ' FROM dbo.app_users WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Ghi nhận một lần sai mật khẩu; đủ ngưỡng thì khoá tạm. */
function registerFailedLogin(int $userId): void
{
    // Hai ngưỡng là hằng số của app, không phải input người dùng — nội suy sau khi ép (int).
    // Truyền qua placeholder thì pdo_sqlsrv gửi kiểu nvarchar, DATEADD sẽ báo lỗi kiểu tham số.
    $max  = (int) AUTH_MAX_FAILED;
    $mins = (int) AUTH_LOCK_MINUTES;

    $stmt = db()->prepare(
        "UPDATE dbo.app_users
            SET failed_attempts = failed_attempts + 1,
                locked_until    = CASE WHEN failed_attempts + 1 >= {$max}
                                       THEN DATEADD(MINUTE, {$mins}, SYSDATETIME())
                                       ELSE locked_until END
          WHERE id = :id"
    );
    $stmt->execute([':id' => $userId]);
}

/** Đăng nhập thành công: xoá bộ đếm sai và ghi mốc thời gian. */
function registerSuccessfulLogin(int $userId): void
{
    $stmt = db()->prepare(
        'UPDATE dbo.app_users
            SET failed_attempts = 0, locked_until = NULL, last_login_at = SYSDATETIME()
          WHERE id = :id'
    );
    $stmt->execute([':id' => $userId]);
}

/** Đổi mật khẩu. $hash phải là kết quả của password_hash(), không phải mật khẩu thô. */
function updateUserPassword(int $userId, string $hash): void
{
    $stmt = db()->prepare('UPDATE dbo.app_users SET password_hash = :h WHERE id = :id');
    $stmt->execute([':h' => $hash, ':id' => $userId]);
}
