'use strict';

/**
 * Cấu hình ứng dụng. Chỉ chứa giá trị mặc định và cách nạp file ghi đè — không có logic nghiệp vụ.
 */

const fs = require('fs');
const path = require('path');

/** Giá trị mặc định, cố ý không chứa credential thật. */
function defaults() {
    return {
        db: {
            host: '10.0.60.33',
            database: 'HRM_AU2',
            // CSDL HRMS — chỉ đọc, dùng cho phân ca. Cùng server nên dùng chung credential.
            hrms_database: 'HRMS',
            username: '',
            password: '',
        },
        app: {
            name: 'HRM_AU',
            port: 8080,
            per_page: 25,

            // Máy chấm KHÔNG phải máy chấm công — lượt quẹt ở đây không nói lên giờ vào/ra.
            // 119 là máy chấm cơm: người ca đêm quẹt lúc ăn đêm, nếu tính vào thì giờ vào của
            // họ thành giờ ăn. Để ở config chứ không nhét thẳng vào SQL: danh sách này thay đổi
            // theo thực tế nhà máy, không phải hằng số của code.
            // Ẩn khỏi mọi bảng chấm công những người KHÔNG có lượt quẹt nào kể từ mốc này.
            // Người có đăng ký máy nhưng chưa từng chấm (hoặc đã ngừng từ lâu) chỉ làm loãng
            // danh sách: dòng nào cũng trống, kéo theo phân trang và số đếm sai lệch.
            // Để rỗng = không ẩn ai.
            punch_since: '2025-01-01',

            ignore_sensor_ids: ['119'],

            // Trần giờ làm mỗi tuần, tính cả giờ công lẫn tăng ca. Vượt mức này thì bảng công
            // cắt bớt giờ hiển thị và đánh dấu để bố trí nghỉ bù (thường là cho nghỉ thứ bảy).
            max_week_hours: 66,

            // Công tắc "chuẩn hoá" ở sidebar bật sẵn hay không khi người dùng chưa từng chọn.
            // Bật = mở lên là thấy ngay số ĐÃ CẮT cho khỏi vượt trần tuần.
            normalize_default: true,

            // Một ngày đi làm phải dài tối thiểu bấy nhiêu giờ thì mới giữ lại khi cắt.
            // Cắt xong mà thứ bảy còn dưới mức này thì thà cho nghỉ trọn ngày — xem capWeeklyHours.
            min_workday_hours: 8,

            // Kỳ sớm nhất người dùng được xem. Để rỗng = không chặn.
            //
            // Chốt 2025-01 vì đó là ngày đầu tiên KQ_CALENDAR_Backup phủ tới. Trước đó không
            // đủ tin để hiển thị: 2017–2023 có phân ca nhưng không có lượt quẹt nào để đối chiếu
            // (zk_attendance_daily bắt đầu 2024-01-01), và càng lùi càng khuyết người vì danh
            // sách lấy từ ảnh chụp nhân sự hôm nay — 2024 chỉ còn 27% số người có dữ liệu quẹt
            // là hiện được, 2025 là 39%, 2026 là 68%.
            //
            // 05–12/2025 từng bị coi là không dùng được vì KQ_CALENDAR_2025 đổ hết về ca 'H';
            // dữ liệu thật của giai đoạn đó nằm ở bảng dự phòng — xem CALENDAR_UNTRUSTED trong
            // src/repositories/shift.js.
            period_min: '2025-01',

            // Chặn trên cho kỳ mặc định của bảng công. Để rỗng = lấy kỳ mới nhất có phân ca.
            //
            // Từng đặt '2025-04' vì HRMS ngừng phân ca thật từ 05/2025 (cả công ty bị đổ về ca 'H',
            // ca đêm về 0 từ 07/2025). Nay 2026 đã có phân ca thật nên bỏ chặn.
            // Lưu ý 06/2026 cũng bị suy biến (chỉ còn 2 loại ca) — nếu kỳ mới nhất rơi vào một
            // tháng hỏng như vậy thì đặt lại mốc ở đây.
            shift_trusted_through: '',
        },
        auth: {
            // Tên cookie riêng để không đụng phiên của ứng dụng khác chạy cùng máy.
            session_name: 'HRMAUSESS',
            // Không thao tác quá số phút này thì phải đăng nhập lại. Đặt 0 = KHÔNG tự đăng xuất.
            idle_minutes: 0,
            // Hạn của cookie phiên, gia hạn lại sau mỗi lần truy cập -> còn dùng là còn đăng nhập.
            remember_days: 365,
            // Khoá ký cookie phiên. Để rỗng thì tự sinh và cất ở storage/session.key (dùng lại
            // sau mỗi lần khởi động). Xoá file đó = buộc mọi người đăng nhập lại.
            secret_key: '',
        },
        // Mã pháp nhân (LTD_ID) thuộc Việt Nam — mặc định danh sách chỉ hiện các đơn vị này.
        vn_ltd_ids: ['30', '32', '64'],
    };
}

/**
 * Nạp mặc định rồi ghi đè bằng config/config.local.json (đã gitignore).
 * Thiếu file local thì vẫn chạy được — chỉ là không kết nối được CSDL.
 */
function load(baseDir) {
    const cfg = defaults();

    const localFile = path.join(baseDir, 'config', 'config.local.json');
    if (!fs.existsSync(localFile)) {
        return cfg;
    }

    const raw = JSON.parse(fs.readFileSync(localFile, 'utf8'));

    // Ghi đè theo từng khối; khoá nào vắng mặt thì giữ nguyên giá trị mặc định.
    for (const section of ['db', 'app', 'auth']) {
        if (raw[section]) {
            assertKnownKeys(raw[section], cfg[section], section);
            Object.assign(cfg[section], raw[section]);
        }
    }

    if (Array.isArray(raw.vn_ltd_ids)) {
        cfg.vn_ltd_ids = raw.vn_ltd_ids.map(String);
    }

    return cfg;
}

/** Gõ sai tên khoá thì báo lỗi ngay còn hơn im lặng bỏ qua rồi chạy sai cấu hình. */
function assertKnownKeys(given, expected, sectionName) {
    const unknown = Object.keys(given).filter((k) => !(k in expected));
    if (unknown.length > 0) {
        throw new Error(`config.local.json: khoá không nhận ra trong "${sectionName}": ${unknown.join(', ')}`);
    }
}

module.exports = { load, defaults };
