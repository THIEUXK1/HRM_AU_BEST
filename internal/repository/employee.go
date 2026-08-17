// Package repository chứa TOÀN BỘ SQL của ứng dụng. Không in HTML, không đọc tham số HTTP.
package repository

import (
	"database/sql"
	"fmt"
	"strings"
	"time"
)

// SortableEmployee là các cột được phép sắp xếp — chặn SQL injection qua tham số sort.
var SortableEmployee = map[string]string{
	"employee_code": "employee_code",
	"full_name":     "full_name",
	"dept_name":     "dept_name",
	"job_name":      "job_name",
	"hire_date":     "hire_date",
	"zk_userid":     "zk_userid",
}

// EmployeeFilter là bộ lọc của trang danh sách nhân viên.
type EmployeeFilter struct {
	Q      string
	Ltd    string
	Dept   string
	Status string // active | inactive | all
	Sort   string
	Dir    string
	VNOnly bool

	// Mã pháp nhân Việt Nam, lấy từ cấu hình — không hardcode trong repository.
	VNLtdIDs []string
}

// Employee là một dòng trong bảng danh sách.
type Employee struct {
	EmployeeCode string
	FullName     string
	FullNameEn   string
	Gender       string
	LtdID        string
	LtdName      string
	LtdNameEn    string
	DeptCode     string
	DeptName     string
	JobName      string
	HireDate     *time.Time
	IsActive     bool
	ZkUserID     *int64
}

// EmployeeDetail là hồ sơ đầy đủ cho trang chi tiết.
type EmployeeDetail struct {
	Employee
	JobGradeCode    string
	Factory         string
	Workshop        string
	Workline        string
	ShiftCode       string
	CardNo          string
	TerminationDate *time.Time
	FirstSyncedAt   *time.Time
	LastSyncedAt    *time.Time
}

// Company là một pháp nhân kèm số nhân viên đang làm việc.
type Company struct {
	LtdID     string
	LtdName   string
	LtdNameEn string
	Total     int
}

// Department là một phòng ban kèm số nhân viên trong phạm vi đang lọc.
type Department struct {
	DeptCode string
	DeptName string
	Total    int
}

// DashboardStats là số liệu tổng quan cho trang chủ.
type DashboardStats struct {
	VNActive      int
	AllActive     int
	Inactive      int
	Total         int
	VNDepartments int
}

// SyncLog là một lần chạy job đồng bộ.
type SyncLog struct {
	ID              int64
	StartedAt       *time.Time
	FinishedAt      *time.Time
	SourceRows      *int64
	RowsInserted    *int64
	RowsUpdated     *int64
	RowsDeactivated *int64
	Status          string
	ErrorMessage    string
}

// EmployeeRepo đọc bảng dbo.hrms_employees (dữ liệu đồng bộ từ HRMS). Chỉ đọc.
type EmployeeRepo struct {
	db *sql.DB
}

func NewEmployeeRepo(db *sql.DB) *EmployeeRepo {
	return &EmployeeRepo{db: db}
}

// buildWhere dựng mệnh đề WHERE + tham số từ bộ lọc.
//
// Khác bản PHP: driver go-mssqldb gửi truy vấn qua sp_executesql nên MỘT tham số dùng lại được
// nhiều lần trong câu lệnh — không phải tách :q1/:q2/:q3 như pdo_sqlsrv bắt buộc.
func buildWhere(f EmployeeFilter) (string, []any) {
	var where []string
	var args []any

	// Phạm vi công ty
	if f.Ltd != "" {
		where = append(where, "ltd_id = @ltd")
		args = append(args, sql.Named("ltd", f.Ltd))
	} else if f.VNOnly {
		in, vnArgs := namedIn("vn", f.VNLtdIDs)
		if in != "" {
			where = append(where, "ltd_id IN ("+in+")")
			args = append(args, vnArgs...)
		}
	}

	// Trạng thái
	switch f.Status {
	case "", "active":
		where = append(where, "is_active = 1")
	case "inactive":
		where = append(where, "is_active = 0")
	}

	// Phòng ban
	if f.Dept != "" {
		where = append(where, "dept_code = @dept")
		args = append(args, sql.Named("dept", f.Dept))
	}

	// Tìm kiếm theo mã hoặc tên
	if f.Q != "" {
		where = append(where, "(employee_code LIKE @q OR full_name LIKE @q OR full_name_en LIKE @q)")
		args = append(args, sql.Named("q", "%"+f.Q+"%"))
	}

	if len(where) == 0 {
		return "", args
	}
	return "WHERE " + strings.Join(where, " AND "), args
}

