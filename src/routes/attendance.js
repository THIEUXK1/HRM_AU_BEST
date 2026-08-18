'use strict';

/** Trang chấm công và hai bảng công có tính ca. */

const express = require('express');

const attendanceService = require('../services/attendance');
const shiftTimesheetService = require('../services/shiftTimesheet');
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

const LIST_SCRIPTS = ['list-view.js'];
const GRID_SCRIPTS = ['list-view.js', 'daily-grid.js'];

// ---------- Chấm công ----------

router.get(
    '/attendance',
    loginRequired(async (req, res, user) => {
        const state = await attendanceService.resolve(req, res, req.app.locals.cfg);
        const ctx = context(req, user, state, 'Chấm công', '/attendance', LIST_SCRIPTS);
        return { body: req.app.locals.render('attendance/index.njk', ctx), rows: state.rows.length, target: state.code };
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
        const state = await shiftTimesheetService.resolve(req, res, req.app.locals.cfg);
        const ctx = context(req, user, state, 'Bảng công tháng', '/timesheet', GRID_SCRIPTS);
        return { body: req.app.locals.render('timesheet/index.njk', ctx), rows: state.rows.length, target: '' };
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
        const state = await shiftTimesheetService.resolve(req, res, req.app.locals.cfg);
        const ctx = context(req, user, state, 'Bảng công theo ngày', '/daily-grid', GRID_SCRIPTS);
        return { body: req.app.locals.render('dailygrid/index.njk', ctx), rows: state.rows.length, target: '' };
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

module.exports = router;
