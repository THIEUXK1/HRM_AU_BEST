<?php
declare(strict_types=1);

/**
 * Xác thực + ghi nhật ký truy cập.
 *
 * Mọi entry point trong public/ (trừ login.php) phải gọi requireAuth() ngay sau bootstrap:
 * hàm này vừa chặn người lạ, vừa đăng ký ghi một dòng nhật ký cho request hiện tại.
 *
 * Service này tự nạp 2 repository của mình: mọi entry point đều cần nó, để mỗi file khai báo
 * lại 3 dòng require thì quá dễ sót — mà sót ở đây nghĩa là một trang không được bảo vệ.
 */

require_once APP_PATH . '/Repositories/AuthRepository.php';
require_once APP_PATH . '/Repositories/AccessLogRepository.php';

/** Trường phụ của dòng nhật ký sẽ ghi khi request kết thúc. */
$GLOBALS['auditExtra'] = ['row_count' => null, 'target_code' => null];

/** Mở session với cookie đã siết. Gọi nhiều lần vô hại. */
function authStart(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $cfg = $GLOBALS['config']['auth'];

    session_name($cfg['session_name']);

    // Bản Node cũ dùng CHUNG tên cookie này, nhưng giá trị là chuỗi đã ký của express-session
    // ("s%3A<id>.<chữ ký>") — chứa ký tự PHP không nhận làm session id, nên session_start() đổ
    // warning ra giữa HTML và không đọc được phiên. Trình duyệt nào còn cookie cũ thì bỏ đi.
    $name = session_name();
    if (isset($_COOKIE[$name]) && preg_match('/^[A-Za-z0-9,\-]{1,128}$/', $_COOKIE[$name]) !== 1) {
        unset($_COOKIE[$name]);
        setcookie($name, '', ['expires' => time() - 3600, 'path' => '/']);
    }

    // Chỉ nhận session id do chính PHP sinh ra — id lạ bị thay bằng id mới thay vì được tin dùng.
    ini_set('session.use_strict_mode', '1');

    session_set_cookie_params([
        // Cookie hạn dài, gia hạn lại sau mỗi lần truy cập -> còn dùng là còn đăng nhập, kể cả
        // sau khi đóng trình duyệt. Hạn 0 (hết phiên trình duyệt) bắt đăng nhập lại mỗi sáng.
        'lifetime' => (int) ($cfg['remember_days'] ?? 365) * 86400,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        // Mạng nội bộ hiện chạy HTTP; tự bật secure khi nào lên HTTPS.
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

/** Người dùng đang đăng nhập, hoặc null. Đọc lại từ CSDL để khoá tài khoản có hiệu lực ngay. */
function currentUser(): ?array
{
    authStart();

    $id = $_SESSION['uid'] ?? null;
    if (!$id) {
        return null;
    }

    // Hết hạn do không thao tác. idle_minutes = 0 nghĩa là KHÔNG tự đăng xuất: hạn duy nhất còn
    // lại là hạn cookie (auth.remember_days), mà hạn đó được gia hạn sau mỗi request.
    $idleLimit = (int) $GLOBALS['config']['auth']['idle_minutes'] * 60;
    if ($idleLimit > 0 && isset($_SESSION['seen']) && (time() - (int) $_SESSION['seen']) > $idleLimit) {
        authDestroySession();
        return null;
    }
    $_SESSION['seen'] = time();

    // Gia hạn cookie phiên trên mỗi request — nếu không, hạn cố định tính từ lần đăng nhập đầu.
    $params = session_get_cookie_params();
    setcookie(session_name(), session_id(), [
        'expires'  => time() + $params['lifetime'],
        'path'     => $params['path'],
        'httponly' => true,
        'samesite' => $params['samesite'],
        'secure'   => $params['secure'],
    ]);

    $user = findUserById((int) $id);
    if (!$user || !$user['is_active']) {
        authDestroySession();
        return null;
    }

    unset($user['password_hash']);   // không để hash đi kèm ra tầng view
    return $user;
}

/** Xoá sạch phiên hiện tại. */
function authDestroySession(): void
{
    authStart();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/**
 * Kiểm tra mật khẩu và mở phiên.
 * @return array{ok:bool,error:?string,user:?array}
 */
function attemptLogin(string $username, string $password): array
{
    authStart();

    $user = findUserByUsername($username);

    // Thông báo cố ý mơ hồ: không tiết lộ tài khoản nào có thật.
    $generic = 'Tên đăng nhập hoặc mật khẩu không đúng.';

    if (!$user || !$user['is_active']) {
        // Vẫn tốn thời gian băm để không lộ tài khoản tồn tại qua chênh lệch thời gian phản hồi.
        // Hash giả nhưng hợp lệ — hash sai định dạng sẽ trả false ngay, mất tác dụng cân bằng.
        password_verify($password, '$2y$10$Ti450mCG8E0bjW9Qka1hDOuFu/pK3LyK5kq0Ed2noltZuKoYfN8ue');
        auditEvent('login_failed', ['username' => $username]);
        return ['ok' => false, 'error' => $generic, 'user' => null];
    }

    if ($user['locked_until'] !== null && strtotime((string) $user['locked_until']) > time()) {
        auditEvent('login_failed', ['username' => $username, 'user_id' => (int) $user['id']]);
        return [
            'ok'    => false,
            'error' => 'Tài khoản đang bị khoá tạm do nhập sai nhiều lần. Thử lại sau '
                     . AUTH_LOCK_MINUTES . ' phút.',
            'user'  => null,
        ];
    }

    if (!password_verify($password, $user['password_hash'])) {
        registerFailedLogin((int) $user['id']);
        auditEvent('login_failed', ['username' => $username, 'user_id' => (int) $user['id']]);
        return ['ok' => false, 'error' => $generic, 'user' => null];
    }

    // Chống session fixation: cấp session id mới ngay khi đổi quyền.
    session_regenerate_id(true);
    $_SESSION['uid']  = (int) $user['id'];
    $_SESSION['seen'] = time();

    registerSuccessfulLogin((int) $user['id']);
    auditEvent('login', ['username' => $user['username'], 'user_id' => (int) $user['id']]);

    unset($user['password_hash']);
    return ['ok' => true, 'error' => null, 'user' => $user];
}

/** Đăng xuất + ghi nhật ký. */
function logoutCurrentUser(): void
{
    $user = currentUser();
    if ($user) {
        auditEvent('logout', ['username' => $user['username'], 'user_id' => (int) $user['id']]);
    }
    authDestroySession();
}

/**
 * Chặn truy cập ẩn danh và đăng ký ghi nhật ký cho request này.
 *
 * @param bool $json Endpoint AJAX -> trả JSON 401 thay vì chuyển hướng, để JS tự điều hướng.
 * @return array Thông tin người dùng hiện tại.
 */
function requireAuth(bool $json = false): array
{
    $user = currentUser();

    if (!$user) {
        if ($json) {
            header('Content-Type: application/json; charset=utf-8', true, 401);
            echo json_encode(['auth' => 'required', 'login' => 'login.php'], JSON_UNESCAPED_SLASHES);
        } else {
            $next = ltrim((string) ($_SERVER['REQUEST_URI'] ?? ''), '/');
            header('Location: login.php' . ($next ? '?next=' . urlencode($next) : ''));
        }
        exit;
    }

    // Ghi lúc kết thúc request để kịp lấy row_count do trang đặt qua auditRows().
    register_shutdown_function(static function () use ($user): void {
        auditEvent('view', ['username' => $user['username'], 'user_id' => (int) $user['id']]);
    });

    return $user;
}

/** Chỉ cho vai trò admin. Gọi SAU requireAuth(); $json khớp với tham số của requireAuth(). */
function requireAdmin(array $user, bool $json = false): void
{
    if (($user['role'] ?? '') === 'admin') {
        return;
    }

    if ($json) {
        header('Content-Type: application/json; charset=utf-8', true, 403);
        echo json_encode(['error' => 'Không có quyền'], JSON_UNESCAPED_UNICODE);
    } else {
        http_response_code(403);
        view('layouts/header', ['pageTitle' => 'Không có quyền', 'user' => $user]);
        echo '<div class="alert alert-error">Trang này chỉ dành cho quản trị viên.</div>';
        view('layouts/footer');
    }
    exit;
}

/** Số dòng dữ liệu nhân sự request này trả về — đưa vào dòng nhật ký. */
function auditRows(?int $rows): void
{
    $GLOBALS['auditExtra']['row_count'] = $rows;
}

/** Mã nhân viên bị xem chi tiết trong request này. */
function auditTarget(?string $code): void
{
    $GLOBALS['auditExtra']['target_code'] = $code;
}

/**
 * Ghi một dòng nhật ký.
 *
 * Lỗi ghi log KHÔNG được làm hỏng trang đang xem -> nuốt Throwable. Đổi lại, nếu CSDL
 * trục trặc thì nhật ký có thể thủng; đó là đánh đổi có chủ ý, không phải bỏ sót.
 */
function auditEvent(string $action, array $ctx = []): void
{
    $extra = $GLOBALS['auditExtra'];

    // employee.php?code=... là đường xem hồ sơ một người -> bắt tự động, khỏi phải nhớ gọi tay.
    $target = $extra['target_code'] ?? ($_GET['code'] ?? null);

    try {
        insertAccessLog([
            'user_id'      => $ctx['user_id'] ?? null,
            'username'     => mbCut((string) ($ctx['username'] ?? ''), 64) ?: null,
            'action'       => $action,
            'page'         => basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '.php') ?: null,
            'query_string' => mbCut((string) ($_SERVER['QUERY_STRING'] ?? ''), 512) ?: null,
            'target_code'  => mbCut((string) ($target ?? ''), 32) ?: null,
            'row_count'    => $extra['row_count'],
            'ip'           => mbCut(clientIp(), 45) ?: null,
            'user_agent'   => mbCut((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 256) ?: null,
        ]);
    } catch (Throwable $ex) {
        // Im lặng — xem mục 5 của .claude/rules/database-safety.md nếu nghi ngờ nhật ký thiếu dòng.
    }
}

/** IP người gọi. Chỉ đọc REMOTE_ADDR: header X-Forwarded-* giả mạo được, mà app chạy trong LAN. */
function clientIp(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

/** Cắt chuỗi cho vừa độ dài cột, giữ nguyên ký tự tiếng Việt. */
function mbCut(string $value, int $max): string
{
    return mb_substr($value, 0, $max);
}

/** Token chống CSRF cho các form có tác dụng phụ (đăng nhập, đổi mật khẩu). */
function csrfToken(): string
{
    authStart();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Kiểm tra token gửi lên. So sánh theo thời gian hằng số. */
function csrfValid(?string $token): bool
{
    authStart();
    return is_string($token)
        && !empty($_SESSION['csrf'])
        && hash_equals((string) $_SESSION['csrf'], $token);
}
