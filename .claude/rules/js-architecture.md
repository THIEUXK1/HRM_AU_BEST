# Kiến trúc Node.js — HRM_AU

> **Trạng thái: bản Node.js chạy song song với bản Go và bản PHP.** Cả ba cùng đọc một CSDL,
> cùng dùng `public/assets/`. Bản Node nghe cổng 8080 (giống Go) — **không chạy đồng thời hai bản**.
>
> Các quy tắc **phân lớp**, **git flow**, **quy trình mỗi thay đổi** ở
> [`architecture-workflow.md`](architecture-workflow.md) vẫn áp dụng nguyên vẹn.

## 1. Ánh xạ lớp giữa ba bản

| Lớp | PHP | Go | Node.js |
|---|---|---|---|
| Khởi tạo | `bootstrap.php` | `main.go` | `server.js` |
| Entry / Controller | `public/*.php` | `internal/handler/` | `src/routes/` |
| Service | `app/Services/` | `internal/service/` | `src/services/` |
| Repository | `app/Repositories/` | `internal/repository/` | `src/repositories/` |
| View | `app/Views/` | `templates/*.gohtml` | `src/templates/*.njk` |
| Helper view | `app/Helpers/functions.php` | `internal/view/` | `src/viewHelpers.js` |
| Hạ tầng DB | `app/Support/Database.php` | `internal/database/` | `src/db.js` |
| Cấu hình | `config/config.php` | `internal/config/` | `src/config.js` |
| Asset | `public/assets/` | dùng chung | dùng chung |

**Luồng phụ thuộc một chiều giữ nguyên:** `server` → `routes` → `services` → `repositories` → `db`.

## 2. Cây thư mục

```
server.js                   nạp config + DB + router; đăng ký middleware, session, 404, error handler
package.json                6 phụ thuộc trực tiếp (xem mục 3)
config/config.local.json    credential thật — ĐÃ GITIGNORE (dùng chung với bản Go)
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
```

## 3. Phụ thuộc

Sáu gói trực tiếp, mỗi gói một lý do. `npm install` kéo về **~128 gói** kể cả gián tiếp — đó là
cái giá của hệ sinh thái Node, khác hẳn Go (2 gói) và PHP (0 gói).

| Gói | Vì sao cần |
|---|---|
| `express` | định tuyến, middleware |
| `nunjucks` | template; cú pháp gần Jinja/Go template nên chuyển qua lại dễ |
| `mssql` | driver SQL Server (Node không có sẵn); dùng tedious, thuần JS, không cần ODBC |
| `express-session` | phiên đăng nhập |
| `cookie-parser` | đọc cookie `pp` / `pp_manual` của bộ chọn số dòng |
| `bcryptjs` | đọc hash `$2y$` do PHP sinh; thuần JS nên không cần trình biên dịch |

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

## 5. Khác biệt kỹ thuật — đừng chép nhầm giữa ba bản

| Điểm | PHP | Go | Node.js |
|---|---|---|---|
| **Múi giờ khi đọc `datetime`** | PDO trả chuỗi giờ địa phương | driver trả giờ địa phương | **tedious mặc định coi là UTC** → phải đặt `options.useUTC = false` trong `src/db.js` |
| Placeholder lặp lại | `pdo_sqlsrv` **cấm** → tách `:q1/:q2/:q3` | cho phép `@q` | cho phép `@q` |
| Phiên đăng nhập | file session, sống qua restart | map trong tiến trình | `express-session` MemoryStore — **restart là mất phiên**, trừ khi đặt `auth.secret_key` cố định và đổi sang kho lưu khác |
| Nhãn hash bcrypt | sinh `$2y$` | `x/crypto` sinh `$2a$` | `bcryptjs` sinh `$2b$`; cả ba đổi nhãn trước khi so |
| Nhớ nguồn phân ca | `static`, hết request là quên | cache 5 phút | cache 5 phút (`CACHE_TTL_MS`) |

> **Cạm bẫy `useUTC`**: quên nó thì mọi ô công lệch đúng 7 tiếng — gần như mọi ngày thành
> "đi trễ", giờ công tụt gần về 0, mà bảng vẫn hiện số liệu trông hợp lý. Đây là lỗi đã thực sự
> xảy ra khi port và chỉ lộ ra khi đối chiếu số với bản Go.

## 6. Kết quả đối chiếu với bản Go

Chạy trực tiếp service của cả hai bản trên **cùng dữ liệu thật**, in cùng cấu trúc JSON rồi so:

| Kỳ / trang | Kết quả |
|---|---|
| Bảng công 2026-08 (trang 40, 60), 2026-07 tr.30, 2026-02 tr.80, 2026-01 tr.20 | giờ công, tăng ca, đi trễ, giờ đã cắt, danh sách ca, đếm ô theo trạng thái, số liệu từng người: **khớp 100%** |
| Chấm công 2026-08 (sort theo mã / theo giờ), 2026-07 (theo số ngày), 2026-01 (theo tên) | số ngày, số phút, ngày thiếu quẹt của từng người: **không lệch dòng nào** |

Chương trình đối chiếu đã xoá sau khi dùng.

## 7. Lệnh hay dùng

```bash
npm install                 # cài phụ thuộc
npm start                   # chạy, mở http://localhost:8080
npm run dev                 # tự nạp lại khi sửa code (node --watch)
HRM_DEV=1 npm start         # tắt cache template Nunjucks khi đang sửa giao diện
```