// namedIn sinh danh sách placeholder @prefix0,@prefix1… cho mệnh đề IN.
func namedIn(prefix string, values []string) (string, []any) {
	if len(values) == 0 {
		return "", nil
	}

	ph := make([]string, 0, len(values))
	args := make([]any, 0, len(values))
	for i, v := range values {
		name := fmt.Sprintf("%s%d", prefix, i)
		ph = append(ph, "@"+name)
		args = append(args, sql.Named(name, v))
	}
	return strings.Join(ph, ","), args
}

// orderBy trả về mệnh đề ORDER BY đã kiểm qua whitelist.
// Chỉ thêm cột phụ khi khác cột chính — SQL Server cấm lặp cột trong ORDER BY.
func orderBy(sortable map[string]string, key, dir, fallback, tieBreak string) string {
	col, ok := sortable[key]
	if !ok {
		col = fallback
	}

	direction := "ASC"
	if strings.EqualFold(dir, "desc") {
		direction = "DESC"
	}

	clause := col + " " + direction
	if col != tieBreak {
		clause += ", " + tieBreak + " ASC"
	}
	return clause
}

func (r *EmployeeRepo) Count(f EmployeeFilter) (int, error) {
	where, args := buildWhere(f)

	var total int
	err := r.db.QueryRow("SELECT COUNT(*) FROM dbo.hrms_employees "+where, args...).Scan(&total)
	return total, err
}

