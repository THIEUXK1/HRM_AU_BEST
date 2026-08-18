'use strict';

/** Service: trạng thái trang nhật ký truy cập. */

const accesslogRepo = require('../repositories/accesslog');
const paging = require('./paging');

/** Các hành động được ghi nhận — đổ vào dropdown lọc và dùng để chặn giá trị lạ. */
const LOG_ACTIONS = [
    { key: 'view', label: 'Xem dữ liệu' },
    { key: 'login', label: 'Đăng nhập' },
    { key: 'logout', label: 'Đăng xuất' },
    { key: 'login_failed', label: 'Đăng nhập thất bại' },
    { key: 'password_change', label: 'Đổi mật khẩu' },
];

const ACTION_LABELS = new Map(LOG_ACTIONS.map((a) => [a.key, a.label]));

/** Nhãn tiếng Việt của một hành động; mã lạ thì in nguyên mã. */
function actionLabel(key) {
    return ACTION_LABELS.get(key) || key;
}

/** Nhận ngày dạng yyyy-mm-dd (input type=date), sai định dạng thì bỏ qua bộ lọc. */
function dateOrEmpty(value) {
    return /^\d{4}-\d{2}-\d{2}$/.test(String(value || '')) ? String(value) : '';
}

async function resolve(req, res, cfg) {
    const q = req.query;

    // Chỉ nhận hành động có trong bảng LOG_ACTIONS — giá trị lạ coi như không lọc.
    const action = ACTION_LABELS.has(String(q.action || '')) ? String(q.action) : '';

    const state = {
        // Nhật ký có thể lên hàng trăm nghìn dòng -> không cho "tất cả".
        paging: paging.resolve(req, res, cfg.app.per_page, false),
        actions: LOG_ACTIONS,
        filters: {
            q: String(q.q || '').trim(),
            user: String(q.user || ''),
            action,
            from: dateOrEmpty(q.from),
            to: dateOrEmpty(q.to),
            sort: paging.orDefault(q.sort, 'occurred_at'),
            dir: paging.orDefault(q.dir, 'desc'),
        },
        rows: [],
        users: [],
        error: '',
    };

    try {
        state.paging.applyTotal(await accesslogRepo.count(state.filters));
        state.rows = await accesslogRepo.list(state.filters, state.paging.page, state.paging.per_page);
        state.users = await accesslogRepo.listUsernames();
    } catch (err) {
        state.error = err.message;
    }

    return state;
}

module.exports = { LOG_ACTIONS, actionLabel, dateOrEmpty, resolve };
