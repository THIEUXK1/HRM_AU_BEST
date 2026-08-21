'use strict';

/**
 * Phép tính công theo ca: đối chiếu giờ quẹt thẻ với ca được phân.
 *
 * Dùng chung cho bảng công tháng (ô số giờ) và bảng công theo ngày (ô ký hiệu) — hai trang
 * khác nhau ở cách trình bày, phép tính thì y hệt.
 */

const shiftRepo = require('../repositories/shift');
const { dateKey } = require('../repositories/common');

/** Biên cho phép quẹt sớm trước giờ vào / muộn sau giờ ra, tính bằng mili giây. */
const PUNCH_GRACE_MS = 4 * 60 * 60 * 1000;

const MINUTE_MS = 60 * 1000;
const DAY_MS = 24 * 60 * 60 * 1000;

/** Ô rỗng: ngày không có phân ca. */
function emptyCell() {
    return {
        ban: '',
        daytype: '',
        // none · untracked · absent · off · unknown · partial · weekend-work · late · early · short · ok
        status: 'none',
        std: 0, // giờ chuẩn của ca (phút)
        work: 0, // giờ công tính được (phút)
        late: 0,
        early: 0,
        ot: 0,
        night: false,
        cross_night: false,
        // Số phút đã bị cắt bớt để tuần không vượt trần (xem capWeeklyHours).
        capped: 0,
        // Giờ vào/ra của ĐÚNG ngày công này — với ca đêm, giờ ra thuộc ngày dương lịch hôm sau.
        in: null,
        out: null,
    };
}

/** Ghép ngày 'YYYY-MM-DD' với giờ 'HH:MM' (hoặc 'HH:MM:SS') của HRMS. */
function parseDateTime(dateStr, clock) {
    const d = /^(\d{4})-(\d{2})-(\d{2})$/.exec(dateStr);
    const t = /^(\d{1,2}):(\d{2})(?::(\d{2}))?$/.exec(String(clock || '').trim());
    if (!d || !t) return null;

    return new Date(
        Number(d[1]),
        Number(d[2]) - 1,
        Number(d[3]),
        Number(t[1]),
        Number(t[2]),
        Number(t[3] || 0),
    );
}

/**
 * Trải các chặng của một ca thành mốc thời gian tuyệt đối cho ngày công dateStr.
 *
 * Các chặng nối tiếp nhau theo thứ tự A -> B -> C, nên chặng sau không thể bắt đầu trước khi
 * chặng trước kết thúc. Không có ràng buộc này thì chặng ngoài ca 03:00-07:00 của ca đêm X
 * (19:00 -> 03:00) sẽ bị neo vào sáng CÙNG ngày thay vì rạng sáng hôm sau, kéo khung ca lùi
 * 16 tiếng và làm hỏng toàn bộ phép đối chiếu.
 */
function buildSchedule(dateStr, segments) {
    const schedule = [];
    let prevEnd = null;

    for (const seg of segments) {
        let start = parseDateTime(dateStr, seg.from);
        let end = parseDateTime(dateStr, seg.to);
        if (!start || !end) continue;

        if (end <= start) {
            end = new Date(end.getTime() + DAY_MS);
        }

        if (prevEnd !== null && start < prevEnd) {
            start = new Date(start.getTime() + DAY_MS);
            end = new Date(end.getTime() + DAY_MS);
        }

        schedule.push({ start, end, required: seg.required, minutes: seg.minutes });
        prevEnd = end;
    }

    return schedule;
}

/** Ca có phần bắt buộc vắt qua nửa đêm (ca X, X1-X4, CTX...). */
function crossesMidnight(def) {
    for (const seg of def.segments) {
        if (!seg.required) continue;
        const start = parseDateTime('2000-01-01', seg.from);
        const end = parseDateTime('2000-01-01', seg.to);
        if (start && end && end <= start) return true;
    }
    return false;
}

