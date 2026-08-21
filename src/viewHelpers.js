'use strict';

/**
 * Hàm dùng cho template Nunjucks: định dạng giá trị và dựng ô bảng công.
 *
 * Đây là tầng trình bày — không truy vấn CSDL, không sửa trạng thái. Nunjucks tự escape HTML
 * nên không có hàm escape thủ công; chỗ nào tự sinh HTML (sortLink) mới đánh dấu safe.
 */

const nunjucks = require('nunjucks');

const { dateKey } = require('./repositories/common');
const accesslogsService = require('./services/accesslogs');
const shiftService = require('./services/shift');

/** Quy ước hiển thị giá trị trống của toàn app. */
const EMPTY = '—';

/** Tên thứ viết tắt tiếng Việt, khoá là getDay() của JS (0 = chủ nhật). */
const DOW_VI = { 0: 'CN', 1: 'T2', 2: 'T3', 3: 'T4', 4: 'T5', 5: 'T6', 6: 'T7' };

// ---------- Định dạng giá trị ----------

function pad(n) {
    return String(n).padStart(2, '0');
}

/** Ngày dd/mm/yyyy. */
function d(value) {
    if (!value) return EMPTY;
    const date = value instanceof Date ? value : new Date(value);
    return `${pad(date.getDate())}/${pad(date.getMonth() + 1)}/${date.getFullYear()}`;
}

