'use strict';

/**
 * Service: trạng thái trang danh sách nhân viên.
 * Dùng chung giữa /employees (render đầy đủ) và /employees/data (API JSON cho AJAX).
 */

const employeeRepo = require('../repositories/employee');
const paging = require('./paging');

async function resolve(req, res, cfg) {
    const q = req.query;

    const state = {
        paging: paging.resolve(req, res, cfg.app.per_page, true),
        filters: {
            q: String(q.q || '').trim(),
            ltd: String(q.ltd || ''),
            dept: String(q.dept || ''),
            status: paging.orDefault(q.status, 'active'),
            sort: paging.orDefault(q.sort, 'employee_code'),
            dir: paging.orDefault(q.dir, 'asc'),
            // Mặc định chỉ hiện nhân sự Việt Nam; bỏ chọn công ty cụ thể thì vẫn giữ phạm vi VN.
            vn_only: paging.orDefault(q.scope, 'vn') === 'vn',
            vn_ltd_ids: cfg.vn_ltd_ids,
        },
        rows: [],
        companies: [],
        depts: [],
        error: '',
    };

    try {
        state.paging.applyTotal(await employeeRepo.count(state.filters));
        state.rows = await employeeRepo.list(state.filters, state.paging.page, state.paging.per_page);
        state.companies = await employeeRepo.listCompanies(state.filters.vn_only, cfg.vn_ltd_ids);
        state.depts = await employeeRepo.listDepartments(state.filters);
    } catch (err) {
        // Lỗi CSDL phải hiện thành thông báo trên trang, không để trắng trang.
        state.error = err.message;
    }

    return state;
}

module.exports = { resolve };
