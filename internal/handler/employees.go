package handler

import (
	"encoding/json"
	"net/http"
	"strings"

	"hrm_au/internal/repository"
	"hrm_au/internal/service"
	"hrm_au/internal/view"
)

// employeesPath là đường dẫn trang danh sách — dùng lại khi dựng link lọc/phân trang.
const employeesPath = "/employees"

// employeesData dựng dữ liệu cho cả trang đầy đủ lẫn fragment AJAX.
func (a *App) employeesData(r *http.Request, user *repository.User, state service.EmployeesState) view.Data {
	data := a.baseData(r, user, "Danh sách nhân viên", "page-fit", "list-view.js")
	data["S"] = state
	data["QS"] = view.NewQS(r.URL.Query(), employeesPath)
	return data
}

// EmployeesPage render khung ban đầu của trang danh sách. Mọi lần nạp sau đi qua /employees/data.
func (a *App) EmployeesPage(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
	state := a.Employees.Resolve(w, r)
	rows := len(state.Rows)

	a.View.RenderPage(w, http.StatusOK, "employees/index", a.employeesData(r, user, state))
	return &rows, ""
}

// EmployeesData trả HTML bên trong #employees-panel theo bộ lọc trên query string.
func (a *App) EmployeesData(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
	state := a.Employees.Resolve(w, r)
	rows := len(state.Rows)

	html, err := a.View.RenderToString("employees/panel", a.employeesData(r, user, state))
	if err != nil {
		http.Error(w, `{"error":"Lỗi render"}`, http.StatusInternalServerError)
		return &rows, ""
	}

	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	json.NewEncoder(w).Encode(map[string]any{
		"html":     html,
		"total":    state.Total,
		"page":     state.Page,
		"pages":    state.Pages,
		"perPage":  state.PerPage,
		"showAll":  state.ShowAll,
		"isManual": state.IsManual,
	})
	return &rows, ""
}

// EmployeeShow render hồ sơ một nhân viên theo ?code=.
func (a *App) EmployeeShow(w http.ResponseWriter, r *http.Request, user *repository.User) (*int, string) {
	code := strings.TrimSpace(r.URL.Query().Get("code"))

	var emp *repository.EmployeeDetail
	if code != "" {
		emp, _ = a.EmpRepo.Find(code)
	}

	title := "Không tìm thấy"
	rows := 0
	target := ""
	if emp != nil {
		title = emp.FullName
		if title == "" {
			title = emp.EmployeeCode
		}
		rows = 1
		// Xem hồ sơ một người là hành vi nhạy cảm nhất trong app — ghi rõ đã mở hồ sơ nào.
		target = emp.EmployeeCode
	}

	data := a.baseData(r, user, title, "")
	data["Emp"] = emp
	data["Code"] = code

	a.View.RenderPage(w, http.StatusOK, "employees/show", data)
	return &rows, target
}