/**
 * Chốt cặp giờ vào/ra thực tế của một ngày công.
 *
 * Ca ngày: lấy thẳng lượt đầu và lượt cuối trong ngày.
 *
 * Ca đêm: một ngày công bắt đầu tối hôm nay và kết thúc rạng sáng hôm sau, trong khi
 * zk_attendance_daily gom lượt quẹt theo ngày dương lịch. Nên:
 *   - giờ VÀO = lượt quẹt MUỘN NHẤT của hôm nay (lượt sớm trong ngày là giờ ra của ca đêm hôm trước)
 *   - giờ RA  = lượt quẹt SỚM NHẤT của hôm sau
 *
 * Chỉ nhận nếu mốc đó rơi trong khung ca cộng biên PUNCH_GRACE_MS — nếu không, người này
 * không thực sự làm ca đó và ghép bừa sẽ ra số giờ vô lý.
 *
 * windowStart/windowEnd là khung của TOÀN BỘ ca kể cả chặng ngoài ca — xem computeCell.
 */
function resolvePunch(crossNight, windowStart, windowEnd, punch, punchNext) {
    if (!crossNight) {
        if (!punch) return null;
        return { in: punch.first_in, out: punch.last_out, count: punch.punch_count };
    }

    let timeIn = punch ? punch.last_out : null;
    let timeOut = punchNext ? punchNext.first_in : null;

    if (timeIn && (timeIn.getTime() < windowStart.getTime() - PUNCH_GRACE_MS || timeIn > windowEnd)) {
        timeIn = null;
    }
    if (timeOut && (timeOut < windowStart || timeOut.getTime() > windowEnd.getTime() + PUNCH_GRACE_MS)) {
        timeOut = null;
    }

    if (!timeIn && !timeOut) return null;

    // Thiếu một đầu -> coi như chỉ có 1 lượt quẹt, không đủ để tính công.
    if (!timeIn || !timeOut) {
        const only = timeIn || timeOut;
        return { in: only, out: only, count: 1 };
    }

    return { in: timeIn, out: timeOut, count: 2 };
}

/** Số phút giao nhau giữa hai khoảng, 0 nếu không giao. */
function overlapMinutes(aStart, aEnd, bStart, bEnd) {
    const start = Math.max(aStart.getTime(), bStart.getTime());
    const end = Math.min(aEnd.getTime(), bEnd.getTime());
    if (end <= start) return 0;
    return Math.floor((end - start) / MINUTE_MS);
}

/**
 * Đối chiếu giờ quẹt thẻ của một ngày với ca được phân.
 *
 * Giờ công chỉ tính phần GIAO giữa khoảng có mặt và từng chặng bắt buộc của ca — không lấy
 * hiệu giờ vào/ra, vì như thế sẽ tính cả nghỉ trưa (ca H nghỉ 12:00-13:00) vào công.
 * Phần giao với chặng không bắt buộc (thường là chặng C) tính là tăng ca.
 *
 * tracked: người này có lượt quẹt nào trong kỳ không — xem nhánh 'untracked'.
 * punchNext: dòng của NGÀY HÔM SAU, cần cho ca đêm (xem resolvePunch).
 */
