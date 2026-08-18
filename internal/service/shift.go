package service

import (
	"fmt"
	"sort"
	"time"

	"hrm_au/internal/repository"
)

// shiftPunchGrace là biên cho phép quẹt sớm trước giờ vào / muộn sau giờ ra.
const shiftPunchGrace = 4 * time.Hour

// ShiftCell là kết quả đối chiếu giờ quẹt thẻ của một ngày với ca được phân.
type ShiftCell struct {
	Ban     string
	Daytype string
	// Status: none · untracked · absent · off · unknown · partial · weekend-work · late · early · short · ok
	Status     string
	Std        int // giờ chuẩn của ca (phút)
	Work       int // giờ công tính được (phút)
	Late       int
	Early      int
	OT         int
	Night      bool
	CrossNight bool
	// Capped là số phút đã bị cắt bớt để tuần không vượt trần (xem CapWeeklyHours).
	Capped int

	// In/Out là giờ vào/ra của ĐÚNG ngày công này — với ca đêm, giờ ra thuộc ngày dương lịch hôm sau.
	In  *time.Time
	Out *time.Time
}

// ShiftSummary là số liệu cuối dòng của một người trong kỳ.
type ShiftSummary struct {
	DaysScheduled int
	DaysAbsent    int
	DaysLate      int
	Untracked     bool
	MinutesStd    int
	MinutesWork   int
	MinutesLate   int
	MinutesOT     int
	WeeksOver     int
	MinutesCut    int
}

// WeekSummary là tổng kết một tuần ISO của một người.
type WeekSummary struct {
	From        string
	To          string
	Total       int
	Sat         int
	Over        bool
	Cut         int
	CutAfterSat int
}

// ShiftLegendItem là một dòng chú thích ca hiện trên bảng.
type ShiftLegendItem struct {
	Ban   string
	Name  string
	Hours string
	Night bool
	Short string
}

// scheduleSegment là một chặng ca đã trải thành mốc thời gian tuyệt đối của ngày công.
type scheduleSegment struct {
	Start    time.Time
	End      time.Time
	Required bool
	Minutes  int
}

// shiftSchedule trải các chặng của một ca thành mốc thời gian tuyệt đối cho ngày công date.
//
// Các chặng nối tiếp nhau theo thứ tự A -> B -> C, nên chặng sau không thể bắt đầu trước khi
// chặng trước kết thúc. Không có ràng buộc này thì chặng ngoài ca 03:00-07:00 của ca đêm X
// (19:00 -> 03:00) sẽ bị neo vào sáng CÙNG ngày thay vì rạng sáng hôm sau, kéo khung ca lùi
// 16 tiếng và làm hỏng toàn bộ phép đối chiếu.
func shiftSchedule(date string, segments []repository.ShiftSegment) []scheduleSegment {
	var out []scheduleSegment
	var prevEnd time.Time

	for _, seg := range segments {
		start, ok1 := parseDateTime(date, seg.From)
		end, ok2 := parseDateTime(date, seg.To)
		if !ok1 || !ok2 {
			continue
		}

		if !end.After(start) {
			end = end.AddDate(0, 0, 1)
		}

		if !prevEnd.IsZero() && start.Before(prevEnd) {
			start = start.AddDate(0, 0, 1)
			end = end.AddDate(0, 0, 1)
		}

		out = append(out, scheduleSegment{Start: start, End: end, Required: seg.Required, Minutes: seg.Minutes})
		prevEnd = end
	}

	return out
}

// parseDateTime ghép ngày 'YYYY-MM-DD' với giờ 'HH:MM' của HRMS.
func parseDateTime(date, clock string) (time.Time, bool) {
	if t, err := time.Parse("2006-01-02 15:04", date+" "+clock); err == nil {
		return t, true
	}
	// Một số bản ghi HRMS ghi giờ dạng 'HH:MM:SS'.
	if t, err := time.Parse("2006-01-02 15:04:05", date+" "+clock); err == nil {
		return t, true
	}
	return time.Time{}, false
}

