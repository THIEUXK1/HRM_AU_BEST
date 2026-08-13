<?php
/**
 * Cấu hình kết nối. Sửa ở đây nếu đổi server / mật khẩu.
 * Có thể tạo file config.local.php (đã bị .gitignore bỏ qua) để ghi đè.
 */

$config = [
    'db' => [
        'host'     => '10.0.60.33',
        'database' => 'HRM_AU2',
        'username' => 'sa',
        'password' => 'BestP@cific',
    ],
    'app' => [
        'name'     => 'HRM_AU',
        'per_page' => 25,
    ],
    // Mã pháp nhân (LTD_ID) thuộc Việt Nam — mặc định danh sách chỉ hiện các đơn vị này.
    'vn_ltd_ids' => ['30', '32', '64'],
];

$localFile = __DIR__ . '/config.local.php';
if (is_file($localFile)) {
    $local  = require $localFile;
    $config = array_replace_recursive($config, is_array($local) ? $local : []);
}

return $config;
