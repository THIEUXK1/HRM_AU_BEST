'use strict';

/**
 * Truy vấn phân ca từ CSDL HRMS — CHỈ ĐỌC, không ghi gì sang đó.
 *
 *   dbo.KQ_CALENDAR_<năm>  — mỗi nhân viên / mỗi ngày một dòng: ca nào, loại ngày gì
 *   dbo.DEF_KQ_BAN_M       — danh mục ca (tên, ca đêm hay không)
 *   dbo.DEF_KQ_BAN_D       — giờ vào/ra từng chặng của mỗi ca
 *
 * Nối với nhân viên qua employee_code = HR_HR_GH.
 */

const db = require('../db');
const { chunk, dateKey, monthKey, namedIn, str } = require('./common');

/** Loại ngày "ngày làm việc". V1 ngày làm việc · V2 thứ bảy · V3 chủ nhật · V4 ngày lễ. */
const WORKDAY = 'V1';

/**
 * Bảng phân ca của HRMS từ 2026 trở đi. Tên có hậu tố "_Backup" nhưng đây là nguồn chính thức
 * (chủ dự án xác nhận 2026-08-17), không phải bảng nháp.
 */
const CALENDAR_FALLBACK = 'KQ_CALENDAR_Backup';

/**
 * Kỳ mà bảng KQ_CALENDAR_<năm> CÓ dòng nhưng phân ca không dùng được — phải bỏ qua để rơi
 * xuống bảng dự phòng.
 *
 * 05–12/2025: cả công ty bị đổ về ca 'H', ca đêm về 0. Đối chiếu trên cùng người + cùng ngày
 * với KQ_CALENDAR_Backup: 01–03/2025 hai bảng khớp 97–98%, từ 05/2025 chỉ còn ~54% — và phía
 * lệch khỏi thực tế là bảng theo năm, vì Backup vẫn giữ 19–22 loại ca cùng ~20.000 dòng ca đêm
 * mỗi tháng suốt cả năm.
 *
 * Liệt kê tay chứ không dò tự động: "tháng chỉ còn vài loại ca" cũng có thể là thật (tháng
 * nghỉ dài), nên tự đoán sẽ có ngày chuyển nhầm một kỳ lành sang nguồn thiếu ngày lễ.
 */
const CALENDAR_UNTRUSTED = [['2025-05', '2025-12']];

/** Số mã nhân viên tối đa mỗi câu lệnh: SQL Server chỉ nhận 2100 tham số, chừa chỗ cho 2 tham số ngày. */
const CODE_CHUNK = 2000;

/**
 * Thời gian nhớ kết quả dò nguồn phân ca.
 *
 * Bản PHP dùng biến static nên chỉ nhớ trong một request. Tiến trình Node sống lâu nên nhớ mãi
 * sẽ khiến dữ liệu HRMS mới đồng bộ không bao giờ được nhận ra — đặt hạn ngắn để vừa tránh
 * truy vấn thừa trong một lần tải trang, vừa tự cập nhật sau vài phút.
 */
const CACHE_TTL_MS = 5 * 60 * 1000;

const sourceCache = new Map(); // kỳ 'YYYY-MM' -> { source, at }
let monthRangeCache = null; // { value, at }

/**
 * Bảng có dòng nào trong khoảng ngày không.
 * table phải là hằng hoặc tên đã đối chiếu sys.tables — không nhận từ người dùng.
 */
async function tableHasRows(table, from, to) {
    const row = await db.one(
        db.hrms(),
        `SELECT TOP 1 1 AS found FROM dbo.${table} WHERE WORK_DATE >= @from AND WORK_DATE <= @to`,
        { from, to },
    );
    return row !== null;
}

/** Ngày đầu và ngày cuối của kỳ 'YYYY-MM'. */
function monthBounds(month) {
    const year = Number(month.slice(0, 4));
    const index = Number(month.slice(5, 7)) - 1;
    return [dateKey(new Date(year, index, 1)), dateKey(new Date(year, index + 1, 0))];
}