function computeCell(shift, def, punch, dateStr, tracked = true, punchNext = null) {
    const cell = emptyCell();

    if (!shift) return cell;

    cell.ban = shift.ban;
    cell.daytype = shift.daytype;
    if (def) cell.night = def.night;

    // Có phân ca nhưng cả kỳ không quẹt lần nào -> gần như chắc chắn người này chấm công ở hệ
    // thống khác (chuyên gia, khối văn phòng dùng máy riêng), KHÔNG phải nghỉ việc không phép.
    // Kết luận "vắng" ở đây sẽ sai và rất dễ gây hiểu lầm khi đối chiếu lương.
    if (!tracked) {
        cell.status = 'untracked';
        return cell;
    }

    const isWorkday = shift.daytype === shiftRepo.WORKDAY;

    // Mã ca có trong lịch nhưng thiếu định nghĩa giờ (vd. '8Ha') -> không dám tính, chỉ nêu tên ca.
    if (!def || def.segments.length === 0) {
        cell.status = punch ? 'unknown' : isWorkday ? 'absent' : 'off';
        return cell;
    }

    if (isWorkday) {
        cell.std = def.minutes;
    }

    // Khung ca của ngày này — cần trước cả khi đọc giờ quẹt, vì ca đêm phải biết khung mới
    // quyết định được lượt quẹt nào thuộc về ca nào.
    //
    // Khung NHẬN lượt quẹt phải tính cả chặng không bắt buộc: ca X chuẩn hết lúc 03:00 nhưng
    // còn chặng ngoài ca tới 07:00, người làm hết chặng đó ra lúc ~07:00 — lấy biên theo chặng
    // bắt buộc sẽ loại nhầm chính giờ ra thật.
    const schedule = buildSchedule(dateStr, def.segments);
    if (schedule.length === 0) {
        cell.status = 'unknown';
        return cell;
    }

    cell.cross_night = crossesMidnight(def);

    const pair = resolvePunch(cell.cross_night, schedule[0].start, schedule[schedule.length - 1].end, punch, punchNext);
    if (!pair) {
        cell.status = isWorkday ? 'absent' : 'off';
        return cell;
    }

    cell.in = pair.in;
    if (pair.count > 1) cell.out = pair.out;

    if (pair.count === 1) {
        cell.status = 'partial';
        return cell;
    }

    // Ngày nghỉ theo lịch (thứ bảy / chủ nhật) mà vẫn có mặt -> toàn bộ tính tăng ca,
    // không xét trễ / sớm vì hôm đó không có giờ chuẩn nào để so.
    //
    // Vẫn cắt theo từng chặng của ca chứ không lấy trọn khoảng vào-ra: nghỉ giữa ca ngày nghỉ
    // cũng là nghỉ. Lấy trọn khoảng sẽ thổi phồng tăng ca thêm ~1 tiếng mỗi ngày cuối tuần,
    // đủ để đẩy nhầm một tuần qua trần giờ.
    if (!isWorkday) {
        cell.status = 'weekend-work';
        for (const seg of schedule) {
            const minutes = overlapMinutes(pair.in, pair.out, seg.start, seg.end);
            if (minutes > 0) cell.ot += Math.min(minutes, seg.minutes);
        }
        return cell;
    }

    let reqStart = null;
    let reqEnd = null;

    for (const seg of schedule) {
        const minutes = overlapMinutes(pair.in, pair.out, seg.start, seg.end);

        if (seg.required) {
            // Chặng dài hơn WORKTIME khai báo thì lấy theo WORKTIME — đó mới là giờ được tính.
            cell.work += Math.min(minutes, seg.minutes);
            reqStart = reqStart === null || seg.start < reqStart ? seg.start : reqStart;
            reqEnd = reqEnd === null || seg.end > reqEnd ? seg.end : reqEnd;
        } else {
            cell.ot += minutes;
        }
    }

    if (reqStart !== null) {
        cell.late = Math.max(0, Math.floor((pair.in.getTime() - reqStart.getTime()) / MINUTE_MS));
        cell.early = Math.max(0, Math.floor((reqEnd.getTime() - pair.out.getTime()) / MINUTE_MS));
    }

    if (cell.late > 0) {
        cell.status = 'late';
    } else if (cell.early > 0) {
        cell.status = 'early';
    } else if (cell.work < cell.std) {
        cell.status = 'short';
    } else {
        cell.status = 'ok';
    }

    return cell;
}

/** Thứ hai của tuần chứa ngày đã cho. */
function mondayOf(date) {
    const d = new Date(date);
    const offset = (d.getDay() + 6) % 7; // chủ nhật thuộc tuần bắt đầu từ thứ hai trước đó
    d.setDate(d.getDate() - offset);
    return d;
}

/** Khoá tuần ISO, dạng '2026-W33'. */
function isoWeekKey(date) {
    // Thứ năm cùng tuần quyết định tuần đó thuộc năm nào theo chuẩn ISO.
    const thursday = mondayOf(date);
    thursday.setDate(thursday.getDate() + 3);

    const firstThursday = new Date(thursday.getFullYear(), 0, 4);
    const week = 1 + Math.round((mondayOf(thursday) - mondayOf(firstThursday)) / (7 * DAY_MS));

    return `${thursday.getFullYear()}-W${String(week).padStart(2, '0')}`;
}

