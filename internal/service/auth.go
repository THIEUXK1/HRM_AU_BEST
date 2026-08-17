// Package service chuẩn hoá tham số và điều phối repository. Không in HTML.
package service

import (
	"errors"
	"fmt"
	"net/http"
	"strings"
	"time"

	"golang.org/x/crypto/bcrypt"

	"hrm_au/internal/repository"
	"hrm_au/internal/session"
)

// Auth gom xác thực và ghi nhật ký truy cập.
type Auth struct {
	users    *repository.AuthRepo
	logs     *repository.AccessLogRepo
	sessions *session.Store
}

func NewAuth(users *repository.AuthRepo, logs *repository.AccessLogRepo, sessions *session.Store) *Auth {
	return &Auth{users: users, logs: logs, sessions: sessions}
}

// Sessions cho tầng handler dùng lại store (CSRF, đăng xuất).
func (a *Auth) Sessions() *session.Store {
	return a.sessions
}

// CurrentUser trả về người đang đăng nhập, hoặc nil.
// Đọc lại từ CSDL mỗi request để việc khoá tài khoản có hiệu lực ngay.
func (a *Auth) CurrentUser(w http.ResponseWriter, r *http.Request) *repository.User {
	sess := a.sessions.Get(r)
	if sess == nil || sess.UserID == 0 {
		return nil
	}

	user, err := a.users.FindByID(sess.UserID)
	if err != nil || user == nil || !user.IsActive {
		a.sessions.Destroy(w, r)
		return nil
	}

	user.PasswordHash = "" // không để hash đi kèm ra tầng view
	return user
}

// ErrLoginFailed là thông báo cố ý mơ hồ: không tiết lộ tài khoản nào có thật.
var ErrLoginFailed = errors.New("Tên đăng nhập hoặc mật khẩu không đúng.")

// Login kiểm tra mật khẩu và mở phiên.
func (a *Auth) Login(w http.ResponseWriter, r *http.Request, username, password string) (*repository.User, error) {
	user, err := a.users.FindByUsername(username)
	if err != nil {
		return nil, fmt.Errorf("không đọc được tài khoản: %w", err)
	}

	if user == nil || !user.IsActive {
		// Vẫn tốn thời gian băm để không lộ tài khoản tồn tại qua chênh lệch thời gian phản hồi.
		// Hash giả nhưng hợp lệ — hash sai định dạng sẽ trả lỗi ngay, mất tác dụng cân bằng.
		bcrypt.CompareHashAndPassword(
			[]byte("$2a$10$Ti450mCG8E0bjW9Qka1hDOuFu/pK3LyK5kq0Ed2noltZuKoYfN8ue"), []byte(password))
		a.Log(r, nil, "login_failed", username, "", nil)
		return nil, ErrLoginFailed
	}

	if user.LockedUntil != nil && user.LockedUntil.After(time.Now()) {
		a.Log(r, &user.ID, "login_failed", username, "", nil)
		return nil, fmt.Errorf(
			"Tài khoản đang bị khoá tạm do nhập sai nhiều lần. Thử lại sau %d phút.",
			repository.AuthLockMinutes)
	}

	if err := comparePassword(user.PasswordHash, password); err != nil {
		a.users.RegisterFailedLogin(user.ID)
		a.Log(r, &user.ID, "login_failed", username, "", nil)
		return nil, ErrLoginFailed
	}

	// Cấp session id mới ngay khi đổi quyền — chống session fixation.
	a.sessions.Start(w, r, user.ID)
	a.users.RegisterSuccessfulLogin(user.ID)
	a.Log(r, &user.ID, "login", user.Username, "", nil)

	user.PasswordHash = ""
	return user, nil
}

// Logout ghi nhật ký rồi xoá phiên.
func (a *Auth) Logout(w http.ResponseWriter, r *http.Request) {
	if user := a.CurrentUser(w, r); user != nil {
		a.Log(r, &user.ID, "logout", user.Username, "", nil)
	}
	a.sessions.Destroy(w, r)
}

// ChangePassword đổi mật khẩu sau khi kiểm tra mật khẩu hiện tại.
func (a *Auth) ChangePassword(userID int64, current, next string) error {
	user, err := a.users.FindByID(userID)
	if err != nil || user == nil {
		return errors.New("Không đọc được tài khoản.")
	}

	if err := comparePassword(user.PasswordHash, current); err != nil {
		return errors.New("Mật khẩu hiện tại không đúng.")
	}

	if len([]rune(next)) < 10 {
		return errors.New("Mật khẩu mới phải có ít nhất 10 ký tự.")
	}

	if next == current {
		return errors.New("Mật khẩu mới phải khác mật khẩu hiện tại.")
	}

	hash, err := bcrypt.GenerateFromPassword([]byte(next), bcrypt.DefaultCost)
	if err != nil {
		return errors.New("Không băm được mật khẩu mới.")
	}

	return a.users.UpdatePassword(userID, string(hash))
}

// comparePassword kiểm tra mật khẩu với hash bcrypt.
//
// PHP password_hash() sinh hash mang nhãn "$2y$"; thư viện bcrypt của Go sinh "$2a$".
// Hai nhãn cùng một thuật toán nên chỉ cần đổi nhãn trước khi so sánh — nhờ vậy tài khoản
// tạo từ bản PHP vẫn đăng nhập được sau khi chuyển sang Go.
func comparePassword(hash, password string) error {
	hash = strings.Replace(hash, "$2y$", "$2a$", 1)
	return bcrypt.CompareHashAndPassword([]byte(hash), []byte(password))
}

// Log ghi một dòng nhật ký truy cập.
//
// Lỗi ghi log KHÔNG được làm hỏng trang đang xem -> nuốt lỗi. Đổi lại, nếu CSDL trục trặc
// thì nhật ký có thể thủng; đó là đánh đổi có chủ ý, không phải bỏ sót.
func (a *Auth) Log(r *http.Request, userID *int64, action, username, targetCode string, rowCount *int) {
	page := strings.Trim(r.URL.Path, "/")
	if page == "" {
		page = "index"
	}

	// Xem hồ sơ một người là hành vi nhạy cảm nhất trong app — bắt tự động mã đang mở.
	if targetCode == "" {
		targetCode = r.URL.Query().Get("code")
	}

	a.logs.Insert(repository.AccessLog{
		UserID:      userID,
		Username:    cut(username, 64),
		Action:      action,
		Page:        cut(page, 64),
		QueryString: cut(r.URL.RawQuery, 512),
		TargetCode:  cut(targetCode, 32),
		RowCount:    rowCount,
		IP:          cut(clientIP(r), 45),
		UserAgent:   cut(r.UserAgent(), 256),
	})
}

// clientIP lấy IP người gọi. Chỉ đọc RemoteAddr: header X-Forwarded-* giả mạo được, mà app chạy trong LAN.
func clientIP(r *http.Request) string {
	addr := r.RemoteAddr
	if i := strings.LastIndex(addr, ":"); i > 0 {
		return addr[:i]
	}
	return addr
}

// cut cắt chuỗi cho vừa độ dài cột, giữ nguyên ký tự tiếng Việt.
func cut(value string, max int) string {
	runes := []rune(value)
	if len(runes) <= max {
		return value
	}
	return string(runes[:max])
}
