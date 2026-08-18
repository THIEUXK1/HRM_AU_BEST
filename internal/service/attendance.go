package service

import (
	"net/http"
	"strings"
	"time"

	"hrm_au/internal/config"
	"hrm_au/internal/repository"
)

// dowVi là tên thứ viết tắt tiếng Việt, dùng cho header bảng lịch.
var dowVi = map[time.Weekday]string{
	time.Sunday: "CN", time.Monday: "T2", time.Tuesday: "T3", time.Wednesday: "T4",
	time.Thursday: "T5", time.Friday: "T6", time.Saturday: "T7",
}

// Day là một cột ngày trong bảng công dạng lịch.
type Day struct {
	Date      string
	Day       int
	Dow       string
	IsWeekend bool
}

// AttendanceSummary là số liệu tóm tắt khi xem chi tiết một người.
type AttendanceSummary struct {
	DaysPresent  int
	TotalMinutes int
	DaysPartial  int
}

// AttendanceState là trạng thái trang chấm công.
//
// Hai chế độ:
//   - Không có tham số 'code' -> bảng tổng hợp công của mọi nhân viên trong tháng.
//   - Có 'code'               -> chi tiết từng ngày của một người.
type AttendanceState struct {
	Paging

	Filters repository.AttendanceFilter
	Month   string
	From    string
	To      string

	Code    string
	Emp     *repository.EmployeeBrief
	Daily   []repository.DailyPunch
	Summary AttendanceSummary

	Rows  []repository.AttendanceRow
	Depts []repository.Department
	Error string

	// PeriodMin là kỳ sớm nhất được xem; rỗng nghĩa là không chặn.
	PeriodMin string
}

// TimesheetState bổ sung phần lịch (cột ngày + ô quẹt thẻ) cho các bảng công dạng lịch.
type TimesheetState struct {
	AttendanceState

	Days []Day
	// Grid là [zk_userid][work_date] => dòng quẹt thẻ.
	Grid map[int64]map[string]repository.DailyPunch
	// PunchRange là khoảng kỳ ô chọn tháng cho phép, theo dữ liệu quẹt thẻ.
	PunchRange [2]string
}

// Attendance gom trạng thái cho trang chấm công và các bảng công.
type Attendance struct {
	repo *repository.AttendanceRepo
	cfg  config.Config
}

func NewAttendance(repo *repository.AttendanceRepo, cfg config.Config) *Attendance {
	return &Attendance{repo: repo, cfg: cfg}
}

// Resolve gom trạng thái cho trang chấm công.
func (a *Attendance) Resolve(w http.ResponseWriter, r *http.Request, monthOverride string) AttendanceState {
	q := r.URL.Query()

	month := q.Get("month")
	if monthOverride != "" && month == "" {
		month = monthOverride
	}
	if month == "" {
		month = time.Now().Format("2006-01")
	}

	// Chặn ở đây chứ không chỉ đặt min= trên ô chọn: thuộc tính min chỉ là gợi ý của trình
	// duyệt, gõ thẳng ?month=2023-05 vào URL vẫn lọt. Xem lý do chọn mốc ở config.
	if a.cfg.App.PeriodMin != "" && month < a.cfg.App.PeriodMin {
		month = a.cfg.App.PeriodMin
	}

	from, to, normalized := repository.MonthRange(month)

	state := AttendanceState{
		PeriodMin: a.cfg.App.PeriodMin,
		Paging:    resolvePaging(w, r, a.cfg.App.PerPage, true),
		Month:     normalized,
		From:      from,
		To:        to,
		Code:      strings.TrimSpace(q.Get("code")),
		Filters: repository.AttendanceFilter{
			Q:        strings.TrimSpace(q.Get("q")),
			Ltd:      q.Get("ltd"),
			Dept:     q.Get("dept"),
			Status:   orDefault(q.Get("status"), "active"),
			Sort:     orDefault(q.Get("sort"), "employee_code"),
			Dir:      orDefault(q.Get("dir"), "asc"),
			VNOnly:   orDefault(q.Get("scope"), "vn") == "vn",
			VNLtdIDs: a.cfg.VNLtdIDs,
		},
	}

	if state.Code != "" {
		a.loadOne(&state)
	} else {
		a.loadList(&state)
	}

	if state.Error == "" {
		depts, err := a.repo.ListDepartments(state.Filters)
		if err != nil {
			state.Error = err.Error()
		} else {
			state.Depts = depts
		}
	}

	return state
}

