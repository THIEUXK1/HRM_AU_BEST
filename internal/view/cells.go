package view

import (
	"fmt"
	"strconv"
	"strings"
	"time"

	"hrm_au/internal/repository"
	"hrm_au/internal/service"
)

// Cell là nội dung một ô bảng công đã sẵn sàng để in: ký hiệu, lớp CSS, chú thích.
type Cell struct {
	Text  string
	Class string
	Title string
}

// HM đổi số phút thành "8h 32p".
func HM(minutes int) string {
	return fmt.Sprintf("%dh %dp", minutes/60, minutes%60)
}

// hmOrDash là bản dùng cho ô có thể không có dữ liệu.
func hmOrDash(minutes *int) string {
	if minutes == nil {
		return "—"
	}
	return HM(*minutes)
}

// HoursShort đổi số phút thành "9.5" (giờ, 1 chữ số thập phân) cho ô hẹp trong bảng lịch.
// Trả chuỗi rỗng khi không có giờ nào — ô trống dễ đọc hơn số 0 dày đặc.
func HoursShort(minutes int) string {
	if minutes <= 0 {
		return ""
	}

	s := strconv.FormatFloat(float64(minutes)/60, 'f', 1, 64)
	s = strings.TrimSuffix(s, ".0")
	return s
}

// clock in giờ phút của một mốc thời gian.
func clock(t *time.Time) string {
	if t == nil {
		return ""
	}
	return t.Format("15:04")
}

// shiftNote dựng phần chú thích chung cho ô đã đối chiếu được với ca.
func shiftNote(c service.ShiftCell, short string, withWork bool) string {
	if short == "" {
		short = "?"
	}

	note := "Ca " + short
	if c.CrossNight {
		note += " (ca đêm — ra vào rạng sáng hôm sau)"
	}

	if c.In != nil {
		note += " · vào " + clock(c.In)
	}
	if c.Out != nil {
		note += " · ra " + clock(c.Out)
		if c.CrossNight {
			note += " hôm sau"
		}
	}

	if c.Std > 0 {
		note += " · chuẩn " + HM(c.Std)
	}
	if withWork && c.Work > 0 {
		note += " · công " + HM(c.Work)
	}
	if c.OT > 0 {
		note += " · tăng ca " + HM(c.OT)
	}

	return note
}

// TsCell dựng ô của bảng công tháng — ô hiển thị SỐ GIỜ.
func TsCell(c service.ShiftCell, short string) Cell {
	note := shiftNote(c, short, false)

	if c.Capped > 0 {
		note += " · ĐÃ CẮT " + HM(c.Capped) + " cho khỏi vượt trần tuần"

		// Cắt hết sạch giờ thì ô sẽ trống trơn, nhìn không khác gì ngày không đi làm -> hiện '0'
		// để thấy rõ là ngày có đi làm nhưng phần giờ đó đã bị cắt.
		if c.Work <= 0 && c.OT <= 0 {
			return Cell{"0", "ts-satoff", note}
		}
	}

	switch c.Status {
	case "late":
		return Cell{HoursShort(c.Work), "ts-late", note + " · ĐI TRỄ " + HM(c.Late)}
	case "early":
		return Cell{HoursShort(c.Work), "ts-early", note + " · VỀ SỚM " + HM(c.Early)}
	case "short":
		return Cell{HoursShort(c.Work), "ts-short", note + " · thiếu giờ so với ca"}
	case "weekend-work":
		// Ngày nghỉ theo lịch mà đi làm -> toàn bộ là tăng ca, ô hiện chính số giờ tăng ca.
		return Cell{HoursShort(c.OT), "ts-otday", note + " · LÀM NGÀY NGHỈ, toàn bộ tính tăng ca"}
	case "absent":
		return Cell{"×", "ts-absent", note + " · KHÔNG CÓ LƯỢT QUẸT NÀO"}
	case "partial":
		return Cell{"!", "ts-partial", note + " · chỉ 1 lượt quẹt"}
	case "untracked":
		return Cell{"·", "ts-untracked",
			note + " · cả kỳ không quẹt máy ZKTime lần nào — không kết luận là vắng"}
	case "off":
		return Cell{"", "", "Ngày nghỉ theo lịch"}
	case "unknown":
		return Cell{"?", "ts-untracked", note + " · mã ca không có trong danh mục HRMS"}
	default:
		return Cell{HoursShort(c.Work), "ts-ok", note}
	}
}

