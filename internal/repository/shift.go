package repository

import (
	"database/sql"
	"fmt"
	"sort"
	"strings"
	"sync"
	"time"
)

// ShiftWorkday là loại ngày "ngày làm việc" trong KQ_CALENDAR.
// V1 ngày làm việc · V2 thứ bảy · V3 chủ nhật · V4 ngày lễ.
const ShiftWorkday = "V1"

// shiftCalendarFallback là bảng phân ca của HRMS từ 2026 trở đi. Tên có hậu tố "_Backup"
// nhưng đây là nguồn chính thức (chủ dự án xác nhận 2026-08-17), không phải bảng nháp.
const shiftCalendarFallback = "KQ_CALENDAR_Backup"

// shiftCodeChunk là số mã nhân viên tối đa cho mỗi câu lệnh: SQL Server chỉ nhận 2100 tham số,
// phải chừa chỗ cho @from/@to nên lấy tròn 2000.
const shiftCodeChunk = 2000

// shiftCacheTTL là thời gian nhớ kết quả dò nguồn phân ca.
//
// Bản PHP dùng biến static nên chỉ nhớ trong một request. Tiến trình Go sống lâu nên nhớ mãi
// sẽ khiến dữ liệu HRMS mới đồng bộ không bao giờ được nhận ra — đặt hạn ngắn để vừa tránh
// truy vấn thừa trong một lần tải trang, vừa tự cập nhật sau vài phút.
const shiftCacheTTL = 5 * time.Minute

// ShiftSource là nguồn phân ca phục vụ một năm.
type ShiftSource struct {
	Table   string
	Daytype bool // bảng có sẵn cột DEF_WORK_DAYTYPE hay không
}

// ShiftSegment là một chặng giờ của ca.
type ShiftSegment struct {
	From     string // "HH:MM"
	To       string
	Minutes  int
	Required bool // MUSTBAN_YN = 1: giờ công bắt buộc; chặng còn lại là khung tăng ca
}

// ShiftDef là định nghĩa một ca kèm các chặng giờ.
type ShiftDef struct {
	Name     string
	Note     string
	Night    bool
	Minutes  int // tổng giờ công bắt buộc
	Segments []ShiftSegment
}

// ShiftAssignment là ca được phân cho một người trong một ngày.
type ShiftAssignment struct {
	Ban     string
	Daytype string
}

// ShiftRepo đọc phân ca từ CSDL HRMS — CHỈ ĐỌC, không ghi gì sang đó.
//
//	dbo.KQ_CALENDAR_<năm>  — mỗi nhân viên / mỗi ngày một dòng: ca nào, loại ngày gì
//	dbo.DEF_KQ_BAN_M       — danh mục ca (tên, ca đêm hay không)
//	dbo.DEF_KQ_BAN_D       — giờ vào/ra từng chặng của mỗi ca
//
// Nối với nhân viên qua employee_code = HR_HR_GH.
type ShiftRepo struct {
	db *sql.DB

	mu       sync.Mutex
	sources  map[string]*ShiftSource // theo năm
	srcAt    map[string]time.Time
	rangeVal [2]string
	rangeAt  time.Time
}

func NewShiftRepo(db *sql.DB) *ShiftRepo {
	return &ShiftRepo{
		db:      db,
		sources: map[string]*ShiftSource{},
		srcAt:   map[string]time.Time{},
	}
}

// tableHasRows cho biết bảng có dòng nào trong khoảng ngày không.
// table phải là hằng hoặc tên đã đối chiếu sys.tables — không nhận từ người dùng.
func (r *ShiftRepo) tableHasRows(table, from, to string) (bool, error) {
	var one int
	err := r.db.QueryRow(
		fmt.Sprintf("SELECT TOP 1 1 FROM dbo.%s WHERE WORK_DATE >= @from AND WORK_DATE <= @to", table),
		sql.Named("from", from), sql.Named("to", to)).Scan(&one)

	if err == sql.ErrNoRows {
		return false, nil
	}
	if err != nil {
		return false, err
	}
	return true, nil
}

