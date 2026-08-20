<?php
declare(strict_types=1);
/**
 * Vỏ trang giờ bị cắt. Trang này KHÔNG in dữ liệu: view chỉ là view.
 * Toàn bộ nội dung panel do assets/list-view.js nạp qua cut-hours_data.php ngay sau khi trang mở,
 * rồi thay lại sau mỗi lần lọc — nhờ vậy chỉ còn MỘT đường sinh HTML (panel.php).
 */
?>
<div class="panel" id="cuthours-panel" data-list-view
     data-endpoint="cut-hours_data.php"
     data-page="cut-hours.php"
     data-login-url="login.php">
    <div class="empty" data-list-loading>Đang tải…</div>
</div>