/** Danh sách kỳ 'YYYY-MM' mà khoảng ngày [from, to] chạm vào. */
function monthsBetween(from, to) {
    const out = [];
    const last = to.slice(0, 7);

    const cursor = new Date(Number(from.slice(0, 4)), Number(from.slice(5, 7)) - 1, 1);
    while (monthKey(cursor) <= last) {
        out.push(monthKey(cursor));
        cursor.setMonth(cursor.getMonth() + 1);
    }
    return out;
}

/** Kỳ này có nằm trong danh sách bảng theo năm không đáng tin không. */
function untrusted(month) {
    return CALENDAR_UNTRUSTED.some(([lo, hi]) => month >= lo && month <= hi);
}

/**
 * Nguồn phân ca cho kỳ 'YYYY-MM', hoặc null nếu không bảng nào có dòng.
 *
 * Chọn theo TỪNG KỲ chứ không theo năm: 2025 có nửa năm đầu dùng được ở bảng theo năm (còn
 * loại ngày lễ V4) và nửa cuối phải lấy từ bảng dự phòng. Chọn theo năm thì buộc phải hi sinh
 * một trong hai nửa.
 *
 * Phải ĐẾM DÒNG chứ không chỉ kiểm tên bảng: KQ_CALENDAR_2027 vẫn tồn tại nhưng rỗng, kiểm
 * theo tên thì kỳ đó sẽ trỏ vào bảng rỗng và không bao giờ tìm tới bảng dự phòng.
 */
async function calendarSource(month) {
    if (!month || month.length < 7) return null;

    const cached = sourceCache.get(month);
    if (cached && Date.now() - cached.at < CACHE_TTL_MS) {
        return cached.source;
    }

    const [from, to] = monthBounds(month);
    const table = `KQ_CALENDAR_${month.slice(0, 4)}`;

    let source = null;

    if (!untrusted(month)) {
        const exists = await db.one(db.hrms(), 'SELECT 1 AS found FROM sys.tables WHERE name = @t', { t: table });
        if (exists && (await tableHasRows(table, from, to))) {
            source = { table, daytype: true };
        }
    }

    if (source === null && (await tableHasRows(CALENDAR_FALLBACK, from, to))) {
        source = { table: CALENDAR_FALLBACK, daytype: false };
    }

    sourceCache.set(month, { source, at: Date.now() });
    return source;
}

/**
 * Suy loại ngày từ thứ trong tuần, cho bảng thiếu cột DEF_WORK_DAYTYPE.
 *
 * Đối chiếu KQ_CALENDAR_2025 quý I: T2–T6 = V1, T7 = V2, CN = V3 — thuần tuý theo thứ.
 * KHÔNG suy được V4 (ngày lễ) vì nó phụ thuộc lịch nghỉ công bố từng năm. Hệ quả: ngày lễ bị
 * tính như ngày làm việc, ai nghỉ lễ sẽ bị đếm là vắng.
 *
 * Chỉ dùng khi bảng nguồn thiếu cột. Quy ước T7/CN cũng không cố định giữa các năm — 2026 có
 * chủ nhật ghi cả 2 lẫn 3 — nên đây là phương án chống lỗi, không phải nguồn đáng tin.
 */
function daytypeFromDate(dateStr) {
    const parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec(dateStr || '');
    if (!parts) return WORKDAY;

    const day = new Date(Number(parts[1]), Number(parts[2]) - 1, Number(parts[3])).getDay();
    if (day === 0) return 'V3'; // chủ nhật
    if (day === 6) return 'V2'; // thứ bảy
    return WORKDAY;
}

/**
 * Chuẩn hoá loại ngày về dạng 'V1'…'V4'.
 *
 * Hai bảng ghi KHÁC ĐỊNH DẠNG cùng một thứ: KQ_CALENDAR_2025 ghi 'V1'/'V4', KQ_CALENDAR_2026
 * ghi '1'/'4'. So thẳng chuỗi thì kỳ 2026 không khớp WORKDAY, mọi ngày thành ngày nghỉ —
 * giờ chuẩn về 0 và toàn bộ giờ làm bị dồn sang tăng ca, số liệu sai mà nhìn vẫn có vẻ hợp lý.
 *
 * Không có giá trị (bảng dự phòng thiếu cột) thì suy theo thứ trong tuần.
 */
