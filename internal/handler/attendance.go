package handler

import (
	"encoding/json"
	"net/http"

	"hrm_au/internal/repository"
	"hrm_au/internal/service"
	"hrm_au/internal/view"
)

// panelJSON trả fragment HTML + trạng thái phân trang cho list-view.js.
// Mọi endpoint AJAX của trang danh sách dùng chung hàm này.
func (a *App) panelJSON(w http.ResponseWriter, template string, data view.Data, p service.Paging) {
	html, err := a.View.RenderToString(template, data)
	if err != nil {
		http.Error(w, `{"error":"Lỗi render"}`, http.StatusInternalServerError)
		return
	}

	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	json.NewEncoder(w).Encode(map[string]any{
		"html":     html,
		"total":    p.Total,
		"page":     p.Page,
		"pages":    p.Pages,
		"perPage":  p.PerPage,
		"showAll":  p.ShowAll,
		"isManual": p.IsManual,
	})
}

func (a *App) attendanceData(r *http.Request, user *repository.User, state service.AttendanceState) view.Data {
	data := a.baseData(r, user, "Chấm công", "page-fit", "list-view.js")
	data["S"] = state
	data["QS"] = view.NewQS(r.URL.Query(), "/attendance")
	return data
}

// AttendancePage render khung ban đầu của trang chấm công.
func (a *App) AttendancePage(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
	state := a.Attendance.Resolve(w, r, "")
	rows := len(state.Rows)

	a.View.RenderPage(w, http.StatusOK, "attendance/index", a.attendanceData(r, user, state))
	return &rows, state.Code
}

// AttendanceData trả HTML bên trong #attendance-panel theo bộ lọc trên query string.
func (a *App) AttendanceData(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
	state := a.Attendance.Resolve(w, r, "")
	rows := len(state.Rows)

	a.panelJSON(w, "attendance/panel", a.attendanceData(r, user, state), state.Paging)
	return &rows, state.Code
}

func (a *App) timesheetData(r *http.Request, user *repository.User,
	state service.ShiftTimesheetState, title, path string) view.Data {

	data := a.baseData(r, user, title, "page-fit", "list-view.js", "daily-grid.js")
	data["S"] = state
	data["QS"] = view.NewQS(r.URL.Query(), path)
	return data
}

// TimesheetPage render bảng công tháng (ô là số giờ).
func (a *App) TimesheetPage(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
	state := a.ShiftTimesheet.Resolve(w, r)
	rows := len(state.Rows)

	a.View.RenderPage(w, http.StatusOK, "timesheet/index",
		a.timesheetData(r, user, state, "Bảng công tháng", "/timesheet"))
	return &rows, ""
}

// TimesheetData trả fragment của bảng công tháng.
func (a *App) TimesheetData(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
	state := a.ShiftTimesheet.Resolve(w, r)
	rows := len(state.Rows)

	a.panelJSON(w, "timesheet/panel",
		a.timesheetData(r, user, state, "Bảng công tháng", "/timesheet"), state.Paging)
	return &rows, ""
}

// DailyGridPage render bảng công theo ngày (ô là ký hiệu ca).
func (a *App) DailyGridPage(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
	state := a.ShiftTimesheet.Resolve(w, r)
	rows := len(state.Rows)

	a.View.RenderPage(w, http.StatusOK, "dailygrid/index",
		a.timesheetData(r, user, state, "Bảng công theo ngày", "/daily-grid"))
	return &rows, ""
}

// DailyGridData trả fragment của bảng công theo ngày.
func (a *App) DailyGridData(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
	state := a.ShiftTimesheet.Resolve(w, r)
	rows := len(state.Rows)

	a.panelJSON(w, "dailygrid/panel",
		a.timesheetData(r, user, state, "Bảng công theo ngày", "/daily-grid"), state.Paging)
	return &rows, ""
}
