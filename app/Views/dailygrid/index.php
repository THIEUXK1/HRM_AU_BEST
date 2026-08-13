<?php
declare(strict_types=1);
/** Khung trang bảng công theo ngày (mẫu HRM). Nội dung do assets/list-view.js nạp lại qua AJAX. */
?>
<div class="panel" id="dailygrid-panel" data-list-view
     data-endpoint="daily-grid_data.php"
     data-page="daily-grid.php"
     data-is-manual="<?= $isManual ? '1' : '0' ?>"
     data-per-page="<?= (int) $perPage ?>">
<?php view('dailygrid/panel', get_defined_vars()); ?>
</div>
