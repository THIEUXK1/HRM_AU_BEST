// Package view render HTML. Không truy vấn CSDL, không đọc tham số HTTP —
// chỉ nhận dữ liệu đã có sẵn và in ra, đúng vai trò tầng View.
package view

import (
	"bytes"
	"fmt"
	"html/template"
	"io"
	"io/fs"
	"net/http"
	"net/url"
	"strings"
	"time"

	"hrm_au/internal/service"
)

// Data là dữ liệu truyền vào một template, tương đương mảng $data của hàm view() bản PHP.
type Data map[string]any

// Layout là phần dữ liệu mọi trang đều cần: tiêu đề, menu đang mở, người đăng nhập.
type Layout struct {
	AppName   string
	PageTitle string
	BodyClass string
	Current   string   // route đang mở, để tô đậm mục menu
	Scripts   []string // file JS nạp riêng cho trang
	User      any      // *repository.User; để any tránh việc view phụ thuộc ngược lên repository
	IsAdmin   bool
}

// NowText là mốc thời gian in trên thanh tiêu đề.
func (l Layout) NowText() string {
	return time.Now().Format("02/01/2006 15:04")
}

// Renderer giữ toàn bộ template đã parse.
//
// Mọi template nằm chung một set và được đặt tên theo đường dẫn ("employees/panel"),
// nhờ vậy một trang có thể gọi lẫn nhau y như view('employees/panel') bên PHP.
type Renderer struct {
	tpl   *template.Template
	fsys  fs.FS
	dev   bool
	funcs template.FuncMap
}

// New parse toàn bộ *.gohtml trong fsys.
// dev = true thì parse lại ở mỗi lần render, để sửa template không phải build lại binary.
func New(fsys fs.FS, dev bool) (*Renderer, error) {
	r := &Renderer{fsys: fsys, dev: dev}
	r.funcs = funcMap()

	tpl, err := r.parse()
	if err != nil {
		return nil, err
	}
	r.tpl = tpl
	return r, nil
}

func (r *Renderer) parse() (*template.Template, error) {
	return template.New("").Funcs(r.funcs).ParseFS(r.fsys, "*/*.gohtml")
}

func (r *Renderer) lookup() (*template.Template, error) {
	if !r.dev {
		return r.tpl, nil
	}
	return r.parse()
}

// Render ghi thẳng template ra response.
func (r *Renderer) Render(w io.Writer, name string, data Data) error {
	tpl, err := r.lookup()
	if err != nil {
		return err
	}

	// Render ra buffer trước: lỗi giữa chừng thì response chưa kịp dính nửa trang HTML hỏng.
	var buf bytes.Buffer
	if err := tpl.ExecuteTemplate(&buf, name, data); err != nil {
		return err
	}

	_, err = buf.WriteTo(w)
	return err
}

// RenderToString render rồi trả về chuỗi — dùng cho endpoint JSON trả HTML fragment.
func (r *Renderer) RenderToString(name string, data Data) (string, error) {
	var buf bytes.Buffer
	if err := r.Render(&buf, name, data); err != nil {
		return "", err
	}
	return buf.String(), nil
}

// RenderPage render một trang đầy đủ với Content-Type và mã trạng thái chuẩn.
func (r *Renderer) RenderPage(w http.ResponseWriter, status int, name string, data Data) {
	tpl, err := r.lookup()
	if err != nil {
		http.Error(w, "Lỗi template", http.StatusInternalServerError)
		return
	}

	var buf bytes.Buffer
	if err := tpl.ExecuteTemplate(&buf, name, data); err != nil {
		http.Error(w, "Lỗi template", http.StatusInternalServerError)
		return
	}

	w.Header().Set("Content-Type", "text/html; charset=utf-8")
	w.WriteHeader(status)
	buf.WriteTo(w)
}

// QS giữ query string hiện tại để dựng link phân trang / sắp xếp — thay cho hàm qs() bản PHP.
type QS struct {
	base   url.Values
	target string // đường dẫn trang, để link tuyệt đối khi cần
}

// NewQS tạo QS từ query của request.
func NewQS(values url.Values, target string) QS {
	clone := url.Values{}
	for k, vs := range values {
		for _, v := range vs {
			clone.Add(k, v)
		}
	}
	return QS{base: clone, target: target}
}

// With trả về query string đã trộn tham số mới. Tham số truyền theo cặp khoá/giá trị.
// Giá trị rỗng bị loại khỏi URL cho gọn.
func (q QS) With(pairs ...any) template.URL {
	merged := url.Values{}
	for k, vs := range q.base {
		for _, v := range vs {
			merged.Add(k, v)
		}
	}

	for i := 0; i+1 < len(pairs); i += 2 {
		key := fmt.Sprint(pairs[i])
		val := fmt.Sprint(pairs[i+1])
		if val == "" {
			merged.Del(key)
		} else {
			merged.Set(key, val)
		}
	}

	// Bỏ tham số rỗng còn sót từ request gốc.
	for k, vs := range merged {
		if len(vs) == 0 || vs[0] == "" {
			merged.Del(k)
		}
	}

	if len(merged) == 0 {
		return template.URL(q.target)
	}
	return template.URL(q.target + "?" + merged.Encode())
}

