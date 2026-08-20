'use strict';

/**
 * Xác thực + ghi nhật ký truy cập.
 *
 * Phiên nằm trong express-session với kho lưu ghi ra đĩa (src/sessionStore.js), khoá ký cố định
 * và cookie hạn dài gia hạn liên tục — đăng nhập một lần là dùng mãi, kể cả sau khi khởi động
 * lại tiến trình. Chỉ lưu id người dùng và mốc thao tác cuối; thông tin tài khoản đọc lại từ
 * CSDL mỗi request để việc khoá tài khoản có hiệu lực ngay.
 */

const bcrypt = require('bcryptjs');

const accesslogRepo = require('../repositories/accesslog');
const authRepo = require('../repositories/auth');

/** Thông báo cố ý mơ hồ: không tiết lộ tài khoản nào có thật. */
const LOGIN_FAILED_MESSAGE = 'Tên đăng nhập hoặc mật khẩu không đúng.';

/**
 * Hash giả nhưng hợp lệ, dùng để cân bằng thời gian phản hồi khi tài khoản không tồn tại.
 * Hash sai định dạng sẽ trả lỗi ngay, mất tác dụng cân bằng.
 */
const DUMMY_HASH = '$2a$10$Ti450mCG8E0bjW9Qka1hDOuFu/pK3LyK5kq0Ed2noltZuKoYfN8ue';

/** Lỗi đăng nhập kèm thông báo hiển thị được cho người dùng. */
class LoginError extends Error {}

/** Người đang đăng nhập, hoặc null. */
async function currentUser(req, cfg) {
    const userId = req.session?.uid;
    if (!userId) return null;

    // Hết hạn do không thao tác. idle_minutes = 0 nghĩa là KHÔNG tự đăng xuất: hạn duy nhất còn
    // lại là hạn cookie (auth.remember_days), mà hạn đó được gia hạn sau mỗi request.
    const idleLimitMs = cfg.auth.idle_minutes * 60 * 1000;
    const seen = req.session.seen || 0;
    if (idleLimitMs > 0 && seen && Date.now() - seen > idleLimitMs) {
        destroySession(req);
        return null;
    }

    req.session.seen = Date.now();

    const user = await authRepo.findById(Number(userId));
    if (!user || !user.is_active) {
        destroySession(req);
        return null;
    }

    user.password_hash = ''; // không để hash đi kèm ra tầng view
    return user;
}

function destroySession(req) {
    if (req.session) {
        req.session.uid = null;
        req.session.seen = null;
    }
}

/** Kiểm tra mật khẩu và mở phiên. Ném LoginError khi không đăng nhập được. */
async function login(req, username, password) {
    let user;
    try {
        user = await authRepo.findByUsername(username);
    } catch {
        // Không lộ chuỗi kết nối / stack trace cho người chưa xác thực.
        throw new LoginError('Không kết nối được cơ sở dữ liệu. Báo quản trị viên.');
    }

    if (!user || !user.is_active) {
        // Vẫn tốn thời gian băm để không lộ tài khoản tồn tại qua chênh lệch thời gian phản hồi.
        await bcrypt.compare(password, DUMMY_HASH);
        await log(req, null, 'login_failed', username);
        throw new LoginError(LOGIN_FAILED_MESSAGE);
    }

    if (user.locked_until && new Date(user.locked_until).getTime() > Date.now()) {
        await log(req, user.id, 'login_failed', username);
        throw new LoginError(
            `Tài khoản đang bị khoá tạm do nhập sai nhiều lần. Thử lại sau ${authRepo.LOCK_MINUTES} phút.`,
        );
    }

    if (!(await checkPassword(user.password_hash, password))) {
        await authRepo.registerFailedLogin(user.id);
        await log(req, user.id, 'login_failed', username);
        throw new LoginError(LOGIN_FAILED_MESSAGE);
    }

    // Cấp phiên mới ngay khi đổi quyền — chống session fixation.
    await regenerateSession(req);
    req.session.uid = user.id;
    req.session.seen = Date.now();

    await authRepo.registerSuccessfulLogin(user.id);
    await log(req, user.id, 'login', user.username);

    user.password_hash = '';
    return user;
}