// shiftCrossesMidnight cho biết ca có phần bắt buộc vắt qua nửa đêm (ca X, X1-X4, CTX...).
func shiftCrossesMidnight(def repository.ShiftDef) bool {
	for _, seg := range def.Segments {
		if !seg.Required {
			continue
		}
		from, ok1 := parseDateTime("2000-01-01", seg.From)
		to, ok2 := parseDateTime("2000-01-01", seg.To)
		if ok1 && ok2 && !to.After(from) {
			return true
		}
	}
	return false
}

// punchPair là cặp giờ vào/ra đã chốt cho một ngày công.
type punchPair struct {
	In    time.Time
	Out   time.Time
	Count int
}

// resolveShiftPunch chốt cặp giờ vào/ra thực tế của một ngày công.
//
// Ca ngày: lấy thẳng lượt đầu và lượt cuối trong ngày.
//
// Ca đêm: một ngày công bắt đầu tối hôm nay và kết thúc rạng sáng hôm sau, trong khi
// zk_attendance_daily gom lượt quẹt theo ngày dương lịch. Nên:
//   - giờ VÀO = lượt quẹt MUỘN NHẤT của hôm nay (lượt sớm trong ngày là giờ ra của ca đêm hôm trước)
//   - giờ RA  = lượt quẹt SỚM NHẤT của hôm sau
//
// Chỉ nhận nếu mốc đó rơi trong khung ca cộng biên shiftPunchGrace — nếu không, người này
// không thực sự làm ca đó và ghép bừa sẽ ra số giờ vô lý.
//
// windowStart/windowEnd là khung của TOÀN BỘ ca kể cả chặng ngoài ca — xem ComputeShiftCell.
func resolveShiftPunch(crossNight bool, windowStart, windowEnd time.Time,
	punch, punchNext *repository.DailyPunch) *punchPair {

	if !crossNight {
		if punch == nil {
			return nil
		}
		return &punchPair{In: punch.FirstIn, Out: punch.LastOut, Count: punch.PunchCount}
	}

	var in, out *time.Time
	if punch != nil {
		v := punch.LastOut
		in = &v
	}
	if punchNext != nil {
		v := punchNext.FirstIn
		out = &v
	}

	if in != nil && (in.Before(windowStart.Add(-shiftPunchGrace)) || in.After(windowEnd)) {
		in = nil
	}
	if out != nil && (out.Before(windowStart) || out.After(windowEnd.Add(shiftPunchGrace))) {
		out = nil
	}

	if in == nil && out == nil {
		return nil
	}

	// Thiếu một đầu -> coi như chỉ có 1 lượt quẹt, không đủ để tính công.
	if in == nil || out == nil {
		only := in
		if only == nil {
			only = out
		}
		return &punchPair{In: *only, Out: *only, Count: 1}
	}

	return &punchPair{In: *in, Out: *out, Count: 2}
}