// CalendarSource trả nguồn phân ca cho kỳ 'YYYY-MM', hoặc nil nếu không bảng nào có dòng.
//
// Phải ĐẾM DÒNG chứ không chỉ kiểm tên bảng: KQ_CALENDAR_2026 và _2027 vẫn tồn tại nhưng rỗng,
// kiểm theo tên thì kỳ 2026 sẽ trỏ vào bảng rỗng và không bao giờ tìm tới bảng dự phòng.
func (r *ShiftRepo) CalendarSource(month string) (*ShiftSource, error) {
	if len(month) < 4 {
		return nil, nil
	}
	year := month[:4]

	r.mu.Lock()
	if at, ok := r.srcAt[year]; ok && time.Since(at) < shiftCacheTTL {
		src := r.sources[year]
		r.mu.Unlock()
		return src, nil
	}
	r.mu.Unlock()

	from, to := year+"-01-01", year+"-12-31"
	table := "KQ_CALENDAR_" + year

	var exists int
	err := r.db.QueryRow("SELECT 1 FROM sys.tables WHERE name = @t", sql.Named("t", table)).Scan(&exists)
	if err != nil && err != sql.ErrNoRows {
		return nil, err
	}

	var found *ShiftSource

	if err == nil {
		has, err := r.tableHasRows(table, from, to)
		if err != nil {
			return nil, err
		}
		if has {
			found = &ShiftSource{Table: table, Daytype: true}
		}
	}

	if found == nil {
		has, err := r.tableHasRows(shiftCalendarFallback, from, to)
		if err != nil {
			return nil, err
		}
		if has {
			found = &ShiftSource{Table: shiftCalendarFallback, Daytype: false}
		}
	}

	r.mu.Lock()
	r.sources[year], r.srcAt[year] = found, time.Now()
	r.mu.Unlock()

	return found, nil
}

// NormalizeDaytype chuẩn hoá loại ngày về dạng 'V1'…'V4'.
//
// Hai bảng ghi KHÁC ĐỊNH DẠNG cùng một thứ: KQ_CALENDAR_2025 ghi 'V1'/'V4', KQ_CALENDAR_2026
// ghi '1'/'4'. So thẳng chuỗi thì kỳ 2026 không khớp ShiftWorkday, mọi ngày thành ngày nghỉ —
// giờ chuẩn về 0 và toàn bộ giờ làm bị dồn sang tăng ca, số liệu sai mà nhìn vẫn có vẻ hợp lý.
//
// Không có giá trị (bảng dự phòng thiếu cột) thì suy theo thứ trong tuần.
func NormalizeDaytype(raw, date string) string {
	raw = strings.TrimSpace(raw)
	if raw == "" {
		return DaytypeFromDate(date)
	}

	digits := strings.TrimLeft(raw, "Vv")
	if digits == "" {
		return raw
	}
	for _, c := range digits {
		if c < '0' || c > '9' {
			return raw
		}
	}
	return "V" + digits
}

// DaytypeFromDate suy loại ngày từ thứ trong tuần, cho bảng thiếu cột DEF_WORK_DAYTYPE.
//
// Đối chiếu KQ_CALENDAR_2025 quý I: T2–T6 = V1, T7 = V2, CN = V3 — thuần tuý theo thứ.
// KHÔNG suy được V4 (ngày lễ) vì nó phụ thuộc lịch nghỉ công bố từng năm. Hệ quả: ngày lễ bị
// tính như ngày làm việc, ai nghỉ lễ sẽ bị đếm là vắng.
//
// Chỉ dùng khi bảng nguồn thiếu cột. Quy ước T7/CN cũng không cố định giữa các năm — 2026 có
// chủ nhật ghi cả 2 lẫn 3 — nên đây là phương án chống lỗi, không phải nguồn đáng tin.
func DaytypeFromDate(date string) string {
	t, err := time.Parse(DateLayout, date)
	if err != nil {
		return ShiftWorkday
	}

	switch t.Weekday() {
	case time.Sunday:
		return "V3"
	case time.Saturday:
		return "V2"
	default:
		return ShiftWorkday
	}
}