func (r *EmployeeRepo) List(f EmployeeFilter, page, perPage int) ([]Employee, error) {
	where, args := buildWhere(f)

	offset := (page - 1) * perPage
	order := orderBy(SortableEmployee, f.Sort, f.Dir, "employee_code", "employee_code")

	// order lấy từ whitelist, offset/perPage là int -> an toàn khi nội suy vào câu lệnh.
	q := fmt.Sprintf(`SELECT employee_code, full_name, full_name_en, gender,
	                         ltd_id, ltd_name, ltd_name_en,
	                         dept_code, dept_name, job_name, hire_date, is_active, zk_userid
	                  FROM dbo.hrms_employees
	                  %s
	                  ORDER BY %s
	                  OFFSET %d ROWS FETCH NEXT %d ROWS ONLY`, where, order, offset, perPage)

	rows, err := r.db.Query(q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	var out []Employee
	for rows.Next() {
		var e Employee
		var fullName, fullNameEn, gender, ltdID, ltdName, ltdNameEn, deptCode, deptName, jobName sql.NullString
		var hireDate sql.NullTime
		var zk sql.NullInt64

		if err := rows.Scan(&e.EmployeeCode, &fullName, &fullNameEn, &gender,
			&ltdID, &ltdName, &ltdNameEn,
			&deptCode, &deptName, &jobName, &hireDate, &e.IsActive, &zk); err != nil {
			return nil, err
		}

		e.FullName, e.FullNameEn, e.Gender = fullName.String, fullNameEn.String, gender.String
		e.LtdID, e.LtdName, e.LtdNameEn = ltdID.String, ltdName.String, ltdNameEn.String
		e.DeptCode, e.DeptName, e.JobName = deptCode.String, deptName.String, jobName.String
		e.HireDate = nullTime(hireDate)
		e.ZkUserID = nullInt(zk)

		out = append(out, e)
	}
	return out, rows.Err()
}

// Find trả về hồ sơ đầy đủ, hoặc nil khi không có mã đó.
func (r *EmployeeRepo) Find(code string) (*EmployeeDetail, error) {
	const q = `SELECT employee_code, full_name, full_name_en, gender,
	                  ltd_id, ltd_name, ltd_name_en,
	                  dept_code, dept_name, job_name, job_grade_code,
	                  factory, workshop, workline, shift_code, card_no,
	                  hire_date, termination_date, is_active, zk_userid,
	                  first_synced_at, last_synced_at
	           FROM dbo.hrms_employees WHERE employee_code = @code`

	var e EmployeeDetail
	var fullName, fullNameEn, gender, ltdID, ltdName, ltdNameEn sql.NullString
	var deptCode, deptName, jobName, jobGrade, factory, workshop, workline, shiftCode, cardNo sql.NullString
	var hireDate, termDate, firstSync, lastSync sql.NullTime
	var zk sql.NullInt64

	err := r.db.QueryRow(q, sql.Named("code", code)).Scan(
		&e.EmployeeCode, &fullName, &fullNameEn, &gender,
		&ltdID, &ltdName, &ltdNameEn,
		&deptCode, &deptName, &jobName, &jobGrade,
		&factory, &workshop, &workline, &shiftCode, &cardNo,
		&hireDate, &termDate, &e.IsActive, &zk,
		&firstSync, &lastSync,
	)
	if err == sql.ErrNoRows {
		return nil, nil
	}
	if err != nil {
		return nil, err
	}

	e.FullName, e.FullNameEn, e.Gender = fullName.String, fullNameEn.String, gender.String
	e.LtdID, e.LtdName, e.LtdNameEn = ltdID.String, ltdName.String, ltdNameEn.String
	e.DeptCode, e.DeptName, e.JobName = deptCode.String, deptName.String, jobName.String
	e.JobGradeCode, e.Factory, e.Workshop = jobGrade.String, factory.String, workshop.String
	e.Workline, e.ShiftCode, e.CardNo = workline.String, shiftCode.String, cardNo.String
	e.HireDate, e.TerminationDate = nullTime(hireDate), nullTime(termDate)
	e.FirstSyncedAt, e.LastSyncedAt = nullTime(firstSync), nullTime(lastSync)
	e.ZkUserID = nullInt(zk)

	return &e, nil
}

// ListCompanies trả về danh sách pháp nhân kèm số nhân viên đang làm việc.
func (r *EmployeeRepo) ListCompanies(vnOnly bool, vnLtdIDs []string) ([]Company, error) {
	where := "WHERE is_active = 1 AND ltd_id IS NOT NULL"
	var args []any

	if vnOnly {
		in, vnArgs := namedIn("vn", vnLtdIDs)
		if in != "" {
			where += " AND ltd_id IN (" + in + ")"
			args = vnArgs
		}
	}

	rows, err := r.db.Query(
		`SELECT ltd_id, MAX(ltd_name) AS ltd_name, MAX(ltd_name_en) AS ltd_name_en, COUNT(*) AS total
		 FROM dbo.hrms_employees `+where+`
		 GROUP BY ltd_id ORDER BY COUNT(*) DESC`, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	var out []Company
	for rows.Next() {
		var c Company
		var name, nameEn sql.NullString
		if err := rows.Scan(&c.LtdID, &name, &nameEn, &c.Total); err != nil {
			return nil, err
		}
		c.LtdName, c.LtdNameEn = name.String, nameEn.String
		out = append(out, c)
	}
	return out, rows.Err()
}

// ListDepartments trả về phòng ban trong phạm vi đang lọc — để đổ vào dropdown.
func (r *EmployeeRepo) ListDepartments(f EmployeeFilter) ([]Department, error) {
	// Chỉ giữ phần phạm vi: dropdown phòng ban không được co lại theo từ khoá tìm kiếm.
	scope := EmployeeFilter{Ltd: f.Ltd, VNOnly: f.VNOnly, Status: "active", VNLtdIDs: f.VNLtdIDs}
	where, args := buildWhere(scope)

	if where == "" {
		where = "WHERE dept_code IS NOT NULL"
	} else {
		where += " AND dept_code IS NOT NULL"
	}

	rows, err := r.db.Query(
		`SELECT dept_code, MAX(dept_name) AS dept_name, COUNT(*) AS total
		 FROM dbo.hrms_employees `+where+`
		 GROUP BY dept_code ORDER BY COUNT(*) DESC`, args...)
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

// DashboardStats trả về số liệu tổng quan cho trang chủ.
func (r *EmployeeRepo) DashboardStats(vnLtdIDs []string) (DashboardStats, error) {
	var s DashboardStats

	in, args := namedIn("vn", vnLtdIDs)
	if in == "" {
		return s, fmt.Errorf("danh sách pháp nhân Việt Nam đang rỗng")
	}

	q := fmt.Sprintf(`SELECT
	        SUM(CASE WHEN is_active = 1 AND ltd_id IN (%s) THEN 1 ELSE 0 END) AS vn_active,
	        SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END)                    AS all_active,
	        SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END)                    AS inactive,
	        COUNT(*)                                                          AS total
	     FROM dbo.hrms_employees`, in)

	if err := r.db.QueryRow(q, args...).Scan(&s.VNActive, &s.AllActive, &s.Inactive, &s.Total); err != nil {
		return s, err
	}

	q2 := fmt.Sprintf(`SELECT COUNT(DISTINCT dept_code) FROM dbo.hrms_employees
	                   WHERE is_active = 1 AND dept_code IS NOT NULL AND ltd_id IN (%s)`, in)

	// Cùng bộ tham số nhưng phải tạo lại: driver không cho dùng lại slice sql.Named giữa hai câu lệnh
	// đang mở, và câu trên đã đóng khi Scan xong nên tái dùng ở đây là an toàn.
	if err := r.db.QueryRow(q2, args...).Scan(&s.VNDepartments); err != nil {
		return s, err
	}

	return s, nil
}

// ListSyncLogs trả về lịch sử các lần chạy job đồng bộ.
func (r *EmployeeRepo) ListSyncLogs(limit int) ([]SyncLog, error) {
	if limit < 1 {
		limit = 1
	}
	if limit > 200 {
		limit = 200
	}

	// TOP không nhận tham số dạng @p ở mọi vị trí — limit đã kẹp trong [1,200] nên nội suy an toàn.
	q := fmt.Sprintf(`SELECT TOP %d id, started_at, finished_at, source_rows,
	                         rows_inserted, rows_updated, rows_deactivated, status, error_message
	                  FROM dbo.hrms_employee_sync_logs ORDER BY id DESC`, limit)

	rows, err := r.db.Query(q)
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	var out []SyncLog
	for rows.Next() {
		var l SyncLog
		var started, finished sql.NullTime
		var src, ins, upd, deact sql.NullInt64
		var status, errMsg sql.NullString

		if err := rows.Scan(&l.ID, &started, &finished, &src, &ins, &upd, &deact, &status, &errMsg); err != nil {
			return nil, err
		}

		l.StartedAt, l.FinishedAt = nullTime(started), nullTime(finished)
		l.SourceRows, l.RowsInserted = nullInt(src), nullInt(ins)
		l.RowsUpdated, l.RowsDeactivated = nullInt(upd), nullInt(deact)
		l.Status, l.ErrorMessage = status.String, errMsg.String

		out = append(out, l)
	}
	return out, rows.Err()
}

func nullTime(v sql.NullTime) *time.Time {
	if !v.Valid {
		return nil
	}
	t := v.Time
	return &t
}

func nullInt(v sql.NullInt64) *int64 {
	if !v.Valid {
		return nil
	}
	n := v.Int64
	return &n
}
