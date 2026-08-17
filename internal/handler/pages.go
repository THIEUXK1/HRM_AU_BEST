package handler

import (
	"net/http"

	"hrm_au/internal/repository"
	"hrm_au/internal/view"
)

// Dashboard render trang tổng quan.
func (a *App) Dashboard(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
	data := a.baseData(r, user, "Tổng quan", "")

	stats, err := a.EmpRepo.DashboardStats(a.Cfg.VNLtdIDs)
	if err != nil {
		data["Error"] = err.Error()
		a.View.RenderPage(w, http.StatusOK, "dashboard/index", data)
		return nil, ""
	}

	companies, err := a.EmpRepo.ListCompanies(true, a.Cfg.VNLtdIDs)
	if err != nil {
		data["Error"] = err.Error()
		a.View.RenderPage(w, http.StatusOK, "dashboard/index", data)
		return nil, ""
	}

	logs, err := a.EmpRepo.ListSyncLogs(1)
	if err != nil {
		data["Error"] = err.Error()
		a.View.RenderPage(w, http.StatusOK, "dashboard/index", data)
		return nil, ""
	}

	data["Stats"] = stats
	data["Companies"] = companies
	if len(logs) > 0 {
		data["LastSync"] = logs[0]
	}

	a.View.RenderPage(w, http.StatusOK, "dashboard/index", data)

	// Trang tổng quan chỉ đọc số liệu gộp, không liệt kê hồ sơ ai -> không có số dòng để ghi.
	return nil, ""
}

// SyncLogs render lịch sử các lần chạy job đồng bộ.
func (a *App) SyncLogs(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
	data := a.baseData(r, user, "Log đồng bộ", "")

	logs, err := a.EmpRepo.ListSyncLogs(50)
	if err != nil {
		data["Error"] = err.Error()
	}
	data["Logs"] = logs

	a.View.RenderPage(w, http.StatusOK, "sync/index", data)
	return nil, ""
}

func (a *App) accessLogsData(r *http.Request, user *repository.User, state any) view.Data {
	data := a.baseData(r, user, "Nhật ký truy cập", "page-fit", "list-view.js")
	data["S"] = state
	data["QS"] = view.NewQS(r.URL.Query(), "/access-logs")
	return data
}

// AccessLogsPage render khung ban đầu của trang nhật ký truy cập.
func (a *App) AccessLogsPage(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
	state := a.AccessLogs.Resolve(w, r)
	rows := len(state.Rows)

	a.View.RenderPage(w, http.StatusOK, "accesslogs/index", a.accessLogsData(r, user, state))
	return &rows, ""
}

// AccessLogsData trả HTML bên trong #accesslogs-panel.
func (a *App) AccessLogsData(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
	state := a.AccessLogs.Resolve(w, r)
	rows := len(state.Rows)

	a.panelJSON(w, "accesslogs/panel", a.accessLogsData(r, user, state), state.Paging)
	return &rows, ""
}