// MonthRange trả khoảng kỳ có phân ca trong HRMS, dạng ("2017-10", "2025-12").
// Trả ("", "") nếu không đọc được — tầng trên phải chịu được.
//
// Lấy MIN/MAX WORK_DATE chứ không phải YM: WORK_DATE là cột đầu của khoá phân cụm nên
// chỉ tốn một lần seek, còn quét YM trên 1,5 triệu dòng thì mất cả giây.
func (r *ShiftRepo) MonthRange() (string, string, error) {
	r.mu.Lock()
	if !r.rangeAt.IsZero() && time.Since(r.rangeAt) < shiftCacheTTL {
		v := r.rangeVal
		r.mu.Unlock()
		return v[0], v[1], nil
	}
	r.mu.Unlock()

	// Chỉ bảng theo năm (KQ_CALENDAR_2024…), loại _HIS / _LTD / _TEMP.
	const listTables = `SELECT t.name
	                      FROM sys.tables t
	                      JOIN sys.partitions p ON p.object_id = t.object_id AND p.index_id IN (0, 1)
	                     WHERE t.name LIKE 'KQ[_]CALENDAR[_]20[0-9][0-9]'
	                     GROUP BY t.name
	                    HAVING SUM(p.rows) > 0`

	rows, err := r.db.Query(listTables)
	if err != nil {
		return "", "", err
	}

	var tables []string
	for rows.Next() {
		var name string
		if err := rows.Scan(&name); err != nil {
			rows.Close()
			return "", "", err
		}
		tables = append(tables, name)
	}
	rows.Close()
	if err := rows.Err(); err != nil {
		return "", "", err
	}

	var min, max sql.NullTime

	if len(tables) > 0 {
		sort.Strings(tables)
		first, last := tables[0], tables[len(tables)-1]

		// Tên bảng lấy từ sys.tables, không phải từ người dùng -> an toàn khi nội suy.
		if err := r.db.QueryRow("SELECT MIN(WORK_DATE) FROM dbo." + first).Scan(&min); err != nil {
			return "", "", err
		}
		if err := r.db.QueryRow("SELECT MAX(WORK_DATE) FROM dbo." + last).Scan(&max); err != nil {
			return "", "", err
		}
	}

	// Phân ca từ 2026 nằm ở bảng dự phòng, không thuộc bảng KQ_CALENDAR_<năm> nào -> bỏ qua nó
	// thì khoảng kỳ dừng ở 2025 và các kỳ 2026 sẽ bị coi như không có ca.
	var altMin, altMax sql.NullTime
	if err := r.db.QueryRow("SELECT MIN(WORK_DATE), MAX(WORK_DATE) FROM dbo."+shiftCalendarFallback).
		Scan(&altMin, &altMax); err != nil {
		return "", "", err
	}

	if altMin.Valid && (!min.Valid || altMin.Time.Before(min.Time)) {
		min = altMin
	}
	if altMax.Valid && (!max.Valid || altMax.Time.After(max.Time)) {
		max = altMax
	}

	var from, to string
	if min.Valid {
		from = min.Time.Format("2006-01")
	}
	if max.Valid {
		to = max.Time.Format("2006-01")
	}

	r.mu.Lock()
	r.rangeVal, r.rangeAt = [2]string{from, to}, time.Now()
	r.mu.Unlock()

	return from, to, nil
}

// HasData cho biết kỳ này có phân ca không — quyết định giao diện hiện cột công hay báo "chưa có ca".
func (r *ShiftRepo) HasData(from, to string) (bool, error) {
	src, err := r.CalendarSource(from[:7])
	if err != nil || src == nil {
		return false, err
	}
	return r.tableHasRows(src.Table, from, to)
}

// ListCatalog trả danh mục ca kèm các chặng giờ, khoá theo mã ca.
func (r *ShiftRepo) ListCatalog() (map[string]ShiftDef, error) {
	const q = `SELECT m.DEF_BAN_ID, m.CNAME, m.ENAME, m.REM, m.NIGHTBAN_YN,
	                  d.DEF_SUBBAN_ID, d.TOWORK_TIME, d.OFFWORK_TIME, d.WORKTIME, d.MUSTBAN_YN
	             FROM dbo.DEF_KQ_BAN_M m
	             LEFT JOIN dbo.DEF_KQ_BAN_D d ON d.DEF_BAN_ID = m.DEF_BAN_ID
	            ORDER BY m.DEF_BAN_ID, d.DEF_SUBBAN_ID`

	rows, err := r.db.Query(q)
	if err != nil {
		return nil, err
	}
	defer rows.Close()

	catalog := map[string]ShiftDef{}

	for rows.Next() {
		var id string
		var cname, ename, rem, subban, toWork, offWork sql.NullString
		var night, must sql.NullBool
		var workTime sql.NullInt64

		if err := rows.Scan(&id, &cname, &ename, &rem, &night,
			&subban, &toWork, &offWork, &workTime, &must); err != nil {
			return nil, err
		}

		def, ok := catalog[id]
		if !ok {
			// ENAME thường là mô tả tiếng Việt ("Ca sáng"), CNAME hay chỉ lặp lại mã.
			name := strings.TrimSpace(ename.String)
			if name == "" {
				name = strings.TrimSpace(cname.String)
			}
			if name == "" {
				name = id
			}
			def = ShiftDef{Name: name, Note: strings.TrimSpace(rem.String), Night: night.Bool}
		}

		if toWork.Valid && offWork.Valid {
			seg := ShiftSegment{
				From:     toWork.String,
				To:       offWork.String,
				Minutes:  int(workTime.Int64),
				Required: must.Bool,
			}
			def.Segments = append(def.Segments, seg)

			if seg.Required {
				def.Minutes += seg.Minutes
			}
		}

		catalog[id] = def
	}
	return catalog, rows.Err()
}

