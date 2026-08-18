// Package config nạp cấu hình ứng dụng. Chỉ chứa hằng số và giá trị mặc định — không logic nghiệp vụ.
package config

import (
	"encoding/json"
	"os"
	"path/filepath"
)

// DB là thông tin kết nối SQL Server. Cả hai CSDL nằm trên cùng server nên dùng chung credential.
type DB struct {
	Host         string `json:"host"`
	Database     string `json:"database"`
	HRMSDatabase string `json:"hrms_database"`
	Username     string `json:"username"`
	Password     string `json:"password"`
}

// App là các tham số hiển thị/nghiệp vụ chung.
type App struct {
	Name string `json:"name"`
	Port int    `json:"port"`

	PerPage int `json:"per_page"`

	// Trần giờ làm mỗi tuần, tính cả giờ công lẫn tăng ca. Vượt mức này thì bảng công
	// đánh dấu để bố trí nghỉ bù (thường là cho nghỉ thứ bảy).
	MaxWeekHours int `json:"max_week_hours"`

	// Kỳ sớm nhất người dùng được xem. Để rỗng = không chặn.
	//
	// Chốt 2026-01 vì dữ liệu trước đó không đủ tin để hiển thị: 2017–2023 có phân ca nhưng
	// không có lượt quẹt nào để đối chiếu (zk_attendance_daily bắt đầu 2024-01-01);
	// 05–12/2025 phân ca bị fill mặc định; và càng lùi càng khuyết người (2024 chỉ còn 17%
	// số người có ca là hiện được, vì danh sách lấy từ ảnh chụp nhân sự hôm nay).
	PeriodMin string `json:"period_min"`

	// Chặn trên cho kỳ mặc định của bảng công. Để rỗng = lấy kỳ mới nhất có phân ca.
	//
	// Từng đặt '2025-04' vì HRMS ngừng phân ca thật từ 05/2025 (cả công ty bị đổ về ca 'H',
	// ca đêm về 0 từ 07/2025) nên kỳ mới nhất khi đó là số liệu rỗng ruột. Nay 2026 đã có
	// phân ca thật nên bỏ chặn, mặc định về lại kỳ mới nhất.
	// Lưu ý 06/2026 cũng bị suy biến (chỉ còn 2 loại ca) — nếu kỳ mới nhất rơi vào một
	// tháng hỏng như vậy thì đặt lại mốc ở đây.
	ShiftTrustedThrough string `json:"shift_trusted_through"`
}

// Auth là tham số phiên đăng nhập.
type Auth struct {
	// Tên cookie riêng để không đụng session của ứng dụng khác chạy cùng máy.
	SessionName string `json:"session_name"`
	// Không thao tác quá số phút này thì phải đăng nhập lại — máy dùng chung ở văn phòng.
	IdleMinutes int `json:"idle_minutes"`
}

// Config là toàn bộ cấu hình của một tiến trình.
type Config struct {
	DB   DB   `json:"db"`
	App  App  `json:"app"`
	Auth Auth `json:"auth"`
	// Mã pháp nhân (LTD_ID) thuộc Việt Nam — mặc định danh sách chỉ hiện các đơn vị này.
	VNLtdIDs []string `json:"vn_ltd_ids"`
}

// defaults trả về cấu hình mặc định, cố ý không chứa credential thật.
func defaults() Config {
	return Config{
		DB: DB{
			Host:         "10.0.60.33",
			Database:     "HRM_AU2",
			HRMSDatabase: "HRMS",
		},
		App: App{
			Name:         "HRM_AU",
			Port:         8080,
			PerPage:      25,
			MaxWeekHours: 66,
			PeriodMin:    "2026-01",
		},
		Auth: Auth{
			SessionName: "HRMAUSESS",
			IdleMinutes: 60,
		},
		VNLtdIDs: []string{"30", "32", "64"},
	}
}

// Load nạp mặc định rồi ghi đè bằng config/config.local.json (đã gitignore).
// Thiếu file local thì vẫn chạy được — chỉ là không kết nối được CSDL.
func Load(baseDir string) (Config, error) {
	cfg := defaults()

	raw, err := os.ReadFile(filepath.Join(baseDir, "config", "config.local.json"))
	if os.IsNotExist(err) {
		return cfg, nil
	}
	if err != nil {
		return cfg, err
	}

	// Unmarshal đè lên struct đã có mặc định -> khoá vắng mặt trong file local giữ nguyên giá trị mặc định.
	if err := json.Unmarshal(raw, &cfg); err != nil {
		return cfg, err
	}
	return cfg, nil
}
