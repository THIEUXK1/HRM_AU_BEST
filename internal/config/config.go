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

	// Kỳ cuối cùng mà phân ca HRMS còn là số liệu THẬT — dùng làm kỳ mặc định khi mở
	// bảng công. HRMS ngừng phân ca từ 05/2025: KQ_CALENDAR các kỳ sau vẫn đủ dòng
	// nhưng cả công ty bị đổ về ca 'H' (số ca khác nhau tụt từ 17–20 xuống 2, số dòng
	// ca đêm về 0 từ 07/2025). Mở mặc định vào kỳ đó thì bảng trông như chạy đúng mà
	// thực chất không đi qua ca đêm hay ca V lần nào.
	// Để rỗng để quay lại lấy kỳ mới nhất có bất kỳ dòng phân ca nào.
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
			Name:                "HRM_AU",
			Port:                8080,
			PerPage:             25,
			MaxWeekHours:        66,
			ShiftTrustedThrough: "2025-04",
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