function parseDate(dateStr) {
    const parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(dateStr);
    return parts ? new Date(Number(parts[1]), Number(parts[2]) - 1, Number(parts[3])) : null;
}

/**
 * Gom giờ làm theo TUẦN (thứ hai -> chủ nhật) và soi tuần nào vượt trần.
 *
 * Giờ tuần = giờ công + tăng ca, vì trần theo luật tính trên tổng thời gian làm việc thực tế.
 * Tuần được gom theo tuần ISO nên tuần vắt qua hai tháng vẫn cộng đủ — muốn vậy thì cells
 * phải chứa cả các ngày sát ngoài kỳ (xem shiftTimesheet).
 *
 * Với tuần vượt trần, tính luôn phải cắt bao nhiêu giờ tăng ca mới về dưới trần, và bỏ thứ bảy
 * thì gánh được bao nhiêu phần trong số đó — nghỉ thứ bảy là cách bố trí thường dùng nhất nhưng
 * nhiều tuần vượt ngay từ thứ hai đến thứ sáu nên không phải lúc nào cũng đủ.
 */
function summarizeWeeks(cells, limitMinutes) {
    const byKey = new Map();

    for (const [dateStr, cell] of cells) {
        const total = cell.work + cell.ot;
        if (total <= 0) continue;

        const d = parseDate(dateStr);
        if (!d) continue;

        const key = isoWeekKey(d);

        if (!byKey.has(key)) {
            const monday = mondayOf(d);
            const sunday = new Date(monday);
            sunday.setDate(sunday.getDate() + 6);

            byKey.set(key, {
                from: dateKey(monday),
                to: dateKey(sunday),
                total: 0,
                sat: 0,
                over: false,
                cut: 0,
                cut_after_sat: 0,
            });
        }

        const week = byKey.get(key);
        week.total += total;
        if (d.getDay() === 6) week.sat += total;
    }

    let over = 0;
    let cut = 0;
    const weeks = [];

    for (const key of [...byKey.keys()].sort()) {
        const week = byKey.get(key);

        if (week.total > limitMinutes) {
            week.over = true;
            over++;

            // Số phút tăng ca phải cắt để tuần về đúng trần.
            week.cut = week.total - limitMinutes;
            cut += week.cut;

            // Phần còn phải cắt trong T2-T6 sau khi đã cho nghỉ trọn thứ bảy.
            week.cut_after_sat = Math.max(0, week.total - week.sat - limitMinutes);
        }

        weeks.push(week);
    }

    return { over, cut, weeks };
}

/**
 * Cắt bớt giờ HIỂN THỊ để mỗi tuần của một người không vượt trần.
 *
 * KHÔNG để lại ngày đi làm dở dang: không ngày nào được cắt xuống dưới minDayMinutes. Nửa ngày
 * công lẻ 6h vừa không giống cách bố trí thật, vừa khó đối chiếu khi tính lương. Thứ tự:
 *
 *   1. Gọt TĂNG CA các ngày trong tuần, chia đều theo tỉ lệ tăng ca của từng ngày (planWeekCut),
 *      mỗi ngày chỉ tới mức còn là ngày công đủ dài.
 *   2. Chưa đủ thì cho nghỉ TRỌN thứ bảy — bỏ cả ngày là mất nhiều hơn phần vượt nên để sau.
 *
 * Chỉ cắt TRONG CHÍNH tuần vượt. Từng có bước mượn tăng ca của ngày khác trong kỳ, nhưng nó làm
 * tuần vượt không bao giờ đi tới được bước nghỉ thứ bảy: phần vượt bị trừ sang ngày của tuần
 * khác nên excess về 0, trong khi 'left' đo trên chính tuần này -> tuần vẫn vượt, vẫn bị tô đỏ
 * mà thứ bảy thì không được cắt. Bỏ hẳn bước đó (2026-08-20).
 *
 * Trong mỗi ngày chỉ cắt TĂNG CA (trừ bước 2 bỏ trọn ngày), không đụng giờ công chuẩn.
 *
 * KHÔNG cắt giờ công chuẩn của T2-T6. Cắt vào đó là sửa lại chuyện người ta có mặt hay không,
 * khác hẳn với việc không tính công cho phần vượt trần.
 *
 * Tuần nào cắt hết thứ bảy và tăng ca mà vẫn vượt thì để nguyên phần còn lại — cột "tuần vượt"
 * vẫn đánh dấu, để trường hợp cần người xử lý tay không bị giấu đi.
 *
 * Trả Map(khoá tuần -> { left, week_cut, sat_cut, sat_full }) để tầng trên vừa biết
 * tuần nào còn vượt, vừa mô tả lại đúng việc đã làm thay vì đoán theo công thức.
 */
