<?php
declare(strict_types=1);
/**
 * Khung trang nhật ký truy cập. Chỉ dựng vỏ panel + trạng thái ban đầu ra data-attribute
 * cho assets/list-view.js đọc — mọi lần nạp sau do AJAX thay nội dung panel.
 *
 * Biến cần có: toàn bộ mảng state do AccessLogQueryService trả về.
 */
?>
<div class="panel" id="accesslogs-panel" data-list-view
     data-endpoint="access-logs_data.php"
     data-page="access-logs.php"
     data-is-manual="<?= $isManual ? '1' : '0' ?>"
     data-per-page="<?= (int) $perPage ?>">
<?php view('accesslogs/panel', get_defined_vars()); ?>
</div>
