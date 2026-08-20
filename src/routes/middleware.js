'use strict';

/**
 * Middleware chung của tầng route: chặn truy cập ẩn danh, kiểm quyền, ghi nhật ký.
 */

const authService = require('../services/auth');
const shiftTimesheetService = require('../services/shiftTimesheet');

/** Thanh điều hướng dùng chung mọi trang.
 *  Nhật ký truy cập chứa dấu vết của mọi người dùng -> chỉ quản trị viên thấy mục đó. */
const MENU = [
    { path: '/', label: 'Tổng quan', icon: '▦', admin: false },
    { path: '/employees', label: 'Danh sách nhân viên', icon: '👥', admin: false },
    { path: '/attendance', label: 'Chấm công', icon: '🕒', admin: false },
    { path: '/timesheet', label: 'Bảng công tháng', icon: '📅', admin: false },
    { path: '/daily-grid', label: 'Bảng công theo ngày', icon: '📋', admin: false },
    { path: '/cut-hours', label: 'Giờ bị cắt', icon: '✂', admin: false },
    { path: '/sync-logs', label: 'Log đồng bộ', icon: '🔄', admin: false },
    { path: '/access-logs', label: 'Nhật ký truy cập', icon: '🛡', admin: true },
];

/**
 * Chặn truy cập ẩn danh rồi ghi một dòng nhật ký cho request.
 *
 * Handler được bọc nhận (req, res, user) và trả về { body, rows, target } — trả tường minh
 * thì không thể quên đặt mà middleware vẫn ghi log rỗng. body là chuỗi HTML đã render.
 */
function loginRequired(handler) {
    return async (req, res, next) => {
        try {
            const user = await authService.currentUser(req, req.app.locals.cfg);
            if (!user) {
                return redirectToLogin(req, res);
            }

            const result = await handler(req, res, user);
            if (res.headersSent) return undefined;

            const { body, rows = null, target = '' } = result || {};
            await authService.log(req, user.id, 'view', user.username, target, rows);

            return res.send(body);
        } catch (err) {
            return next(err);
        }
    };
}

/** Bản dành cho endpoint AJAX: trả 401 JSON để JS tự điều hướng, thay vì chuyển hướng. */
function loginRequiredJson(handler) {
    return async (req, res, next) => {
        try {
            const user = await authService.currentUser(req, req.app.locals.cfg);
            if (!user) {
                return res.status(401).json({ auth: 'required', login: '/login' });
            }

            const result = await handler(req, res, user);
            if (res.headersSent) return undefined;

            const { payload, rows = null, target = '' } = result || {};
            await authService.log(req, user.id, 'view', user.username, target, rows);

            return res.json(payload);
        } catch (err) {
            return next(err);
        }
    };
}

/** Chỉ cho vai trò admin. Bọc BÊN TRONG loginRequired. */
function adminOnly(handler) {
    return async (req, res, user) => {
        if (!user.is_admin) {
            res.status(403).send(
                req.app.locals.render('errors/message.njk', {
                    message: 'Trang này chỉ dành cho quản trị viên.',
                    ...baseContext(req, user, 'Không có quyền'),
                }),
            );
            return {};
        }
        return handler(req, res, user);
    };
}

/** Bản AJAX của adminOnly. */
function adminOnlyJson(handler) {
    return async (req, res, user) => {
        if (!user.is_admin) {
            res.status(403).json({ error: 'Không có quyền' });
            return {};
        }
        return handler(req, res, user);
    };
}

function redirectToLogin(req, res) {
    const next = req.originalUrl.replace(/^\/+/, '');
    const target = next ? `/login?next=${encodeURIComponent(next)}` : '/login';
    return res.redirect(target);
}

/**
 * Lọc tham số 'next' về một đường dẫn nội bộ an toàn.
 * Chặn open redirect: bỏ mọi giá trị có scheme (http://…) hoặc bắt đầu bằng '//'.
 */
function safeNextUrl(value) {
    const cleaned = String(value || '').replace(/^\/+/, '');
    if (!cleaned || cleaned.includes('://')) return '';
    return '/' + cleaned;
}

/** Dữ liệu tối thiểu mọi trang đầy đủ đều cần. */
function baseContext(req, user, pageTitle = '', bodyClass = '', scripts = []) {
    const cfg = req.app.locals.cfg;
    const isAdmin = Boolean(user && user.is_admin);

    return {
        app_name: cfg.app.name,
        page_title: pageTitle,
        body_class: bodyClass,
        scripts,
        user,
        // Công tắc chuẩn hoá trần giờ tuần: lựa chọn chung của cả hệ thống, layout nào cũng in.
        normalize: shiftTimesheetService.isNormalized(req, cfg),
        week_limit_hours: cfg.app.max_week_hours,
        menu: MENU.filter((m) => !m.admin || isAdmin),
        current_path: req.path,
        now_text: nowText(),
    };
}

function nowText() {
    const now = new Date();
    const pad = (n) => String(n).padStart(2, '0');
    return `${pad(now.getDate())}/${pad(now.getMonth() + 1)}/${now.getFullYear()} ${pad(now.getHours())}:${pad(now.getMinutes())}`;
}

/**
 * Fragment HTML + trạng thái phân trang cho list-view.js.
 * Mọi endpoint AJAX của trang danh sách dùng chung hàm này.
 */
function panelJson(req, template, context, paging) {
    return {
        html: req.app.locals.render(template, context),
        total: paging.total,
        page: paging.page,
        pages: paging.pages,
        perPage: paging.per_page,
        showAll: paging.show_all,
        isManual: paging.is_manual,
    };
}

module.exports = {
    MENU,
    loginRequired,
    loginRequiredJson,
    adminOnly,
    adminOnlyJson,
    safeNextUrl,
    baseContext,
    panelJson,
};
