// Điểm khởi động ứng dụng: nạp cấu hình, mở CSDL, dựng router, chạy HTTP server.
// KHÔNG chứa logic nghiệp vụ, KHÔNG in HTML — tương đương vai trò bootstrap.php của bản PHP.
package main

import (
	"embed"
	"fmt"
	"io/fs"
	"log"
	"net/http"
	"os"
	"time"

	"hrm_au/internal/config"
	"hrm_au/internal/database"
	"hrm_au/internal/handler"
	"hrm_au/internal/repository"
	"hrm_au/internal/service"
	"hrm_au/internal/session"
	"hrm_au/internal/view"
)

// Nhúng template và asset vào binary — nhờ vậy chỉ cần copy một file .exe là chạy được,
// không cần thư mục kèm theo. Đặt HRM_DEV=1 để đọc từ đĩa khi đang sửa giao diện.
//
//go:embed templates
var embeddedTemplates embed.FS

// Asset vẫn nằm ở public/assets vì bản PHP chưa gỡ hết và đang dùng chung thư mục này.
// Khi xoá xong PHP thì chuyển sang web/static.
//
//go:embed public/assets
var embeddedAssets embed.FS

func main() {
	if err := run(); err != nil {
		log.Fatalf("khởi động thất bại: %v", err)
	}
}

func run() error {
	baseDir, err := os.Getwd()
	if err != nil {
		return err
	}

	cfg, err := config.Load(baseDir)
	if err != nil {
		return fmt.Errorf("không đọc được cấu hình: %w", err)
	}

	conns, err := database.Open(cfg.DB)
	if err != nil {
		return fmt.Errorf("không mở được kết nối CSDL: %w", err)
	}
	defer conns.Close()

	// Kiểm tra kết nối ngay lúc khởi động: sai credential thì báo ở console,
	// đỡ hơn để người dùng thấy trang lỗi sau khi đăng nhập.
	if err := conns.App.Ping(); err != nil {
		return fmt.Errorf("không kết nối được %s: %w", cfg.DB.Database, err)
	}

	dev := os.Getenv("HRM_DEV") == "1"

	templates, err := templateFS(baseDir, dev)
	if err != nil {
		return err
	}

	renderer, err := view.New(templates, dev)
	if err != nil {
		return fmt.Errorf("không parse được template: %w", err)
	}

	assets, err := assetFS(baseDir, dev)
	if err != nil {
		return err
	}

	sessions := session.NewStore(cfg.Auth.SessionName, cfg.Auth.IdleMinutes)
	go cleanupSessions(sessions)

	empRepo := repository.NewEmployeeRepo(conns.App)
	attRepo := repository.NewAttendanceRepo(conns.App)
	logRepo := repository.NewAccessLogRepo(conns.App)
	shiftRepo := repository.NewShiftRepo(conns.HRMS)

	attendance := service.NewAttendance(attRepo, cfg)

	app := &handler.App{
		Cfg:            cfg,
		View:           renderer,
		Auth:           service.NewAuth(repository.NewAuthRepo(conns.App), logRepo, sessions),
		Employees:      service.NewEmployees(empRepo, cfg),
		Attendance:     attendance,
		ShiftTimesheet: service.NewShiftTimesheet(attendance, shiftRepo, attRepo, cfg),
		AccessLogs:     service.NewAccessLogs(logRepo, cfg),
		EmpRepo:        empRepo,
	}

	addr := fmt.Sprintf(":%d", cfg.App.Port)
	srv := &http.Server{
		Addr:              addr,
		Handler:           app.Routes(assets),
		ReadHeaderTimeout: 10 * time.Second,
	}

	log.Printf("%s đang chạy tại http://localhost%s (dev=%v)", cfg.App.Name, addr, dev)
	return srv.ListenAndServe()
}

// templateFS trả về nguồn template: đĩa khi dev, bản nhúng khi chạy thật.
func templateFS(baseDir string, dev bool) (fs.FS, error) {
	if dev {
		return os.DirFS(baseDir + "/templates"), nil
	}
	return fs.Sub(embeddedTemplates, "templates")
}

// assetFS trả về nguồn asset tĩnh, cùng nguyên tắc với templateFS.
func assetFS(baseDir string, dev bool) (fs.FS, error) {
	if dev {
		return os.DirFS(baseDir + "/public/assets"), nil
	}
	return fs.Sub(embeddedAssets, "public/assets")
}

// cleanupSessions dọn phiên hết hạn định kỳ để map phiên không phình mãi.
func cleanupSessions(s *session.Store) {
	for range time.Tick(10 * time.Minute) {
		s.Cleanup()
	}
}