// TsPlain dựng ô của bảng công tháng khi kỳ KHÔNG có phân ca — ô là thời gian có mặt.
func TsPlain(p *repository.DailyPunch) Cell {
	if p == nil {
		return Cell{}
	}

	title := formatDateStr(p.WorkDate) + " · vào " + p.FirstIn.Format("15:04")

	if p.PunchCount == 1 {
		return Cell{"!", "ts-partial", title + " · chỉ có 1 lượt quẹt"}
	}

	title += " · ra " + p.LastOut.Format("15:04") + " · " + hmOrDash(p.WorkMinutes)

	text := ""
	if p.WorkMinutes != nil {
		text = HoursShort(*p.WorkMinutes)
	}
	return Cell{text, "", title}
}

// DgCell dựng ô của bảng công theo ngày — ô hiển thị KÝ HIỆU CA.
//
// Mỗi trạng thái phải có ký hiệu RIÊNG, không được chỉ khác màu: phần lớn nhân viên cùng một ca
// nên nếu ô nào cũng in mã ca thì "đúng giờ" và "làm ngày nghỉ" trông y hệt nhau. Quy ước:
// nhãn ngắn của mã ca là gốc, thêm một dấu hậu tố cho các trường hợp bất thường.
//
// Các ký hiệu KHÔNG phải mã ca đều dùng glyph không phải chữ cái để không đụng mã ca nào.
func DgCell(c service.ShiftCell, short string) Cell {
	sym := short
	if c.Ban == "" {
		sym = "—"
	}

	note := shiftNote(c, c.Ban, true)

	switch c.Status {
	case "untracked":
		return Cell{"·", "unknown", note + " · cả kỳ không có lượt quẹt nào trên máy ZKTime — nhiều khả năng" +
			" chấm công ở hệ thống khác, KHÔNG kết luận là vắng"}

	case "late":
		title := note + " · ĐI TRỄ " + HM(c.Late)
		if c.Early > 0 {
			title += " · về sớm " + HM(c.Early)
		}
		return Cell{sym + "*", "late", title}

	case "early":
		return Cell{sym + "'", "early", note + " · VỀ SỚM " + HM(c.Early)}

	case "short":
		return Cell{sym + "-", "short", note + " · thiếu giờ so với ca"}

	// Không dùng chữ "V" cho vắng: đã có ca tên V (ca sáng), hai thứ khác hẳn nhau mà trùng ký hiệu.
	case "absent":
		return Cell{"×", "absent", note + " · KHÔNG CÓ LƯỢT QUẸT NÀO"}

	case "off":
		label := "T7"
		if c.Daytype == "V3" {
			label = "CN"
		}
		return Cell{label, "weekend", "Ngày nghỉ theo lịch — không đi làm"}

	case "weekend-work":
		return Cell{sym + "+", "work-weekend", note + " · LÀM NGÀY NGHỈ"}

	case "partial":
		return Cell{"!", "partial", note + " · chỉ 1 lượt quẹt, không đủ để tính công"}

	case "unknown":
		return Cell{sym + "?", "unknown",
			note + " · mã ca không có trong danh mục HRMS, không tính được giờ chuẩn"}

	default:
		return Cell{sym, "ok", note}
	}
}

// DgPlain dựng ô của bảng công theo ngày khi kỳ KHÔNG có phân ca.
func DgPlain(p *repository.DailyPunch, isWeekend bool) Cell {
	if p == nil {
		if isWeekend {
			return Cell{"CN", "weekend", "Cuối tuần — không có dữ liệu"}
		}
		return Cell{"—", "off", "Không có dữ liệu chấm công"}
	}

	in := p.FirstIn.Format("15:04")

	if p.PunchCount == 1 {
		return Cell{"!", "partial",
			fmt.Sprintf("Chỉ 1 lượt quẹt lúc %s — thiếu dữ liệu để tính giờ", in)}
	}

	title := fmt.Sprintf("Vào %s · ra %s", in, p.LastOut.Format("15:04"))
	if p.WorkMinutes != nil {
		title += " · " + HM(*p.WorkMinutes)
	}

	// Dùng '✓' chứ không phải 'X': đã có ca tên X (ca đêm), trùng ký hiệu là đọc nhầm ngay.
	class := "work"
	if isWeekend {
		class = "work-weekend"
		title += " · làm cuối tuần"
	}
	return Cell{"✓", class, title}
}

