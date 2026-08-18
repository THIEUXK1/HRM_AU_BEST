'use strict';

/** Trang tổng quan, log đồng bộ và nhật ký truy cập. */

const express = require('express');

const employeeRepo = require('../repositories/employee');
const accesslogsService = require('../services/accesslogs');
const {
    adminOnly,
    adminOnlyJson,
    baseContext,
    loginRequired,
    loginRequiredJson,
    panelJson,
} = require('./middleware');

const router = express.Router();

/** Trang tổng quan. */
router.get(
    '/',
    loginRequired(async (req, res, user) => {
        const cfg = req.app.locals.cfg;
        const context = { ...baseContext(req, user, 'Tổng quan'), error: '' };

        try {
            context.stats = await employeeRepo.dashboardStats(cfg.vn_ltd_ids);
            context.companies = await employeeRepo.listCompanies(true, cfg.vn_ltd_ids);
            const logs = await employeeRepo.listSyncLogs(1);
            context.last_sync = logs.length > 0 ? logs[0] : null;
        } catch (err) {
            context.error = err.message;
        }

        // Trang tổng quan chỉ đọc số liệu gộp, không liệt kê hồ sơ ai -> không có số dòng để ghi.
        return { body: req.app.locals.render('dashboard/index.njk', context), rows: null, target: '' };
    }),
);

/** Lịch sử các lần chạy job đồng bộ. */
router.get(
    '/sync-logs',
    loginRequired(async (req, res, user) => {
        const context = { ...baseContext(req, user, 'Log đồng bộ'), logs: [], error: '' };

        try {
            context.logs = await employeeRepo.listSyncLogs(50);
        } catch (err) {
            context.error = err.message;
        }

        return { body: req.app.locals.render('sync/index.njk', context), rows: null, target: '' };
    }),
);

function accessLogsContext(req, user, state) {
    return {
        s: state,
        args: { ...req.query },
        page_path: '/access-logs',
        ...baseContext(req, user, 'Nhật ký truy cập', 'page-fit', ['list-view.js']),
    };
}

router.get(
    '/access-logs',
    loginRequired(
        adminOnly(async (req, res, user) => {
            const state = await accesslogsService.resolve(req, res, req.app.locals.cfg);
            const body = req.app.locals.render('accesslogs/index.njk', accessLogsContext(req, user, state));
            return { body, rows: state.rows.length, target: '' };
        }),
    ),
);

router.get(
    '/access-logs/data',
    loginRequiredJson(
        adminOnlyJson(async (req, res, user) => {
            const state = await accesslogsService.resolve(req, res, req.app.locals.cfg);
            const payload = panelJson(req, 'accesslogs/panel.njk', accessLogsContext(req, user, state), state.paging);
            return { payload, rows: state.rows.length, target: '' };
        }),
    ),
);

module.exports = router;