// ComputeShiftCell đối chiếu giờ quẹt thẻ của một ngày với ca được phân.
//
// Giờ công chỉ tính phần GIAO giữa khoảng có mặt và từng chặng bắt buộc của ca — không lấy
// hiệu giờ vào/ra, vì như thế sẽ tính cả nghỉ trưa (ca H nghỉ 12:00-13:00) vào công.
// Phần giao với chặng không bắt buộc (thường là chặng C) tính là tăng ca.
//
// tracked: người này có lượt quẹt nào trong kỳ không — xem nhánh 'untracked'.
// punchNext: dòng của NGÀY HÔM SAU, cần cho ca đêm (xem resolveShiftPunch).
func ComputeShiftCell(shift *repository.ShiftAssignment, def *repository.ShiftDef,
	punch *repository.DailyPunch, date string, tracked bool,
	punchNext *repository.DailyPunch) ShiftCell {

	cell := ShiftCell{Status: "none"}

	if shift == nil {
		return cell
	}
	cell.Ban, cell.Daytype = shift.Ban, shift.Daytype

	if def != nil {
		cell.Night = def.Night
	}

	// Có phân ca nhưng cả kỳ không quẹt lần nào -> gần như chắc chắn người này chấm công ở hệ
	// thống khác (chuyên gia, khối văn phòng dùng máy riêng), KHÔNG phải nghỉ việc không phép.
	// Kết luận "vắng" ở đây sẽ sai và rất dễ gây hiểu lầm khi đối chiếu lương.
	if !tracked {
		cell.Status = "untracked"
		return cell
	}

	isWorkday := shift.Daytype == repository.ShiftWorkday

	// Mã ca có trong lịch nhưng thiếu định nghĩa giờ (vd. '8Ha') -> không dám tính, chỉ nêu tên ca.
	if def == nil || len(def.Segments) == 0 {
		switch {
		case punch != nil:
			cell.Status = "unknown"
		case isWorkday:
			cell.Status = "absent"
		default:
			cell.Status = "off"
		}
		return cell
	}

	if isWorkday {
		cell.Std = def.Minutes
	}

	// Khung ca của ngày này — cần trước cả khi đọc giờ quẹt, vì ca đêm phải biết khung mới
	// quyết định được lượt quẹt nào thuộc về ca nào.
	//
	// Khung NHẬN lượt quẹt phải tính cả chặng không bắt buộc: ca X chuẩn hết lúc 03:00 nhưng
	// còn chặng ngoài ca tới 07:00, người làm hết chặng đó ra lúc ~07:00 — lấy biên theo chặng
	// bắt buộc sẽ loại nhầm chính giờ ra thật.
	schedule := shiftSchedule(date, def.Segments)
	if len(schedule) == 0 {
		cell.Status = "unknown"
		return cell
	}

	crossNight := shiftCrossesMidnight(*def)
	cell.CrossNight = crossNight

	windowStart := schedule[0].Start
	windowEnd := schedule[len(schedule)-1].End

	pair := resolveShiftPunch(crossNight, windowStart, windowEnd, punch, punchNext)
	if pair == nil {
		if isWorkday {
			cell.Status = "absent"
		} else {
			cell.Status = "off"
		}
		return cell
	}

	in := pair.In
	cell.In = &in
	if pair.Count > 1 {
		out := pair.Out
		cell.Out = &out
	}

	if pair.Count == 1 {
		cell.Status = "partial"
		return cell
	}

	// Ngày nghỉ theo lịch (thứ bảy / chủ nhật) mà vẫn có mặt -> toàn bộ tính tăng ca,
	// không xét trễ / sớm vì hôm đó không có giờ chuẩn nào để so.
	//
	// Vẫn cắt theo từng chặng của ca chứ không lấy trọn khoảng vào-ra: nghỉ giữa ca ngày nghỉ
	// cũng là nghỉ. Lấy trọn khoảng sẽ thổi phồng tăng ca thêm ~1 tiếng mỗi ngày cuối tuần,
	// đủ để đẩy nhầm một tuần qua trần giờ.
	if !isWorkday {
		cell.Status = "weekend-work"
		for _, seg := range schedule {
			if m := overlapMinutes(pair.In, pair.Out, seg.Start, seg.End); m > 0 {
				cell.OT += min(m, seg.Minutes)
			}
		}
		return cell
	}

	var reqStart, reqEnd time.Time

	for _, seg := range schedule {
		minutes := overlapMinutes(pair.In, pair.Out, seg.Start, seg.End)

		if seg.Required {
			// Chặng dài hơn WORKTIME khai báo thì lấy theo WORKTIME — đó mới là giờ được tính.
			cell.Work += min(minutes, seg.Minutes)

			if reqStart.IsZero() || seg.Start.Before(reqStart) {
				reqStart = seg.Start
			}
			if reqEnd.IsZero() || seg.End.After(reqEnd) {
				reqEnd = seg.End
			}
		} else {
			cell.OT += minutes
		}
	}

	if !reqStart.IsZero() {
		cell.Late = max(0, int(pair.In.Sub(reqStart).Minutes()))
		cell.Early = max(0, int(reqEnd.Sub(pair.Out).Minutes()))
	}

	switch {
	case cell.Late > 0:
		cell.Status = "late"
	case cell.Early > 0:
		cell.Status = "early"
	case cell.Work < cell.Std:
		cell.Status = "short"
	default:
		cell.Status = "ok"
	}

	return cell
}

// overlapMinutes trả số phút giao nhau giữa hai khoảng, 0 nếu không giao.
func overlapMinutes(aStart, aEnd, bStart, bEnd time.Time) int {
	start, end := aStart, aEnd
	if bStart.After(start) {
		start = bStart
	}
	if bEnd.Before(end) {
		end = bEnd
	}
	if !end.After(start) {
		return 0
	}
	return int(end.Sub(start).Minutes())
}

