package handler

import (
	"io/fs"
	"net/http"

	"hrm_au/internal/repository"
)

// Routes đăng ký toàn bộ đường dẫn. Mỗi route tương ứng một file public/*.php của bản cũ.
func (a *App) Routes(static fs.FS) http.Handler {
	mux := http.NewServeMux()

	// Tài nguyên tĩnh — thay cho thư mục public/assets.
	mux.Handle("GET /assets/", http.StripPrefix("/assets/", http.FileServer(http.FS(static))))

	// Đăng nhập: route duy nhất không cần phiên.
	mux.HandleFunc("/login", a.Login)
	mux.HandleFunc("/logout", a.Logout)

	mux.HandleFunc("/account", a.requireAuth(a.Account))

	mux.HandleFunc("GET /employees", a.requireAuth(a.EmployeesPage))
	mux.HandleFunc("GET /employees/data", a.requireAuthJSON(a.EmployeesData))
	mux.HandleFunc("GET /employee", a.requireAuth(a.EmployeeShow))

	// Các trang chưa chuyển sang Go — xem TODO ở .claude/plans/00-context-memory.md.
	for _, path := range []string{"/attendance", "/timesheet", "/daily-grid", "/sync-logs"} {
		mux.HandleFunc("GET "+path, a.requireAuth(a.NotPorted))
	}
	mux.HandleFunc("GET /access-logs", a.requireAuth(a.requireAdmin(a.NotPorted)))

	// "/" bắt mọi đường dẫn còn lại nên phải tự phân biệt trang chủ với 404.
	// Không gắn method: ServeMux từ chối đăng ký "GET /" cạnh các pattern nhận mọi method.
	mux.HandleFunc("/", a.requireAuth(a.Home))

	return mux
}

// Home là trang tổng quan; đường dẫn lạ rơi vào đây thì trả 404.
func (a *App) Home(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
	if r.URL.Path != "/" {
		data := a.baseData(r, user, "Không tìm thấy trang", "")
		data["Message"] = "Đường dẫn không tồn tại."
		a.View.RenderPage(w, http.StatusNotFound, "errors/message", data)
		return nil, ""
	}
	return a.NotPorted(w, r, user)
}

// NotPorted hiển thị thông báo cho trang chưa được chuyển từ PHP sang Go.
func (a *App) NotPorted(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
	data := a.baseData(r, user, "Đang chuyển sang Go", "")
	data["Message"] = "Trang này chưa được chuyển từ PHP sang Go. Tạm thời dùng bản PHP cũ trên Laragon."
	a.View.RenderPage(w, http.StatusOK, "errors/message", data)
	return nil, ""
}
