<?php
declare(strict_types=1);
/**
 * Khung trang chấm công. Chỉ dựng vỏ panel và in trạng thái ban đầu ra data-attribute
 * cho assets/list-view.js đọc — mọi lần nạp sau do AJAX thay nội dung panel.
 */
?>
<div class="panel" id="attendance-panel" data-list-view
     data-endpoint="attendance_data.php"
     data-page="attendance.php"
     data-is-manual="<?= $isManual ? '1' : '0' ?>"
     data-per-page="<?= (int) $perPage ?>">
<?php view('attendance/panel', get_defined_vars()); ?>
</div>
