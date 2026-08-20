'use strict';

/**
 * Kho lưu phiên ghi ra đĩa + khoá ký cố định — để "đăng nhập một lần" sống qua cả restart.
 *
 * Kho mặc định của express-session (MemoryStore) nằm trong bộ nhớ tiến trình: `npm start` lại
 * là mọi người phải đăng nhập lại. Khoá ký cũng vậy — sinh ngẫu nhiên lúc khởi động thì mọi
 * cookie đã phát ra đều thành vô hiệu.
 *
 * Không thêm phụ thuộc: express-session cho sẵn lớp `Store` để kế thừa.
 */

const crypto = require('crypto');
const fs = require('fs');
const path = require('path');

const session = require('express-session');

/** Gom nhiều lần ghi trong một khoảng ngắn thành một lần chạm đĩa. */
const FLUSH_DELAY_MS = 2000;

/** Thư mục dữ liệu chạy máy (đã gitignore) — không phải cấu hình, không phải mã nguồn. */
function storageDir(baseDir) {
    const dir = path.join(baseDir, 'storage');
    fs.mkdirSync(dir, { recursive: true });
    return dir;
}

/**
 * Khoá ký cookie phiên: sinh một lần rồi dùng mãi.
 *
 * Ưu tiên giá trị người dùng đặt trong config.local.json; không có thì tự sinh và cất vào
 * storage/session.key. Xoá file này = buộc tất cả đăng nhập lại (cách thu hồi phiên duy nhất).
 */
function loadSecret(baseDir, configured) {
    if (configured) return configured;

    const file = path.join(storageDir(baseDir), 'session.key');

    try {
        const saved = fs.readFileSync(file, 'utf8').trim();
        if (saved) return saved;
    } catch {
        // Chưa có file — sinh mới ngay dưới đây.
    }

    const key = crypto.randomBytes(32).toString('hex');
    fs.writeFileSync(file, key, { encoding: 'utf8', mode: 0o600 });
    return key;
}

/** Kho phiên giữ trong RAM để đọc nhanh, đồng thời soi gương xuống một file JSON. */
class FileStore extends session.Store {
    constructor(baseDir) {
        super();
        this.file = path.join(storageDir(baseDir), 'sessions.json');
        this.sessions = new Map();
        this.timer = null;
        this.restore();
    }

    /** Nạp phiên cũ lúc khởi động, bỏ luôn những phiên đã quá hạn. */
    restore() {
        let raw;
        try {
            raw = JSON.parse(fs.readFileSync(this.file, 'utf8'));
        } catch {
            // Chưa có file hoặc file hỏng — bắt đầu với kho rỗng, không làm vỡ lúc khởi động.
            return;
        }

        for (const [sid, data] of Object.entries(raw)) {
            if (!this.expired(data)) this.sessions.set(sid, data);
        }
    }

    expired(data) {
        const expires = data?.cookie?.expires;
        return Boolean(expires) && new Date(expires).getTime() < Date.now();
    }

    /**
     * Hẹn ghi xuống đĩa. Ghi ngay mỗi request là mỗi lần bấm chuột một lần chạm đĩa — phiên
     * `rolling` cập nhật hạn cookie liên tục nên số lần ghi bằng đúng số request.
     */
    schedule() {
        if (this.timer) return;

        this.timer = setTimeout(() => {
            this.timer = null;
            try {
                fs.writeFileSync(this.file, JSON.stringify(Object.fromEntries(this.sessions)), { mode: 0o600 });
            } catch {
                // Không ghi được thì phiên vẫn chạy trong RAM — mất khi restart, chứ không sập app.
            }
        }, FLUSH_DELAY_MS);

        // Đừng giữ tiến trình sống chỉ vì một lần hẹn ghi.
        this.timer.unref?.();
    }

    get(sid, callback) {
        const data = this.sessions.get(sid);

        if (!data || this.expired(data)) {
            if (data) this.sessions.delete(sid);
            return callback(null, null);
        }

        // Trả bản sao: express-session sửa thẳng object nó nhận được.
        return callback(null, JSON.parse(JSON.stringify(data)));
    }

    set(sid, sess, callback) {
        this.sessions.set(sid, JSON.parse(JSON.stringify(sess)));
        this.schedule();
        return callback(null);
    }

    touch(sid, sess, callback) {
        const data = this.sessions.get(sid);
        if (data) {
            data.cookie = JSON.parse(JSON.stringify(sess.cookie));
            this.schedule();
        }
        return callback(null);
    }

    destroy(sid, callback) {
        this.sessions.delete(sid);
        this.schedule();
        return callback(null);
    }
}

module.exports = { FileStore, loadSecret };