function capWeeklyHours(cells, limitMinutes, minDayMinutes = 8 * 60) {
    const left = new Map();
    if (limitMinutes <= 0) return left;

    const weeks = new Map();

    for (const dateStr of cells.keys()) {
        const d = parseDate(dateStr);
        if (!d) continue;

        const key = isoWeekKey(d);
        if (!weeks.has(key)) weeks.set(key, []);
        weeks.get(key).push(dateStr);
    }

    const orderedWeeks = [...weeks.keys()].sort();

    for (const key of orderedWeeks) {
        const dates = weeks.get(key);
        let excess = dates.reduce((sum, d) => sum + cells.get(d).work + cells.get(d).ot, 0) - limitMinutes;
        if (excess <= 0) continue;

        // Ngày muộn nhất trước — chỉ còn dùng cho lượt 2 (tìm thứ bảy) và để phá hoà ở phần lẻ.
        const ordered = [...dates].sort().reverse();

        // Lượt 1: gọt tăng ca các ngày TRONG TUẦN, chia đều theo tỉ lệ tăng ca của từng ngày.
        let weekCut = 0;
        for (const [dateStr, want] of planWeekCut(cells, dates, excess, minDayMinutes)) {
            const cut = capCell(cells.get(dateStr), want, false);
            weekCut += cut;
            excess -= cut;
        }

        // Lượt 2: gọt hết mức mà vẫn vượt -> cho nghỉ TRỌN thứ bảy. Chỉ tới bước này mới bỏ cả
        // ngày, vì bỏ trọn là mất nhiều hơn phần vượt.
        let satCut = 0;
        let satFull = false;
        if (excess > 0) {
            const satDate = ordered.find((d) => parseDate(d).getDay() === 6 && cells.get(d).work + cells.get(d).ot > 0);
            if (satDate) {
                const sat = cells.get(satDate);
                satCut = capCell(sat, sat.work + sat.ot, true);
                satFull = true;
                excess -= satCut;
            }
        }

        // Đo lại trên CHÍNH tuần đó sau khi đã cắt: tuần nào cắt hết mức mà vẫn vượt thì phải
        // còn dấu đỏ để người xử lý tay.
        const weekTotal = dates.reduce((sum, d) => sum + cells.get(d).work + cells.get(d).ot, 0);

        left.set(key, {
            left: Math.max(0, weekTotal - limitMinutes),
            week_cut: weekCut,
            sat_cut: satCut,
            sat_full: satFull,
        });
    }

    return left;
}

/**
 * Chia phần vượt trần của MỘT tuần cho các ngày, theo tỉ lệ tăng ca của từng ngày.
 *
 * Trước đây vét cạn từ ngày muộn nhất trở về: chủ nhật và thứ bảy bị gọt sạch tăng ca trong khi
 * thứ hai đến thứ tư còn nguyên — nhìn bảng là thấy ngay chỗ can thiệp. Chia theo tỉ lệ thì mỗi
 * ngày cùng mất khoảng chừng ấy phần trăm tăng ca của chính nó, đường giờ giữ nguyên hình dáng.
 *
 * Ngày nào phần chia vượt sức chứa (cắt thêm là thành ngày công dở dang) thì chốt ở kịch trần rồi
 * rời vòng chia, phần thiếu chia lại cho các ngày còn dư — lặp tới khi không ai tràn nữa.
 *
 * Không làm tròn: chia đúng từng phút, phần lẻ dồn theo dư số lớn nhất, hoà thì ưu tiên ngày muộn
 * hơn (phần vượt trần vốn là phần làm thêm ở cuối tuần).
 *
 * Trả Map(ngày -> số phút cắt), chỉ gồm ngày có cắt. KHÔNG sửa cells.
 */
