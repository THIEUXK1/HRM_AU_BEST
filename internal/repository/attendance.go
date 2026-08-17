package repository

import (
	"database/sql"
	"fmt"
	"strings"
	"time"
)

// DateLayout là định dạng khoá ngày dùng thống nhất trong mọi map dữ liệu công.
const DateLayout = "2006-01-02"

// SortableAttendance là các cột được phép sắp xếp ở bảng tổng hợp chấm công.
// Giá trị là biểu thức SQL vì hai cột cuối là hàm tổng hợp, không phải tên cột.
var SortableAttendance = map[string]string{
	"employee_code": "e.employee_code",
	"full_name":     "e.full_name",
	"dept_name":     "e.dept_name",
	"days_present":  "COUNT(d.work_date)",
	"total_minutes": "SUM(d.work_minutes)",
}

// AttendanceFilter là bộ lọc dùng chung cho trang chấm công và các bảng công.
type AttendanceFilter struct {
	Q      string
	Ltd    string
	Dept   string
	Status string
	Sort   string
	Dir    string
	VNOnly bool

	VNLtdIDs []string
}

// AttendanceRow là một dòng tổng hợp công của một nhân viên trong kỳ.
type AttendanceRow struct {
	EmployeeCode string
	FullName     string
	DeptName     string
	ZkUserID     int64
	DaysPresent  int
	TotalMinutes *int
	DaysPartial  int
	LastSeen     *time.Time

	// ShiftSummary do tầng service điền sau khi tính công theo ca; nil khi kỳ không có phân ca.
	ShiftSummary any
}

// DailyPunch là một dòng zk_attendance_daily — tổng hợp quẹt thẻ của một người trong một ngày.
type DailyPunch struct {
	ZkUserID    int64
	WorkDate    string
	FirstIn     time.Time
	LastOut     time.Time
	PunchCount  int
	WorkMinutes *int
}

// EmployeeBrief là thông tin gọn của nhân viên đang xem chi tiết chấm công.
type EmployeeBrief struct {
	EmployeeCode string
	FullName     string
	DeptName     string
	JobName      string
	ZkUserID     *int64
	IsActive     bool
}

// AttendanceRepo đọc dữ liệu chấm công đã đồng bộ từ ZKTime:
//
//	dbo.zk_checkinout       — từng lượt quẹt thẻ
//	dbo.zk_attendance_daily — tổng hợp mỗi người / mỗi ngày
//
// Nối với nhân viên qua zk_userid (KHÔNG lưu employee_code trong 2 bảng đó).
type AttendanceRepo struct {
	db *sql.DB
}

func NewAttendanceRepo(db *sql.DB) *AttendanceRepo {
	return &AttendanceRepo{db: db}
}

// MonthRange trả đầu và cuối tháng dạng 'YYYY-MM' -> ("2026-08-01", "2026-08-31").
// Tham số sai định dạng thì lấy tháng hiện tại.
func MonthRange(month string) (string, string, string) {
	first, err := time.Parse("2006-01", month)
	if err != nil {
		first = time.Now()
	}

	from := time.Date(first.Year(), first.Month(), 1, 0, 0, 0, 0, time.UTC)
	to := from.AddDate(0, 1, -1)

	return from.Format(DateLayout), to.Format(DateLayout), from.Format("2006-01")
}

// buildAttendanceWhere dựng WHERE cho phần nhân viên.
//
// Chỉ lấy người đã đăng ký máy chấm công (có zk_userid) — người chưa đăng ký thì không có gì
// để xem, hiện ra chỉ làm nhiễu danh sách.
func buildAttendanceWhere(f AttendanceFilter) (string, []any) {
	where := []string{"e.zk_userid IS NOT NULL"}
	var args []any

	switch f.Status {
	case "", "active":
		where = append(where, "e.is_active = 1")
	case "inactive":
		where = append(where, "e.is_active = 0")
	}

	if f.Ltd != "" {
		where = append(where, "e.ltd_id = @ltd")
		args = append(args, sql.Named("ltd", f.Ltd))
	} else if f.VNOnly {
		in, vnArgs := namedIn("vn", f.VNLtdIDs)
		if in != "" {
			where = append(where, "e.ltd_id IN ("+in+")")
			args = append(args, vnArgs...)
		}
	}

	if f.Dept != "" {
		where = append(where, "e.dept_code = @dept")
		args = append(args, sql.Named("dept", f.Dept))
	}

	if f.Q != "" {
		where = append(where, "(e.employee_code LIKE @q OR e.full_name LIKE @q)")
		args = append(args, sql.Named("q", "%"+f.Q+"%"))
	}

	return "WHERE " + strings.Join(where, " AND "), args
}