/** Ngày giờ dd/mm/yyyy HH:MM. */
function dt(value) {
    if (!value) return EMPTY;
    const date = value instanceof Date ? value : new Date(value);
    return `${d(date)} ${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/** Ngày giờ kèm giây — dùng cho nhật ký và log đồng bộ. */
function dts(value) {
    if (!value) return EMPTY;
    const date = value instanceof Date ? value : new Date(value);
    return `${dt(date)}:${pad(date.getSeconds())}`;
}

/** Giờ:phút:giây. */
function clock(value) {
    if (!value) return EMPTY;
    const date = value instanceof Date ? value : new Date(value);
    return `${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}`;
}

/** Giờ:phút. */
function hhmm(value) {
    if (!value) return '';
    const date = value instanceof Date ? value : new Date(value);
    return `${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/** Đổi chuỗi 'YYYY-MM-DD' sang 'dd/mm/yyyy'. */
function dstr(dateStr) {
    const parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(dateStr || ''));
    if (!parts) return dateStr;
    return `${parts[3]}/${parts[2]}/${parts[1]}`;
}

/** Giá trị rỗng hiển thị là '—'. */
function dash(value) {
    if (value === null || value === undefined) return EMPTY;
    const text = String(value).trim();
    return text === '' ? EMPTY : text;
}

/** Số có dấu phân cách hàng nghìn. null hiển thị là '—'. */
function num(value) {
    if (value === null || value === undefined) return EMPTY;
    return Number(value).toLocaleString('en-US');
}

/** Số đếm từ cột có thể NULL; không có giá trị thì coi như 0. */
function count(value) {
    return Number(value || 0).toLocaleString('en-US');
}

/** ZKTime USERID; chưa map được thì để '—'. */
function zk(value) {
    return value === null || value === undefined ? EMPTY : String(value);
}

/** Số phút -> '8h 32p'. */
function hm(minutes) {
    if (minutes === null || minutes === undefined) return EMPTY;
    const n = Number(minutes);
    return `${Math.floor(n / 60)}h ${n % 60}p`;
}

/**
 * Số phút -> '9.5' (giờ, 1 chữ số thập phân) cho ô hẹp trong bảng lịch.
 * Trả chuỗi rỗng khi không có giờ nào — ô trống dễ đọc hơn số 0 dày đặc.
 */
function hoursShort(minutes) {
    const n = Number(minutes || 0);
    if (n <= 0) return '';
    const text = (n / 60).toFixed(1);
    return text.endsWith('.0') ? text.slice(0, -2) : text;
}

/** Tên thứ viết tắt của một ngày 'YYYY-MM-DD'. */
function dowOf(dateStr) {
    const date = shiftService.parseDate(dateStr);
    return date ? DOW_VI[date.getDay()] : '';
}

function isWeekendDate(dateStr) {
    const date = shiftService.parseDate(dateStr);
    if (!date) return false;
    const day = date.getDay();
    return day === 0 || day === 6;
}

/** Thứ bảy của tuần vượt trần là ứng viên đầu tiên cho nghỉ bù nên được đánh dấu riêng. */
function isSaturday(dateStr) {
    const date = shiftService.parseDate(dateStr);
    return date ? date.getDay() === 6 : false;
}

// ---------- Link sắp xếp / phân trang ----------

/** Dựng URL của trang hiện tại với tham số đã trộn. Giá trị rỗng bị loại cho URL gọn. */
function qs(base, overrides, target) {
    const merged = { ...base };

    for (const [key, value] of Object.entries(overrides || {})) {
        const text = value === null || value === undefined ? '' : String(value);
        if (text === '') {
            delete merged[key];
        } else {
            merged[key] = text;
        }
    }

    const params = new URLSearchParams();
    for (const key of Object.keys(merged).sort()) {
        const value = merged[key];
        if (value !== '' && value !== null && value !== undefined) {
            params.set(key, String(value));
        }
    }

    const query = params.toString();
    return query ? `${target}?${query}` : target;
}

/** Link đổi cột sắp xếp (bấm lại để đảo chiều). */
function sortLink(base, target, currentSort, currentDir, key, label) {
    const isCurrent = currentSort === key;

    let nextDir = 'asc';
    let arrow = '';

    if (isCurrent) {
        if (String(currentDir || '').toLowerCase() === 'asc') {
            nextDir = 'desc';
            arrow = ' ▲';
        } else {
            nextDir = 'asc';
            arrow = ' ▼';
        }
    }

    const href = qs(base, { sort: key, dir: nextDir, page: 1 }, target);
    const escaped = nunjucks.lib.escape(href);
    return new nunjucks.runtime.SafeString(`<a href="${escaped}">${nunjucks.lib.escape(label)}${arrow}</a>`);
}

// ---------- Ô bảng công ----------

function cell(text, css, title) {
    return { text, css, title };
}

/** Phần chú thích chung cho ô đã đối chiếu được với ca. */
function shiftNote(c, short, withWork) {
    let note = 'Ca ' + (short || '?');
    if (c.cross_night) note += ' (ca đêm — ra vào rạng sáng hôm sau)';

    if (c.in) note += ' · vào ' + hhmm(c.in);
    if (c.out) {
        note += ' · ra ' + hhmm(c.out);
        if (c.cross_night) note += ' hôm sau';
    }

    if (c.std > 0) note += ' · chuẩn ' + hm(c.std);
    if (withWork && c.work > 0) note += ' · công ' + hm(c.work);
    if (c.ot > 0) note += ' · tăng ca ' + hm(c.ot);

    return note;
}

/**
 * Ô của bảng công tháng — hiển thị SỐ GIỜ.
 * Có phân ca thì tính theo ca, chưa có thì quay về thời gian có mặt.
 */
function tsCell(state, code, uid, dateStr) {
    const c = state.cell(code, dateStr);
    if (!c) return tsPlain(state.punch(uid, dateStr));

    let note = shiftNote(c, state.short_label(c.ban), false);

    if (c.capped > 0) {
        note += ' · ĐÃ CẮT ' + hm(c.capped) + ' cho khỏi vượt trần tuần';

        // Cắt hết sạch giờ thì ô sẽ trống trơn, nhìn không khác gì ngày không đi làm -> hiện '0'
        // để thấy rõ là ngày có đi làm nhưng phần giờ đó đã bị cắt.
        if (c.work <= 0 && c.ot <= 0) {
            // Chuẩn hoá: đó là ngày cho nghỉ bù -> để TRỐNG như mọi ngày không đi làm.
            // Lý do vẫn nằm trong tooltip cho ai cần tra.
            if (state.normalize) {
                return cell('', '', note + ' · NGHỈ BÙ cho tuần vượt trần');
            }
            return cell('0', 'ts-satoff', note);
        }
    }

    switch (c.status) {
        // Không có phân ca: ô là THỜI GIAN CÓ MẶT, nên in tổng công + tăng ca chứ không tách
        // hai phần — phép tách 8h/phần dư chỉ để cắt trần tuần, không phải số liệu thật.
        case 'noshift':
            // 'có mặt' phải cộng lại phần đã cắt: sau khi cắt, work+ot là số HIỂN THỊ, nói đó là
            // thời gian có mặt thì mâu thuẫn ngay với cặp giờ vào/ra in cùng dòng.
            return cell(
                hoursShort(c.work + c.ot),
                'ts-noshift',
                `vào ${hhmm(c.in)} · ra ${hhmm(c.out)} · có mặt ${hm(c.work + c.ot + c.capped)}`
                + ' · KHÔNG CÓ PHÂN CA, số này là thời gian có mặt (gồm cả nghỉ giữa ca)'
                + (c.capped > 0 ? ' · ĐÃ CẮT ' + hm(c.capped) + ' cho khỏi vượt trần tuần' : ''),
            );
        case 'late':
            return cell(hoursShort(c.work), 'ts-late', note + ' · ĐI TRỄ ' + hm(c.late));
        case 'early':
            return cell(hoursShort(c.work), 'ts-early', note + ' · VỀ SỚM ' + hm(c.early));
        case 'short':
            return cell(hoursShort(c.work), 'ts-short', note + ' · thiếu giờ so với ca');
        case 'weekend-work':
            // Ngày nghỉ theo lịch mà đi làm -> toàn bộ là tăng ca, ô hiện chính số giờ tăng ca.
            return cell(hoursShort(c.ot), 'ts-otday', note + ' · LÀM NGÀY NGHỈ, toàn bộ tính tăng ca');
        case 'absent':
            return cell('×', 'ts-absent', note + ' · KHÔNG CÓ LƯỢT QUẸT NÀO');
        case 'partial':
            return cell('!', 'ts-partial', note + ' · chỉ 1 lượt quẹt');
        case 'untracked':
            return cell('·', 'ts-untracked', note + ' · cả kỳ không quẹt máy ZKTime lần nào — không kết luận là vắng');
        case 'off':
            return cell('', '', 'Ngày nghỉ theo lịch');
        case 'unknown':
            return cell('?', 'ts-untracked', note + ' · mã ca không có trong danh mục HRMS');
        default:
            return cell(hoursShort(c.work), 'ts-ok', note);
    }
}

/** Ô bảng công tháng khi kỳ KHÔNG có phân ca — ô là thời gian có mặt. */
function tsPlain(punch) {
    if (!punch) return cell('', '', '');

    let title = `${dstr(punch.work_date)} · vào ${hhmm(punch.first_in)}`;

    if (punch.punch_count === 1) {
        return cell('!', 'ts-partial', title + ' · chỉ có 1 lượt quẹt');
    }

    title += ` · ra ${hhmm(punch.last_out)} · ${hm(punch.work_minutes)}`;
    return cell(hoursShort(punch.work_minutes), '', title);
}

/**
 * Ô của bảng công theo ngày — hiển thị KÝ HIỆU CA.
 *
 * Mỗi trạng thái phải có ký hiệu RIÊNG, không được chỉ khác màu: phần lớn nhân viên cùng một ca
 * nên nếu ô nào cũng in mã ca thì "đúng giờ" và "làm ngày nghỉ" trông y hệt nhau. Quy ước:
 * nhãn ngắn của mã ca là gốc, thêm một dấu hậu tố cho các trường hợp bất thường.
 *
 * Các ký hiệu KHÔNG phải mã ca đều dùng glyph không phải chữ cái để không đụng mã ca nào.
 */
function dgCell(state, code, uid, dateStr, isWeekend) {
    const c = state.cell(code, dateStr);
    if (!c) return dgPlain(state.punch(uid, dateStr), isWeekend);

    const sym = c.ban ? state.short_label(c.ban) : EMPTY;
    let note = shiftNote(c, c.ban, true);

    if (c.capped > 0) {
        note += ' · đã cắt ' + hm(c.capped) + ' cho khỏi vượt trần tuần';

        // Chuẩn hoá: ngày bị cắt sạch giờ là ngày cho nghỉ bù -> để TRỐNG như mọi ngày không đi
        // làm. Giữ mã ca ở đây sẽ mâu thuẫn với số giờ đã về 0; lý do vẫn nằm trong tooltip.
        if (state.normalize && c.work <= 0 && c.ot <= 0) {
            return cell('', 'off', note + ' · NGHỈ BÙ cho tuần vượt trần');
        }
    }

    switch (c.status) {
        // Không có phân ca -> giữ ký hiệu '✓' như dgPlain vẫn dùng, chỉ nói rõ trong tooltip.
        case 'noshift':
            return cell('✓', isWeekend ? 'work-weekend' : 'work',
                `Vào ${hhmm(c.in)} · ra ${hhmm(c.out)} · có mặt ${hm(c.work + c.ot + c.capped)}`
                + ' · KHÔNG CÓ PHÂN CA, số này là thời gian có mặt (gồm cả nghỉ giữa ca)'
                + (c.capped > 0 ? ' · đã cắt ' + hm(c.capped) + ' cho khỏi vượt trần tuần' : ''));

        case 'untracked':
            return cell('·', 'unknown',
                note + ' · cả kỳ không có lượt quẹt nào trên máy ZKTime — nhiều khả năng'
                + ' chấm công ở hệ thống khác, KHÔNG kết luận là vắng');

        case 'late': {
            let title = note + ' · ĐI TRỄ ' + hm(c.late);
            if (c.early > 0) title += ' · về sớm ' + hm(c.early);
            return cell(sym + '*', 'late', title);
        }

        case 'early':
            return cell(sym + "'", 'early', note + ' · VỀ SỚM ' + hm(c.early));

        case 'short':
            return cell(sym + '-', 'short', note + ' · thiếu giờ so với ca');

        // Không dùng chữ "V" cho vắng: đã có ca tên V (ca sáng), hai thứ khác hẳn nhau mà trùng ký hiệu.
        case 'absent':
            return cell('×', 'absent', note + ' · KHÔNG CÓ LƯỢT QUẸT NÀO');

        case 'off':
            return cell(c.daytype === 'V3' ? 'CN' : 'T7', 'weekend', 'Ngày nghỉ theo lịch — không đi làm');

        case 'weekend-work':
            return cell(sym + '+', 'work-weekend', note + ' · LÀM NGÀY NGHỈ');

        case 'partial':
            return cell('!', 'partial', note + ' · chỉ 1 lượt quẹt, không đủ để tính công');

        case 'unknown':
            return cell(sym + '?', 'unknown', note + ' · mã ca không có trong danh mục HRMS, không tính được giờ chuẩn');

        default:
            return cell(sym, 'ok', note);
    }
}

/** Ô bảng công theo ngày khi kỳ KHÔNG có phân ca. */
function dgPlain(punch, isWeekend) {
    if (!punch) {
        return isWeekend
            ? cell('CN', 'weekend', 'Cuối tuần — không có dữ liệu')
            : cell(EMPTY, 'off', 'Không có dữ liệu chấm công');
    }

    const timeIn = hhmm(punch.first_in);

    if (punch.punch_count === 1) {
        return cell('!', 'partial', `Chỉ 1 lượt quẹt lúc ${timeIn} — thiếu dữ liệu để tính giờ`);
    }

    let title = `Vào ${timeIn} · ra ${hhmm(punch.last_out)}`;
    if (punch.work_minutes !== null) title += ' · ' + hm(punch.work_minutes);

    // Dùng '✓' chứ không phải 'X': đã có ca tên X (ca đêm), trùng ký hiệu là đọc nhầm ngay.
    if (isWeekend) return cell('✓', 'work-weekend', title + ' · làm cuối tuần');
    return cell('✓', 'work', title);
}

/** Chú thích cột 'Tuần vượt' / 'Đã cắt': tuần nào vượt bao nhiêu và phương án cắt. */
function weekNotes(weeks) {
    const notes = [];

    for (const w of weeks || []) {
        if (!w.over) continue;

        // Mô tả đúng việc ĐÃ làm (số do capWeeklyHours trả về), không suy ra theo công thức —
        // quy tắc cắt có nhiều nhánh nên đoán lại là sai.
        const parts = [];
        if (w.week_cut > 0) parts.push('cắt ' + hm(w.week_cut) + ' tăng ca trong tuần');
        if (w.sat_cut > 0) parts.push((w.sat_full ? 'nghỉ trọn T7' : 'cắt T7') + ' (−' + hm(w.sat_cut) + ')');

        // let, không const: nhánh "cắt hết mức vẫn vượt" ngay dưới còn nối thêm vào chuỗi này.
        let how = parts.join(' + ') || 'không cắt được gì mà không tạo ngày công lẻ';

        // Cắt hết T7 lẫn tăng ca mà vẫn dư thì phải nói rõ, kẻo chế độ chuẩn hoá làm tưởng đã xong.
        if (w.left > 0) how += ' — CẮT HẾT MỨC VẪN CÒN VƯỢT ' + hm(w.left);

        notes.push(`${dstr(w.from)}–${dstr(w.to)}: ${hm(w.total)}, vượt ${hm(w.cut)} → ${how}`);
    }

    return notes.join(' | ');
}

/**
 * Tập ngày thuộc tuần vượt trần, để tô nền cả tuần trên bảng.
 *
 * onlyUnresolved = true (chế độ chuẩn hoá): bỏ qua tuần đã cắt được về dưới trần, chỉ còn đánh
 * dấu tuần cắt hết mức cho phép mà vẫn vượt — phần thật sự cần người xử lý.
 */
function overDates(weeks, onlyUnresolved) {
    const out = new Set();

    for (const w of weeks || []) {
        if (!w.over) continue;
        if (onlyUnresolved && w.resolved) continue;

        const start = shiftService.parseDate(w.from);
        const end = shiftService.parseDate(w.to);
        if (!start || !end) continue;

        for (let cur = new Date(start); cur <= end; cur.setDate(cur.getDate() + 1)) {
            out.add(dateKey(cur));
        }
    }

    return out;
}

/** Đăng ký toàn bộ hàm trên vào môi trường Nunjucks. */
function register(env) {
    const filters = {
        d, dt, dts, clock, hhmm, dstr, dash, num, count, zk, hm,
        hoursShort, dowOf,
        logAction: accesslogsService.actionLabel,
    };

    for (const [name, fn] of Object.entries(filters)) {
        env.addFilter(name, fn);
    }

    const globals = {
        qs, sortLink, tsCell, dgCell, weekNotes, overDates, isSaturday, isWeekendDate,
    };

    for (const [name, fn] of Object.entries(globals)) {
        env.addGlobal(name, fn);
    }
}

module.exports = { register, EMPTY };
