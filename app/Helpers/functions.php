<?php
declare(strict_types=1);

/** Helper dùng chung toàn ứng dụng. Không truy vấn CSDL, không chứa logic nghiệp vụ. */

/**
 * Render một view trong app/Views (không cần đuôi .php).
 * Biến truyền vào chỉ sống trong phạm vi hàm này — không rò ra scope của entry point.
 */
function view(string $name, array $data = []): void
{
    extract($data, EXTR_SKIP);
    require VIEW_PATH . '/' . $name . '.php';
}

/** Render view rồi trả về chuỗi thay vì in ra — dùng cho endpoint JSON. */
function renderToString(string $name, array $data = []): string
{
    ob_start();
    view($name, $data);
    return (string) ob_get_clean();
}

/** Escape cho HTML. Luôn dùng khi in dữ liệu từ DB. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Lấy query string đã trộn tham số mới — dùng cho link phân trang / sắp xếp. */
function qs(array $overrides = []): string
{
    $params = array_merge($_GET, $overrides);
    $params = array_filter($params, static fn($v) => $v !== '' && $v !== null);
    return $params ? '?' . http_build_query($params) : '';
}

/** Định dạng ngày dd/mm/yyyy. */
function d(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date('d/m/Y', $ts) : '—';
}

/** Trang hiện tại, tối thiểu 1. */
function currentPage(): int
{
    return max(1, (int) ($_GET['page'] ?? 1));
}

/** In một ô nhãn–giá trị trong lưới chi tiết. Giá trị rỗng hiển thị là "—". */
function detailRow(string $label, ?string $value): void
{
    echo '<div class="detail-row"><div class="detail-label">' . e($label) . '</div>'
       . '<div class="detail-value">' . (e($value) ?: '—') . '</div></div>';
}

/**
 * Lọc tham số "next" của trang đăng nhập về một đường dẫn nội bộ an toàn.
 * Chặn open redirect: bỏ mọi giá trị có scheme (http://…) hoặc bắt đầu bằng "//".
 */
function safeNextUrl(string $next): string
{
    $next = ltrim($next, '/');
    if ($next === '' || str_contains($next, '://') || str_starts_with($next, '/')) {
        return '';
    }
    return $next;
}

/**
 * Chú thích các tuần vượt trần của một người, để làm tooltip trên bảng công.
 *
 * Mô tả đúng việc ĐÃ làm (số do capWeeklyHours trả về), không suy ra theo công thức —
 * quy tắc cắt có nhiều nhánh nên đoán lại là sai.
 */
function weekNotes(array $weeks): string
{
    $notes = [];

    foreach ($weeks as $w) {
        if (!$w['over']) {
            continue;
        }

        $parts = [];
        if (($w['week_cut'] ?? 0) > 0) {
            $parts[] = 'cắt ' . hm((int) $w['week_cut']) . ' tăng ca trong tuần';
        }
        if (($w['sat_cut'] ?? 0) > 0) {
            $parts[] = (($w['sat_full'] ?? false) ? 'nghỉ trọn T7' : 'cắt T7')
                     . ' (−' . hm((int) $w['sat_cut']) . ')';
        }

        $how = $parts ? implode(' + ', $parts) : 'không cắt được gì mà không tạo ngày công lẻ';

        // Cắt hết T7 lẫn tăng ca mà vẫn dư thì phải nói rõ, kẻo chế độ chuẩn hoá làm tưởng đã xong.
        if (($w['left'] ?? 0) > 0) {
            $how .= ' — CẮT HẾT MỨC VẪN CÒN VƯỢT ' . hm((int) $w['left']);
        }

        $notes[] = d($w['from']) . '–' . d($w['to']) . ': ' . hm((int) $w['total'])
                 . ', vượt ' . hm((int) $w['cut']) . ' → ' . $how;
    }

    return implode(' | ', $notes);
}

/**
 * Tập ngày thuộc tuần vượt trần, để tô nền cả tuần trên bảng.
 *
 * $onlyUnresolved = true (chế độ chuẩn hoá): bỏ qua tuần đã cắt được về dưới trần, chỉ còn đánh
 * dấu tuần cắt hết mức cho phép mà vẫn vượt — phần thật sự cần người xử lý.
 */
