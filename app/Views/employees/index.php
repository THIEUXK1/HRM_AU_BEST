<?php
declare(strict_types=1);
/**
 * Khung trang danh sách nhân viên. Chỉ dựng vỏ panel và in trạng thái ban đầu ra
 * data-attribute cho assets/list-view.js đọc — mọi lần nạp sau do AJAX thay nội dung panel.
 *
 * Biến cần có: toàn bộ mảng state do EmployeesQueryService trả về.
 */
?>
<div class="panel" id="employees-panel" data-list-view
     data-endpoint="employees_data.php"
     data-page="employees.php"
     data-is-manual="<?= $isManual ? '1' : '0' ?>"
     data-per-page="<?= (int) $perPage ?>">
<?php view('employees/panel', get_defined_vars()); ?>
</div>