// SummarizeWeeks gom giờ làm theo TUẦN (thứ hai -> chủ nhật) và soi tuần nào vượt trần.
//
// Giờ tuần = giờ công + tăng ca, vì trần theo luật tính trên tổng thời gian làm việc thực tế.
// Tuần được gom theo tuần ISO nên tuần vắt qua hai tháng vẫn cộng đủ — muốn vậy thì cells
// phải chứa cả các ngày sát ngoài kỳ (xem ShiftTimesheet.Resolve).
//
// Với tuần vượt trần, tính luôn phải cắt bao nhiêu giờ tăng ca mới về dưới trần, và bỏ thứ bảy
// thì gánh được bao nhiêu phần trong số đó — nghỉ thứ bảy là cách bố trí thường dùng nhất nhưng
// nhiều tuần vượt ngay từ thứ hai đến thứ sáu nên không phải lúc nào cũng đủ.
func SummarizeWeeks(cells map[string]ShiftCell, limitMinutes int) (int, int, []WeekSummary) {
	byKey := map[string]*WeekSummary{}

	for date, c := range cells {
		total := c.Work + c.OT
		if total <= 0 {
			continue
		}

		t, err := time.Parse(repository.DateLayout, date)
		if err != nil {
			continue
		}

		year, week := t.ISOWeek()
		key := isoKey(year, week)

		w, ok := byKey[key]
		if !ok {
			monday := mondayOf(t)
			w = &WeekSummary{
				From: monday.Format(repository.DateLayout),
				To:   monday.AddDate(0, 0, 6).Format(repository.DateLayout),
			}
			byKey[key] = w
		}

		w.Total += total
		if t.Weekday() == time.Saturday {
			w.Sat += total
		}
	}

	keys := make([]string, 0, len(byKey))
	for k := range byKey {
		keys = append(keys, k)
	}
	sort.Strings(keys)

	over, cut := 0, 0
	weeks := make([]WeekSummary, 0, len(keys))

	for _, k := range keys {
		w := byKey[k]

		if w.Total > limitMinutes {
			w.Over = true
			over++

			// Số phút tăng ca phải cắt để tuần về đúng trần.
			w.Cut = w.Total - limitMinutes
			cut += w.Cut

			// Phần còn phải cắt trong T2-T6 sau khi đã cho nghỉ trọn thứ bảy.
			w.CutAfterSat = max(0, w.Total-w.Sat-limitMinutes)
		}

		weeks = append(weeks, *w)
	}

	return over, cut, weeks
}

// CapWeeklyHours cắt bớt giờ HIỂN THỊ để mỗi tuần của một người không vượt trần.
//
// Thứ tự cắt theo cách bố trí thực tế: bỏ giờ THỨ BẢY trước (cho nghỉ bù thứ bảy là cách
// thường dùng nhất), còn thiếu thì cắt tiếp GIỜ TĂNG CA của các ngày khác. Trong mỗi ngày,
// cắt tăng ca trước rồi mới tới giờ công.
//
// Cắt từ ngày muộn nhất ngược lên: phần vượt trần là phần làm thêm ở cuối tuần, không phải
// giờ của thứ hai.
//
// KHÔNG cắt giờ công chuẩn của T2–T6. Cắt vào đó là sửa lại chuyện người ta có mặt hay không,
// khác hẳn với việc không tính công cho phần vượt trần.
//
// Tuần nào cắt hết thứ bảy và tăng ca mà vẫn vượt thì để nguyên phần còn lại — cột "tuần vượt"
// vẫn đánh dấu, để trường hợp cần người xử lý tay không bị giấu đi.
func CapWeeklyHours(cells map[string]ShiftCell, limitMinutes int) {
	if limitMinutes <= 0 {
		return
	}

	weeks := map[string][]string{}
	for date := range cells {
		t, err := time.Parse(repository.DateLayout, date)
		if err != nil {
			continue
		}
		year, week := t.ISOWeek()
		key := isoKey(year, week)
		weeks[key] = append(weeks[key], date)
	}

	for _, dates := range weeks {
		total := 0
		for _, d := range dates {
			total += cells[d].Work + cells[d].OT
		}

		excess := total - limitMinutes
		if excess <= 0 {
			continue
		}

		// Muộn nhất trước.
		sort.Sort(sort.Reverse(sort.StringSlice(dates)))

		// Lượt 1: thứ bảy — cắt được cả tăng ca lẫn giờ công.
		for _, d := range dates {
			if excess <= 0 {
				break
			}
			if t, err := time.Parse(repository.DateLayout, d); err == nil && t.Weekday() == time.Saturday {
				excess -= capCellMinutes(cells, d, excess, true)
			}
		}

		// Lượt 2: các ngày còn lại — chỉ cắt tăng ca.
		for _, d := range dates {
			if excess <= 0 {
				break
			}
			if t, err := time.Parse(repository.DateLayout, d); err == nil && t.Weekday() != time.Saturday {
				excess -= capCellMinutes(cells, d, excess, false)
			}
		}
	}
}