// CountEmployees đếm nhân viên khớp bộ lọc (mỗi người 1 dòng ở bảng tổng hợp).
func (r *AttendanceRepo) CountEmployees(f AttendanceFilter) (int, error) {
	where, args := buildAttendanceWhere(f)

	var total int
	err := r.db.QueryRow("SELECT COUNT(*) FROM dbo.hrms_employees e "+where, args...).Scan(&total)
	return total, err
}

// ListEmployees tổng hợp công của từng nhân viên trong khoảng ngày.
//
// LEFT JOIN để người có đăng ký máy nhưng không đi làm ngày nào vẫn hiện (số ngày = 0) —
// đó chính là tín hiệu cần soi, không được lọc mất.
func (r *AttendanceRepo) ListEmployees(f AttendanceFilter, from, to string, page, perPage int) ([]AttendanceRow, error) {
	where, args := buildAttendanceWhere(f)

	order := orderBy(SortableAttendance, f.Sort, f.Dir, "e.employee_code", "e.employee_code")
	offset := (page - 1) * perPage

	args = append(args, sql.Named("from", from), sql.Named("to", to))

	// order lấy từ whitelist, offset/perPage là int -> an toàn khi nội suy.
	q := fmt.Sprintf(`SELECT e.employee_code, e.full_name, e.dept_name, e.zk_userid,
	                         days_present  = COUNT(d.work_date),
	                         total_minutes = SUM(d.work_minutes),
	                         days_partial  = SUM(CASE WHEN d.punch_count = 1 THEN 1 ELSE 0 END),
	                         last_seen     = MAX(d.work_date)
	                  FROM dbo.hrms_employees e
	                  LEFT JOIN dbo.zk_attendance_daily d
	                         ON d.zk_userid = e.zk_userid
	                        AND d.work_date >= @from AND d.work_date <= @to
	                  %s
	                  GROUP BY e.employee_code, e.full_name, e.dept_name, e.zk_userid
	                  ORDER BY %s
	                  OFFSET %d ROWS FETCH NEXT %d ROWS ONLY`, where, order, offset, perPage)

	rows, err := r.db.Query(q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	var out []AttendanceRow
	for rows.Next() {
		var a AttendanceRow
		var fullName, deptName sql.NullString
		var totalMinutes, daysPartial sql.NullInt64
		var lastSeen sql.NullTime

		if err := rows.Scan(&a.EmployeeCode, &fullName, &deptName, &a.ZkUserID,
			&a.DaysPresent, &totalMinutes, &daysPartial, &lastSeen); err != nil {
			return nil, err
		}

		a.FullName, a.DeptName = fullName.String, deptName.String
		if totalMinutes.Valid {
			n := int(totalMinutes.Int64)
			a.TotalMinutes = &n
		}
		a.DaysPartial = int(daysPartial.Int64)
		a.LastSeen = nullTime(lastSeen)

		out = append(out, a)
	}
	return out, rows.Err()
}

// PunchMonthRange trả khoảng kỳ CÓ DỮ LIỆU QUẸT THẺ, dạng ("2024-01", "2026-08").
// Trả ("", "") nếu bảng rỗng — tầng trên phải chịu được.
//
// Khác với ShiftMonthRange(): phân ca của HRMS có thể dừng sớm hơn máy chấm công rất nhiều.
// Ô chọn tháng phải giới hạn theo khoảng NÀY, nếu lấy theo phân ca thì mọi kỳ đã quẹt thẻ
// nhưng chưa đồng bộ ca sẽ không mở được, dù bảng vẫn hiện được thời gian có mặt.
func (r *AttendanceRepo) PunchMonthRange() (string, string, error) {
	from, to, err := r.PunchDateRange()
	if err != nil || from == "" {
		return "", "", err
	}
	return from[:7], to[:7], nil
}

// PunchDateRange trả ngày đầu và ngày cuối CÓ dữ liệu quẹt thẻ, dạng ("2024-01-01", "2026-08-17").
//
// Ngày cuối là mốc "dữ liệu tới đây": lịch phân ca thường trải hết tháng, còn máy chấm công
// chỉ có tới hôm nay. Không chặn ở mốc này thì những ngày chưa tới bị kết luận là vắng.
func (r *AttendanceRepo) PunchDateRange() (string, string, error) {
	var a, b sql.NullTime
	err := r.db.QueryRow("SELECT MIN(work_date), MAX(work_date) FROM dbo.zk_attendance_daily").Scan(&a, &b)
	if err != nil {
		return "", "", err
	}

	var from, to string
	if a.Valid {
		from = a.Time.Format(DateLayout)
	}
	if b.Valid {
		to = b.Time.Format(DateLayout)
	}
	return from, to, nil
}

// ListDailyByUsers trả dữ liệu công theo ngày của một nhóm nhân viên (dùng cho bảng lịch).
// Kết quả là map lồng: [zk_userid][work_date] => dòng dữ liệu.
func (r *AttendanceRepo) ListDailyByUsers(zkUserIDs []int64, from, to string) (map[int64]map[string]DailyPunch, error) {
	out := map[int64]map[string]DailyPunch{}
	if len(zkUserIDs) == 0 {
		return out, nil
	}

	// zk_userid là int lấy từ CSDL -> nội suy trực tiếp, an toàn và tránh trần 2100 tham số.
	ids := make([]string, 0, len(zkUserIDs))
	for _, id := range zkUserIDs {
		ids = append(ids, fmt.Sprintf("%d", id))
	}

	q := fmt.Sprintf(`SELECT zk_userid, work_date, first_in, last_out, punch_count, work_minutes
	                  FROM dbo.zk_attendance_daily
	                  WHERE zk_userid IN (%s) AND work_date >= @from AND work_date <= @to`,
		strings.Join(ids, ","))

	rows, err := r.db.Query(q, sql.Named("from", from), sql.Named("to", to))
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	for rows.Next() {
		p, err := scanPunch(rows)
		if err != nil {
			return nil, err
		}
		if out[p.ZkUserID] == nil {
			out[p.ZkUserID] = map[string]DailyPunch{}
		}
		out[p.ZkUserID][p.WorkDate] = p
	}
	return out, rows.Err()
}

// ListDailyByEmployee trả chi tiết công theo từng ngày của một nhân viên.
func (r *AttendanceRepo) ListDailyByEmployee(code, from, to string) ([]DailyPunch, error) {
	const q = `SELECT d.zk_userid, d.work_date, d.first_in, d.last_out, d.punch_count, d.work_minutes
	           FROM dbo.zk_attendance_daily d
	           JOIN dbo.hrms_employees e ON e.zk_userid = d.zk_userid
	           WHERE e.employee_code = @code AND d.work_date >= @from AND d.work_date <= @to
	           ORDER BY d.work_date DESC`

	rows, err := r.db.Query(q, sql.Named("code", code), sql.Named("from", from), sql.Named("to", to))
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	var out []DailyPunch
	for rows.Next() {
		p, err := scanPunch(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, p)
	}
	return out, rows.Err()
}

func scanPunch(rows *sql.Rows) (DailyPunch, error) {
	var p DailyPunch
	var workDate time.Time
	var minutes sql.NullInt64

	if err := rows.Scan(&p.ZkUserID, &workDate, &p.FirstIn, &p.LastOut, &p.PunchCount, &minutes); err != nil {
		return p, err
	}

	p.WorkDate = workDate.Format(DateLayout)
	if minutes.Valid {
		n := int(minutes.Int64)
		p.WorkMinutes = &n
	}
	return p, nil
}

// FindEmployeeBrief trả thông tin gọn của nhân viên đang xem chi tiết.
func (r *AttendanceRepo) FindEmployeeBrief(code string) (*EmployeeBrief, error) {
	var b EmployeeBrief
	var fullName, deptName, jobName sql.NullString
	var zk sql.NullInt64

	err := r.db.QueryRow(
		`SELECT employee_code, full_name, dept_name, job_name, zk_userid, is_active
		 FROM dbo.hrms_employees WHERE employee_code = @code`, sql.Named("code", code)).
		Scan(&b.EmployeeCode, &fullName, &deptName, &jobName, &zk, &b.IsActive)

	if err == sql.ErrNoRows {
		return nil, nil
	}
	if err != nil {
		return nil, err
	}

	b.FullName, b.DeptName, b.JobName = fullName.String, deptName.String, jobName.String
	b.ZkUserID = nullInt(zk)
	return &b, nil
}

// ListDepartments trả phòng ban trong phạm vi đang lọc — đổ vào dropdown.
func (r *AttendanceRepo) ListDepartments(f AttendanceFilter) ([]Department, error) {
	// Chỉ giữ phần phạm vi: dropdown không được co lại theo từ khoá tìm kiếm.
	scope := AttendanceFilter{Ltd: f.Ltd, VNOnly: f.VNOnly, Status: f.Status, VNLtdIDs: f.VNLtdIDs}
	where, args := buildAttendanceWhere(scope)

	rows, err := r.db.Query(
		`SELECT e.dept_code, dept_name = MAX(e.dept_name), total = COUNT(*)
		 FROM dbo.hrms_employees e `+where+` AND e.dept_code IS NOT NULL
		 GROUP BY e.dept_code ORDER BY COUNT(*) DESC`, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	var out []Department
	for rows.Next() {
		var d Department
		var name sql.NullString
		if err := rows.Scan(&d.DeptCode, &name, &d.Total); err != nil {
			return nil, err
		}
		d.DeptName = name.String
		out = append(out, d)
	}
	return out, rows.Err()
}