function planWeekCut(cells, dates, excess, minDayMinutes) {
    const plan = new Map();

    // Sức chứa từng ngày: cắt tới đây là hết mức mà ngày vẫn còn là ngày công đủ dài.
    const room = new Map();
    for (const dateStr of dates) {
        const allowed = allowedCut(cells.get(dateStr), minDayMinutes);
        if (allowed > 0) room.set(dateStr, allowed);
    }

    let remain = excess;

    while (remain > 0 && room.size > 0) {
        const totalOt = [...room.keys()].reduce((sum, d) => sum + cells.get(d).ot, 0);
        if (totalOt <= 0) break;

        const share = (d) => (remain * cells.get(d).ot) / totalOt;

        // Vòng chốt: những ngày không gánh nổi phần chia của mình.
        const spilled = [...room.keys()].filter((d) => share(d) >= room.get(d));
        if (spilled.length > 0) {
            for (const d of spilled) {
                plan.set(d, (plan.get(d) || 0) + room.get(d));
                remain -= room.get(d);
                room.delete(d);
            }
            continue;
        }

        // Không ai tràn -> chia trọn phần còn lại ngay trong vòng này.
        const parts = new Map();
        for (const d of room.keys()) {
            parts.set(d, Math.floor(share(d)));
        }

        let rest = remain - [...parts.values()].reduce((sum, m) => sum + m, 0);
        const byRemainder = [...room.keys()].sort((a, b) => {
            const diff = (share(b) % 1) - (share(a) % 1);
            return diff !== 0 ? diff : (a < b ? 1 : -1);
        });

        for (const d of byRemainder) {
            if (rest <= 0) break;
            parts.set(d, parts.get(d) + 1);
            rest--;
        }

        for (const [d, minutes] of parts) {
            if (minutes > 0) plan.set(d, (plan.get(d) || 0) + minutes);
        }

        remain = rest;
    }

    return plan;
}

/**
 * Số phút TĂNG CA cắt được của một ngày mà ngày đó vẫn còn là ngày công đủ dài.
 *
 * Một công thức dùng chung cho mọi ngày: thứ bảy toàn tăng ca 8h thì cắt được 0 (đụng vào là
 * thành ngày lẻ), thứ bảy 12h cắt được 4h, ngày thường 8h công + 4h tăng ca cắt được cả 4h.
 */
function allowedCut(cell, minDayMinutes) {
    const total = cell.work + cell.ot;
    if (total <= 0) return 0;
    return Math.max(0, Math.min(cell.ot, total - minDayMinutes));
}

/** Cắt tối đa want phút khỏi một ô, tăng ca trước. Trả số phút thực sự cắt được. */
function capCell(cell, want, includeWork) {
    let cut = 0;

    const fromOt = Math.min(want, cell.ot);
    if (fromOt > 0) {
        cell.ot -= fromOt;
        cut += fromOt;
        want -= fromOt;
    }

    if (includeWork && want > 0) {
        const fromWork = Math.min(want, cell.work);
        if (fromWork > 0) {
            cell.work -= fromWork;
            cut += fromWork;
        }
    }

    cell.capped += cut;
    return cut;
}

/**
 * Ô công dựng từ THỜI GIAN CÓ MẶT, cho người không được phân ca ngày nào trong kỳ.
 *
 * Không có ca thì không biết đâu là giờ chuẩn đâu là tăng ca, nhưng vẫn phải áp được trần giờ
 * tuần — nếu không, người làm 92h/tuần mà không có ca sẽ không bị cắt và cũng không bị đánh dấu
 * (đã xảy ra: 7040 HUANG FENG HUA, kỳ 08/2026, 92,2h và 88,8h hai tuần liền).
 *
 * Quy ước: mỗi ngày coi minDayMinutes đầu là giờ công, phần dư là tăng ca — đúng thứ tự mà
 * capWeeklyHours gọt (tăng ca trước, không đụng giờ công). Đây là ƯỚC LƯỢNG, vì thời gian có
 * mặt còn gồm cả nghỉ giữa ca; status 'noshift' để view nói rõ điều đó.
 *
 * Trả null khi ngày đó không đủ căn cứ tính giờ (không quẹt, hoặc chỉ 1 lượt).
 */
