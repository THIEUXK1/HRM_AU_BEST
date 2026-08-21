<?php
/**
 * Vỏ RỖNG của hộp thoại lượt quẹt, include ở các trang có lưới ngày × người.
 * Nội dung do assets/punch-modal.js nạp qua data-punch-endpoint — chỉ một đường sinh HTML
 * (timesheet/punches.php), giống cách panel được nạp.
 *
 * Đường dẫn endpoint đặt ở data-* vì bản Node dùng đường khác (/timesheet/punches); JS không
 * được biết mình đang chạy ở bản nào.
 */
declare(strict_types=1);
?>
<div class="modal" id="punch-modal" hidden
     data-punch-modal
     data-punch-endpoint="timesheet_punches.php">
    <div class="modal-backdrop" data-punch-close></div>
    <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="punch-modal-title">
        <div class="modal-head">
            <h2 id="punch-modal-title">Lượt quẹt thẻ</h2>
            <button type="button" class="modal-x" data-punch-close aria-label="Đóng">×</button>
        </div>
        <div class="modal-body" data-punch-body>
            <div class="empty">Đang tải…</div>
        </div>
    </div>
</div>
