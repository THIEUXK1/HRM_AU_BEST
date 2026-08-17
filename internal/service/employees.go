package service

import (
	"math"
	"net/http"
	"strconv"
	"strings"

	"hrm_au/internal/config"
	"hrm_au/internal/repository"
)

// EmployeesState là toàn bộ trạng thái tầng View cần để vẽ trang danh sách nhân viên.
type EmployeesState struct {
	Filters     repository.EmployeeFilter
	PPEffective string
	ShowAll     bool
	IsManual    bool
	PerPage     int
	Page        int
	Total       int
	Pages       int
	Rows        []repository.Employee
	Companies   []repository.Company
	Depts       []repository.Department
	Error       string
}

// From là số thứ tự dòng đầu tiên đang hiển thị.
func (s EmployeesState) From() int {
	return (s.Page-1)*s.PerPage + 1
}

// To là số thứ tự dòng cuối cùng đang hiển thị.
func (s EmployeesState) To() int {
	to := s.Page * s.PerPage
	if to > s.Total {
		return s.Total
	}
	return to
}

// PageFrom là số trang đầu tiên trong dải nút phân trang (tối đa 5 nút quanh trang hiện tại).
func (s EmployeesState) PageFrom() int {
	from := s.Page - 2
	if from < 1 {
		from = 1
	}
	if to := s.PageTo(); to-4 > from {
		from = to - 4
	}
	if from < 1 {
		from = 1
	}
	return from
}

// PageTo là số trang cuối cùng trong dải nút phân trang.
func (s EmployeesState) PageTo() int {
	from := s.Page - 2
	if from < 1 {
		from = 1
	}
	to := from + 4
	if to > s.Pages {
		to = s.Pages
	}
	return to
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

	filters := repository.EmployeeFilter{
		Q:      strings.TrimSpace(q.Get("q")),
		Ltd:    q.Get("ltd"),
		Dept:   q.Get("dept"),
		Status: orDefault(q.Get("status"), "active"),
		Sort:   orDefault(q.Get("sort"), "employee_code"),
		Dir:    orDefault(q.Get("dir"), "asc"),
		// Mặc định chỉ hiện nhân sự Việt Nam; bỏ chọn công ty cụ thể thì vẫn giữ phạm vi VN.
		VNOnly:   orDefault(q.Get("scope"), "vn") == "vn",
		VNLtdIDs: e.cfg.VNLtdIDs,
	}

	ppEffective, isManual := e.resolvePerPageSource(w, r)

	showAll := isManual && ppEffective == "all"

	perPage := e.cfg.App.PerPage
	if n, err := strconv.Atoi(ppEffective); err == nil {
		// Thủ công: cho tới 1000 dòng/trang. Auto-fit JS: giới hạn an toàn ở 200.
		max := 200
		if isManual {
			max = 1000
		}
		perPage = clamp(n, 5, max)
	}

	state := EmployeesState{
		Filters:     filters,
		PPEffective: ppEffective,
		ShowAll:     showAll,
		IsManual:    isManual,
		PerPage:     perPage,
		Page:        currentPage(q.Get("page")),
		Pages:       1,
	}

	total, err := e.repo.Count(filters)
	if err != nil {
		state.Error = err.Error()
		return state
	}
	state.Total = total

	if showAll && total > 0 {
		state.PerPage = total
	}

	state.Pages = int(math.Max(1, math.Ceil(float64(total)/float64(state.PerPage))))
	if state.Page > state.Pages {
		state.Page = state.Pages
	}

	rows, err := e.repo.List(filters, state.Page, state.PerPage)
	if err != nil {
		state.Error = err.Error()
		return state
	}
	state.Rows = rows

	companies, err := e.repo.ListCompanies(filters.VNOnly, e.cfg.VNLtdIDs)
	if err != nil {
		state.Error = err.Error()
		return state
	}
	state.Companies = companies

	depts, err := e.repo.ListDepartments(filters)
	if err != nil {
		state.Error = err.Error()
		return state
	}
	state.Depts = depts

	return state
}

// resolvePerPageSource quyết định số dòng/trang đang áp dụng và có phải người dùng chọn tay không.
//
// Số dòng/trang mặc định co theo chiều cao màn hình (JS đo, tự ghi cookie 'pp' — không qua form).
// Khi người dùng chọn thủ công qua dropdown, form luôn gửi kèm tham số 'pp' tường minh (kể cả
// rỗng khi chọn lại "Tự động") — chỉ request đó mới được coi là lựa chọn thật và ghi cookie
// 'pp_manual', để phân biệt với giá trị auto-fit JS tự đồng bộ (không được tính là thủ công).
func (e *Employees) resolvePerPageSource(w http.ResponseWriter, r *http.Request) (string, bool) {
	q := r.URL.Query()

	if !q.Has("pp") {
		pp := cookieValue(r, "pp")
		return pp, cookieValue(r, "pp_manual") == "1"
	}

	submitted := q.Get("pp")
	if submitted == "" {
		clearCookie(w, "pp")
		clearCookie(w, "pp_manual")
		return "", false
	}

	setCookie(w, "pp", submitted)
	setCookie(w, "pp_manual", "1")
	return submitted, true
}

func setCookie(w http.ResponseWriter, name, value string) {
	http.SetCookie(w, &http.Cookie{
		Name:   name,
		Value:  value,
		Path:   "/",
		MaxAge: 60 * 60 * 24 * 365,
	})
}

func clearCookie(w http.ResponseWriter, name string) {
	http.SetCookie(w, &http.Cookie{Name: name, Path: "/", MaxAge: -1})
}

func cookieValue(r *http.Request, name string) string {
	if c, err := r.Cookie(name); err == nil {
		return c.Value
	}
	return ""
}

// currentPage trả về trang hiện tại, tối thiểu 1.
func currentPage(raw string) int {
	n, err := strconv.Atoi(raw)
	if err != nil || n < 1 {
		return 1
	}
	return n
}

func orDefault(v, fallback string) string {
	if v == "" {
		return fallback
	}
	return v
}

func clamp(v, lo, hi int) int {
	if v < lo {
		return lo
	}
	if v > hi {
		return hi
	}
	return v
}
