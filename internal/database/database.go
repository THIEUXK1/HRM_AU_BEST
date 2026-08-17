// Package database là hạ tầng kết nối CSDL. Không chứa truy vấn nghiệp vụ — chỗ đó là internal/repository.
package database

import (
	"database/sql"
	"fmt"
	"net/url"

	_ "github.com/microsoft/go-mssqldb"

	"hrm_au/internal/config"
)

// Conns gom các kết nối dùng chung cho cả tiến trình.
//
// Dùng kết nối riêng sang HRMS thay vì gọi chéo "HRMS.dbo.…" từ kết nối HRM_AU2 vì hai CSDL khác
// collation (Chinese_PRC_CI_AS vs SQL_Latin1_General_CP1_CI_AS) — gọi chéo bắt buộc phải
// chèn COLLATE vào mọi phép so sánh chuỗi, vừa rối vừa làm mất index.
type Conns struct {
	App  *sql.DB // HRM_AU2
	HRMS *sql.DB // HRMS — CHỈ ĐỌC
}

// Open mở cả hai pool kết nối. database/sql tự quản pool nên không cần singleton thủ công như bản PHP.
func Open(c config.DB) (*Conns, error) {
	app, err := openOne(c, c.Database)
	if err != nil {
		return nil, err
	}

	hrms, err := openOne(c, c.HRMSDatabase)
	if err != nil {
		app.Close()
		return nil, err
	}

	return &Conns{App: app, HRMS: hrms}, nil
}

// Close đóng mọi kết nối. Gọi khi tiến trình kết thúc.
func (c *Conns) Close() {
	if c.App != nil {
		c.App.Close()
	}
	if c.HRMS != nil {
		c.HRMS.Close()
	}
}

func openOne(c config.DB, database string) (*sql.DB, error) {
	dsn := fmt.Sprintf(
		"sqlserver://%s:%s@%s?database=%s&encrypt=true&TrustServerCertificate=true",
		url.QueryEscape(c.Username),
		url.QueryEscape(c.Password),
		c.Host,
		url.QueryEscape(database),
	)

	db, err := sql.Open("sqlserver", dsn)
	if err != nil {
		return nil, err
	}

	// App chạy trong LAN cho vài chục người dùng — pool nhỏ là đủ, tránh giữ nhiều kết nối rỗi trên server.
	db.SetMaxOpenConns(20)
	db.SetMaxIdleConns(5)

	return db, nil
}
