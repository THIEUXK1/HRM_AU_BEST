package repository

import (
	"database/sql"
	"fmt"
	"time"
)

// AuthMaxFailed là số lần sai mật khẩu liên tiếp trước khi khoá tạm tài khoản.
const AuthMaxFailed = 5

// AuthLockMinutes là số phút khoá tài khoản sau khi vượt AuthMaxFailed.
const AuthLockMinutes = 15

// User là một tài khoản đăng nhập trong dbo.app_users.
type User struct {
	ID             int64
	Username       string
	PasswordHash   string
	FullName       string
	Role           string
	IsActive       bool
	FailedAttempts int
	LockedUntil    *time.Time
	LastLoginAt    *time.Time
}

// IsAdmin cho biết tài khoản có quyền quản trị không.
func (u *User) IsAdmin() bool {
	return u != nil && u.Role == "admin"
}

// DisplayName là tên hiển thị trên thanh tiêu đề.
func (u *User) DisplayName() string {
	if u.FullName != "" {
		return u.FullName
	}
	return u.Username
}

// AuthRepo đọc/ghi bảng dbo.app_users — tài khoản đăng nhập của riêng ứng dụng.
// Đây là bảng app_* nên được phép ghi; dữ liệu hrms_* vẫn chỉ đọc.
type AuthRepo struct {
	db *sql.DB
}

func NewAuthRepo(db *sql.DB) *AuthRepo {
	return &AuthRepo{db: db}
}

// authUserCols là cột dùng chung cho mọi truy vấn user — không SELECT * để tránh kéo hash đi lung tung ngoài ý muốn.
const authUserCols = `id, username, password_hash, full_name, role, is_active,
                      failed_attempts, locked_until, last_login_at`

func (r *AuthRepo) FindByUsername(username string) (*User, error) {
	return r.scanOne("SELECT "+authUserCols+" FROM dbo.app_users WHERE username = @v", username)
}

func (r *AuthRepo) FindByID(id int64) (*User, error) {
	return r.scanOne("SELECT "+authUserCols+" FROM dbo.app_users WHERE id = @v", id)
}

func (r *AuthRepo) scanOne(query string, value any) (*User, error) {
	var u User
	var fullName, role sql.NullString
	var locked, lastLogin sql.NullTime

	err := r.db.QueryRow(query, sql.Named("v", value)).Scan(
		&u.ID, &u.Username, &u.PasswordHash, &fullName, &role, &u.IsActive,
		&u.FailedAttempts, &locked, &lastLogin,
	)
	if err == sql.ErrNoRows {
		return nil, nil
	}
	if err != nil {
		return nil, err
	}

	u.FullName, u.Role = fullName.String, role.String
	u.LockedUntil, u.LastLoginAt = nullTime(locked), nullTime(lastLogin)
	return &u, nil
}

// RegisterFailedLogin ghi nhận một lần sai mật khẩu; đủ ngưỡng thì khoá tạm.
func (r *AuthRepo) RegisterFailedLogin(userID int64) error {
	// Hai ngưỡng là hằng số của app, không phải input người dùng — nội suy trực tiếp.
	// Truyền qua tham số thì driver gửi kiểu nvarchar, DATEADD sẽ báo lỗi kiểu tham số.
	q := fmt.Sprintf(`UPDATE dbo.app_users
	        SET failed_attempts = failed_attempts + 1,
	            locked_until    = CASE WHEN failed_attempts + 1 >= %d
	                                   THEN DATEADD(MINUTE, %d, SYSDATETIME())
	                                   ELSE locked_until END
	      WHERE id = @id`, AuthMaxFailed, AuthLockMinutes)

	_, err := r.db.Exec(q, sql.Named("id", userID))
	return err
}

// RegisterSuccessfulLogin xoá bộ đếm sai và ghi mốc thời gian.
func (r *AuthRepo) RegisterSuccessfulLogin(userID int64) error {
	_, err := r.db.Exec(
		`UPDATE dbo.app_users
		    SET failed_attempts = 0, locked_until = NULL, last_login_at = SYSDATETIME()
		  WHERE id = @id`, sql.Named("id", userID))
	return err
}

// UpdatePassword đổi mật khẩu. hash phải là kết quả băm bcrypt, không phải mật khẩu thô.
func (r *AuthRepo) UpdatePassword(userID int64, hash string) error {
	_, err := r.db.Exec(
		"UPDATE dbo.app_users SET password_hash = @h WHERE id = @id",
		sql.Named("h", hash), sql.Named("id", userID))
	return err
}
