<?php
/**
 * Fragment: nội dung hộp thoại "lượt quẹt của một ngày".
 * Cần trong $data: p (state của PunchDetailService::resolvePunchDetail).
 *
 * Chỉ đọc dữ liệu được truyền vào — không gọi DB, không đọc $_GET.
 * Bản Node tương ứng: src/templates/timesheet/punches.njk.
 */
declare(strict_types=1);

/** In một khối bảng lượt quẹt. Sinh HTML nên nhận dữ liệu đã sẵn sàng, không tự truy vấn. */
$punchTable = static function (array $rows, string $caption): void {
    ?>
    <div class="punch-block">
        <div class="punch-caption"><?= e($caption) ?> <span class="muted-sm">(<?= count($rows) ?> lượt)</span></div>
        <?php if (!$rows): ?>
            <div class="empty">Máy chấm công không ghi nhận lượt quẹt nào.</div>
        <?php else: ?>
        <table class="table punch-table">
            <thead>
                <tr><th>#</th><th>Giờ quẹt</th><th>Loại</th><th>Máy</th><th>Số máy</th></tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $i => $r): ?>
                <tr>
                    <td class="muted-sm"><?= $i + 1 ?></td>
                    <td class="mono"><?= e(substr((string) $r['check_time'], 11, 8)) ?></td>
                    <td><?= e((string) ($r['check_type'] ?? '')) ?: '—' ?></td>
                    <td><?= e((string) ($r['sensor_id'] ?? '')) ?: '—' ?></td>
                    <td class="mono-sm"><?= e((string) ($r['device_sn'] ?? '')) ?: '—' ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php
};

$dowVi = ['Sun' => 'CN', 'Mon' => 'T2', 'Tue' => 'T3', 'Wed' => 'T4', 'Thu' => 'T5', 'Fri' => 'T6', 'Sat' => 'T7'];
?>
<?php if ($p['error'] !== ''): ?>
    <div class="alert alert-error"><?= e($p['error']) ?></div>
<?php else: ?>
<?php
$cell  = $p['cell'];
$marks = [];
if ($cell && ($cell['late'] ?? 0) > 0)  { $marks[] = 'trễ ' . hm((int) $cell['late']); }
if ($cell && ($cell['early'] ?? 0) > 0) { $marks[] = 'sớm ' . hm((int) $cell['early']); }
?>
<div class="punch-head">
    <div class="punch-who">
        <span class="code"><?= e($p['employee']['employee_code']) ?></span>
        <strong><?= e($p['employee']['full_name']) ?: '(chưa có tên)' ?></strong>
        <span class="muted-sm"><?= e((string) ($p['employee']['dept_name'] ?? '')) ?: '—' ?></span>
    </div>
    <div class="punch-when"><?= $dowVi[date('D', strtotime($p['date']))] ?>, <?= d($p['date']) ?></div>
</div>

<dl class="punch-facts">
    <div>
        <dt>Ca được phân</dt>
        <dd><?php
            if ($cell && $cell['ban'] !== null && $cell['ban'] !== '') {
                echo e((string) $cell['ban']);
                if ($p['shift_def']) { echo ' · ' . e((string) $p['shift_def']['name']); }
                if (!empty($cell['cross_night'])) { echo ' · ca đêm'; }
            } else {
                echo '—';
            }
        ?></dd>
    </div>
    <div><dt>Giờ chuẩn của ca</dt><dd><?= $cell && $cell['std'] ? hm((int) $cell['std']) : '—' ?></dd></div>
    <div><dt>Giờ công tính được</dt><dd><?= $cell && $cell['work'] ? hm((int) $cell['work']) : '—' ?></dd></div>
    <div><dt>Tăng ca</dt><dd><?= $cell && $cell['ot'] ? hm((int) $cell['ot']) : '—' ?></dd></div>
    <div><dt>Đi trễ / về sớm</dt><dd><?= $marks ? e(implode(' · ', $marks)) : '—' ?></dd></div>
    <div><dt>Đã cắt cho trần tuần</dt><dd><?= $cell && ($cell['capped'] ?? 0) ? hm((int) $cell['capped']) : '—' ?></dd></div>
</dl>

<?php $punchTable($p['punches'], 'Lượt quẹt trong ngày công ' . d($p['date'])); ?>

<?php if ($p['punches_next']): ?>
    <?php /* Ca đêm: giờ ra nằm ở ngày công hôm sau nên máy gom lượt về work_date hôm sau. */ ?>
    <?php $punchTable($p['punches_next'], 'Lượt quẹt thuộc ngày công ' . d($p['next_date']) . ' (đuôi ca đêm)'); ?>
<?php endif; ?>

<p class="muted-sm punch-note">
    Số liệu thô từ máy chấm công ZKTime (<code>zk_checkinout</code>). Giờ công ở trên là kết quả
    đối chiếu các lượt này với khung ca được phân, không phải hiệu số quẹt đầu − quẹt cuối.
</p>
<?php endif; ?>
