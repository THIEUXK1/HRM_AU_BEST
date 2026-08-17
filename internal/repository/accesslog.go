package repository

import (
	"database/sql"
	"fmt"
	"strings"
	"time"
)

// SortableLog là các cột được phép sắp xếp ở trang nhật ký.
var SortableLog = map[string]string{
	"occurred_at": "occurred_at",
	"username":    "username",
	"action":      "action",
	"page":        "page",
	"target_code": "target_code",
	"row_count":   "row_count",
	"ip":          "ip",
}

// LogFilter là bộ lọc của trang nhật ký truy cập.
type LogFilter struct {
	Q      string
	User   string
	Action string
	From   string // yyyy-mm-dd
	To     string
	Sort   string
	Dir    string
}

// LogRow là một dòng nhật ký đã đọc ra để hiển thị.
type LogRow struct {
	ID          int64
	OccurredAt  time.Time
	Username    string
	Action      string
	Page        string
	QueryString string
	TargetCode  string
	RowCount    *int
	IP          string
	UserAgent   string
}

// AccessLog là một dòng nhật ký "ai xem dữ liệu của ai".
//
// Bảng dbo.app_access_logs là APPEND-ONLY: chỉ INSERT và SELECT. Không có hàm sửa/xoá ở đây và
// login hrm_au_app cũng bị DENY UPDATE/DELETE ở cấp CSDL — nhật ký là bằng chứng vận hành,
// sửa được thì không còn giá trị.
type AccessLog struct {
	UserID      *int64
	Username    string
	Action      string
	Page        string
	QueryString string
	TargetCode  string
	RowCount    *int
	IP          string
	UserAgent   string
}

// AccessLogRepo ghi và đọc nhật ký truy cập.
type AccessLogRepo struct {
	db *sql.DB
}

func NewAccessLogRepo(db *sql.DB) *AccessLogRepo {
	return &AccessLogRepo{db: db}
}

// Insert ghi một dòng nhật ký. Mọi trường đã được cắt độ dài ở tầng service.
func (r *AccessLogRepo) Insert(l AccessLog) error {
	_, err := r.db.Exec(
		`INSERT INTO dbo.app_access_logs
		      (user_id, username, action, page, query_string, target_code, row_count, ip, user_agent)
		 VALUES (@uid, @uname, @action, @page, @qs, @target, @rows, @ip, @ua)`,
		sql.Named("uid", nullableInt64(l.UserID)),
		sql.Named("uname", nullableStr(l.Username)),
		sql.Named("action", l.Action),
		sql.Named("page", nullableStr(l.Page)),
		sql.Named("qs", nullableStr(l.QueryString)),
		sql.Named("target", nullableStr(l.TargetCode)),
		sql.Named("rows", nullableInt(l.RowCount)),
		sql.Named("ip", nullableStr(l.IP)),
		sql.Named("ua", nullableStr(l.UserAgent)),
	)
	return err
}

// buildLogWhere dựng WHERE + tham số cho trang nhật ký.
func buildLogWhere(f LogFilter) (string, []any) {
	var where []string
	var args []any

	if f.User != "" {
		where = append(where, "username = @user")
		args = append(args, sql.Named("user", f.User))
	}

	if f.Action != "" {
		where = append(where, "action = @action")
		args = append(args, sql.Named("action", f.Action))
	}

	// Lọc theo ngày (bao gồm cả ngày kết thúc — nên so với đầu ngày hôm sau).
	if f.From != "" {
		where = append(where, "occurred_at >= @from")
		args = append(args, sql.Named("from", f.From+" 00:00:00"))
	}
	if f.To != "" {
		where = append(where, "occurred_at < DATEADD(DAY, 1, CAST(@to AS date))")
		args = append(args, sql.Named("to", f.To))
	}

	// Tìm tự do: mã nhân viên bị xem, tên trang, hoặc IP.
	if f.Q != "" {
		where = append(where, "(target_code LIKE @q OR page LIKE @q OR ip LIKE @q)")
		args = append(args, sql.Named("q", "%"+f.Q+"%"))
	}

	if len(where) == 0 {
		return "", args
	}
	return "WHERE " + strings.Join(where, " AND "), args
}

func (r *AccessLogRepo) Count(f LogFilter) (int, error) {
	where, args := buildLogWhere(f)

	var total int
	err := r.db.QueryRow("SELECT COUNT(*) FROM dbo.app_access_logs "+where, args...).Scan(&total)
	return total, err
}

func (r *AccessLogRepo) List(f LogFilter, page, perPage int) ([]LogRow, error) {
	where, args := buildLogWhere(f)

	// Mặc định sắp xếp giảm dần theo thời điểm — nhật ký đọc từ mới về cũ.
	dir := f.Dir
	if dir == "" {
		dir = "desc"
	}
	order := orderBy(SortableLog, f.Sort, dir, "occurred_at", "id")
	offset := (page - 1) * perPage

	q := fmt.Sprintf(`SELECT id, occurred_at, username, action, page, query_string,
	                         target_code, row_count, ip, user_agent
	                  FROM dbo.app_access_logs
	                  %s
	                  ORDER BY %s
	                  OFFSET %d ROWS FETCH NEXT %d ROWS ONLY`, where, order, offset, perPage)

	rows, err := r.db.Query(q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	var out []LogRow
	for rows.Next() {
		var l LogRow
		var username, action, page, qs, target, ip, ua sql.NullString
		var rowCount sql.NullInt64

		if err := rows.Scan(&l.ID, &l.OccurredAt, &username, &action, &page, &qs,
			&target, &rowCount, &ip, &ua); err != nil {
			return nil, err
		}

		l.Username, l.Action, l.Page = username.String, action.String, page.String
		l.QueryString, l.TargetCode = qs.String, target.String
		l.IP, l.UserAgent = ip.String, ua.String
		if rowCount.Valid {
			n := int(rowCount.Int64)
			l.RowCount = &n
		}

		out = append(out, l)
	}
	return out, rows.Err()
}

// ListUsernames trả các tài khoản đã từng xuất hiện trong nhật ký — đổ vào dropdown lọc.
func (r *AccessLogRepo) ListUsernames() ([]string, error) {
	rows, err := r.db.Query(
		`SELECT DISTINCT username FROM dbo.app_access_logs
		  WHERE username IS NOT NULL ORDER BY username`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	var out []string
	for rows.Next() {
		var name string
		if err := rows.Scan(&name); err != nil {
			return nil, err
		}
		out = append(out, name)
	}
	return out, rows.Err()
}

// nullableStr biến chuỗi rỗng thành NULL — cột nhật ký để NULL khi không có dữ liệu, không phải ”.
func nullableStr(v string) any {
	if v == "" {
		return nil
	}
	return v
}

func nullableInt64(v *int64) any {
	if v == nil {
		return nil
	}
	return *v
}

func nullableInt(v *int) any {
	if v == nil {
		return nil
	}
	return *v
}
