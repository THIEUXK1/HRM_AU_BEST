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

/** Link đổi cột sắp xếp (bấm lại để đảo chiều). */
function sortLink(string $key, string $label, array $f): string
{
    $isCurrent = ($f['sort'] ?? '') === $key;
    $nextDir   = $isCurrent && strtolower($f['dir']) === 'asc' ? 'desc' : 'asc';
    $arrow     = $isCurrent ? (strtolower($f['dir']) === 'asc' ? ' ▲' : ' ▼') : '';
    return '<a href="' . e(qs(['sort' => $key, 'dir' => $nextDir, 'page' => 1])) . '">'
         . e($label) . $arrow . '</a>';
}
