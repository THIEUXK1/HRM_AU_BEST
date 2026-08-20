'use strict';

/**
 * Live-reload cho lúc phát triển: theo dõi template/asset, báo cho trình duyệt qua SSE.
 * CHỈ bật khi chạy dev (`npm run dev` hoặc HRM_DEV=1) — chạy thật không nạp file này.
 */

const fs = require('fs');
const path = require('path');

// Gộp nhiều sự kiện fs.watch bắn liên tiếp cho cùng một lần lưu file.
const DEBOUNCE_MS = 120;

const WATCH_DIRS = [
    path.join('src', 'templates'),
    path.join('public', 'assets'),
];

/**
 * Có đang chạy ở chế độ phát triển không (node --watch hoặc HRM_DEV=1).
 * Node bóc cờ --watch khỏi tiến trình con nên execArgv rỗng; dấu hiệu duy nhất còn lại
 * là biến môi trường WATCH_REPORT_DEPENDENCIES do chính trình theo dõi đặt vào.
 */
function isDev() {
    return process.env.HRM_DEV === '1' || 'WATCH_REPORT_DEPENDENCIES' in process.env;
}

/** Gắn endpoint SSE + bộ theo dõi file. Gọi TRƯỚC các router có kiểm tra đăng nhập. */
function attach(app, baseDir) {
    const clients = new Set();

    app.get('/__dev/reload', (req, res) => {
        res.writeHead(200, {
            'Content-Type': 'text/event-stream',
            'Cache-Control': 'no-cache',
            Connection: 'keep-alive',
        });
        // Nginx/proxy có thể đệm SSE; một dòng comment đầu tiên để mở luồng ngay.
        res.write(': connected\n\n');
        clients.add(res);
        req.on('close', () => clients.delete(res));
    });

    let timer = null;
    let pending = '';

    function notify(file) {
        pending = file;
        clearTimeout(timer);
        timer = setTimeout(() => {
            for (const res of clients) {
                res.write(`data: ${pending}\n\n`);
            }
            pending = '';
        }, DEBOUNCE_MS);
    }

    for (const dir of WATCH_DIRS) {
        const abs = path.join(baseDir, dir);
        if (!fs.existsSync(abs)) continue;
        fs.watch(abs, { recursive: true }, (_event, filename) => {
            if (filename) notify(filename.replace(/\\/g, '/'));
        });
    }

    console.log('Live-reload đang bật: sửa template/CSS/JS là trình duyệt tự cập nhật.');
}

module.exports = { attach, isDev };