function presenceCell(punch, minDayMinutes) {
    if (!punch || punch.punch_count < 2 || !punch.work_minutes) return null;

    const cell = emptyCell();
    const total = Number(punch.work_minutes);

    cell.status = 'noshift';
    cell.work = Math.min(total, minDayMinutes);
    cell.ot = Math.max(0, total - cell.work);
    cell.in = punch.first_in;
    cell.out = punch.last_out;

    return cell;
}

/** Cộng dồn các ô trong tháng của một người thành số liệu cuối dòng. */
function summarizeCells(cells) {
    const summary = {
        days_scheduled: 0,
        days_absent: 0,
        days_late: 0,
        untracked: false,
        minutes_std: 0,
        minutes_work: 0,
        minutes_late: 0,
        minutes_ot: 0,
        // Công + tăng ca. Đây mới là con số trần giờ tuần đang đo, nên cũng là con số phải hiện
        // ở cuối dòng: cắt trần gần như chỉ trừ vào tăng ca, in riêng minutes_work thì bật hay
        // tắt chuẩn hoá đều ra một số y hệt, trông như phép cắt không làm gì.
        minutes_total: 0,
        weeks_over: 0,
        weeks_unresolved: 0,
        minutes_cut: 0,
        days_comp_off: 0,
    };

    for (const cell of cells.values()) {
        if (cell.status === 'untracked') summary.untracked = true;
        if (cell.daytype === shiftRepo.WORKDAY) summary.days_scheduled++;
        if (cell.status === 'absent') summary.days_absent++;
        if (cell.late > 0) summary.days_late++;

        summary.minutes_std += cell.std;
        summary.minutes_work += cell.work;
        summary.minutes_late += cell.late;
        summary.minutes_ot += cell.ot;
        summary.minutes_total += cell.work + cell.ot;
    }

    return summary;
}

/**
 * Nhãn ngắn của từng mã ca để in vừa ô lịch, đảm bảo KHÔNG hai ca nào trùng nhãn.
 * Bắt đầu bằng 2 ký tự, ca nào bị đụng thì nới dần — 'CTV' và 'CTX' cùng rút thành 'CT'
 * sẽ không phân biệt được trên bảng.
 *
 * Giữ chỗ sẵn cho các ký hiệu không phải mã ca: nếu HRMS khai một ca tên 'CN' thì nhãn phải
 * tự nới thành 'CN…' chứ không được đụng ô "nghỉ chủ nhật".
 */
function shortLabels(banIds) {
    const taken = new Set(['CN', 'T7']);
    const labels = new Map();

    for (const ban of banIds) {
        let size = Math.min(2, ban.length);
        let short = ban.slice(0, size);

        while (taken.has(short) && size < ban.length) {
            size++;
            short = ban.slice(0, size);
        }

        taken.add(short);
        labels.set(ban, short);
    }

    return labels;
}

/**
 * Khung giờ hiển thị của một ca: từ đầu chặng bắt buộc đầu tiên tới cuối chặng bắt buộc cuối.
 * Chỉ để chú thích cho người đọc, không dùng vào phép tính.
 */
function hoursLabel(def) {
    const required = def.segments.filter((s) => s.required);
    if (required.length === 0) return '';
    return `${required[0].from}-${required[required.length - 1].to}`;
}

module.exports = {
    computeCell,
    presenceCell,
    summarizeWeeks,
    capWeeklyHours,
    summarizeCells,
    shortLabels,
    hoursLabel,
    mondayOf,
    isoWeekKey,
    parseDate,
    parseDateTime,
    buildSchedule,
    crossesMidnight,
};
