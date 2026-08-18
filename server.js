'use strict';

/**
 * Điểm khởi động ứng dụng: nạp cấu hình, mở CSDL, dựng router, chạy HTTP server.
 * KHÔNG chứa logic nghiệp vụ, KHÔNG in HTML — tương đương vai trò bootstrap.php của bản PHP.
 *
 * Chạy:  npm start        (hoặc npm run dev để tự nạp lại khi sửa code)
 */

const crypto = require('crypto');
const path = require('path');

const cookieParser = require('cookie-parser');
const express = require('express');
const session = require('express-session');
const nunjucks = require('nunjucks');

const config = require('./src/config');
const db = require('./src/db');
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

    const env = nunjucks.configure(path.join(BASE_DIR, 'src', 'templates'), {
        autoescape: true,
        express: app,
        // Sửa template không phải khởi động lại khi chạy npm run dev.
        noCache: process.env.HRM_DEV === '1',
    });
    viewHelpers.register(env);

    // Render ra chuỗi: fragment AJAX cần HTML dạng chuỗi để nhét vào JSON.
    app.locals.render = (template, context) => env.render(template, context);

    // Dùng chung thư mục asset với bản PHP/Go cho tới khi hai bản kia bị gỡ hết.
    app.use('/assets', express.static(path.join(BASE_DIR, 'public', 'assets')));

    app.use(express.urlencoded({ extended: false }));
    app.use(cookieParser());

    app.use(
        session({
            name: cfg.auth.session_name,
            // Khoá ký cookie phiên. Để rỗng trong config thì sinh ngẫu nhiên mỗi lần khởi động —
            // an toàn nhưng restart là mọi người phải đăng nhập lại.
            secret: cfg.auth.secret_key || crypto.randomBytes(32).toString('hex'),
            resave: false,
            saveUninitialized: false,
            cookie: {
                httpOnly: true,
                sameSite: 'lax',
                // Mạng nội bộ hiện chạy HTTP; bật lên khi nào lên HTTPS.
                secure: false,
                maxAge: cfg.auth.idle_minutes * 60 * 1000,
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
