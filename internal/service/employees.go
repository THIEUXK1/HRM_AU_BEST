package service

import (
	"net/http"
	"strings"

	"hrm_au/internal/config"
	"hrm_au/internal/repository"
)

// EmployeesState là toàn bộ trạng thái tầng View cần để vẽ trang danh sách nhân viên.
type EmployeesState struct {
	Paging

	Filters   repository.EmployeeFilter
	Rows      []repository.Employee
	Companies []repository.Company
	Depts     []repository.Department
	Error     string
}

// Employees gom trạng thái cho trang danh sách nhân viên.
type Employees struct {
	repo *repository.EmployeeRepo
	cfg  config.Config
}

func NewEmployees(repo *repository.EmployeeRepo, cfg config.Config) *Employees {
	return &Employees{repo: repo, cfg: cfg}
}

// Resolve đọc tham số lọc/phân trang từ request và truy vấn dữ liệu.
// Dùng chung giữa trang /employees (render đầy đủ) và /employees/data (API JSON cho AJAX).
func (e *Employees) Resolve(w http.ResponseWriter, r *http.Request) EmployeesState {
	q := r.URL.Query()

	state := EmployeesState{
		Paging: resolvePaging(w, r, e.cfg.App.PerPage, true),
		Filters: repository.EmployeeFilter{
			Q:      strings.TrimSpace(q.Get("q")),
			Ltd:    q.Get("ltd"),
			Dept:   q.Get("dept"),
			Status: orDefault(q.Get("status"), "active"),
			Sort:   orDefault(q.Get("sort"), "employee_code"),
			Dir:    orDefault(q.Get("dir"), "asc"),
			// Mặc định chỉ hiện nhân sự Việt Nam; bỏ chọn công ty cụ thể thì vẫn giữ phạm vi VN.
			VNOnly:   orDefault(q.Get("scope"), "vn") == "vn",
			VNLtdIDs: e.cfg.VNLtdIDs,
		},
	}

	total, err := e.repo.Count(state.Filters)
	if err != nil {
		state.Error = err.Error()
		return state
	}
	state.applyTotal(total)

	if state.Rows, err = e.repo.List(state.Filters, state.Page, state.PerPage); err != nil {
		state.Error = err.Error()
		return state
	}

	if state.Companies, err = e.repo.ListCompanies(state.Filters.VNOnly, e.cfg.VNLtdIDs); err != nil {
		state.Error = err.Error()
		return state
	}

	if state.Depts, err = e.repo.ListDepartments(state.Filters); err != nil {
		state.Error = err.Error()
		return state
	}

	return state
}