function overDates(array $weeks, bool $onlyUnresolved = false): array
{
    $out = [];

    foreach ($weeks as $w) {
        if (!$w['over']) {
            continue;
        }
        if ($onlyUnresolved && ($w['resolved'] ?? false)) {
            continue;
        }

        for ($ts = strtotime($w['from']); $ts <= strtotime($w['to']); $ts = strtotime('+1 day', $ts)) {
            $out[date('Y-m-d', $ts)] = true;
        }
    }

    return $out;
}

/**
 * Ô chọn kỳ kèm hai nút lùi/tiến một tháng.
 *
 * Hai nút là link thường: list-view.js đã chặn mọi link nội bộ dạng "?..." và nạp qua AJAX,
 * nên không cần thêm JS riêng. Chạm mép khoảng cho phép thì service trả $prev/$next rỗng,
 * ở đây in <span> mờ thay cho link chết — cùng cách pager xử lý trang đầu/cuối.
 *
 * Đổi kỳ luôn kèm page=1: giữ nguyên trang cũ sẽ rơi vào trang trống khi kỳ mới ít người hơn.
 */
function monthStepper(string $month, array $range, string $prev, string $next, string $pagePath): string
{
    $html = '<div class="month-step">';

    $html .= $prev !== ''
        ? '<a class="month-step-btn" href="' . e($pagePath . qs(['month' => $prev, 'page' => 1]))
          . '" title="Kỳ trước (' . e($prev) . ')" aria-label="Kỳ trước">‹</a>'
        : '<span class="month-step-btn is-disabled" title="Đã là kỳ sớm nhất có dữ liệu">‹</span>';

    $html .= '<input type="month" id="month" name="month" value="' . e($month) . '"'
           . ($range[0] !== null ? ' min="' . e((string) $range[0]) . '"' : '')
           . ($range[1] !== null ? ' max="' . e((string) $range[1]) . '"' : '')
           . '>';

    $html .= $next !== ''
        ? '<a class="month-step-btn" href="' . e($pagePath . qs(['month' => $next, 'page' => 1]))
          . '" title="Kỳ sau (' . e($next) . ')" aria-label="Kỳ sau">›</a>'
        : '<span class="month-step-btn is-disabled" title="Đã là kỳ mới nhất có dữ liệu">›</span>';

    return $html . '</div>';
}

/** Link đổi cột sắp xếp (bấm lại để đảo chiều). */
function sortLink(string $key, string $label, array $f): string
{
    $isCurrent = ($f['sort'] ?? '') === $key;
    $nextDir   = $isCurrent && strtolower($f['dir']) === 'asc' ? 'desc' : 'asc';
    $arrow     = $isCurrent ? (strtolower($f['dir']) === 'asc' ? ' ▲' : ' ▼') : '';
    return '<a href="' . e(qs(['sort' => $key, 'dir' => $nextDir, 'page' => 1])) . '">'
         . e($label) . $arrow . '</a>';
}

/**
 * Công tắc "chuẩn hoá trần giờ tuần" có đang bật không.
 *
 * Công tắc nằm ở layout nên là lựa chọn của cả hệ thống, không của riêng trang: giữ trong cookie
 * giống 'pp', mọi trang và mọi endpoint AJAX đọc cùng một chỗ. Chưa từng chọn thì theo mặc định
 * ở config — vì vậy phải ghi cookie '0' khi TẮT, xoá cookie sẽ quay về mặc định (đang là bật).
 *
 * Nằm ở helper chứ không ở ShiftTimesheetService vì layouts/header.php in công tắc này trên MỌI
 * trang, kể cả trang không nạp service bảng công.
 */
function isNormalized(): bool
{
    $saved = $_COOKIE['norm'] ?? null;

    if ($saved === '1') {
        return true;
    }
    if ($saved === '0') {
        return false;
    }

    return (bool) ($GLOBALS['config']['app']['normalize_default'] ?? true);
}
