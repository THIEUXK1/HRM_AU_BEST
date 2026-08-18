<?php
/**
 * Cấu hình kết nối. Sửa ở đây nếu đổi server / mật khẩu.
 * Có thể tạo file config/config.local.php (đã bị .gitignore bỏ qua) để ghi đè.
 */

$config = [
    'db' => [
        'host'     => '10.0.60.33',
        'database' => 'HRM_AU2',
        // CSDL HRMS — chỉ đọc, dùng cho phân ca. Cùng server nên dùng chung credential.
        'hrms_database' => 'HRMS',
        // Credential thật đặt ở config/config.local.php — không commit vào git.
        'username' => '',
        'password' => '',
    ],
    'app' => [
        'name'     => 'HRM_AU',
        'per_page' => 25,
        // Trần giờ làm mỗi tuần, tính cả giờ công lẫn tăng ca. Vượt mức này thì bảng công
        // đánh dấu để bố trí nghỉ bù (thường là cho nghỉ thứ bảy).
        'max_week_hours' => 66,
        // Kỳ sớm nhất người dùng được xem. Đặt null = không chặn.
        //
        // Chốt 2026-01 vì dữ liệu trước đó không đủ tin để hiển thị: 2017–2023 có phân ca nhưng
        // không có lượt quẹt nào để đối chiếu (zk_attendance_daily bắt đầu 2024-01-01);
        // 05–12/2025 phân ca bị fill mặc định; và càng lùi càng khuyết người (2024 chỉ còn 17%
        // số người có ca là hiện được, vì danh sách lấy từ ảnh chụp nhân sự hôm nay).
        'period_min' => '2026-01',

        // Chặn trên cho kỳ mặc định của bảng công. Đặt null = lấy kỳ mới nhất có phân ca.
        //
        // Từng đặt '2025-04' vì HRMS ngừng phân ca thật từ 05/2025 (cả công ty bị đổ về ca 'H',
        // ca đêm về 0 từ 07/2025) nên kỳ mới nhất khi đó là số liệu rỗng ruột. Nay 2026 đã có
        // phân ca thật ở KQ_CALENDAR_Backup nên bỏ chặn, mặc định về lại kỳ mới nhất.
        // Lưu ý 06/2026 cũng bị suy biến (chỉ còn 2 loại ca) — nếu kỳ mới nhất rơi vào một
        // tháng hỏng như vậy thì đặt lại mốc ở đây.
        'shift_trusted_through' => null,
    ],
    'auth' => [
        // Tên cookie riêng để không đụng session của ứng dụng khác chạy chung Laragon.
        'session_name' => 'HRMAUSESS',
        // Không thao tác quá số phút này thì phải đăng nhập lại — máy dùng chung ở văn phòng.
        'idle_minutes' => 60,
    ],
    // Mã pháp nhân (LTD_ID) thuộc Việt Nam — mặc định danh sách chỉ hiện các đơn vị này.
    'vn_ltd_ids' => ['30', '32', '64'],
];

// Ưu tiên config/config.local.php; vẫn chấp nhận bản cũ ở gốc dự án để không phá máy đang chạy.
foreach ([__DIR__ . '/config.local.php', dirname(__DIR__) . '/config.local.php'] as $localFile) {
    if (is_file($localFile)) {
        $local  = require $localFile;
        $config = array_replace_recursive($config, is_array($local) ? $local : []);
        break;
    }
}

return $config;
