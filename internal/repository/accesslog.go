package repository

import (
	"database/sql"
)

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
