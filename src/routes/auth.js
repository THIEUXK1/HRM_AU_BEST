'use strict';

/** Trang đăng nhập, đăng xuất và tài khoản cá nhân. */

const express = require('express');

const authService = require('../services/auth');
const { LoginError } = require('../services/auth');
const { baseContext, loginRequired, safeNextUrl } = require('./middleware');

const router = express.Router();

/** Trang DUY NHẤT không cần phiên. */
router.all('/login', async (req, res, next) => {
    try {
        const cfg = req.app.locals.cfg;
        const nextUrl = safeNextUrl(req.body?.next || req.query.next) || '/';

        // Đã đăng nhập rồi thì không cần thấy form nữa.
        if (await authService.currentUser(req, cfg)) {
            return res.redirect(nextUrl);
        }

        const username = String(req.body?.username || '').trim();
        let error = '';

        if (req.method === 'POST') {
            try {
                await authService.login(req, username, String(req.body?.password || ''));
                return res.redirect(nextUrl);
            } catch (err) {
                if (!(err instanceof LoginError)) throw err;
                error = err.message;
            }
        }

        // Trang đăng nhập không dùng layout chung: sidebar/menu sẽ để lộ cấu trúc hệ thống
        // cho người chưa xác thực.
        return res.send(
            req.app.locals.render('auth/login.njk', {
                app_name: cfg.app.name,
                error,
                username,
                next: nextUrl.replace(/^\//, ''),
            }),
        );
    } catch (err) {
        return next(err);
    }
});

router.get('/logout', async (req, res, next) => {
    try {
        await authService.logout(req, req.app.locals.cfg);
        return res.redirect('/login');
    } catch (err) {
        return next(err);
    }
});

/** Xem thông tin và đổi mật khẩu của chính mình. */
router.all(
    '/account',
    loginRequired(async (req, res, user) => {
        let error = '';
        let notice = '';

        if (req.method === 'POST') {
            const next = String(req.body?.new || '');

            if (next !== String(req.body?.confirm || '')) {
                error = 'Hai lần nhập mật khẩu mới không khớp.';
            } else {
                try {
                    await authService.changePassword(user.id, String(req.body?.current || ''), next);
                    await authService.log(req, user.id, 'password_change', user.username);
                    notice = 'Đã đổi mật khẩu.';
                } catch (err) {
                    if (!(err instanceof LoginError)) throw err;
                    error = err.message;
                }
            }
        }

        const body = req.app.locals.render('auth/account.njk', {
            error,
            notice,
            ...baseContext(req, user, 'Tài khoản'),
        });

        // Trang này không đọc dữ liệu nhân sự -> không có số dòng để ghi nhật ký.
        return { body, rows: null, target: '' };
    }),
);

module.exports = router;
