package service

import (
	"net/http"
	"sort"
	"time"

	"hrm_au/internal/config"
	"hrm_au/internal/repository"
)

// ShiftTimesheetState là trạng thái cho các trang bảng công có tính ca.
//
// Bổ sung vào TimesheetState:
//
//	HasShift    — kỳ này có phân ca hay không
//	Shifts      — [employee_code][work_date] => ô đã tính công
//	Summaries   — [employee_code] => số liệu cuối dòng
//	Weeks       — [employee_code] => các tuần ISO, để đánh dấu tuần vượt trần
type ShiftTimesheetState struct {
	TimesheetState

	HasShift  bool
	Shifts    map[string]map[string]ShiftCell
	Summaries map[string]ShiftSummary
	Weeks     map[string][]WeekSummary

	// ShiftLegend là các ca thực sự xuất hiện trên trang này — chú thích phải giải nghĩa đúng
	// những chữ đang hiện, không thể chỉ lấy một mã làm ví dụ vì mỗi người một ca khác nhau.
	ShiftLegend    []ShiftLegendItem
	ShiftRange     [2]string
	WeekLimitHours int
}

// Cell trả ô đã tính công của một người trong một ngày, hoặc nil nếu ngày đó không có ca.
// Template gọi hàm này thay vì tự tra hai tầng map.
func (s ShiftTimesheetState) Cell(code, date string) *ShiftCell {
	if c, ok := s.Shifts[code][date]; ok {
		return &c
	}
	return nil
}

// Summary trả số liệu cuối dòng của một người, hoặc nil khi kỳ không tính được công.
func (s ShiftTimesheetState) Summary(code string) *ShiftSummary {
	if sum, ok := s.Summaries[code]; ok {
		return &sum
	}
	return nil
}

// Punch trả dòng quẹt thẻ thô của một người trong một ngày — dùng khi kỳ chưa có phân ca.
func (s ShiftTimesheetState) Punch(uid int64, date string) *repository.DailyPunch {
	if p, ok := s.Grid[uid][date]; ok {
		return &p
	}
	return nil
}

// ShortLabel trả nhãn ngắn của một mã ca để in vừa ô lịch.
func (s ShiftTimesheetState) ShortLabel(ban string) string {
	for _, lg := range s.ShiftLegend {
		if lg.Ban == ban {
			return lg.Short
		}
	}
	if ban == "" {
		return "?"
	}
	runes := []rune(ban)
	return string(runes[:min(2, len(runes))])
}

// ShiftTimesheet gom trạng thái cho hai trang bảng công có tính ca.
type ShiftTimesheet struct {
	attendance *Attendance
	shifts     *repository.ShiftRepo
	punches    *repository.AttendanceRepo
	cfg        config.Config
}

func NewShiftTimesheet(a *Attendance, shifts *repository.ShiftRepo,
	punches *repository.AttendanceRepo, cfg config.Config) *ShiftTimesheet {
	return &ShiftTimesheet{attendance: a, shifts: shifts, punches: punches, cfg: cfg}
}

// Resolve dựng toàn bộ state cho trang bảng công tháng và bảng công theo ngày.
func (s *ShiftTimesheet) Resolve(w http.ResponseWriter, r *http.Request) ShiftTimesheetState {
	// Mặc định mở kỳ MỚI NHẤT CÒN PHÂN CA, không phải tháng hiện tại: kỳ không có ca chỉ hiện được
	// thời gian có mặt (quẹt đầu → quẹt cuối, trung bình 11 tiếng) — rất dễ đọc nhầm thành giờ công.
	shiftFrom, shiftTo, _ := s.shifts.MonthRange()

	monthOverride := ""
	if shiftTo != "" {
		// Không lấy thẳng shiftTo: kỳ mới nhất CÓ dòng phân ca chưa chắc là kỳ có phân ca THẬT.
		// Chặn thêm ở mốc tin được (config app.shift_trusted_through) để kỳ mặc định là kỳ thực
		// sự chạy qua đủ các loại ca, kể cả ca đêm.
		monthOverride = shiftTo
		if trusted := s.cfg.App.ShiftTrustedThrough; trusted != "" && trusted < shiftTo {
			monthOverride = trusted
		}
	}

	state := ShiftTimesheetState{
		TimesheetState: s.attendance.ResolveTimesheet(w, r, monthOverride),
		Shifts:         map[string]map[string]ShiftCell{},
		Summaries:      map[string]ShiftSummary{},
		Weeks:          map[string][]WeekSummary{},
		ShiftRange:     [2]string{shiftFrom, shiftTo},
		WeekLimitHours: s.cfg.App.MaxWeekHours,
	}

	if state.Error != "" || len(state.Rows) == 0 {
		return state
	}

	if err := s.fill(&state); err != nil {
		state.Error = err.Error()
	}

	return state
}