function regenerateSession(req) {
    return new Promise((resolve, reject) => {
        req.session.regenerate((err) => (err ? reject(err) : resolve()));
    });
}

/** Ghi nhật ký rồi xoá phiên. */
async function logout(req, cfg) {
    const user = await currentUser(req, cfg);
    if (user) {
        await log(req, user.id, 'logout', user.username);
    }
    destroySession(req);
}

/** Đổi mật khẩu sau khi kiểm tra mật khẩu hiện tại. Ném LoginError khi không hợp lệ. */
async function changePassword(userId, current, next) {
    const user = await authRepo.findById(userId);
    if (!user) {
        throw new LoginError('Không đọc được tài khoản.');
    }

    if (!(await checkPassword(user.password_hash, current))) {
        throw new LoginError('Mật khẩu hiện tại không đúng.');
    }

    if ([...next].length < 10) {
        throw new LoginError('Mật khẩu mới phải có ít nhất 10 ký tự.');
    }

    if (next === current) {
        throw new LoginError('Mật khẩu mới phải khác mật khẩu hiện tại.');
    }

    const hash = await bcrypt.hash(next, 10);
    await authRepo.updatePassword(userId, hash);
}

/**
 * Kiểm tra mật khẩu với hash bcrypt.
 *
 * PHP password_hash() sinh hash mang nhãn "$2y$"; bcryptjs sinh "$2a$"/"$2b$". Các nhãn này
 * cùng một thuật toán nên chỉ cần đổi nhãn trước khi so sánh — nhờ vậy tài khoản tạo từ bản
 * PHP vẫn đăng nhập được.
 */
async function checkPassword(hash, password) {
    if (!hash) return false;

    const normalized = hash.replace('$2y$', '$2a$');
    try {
        return await bcrypt.compare(password, normalized);
    } catch {
        // Hash hỏng định dạng — coi như sai mật khẩu, đừng để vỡ trang đăng nhập.
        return false;
    }
}

/**
 * Ghi một dòng nhật ký truy cập.
 *
 * Lỗi ghi log KHÔNG được làm hỏng trang đang xem -> nuốt lỗi. Đổi lại, nếu CSDL trục trặc
 * thì nhật ký có thể thủng; đó là đánh đổi có chủ ý, không phải bỏ sót.
 */
async function log(req, userId, action, username, targetCode = '', rowCount = null) {
    const page = req.path.replace(/^\/+|\/+$/g, '') || 'index';

    // Xem hồ sơ một người là hành vi nhạy cảm nhất trong app — bắt tự động mã đang mở.
    const target = targetCode || String(req.query.code || '');

    // Express bỏ dấu '?' khỏi originalUrl; lấy đúng phần sau dấu hỏi cho khớp bản cũ.
    const queryIndex = req.originalUrl.indexOf('?');
    const queryString = queryIndex >= 0 ? req.originalUrl.slice(queryIndex + 1) : '';

    try {
        await accesslogRepo.insert({
            user_id: userId,
            username: cut(username, 64),
            action,
            page: cut(page, 64),
            query_string: cut(queryString, 512),
            target_code: cut(target, 32),
            row_count: rowCount,
            ip: cut(clientIp(req), 45),
            user_agent: cut(req.get('user-agent') || '', 256),
        });
    } catch {
        // Im lặng — xem chú thích ở đầu hàm.
    }
}

/** IP người gọi. Chỉ đọc socket: header X-Forwarded-* giả mạo được, mà app chạy trong LAN. */
function clientIp(req) {
    return req.socket?.remoteAddress || '';
}

/** Cắt chuỗi cho vừa độ dài cột, giữ nguyên ký tự tiếng Việt. */
function cut(value, max) {
    return [...String(value || '')].slice(0, max).join('');
}

module.exports = { LoginError, LOGIN_FAILED_MESSAGE, currentUser, login, logout, changePassword, checkPassword, log };
