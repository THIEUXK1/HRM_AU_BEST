'use strict';

/**
 * Điểm khởi động ứng dụng: nạp cấu hình, mở CSDL, dựng router, chạy HTTP server.
 * KHÔNG chứa logic nghiệp vụ, KHÔNG in HTML.
 *
 * Chạy:  npm start        (hoặc npm run dev để tự nạp lại khi sửa code)
 */

const path = require('path');

const cookieParser = require('cookie-parser');
const express = require('express');
const session = require('express-session');
const nunjucks = require('nunjucks');

const config = require('./src/config');
const db = require('./src/db');
const devReload = require('./src/devReload');
const sessionStore = require('./src/sessionStore');
const viewHelpers = require('./src/viewHelpers');

const authRoutes = require('./src/routes/auth');
const employeesRoutes = require('./src/routes/employees');
const attendanceRoutes = require('./src/routes/attendance');
const pagesRoutes = require('./src/routes/pages');
const { baseContext } = require('./src/routes/middleware');
const authService = require('./src/services/auth');

const BASE_DIR = __dirname;

async function main() {
    const cfg = config.load(BASE_DIR);

    await db.connect(cfg.db);

    const app = express();
    app.locals.cfg = cfg;

    const dev = devReload.isDev();

    const env = nunjucks.configure(path.join(BASE_DIR, 'src', 'templates'), {
        autoescape: true,
        express: app,
        // Sửa template không phải khởi động lại khi chạy npm run dev.
        noCache: dev,
    });
    viewHelpers.register(env);
    // Global thay vì res.locals: fragment AJAX render qua env.render() không thấy res.locals.
    env.addGlobal('dev_reload', dev);

    // Render ra chuỗi: fragment AJAX cần HTML dạng chuỗi để nhét vào JSON.
    app.locals.render = (template, context) => env.render(template, context);

    // Dùng chung thư mục asset với bản PHP/Go cho tới khi hai bản kia bị gỡ hết.
    app.use('/assets', express.static(path.join(BASE_DIR, 'public', 'assets')));

    // Đặt trước router: endpoint SSE không được đi qua lớp kiểm tra đăng nhập.
    if (dev) devReload.attach(app, BASE_DIR);

    app.use(express.urlencoded({ extended: false }));
    app.use(cookieParser());

    app.use(
        session({
            name: cfg.auth.session_name,
            // Khoá ký cố định + kho lưu ghi ra đĩa: đăng nhập một lần là dùng mãi, kể cả sau khi
            // khởi động lại tiến trình. Xem src/sessionStore.js.
            secret: sessionStore.loadSecret(BASE_DIR, cfg.auth.secret_key),
            store: new sessionStore.FileStore(BASE_DIR),
            resave: false,
            saveUninitialized: false,
            // Gia hạn cookie sau mỗi request -> còn dùng là còn đăng nhập, không bị đá ra giữa chừng.
            rolling: true,
            cookie: {
                httpOnly: true,
                sameSite: 'lax',
                // Mạng nội bộ hiện chạy HTTP; bật lên khi nào lên HTTPS.
                secure: false,
                maxAge: cfg.auth.remember_days * 24 * 60 * 60 * 1000,
            },
        }),
    );

    app.use(authRoutes);
    app.use(employeesRoutes);
    app.use(attendanceRoutes);
    app.use(pagesRoutes);

    // Đường dẫn lạ -> 404 có layout, không phải trang trắng của Express.
    app.use(async (req, res) => {
        const user = await authService.currentUser(req, cfg).catch(() => null);
        res.status(404).send(
            env.render('errors/message.njk', {
                message: 'Đường dẫn không tồn tại.',
                ...baseContext(req, user, 'Không tìm thấy trang'),
            }),
        );
    });

    // Lỗi không lường trước: ghi ra console cho người vận hành, còn người dùng chỉ thấy
    // thông báo chung — không lộ stack trace ra trình duyệt.
    app.use((err, req, res, _next) => {
        console.error('Lỗi khi xử lý', req.originalUrl, '\n', err);
        res.status(500).send(
            env.render('errors/message.njk', {
                message: 'Có lỗi khi xử lý yêu cầu. Báo quản trị viên nếu lặp lại.',
                ...baseContext(req, null, 'Lỗi'),
            }),
        );
    });

    const server = app.listen(cfg.app.port, () => {
        console.log(`${cfg.app.name} đang chạy tại http://localhost:${cfg.app.port}`);
    });

    for (const signal of ['SIGINT', 'SIGTERM']) {
        process.on(signal, async () => {
            server.close();
            await db.close();
            process.exit(0);
        });
    }
}

main().catch((err) => {
    console.error('Khởi động thất bại:', err.message);
    process.exit(1);
});