func funcMap() template.FuncMap {
	return template.FuncMap{
		"d":        formatDate,
		"dt":       formatDateTime,
		"dts":      formatDateTimeSec,
		"clock":    formatClock,
		"count":    formatCount,
		"dash":     dash,
		"num":      numberFormat,
		"sortLink": sortLink,
		"zk":       formatZK,
		"add":      func(a, b int) int { return a + b },
		"sub":      func(a, b int) int { return a - b },
		"mul":      func(a, b int) int { return a * b },
		"odd":      func(n int) bool { return n%2 == 1 },
		"ptime":    func(t time.Time) *time.Time { return &t },
		"seq":      seq,
		"dict":     dict,
		"ternary":  ternary,

		// Trình bày bảng công — xem cells.go.
		"hm":            HM,
		"hmp":           hmOrDash,
		"dstr":          formatDateStr,
		"dowOf":         DowOf,
		"isWeekendDate": IsWeekendDate,
		"hoursShort":    HoursShort,
		"tsCell":        TsCellFor,
		"dgCell":        DgCellFor,
		"weekNotes":     WeekNotes,
		"overDates":     OverDates,
		"isSaturday":    IsSaturday,
		"logAction":     service.LogActionLabel,
	}
}

// ternary chọn một trong hai chuỗi — thay cho toán tử ?: mà template Go không có.
func ternary(cond bool, whenTrue, whenFalse string) string {
	if cond {
		return whenTrue
	}
	return whenFalse
}

// dict gom các cặp khoá/giá trị thành map — để gọi template con với nhiều tham số.
func dict(pairs ...any) map[string]any {
	out := map[string]any{}
	for i := 0; i+1 < len(pairs); i += 2 {
		out[fmt.Sprint(pairs[i])] = pairs[i+1]
	}
	return out
}

// formatDate in ngày dd/mm/yyyy. Giá trị rỗng hiển thị là "—".
func formatDate(t *time.Time) string {
	if t == nil {
		return "—"
	}
	return t.Format("02/01/2006")
}

// formatDateTime in ngày giờ dd/mm/yyyy HH:MM.
func formatDateTime(t *time.Time) string {
	if t == nil {
		return "—"
	}
	return t.Format("02/01/2006 15:04")
}

// formatDateTimeSec in ngày giờ kèm giây — dùng cho nhật ký và log đồng bộ.
func formatDateTimeSec(t *time.Time) string {
	if t == nil {
		return "—"
	}
	return t.Format("02/01/2006 15:04:05")
}

// formatClock in giờ:phút:giây của một mốc thời gian.
func formatClock(t *time.Time) string {
	if t == nil {
		return "—"
	}
	return t.Format("15:04:05")
}

// formatCount in số đếm từ cột có thể NULL; không có giá trị thì coi như 0.
func formatCount(v *int64) string {
	if v == nil {
		return "0"
	}
	return numberFormat(int(*v))
}

// dash thay chuỗi rỗng bằng "—" — quy ước hiển thị giá trị trống của toàn app.
func dash(s string) string {
	if strings.TrimSpace(s) == "" {
		return "—"
	}
	return s
}

// formatZK in ZKTime USERID; chưa map được thì để "—".
func formatZK(v *int64) string {
	if v == nil {
		return "—"
	}
	return fmt.Sprintf("%d", *v)
}

// numberFormat chèn dấu phân cách hàng nghìn. Nhận cả int lẫn *int để template khỏi phải
// phân biệt cột có thể NULL với cột không.
func numberFormat(value any) string {
	var n int
	switch v := value.(type) {
	case int:
		n = v
	case *int:
		if v == nil {
			return "—"
		}
		n = *v
	case int64:
		n = int(v)
	default:
		return fmt.Sprint(value)
	}

	s := fmt.Sprintf("%d", n)
	neg := strings.HasPrefix(s, "-")
	if neg {
		s = s[1:]
	}

	var out []byte
	for i, c := range []byte(s) {
		if i > 0 && (len(s)-i)%3 == 0 {
			out = append(out, ',')
		}
		out = append(out, c)
	}
	if neg {
		return "-" + string(out)
	}
	return string(out)
}

// sortLink dựng link đổi cột sắp xếp (bấm lại để đảo chiều).
func sortLink(q QS, curSort, curDir, key, label string) template.HTML {
	isCurrent := curSort == key

	nextDir := "asc"
	arrow := ""
	if isCurrent {
		if strings.EqualFold(curDir, "asc") {
			nextDir, arrow = "desc", " ▲"
		} else {
			nextDir, arrow = "asc", " ▼"
		}
	}

	href := q.With("sort", key, "dir", nextDir, "page", 1)
	return template.HTML(fmt.Sprintf(`<a href="%s">%s%s</a>`,
		template.HTMLEscapeString(string(href)),
		template.HTMLEscapeString(label),
		arrow))
}

// seq trả về dãy số [from, to] để template lặp phân trang.
func seq(from, to int) []int {
	if to < from {
		return nil
	}
	out := make([]int, 0, to-from+1)
	for i := from; i <= to; i++ {
		out = append(out, i)
	}
	return out
}