// loadOne nạp chi tiết công theo ngày của một nhân viên.
func (a *Attendance) loadOne(state *AttendanceState) {
	emp, err := a.repo.FindEmployeeBrief(state.Code)
	if err != nil {
		state.Error = err.Error()
		return
	}
	state.Emp = emp
	if emp == nil {
		return
	}

	daily, err := a.repo.ListDailyByEmployee(state.Code, state.From, state.To)
	if err != nil {
		state.Error = err.Error()
		return
	}
	state.Daily = daily

	for _, d := range daily {
		if d.WorkMinutes != nil {
			state.Summary.TotalMinutes += *d.WorkMinutes
		}
		if d.PunchCount == 1 {
			state.Summary.DaysPartial++
		}
	}
	state.Summary.DaysPresent = len(daily)
}

// loadList nạp bảng tổng hợp công của mọi nhân viên trong kỳ.
func (a *Attendance) loadList(state *AttendanceState) {
	total, err := a.repo.CountEmployees(state.Filters)
	if err != nil {
		state.Error = err.Error()
		return
	}
	state.applyTotal(total)

	rows, err := a.repo.ListEmployees(state.Filters, state.From, state.To, state.Page, state.PerPage)
	if err != nil {
		state.Error = err.Error()
		return
	}
	state.Rows = rows
}

// ResolveTimesheet gom trạng thái cho bảng công dạng lịch: mỗi nhân viên một dòng,
// mỗi ngày trong tháng một cột.
func (a *Attendance) ResolveTimesheet(w http.ResponseWriter, r *http.Request, monthOverride string) TimesheetState {
	// Bỏ 'code' để luôn ở chế độ danh sách — bảng lịch không có chế độ xem một người.
	stripped := r.Clone(r.Context())
	q := stripped.URL.Query()
	q.Del("code")
	stripped.URL.RawQuery = q.Encode()

	state := TimesheetState{AttendanceState: a.Resolve(w, stripped, monthOverride)}
	state.Days = buildDays(state.From, state.To)
	state.Grid = map[int64]map[string]repository.DailyPunch{}

	// Khoảng tháng ô chọn kỳ cho phép — theo dữ liệu quẹt thẻ, không theo phân ca.
	if from, to, err := a.repo.PunchMonthRange(); err == nil {
		// Không cho lùi trước sàn kỳ, kể cả khi máy chấm công có dữ liệu cũ hơn.
		if state.PeriodMin != "" && (from == "" || from < state.PeriodMin) {
			from = state.PeriodMin
		}
		state.PunchRange = [2]string{from, to}
	}

	if state.Error != "" || len(state.Rows) == 0 {
		return state
	}

	uids := make([]int64, 0, len(state.Rows))
	for _, row := range state.Rows {
		uids = append(uids, row.ZkUserID)
	}

	grid, err := a.repo.ListDailyByUsers(uids, state.From, state.To)
	if err != nil {
		state.Error = err.Error()
		return state
	}
	state.Grid = grid

	return state
}

// buildDays dựng danh sách cột ngày cho khoảng [from, to].
func buildDays(from, to string) []Day {
	start, err1 := time.Parse(repository.DateLayout, from)
	end, err2 := time.Parse(repository.DateLayout, to)
	if err1 != nil || err2 != nil {
		return nil
	}

	var days []Day
	for d := start; !d.After(end); d = d.AddDate(0, 0, 1) {
		days = append(days, Day{
			Date:      d.Format(repository.DateLayout),
			Day:       d.Day(),
			Dow:       dowVi[d.Weekday()],
			IsWeekend: d.Weekday() == time.Saturday || d.Weekday() == time.Sunday,
		})
	}
	return days
}