// WeekNotes dựng chú thích cho cột "Tuần vượt" / "Cần cắt": tuần nào vượt bao nhiêu và
// phương án cắt — nghỉ thứ bảy trước, thiếu bao nhiêu thì cắt tiếp tăng ca T2–T6.
func WeekNotes(weeks []service.WeekSummary) string {
	var notes []string

	for _, w := range weeks {
		if !w.Over {
			continue
		}

		var how string
		switch {
		case w.Sat <= 0:
			how = "tuần này không làm T7 → cắt " + HM(w.Cut) + " tăng ca T2–T6"
		case w.CutAfterSat <= 0:
			how = "nghỉ T7 (−" + HM(w.Sat) + ") là đủ"
		default:
			how = "nghỉ T7 (−" + HM(w.Sat) + ") + cắt thêm " + HM(w.CutAfterSat) + " tăng ca T2–T6"
		}

		notes = append(notes, formatDateStr(w.From)+"–"+formatDateStr(w.To)+": "+HM(w.Total)+
			", vượt "+HM(w.Cut)+" → "+how)
	}

	return strings.Join(notes, " | ")
}

// OverDates trả tập ngày thuộc tuần vượt trần, để tô nền cả tuần trên bảng.
func OverDates(weeks []service.WeekSummary) map[string]bool {
	out := map[string]bool{}

	for _, w := range weeks {
		if !w.Over {
			continue
		}
		from, err1 := time.Parse(repository.DateLayout, w.From)
		to, err2 := time.Parse(repository.DateLayout, w.To)
		if err1 != nil || err2 != nil {
			continue
		}
		for d := from; !d.After(to); d = d.AddDate(0, 0, 1) {
			out[d.Format(repository.DateLayout)] = true
		}
	}

	return out
}

// TsCellFor chọn đúng cách dựng ô cho bảng công tháng: có phân ca thì tính theo ca,
// chưa có thì quay về thời gian có mặt. Template chỉ gọi hàm này, khỏi tra hai tầng map.
func TsCellFor(s service.ShiftTimesheetState, code string, uid int64, date string) Cell {
	if c := s.Cell(code, date); c != nil {
		return TsCell(*c, s.ShortLabel(c.Ban))
	}
	return TsPlain(s.Punch(uid, date))
}

// DgCellFor là bản tương ứng cho bảng công theo ngày.
func DgCellFor(s service.ShiftTimesheetState, code string, uid int64, date string, isWeekend bool) Cell {
	if c := s.Cell(code, date); c != nil {
		return DgCell(*c, s.ShortLabel(c.Ban))
	}
	return DgPlain(s.Punch(uid, date), isWeekend)
}

// dowVi là tên thứ viết tắt tiếng Việt.
var dowVi = map[time.Weekday]string{
	time.Sunday: "CN", time.Monday: "T2", time.Tuesday: "T3", time.Wednesday: "T4",
	time.Thursday: "T5", time.Friday: "T6", time.Saturday: "T7",
}

// DowOf trả tên thứ viết tắt của một ngày 'YYYY-MM-DD'.
func DowOf(date string) string {
	t, err := time.Parse(repository.DateLayout, date)
	if err != nil {
		return ""
	}
	return dowVi[t.Weekday()]
}

// IsWeekendDate cho biết một ngày 'YYYY-MM-DD' có rơi vào cuối tuần không.
func IsWeekendDate(date string) bool {
	t, err := time.Parse(repository.DateLayout, date)
	if err != nil {
		return false
	}
	return t.Weekday() == time.Saturday || t.Weekday() == time.Sunday
}

// IsSaturday cho biết một ngày 'YYYY-MM-DD' có phải thứ bảy không — thứ bảy của tuần vượt
// là ứng viên đầu tiên cho nghỉ bù nên được đánh dấu riêng.
func IsSaturday(date string) bool {
	t, err := time.Parse(repository.DateLayout, date)
	return err == nil && t.Weekday() == time.Saturday
}

// formatDateStr đổi 'YYYY-MM-DD' sang 'dd/mm/yyyy' cho chuỗi chú thích.
func formatDateStr(date string) string {
	t, err := time.Parse(repository.DateLayout, date)
	if err != nil {
		return date
	}
	return t.Format("02/01/2006")
}
