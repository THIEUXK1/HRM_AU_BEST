<?php
declare(strict_types=1);
/**
 * Fragment: nội dung bên trong #employees-panel — form lọc + bảng + phân trang.
 * Dùng chung bởi employees/index.php (render đầy đủ) và employees_data.php (trả HTML qua JSON cho AJAX).
 * Biến cần có sẵn trong scope: $filters, $companies, $depts, $ppEffective, $showAll, $isManual,
 * $rows, $page, $pages, $perPage, $total, $error.
 */
?>
<?php if ($error): ?>
    <div class="alert alert-error">Không đọc được dữ liệu: <?= e($error) ?></div>
<?php endif; ?>

<div class="panel-head">
    <form method="get" class="filters">
        <input type="hidden" name="scope" value="<?= $filters['vn_only'] ? 'vn' : 'all' ?>">

        <div class="field">
            <label for="q">Tìm kiếm</label>
            <input type="text" id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="Mã NV hoặc họ tên...">
        </div>

        <div class="field">
            <label for="ltd">Công ty</label>
            <select id="ltd" name="ltd">
                <option value="">— Tất cả<?= $filters['vn_only'] ? ' (Việt Nam)' : '' ?> —</option>
                <?php foreach ($companies as $c): ?>
                    <option value="<?= e($c['ltd_id']) ?>" <?= $filters['ltd'] === $c['ltd_id'] ? 'selected' : '' ?>>
                        <?= e($c['ltd_name'] ?: $c['ltd_id']) ?> (<?= number_format((int) $c['total']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label for="dept">Phòng ban</label>
            <select id="dept" name="dept">
                <option value="">— Tất cả —</option>
                <?php foreach ($depts as $d): ?>
                    <option value="<?= e($d['dept_code']) ?>" <?= $filters['dept'] !== '' && $filters['dept'] === $d['dept_code'] ? 'selected' : '' ?>>
                        <?= e($d['dept_name'] ?: $d['dept_code']) ?> (<?= number_format((int) $d['total']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label for="status">Trạng thái</label>
            <select id="status" name="status">
                <option value="active"   <?= $filters['status'] === 'active'   ? 'selected' : '' ?>>Đang làm việc</option>
                <option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>Đã nghỉ</option>
                <option value="all"      <?= $filters['status'] === 'all'      ? 'selected' : '' ?>>Tất cả</option>
            </select>
        </div>

        <div class="field">
            <label for="pp">Hiển thị</label>
            <select id="pp" name="pp">
                <option value=""    <?= !$isManual ? 'selected' : '' ?>>Vừa màn hình (tự động)</option>
                <option value="25"  <?= $isManual && $ppEffective === '25'  ? 'selected' : '' ?>>25 dòng / trang</option>
                <option value="50"  <?= $isManual && $ppEffective === '50'  ? 'selected' : '' ?>>50 dòng / trang</option>
                <option value="100" <?= $isManual && $ppEffective === '100' ? 'selected' : '' ?>>100 dòng / trang</option>
                <option value="200" <?= $isManual && $ppEffective === '200' ? 'selected' : '' ?>>200 dòng / trang</option>
                <option value="500" <?= $isManual && $ppEffective === '500' ? 'selected' : '' ?>>500 dòng / trang</option>
                <option value="all" <?= $showAll ? 'selected' : '' ?>>Tất cả</option>
            </select>
        </div>

        <button class="btn" type="submit">Lọc</button>
        <a class="btn btn-ghost" href="employees.php">Xoá lọc</a>
    </form>

    <div>
        <?php if ($filters['vn_only']): ?>
            <a class="btn btn-ghost" href="<?= e(qs(['scope' => 'all', 'ltd' => '', 'dept' => '', 'page' => 1])) ?>">
                Hiện cả tập đoàn
            </a>
        <?php else: ?>
            <a class="btn btn-ghost" href="<?= e(qs(['scope' => 'vn', 'ltd' => '', 'dept' => '', 'page' => 1])) ?>">
                Chỉ Việt Nam
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="table-wrap table-fixed">
    <table id="employee-table">
        <colgroup>
            <col style="width:8%">
            <col style="width:18%">
            <col style="width:6%">
            <col style="width:17%">
            <col style="width:17%">
            <col style="width:8%">
            <col style="width:9%">
            <col style="width:10%">
            <col style="width:7%">
        </colgroup>
        <thead>
            <tr>
                <th><?= sortLink('employee_code', 'Mã NV', $filters) ?></th>
                <th><?= sortLink('full_name', 'Họ và tên', $filters) ?></th>
                <th>Giới tính</th>
                <th><?= sortLink('dept_name', 'Phòng ban', $filters) ?></th>
                <th><?= sortLink('job_name', 'Chức vụ', $filters) ?></th>
                <th><?= sortLink('hire_date', 'Ngày vào', $filters) ?></th>
                <th><?= sortLink('zk_userid', 'ZK USERID', $filters) ?></th>
                <th>Trạng thái</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="9" class="empty">Không tìm thấy nhân viên nào khớp bộ lọc.</td></tr>
        <?php else: ?>
            <?php foreach ($rows as $r): ?>
            <tr data-row>
                <td class="code"><?= e($r['employee_code']) ?></td>
                <td class="wrap" title="<?= e($r['full_name']) ?>"><strong><?= e($r['full_name']) ?: '<span style="color:#9ca3af">(chưa có tên)</span>' ?></strong></td>
                <td><?= e($r['gender']) ?: '—' ?></td>
                <td class="wrap" title="<?= e($r['dept_name']) ?>"><?= e($r['dept_name']) ?: '—' ?></td>
                <td class="wrap" title="<?= e($r['job_name']) ?>"><?= e($r['job_name']) ?: '—' ?></td>
                <td><?= d($r['hire_date']) ?></td>
                <td class="code"><?= $r['zk_userid'] !== null ? (int) $r['zk_userid'] : '<span style="color:#9ca3af">—</span>' ?></td>
                <td>
                    <span class="badge <?= $r['is_active'] ? 'badge-on' : 'badge-off' ?>">
                        <?= $r['is_active'] ? 'Đang làm' : 'Đã nghỉ' ?>
                    </span>
                </td>
                <td><a href="employee.php?code=<?= urlencode($r['employee_code']) ?>">Chi tiết</a></td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="pager">
    <div class="pager-info">
        <?php if ($total): ?>
            Hiển thị <strong><?= number_format(($page - 1) * $perPage + 1) ?></strong>–<strong><?= number_format(min($page * $perPage, $total)) ?></strong>
            trên tổng <strong><?= number_format($total) ?></strong> nhân viên
        <?php else: ?>
            Không có dữ liệu
        <?php endif; ?>
    </div>

    <?php if ($pages > 1): ?>
    <div class="pager-links">
        <?php if ($page > 1): ?>
            <a href="<?= e(qs(['page' => 1])) ?>">« Đầu</a>
            <a href="<?= e(qs(['page' => $page - 1])) ?>">‹ Trước</a>
        <?php else: ?>
            <span class="is-disabled">« Đầu</span>
            <span class="is-disabled">‹ Trước</span>
        <?php endif; ?>

        <?php
        $from = max(1, $page - 2);
        $to   = min($pages, $from + 4);
        $from = max(1, $to - 4);
        for ($i = $from; $i <= $to; $i++):
        ?>
            <?php if ($i === $page): ?>
                <span class="is-current"><?= $i ?></span>
            <?php else: ?>
                <a href="<?= e(qs(['page' => $i])) ?>"><?= $i ?></a>
            <?php endif; ?>
        <?php endfor; ?>

        <?php if ($page < $pages): ?>
            <a href="<?= e(qs(['page' => $page + 1])) ?>">Sau ›</a>
            <a href="<?= e(qs(['page' => $pages])) ?>">Cuối »</a>
        <?php else: ?>
            <span class="is-disabled">Sau ›</span>
            <span class="is-disabled">Cuối »</span>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
