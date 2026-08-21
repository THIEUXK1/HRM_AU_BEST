'use strict';

/** Trang chấm công và hai bảng công có tính ca. */

const express = require('express');

const attendanceService = require('../services/attendance');
const shiftTimesheetService = require('../services/shiftTimesheet');
const punchDetailService = require('../services/punchDetail');
const { baseContext, loginRequired, loginRequiredJson, panelJson } = require('./middleware');

const router = express.Router();

function context(req, user, state, title, pagePath, scripts) {
    return {
        s: state,
        args: { ...req.query },
        page_path: pagePath,
        ...baseContext(req, user, title, 'page-fit', scripts),
    };
}

/** Vỏ trang danh sách: không đọc dữ liệu, chỉ dựng khung cho list-view.js nạp qua /data. */
function shell(req, user, title, scripts) {
    return baseContext(req, user, title, 'page-fit', scripts);
}

const LIST_SCRIPTS = ['list-view.js'];
const GRID_SCRIPTS = ['list-view.js', 'daily-grid.js', 'punch-modal.js'];

// ---------- Chấm công ----------

router.get(
    '/attendance',
    loginRequired(async (req, res, user) => {
        const ctx = shell(req, user, 'Chấm công', LIST_SCRIPTS);
        return { body: req.app.locals.render('attendance/index.njk', ctx), rows: null, target: '' };
    }),
);

router.get(
    '/attendance/data',
    loginRequiredJson(async (req, res, user) => {
        const state = await attendanceService.resolve(req, res, req.app.locals.cfg);
        const ctx = context(req, user, state, 'Chấm công', '/attendance', LIST_SCRIPTS);
        const payload = panelJson(req, 'attendance/panel.njk', ctx, state.paging);
        return { payload, rows: state.rows.length, target: state.code };
    }),
);

// ---------- Bảng công tháng ----------

router.get(
    '/timesheet',
    loginRequired(async (req, res, user) => {
        const ctx = shell(req, user, 'Bảng công tháng', GRID_SCRIPTS);
        return { body: req.app.locals.render('timesheet/index.njk', ctx), rows: null, target: '' };
    }),
);

router.get(
    '/timesheet/data',
    loginRequiredJson(async (req, res, user) => {
        const state = await shiftTimesheetService.resolve(req, res, req.app.locals.cfg);
        const ctx = context(req, user, state, 'Bảng công tháng', '/timesheet', GRID_SCRIPTS);
        const payload = panelJson(req, 'timesheet/panel.njk', ctx, state.paging);
        return { payload, rows: state.rows.length, target: '' };
    }),
);

// ---------- Bảng công theo ngày ----------

router.get(
    '/daily-grid',
    loginRequired(async (req, res, user) => {
        const ctx = shell(req, user, 'Bảng công theo ngày', GRID_SCRIPTS);
        return { body: req.app.locals.render('dailygrid/index.njk', ctx), rows: null, target: '' };
    }),
);

router.get(
    '/daily-grid/data',
    loginRequiredJson(async (req, res, user) => {
        const state = await shiftTimesheetService.resolve(req, res, req.app.locals.cfg);
        const ctx = context(req, user, state, 'Bảng công theo ngày', '/daily-grid', GRID_SCRIPTS);
        const payload = panelJson(req, 'dailygrid/panel.njk', ctx, state.paging);
        return { payload, rows: state.rows.length, target: '' };
    }),
);

// ---------- Lượt quẹt của một ô (hộp thoại, dùng chung cho cả hai lưới) ----------

router.get(
    '/timesheet/punches',
    loginRequiredJson(async (req, res, user) => {
        const state = await punchDetailService.resolve(req.query.code, req.query.date, req.app.locals.cfg);
        const html = req.app.locals.render('timesheet/punches.njk', { p: state });

        // rows = số lượt quẹt đọc được, để nhật ký truy cập ghi đúng khối lượng dữ liệu đã xem.
        return {
            payload: { html, error: state.error },
            rows: state.punches.length + state.punches_next.length,
            target: state.employee ? state.employee.employee_code : '',
        };
    }),
);

// ---------- Giờ bị cắt ----------

router.get(
    '/cut-hours',
    loginRequired(async (req, res, user) => {
        const ctx = shell(req, user, 'Giờ bị cắt', LIST_SCRIPTS);
        return { body: req.app.locals.render('cuthours/index.njk', ctx), rows: null, target: '' };
    }),
);

router.get(
    '/cut-hours/data',
    loginRequiredJson(async (req, res, user) => {
        const state = await shiftTimesheetService.resolve(req, res, req.app.locals.cfg);
        const ctx = context(req, user, state, 'Giờ bị cắt', '/cut-hours', LIST_SCRIPTS);
        const payload = panelJson(req, 'cuthours/panel.njk', ctx, state.paging);
        return { payload, rows: state.rows.length, target: '' };
    }),
);

module.exports = router;
