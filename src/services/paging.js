'use strict';

/** Phân trang dùng chung cho mọi trang danh sách. */

/** Số dòng/trang tối đa: chọn tay cho tới 1000, còn giá trị do JS auto-fit ghi thì chặn ở 200. */
const MAX_MANUAL = 1000;
const MAX_AUTO = 200;

const COOKIE_MAX_AGE_MS = 365 * 24 * 60 * 60 * 1000;

/** Trạng thái phân trang kèm các số liệu tầng view cần. */
class Paging {
    constructor(fields = {}) {
        this.pp_effective = fields.pp_effective || '';
        this.is_manual = Boolean(fields.is_manual);
        this.show_all = Boolean(fields.show_all);
        this.per_page = fields.per_page || 25;
        this.page = fields.page || 1;
        this.total = 0;
        this.pages = 1;
    }

    /** Số thứ tự dòng đầu tiên đang hiển thị. */
    get from_row() {
        return (this.page - 1) * this.per_page + 1;
    }

    /** Số thứ tự dòng cuối cùng đang hiển thị. */
    get to_row() {
        return Math.min(this.page * this.per_page, this.total);
    }

    /** Số trang đầu tiên trong dải nút phân trang (tối đa 5 nút quanh trang hiện tại). */
    get page_from() {
        return Math.max(1, this.page_to - 4);
    }

    /** Số trang cuối cùng trong dải nút phân trang. */
    get page_to() {
        return Math.min(this.pages, Math.max(1, this.page - 2) + 4);
    }

    /** Dãy số trang để template lặp. */
    get page_numbers() {
        const out = [];
        for (let i = this.page_from; i <= this.page_to; i++) out.push(i);
        return out;
    }

    /** Chốt số trang và kẹp trang hiện tại sau khi biết tổng số dòng. */
    applyTotal(total) {
        this.total = total;

        if (this.show_all && total > 0) {
            this.per_page = total;
        }

        this.pages = Math.max(1, Math.ceil(total / this.per_page));
        this.page = Math.min(this.page, this.pages);
    }
}

/**
 * Đọc tham số trang + số dòng/trang từ request, ghi cookie khi người dùng chọn tay.
 *
 * Số dòng/trang mặc định co theo chiều cao màn hình (JS đo, tự ghi cookie 'pp' — không qua form).
 * Khi người dùng chọn thủ công qua dropdown, form luôn gửi kèm tham số 'pp' tường minh (kể cả
 * rỗng khi chọn lại "Tự động") — chỉ request đó mới được coi là lựa chọn thật và ghi cookie
 * 'pp_manual', để phân biệt với giá trị auto-fit JS tự đồng bộ (không được tính là thủ công).
 *
 * allowAll = false cho trang có thể lên hàng trăm nghìn dòng (nhật ký truy cập).
 */
function resolve(req, res, defaultPerPage, allowAll) {
    let ppEffective = '';
    let isManual = false;

    if (!('pp' in req.query)) {
        ppEffective = req.cookies.pp || '';
        isManual = req.cookies.pp_manual === '1';
    } else {
        const submitted = String(req.query.pp || '');

        if (submitted === '') {
            res.clearCookie('pp', { path: '/' });
            res.clearCookie('pp_manual', { path: '/' });
        } else {
            res.cookie('pp', submitted, { path: '/', maxAge: COOKIE_MAX_AGE_MS });
            res.cookie('pp_manual', '1', { path: '/', maxAge: COOKIE_MAX_AGE_MS });
            ppEffective = submitted;
            isManual = true;
        }
    }

    const paging = new Paging({
        pp_effective: ppEffective,
        is_manual: isManual,
        show_all: allowAll && isManual && ppEffective === 'all',
        per_page: defaultPerPage,
        page: currentPage(req.query.page),
    });

    if (/^\d+$/.test(ppEffective)) {
        const limit = isManual ? MAX_MANUAL : MAX_AUTO;
        paging.per_page = Math.max(5, Math.min(limit, Number(ppEffective)));
    }

    return paging;
}

/** Trang hiện tại, tối thiểu 1. */
function currentPage(raw) {
    const n = Number.parseInt(raw, 10);
    return Number.isFinite(n) && n >= 1 ? n : 1;
}

function orDefault(value, fallback) {
    return value ? String(value) : fallback;
}

module.exports = { Paging, resolve, currentPage, orDefault };
