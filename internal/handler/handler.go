// Package handler là tầng controller mỏng: nhận tham số HTTP, gọi service, giao cho view.
// Không viết SQL, không in HTML trực tiếp.
package handler

import (
	"net/http"

	"hrm_au/internal/config"
	"hrm_au/internal/repository"
	"hrm_au/internal/service"
	"hrm_au/internal/view"
)

// App gom mọi phụ thuộc của tầng handler.
type App struct {
	Cfg  config.Config
	View *view.Renderer

	Auth           *service.Auth
	Employees      *service.Employees
	Attendance     *service.Attendance
	ShiftTimesheet *service.ShiftTimesheet
	AccessLogs     *service.AccessLogs

	EmpRepo *repository.EmployeeRepo
}

// menuItem là một mục trên thanh điều hướng.
type menuItem struct {
	Path  string
	Label string
	Icon  string
	Admin bool // chỉ quản trị viên thấy
}

// menu là thanh điều hướng dùng chung mọi trang.
// Nhật ký truy cập chứa dấu vết của mọi người dùng -> chỉ quản trị viên thấy mục đó.
var menu = []menuItem{
	{"/", "Tổng quan", "▦", false},
	{"/employees", "Danh sách nhân viên", "👥", false},
	{"/attendance", "Chấm công", "🕒", false},
	{"/timesheet", "Bảng công tháng", "📅", false},
	{"/daily-grid", "Bảng công theo ngày", "📋", false},
	{"/sync-logs", "Log đồng bộ", "🔄", false},
	{"/access-logs", "Nhật ký truy cập", "🛡", true},
}

// layout dựng phần dữ liệu chung mọi trang cần.
func (a *App) layout(r *http.Request, user *repository.User, title, bodyClass string, scripts ...string) view.Layout {
	return view.Layout{
		AppName:   a.Cfg.App.Name,
		PageTitle: title,
		BodyClass: bodyClass,
		Current:   r.URL.Path,
		Scripts:   scripts,
		User:      user,
		IsAdmin:   user.IsAdmin(),
	}
}

// Menu lọc mục menu theo quyền của người dùng — template gọi qua .Menu.
func visibleMenu(user *repository.User) []menuItem {
	out := make([]menuItem, 0, len(menu))
	for _, m := range menu {
		if m.Admin && !user.IsAdmin() {
			continue
		}
		out = append(out, m)
	}
	return out
}

// baseData là bộ dữ liệu tối thiểu mọi trang đầy đủ đều cần.
func (a *App) baseData(r *http.Request, user *repository.User, title, bodyClass string, scripts ...string) view.Data {
	return view.Data{
		"Layout": a.layout(r, user, title, bodyClass, scripts...),
		"Menu":   visibleMenu(user),
		"User":   user,
	}
}

// fail hiển thị lỗi máy chủ mà không lộ chi tiết kỹ thuật cho người dùng.
func (a *App) fail(w http.ResponseWriter, r *http.Request, user *repository.User, message string) {
	data := a.baseData(r, user, "Lỗi", "")
	data["Message"] = message
	a.View.RenderPage(w, http.StatusInternalServerError, "errors/message", data)
}
