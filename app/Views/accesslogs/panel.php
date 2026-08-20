<?php
declare(strict_types=1);
/**
 * Fragment: nội dung bên trong #accesslogs-panel — form lọc + bảng + phân trang.
 * Dùng chung bởi accesslogs/index.php và access-logs_data.php.
 * Biến cần có: $filters, $users, $ppEffective, $showAll, $isManual,
 * $rows, $page, $pages, $perPage, $total, $error.
 */
?>
<?php if ($error): ?>
    <div class="alert alert-error">Không đọc được nhật ký: <?= e($error) ?></div>
<?php endif; ?>

<div class="panel-head">
    <form method="get" class="filters">
        <div class="field">
            <label for="q">Tìm kiếm</label>
            <input type="text" id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="Mã NV, trang, IP...">
        </div>

        <div class="field">
            <label for="user">Tài khoản</label>
            <select id="user" name="user">
                <option value="">— Tất cả —</option>
                <?php foreach ($users as $u): ?>
                    <option value="<?= e($u) ?>" <?= $filters['user'] === $u ? 'selected' : '' ?>><?= e($u) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label for="action">Hành động</label>
            <select id="action" name="action">
                <option value="">— Tất cả —</option>
                <?php foreach (LOG_ACTIONS as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= $filters['action'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label for="from">Từ ngày</label>
            <input type="date" id="from" name="from" value="<?= e($filters['from']) ?>">
        </div>

        <div class="field">
            <label for="to">Đến ngày</label>
            <input type="date" id="to" name="to" value="<?= e($filters['to']) ?>">
        </div>

        <div class="field">
            <label for="pp">Hiển thị</label>
            <select id="pp" name="pp">
                <option value=""    <?= !$isManual ? 'selected' : '' ?>>Vừa màn hình (tự động)</option>
                <option value="25"  <?= $isManual && $ppEffective === '25'  ? 'selected' : '' ?>>25 dòng / trang</option>
                <option value="50"  <?= $isManual && $ppEffective === '50'  ? 'selected' : '' ?>>50 dòng / trang</option>
                <option value="100" <?= $isManual && $ppEffective === '100' ? 'selected' : '' ?>>100 dòng / trang</option>
                <option value="200" <?= $isManual && $ppEffective === '200' ? 'selected' : '' ?>>200 dòng / trang</option>
            </select>
        </div>

        <button class="btn" type="submit">Lọc</button>
        <a class="btn btn-ghost" href="access-logs.php">Xoá lọc</a>
    </form>
</div>

<div class="table-wrap table-fixed">
    <table id="accesslog-table">
        <colgroup>
            <col style="width:13%">
            <col style="width:12%">
            <col style="width:13%">
            <col style="width:13%">
            <col style="width:9%">
            <col style="width:7%">
            <col style="width:11%">
            <col style="width:22%">
        </colgroup>
        <thead>
            <tr>
                <th><?= sortLink('occurred_at', 'Thời điểm', $filters) ?></th>
                <th><?= sortLink('username', 'Tài khoản', $filters) ?></th>
                <th><?= sortLink('action', 'Hành động', $filters) ?></th>
                <th><?= sortLink('page', 'Trang', $filters) ?></th>
                <th><?= sortLink('target_code', 'Hồ sơ xem', $filters) ?></th>
                <th><?= sortLink('row_count', 'Số dòng', $filters) ?></th>
                <th><?= sortLink('ip', 'IP', $filters) ?></th>
                <th>Bộ lọc đã dùng</th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="8" class="empty">Chưa có lượt truy cập nào khớp bộ lọc.</td></tr>
        <?php else: ?>
            <?php foreach ($rows as $r): ?>
            <tr data-row>
                <td class="code"><?= e(date('d/m/Y H:i:s', strtotime((string) $r['occurred_at']))) ?></td>
                <td><?= e($r['username']) ?: '—' ?></td>
                <td>
                    <span class="badge <?= $r['action'] === 'login_failed' ? 'badge-off' : 'badge-on' ?>">
                        <?= e(LOG_ACTIONS[$r['action']] ?? $r['action']) ?>
                    </span>
                </td>
                <td class="wrap" title="<?= e($r['page']) ?>"><?= e($r['page']) ?: '—' ?></td>
                <td class="code">
                    <?php if ($r['target_code']): ?>
                        <a href="employee.php?code=<?= urlencode($r['target_code']) ?>"><?= e($r['target_code']) ?></a>
                    <?php else: ?>—<?php endif; ?>
                </td>
                <td><?= $r['row_count'] !== null ? number_format((int) $r['row_count']) : '—' ?></td>
                <td class="code"><?= e($r['ip']) ?: '—' ?></td>
                <td class="wrap" title="<?= e($r['query_string']) ?>"><?= e($r['query_string']) ?: '—' ?></td>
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
            trên tổng <strong><?= number_format($total) ?></strong> lượt truy cập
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