// capCellMinutes cắt tối đa want phút khỏi một ô, tăng ca trước. Trả số phút thực sự cắt được.
func capCellMinutes(cells map[string]ShiftCell, date string, want int, includeWork bool) int {
	cell := cells[date]
	cut := 0

	if fromOT := min(want, cell.OT); fromOT > 0 {
		cell.OT -= fromOT
		cut += fromOT
		want -= fromOT
	}

	if includeWork && want > 0 {
		if fromWork := min(want, cell.Work); fromWork > 0 {
			cell.Work -= fromWork
			cut += fromWork
		}
	}

	if cut > 0 {
		cell.Capped += cut
		cells[date] = cell
	}

	return cut
}

// SummarizeCells cộng dồn các ô trong tháng của một người thành số liệu cuối dòng.
func SummarizeCells(cells map[string]ShiftCell) ShiftSummary {
	var s ShiftSummary

	for _, c := range cells {
		if c.Status == "untracked" {
			s.Untracked = true
		}
		if c.Daytype == repository.ShiftWorkday {
			s.DaysScheduled++
		}
		if c.Status == "absent" {
			s.DaysAbsent++
		}
		if c.Late > 0 {
			s.DaysLate++
		}
		s.MinutesStd += c.Std
		s.MinutesWork += c.Work
		s.MinutesLate += c.Late
		s.MinutesOT += c.OT
	}

	return s
}

// ShortLabels sinh nhãn ngắn của từng mã ca để in vừa ô lịch, đảm bảo KHÔNG hai ca nào trùng nhãn.
// Bắt đầu bằng 2 ký tự, ca nào bị đụng thì nới dần — 'CTV' và 'CTX' cùng rút thành 'CT'
// sẽ không phân biệt được trên bảng.
func ShortLabels(banIDs []string) map[string]string {
	// Giữ chỗ cho các ký hiệu không phải mã ca: nếu HRMS khai một ca tên 'CN' thì nhãn phải
	// tự nới thành 'CN...' chứ không được đụng ô "nghỉ chủ nhật".
	taken := map[string]bool{"CN": true, "T7": true}
	labels := map[string]string{}

	for _, ban := range banIDs {
		runes := []rune(ban)
		size := min(2, len(runes))

		short := string(runes[:size])
		for taken[short] && size < len(runes) {
			size++
			short = string(runes[:size])
		}

		taken[short] = true
		labels[ban] = short
	}

	return labels
}

// HoursLabel là khung giờ hiển thị của một ca: từ đầu chặng bắt buộc đầu tiên tới cuối chặng
// bắt buộc cuối. Chỉ để chú thích cho người đọc, không dùng vào phép tính.
func HoursLabel(def repository.ShiftDef) string {
	var required []repository.ShiftSegment
	for _, s := range def.Segments {
		if s.Required {
			required = append(required, s)
		}
	}
	if len(required) == 0 {
		return ""
	}
	return required[0].From + "-" + required[len(required)-1].To
}

// mondayOf trả về thứ hai của tuần chứa t.
func mondayOf(t time.Time) time.Time {
	offset := int(t.Weekday()) - int(time.Monday)
	if offset < 0 {
		offset += 7 // chủ nhật thuộc tuần bắt đầu từ thứ hai trước đó
	}
	return t.AddDate(0, 0, -offset)
}

// isoKey là khoá sắp xếp tuần ISO, dạng "2026-W33".
func isoKey(year, week int) string {
	return fmt.Sprintf("%04d-W%02d", year, week)
}
