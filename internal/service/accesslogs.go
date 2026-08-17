package service

import (
	"net/http"
	"regexp"
	"strings"

	"hrm_au/internal/config"
	"hrm_au/internal/repository"
)

// LogAction là một hành động được ghi nhận, kèm nhãn hiển thị.
type LogAction struct {
	Key   string
	Label string
}

// LogActions là các hành động được ghi nhận — đổ vào dropdown lọc và dùng để chặn giá trị lạ.
var LogActions = []LogAction{
	{"view", "Xem dữ liệu"},
	{"login", "Đăng nhập"},
	{"logout", "Đăng xuất"},
	{"login_failed", "Đăng nhập thất bại"},
	{"password_change", "Đổi mật khẩu"},
}

// LogActionLabel trả nhãn tiếng Việt của một hành động; mã lạ thì in nguyên mã.
func LogActionLabel(key string) string {
	for _, a := range LogActions {
		if a.Key == key {
			return a.Label
		}
	}
	return key
}

// AccessLogsState là trạng thái trang nhật ký truy cập.
type AccessLogsState struct {
	Paging

	Filters repository.LogFilter
	Rows    []repository.LogRow
	Users   []string
	Actions []LogAction
	Error   string
}

// AccessLogs gom trạng thái cho trang nhật ký truy cập.
type AccessLogs struct {
	repo *repository.AccessLogRepo
	cfg  config.Config
}

func NewAccessLogs(repo *repository.AccessLogRepo, cfg config.Config) *AccessLogs {
	return &AccessLogs{repo: repo, cfg: cfg}
}

var logDatePattern = regexp.MustCompile(`^\d{4}-\d{2}-\d{2}$`)

// logDateOrEmpty nhận ngày dạng yyyy-mm-dd (input type=date), sai định dạng thì bỏ qua bộ lọc.
func logDateOrEmpty(value string) string {
	if logDatePattern.MatchString(value) {
		return value
	}
	return ""
}

// Resolve đọc bộ lọc từ request và truy vấn nhật ký.
func (a *AccessLogs) Resolve(w http.ResponseWriter, r *http.Request) AccessLogsState {
	q := r.URL.Query()

	// Chỉ nhận hành động có trong bảng LogActions — giá trị lạ coi như không lọc.
	action := ""
	for _, a := range LogActions {
		if a.Key == q.Get("action") {
			action = a.Key
			break
		}
	}

	state := AccessLogsState{
		// Nhật ký có thể lên hàng trăm nghìn dòng -> không cho "tất cả".
		Paging:  resolvePaging(w, r, a.cfg.App.PerPage, false),
		Actions: LogActions,
		Filters: repository.LogFilter{
			Q:      strings.TrimSpace(q.Get("q")),
			User:   q.Get("user"),
			Action: action,
			From:   logDateOrEmpty(q.Get("from")),
			To:     logDateOrEmpty(q.Get("to")),
			Sort:   orDefault(q.Get("sort"), "occurred_at"),
			Dir:    orDefault(q.Get("dir"), "desc"),
		},
	}

	total, err := a.repo.Count(state.Filters)
	if err != nil {
		state.Error = err.Error()
		return state
	}
	state.applyTotal(total)

	if state.Rows, err = a.repo.List(state.Filters, state.Page, state.PerPage); err != nil {
		state.Error = err.Error()
		return state
	}

	if state.Users, err = a.repo.ListUsernames(); err != nil {
		state.Error = err.Error()
	}

	return state
}
