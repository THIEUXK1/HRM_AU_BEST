# Kiến trúc Node.js — HRM_AU

> **Đây là bản duy nhất của ứng dụng.** Bản PHP và bản Go đã bị gỡ ngày 2026-08-18 sau khi
> bản Node đối chiếu khớp 100% trên dữ liệu thật (xem mục 6). Cần tra code cũ thì xem lịch sử
> git — commit `6ac59a4` là commit cuối còn đủ cả ba bản.
>
> Các quy tắc **phân lớp**, **git flow**, **quy trình mỗi thay đổi** ở
> [`architecture-workflow.md`](architecture-workflow.md) áp dụng nguyên vẹn.

## 1. Phân lớp

| Lớp | Vị trí |
|---|---|
| Khởi tạo | `server.js` |
| Entry / Controller | `src/routes/` |
| Service | `src/services/` |
| Repository | `src/repositories/` |
| View | `src/templates/*.njk` |
| Helper view | `src/viewHelpers.js` |
| Hạ tầng DB | `src/db.js` |
| Cấu hình | `src/config.js` |
| Asset | `public/assets/` |

**Luồng phụ thuộc một chiều:** `server` → `routes` → `services` → `repositories` → `db`.

## 2. Cây thư mục

```
server.js                   nạp config + DB + router; đăng ký middleware, session, 404, error handler
package.json                6 phụ thuộc trực tiếp (xem mục 3)
config/config.local.json    credential thật — ĐÃ GITIGNORE
database/                   script SQL thay đổi schema
src/
 ├─ config.js               giá trị mặc định + ghi đè từ config.local.json
 ├─ db.js                   hai pool: HRM_AU2 và HRMS (khác collation nên phải tách kết nối)
 ├─ viewHelpers.js          filter/global cho Nunjucks + dựng ô bảng công (tsCell, dgCell)
 ├─ repositories/           common · employee · attendance · shift · auth · accesslog — mọi SQL
 ├─ services/               paging · employees · attendance · shift · shiftTimesheet ·
 │                          accesslogs · auth — gom state, không in HTML
 ├─ routes/                 middleware · auth · employees · attendance · pages
 └─ templates/
     ├─ layouts/            base.njk (kế thừa) · macros.njk (pager, detailRow, perPageSelect)
     ├─ employees/          index · panel · show
     ├─ attendance/         index · panel
     ├─ timesheet/          index · panel
     ├─ dailygrid/          index · panel
     ├─ accesslogs/         index · panel
     ├─ dashboard/          index
     ├─ sync/               index
     ├─ auth/               login · account
     └─ errors/             message
public/assets/              CSS/JS cho trình duyệt, phục vụ qua express.static tại /assets
```

## 3. Phụ thuộc

Sáu gói trực tiếp, mỗi gói một lý do. `npm install` kéo về **~128 gói** kể cả gián tiếp.

| Gói | Vì sao cần |
|---|---|
| `express` | định tuyến, middleware |
| `nunjucks` | template; cú pháp gần Jinja nên dễ đọc |
| `mssql` | driver SQL Server (Node không có sẵn); dùng tedious, thuần JS, không cần ODBC |
| `express-session` | phiên đăng nhập |
| `cookie-parser` | đọc cookie `pp` / `pp_manual` của bộ chọn số dòng |
| `bcryptjs` | đọc hash `$2y$` do bản PHP cũ sinh ra; thuần JS nên không cần trình biên dịch |

Thêm gói mới phải hỏi `system-architect` trước.

## 4. Quy ước bắt buộc

