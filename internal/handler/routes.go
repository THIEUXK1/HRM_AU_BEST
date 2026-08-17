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

	mux.HandleFunc("GET /attendance", a.requireAuth(a.AttendancePage))
	mux.HandleFunc("GET /attendance/data", a.requireAuthJSON(a.AttendanceData))

	mux.HandleFunc("GET /timesheet", a.requireAuth(a.TimesheetPage))
	mux.HandleFunc("GET /timesheet/data", a.requireAuthJSON(a.TimesheetData))

	mux.HandleFunc("GET /daily-grid", a.requireAuth(a.DailyGridPage))
	mux.HandleFunc("GET /daily-grid/data", a.requireAuthJSON(a.DailyGridData))

	mux.HandleFunc("GET /sync-logs", a.requireAuth(a.SyncLogs))

	// Nhật ký truy cập chứa dấu vết của mọi người dùng -> chỉ quản trị viên.
	mux.HandleFunc("GET /access-logs", a.requireAuth(a.requireAdmin(a.AccessLogsPage)))
	mux.HandleFunc("GET /access-logs/data", a.requireAuthJSON(a.requireAdminJSON(a.AccessLogsData)))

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
	return a.Dashboard(w, r, user)
}
