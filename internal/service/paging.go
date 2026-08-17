package service

import (
	"math"
	"net/http"
	"strconv"
)

// Paging là trạng thái phân trang dùng chung cho mọi trang danh sách.
// Nhúng vào state của từng trang để template gọi được .Page, .Pages, .From… như nhau.
type Paging struct {
	PPEffective string
	ShowAll     bool
	IsManual    bool
	PerPage     int
	Page        int
	Total       int
	Pages       int
}

// From là số thứ tự dòng đầu tiên đang hiển thị.
func (p Paging) From() int {
	return (p.Page-1)*p.PerPage + 1
}

// To là số thứ tự dòng cuối cùng đang hiển thị.
func (p Paging) To() int {
	to := p.Page * p.PerPage
	if to > p.Total {
		return p.Total
	}
	return to
}

// PageFrom là số trang đầu tiên trong dải nút phân trang (tối đa 5 nút quanh trang hiện tại).
func (p Paging) PageFrom() int {
	from := p.PageTo() - 4
	if from < 1 {
		return 1
	}
	return from
}

// PageTo là số trang cuối cùng trong dải nút phân trang.
func (p Paging) PageTo() int {
	from := p.Page - 2
	if from < 1 {
		from = 1
	}
	to := from + 4
	if to > p.Pages {
		to = p.Pages
	}
	return to
}

// applyTotal chốt số trang và kẹp trang hiện tại sau khi biết tổng số dòng.
func (p *Paging) applyTotal(total int) {
	p.Total = total

	if p.ShowAll && total > 0 {
		p.PerPage = total
	}

	p.Pages = int(math.Max(1, math.Ceil(float64(total)/float64(p.PerPage))))
	if p.Page > p.Pages {
		p.Page = p.Pages
	}
}

// resolvePaging đọc tham số trang + số dòng/trang từ request.
//
// Số dòng/trang mặc định co theo chiều cao màn hình (JS đo, tự ghi cookie 'pp' — không qua form).
// Khi người dùng chọn thủ công qua dropdown, form luôn gửi kèm tham số 'pp' tường minh (kể cả
// rỗng khi chọn lại "Tự động") — chỉ request đó mới được coi là lựa chọn thật và ghi cookie
// 'pp_manual', để phân biệt với giá trị auto-fit JS tự đồng bộ (không được tính là thủ công).
//
// allowAll = false cho trang có thể lên hàng trăm nghìn dòng (nhật ký truy cập).
func resolvePaging(w http.ResponseWriter, r *http.Request, defaultPerPage int, allowAll bool) Paging {
	q := r.URL.Query()

	var ppEffective string
	var isManual bool

	if !q.Has("pp") {
		ppEffective = cookieValue(r, "pp")
		isManual = cookieValue(r, "pp_manual") == "1"
	} else if submitted := q.Get("pp"); submitted == "" {
		clearCookie(w, "pp")
		clearCookie(w, "pp_manual")
	} else {
		setCookie(w, "pp", submitted)
		setCookie(w, "pp_manual", "1")
		ppEffective, isManual = submitted, true
	}

	p := Paging{
		PPEffective: ppEffective,
		IsManual:    isManual,
		ShowAll:     allowAll && isManual && ppEffective == "all",
		PerPage:     defaultPerPage,
		Page:        currentPage(q.Get("page")),
		Pages:       1,
	}

	if n, err := strconv.Atoi(ppEffective); err == nil {
		// Thủ công: cho tới 1000 dòng/trang. Auto-fit JS: giới hạn an toàn ở 200.
		max := 200
		if isManual {
			max = 1000
		}
		p.PerPage = clamp(n, 5, max)
	}

	return p
}

func setCookie(w http.ResponseWriter, name, value string) {
	http.SetCookie(w, &http.Cookie{
		Name:   name,
		Value:  value,
		Path:   "/",
		MaxAge: 60 * 60 * 24 * 365,
	})
}

func clearCookie(w http.ResponseWriter, name string) {
	http.SetCookie(w, &http.Cookie{Name: name, Path: "/", MaxAge: -1})
}

func cookieValue(r *http.Request, name string) string {
	if c, err := r.Cookie(name); err == nil {
		return c.Value
	}
	return ""
}

// currentPage trả về trang hiện tại, tối thiểu 1.
func currentPage(raw string) int {
	n, err := strconv.Atoi(raw)
	if err != nil || n < 1 {
		return 1
	}
	return n
}

func orDefault(v, fallback string) string {
	if v == "" {
		return fallback
	}
	return v
}

func clamp(v, lo, hi int) int {
	if v < lo {
		return lo
	}
	if v > hi {
		return hi
	}
	return v
}