function normalizeDaytype(raw, dateStr) {
    const value = str(raw).trim();
    if (value === '') return daytypeFromDate(dateStr);

    const digits = value.replace(/^[Vv]+/, '');
    if (digits !== '' && /^\d+$/.test(digits)) {
        return 'V' + digits;
    }
    return value;
}

/**
 * Khoảng kỳ có phân ca trong HRMS, dạng ['2017-10', '2026-08'].
 * Trả ['', ''] nếu không đọc được — tầng trên phải chịu được.
 *
 * Lấy MIN/MAX WORK_DATE chứ không phải YM: WORK_DATE là cột đầu của khoá phân cụm nên
 * chỉ tốn một lần seek, còn quét YM trên 1,5 triệu dòng thì mất cả giây.
 */
async function monthRange() {
    if (monthRangeCache && Date.now() - monthRangeCache.at < CACHE_TTL_MS) {
        return monthRangeCache.value;
    }

    // Chỉ bảng theo năm (KQ_CALENDAR_2024…), loại _HIS / _LTD / _TEMP.
    const tables = (
        await db.query(
            db.hrms(),
            `SELECT t.name
               FROM sys.tables t
               JOIN sys.partitions p ON p.object_id = t.object_id AND p.index_id IN (0, 1)
              WHERE t.name LIKE 'KQ[_]CALENDAR[_]20[0-9][0-9]'
              GROUP BY t.name
             HAVING SUM(p.rows) > 0`,
        )
    )
        .map((r) => r.name)
        .sort();

    let lo = null;
    let hi = null;

    if (tables.length > 0) {
        // Tên bảng lấy từ sys.tables, không phải từ người dùng -> an toàn khi nội suy.
        lo = await db.scalar(db.hrms(), `SELECT MIN(WORK_DATE) FROM dbo.${tables[0]}`);
        hi = await db.scalar(db.hrms(), `SELECT MAX(WORK_DATE) FROM dbo.${tables[tables.length - 1]}`);
    }

    // Phân ca từ 2026 nằm ở bảng dự phòng, không thuộc bảng KQ_CALENDAR_<năm> nào -> bỏ qua nó
    // thì khoảng kỳ dừng ở 2025 và các kỳ 2026 sẽ bị coi như không có ca.
    const alt = await db.one(db.hrms(), `SELECT MIN(WORK_DATE) AS a, MAX(WORK_DATE) AS b FROM dbo.${CALENDAR_FALLBACK}`);
    if (alt && alt.a) {
        if (lo === null || alt.a < lo) lo = alt.a;
        if (hi === null || alt.b > hi) hi = alt.b;
    }

    const value = [lo ? monthKey(lo) : '', hi ? monthKey(hi) : ''];
    monthRangeCache = { value, at: Date.now() };
    return value;
}

/** Kỳ này có phân ca không — quyết định giao diện hiện cột công hay báo "chưa có ca". */
async function hasData(from, to) {
    const source = await calendarSource(from.slice(0, 7));
    if (source === null) return false;
    return tableHasRows(source.table, from, to);
}

/** Danh mục ca kèm các chặng giờ, khoá theo mã ca. */
async function listCatalog() {
    const rows = await db.query(
        db.hrms(),
        `SELECT m.DEF_BAN_ID, m.CNAME, m.ENAME, m.REM, m.NIGHTBAN_YN,
                d.DEF_SUBBAN_ID, d.TOWORK_TIME, d.OFFWORK_TIME, d.WORKTIME, d.MUSTBAN_YN
           FROM dbo.DEF_KQ_BAN_M m
           LEFT JOIN dbo.DEF_KQ_BAN_D d ON d.DEF_BAN_ID = m.DEF_BAN_ID
          ORDER BY m.DEF_BAN_ID, d.DEF_SUBBAN_ID`,
    );

    const catalog = new Map();

    for (const r of rows) {
        const ban = r.DEF_BAN_ID;

        if (!catalog.has(ban)) {
            // ENAME thường là mô tả tiếng Việt ("Ca sáng"), CNAME hay chỉ lặp lại mã.
            const name = str(r.ENAME).trim() || str(r.CNAME).trim() || ban;
            catalog.set(ban, {
                name,
                note: str(r.REM).trim(),
                night: Boolean(r.NIGHTBAN_YN),
                minutes: 0,
                segments: [],
            });
        }

        if (r.TOWORK_TIME === null || r.OFFWORK_TIME === null) continue;

        const def = catalog.get(ban);
        const segment = {
            from: r.TOWORK_TIME,
            to: r.OFFWORK_TIME,
            minutes: Number(r.WORKTIME || 0),
            // MUSTBAN_YN = 1: giờ công bắt buộc; chặng còn lại là khung tăng ca.
            required: Boolean(r.MUSTBAN_YN),
        };
        def.segments.push(segment);

        if (segment.required) {
            def.minutes += segment.minutes;
        }
    }

    return catalog;
}