| # | Quy tắc |
|---|---|
| 1 | **Mọi** giá trị vào SQL đi qua tham số `@tên`. Nội suy chỉ cho tên cột lấy từ whitelist (`SORTABLE`) và số đã ép `Number()` |
| 2 | Cột sắp xếp mới → **phải** thêm vào `SORTABLE` của repository tương ứng |
| 3 | Truy vấn mới phải **nêu rõ điều kiện `is_active`** — bỏ sót sẽ lẫn nhân viên đã nghỉ vào số liệu |
| 4 | Không hardcode danh sách pháp nhân VN — luôn nhận qua `cfg.vn_ltd_ids` truyền xuống repository |
| 5 | Nunjucks tự escape — **không** tự escape thủ công; chỉ `sortLink` trả `SafeString` vì nó tự sinh HTML |
| 6 | Fragment AJAX render qua `app.locals.render(...)`, đúng template mà trang chính `include` — không viết lặp HTML |
| 7 | Handler trả `{ body, rows, target }` (hoặc `{ payload, ... }` cho JSON) để middleware ghi nhật ký. Trang không đọc dữ liệu nhân sự thì `rows: null` |
| 8 | Repository/service là `async` — quên `await` sẽ trả `Promise` vào template và in ra `[object Promise]` |
| 9 | Tối đa **2000 mã** mỗi câu lệnh có `IN (...)`: SQL Server chỉ nhận 2100 tham số, phải chừa chỗ cho `@from`/`@to` |

## 5. Cạm bẫy kỹ thuật — phải nhớ

| Điểm | Nội dung |
|---|---|
| **Múi giờ khi đọc `datetime`** | tedious **mặc định coi là UTC** → bắt buộc đặt `options.useUTC = false` trong `src/db.js` |
| Phiên đăng nhập | `express-session` MemoryStore — **restart là mất phiên**, trừ khi đặt `auth.secret_key` cố định và đổi sang kho lưu khác |
| Nhãn hash bcrypt | `bcryptjs` sinh `$2b$`, hash cũ trong DB là `$2y$` — phải đổi nhãn trước khi so |
| Nhớ nguồn phân ca | tiến trình sống lâu nên cache có hạn 5 phút (`CACHE_TTL_MS`); không có nó thì dữ liệu HRMS mới sẽ không bao giờ được nhận ra |
| Sàn kỳ `period_min` | Chặn ở service, **không chỉ** đặt `min=` trên ô chọn tháng — thuộc tính `min` chỉ là gợi ý của trình duyệt, gõ thẳng `?month=2023-05` vào URL vẫn lọt |

> **Cạm bẫy `useUTC`**: quên nó thì mọi ô công lệch đúng 7 tiếng — gần như mọi ngày thành
> "đi trễ", giờ công tụt gần về 0, mà bảng vẫn hiện số liệu trông hợp lý. Đây là lỗi đã thực sự
> xảy ra khi port và chỉ lộ ra khi đối chiếu số với bản Go.

## 6. Kết quả đối chiếu (trước khi gỡ hai bản kia)

Chạy trực tiếp service của cả hai bản trên **cùng dữ liệu thật**, in cùng cấu trúc JSON rồi so:

| Kỳ / trang | Kết quả |
|---|---|
| Bảng công 2026-08 (trang 40, 60), 2026-07 tr.30, 2026-02 tr.80, 2026-01 tr.20 | giờ công, tăng ca, đi trễ, giờ đã cắt, danh sách ca, đếm ô theo trạng thái, số liệu từng người: **khớp 100%** |
| Chấm công 2026-08 (sort theo mã / theo giờ), 2026-07 (theo số ngày), 2026-01 (theo tên) | số ngày, số phút, ngày thiếu quẹt của từng người: **không lệch dòng nào** |

Chương trình đối chiếu đã xoá sau khi dùng.

## 7. Route

| Trang | Route |
|---|---|
| Đăng nhập / đăng xuất | `/login`, `/logout` |
| Tài khoản cá nhân | `/account` |
| Tổng quan | `/` |
| Danh sách nhân viên | `/employees`, `/employees/data` |
| Chi tiết nhân viên | `/employee?code=` |
| Chấm công | `/attendance`, `/attendance/data` |
| Bảng công tháng | `/timesheet`, `/timesheet/data` |
| Bảng công theo ngày | `/daily-grid`, `/daily-grid/data` |
| Log đồng bộ | `/sync-logs` |
| Nhật ký truy cập (chỉ admin) | `/access-logs`, `/access-logs/data` |

## 8. Lệnh hay dùng

```bash
npm install                 # cài phụ thuộc
npm start                   # chạy, mở http://localhost:8080
npm run dev                 # tự nạp lại khi sửa code (node --watch)
HRM_DEV=1 npm start         # tắt cache template Nunjucks khi đang sửa giao diện
```
