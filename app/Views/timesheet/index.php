<?php
declare(strict_types=1);
/** Khung trang bảng công dạng lịch. Nội dung do assets/list-view.js nạp lại qua AJAX. */
?>
<div class="panel" id="timesheet-panel" data-list-view
     data-endpoint="timesheet_data.php"
     data-page="timesheet.php"
     data-is-manual="<?= $isManual ? '1' : '0' ?>"
     data-per-page="<?= (int) $perPage ?>">
<?php view('timesheet/panel', get_defined_vars()); ?>
</div>