/**
 * Phân ca của một nhóm nhân viên trong khoảng ngày.
 * Trả Map lồng: [employee_code][work_date] => { ban, daytype }.
 *
 * Chi phí ~13ms mỗi nhân viên: KQ_CALENDAR khoá phân cụm là (WORK_DATE, HR_HR_GH) và không có
 * index phụ trên HR_HR_GH, nên lọc theo danh sách mã luôn phải quét dải ngày. Không sửa được
 * từ phía ứng dụng (HRMS là CSDL của hệ thống khác) — vì vậy chỉ truy vấn đúng số dòng đang
 * hiển thị trên trang, đừng gọi cho toàn bộ danh sách.
 */
async function listAssignments(codes, from, to) {
    const out = new Map();

    const unique = [...new Set(codes.filter(Boolean))];
    if (unique.length === 0) return out;

    // Nguồn phân ca chọn theo từng kỳ, mà khoảng cần lấy luôn nới ra trọn tuần nên hay vắt qua
    // ranh giới tháng -> cắt khoảng theo kỳ, kỳ nào không có nguồn thì bỏ qua. Không gộp thành
    // một câu: hai kỳ liền nhau có thể nằm ở hai bảng khác nhau (xem CALENDAR_UNTRUSTED).
    for (const month of monthsBetween(from, to)) {
        const source = await calendarSource(month);
        if (source === null) continue;

        // Tổng số ngày quét không đổi so với việc gộp một câu, chỉ là chia nhỏ theo kỳ.
        const [monthFrom, monthTo] = monthBounds(month);
        const lo = monthFrom > from ? monthFrom : from;
        const hi = monthTo < to ? monthTo : to;

        // Bảng dự phòng không có cột loại ngày -> chọn NULL để giữ nguyên hình dạng kết quả,
        // rồi suy theo thứ ở dưới. Làm vậy đỡ phải viết hai nhánh vòng lặp đọc dữ liệu.
        const daytypeCol = source.daytype ? 'DEF_WORK_DAYTYPE' : 'NULL AS DEF_WORK_DAYTYPE';

        for (const part of chunk(unique, CODE_CHUNK)) {
            const codeIn = namedIn('c', part);

            const rows = await db.query(
                db.hrms(),
                `SELECT HR_HR_GH, WORK_DATE, DEF_BAN_ID, ${daytypeCol}
                   FROM dbo.${source.table}
                  WHERE WORK_DATE >= @from AND WORK_DATE <= @to
                    AND HR_HR_GH IN (${codeIn.sql})`,
                { ...codeIn.params, from: lo, to: hi },
            );

            for (const r of rows) {
                const date = dateKey(r.WORK_DATE);
                if (!out.has(r.HR_HR_GH)) out.set(r.HR_HR_GH, new Map());
                out.get(r.HR_HR_GH).set(date, {
                    ban: str(r.DEF_BAN_ID),
                    daytype: normalizeDaytype(r.DEF_WORK_DAYTYPE, date),
                });
            }
        }
    }

    return out;
}

module.exports = {
    WORKDAY,
    CALENDAR_FALLBACK,
    calendarSource,
    daytypeFromDate,
    normalizeDaytype,
    monthRange,
    hasData,
    listCatalog,
    listAssignments,
};