// fill tính ô công cho từng người trên trang hiện tại.
func (s *ShiftTimesheet) fill(state *ShiftTimesheetState) error {
	has, err := s.shifts.HasData(state.From, state.To)
	if err != nil || !has {
		return err
	}

	catalog, err := s.shifts.ListCatalog()
	if err != nil {
		return err
	}

	// Nới khoảng lấy dữ liệu ra trọn tuần: tuần đầu và tuần cuối kỳ thường vắt sang tháng
	// liền kề, cắt cụt thì giờ tuần thiếu và tuần vượt trần sẽ lọt lưới. Thêm 1 ngày ở đuôi
	// cho ca đêm của ngày cuối (giờ ra rơi sang hôm sau).
	first, _ := time.Parse(repository.DateLayout, state.From)
	last, _ := time.Parse(repository.DateLayout, state.To)

	rangeFrom := mondayOf(first)
	rangeTo := mondayOf(last).AddDate(0, 0, 6)
	punchTo := rangeTo.AddDate(0, 0, 1)

	codes := make([]string, 0, len(state.Rows))
	uids := make([]int64, 0, len(state.Rows))
	for _, row := range state.Rows {
		codes = append(codes, row.EmployeeCode)
		uids = append(uids, row.ZkUserID)
	}

	assign, err := s.shifts.ListAssignments(codes,
		rangeFrom.Format(repository.DateLayout), rangeTo.Format(repository.DateLayout))
	if err != nil {
		return err
	}

	punches, err := s.punches.ListDailyByUsers(uids,
		rangeFrom.Format(repository.DateLayout), punchTo.Format(repository.DateLayout))
	if err != nil {
		return err
	}

	// Phân ca thường được xếp trọn tháng, còn máy chấm công chỉ có dữ liệu tới hôm nay.
	// Dựng ô cho những ngày chưa tới thì mỗi ngày đó thành một ô "vắng" — tháng đang chạy
	// sẽ hiện ra một mảng vắng giả kéo dài tới cuối tháng.
	_, dataThrough, err := s.punches.PunchDateRange()
	if err != nil {
		return err
	}
	if dataThrough == "" {
		dataThrough = time.Now().Format(repository.DateLayout)
	}

	// Ngày cần dựng ô: trọn các tuần chạm vào kỳ, không chỉ các ngày hiện trên bảng.
	var rangeDates []string
	for d := rangeFrom; !d.After(rangeTo); d = d.AddDate(0, 0, 1) {
		date := d.Format(repository.DateLayout)
		if date > dataThrough {
			break
		}
		rangeDates = append(rangeDates, date)
	}

	// Ngày thuộc kỳ đang xem — số liệu cuối dòng chỉ tính các ngày này.
	inMonth := map[string]bool{}
	for _, day := range state.Days {
		inMonth[day.Date] = true
	}

	limitMinutes := state.WeekLimitHours * 60
	legend := map[string]ShiftLegendItem{}

	for i, row := range state.Rows {
		code := row.EmployeeCode
		daily := punches[row.ZkUserID]
		cells := map[string]ShiftCell{}

		// Không có lượt quẹt nào trong kỳ -> không đủ căn cứ để kết luận vắng (xem ComputeShiftCell).
		tracked := len(state.Grid[row.ZkUserID]) > 0

		for _, date := range rangeDates {
			shift, ok := assign[code][date]
			if !ok {
				continue
			}

			var def *repository.ShiftDef
			if d, ok := catalog[shift.Ban]; ok {
				def = &d
			}

			next := ""
			if t, err := time.Parse(repository.DateLayout, date); err == nil {
				next = t.AddDate(0, 0, 1).Format(repository.DateLayout)
			}

			cells[date] = ComputeShiftCell(&shift, def,
				punchOrNil(daily, date), date, tracked, punchOrNil(daily, next))
		}

		// Đo tuần vượt trần TRƯỚC khi cắt: đo sau thì tuần nào cũng vừa đúng trần, cột
		// "tuần vượt" và "giờ cắt" sẽ luôn bằng 0 và giấu mất chuyện đã can thiệp.
		over, _, weeks := SummarizeWeeks(cells, limitMinutes)
		CapWeeklyHours(cells, limitMinutes)

		state.Shifts[code] = cells
		state.Weeks[code] = weeks

		// Số liệu cuối dòng chỉ tính các ngày THUỘC KỲ đang xem — ngày mượn của tháng liền kề
		// chỉ để cộng đủ giờ tuần, không được cộng vào công của tháng này.
		monthCells := map[string]ShiftCell{}
		for date, c := range cells {
			if inMonth[date] {
				monthCells[date] = c
			}
		}

		// Giờ đã cắt là số THỰC SỰ cắt được, không phải số cần cắt: tuần nào thứ bảy và
		// tăng ca cộng lại vẫn không đủ bù phần vượt thì cắt được ít hơn.
		actualCut := 0
		for _, c := range cells {
			actualCut += c.Capped
		}

		summary := SummarizeCells(monthCells)
		summary.WeeksOver = over
		summary.MinutesCut = actualCut

		state.Summaries[code] = summary
		state.Rows[i].ShiftSummary = summary

		for _, c := range monthCells {
			if c.Ban == "" {
				continue
			}
			if _, seen := legend[c.Ban]; seen {
				continue
			}

			item := ShiftLegendItem{Ban: c.Ban, Name: "không có trong danh mục HRMS", Night: c.CrossNight}
			if def, ok := catalog[c.Ban]; ok {
				item.Name = def.Name
				item.Hours = HoursLabel(def)
			}
			legend[c.Ban] = item
		}
	}

	bans := make([]string, 0, len(legend))
	for ban := range legend {
		bans = append(bans, ban)
	}
	sort.Strings(bans)

	short := ShortLabels(bans)
	for _, ban := range bans {
		item := legend[ban]
		item.Short = short[ban]
		state.ShiftLegend = append(state.ShiftLegend, item)
	}

	state.HasShift = true
	return nil
}

func punchOrNil(daily map[string]repository.DailyPunch, date string) *repository.DailyPunch {
	if date == "" {
		return nil
	}
	if p, ok := daily[date]; ok {
		return &p
	}
	return nil
}
