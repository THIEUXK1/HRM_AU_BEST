'use strict';

/** Trang danh sách nhân viên và trang chi tiết một nhân viên. */

const express = require('express');

const employeeRepo = require('../repositories/employee');
const employeesService = require('../services/employees');
const { baseContext, loginRequired, loginRequiredJson, panelJson } = require('./middleware');

const router = express.Router();

/** Đường dẫn trang danh sách — dùng lại khi dựng link lọc/phân trang. */
const PAGE_PATH = '/employees';

function context(req, user, state) {
    return {
        s: state,
        args: { ...req.query },
        page_path: PAGE_PATH,
        ...baseContext(req, user, 'Danh sách nhân viên', 'page-fit', ['list-view.js']),
    };
}

/** Khung ban đầu của trang danh sách. Mọi lần nạp sau đi qua /employees/data. */
router.get(
    '/employees',
    loginRequired(async (req, res, user) => {
        const state = await employeesService.resolve(req, res, req.app.locals.cfg);
        const body = req.app.locals.render('employees/index.njk', context(req, user, state));
        return { body, rows: state.rows.length, target: '' };
    }),
);

/** HTML bên trong #employees-panel theo bộ lọc trên query string. */
router.get(
    '/employees/data',
    loginRequiredJson(async (req, res, user) => {
        const state = await employeesService.resolve(req, res, req.app.locals.cfg);
        const payload = panelJson(req, 'employees/panel.njk', context(req, user, state), state.paging);
        return { payload, rows: state.rows.length, target: '' };
    }),
);

/** Hồ sơ một nhân viên theo ?code=. */
router.get(
    '/employee',
    loginRequired(async (req, res, user) => {
        const code = String(req.query.code || '').trim();

        let emp = null;
        if (code) {
            try {
                emp = await employeeRepo.find(code);
            } catch {
                // Lỗi đọc hồ sơ hiện thành "không tìm thấy", không để vỡ trang.
                emp = null;
            }
        }

        const title = emp ? emp.full_name || emp.employee_code : 'Không tìm thấy';

        const body = req.app.locals.render('employees/show.njk', {
            emp,
            code,
            ...baseContext(req, user, title),
        });

        // Xem hồ sơ một người là hành vi nhạy cảm nhất trong app — ghi rõ đã mở hồ sơ nào.
        return { body, rows: emp ? 1 : 0, target: emp ? emp.employee_code : '' };
    }),
);

module.exports = router;