// ListAssignments trả phân ca của một nhóm nhân viên trong khoảng ngày.
// Kết quả là map lồng: [employee_code][work_date] => ca được phân.
//
// Chi phí ~13ms mỗi nhân viên: KQ_CALENDAR khoá phân cụm là (WORK_DATE, HR_HR_GH) và không có
// index phụ trên HR_HR_GH, nên lọc theo danh sách mã luôn phải quét dải ngày. Không sửa được
// từ phía ứng dụng (HRMS là CSDL của hệ thống khác) — vì vậy chỉ truy vấn đúng số dòng đang
// hiển thị trên trang, đừng gọi cho toàn bộ danh sách.
func (r *ShiftRepo) ListAssignments(codes []string, from, to string) (map[string]map[string]ShiftAssignment, error) {
	out := map[string]map[string]ShiftAssignment{}

	codes = uniqueNonEmpty(codes)
	if len(codes) == 0 {
		return out, nil
	}

	fromYear, toYear := from[:4], to[:4]

	// Lịch chia theo năm, mà khoảng cần lấy có thể vắt qua giao thừa (tuần đầu tháng 1) -> quét
	// từng năm trong khoảng, bảng năm nào không có thì bỏ qua.
	for year := fromYear; year <= toYear; year = nextYear(year) {
		src, err := r.CalendarSource(year + "-01")
		if err != nil {
			return nil, err
		}
		if src == nil {
			continue
		}

		// Bảng dự phòng không có cột loại ngày -> chọn NULL để giữ nguyên hình dạng kết quả,
		// rồi suy theo thứ ở dưới. Làm vậy đỡ phải viết hai nhánh vòng lặp đọc dữ liệu.
		daytypeCol := "DEF_WORK_DAYTYPE"
		if !src.Daytype {
			daytypeCol = "NULL AS DEF_WORK_DAYTYPE"
		}

		// Cắt mẻ để không vượt trần 2100 tham số của SQL Server khi trang có nhiều dòng.
		for _, chunk := range chunkStrings(codes, shiftCodeChunk) {
			in, args := namedIn("c", chunk)
			args = append(args, sql.Named("from", from), sql.Named("to", to))

			q := fmt.Sprintf(`SELECT HR_HR_GH, WORK_DATE, DEF_BAN_ID, %s
			                    FROM dbo.%s
			                   WHERE WORK_DATE >= @from AND WORK_DATE <= @to
			                     AND HR_HR_GH IN (%s)`, daytypeCol, src.Table, in)

			rows, err := r.db.Query(q, args...)
			if err != nil {
				return nil, err
			}

			for rows.Next() {
				var code string
				var workDate time.Time
				var ban, daytype sql.NullString

				if err := rows.Scan(&code, &workDate, &ban, &daytype); err != nil {
					rows.Close()
					return nil, err
				}

				date := workDate.Format(DateLayout)
				dt := NormalizeDaytype(daytype.String, date)

				if out[code] == nil {
					out[code] = map[string]ShiftAssignment{}
				}
				out[code][date] = ShiftAssignment{Ban: ban.String, Daytype: dt}
			}

			err = rows.Err()
			rows.Close()
			if err != nil {
				return nil, err
			}
		}
	}

	return out, nil
}

func uniqueNonEmpty(values []string) []string {
	seen := map[string]bool{}
	out := make([]string, 0, len(values))
	for _, v := range values {
		if v == "" || seen[v] {
			continue
		}
		seen[v] = true
		out = append(out, v)
	}
	return out
}

func chunkStrings(values []string, size int) [][]string {
	var out [][]string
	for i := 0; i < len(values); i += size {
		end := i + size
		if end > len(values) {
			end = len(values)
		}
		out = append(out, values[i:end])
	}
	return out
}

func nextYear(year string) string {
	var n int
	fmt.Sscanf(year, "%d", &n)
	return fmt.Sprintf("%04d", n+1)
}
