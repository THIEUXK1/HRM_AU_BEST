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
